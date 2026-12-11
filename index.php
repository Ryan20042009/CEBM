<?php
require __DIR__ . "/app/auth.php";
$usuario = exigirLogin();

// Aluno tem a sua própria página inicial: o boletim
if ($usuario["tipo"] === "aluno") {
    header("Location: boletim.php");
    exit;
}

$tipo = $usuario["tipo"];
$ehAdmin = $tipo === "administrador";
$primeiroNome = explode(" ", $usuario["nome"])[0];

// Texto do card de avaliações muda conforme o perfil
if ($ehAdmin) {
    $descAvaliacoes = "Cadastre e organize as notas dos alunos.";
} elseif ($tipo === "coordenador") {
    $area = $usuario["area"] ? "da área de " . $usuario["area"] : "da sua área";
    $descAvaliacoes = "Visualize os diários $area. A edição das notas é liberada apenas nas disciplinas em que você é o professor.";
} else {
    $descAvaliacoes = "Lance e edite as notas dos diários pelos quais você é responsável.";
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= asset("assets/css/style.css") ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <title>Sistema Escolar</title>
</head>
<body>
<header>
    <h1><img src="assets/img/logo.jpg" alt="Logo"> Centro de Excelência Barão de Mauá - CEBM</h1>
    <nav>
        <?php if ($ehAdmin): ?>
            <a href="aluno.php">Alunos</a>
            <a href="turma.php">Turmas</a>
            <a href="professor.php">Professores</a>
        <?php endif; ?>
        <a href="avaliacao.php">Avaliações</a>
        <a href="graficos.php">Gráficos</a>
        <a href="relatorio.php">Relatório</a>
        <?php barraUsuario(); ?>
    </nav>
</header>

<main class="container">
    <h1 class="titulo">Olá, <?= e($primeiroNome) ?>!</h1>

    <div class="cards">
        <?php if ($ehAdmin): ?>
            <div class="card">
                <i class="fa-solid fa-user-graduate"></i>
                <h2>Alunos</h2>
                <p>Cadastre e gerencie os alunos cadastrados no sistema.</p>
                <a href="aluno.php" class="botao">Acessar</a>
            </div>

            <div class="card">
                <i class="fa-solid fa-users"></i>
                <h2>Turmas</h2>
                <p>Cadastre e organize as turmas da instituição.</p>
                <a href="turma.php" class="botao">Acessar</a>
            </div>

            <div class="card">
                <i class="fa-solid fa-chalkboard-user"></i>
                <h2>Professores</h2>
                <p>Cadastre e organize os professores da instituição.</p>
                <a href="professor.php" class="botao">Acessar</a>
            </div>

            <div class="card">
                <i class="fa-solid fa-book"></i>
                <h2>Diários de classe</h2>
                <p>Crie, edite e exclua diários de classe.</p>
                <a href="diario.php" class="botao">Gerenciar diários</a>
            </div>
        <?php endif; ?>

        <div class="card">
            <i class="fa-solid fa-clipboard-list"></i>
            <h2><?= $tipo === "professor" ? "Meus diários" : "Avaliações" ?></h2>
            <p><?= e($descAvaliacoes) ?></p>
            <a href="avaliacao.php" class="botao">Acessar</a>
        </div>

        <div class="card">
            <i class="fa-solid fa-chart-column"></i>
            <h2>Gráficos de desempenho</h2>
            <p>Consulte médias, lançamentos e resultados abaixo da média por área e disciplina.</p>
            <a href="graficos.php" class="botao">Ver gráficos</a>
        </div>

        <div class="card">
            <i class="fa-solid fa-file-pdf"></i>
            <h2>Relatório de desempenho em PDF</h2>
            <p>Gere um PDF com os gráficos, o resumo por diário e os alunos abaixo da média.</p>
            <a href="relatorio.php" class="botao">Gerar PDF</a>
        </div>
    </div>
</main>

<footer>Sistema Acadêmico © 2026</footer>
</body>
</html>
