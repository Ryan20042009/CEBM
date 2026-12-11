<?php
require __DIR__ . "/app/auth.php";
exigirLogin(["administrador"]);
require __DIR__ . "/app/importar_arquivo.php";

$turmas = $pdo->query(
    "SELECT t.idturma, s.descricao AS serie, t.descricao AS turma, t.ano
     FROM Turma t
     INNER JOIN Serie s ON s.idserie = t.idserie
     ORDER BY s.descricao, t.descricao"
)->fetchAll();

$erro = null;
$resultado = null;
$idturma = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $idturma = is_string($_POST["idturma"] ?? null) ? $_POST["idturma"] : "";
    $arquivo = $_FILES["arquivo"] ?? [];
    $codigoEnvio = $arquivo["error"] ?? UPLOAD_ERR_NO_FILE;
    $formato = is_string($arquivo["name"] ?? null) ? strtolower(pathinfo($arquivo["name"], PATHINFO_EXTENSION)) : "";
    $idsTurmas = array_map("strval", array_column($turmas, "idturma"));

    if (envioExcedeLimite() || $codigoEnvio === UPLOAD_ERR_INI_SIZE || $codigoEnvio === UPLOAD_ERR_FORM_SIZE) {
        $erro = [413, "O arquivo ultrapassa o tamanho aceito pelo servidor. Divida a lista em arquivos menores."];
    } elseif (!in_array($idturma, $idsTurmas, true)) {
        $erro = [422, "Selecione uma turma disponível para receber os alunos."];
    } elseif ($codigoEnvio === UPLOAD_ERR_PARTIAL) {
        $erro = [400, "O envio foi interrompido. Selecione o arquivo e envie novamente."];
    } elseif ($codigoEnvio === UPLOAD_ERR_NO_FILE) {
        $erro = [422, "Selecione um arquivo de alunos antes de importar."];
    } elseif ($codigoEnvio !== UPLOAD_ERR_OK || !is_string($arquivo["tmp_name"] ?? null)
        || !is_uploaded_file($arquivo["tmp_name"])) {
        $erro = [500, "Não foi possível receber o arquivo. Tente novamente."];
    } elseif (!in_array($formato, ["xlsx", "csv", "txt"], true)) {
        $erro = [415, "Envie uma planilha .xlsx, um arquivo .csv ou um arquivo de texto .txt."];
    } else {
        $total = $duplicadas = $invalidas = 0;
        $avisos = [];
        $primeiraLinha = true;
        try {
            $limiteMatricula = limiteCampoBanco($pdo, "Aluno", "matricula", 20);
            $limiteNome = limiteCampoBanco($pdo, "Aluno", "nome", 150);
            $linhas = $formato === "xlsx" ? linhasDaPlanilha($arquivo["tmp_name"])
                : linhasDeTexto($arquivo["tmp_name"], $formato);

            $pdo->beginTransaction();
            $sql = $pdo->prepare("INSERT INTO Aluno (matricula, idturma, nome, ativo) VALUES (?, ?, ?, 1)");
            foreach ($linhas as $numero => [$matriculaBruta, $nomeBruto]) {
                $matricula = trim($matriculaBruta);
                $nome = trim($nomeBruto);
                $celulaInvalida = str_contains($matriculaBruta . $nomeBruto, "\0");
                if (!$celulaInvalida && $matricula === "" && $nome === "") {
                    continue;
                }
                if ($primeiraLinha && preg_match('/\Amatr[ií]cula(?: do aluno)?\z/iu', $matricula)
                    && preg_match('/\Anome(?: completo| do aluno)?\z/iu', $nome)) {
                    $primeiraLinha = false;
                    continue;
                }
                $primeiraLinha = false;

                if ($celulaInvalida || !matriculaValida($matricula, $limiteMatricula)
                    || !textoDentroDoLimite($nome, $limiteNome)) {
                    $invalidas++;
                    $motivo = "Informe a matrícula na coluna A e o nome na coluna B. Limites de $limiteMatricula dígitos e $limiteNome caracteres.";
                } else {
                    try {
                        $sql->execute([$matricula, $idturma, $nome]);
                        $total++;
                        continue;
                    } catch (PDOException $e) {
                        if (codigoBanco($e) === 1062) {
                            $duplicadas++;
                            $motivo = "Matrícula $matricula já cadastrada.";
                        } elseif (in_array((string) $e->getCode(), ["22001", "22003"], true) || codigoBanco($e) === 1366) {
                            $invalidas++;
                            $motivo = "Matrícula ou nome fora do formato aceito pelo banco de dados.";
                        } else {
                            throw $e;
                        }
                    }
                }
                if (count($avisos) < 30) {
                    $avisos[] = ["linha" => $numero, "motivo" => $motivo];
                }
            }

            $pdo->commit();
            if ($total + $duplicadas + $invalidas === 0) {
                $erro = [422, "O arquivo não contém alunos. Inclua a matrícula na coluna A e o nome na coluna B."];
            } else {
                $resultado = [$total, $duplicadas, $invalidas, $avisos];
            }
        } catch (DomainException $e) {
            $erro = [$e->getCode(), $e->getMessage()];
        } catch (Throwable $e) {
            registrarErro($e);
            $erro = $e instanceof PDOException && codigoBanco($e) === 1452
                ? [409, "A turma selecionada não está mais disponível. Escolha outra turma."]
                : [500, "Não foi possível concluir a importação. Nenhum aluno foi cadastrado nesta tentativa."];
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }
}
if ($erro) {
    http_response_code($erro[0]);
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= asset("assets/css/style.css") ?>">
    <link rel="stylesheet" href="<?= asset("assets/css/pesquisa.css") ?>">
    <link rel="stylesheet" href="<?= asset("assets/css/importar.css") ?>">
    <title>Importar alunos | CEBM</title>
</head>
<body>
<a class="logo-link" href="aluno.php"><img src="assets/img/images.png" alt="Voltar"></a>

<main class="container importar">
    <h1>Importar alunos</h1>
    <div class="importar-cabecalho">
        <p class="importar-intro">Escolha a turma e envie um arquivo com um aluno por linha.</p>
        <a class="botao" href="assets/modelos/modelo-importacao-alunos.xlsx" download>Baixar modelo do Excel</a>
    </div>

    <?php if ($erro): ?>
        <section class="importar-painel importar-falha" role="alert" aria-labelledby="importar-falha-titulo">
            <span class="importar-sinal" aria-hidden="true">!</span>
            <div>
                <h2 id="importar-falha-titulo">Não foi possível importar</h2>
                <p><?= e($erro[1]) ?></p>
            </div>
        </section>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="form-importar">
        <div class="campo-importar">
            <span class="campo-rotulo" id="rotulo-arquivo">Arquivo de alunos</span>
            <div class="dropzone">
                <input type="file" id="arquivo" name="arquivo" accept=".xlsx,.csv,.txt" required aria-labelledby="rotulo-arquivo" aria-describedby="dica-arquivo">
                <span class="dz-icone" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4"/><path d="m7 9 5-5 5 5"/><path d="M5 15v3a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-3"/></svg>
                </span>
                <span class="dz-titulo">Arraste o arquivo aqui ou <u>escolha no computador</u></span>
                <span class="dz-dica">Formatos aceitos: XLSX, CSV e TXT</span>
                <span class="dz-arquivo">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                    <span class="dz-nome"></span>
                    <span class="dz-tamanho"></span>
                </span>
            </div>
            <span class="dz-aviso" role="alert" hidden></span>
            <p class="importar-dica" id="dica-arquivo"><strong>Coluna A</strong> Matrícula · <strong>Coluna B</strong> Nome.
                No Excel, use a primeira aba. Para manter zeros à esquerda, deixe a matrícula como texto.</p>
        </div>

        <div class="campo-importar">
            <label for="idturma">Turma</label>
            <select name="idturma" id="idturma" data-pesquisa required>
                <option value="">Selecione uma turma</option>
                <?php foreach ($turmas as $turma): ?>
                    <option value="<?= e($turma["idturma"]) ?>" <?= $idturma === (string) $turma["idturma"] ? "selected" : "" ?>>
                        <?= e($turma["serie"] . " " . $turma["turma"] . " - " . $turma["ano"]) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="acoes">
            <button type="submit" name="importar">Importar alunos</button>
            <a href="aluno.php" class="cancelar">Voltar</a>
        </div>
    </form>

    <?php if ($resultado): ?>
        <?php [$total, $duplicadas, $invalidas, $avisos] = $resultado; ?>
        <section class="importar-painel importar-resultado <?= $avisos ? "com-avisos" : "" ?>" aria-labelledby="resultado-importacao">
            <h2 id="resultado-importacao"><?= $total ? ($avisos ? "Importação concluída com avisos" : "Importação concluída") : "Nenhum aluno foi importado" ?></h2>
            <dl class="importar-totais" role="status">
                <div><dt>Alunos importados</dt><dd><?= $total ?></dd></div>
                <div><dt>Matrículas duplicadas</dt><dd><?= $duplicadas ?></dd></div>
                <div><dt>Linhas inválidas</dt><dd><?= $invalidas ?></dd></div>
            </dl>
            <?php if ($avisos): ?>
                <details open>
                    <summary>Detalhes das linhas ignoradas</summary>
                    <ul class="importar-linhas">
                        <?php foreach ($avisos as $aviso): ?>
                            <li><strong>Linha <?= e($aviso["linha"]) ?></strong><span><?= e($aviso["motivo"]) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($duplicadas + $invalidas > count($avisos)): ?>
                        <p class="importar-dica">Exibindo os primeiros <?= count($avisos) ?> avisos.</p>
                    <?php endif; ?>
                </details>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<script src="<?= asset("assets/js/pesquisa.js") ?>" defer></script>
</body>
</html>
