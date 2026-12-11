<?php
require __DIR__ . "/app/auth.php";
exigirLogin(["administrador"]);

$limiteDescricao = limiteCampoBanco($pdo, "Turma", "descricao", 100);
$erro = "";
$criando = isset($_POST["salvar"]);
$alterando = isset($_POST["alterar"]);

if (isset($_GET["excluir"])) {
    $stmt = $pdo->prepare("DELETE FROM Turma WHERE idturma = ?");
    $stmt->execute([exigirIdPositivo($_GET["excluir"])]);
    if (!$stmt->rowCount()) {
        erroHttp(404, "Turma não encontrada.", "turma.php");
    }
    header("Location: turma.php");
    exit;
}

$series = $pdo->query(
    "SELECT idserie, descricao FROM Serie ORDER BY descricao"
)->fetchAll();

if ($criando || $alterando) {
    $descricao = $_POST["descricao"] ?? null;
    $ano = $_POST["ano"] ?? null;
    $idserie = $_POST["idserie"] ?? null;

    if (!textoDentroDoLimite($descricao, $limiteDescricao)) {
        $erro = "Informe uma descrição de até $limiteDescricao caracteres.";
    } elseif (!is_string($ano) || !preg_match('/\A[1-9][0-9]{3}\z/', $ano)) {
        $erro = "Informe um ano com quatro dígitos.";
    } elseif (!in_array($idserie, array_map("strval", array_column($series, "idserie")), true)) {
        $erro = "Selecione uma série disponível.";
    } else {
        $dadosTurma = [$idserie, $descricao, $ano];
        if ($alterando) {
            $sql = $pdo->prepare("UPDATE Turma SET idserie = ?, descricao = ?, ano = ? WHERE idturma = ?");
            $sql->execute([...$dadosTurma, exigirIdPositivo($_POST["idturma"] ?? null)]);
        } else {
            $sql = $pdo->prepare("INSERT INTO Turma (idserie, descricao, ano) VALUES (?, ?, ?)");
            $sql->execute($dadosTurma);
        }
        header("Location: turma.php");
        exit;
    }
    http_response_code(422);
}

$editar = null;
if (isset($_GET["editar"])) {
    $sql = $pdo->prepare("SELECT * FROM Turma WHERE idturma = ?");
    $sql->execute([exigirIdPositivo($_GET["editar"])]);
    $editar = $sql->fetch();
    if (!$editar) {
        erroHttp(404, "Turma não encontrada.", "turma.php");
    }
}

$dados = $editar ?: [];
if ($erro) {
    foreach (["descricao", "ano", "idserie"] as $campo) {
        if (is_string($_POST[$campo] ?? null)) {
            $dados[$campo] = $_POST[$campo];
        }
    }
}

$turmas = $pdo->query(
    "SELECT idturma, idserie, descricao, ano
     FROM Turma ORDER BY idturma, descricao"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= asset("assets/css/style.css") ?>">
    <title>Turmas</title>
</head>
<body>
<header>
    <a href="index.php"><img src="assets/img/images.png" alt="Início"></a>
    <?php barraUsuario(); ?>
</header>

<h2>Cadastro de Turmas</h2>

<?php if ($erro): ?>
    <p class="aviso" role="alert"><?= e($erro) ?></p>
<?php endif; ?>

<form method="POST">
    <?php if ($editar): ?>
        <input type="hidden" name="idturma" value="<?= e($editar["idturma"]) ?>">
    <?php endif; ?>

    <select name="idserie" required>
        <option value="">Selecione a série</option>
        <?php foreach ($series as $serie): ?>
            <option value="<?= e($serie["idserie"]) ?>"
                <?= ($dados["idserie"] ?? "") == $serie["idserie"] ? "selected" : "" ?>>
                <?= e($serie["idserie"]) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <input type="text" name="descricao" placeholder="Descrição" maxlength="<?= e($limiteDescricao) ?>"
           value="<?= e($dados["descricao"] ?? "") ?>" required>

    <input type="text" name="ano" placeholder="Ano (AAAA)" inputmode="numeric"
           data-mascara="digitos" maxlength="4" pattern="[1-9][0-9]{3}"
           value="<?= e($dados["ano"] ?? "") ?>" required>

    <button type="submit" name="<?= $editar ? "alterar" : "salvar" ?>">
        <?= $editar ? "Alterar" : "Salvar" ?>
    </button>

    <?php if ($editar): ?>
        <a href="turma.php" class="cancelar">Cancelar</a>
    <?php endif; ?>
</form>

<h2>Lista de Turmas</h2>
<table>
    <tr>
        <th>ID Turma</th>
        <th>ID Série</th>
        <th>Descrição</th>
        <th>Ano</th>
        <th>Ações</th>
    </tr>
    <?php foreach ($turmas as $turma): ?>
        <tr>
            <td><?= e($turma["idturma"]) ?></td>
            <td><?= e($turma["idserie"]) ?></td>
            <td><?= e($turma["descricao"]) ?></td>
            <td><?= e($turma["ano"]) ?></td>
            <td>
                <a href="turma.php?editar=<?= e($turma["idturma"]) ?>">Editar</a>
                <a href="turma.php?excluir=<?= e($turma["idturma"]) ?>"
                   onclick="return confirm('Deseja excluir?')">Excluir</a>
            </td>
        </tr>
    <?php endforeach; ?>
</table>
<script src="<?= asset("assets/js/campos.js") ?>" defer></script>
</body>
</html>
