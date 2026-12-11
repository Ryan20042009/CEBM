<?php
require __DIR__ . "/app/auth.php";
$usuarioLogado = exigirLogin(["administrador"]);

// Áreas válidas = as áreas cadastradas nas disciplinas (o filtro do coordenador compara com elas)
$areas = $pdo->query(
    "SELECT DISTINCT TRIM(area) AS area FROM disciplina WHERE TRIM(area) <> '' ORDER BY area"
)->fetchAll(PDO::FETCH_COLUMN);

$erro = "";
$statusErro = 422;
$limiteNome = limiteCampoBanco($pdo, "Professor", "nome", 150);
$cpf = is_string($_POST["cpf"] ?? null) ? $_POST["cpf"] : "";
$nome = $_POST["nome"] ?? null;
$senha = $_POST["senha"] ?? "";
$cadastrando = isset($_POST["cadastrar"]);
$alterando = isset($_POST["alterar"]);
$coordenador = $_POST["coordenador"] ?? "0";
$administrador = $_POST["administrador"] ?? "0";

if ($cadastrando || $alterando) {
    if ($cadastrando && !preg_match('/\A(?:[0-9]{11}|[0-9]{3}\.[0-9]{3}\.[0-9]{3}-[0-9]{2})\z/', $cpf)) {
        $erro = "Informe um CPF com 11 dígitos.";
    } elseif (!in_array($coordenador, ["0", "1"], true) || !in_array($administrador, ["0", "1"], true)) {
        $erro = "Selecione um perfil válido.";
    } elseif (!textoDentroDoLimite($nome, $limiteNome)) {
        $erro = "Informe um nome de até $limiteNome caracteres.";
    } elseif (!is_string($senha) || !senhaDentroDoLimite($senha) || ($cadastrando && trim($senha) === "")) {
        $erro = "Informe uma senha válida de até " . LIMITE_SENHA_BYTES . " bytes.";
    }
}

function validarArea($valor, array $areas): array
{
    $area = is_string($valor) ? trim($valor) : "";
    if ($area === "" || !in_array($area, $areas, true)) {
        return [null, "Selecione uma área válida para o professor."];
    }
    return [$area, null];
}

if ($cadastrando && !$erro) {
    [$area, $erro] = validarArea($_POST["area"] ?? "", $areas);

    if (!$erro) {
        $cpfNormalizado = somenteDigitos($cpf);
        // Também reconhece CPFs antigos cadastrados com pontuação.
        $existente = $pdo->prepare(
            "SELECT 1 FROM Professor WHERE REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), ' ', '') = ? LIMIT 1"
        );
        $existente->execute([$cpfNormalizado]);

        try {
            if ($existente->fetchColumn() !== false) {
                $statusErro = 409;
            } else {
                $sql = $pdo->prepare(
                    "INSERT INTO Professor (cpf, nome, senha, coordenador, administrador, area) VALUES (?, ?, ?, ?, ?, ?)"
                );
                $sql->execute([$cpfNormalizado, $nome, gerarHashSenha($senha), $coordenador, $administrador, $area]);
                header("Location: professor.php");
                exit;
            }
        } catch (PDOException $e) {
            if (codigoBanco($e) !== 1062) {
                throw $e;
            }
            $statusErro = 409;
        }
        $erro = "Este CPF já está cadastrado. Abra o registro existente para alterá-lo.";
    }
}

if (isset($_GET["excluir"])) {
    $excluir = $_GET["excluir"];
    if (!is_string($excluir) || $excluir === "") {
        erroHttp(400, "Informe um CPF válido.", "professor.php");
    }
    if ($excluir === (string) $usuarioLogado["id"]) {
        erroHttp(409, "Você não pode excluir a conta que está usando.", "professor.php");
    }
    $stmt = $pdo->prepare("DELETE FROM Professor WHERE cpf = ?");
    $stmt->execute([$excluir]);
    if (!$stmt->rowCount()) {
        erroHttp(404, "Professor não encontrado.", "professor.php");
    }
    header("Location: professor.php");
    exit;
}

if ($alterando && !$erro) {
    $atualSql = $pdo->prepare("SELECT 1 FROM Professor WHERE cpf = ?");
    $atualSql->execute([$cpf]);
    if ($atualSql->fetchColumn() === false) {
        erroHttp(404, "Professor não encontrado.", "professor.php");
    }
    [$area, $erro] = validarArea($_POST["area"] ?? "", $areas);
}

if ($alterando && !$erro) {
    if (trim($senha) === "") {
        // Senha em branco = mantém a senha atual
        $sql = $pdo->prepare(
            "UPDATE Professor
             SET nome = ?, coordenador = ?, administrador = ?, area = ?
             WHERE cpf = ?"
        );
        $sql->execute([
            $nome, $coordenador, $administrador,
            $area, $cpf
        ]);
    } else {
        $sql = $pdo->prepare(
            "UPDATE Professor
             SET nome = ?, senha = ?, coordenador = ?, administrador = ?, area = ?
             WHERE cpf = ?"
        );
        $sql->execute([
            $nome, gerarHashSenha($senha), $coordenador,
            $administrador, $area, $cpf
        ]);
    }
    header("Location: professor.php");
    exit;
}

if ($erro && ($cadastrando || $alterando)) {
    http_response_code($statusErro);
}

$editar = null;
if (isset($_GET["editar"])) {
    $sql = $pdo->prepare("SELECT * FROM Professor WHERE cpf = ?");
    if (!is_string($_GET["editar"]) || $_GET["editar"] === "") {
        erroHttp(400, "Informe um CPF válido.", "professor.php");
    }
    $sql->execute([$_GET["editar"]]);
    $editar = $sql->fetch();
    if (!$editar) {
        erroHttp(404, "Professor não encontrado.", "professor.php");
    }
}

// Valores exibidos no formulário: se houve erro, mantém o que a pessoa já tinha preenchido
$dados = $editar ?: [];
if ($erro) {
    foreach (["cpf", "nome", "coordenador", "administrador", "area"] as $campo) {
        if (is_string($_POST[$campo] ?? null) && !($campo === "cpf" && $editar)) {
            $dados[$campo] = $_POST[$campo];
        }
    }
}

$professores = $pdo->query(
    "SELECT cpf, nome, coordenador, administrador, area
     FROM Professor ORDER BY nome"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= asset("assets/css/style.css") ?>">
    <link rel="stylesheet" href="<?= asset("assets/css/pesquisa.css") ?>">
    <title>Professores</title>
</head>
<body>
<header>
    <a href="index.php"><img src="assets/img/images.png" alt="Início"></a>
    <?php barraUsuario(); ?>
</header>

<h2>Cadastro de Professores</h2>

<?php if ($erro): ?>
    <p class="aviso" role="alert"><?= e($erro) ?></p>
<?php endif; ?>

<?php if (!$areas): ?>
    <p class="aviso">Nenhuma área está cadastrada nas disciplinas. Associe uma área a uma disciplina para poder salvar professores.</p>
<?php endif; ?>

<form method="POST" id="form-professor">
    <input type="text" name="cpf" placeholder="CPF"
           data-pesquisa-tabela="#tabela-professores" data-coluna="0"
           value="<?= e($dados["cpf"] ?? "") ?>"
           <?php if ($editar): ?>
               readonly
           <?php else: ?>
               inputmode="numeric" maxlength="14" data-mascara="cpf" required
               pattern="[0-9]{11}|[0-9]{3}\.[0-9]{3}\.[0-9]{3}-[0-9]{2}"
           <?php endif; ?>>

    <input type="text" name="nome" placeholder="Nome" maxlength="<?= e($limiteNome) ?>"
           data-pesquisa-tabela="#tabela-professores" data-coluna="1"
           value="<?= e($dados["nome"] ?? "") ?>" required>

    <input type="password" name="senha" autocomplete="new-password"
           data-limite-senha="<?= LIMITE_SENHA_BYTES ?>"
           placeholder="<?= $editar ? "Nova senha (deixe em branco para manter)" : "Senha" ?>"
           <?= $editar ? "" : "required" ?>>

    <select name="area" id="campo-area" aria-label="Área do professor" required>
        <option value="">Selecione a área (obrigatória)</option>
        <?php foreach ($areas as $area): ?>
            <option value="<?= e($area) ?>" <?= trim($dados["area"] ?? "") === $area ? "selected" : "" ?>><?= e($area) ?></option>
        <?php endforeach; ?>
    </select>

    <select name="coordenador">
        <option value="0" <?= empty($dados["coordenador"]) ? "selected" : "" ?>>Não Coordenador</option>
        <option value="1" <?= !empty($dados["coordenador"]) ? "selected" : "" ?>>Coordenador</option>
    </select>

    <select name="administrador">
        <option value="0" <?= empty($dados["administrador"]) ? "selected" : "" ?>>Não Administrador</option>
        <option value="1" <?= !empty($dados["administrador"]) ? "selected" : "" ?>>Administrador</option>
    </select>

    <button type="submit" name="<?= $editar ? "alterar" : "cadastrar" ?>" <?= $areas ? "" : "disabled" ?>>
        <?= $editar ? "Alterar" : "Cadastrar" ?>
    </button>

    <?php if ($editar): ?>
        <a href="professor.php" class="cancelar">Cancelar</a>
    <?php endif; ?>
</form>

<h2>Lista de Professores</h2>
<table id="tabela-professores">
    <tr>
        <th>CPF</th>
        <th>Nome</th>
        <th>Coordenador</th>
        <th>Administrador</th>
        <th>Área</th>
        <th>Ações</th>
    </tr>
    <?php foreach ($professores as $professor): ?>
        <tr>
            <td><?= e($professor["cpf"]) ?></td>
            <td><?= e($professor["nome"]) ?></td>
            <td><?= $professor["coordenador"] ? "Sim" : "Não" ?></td>
            <td><?= $professor["administrador"] ? "Sim" : "Não" ?></td>
            <td><?= e(trim($professor["area"] ?? "") !== "" ? $professor["area"] : "Sem área definida") ?></td>
            <td>
                <a href="professor.php?editar=<?= e($professor["cpf"]) ?>">Editar</a>
                <a href="professor.php?excluir=<?= e($professor["cpf"]) ?>"
                   onclick="return confirm('Deseja excluir?')">Excluir</a>
            </td>
        </tr>
    <?php endforeach; ?>
</table>
<script src="<?= asset("assets/js/campos.js") ?>" defer></script>
<script src="<?= asset("assets/js/pesquisa.js") ?>" defer></script>
</body>
</html>
