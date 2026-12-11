<?php
require __DIR__ . "/app/auth.php";
exigirLogin(["administrador"]);
require_once __DIR__ . "/app/diarios_dados.php";

$campos = [
    "idturma" => ["rotulo" => "Turma", "opcoes" => turmasParaDiario($pdo)],
    "iddisciplina" => [
        "rotulo" => "Disciplina",
        "opcoes" => array_column(disciplinasParaDiario($pdo), "rotulo", "iddisciplina"),
    ],
    "cpf" => ["rotulo" => "Professor responsável", "opcoes" => professoresParaDiario($pdo)],
];

$modo = isset($_GET["excluir"]) ? "excluir" : (isset($_GET["editar"]) ? "editar" : "criar");
$id = $modo === "criar" ? false
    : filter_var($_GET[$modo] ?? "", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$diario = null;
$erro = null;

if ($modo !== "criar") {
    if ($id !== false) {
        $stmt = $pdo->prepare("SELECT iddiario, idturma, iddisciplina, unidade, cpf FROM diario WHERE iddiario = ?");
        $stmt->execute([$id]);
        $diario = $stmt->fetch();
    }
    if (!$diario) {
        http_response_code(404);
        $erro = "Diário de classe não encontrado.";
    }
}

$ehPost = $_SERVER["REQUEST_METHOD"] === "POST";
$dadosFormulario = $ehPost ? $_POST : ($diario ?: []);
$selecionados = [];
$podeCadastrar = true;
foreach ($campos as $nome => $campo) {
    $valor = $dadosFormulario[$nome] ?? "";
    $selecionados[$nome] = (is_string($valor) || is_int($valor)) && isset($campo["opcoes"][$valor])
        ? (string) $valor : "";
    $podeCadastrar = $podeCadastrar && !empty($campo["opcoes"]);
}

$_SESSION["csrf_diario"] ??= bin2hex(random_bytes(32));
$resultado = $_SESSION["resultado_diario"] ?? null;
unset($_SESSION["resultado_diario"]);

$diarioExistente = false;
$unidades = [1, 2, 3, 4];
$unidade = filter_var($dadosFormulario["unidade"] ?? "", FILTER_VALIDATE_INT);

if ($ehPost && $erro === null) {
    $token = $_POST["csrf_diario"] ?? "";
    if (!is_string($token) || !hash_equals($_SESSION["csrf_diario"], $token)) {
        http_response_code(403);
        $erro = "O formulário expirou. Confira os dados e tente novamente.";
    } elseif ($modo === "excluir" && ($_POST["confirmar_exclusao"] ?? "") !== "1") {
        http_response_code(422);
        $erro = "Confirme a exclusão do diário.";
    } elseif ($modo !== "excluir" && (in_array("", $selecionados, true) || !in_array($unidade, $unidades, true))) {
        http_response_code(422);
        $erro = "Selecione a turma, a disciplina, o professor e uma unidade de 1 a 4.";
    } else {
        try {
            $pdo->beginTransaction();

            if ($modo !== "excluir") {
                bloquearTurmaDoDiario($pdo, $selecionados["idturma"]);
            }

            if ($modo !== "criar") {
                $stmt = $pdo->prepare(
                    "SELECT idturma, iddisciplina, unidade FROM diario WHERE iddiario = ? FOR UPDATE"
                );
                $stmt->execute([$id]);
                $registro = $stmt->fetch();
                if (!$registro) {
                    throw new DomainException("Diário de classe não encontrado.", 404);
                }
            }

            if ($modo === "excluir") {
                $pdo->prepare("DELETE FROM avaliacoes WHERE iddiario = ?")->execute([$id]);
                $pdo->prepare("DELETE FROM diario WHERE iddiario = ?")->execute([$id]);
                $novoResultado = ["mensagem" => "Diário excluído com sucesso.", "id" => null];
            } else {
                $chaveDiario = [$selecionados["idturma"], $selecionados["iddisciplina"], $unidade];
                $alterouTurma = $modo === "editar" && (string) $registro["idturma"] !== $chaveDiario[0];

                if ($alterouTurma) {
                    $stmt = $pdo->prepare("SELECT 1 FROM avaliacoes WHERE iddiario = ? LIMIT 1");
                    $stmt->execute([$id]);
                    if ($stmt->fetchColumn() !== false) {
                        throw new DomainException("A turma só pode ser alterada antes do primeiro lançamento de notas ou observações.", 409);
                    }
                }

                if ($modo === "criar" || $alterouTurma || (string) $registro["iddisciplina"] !== $chaveDiario[1]
                    || (int) $registro["unidade"] !== $unidade) {
                    $stmt = $pdo->prepare(
                        "SELECT iddiario FROM diario
                         WHERE idturma = ? AND iddisciplina = ? AND unidade = ? AND iddiario <> ?
                         ORDER BY iddiario LIMIT 1"
                    );
                    $stmt->execute([...$chaveDiario, $id ?: 0]);
                    $diarioExistente = $stmt->fetchColumn();
                    if ($diarioExistente !== false) {
                        throw new DomainException("Já existe um diário para esta turma, disciplina e unidade.", 409);
                    }
                }

                $dados = [...$chaveDiario, $selecionados["cpf"]];
                if ($modo === "editar") {
                    $stmt = $pdo->prepare(
                        "UPDATE diario SET idturma = ?, iddisciplina = ?, unidade = ?, cpf = ? WHERE iddiario = ?"
                    );
                    $stmt->execute([...$dados, $id]);
                    $novoResultado = ["mensagem" => "Diário atualizado com sucesso.", "id" => $id];
                } else {
                    $stmt = $pdo->prepare(
                        "INSERT INTO diario (idturma, iddisciplina, unidade, cpf) VALUES (?, ?, ?, ?)"
                    );
                    $stmt->execute($dados);
                    $novoResultado = ["mensagem" => "Diário criado com sucesso.", "id" => $pdo->lastInsertId()];
                }
            }

            $pdo->commit();
            $_SESSION["resultado_diario"] = $novoResultado;
            header("Location: diario.php", true, 303);
            exit;
        } catch (DomainException $e) {
            http_response_code($e->getCode());
            $erro = $e->getMessage();
            if ($e->getCode() === 404) {
                $diario = null;
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            tratarErroInesperado($e);
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }
}

$titulo = "Diários de classe";
if ($diario) {
    $titulo = $modo === "excluir" ? "Excluir diário de classe" : "Editar diário de classe";
}

$diarios = [];
if ($modo === "criar" || !$diario) {
    $diarios = $pdo->query(
        "SELECT d.iddiario, d.idturma, d.iddisciplina, d.unidade, d.cpf
         FROM diario d
         LEFT JOIN turma t ON t.idturma = d.idturma
         LEFT JOIN serie s ON s.idserie = t.idserie
         LEFT JOIN disciplina di ON di.iddisciplina = d.iddisciplina
         ORDER BY t.ano DESC, s.descricao, t.descricao, di.nome, d.unidade, d.iddiario"
    )->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= asset("assets/css/style.css") ?>">
    <link rel="stylesheet" href="<?= asset("assets/css/pesquisa.css") ?>">
    <title><?= e($titulo) ?></title>
</head>
<body>
<header>
    <a href="index.php"><img src="assets/img/images.png" alt="Início"></a>
    <?php barraUsuario(); ?>
</header>

<h1 class="pagina-titulo"><?= e($titulo) ?></h1>

<?php if ($resultado !== null): ?>
    <p class="pagina-titulo resultado" role="status">
        <?= e($resultado["mensagem"]) ?>
        <?php if ($resultado["id"] !== null): ?>
            <a href="avaliacao.php?iddiario=<?= e($resultado["id"]) ?>">Abrir diário em Avaliações</a>
        <?php endif; ?>
    </p>
<?php endif; ?>

<?php if ($erro !== null): ?>
    <p class="aviso" role="alert">
        <?= e($erro) ?>
        <?php if ($diarioExistente): ?>
            <a href="avaliacao.php?iddiario=<?= e($diarioExistente) ?>">Abrir diário existente</a>
        <?php endif; ?>
    </p>
<?php endif; ?>

<?php if ($modo === "excluir" && $diario): ?>
    <p class="aviso">
        <strong><?= e($campos["iddisciplina"]["opcoes"][$diario["iddisciplina"]] ?? $diario["iddisciplina"]) ?></strong>
        · <?= e($campos["idturma"]["opcoes"][$diario["idturma"]] ?? $diario["idturma"]) ?>
        · <?= e($diario["unidade"]) ?>ª unidade
        <br>Todas as notas e observações deste diário serão apagadas permanentemente.
    </p>
    <form method="POST" action="diario.php?excluir=<?= e($id) ?>">
        <input type="hidden" name="csrf_diario" value="<?= e($_SESSION["csrf_diario"]) ?>">
        <button type="submit" name="confirmar_exclusao" value="1">Confirmar exclusão</button>
        <a href="diario.php" class="cancelar">Cancelar</a>
    </form>
<?php elseif ($modo === "criar" || $diario): ?>
    <?php if ($modo === "criar"): ?>
        <h2>Criar diário por disciplina</h2>
        <nav class="pagina-titulo diario-modos" aria-label="Opções de criação de diários">
            <a class="cancelar" href="diario_lote.php?modo=area">Criar por área</a>
            <a class="cancelar" href="diario_lote.php?modo=todas">Criar para todas as disciplinas</a>
        </nav>
    <?php endif; ?>
    <?php if (!$podeCadastrar): ?>
        <p class="aviso">Para salvar um diário, deve haver pelo menos uma turma, uma disciplina e um professor cadastrados.</p>
    <?php endif; ?>

<form method="POST" action="diario.php<?= $modo === "editar" ? "?editar=" . e($id) : "" ?>">
    <input type="hidden" name="csrf_diario" value="<?= e($_SESSION["csrf_diario"]) ?>">

    <?php foreach ($campos as $nome => $campo): ?>
        <div class="campo-arquivo">
            <label for="<?= e($nome) ?>"><?= e($campo["rotulo"]) ?></label>
            <select id="<?= e($nome) ?>" name="<?= e($nome) ?>" data-pesquisa required>
                <option value="">Selecione</option>
                <?php foreach ($campo["opcoes"] as $valor => $rotulo): ?>
                    <option value="<?= e($valor) ?>" <?= $selecionados[$nome] === (string) $valor ? "selected" : "" ?>>
                        <?= e($rotulo) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endforeach; ?>

    <div class="campo-arquivo">
        <label for="unidade">Unidade</label>
        <select id="unidade" name="unidade" required>
            <option value="">Selecione</option>
            <?php foreach ($unidades as $opcaoUnidade): ?>
                <option value="<?= e($opcaoUnidade) ?>" <?= $unidade === $opcaoUnidade ? "selected" : "" ?>>
                    <?= e($opcaoUnidade) ?>ª unidade
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <button type="submit" <?= $podeCadastrar ? "" : "disabled" ?>>
        <?= $modo === "editar" ? "Salvar alterações" : "Criar diário" ?>
    </button>
    <?php if ($modo === "editar"): ?>
        <a href="diario.php" class="cancelar">Cancelar</a>
    <?php else: ?>
        <a href="avaliacao.php" class="cancelar">Voltar para Avaliações</a>
    <?php endif; ?>
</form>
<?php endif; ?>

<?php if ($modo === "criar" || !$diario): ?>
    <h2>Diários cadastrados</h2>
    <?php if ($diarios): ?>
        <p class="pagina-titulo">
            <a class="cancelar acao-excluir" href="diario_excluir_todos.php">Excluir todos os diários</a>
        </p>
    <?php endif; ?>
    <?php if (!$diarios): ?>
        <p class="aviso">Nenhum diário cadastrado.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th scope="col">Turma</th>
                    <th scope="col">Disciplina</th>
                    <th scope="col">Unidade</th>
                    <th scope="col">Professor responsável</th>
                    <th scope="col">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($diarios as $item): ?>
                    <tr>
                        <td><?= e($campos["idturma"]["opcoes"][$item["idturma"]] ?? $item["idturma"]) ?></td>
                        <td><?= e($campos["iddisciplina"]["opcoes"][$item["iddisciplina"]] ?? $item["iddisciplina"]) ?></td>
                        <td><?= e($item["unidade"]) ?>ª unidade</td>
                        <td><?= e($campos["cpf"]["opcoes"][$item["cpf"]] ?? "Sem professor") ?></td>
                        <td>
                            <a href="avaliacao.php?iddiario=<?= e($item["iddiario"]) ?>">Abrir</a>
                            <a href="diario.php?editar=<?= e($item["iddiario"]) ?>">Editar</a>
                            <a href="diario.php?excluir=<?= e($item["iddiario"]) ?>">Excluir</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
<?php endif; ?>

<footer>Sistema Acadêmico © 2026</footer>
<script src="<?= asset("assets/js/pesquisa.js") ?>" defer></script>
</body>
</html>
