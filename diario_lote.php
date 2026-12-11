<?php
require __DIR__ . "/app/auth.php";
exigirLogin(["administrador"]);
require_once __DIR__ . "/app/diarios_dados.php";

$modo = $_GET["modo"] ?? "area";
if (!in_array($modo, ["area", "todas"], true)) {
    erroHttp(400, "Escolha uma forma válida de criar os diários.", "diario.php");
}

$porArea = $modo === "area";
$titulo = $porArea ? "Criar diários por área" : "Criar diários para todas as disciplinas";
$turmas = turmasParaDiario($pdo);
$disciplinas = disciplinasParaDiario($pdo);
$professores = professoresParaDiario($pdo);
$areas = array_values(array_unique(array_filter(array_column($disciplinas, "area"), fn($area) => $area !== "")));
natcasesort($areas);
$unidades = [1, 2, 3, 4];
$_SESSION["csrf_diario"] ??= bin2hex(random_bytes(32));

function disciplinasComDiario(PDO $pdo, string $turma, int $unidade): array
{
    $stmt = $pdo->prepare("SELECT DISTINCT iddisciplina FROM diario WHERE idturma = ? AND unidade = ?");
    $stmt->execute([$turma, $unidade]);
    return array_fill_keys($stmt->fetchAll(PDO::FETCH_COLUMN), true);
}

$ehPost = $_SERVER["REQUEST_METHOD"] === "POST";
$dados = $ehPost ? $_POST : $_GET;
$preparar = $ehPost || isset($_GET["preparar"]);
$turma = is_string($dados["idturma"] ?? null) ? $dados["idturma"] : "";
$unidade = filter_var($dados["unidade"] ?? "", FILTER_VALIDATE_INT);
$area = $porArea && is_string($dados["area"] ?? null) ? $dados["area"] : "";
$escolhas = is_array($_POST["professores"] ?? null) ? $_POST["professores"] : [];
$token = $_POST["csrf_diario"] ?? "";
$erro = null;
$novas = [];
$jaCriadas = [];

if ($preparar) {
    if (!isset($turmas[$turma]) || !in_array($unidade, $unidades, true)
        || ($porArea && !in_array($area, $areas, true))) {
        http_response_code(422);
        $erro = $porArea ? "Selecione uma turma, uma unidade e uma área válidas."
            : "Selecione uma turma e uma unidade válidas.";
    } else {
        $selecionadas = $porArea
            ? array_filter($disciplinas, fn($disciplina) => $disciplina["area"] === $area)
            : $disciplinas;

        if ($ehPost && (!is_string($token) || !hash_equals($_SESSION["csrf_diario"], $token))) {
            http_response_code(403);
            $erro = "O formulário expirou. Confira os dados e tente novamente.";
        } elseif ($ehPost) {
            try {
                $pdo->beginTransaction();
                bloquearTurmaDoDiario($pdo, $turma);
                $existentes = disciplinasComDiario($pdo, $turma, $unidade);
                $pendentes = array_diff_key($selecionadas, $existentes);

                foreach ($pendentes as $id => $disciplina) {
                    $cpf = $escolhas[$id] ?? null;
                    if (!is_string($cpf) || !isset($professores[$cpf])) {
                        throw new DomainException("Selecione um professor responsável para cada disciplina a criar.", 422);
                    }
                }

                $stmt = $pdo->prepare(
                    "INSERT INTO diario (idturma, iddisciplina, unidade, cpf) VALUES (?, ?, ?, ?)"
                );
                foreach ($pendentes as $id => $disciplina) {
                    $stmt->execute([$turma, $id, $unidade, $escolhas[$id]]);
                }

                $total = count($pendentes);
                $ignorados = count($selecionadas) - $total;
                $idCriado = $total === 1 ? $pdo->lastInsertId() : null;
                $pdo->commit();

                $mensagem = $total === 1 ? "1 diário criado." : "$total diários criados.";
                if ($ignorados) {
                    $mensagem .= $ignorados === 1 ? " 1 diário já existia e foi mantido."
                        : " $ignorados diários já existiam e foram mantidos.";
                }
                $_SESSION["resultado_diario"] = ["mensagem" => $mensagem, "id" => $idCriado];
                header("Location: diario.php", true, 303);
                exit;
            } catch (DomainException $e) {
                http_response_code($e->getCode());
                $erro = $e->getMessage();
            } finally {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
        }

        $existentes = disciplinasComDiario($pdo, $turma, $unidade);
        $novas = array_diff_key($selecionadas, $existentes);
        $jaCriadas = array_intersect_key($selecionadas, $existentes);
    }
}

$podePreparar = $turmas && $disciplinas && $professores && (!$porArea || $areas);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titulo) ?> | CEBM</title>
    <link rel="stylesheet" href="<?= asset("assets/css/style.css") ?>">
    <link rel="stylesheet" href="<?= asset("assets/css/pesquisa.css") ?>">
</head>
<body>
<header>
    <a href="index.php"><img src="assets/img/images.png" alt="Início"></a>
    <?php barraUsuario(); ?>
</header>
<main class="container">
    <h1><?= e($titulo) ?></h1>
    <nav class="diario-modos" aria-label="Opções de criação de diários">
        <a href="diario.php" class="cancelar">Criar por disciplina</a>
        <?php if ($porArea): ?>
            <a href="diario_lote.php?modo=todas" class="cancelar">Criar para todas as disciplinas</a>
        <?php else: ?>
            <a href="diario_lote.php?modo=area" class="cancelar">Criar por área</a>
        <?php endif; ?>
    </nav>

    <?php if ($erro !== null): ?>
        <p class="aviso lote-resumo" role="alert"><?= e($erro) ?></p>
    <?php endif; ?>
    <?php if (!$podePreparar): ?>
        <p class="aviso lote-resumo">
            <?= $porArea && !$areas
                ? "Nenhuma disciplina está associada a uma área."
                : "Cadastre pelo menos uma turma, uma disciplina e um professor antes de criar diários." ?>
        </p>
    <?php endif; ?>

    <form method="GET" action="diario_lote.php" class="lote-form">
        <input type="hidden" name="modo" value="<?= e($modo) ?>">
        <div class="campo-arquivo">
            <label for="idturma">Turma</label>
            <select id="idturma" name="idturma" data-pesquisa required>
                <option value="">Selecione a turma</option>
                <?php foreach ($turmas as $id => $nome): ?>
                    <option value="<?= e($id) ?>" <?= (string) $id === $turma ? "selected" : "" ?>><?= e($nome) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo-arquivo">
            <label for="unidade">Unidade</label>
            <select id="unidade" name="unidade" required>
                <option value="">Selecione a unidade</option>
                <?php foreach ($unidades as $opcao): ?>
                    <option value="<?= $opcao ?>" <?= $opcao === $unidade ? "selected" : "" ?>><?= $opcao ?>ª unidade</option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($porArea): ?>
            <div class="campo-arquivo">
                <label for="area">Área</label>
                <select id="area" name="area" data-pesquisa required>
                    <option value="">Selecione a área</option>
                    <?php foreach ($areas as $opcao): ?>
                        <option value="<?= e($opcao) ?>" <?= $opcao === $area ? "selected" : "" ?>><?= e($opcao) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <button type="submit" name="preparar" value="1" <?= $podePreparar ? "" : "disabled" ?>>Ver disciplinas</button>
    </form>

    <?php if ($jaCriadas): ?>
        <p class="lote-resumo"><?= count($jaCriadas) ?> diário(s) já cadastrado(s) para esta seleção.</p>
    <?php endif; ?>
    <?php if ($novas): ?>
        <h2>Professores responsáveis</h2>
        <p>Escolha um professor para cada disciplina. Serão criados <?= count($novas) ?> diário(s) na turma e na unidade selecionadas.</p>
        <form method="POST" action="diario_lote.php?modo=<?= e($modo) ?>" class="lote-form">
            <input type="hidden" name="csrf_diario" value="<?= e($_SESSION["csrf_diario"]) ?>">
            <input type="hidden" name="idturma" value="<?= e($turma) ?>">
            <input type="hidden" name="unidade" value="<?= e($unidade) ?>">
            <?php if ($porArea): ?>
                <input type="hidden" name="area" value="<?= e($area) ?>">
            <?php endif; ?>
            <?php foreach ($novas as $id => $disciplina): ?>
                <div class="campo-arquivo">
                    <label for="professor-<?= e($id) ?>"><?= e($disciplina["rotulo"]) ?></label>
                    <select id="professor-<?= e($id) ?>" name="professores[<?= e($id) ?>]" data-pesquisa required>
                        <option value="">Selecione o professor responsável</option>
                        <?php foreach ($professores as $cpf => $nome): ?>
                            <option value="<?= e($cpf) ?>" <?= (string) $cpf === ($escolhas[$id] ?? null) ? "selected" : "" ?>>
                                <?= e($nome) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endforeach; ?>
            <button type="submit" <?= $podePreparar ? "" : "disabled" ?>>Criar diários</button>
        </form>
    <?php elseif ($jaCriadas): ?>
        <p>Todos os diários desta seleção já foram criados.</p>
    <?php endif; ?>

    <p class="lote-resumo"><a href="diario.php">Voltar aos diários cadastrados</a></p>
</main>
<script src="<?= asset("assets/js/pesquisa.js") ?>" defer></script>
</body>
</html>
