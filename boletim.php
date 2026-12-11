<?php
require __DIR__ . "/app/auth.php";
$usuario = exigirLogin(["aluno"]);

require __DIR__ . "/app/boletim_dados.php";
[$aluno, $porUnidade, $resumo, $unidades] = dadosBoletim($pdo, $usuario);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= asset("assets/css/style.css") ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link rel="stylesheet" href="<?= asset("assets/css/boletim.css") ?>">
    <title>Boletim - <?= e($aluno["nome"]) ?></title>
</head>
<body>
<header>
    <h1><img src="assets/img/logo.jpg" alt="Logo"> Centro de Excelência Barão de Mauá - CEBM</h1>
    <nav><?php barraUsuario(); ?></nav>
</header>

<main class="container boletim">
    <h1 class="titulo">Boletim Escolar</h1>

    <div class="boletim-dados">
        <div><span>Aluno</span><strong><?= e($aluno["nome"]) ?></strong></div>
        <div><span>Matrícula</span><strong><?= e($aluno["matricula"]) ?></strong></div>
        <div><span>Turma</span><strong><?= e($aluno["serie"] . " " . $aluno["turma"] . " - " . $aluno["ano"]) ?></strong></div>
    </div>

    <?php if (!$porUnidade): ?>
        <p>Nenhuma disciplina cadastrada para a sua turma ainda.</p>
    <?php else: ?>

        <h2>Resumo por disciplina</h2>
        <div class="tabela-rolagem">
            <table class="tabela-boletim">
                <thead>
                    <tr>
                        <th>Disciplina</th>
                        <?php foreach ($unidades as $un): ?>
                            <th class="num"><?= e($un) ?>ª Unidade</th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($resumo as $disciplina): ?>
                    <tr>
                        <td><?= e($disciplina["nome"]) ?></td>
                        <?php foreach ($unidades as $un): ?>
                            <td class="num"><?= notaBoletim($disciplina["notas"][$un] ?? null) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php foreach ($porUnidade as $un => $disciplinas): ?>
            <h2><?= e($un) ?>ª Unidade — detalhamento</h2>
            <div class="tabela-rolagem">
                <table class="tabela-boletim">
                    <thead>
                        <tr>
                            <th>Disciplina</th>
                            <th>Professor</th>
                            <th class="num">Simulado</th>
                            <th class="num">Recuperação</th>
                            <th class="num">Flexíveis</th>
                            <th class="num">Média</th>
                            <th>Observação</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($disciplinas as $d): ?>
                        <tr>
                            <td><?= e($d["disciplina"]) ?></td>
                            <td><?= e($d["professor"] ?? "") ?></td>
                            <td class="num"><?= notaBoletim($d["simulado"]) ?></td>
                            <td class="num"><?= notaBoletim($d["recuperacao"]) ?></td>
                            <td class="num"><?= temNota($d) ? notaBoletim(somaFlexiveis($d)) : "—" ?></td>
                            <td class="num"><strong><?= temNota($d) ? notaBoletim(mediaAluno($d)) : "—" ?></strong></td>
                            <td><?= e($d["observacao"] ?? "") ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>

        <p class="boletim-nota">
            Média = nota do simulado (ou da recuperação, quando houver) + soma das avaliações flexíveis.
            O símbolo "—" indica que a nota ainda não foi lançada.
        </p>
    <?php endif; ?>

    <div class="boletim-acoes nao-imprimir">
        <a class="botao" id="abrir-boletim-pdf" href="boletim_pdf.php">Abrir boletim em PDF</a>
        <button class="cancelar" type="button" onclick="window.print()">Imprimir esta página</button>
    </div>
</main>

<dialog id="janela-boletim" class="janela-boletim nao-imprimir" aria-labelledby="janela-boletim-titulo">
    <div class="janela-boletim-cabecalho">
        <h2 id="janela-boletim-titulo">Boletim em PDF</h2>
        <form method="dialog">
            <button type="submit" class="cancelar" autofocus>Fechar</button>
        </form>
    </div>
    <div class="janela-boletim-controles">
        <button id="boletim-pagina-anterior" type="button" class="cancelar" disabled>Anterior</button>
        <p id="boletim-pdf-estado" role="status">Carregando boletim…</p>
        <button id="boletim-pagina-seguinte" type="button" class="cancelar" disabled>Próxima</button>
    </div>
    <div class="janela-boletim-pagina" id="boletim-pdf-pagina" aria-label="Visualização do PDF" aria-busy="true"></div>
    <div class="janela-boletim-rodape">
        <a href="boletim_pdf.php" target="_blank" rel="noopener">Abrir arquivo PDF em outra aba</a>
    </div>
</dialog>

<footer>Sistema Acadêmico © 2026</footer>
<script type="module" src="<?= asset("assets/js/boletim.js") ?>"></script>
</body>
</html>
