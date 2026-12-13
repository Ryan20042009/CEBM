<?php
function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function requisicaoDeNota(): bool
{
    return basename($_SERVER["SCRIPT_NAME"] ?? "") === "avaliacao.php"
        && ($_SERVER["REQUEST_METHOD"] ?? "") === "POST";
}

function erroHttp(int $codigo, ?string $mensagem = null, ?string $voltar = null): void
{
    $erros = [
        400 => ["Solicitação inválida", "Confira os dados ou volte à página inicial."],
        403 => ["Acesso negado", "Seu perfil não tem permissão para acessar esta página."],
        404 => ["Página ou registro não encontrado", "O endereço ou registro solicitado não está disponível."],
        405 => ["Operação não permitida", "Abra o formulário da página para realizar esta operação."],
        409 => ["Conflito de dados", "Já existe um registro com esses dados ou ele está vinculado a outro cadastro."],
        413 => ["Envio muito grande", "Envie um arquivo menor e tente novamente."],
        415 => ["Formato de arquivo inválido", "Use o formato indicado no formulário."],
        422 => ["Dados inválidos", "Revise os dados enviados e tente novamente."],
        500 => ["Erro interno", "Não foi possível concluir a operação. Tente novamente em instantes."],
        503 => ["Sistema indisponível", "Não foi possível conectar ao banco de dados. Tente novamente mais tarde."],
    ];
    if (!isset($erros[$codigo])) {
        $codigo = 500;
    }
    [$titulo, $texto] = $erros[$codigo];
    $mensagem ??= $texto;
    $voltar ??= ($_SESSION["usuario"]["tipo"] ?? null) === "aluno" ? "boletim.php" : "index.php";

    http_response_code($codigo);
    header("Cache-Control: no-store");
    if (requisicaoDeNota()) {
        header("Content-Type: application/json; charset=UTF-8");
        echo json_encode(["sucesso" => false, "mensagem" => $mensagem], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header("Content-Type: text/html; charset=UTF-8");
    $base = rtrim(dirname($_SERVER["SCRIPT_NAME"] ?? "/index.php"), "/\\") . "/";
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titulo) ?> | CEBM</title>
    <link rel="stylesheet" href="<?= e($base . "assets/css/style.css") ?>">
</head>
<body>
<header><h1><img src="<?= e($base . "assets/img/logo.jpg") ?>" alt=""> Sistema Escolar CEBM</h1></header>
<main class="container">
    <p>Código <?= $codigo ?></p>
    <h1><?= e($titulo) ?></h1>
    <p><?= e($mensagem) ?></p>
    <p class="erro-acoes"><a href="<?= e($base . $voltar) ?>" class="botao">Voltar</a></p>
</main>
</body>
</html>
    <?php
    exit;
}

function codigoBanco(PDOException $erro): int
{
    return (int) ($erro->errorInfo[1] ?? 0);
}

function registrarErro(Throwable $erro): void
{
    error_log(sprintf("CEBM: %s (%s) em %s:%d", get_class($erro), $erro->getCode(),
        basename($erro->getFile()), $erro->getLine()));
}

function tratarErroInesperado(Throwable $erro): void
{
    if ($erro instanceof PDOException) {
        switch (codigoBanco($erro)) {
            case 1062:
                erroHttp(409, "Já existe um registro com esse identificador.");
                break;
            case 1451:
                erroHttp(409, "O registro não pode ser excluído porque está vinculado a outros cadastros.");
                break;
            case 1205:
            case 1213:
                erroHttp(409, "Outra operação está usando estes dados. Tente novamente.");
                break;
            case 2006:
            case 2013:
                registrarErro($erro);
                erroHttp(503);
                break;
            case 1452:
                erroHttp(409, "Um dos registros vinculados não está mais disponível. Atualize a página e tente novamente.");
                break;
        }
        if (in_array((string) $erro->getCode(), ["22001", "22003", "22007"], true)) {
            erroHttp(422, "Um dos valores enviados é inválido ou excede o limite permitido.");
        }
    }
    registrarErro($erro);
    erroHttp(500);
}

function verificarRequisicao(): void
{
    $metodo = $_SERVER["REQUEST_METHOD"] ?? "GET";
    if (!in_array($metodo, ["GET", "HEAD", "POST"], true)) {
        header("Allow: GET, HEAD, POST");
        erroHttp(405);
    }
    if ($metodo === "POST" && basename($_SERVER["SCRIPT_NAME"] ?? "") !== "importar.php" && envioExcedeLimite()) {
        erroHttp(413);
    }
}

function envioExcedeLimite(): bool
{
    $limite = trim((string) ini_get("post_max_size"));
    $unidade = strtoupper(substr($limite, -1));
    $fator = ["K" => 1024, "M" => 1048576, "G" => 1073741824][$unidade] ?? 1;
    $bytes = (float) $limite * $fator;
    return $bytes > 0 && (float) ($_SERVER["CONTENT_LENGTH"] ?? 0) > $bytes;
}

function exigirIdPositivo($valor): int
{
    $id = filter_var($valor, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    if ($id === false) {
        erroHttp(400, "O identificador informado é inválido.");
    }
    return $id;
}
