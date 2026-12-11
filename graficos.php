<?php
require __DIR__ . "/app/auth.php";
require __DIR__ . "/app/desempenho_dados.php";
$usuario = exigirLogin(PERFIS_FUNCIONARIO);
[$filtros, $escopo, $parametros, $ativos] = filtrosDesempenho($pdo, $usuario, $_GET);
[$geral, $areas, $disciplinas] = dadosDesempenho($pdo, $escopo, $parametros);
$pendentes = $geral["previstos"] - $geral["lancados"];
$limite = numDesempenho(MEDIA_MINIMA);
$linkPdf = "relatorio_pdf.php" . ($ativos ? "?" . http_build_query($ativos) : "");
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gráficos de desempenho | CEBM</title>
    <link rel="stylesheet" href="<?= asset("assets/css/style.css") ?>">
    <link rel="stylesheet" href="<?= asset("assets/css/graficos.css") ?>">
</head>
<body>
<header>
    <a href="index.php"><img src="assets/img/images.png" alt="Início"></a>
    <?php barraUsuario(); ?>
</header>

<main class="container graficos">
    <h1>Gráficos de desempenho</h1>
    <div class="graficos-acoes">
        <p><?= e(escopoDesempenho($usuario)) ?></p>
        <?php if ($geral["diarios"]): ?>
            <a href="<?= e($linkPdf) ?>" target="_blank" rel="noopener">Abrir PDF com estes filtros</a>
        <?php endif; ?>
    </div>

    <?php if (!$filtros["disciplina"]["opcoes"]): ?>
        <p class="aviso">Nenhum diário está disponível para este perfil.</p>
    <?php else: ?>
        <form method="GET" action="graficos.php" class="graficos-filtros" aria-label="Filtros de desempenho">
            <?php require __DIR__ . "/app/views/desempenho_filtros.php"; ?>
            <div class="graficos-botoes">
                <button type="submit">Aplicar filtros</button>
                <a href="graficos.php" class="cancelar">Limpar</a>
            </div>
        </form>

        <?php if (!$geral["diarios"]): ?>
            <p class="aviso">Nenhum diário corresponde a esta combinação de filtros.</p>
        <?php else: ?>
            <section class="graficos-secao" aria-labelledby="resumo">
                <h2 id="resumo">Resumo do período selecionado</h2>
                <dl class="graficos-resumo">
                    <div>
                        <dt>Média das notas lançadas</dt>
                        <dd><?= $geral["lancados"] ? numDesempenho(mediaDesempenho($geral)) . " / 10" : "Sem notas" ?></dd>
                    </div>
                    <div>
                        <dt>Abaixo de <?= e($limite) ?></dt>
                        <dd><?= $geral["lancados"] ? $geral["abaixo"] . " de " . $geral["lancados"] : "Sem notas" ?></dd>
                    </div>
                    <div>
                        <dt>Notas que faltam</dt>
                        <dd><?= $geral["previstos"] ? $pendentes . " de " . $geral["previstos"] : "Sem alunos" ?></dd>
                    </div>
                    <div><dt>Diários no relatório</dt><dd><?= $geral["diarios"] ?></dd></div>
                </dl>
                <?php if (!$geral["previstos"]): ?>
                    <p class="aviso">Nenhum aluno ativo nas turmas dos diários selecionados.</p>
                <?php elseif (!$geral["lancados"]): ?>
                    <p class="aviso">Ainda não há notas lançadas para este recorte.</p>
                <?php elseif ($pendentes): ?>
                    <p class="graficos-contexto">Ainda faltam notas. Leia a média e o desempenho como resultados parciais.</p>
                <?php endif; ?>
            </section>

            <section class="graficos-secao graficos-setores" aria-label="Gráficos de setores">
                <?php foreach (setoresDesempenho($geral) as $setor): ?>
                    <?php
                    $total = array_sum(array_column($setor["partes"], "valor"));
                    [$primeira, $segunda] = $setor["partes"];
                    ?>
                    <figure class="graficos-figura">
                        <figcaption>
                            <h2><?= e($setor["titulo"]) ?></h2>
                            <p><?= e($setor["base"]) ?></p>
                        </figcaption>
                        <?php if ($total): ?>
                            <div class="setor-conteudo">
                                <div class="setor-pizza" aria-hidden="true"
                                     style="--parte: <?= e(percentualDesempenho($primeira["valor"], $total)) ?>%; --cor-1: rgb(<?= e(implode(", ", $primeira["cor"])) ?>); --cor-2: rgb(<?= e(implode(", ", $segunda["cor"])) ?>)"></div>
                                <ul class="setor-legenda">
                                    <?php foreach ($setor["partes"] as $parte): ?>
                                        <li>
                                            <span class="setor-amostra" aria-hidden="true" style="background-color: rgb(<?= e(implode(", ", $parte["cor"])) ?>)"></span>
                                            <span><?= e($parte["rotulo"]) ?><br><strong><?= $parte["valor"] ?></strong>
                                                <span class="setor-percentual">(<?= e(numDesempenho(percentualDesempenho($parte["valor"], $total), 1, "%")) ?>)</span>
                                            </span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php else: ?>
                            <p class="graficos-sem-dados"><?= e($setor["semDados"]) ?></p>
                        <?php endif; ?>
                    </figure>
                <?php endforeach; ?>
            </section>

            <?php foreach (["Área" => $areas, "Disciplina" => $disciplinas] as $categoria => $grupos): ?>
                <?php $chave = $categoria === "Área" ? "barras-area" : "barras-disciplina"; ?>
                <section class="graficos-secao graficos-figura" aria-labelledby="<?= e($chave) ?>">
                    <h2 id="<?= e($chave) ?>">Média por <?= e($categoria === "Área" ? "área" : "disciplina") ?></h2>
                    <p class="barras-nota">Escala de 0 a 10. A linha tracejada marca a referência de <?= e($limite) ?>.</p>
                    <div class="barras-eixo" aria-hidden="true" style="--meta: <?= e(MEDIA_MINIMA * 10) ?>%">
                        <span>0</span><span class="barras-eixo-meta"><?= e($limite) ?></span><span>10</span>
                    </div>
                    <ul class="barras" aria-label="Comparação de médias">
                        <?php foreach ($grupos as $grupo): ?>
                            <?php $media = mediaDesempenho($grupo); ?>
                            <li class="barra">
                                <div class="barra-titulo">
                                    <strong><?= e($grupo["rotulo"]) ?></strong>
                                    <?php if (isset($grupo["area"])): ?><small><?= e($grupo["area"]) ?></small><?php endif; ?>
                                </div>
                                <div class="barra-trilho" aria-hidden="true" style="--meta: <?= e(MEDIA_MINIMA * 10) ?>%">
                                    <?php if ($media !== null): ?>
                                        <span class="barra-valor <?= $media < MEDIA_MINIMA ? "abaixo" : "" ?>"
                                              style="width: <?= e(max(0, min(100, $media * 10))) ?>%"></span>
                                    <?php endif; ?>
                                </div>
                                <div class="barra-numeros">
                                    <strong><?= e($media !== null ? numDesempenho($media) : ($grupo["previstos"] ? "Sem notas" : "Sem alunos")) ?></strong>
                                    <?php if ($grupo["previstos"]): ?>
                                        <small><?= $grupo["lancados"] ?> de <?= $grupo["previstos"] ?> com nota<?php if ($media !== null): ?>
                                            · <?= $grupo["abaixo"] ?> abaixo<?php endif; ?></small>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endforeach; ?>

            <p class="graficos-contexto">Cada contagem corresponde a um aluno em um diário. Um aluno pode aparecer em mais de um diário.
                As médias usam apenas os registros com nota.</p>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
