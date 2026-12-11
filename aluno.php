<?php
require __DIR__ . "/app/auth.php";
exigirLogin(["administrador"]);

$limiteMatricula = limiteCampoBanco($pdo, "Aluno", "matricula", 20);
$limiteNome = limiteCampoBanco($pdo, "Aluno", "nome", 150);
$erro = "";
$statusErro = 422;
$cadastrando = isset($_POST["cadastrar"]);
$alterando = isset($_POST["alterar"]);

if (isset($_GET["excluir"])) {
    $matricula = $_GET["excluir"];
    if (!matriculaValida($matricula, $limiteMatricula)) {
        erroHttp(400, "Informe uma matrícula válida.", "aluno.php");
    }
    $stmt = $pdo->prepare("DELETE FROM Aluno WHERE matricula = ?");
    $stmt->execute([$matricula]);
    if (!$stmt->rowCount()) {
        erroHttp(404, "Aluno não encontrado.", "aluno.php");
    }
    header("Location: aluno.php");
    exit;
}

if ($cadastrando || $alterando) {
    $matricula = $_POST["matricula"] ?? null;
    $nome = $_POST["nome"] ?? null;
    $idturma = filter_var($_POST["idturma"] ?? "", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    $ativo = $_POST["ativo"] ?? null;

    if (!matriculaValida($matricula, $limiteMatricula)) {
        $erro = "Informe uma matrícula válida com até $limiteMatricula dígitos.";
    } elseif (!textoDentroDoLimite($nome, $limiteNome)) {
        $erro = "Informe um nome de até $limiteNome caracteres.";
    } elseif ($idturma === false || !in_array($ativo, ["0", "1"], true)) {
        $erro = "Selecione uma turma e uma situação válidas.";
    } else {
        try {
            if ($alterando) {
                $sql = $pdo->prepare("UPDATE Aluno SET idturma = ?, nome = ?, ativo = ? WHERE matricula = ?");
                $sql->execute([$idturma, $nome, $ativo, $matricula]);
            } else {
                $sql = $pdo->prepare("INSERT INTO Aluno (matricula, idturma, nome, ativo) VALUES (?, ?, ?, ?)");
                $sql->execute([$matricula, $idturma, $nome, $ativo]);
            }
            header("Location: aluno.php");
            exit;
        } catch (PDOException $e) {
            if (codigoBanco($e) === 1062) {
                $statusErro = 409;
                $erro = "Esta matrícula já está cadastrada. Abra o registro existente para alterá-lo.";
            } elseif ($e->getCode() === "22003") {
                $erro = "A matrícula excede o valor que pode ser armazenado.";
            } else {
                throw $e;
            }
        }
    }
    http_response_code($statusErro);
}

$turmas = $pdo->query(
    "SELECT t.idturma, s.descricao AS serie, t.descricao AS turma, t.ano
     FROM Turma t
     INNER JOIN Serie s ON s.idserie = t.idserie
     ORDER BY s.descricao, t.descricao"
)->fetchAll();

$editar = null;
if (isset($_GET["editar"])) {
    $sql = $pdo->prepare("SELECT * FROM Aluno WHERE matricula = ?");
    $matricula = $_GET["editar"];
    if (!matriculaValida($matricula, $limiteMatricula)) {
        erroHttp(400, "Informe uma matrícula válida.", "aluno.php");
    }
    $sql->execute([$matricula]);
    $editar = $sql->fetch();
    if (!$editar) {
        erroHttp(404, "Aluno não encontrado.", "aluno.php");
    }
}

$dados = $editar ?: [];
if ($erro) {
    foreach (["matricula", "nome", "idturma", "ativo"] as $campo) {
        if (is_string($_POST[$campo] ?? null)) {
            $dados[$campo] = $_POST[$campo];
        }
    }
}

$alunos = $pdo->query(
    "SELECT a.matricula, a.nome, a.ativo,
            s.descricao AS serie, t.descricao AS nome_turma, t.ano
     FROM Aluno a
     INNER JOIN Turma t ON t.idturma = a.idturma
     INNER JOIN Serie s ON s.idserie = t.idserie
     ORDER BY t.idturma, a.nome"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= asset("assets/css/style.css") ?>">
    <link rel="stylesheet" href="<?= asset("assets/css/pesquisa.css") ?>">
    <title>Alunos</title>
</head>
<body>
<header>
    <a href="index.php"><img src="assets/img/images.png" alt="Início"></a>
    <a href="importar.php" class="header-link">Importar Aluno</a>
    <?php barraUsuario(); ?>
</header>

<h2>Cadastro de Alunos</h2>

<?php if ($erro): ?>
    <p class="aviso" role="alert"><?= e($erro) ?></p>
<?php endif; ?>

<form method="POST">
    <input type="text" name="matricula" placeholder="Matrícula" inputmode="numeric"
           data-mascara="digitos" maxlength="<?= e($limiteMatricula) ?>"
           pattern="[0-9]{1,<?= e($limiteMatricula) ?>}"
           data-pesquisa-tabela="#tabela-alunos" data-coluna="0"
           value="<?= e($dados["matricula"] ?? "") ?>" <?= $editar ? "readonly" : "required" ?>>

    <select name="idturma" data-pesquisa required>
        <option value="">Selecione uma turma</option>
        <?php foreach ($turmas as $turma): ?>
            <option value="<?= e($turma["idturma"]) ?>"
                <?= ($dados["idturma"] ?? "") == $turma["idturma"] ? "selected" : "" ?>>
                <?= e($turma["serie"] . " " . $turma["turma"] . " - " . $turma["ano"]) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <input type="text" name="nome" placeholder="Nome" maxlength="<?= e($limiteNome) ?>"
           data-pesquisa-tabela="#tabela-alunos" data-coluna="1"
           value="<?= e($dados["nome"] ?? "") ?>" required>

    <select name="ativo">
        <option value="1" <?= ($dados["ativo"] ?? 1) == 1 ? "selected" : "" ?>>Ativo</option>
        <option value="0" <?= ($dados["ativo"] ?? 1) == 0 ? "selected" : "" ?>>Inativo</option>
    </select>

    <button type="submit" name="<?= $editar ? "alterar" : "cadastrar" ?>">
        <?= $editar ? "Alterar" : "Cadastrar" ?>
    </button>

    <?php if ($editar): ?>
        <a href="aluno.php" class="cancelar">Cancelar</a>
    <?php endif; ?>
</form>

<h2>Lista de Alunos</h2>
<table id="tabela-alunos">
    <tr>
        <th>Matrícula</th>
        <th>Nome</th>
        <th>Turma</th>
        <th>Status</th>
        <th>Ações</th>
    </tr>
    <?php foreach ($alunos as $aluno): ?>
        <tr>
            <td><?= e($aluno["matricula"]) ?></td>
            <td><?= e($aluno["nome"]) ?></td>
            <td><?= e($aluno["serie"] . " " . $aluno["nome_turma"] . " - " . $aluno["ano"]) ?></td>
            <td><?= $aluno["ativo"] ? "Ativo" : "Inativo" ?></td>
            <td>
                <a href="aluno.php?editar=<?= e($aluno["matricula"]) ?>">Editar</a>
                <a href="aluno.php?excluir=<?= e($aluno["matricula"]) ?>"
                   onclick="return confirm('Deseja excluir?')">Excluir</a>
            </td>
        </tr>
    <?php endforeach; ?>
</table>
<script src="<?= asset("assets/js/campos.js") ?>" defer></script>
<script src="<?= asset("assets/js/pesquisa.js") ?>" defer></script>
</body>
</html>
