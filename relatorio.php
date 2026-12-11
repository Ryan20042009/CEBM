<?php
require __DIR__ . "/app/auth.php";
require __DIR__ . "/app/desempenho_dados.php";
$usuario = exigirLogin(PERFIS_FUNCIONARIO);
[$filtros, , , $ativos] = filtrosDesempenho($pdo, $usuario, $_GET);
$linkGraficos = "graficos.php" . ($ativos ? "?" . http_build_query($ativos) : "");
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="<?= asset("assets/css/style.css") ?>">
    <link rel="stylesheet" href="<?= asset("assets/css/graficos.css") ?>">
    <title>Relatório de desempenho em PDF | CEBM</title>
</head>
<body>
<header>
    <a href="index.php"><img src="assets/img/images.png" alt="Início"></a>
    <?php barraUsuario(); ?>
</header>
<main class="container graficos">
    <h1>Relatório de desempenho em PDF</h1>
    <div class="graficos-acoes">
        <p><?= e(escopoDesempenho($usuario)) ?></p>
        <a href="<?= e($linkGraficos) ?>">Ver gráficos na tela</a>
    </div>
    <?php if (!$filtros["disciplina"]["opcoes"]): ?>
        <p class="aviso">Nenhum diário está disponível para este perfil.</p>
    <?php else: ?>
        <p>O PDF começa com um resumo das notas, dos lançamentos pendentes e dos resultados abaixo de
            <?= e(numDesempenho(MEDIA_MINIMA)) ?>. Em seguida, traz os gráficos e o detalhe por diário.</p>
        <form method="GET" action="relatorio_pdf.php" target="_blank" class="graficos-filtros" aria-label="Filtros do PDF">
            <?php require __DIR__ . "/app/views/desempenho_filtros.php"; ?>
            <div class="graficos-botoes">
                <button type="submit">Abrir PDF (nova aba)</button>
                <a href="relatorio.php" class="cancelar">Limpar filtros</a>
            </div>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
