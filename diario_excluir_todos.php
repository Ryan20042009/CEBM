<?php
require __DIR__ . "/app/auth.php";
$usuario = exigirLogin(["administrador"]);
$_SESSION["csrf_diario"] ??= bin2hex(random_bytes(32));

function idsParaExcluir(PDO $pdo, bool $bloquear = false): array
{
    return $pdo->query("SELECT iddiario FROM diario ORDER BY iddiario" . ($bloquear ? " FOR UPDATE" : ""))
        ->fetchAll(PDO::FETCH_COLUMN);
}

function assinaturaDosDiarios(array $ids): string
{
    return hash("sha256", implode(",", $ids));
}

$ids = idsParaExcluir($pdo);
$confirmacao = null;
$erro = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $csrf = $_POST["csrf_diario"] ?? null;
    $acao = $_POST["acao"] ?? "";
    if (!is_string($csrf) || !hash_equals($_SESSION["csrf_diario"], $csrf)) {
        $erro = [403, "O formulário expirou. Inicie a confirmação novamente."];
    } elseif ($acao === "continuar" && $ids) {
        $confirmacao = [
            "token" => bin2hex(random_bytes(32)),
            "diarios" => assinaturaDosDiarios($ids),
            "expira" => time() + 600,
        ];
        $_SESSION["exclusao_de_diarios"] = $confirmacao;
    } elseif ($acao === "excluir") {
        $pendente = $_SESSION["exclusao_de_diarios"] ?? null;
        $token = $_POST["confirmacao"] ?? null;
        if (!$pendente || !is_string($token) || !hash_equals($pendente["token"], $token)
            || $pendente["expira"] < time()) {
            $erro = [403, "A confirmação expirou. Inicie a exclusão novamente."];
        } elseif (!hash_equals($pendente["diarios"], assinaturaDosDiarios($ids))) {
            unset($_SESSION["exclusao_de_diarios"]);
            $erro = [409, "A lista de diários mudou. Confira a nova quantidade e confirme novamente."];
        } else {
            $confirmacao = $pendente;
            $senha = $_POST["senha"] ?? null;
            $stmt = $pdo->prepare("SELECT senha FROM professor WHERE cpf = ? AND administrador = 1");
            $stmt->execute([$usuario["id"]]);
            $hash = $stmt->fetchColumn();
            if (!is_string($senha) || $senha === "" || $hash === false || !senhaConfere($senha, (string) $hash)) {
                $erro = [403, "Senha de administrador incorreta. Nenhum diário foi excluído."];
            } else {
                try {
                    $pdo->beginTransaction();
                    // As avaliações usam o mesmo bloqueio de diário antes de alterar uma nota.
                    $ids = idsParaExcluir($pdo, true);
                    if (!hash_equals($pendente["diarios"], assinaturaDosDiarios($ids))) {
                        $pdo->rollBack();
                        unset($_SESSION["exclusao_de_diarios"]);
                        $confirmacao = null;
                        $erro = [409, "A lista de diários mudou. Confira a nova quantidade e confirme novamente."];
                    } else {
                        foreach (array_chunk($ids, 500) as $grupo) {
                            $marcadores = implode(",", array_fill(0, count($grupo), "?"));
                            $pdo->prepare("DELETE FROM avaliacoes WHERE iddiario IN ($marcadores)")->execute($grupo);
                            $pdo->prepare("DELETE FROM diario WHERE iddiario IN ($marcadores)")->execute($grupo);
                        }
                        $pdo->commit();
                        unset($_SESSION["exclusao_de_diarios"]);
                        $_SESSION["resultado_diario"] = [
                            "mensagem" => count($ids) === 1 ? "1 diário excluído com sucesso."
                                : count($ids) . " diários excluídos com sucesso.",
                            "id" => null,
                        ];
                        header("Location: diario.php", true, 303);
                        exit;
                    }
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    registrarErro($e);
                    $status = in_array(codigoBanco($e), [1205, 1213, 1451], true) ? 409 : 500;
                    $erro = [$status, "A exclusão não foi concluída. Nenhum diário foi apagado nesta tentativa."];
                }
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
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="<?= asset("assets/css/style.css") ?>">
    <title>Excluir todos os diários | CEBM</title>
</head>
<body>
<header>
    <a href="diario.php"><img src="assets/img/images.png" alt="Voltar aos diários"></a>
    <?php barraUsuario(); ?>
</header>
<main class="container">
    <h1>Excluir todos os diários de classe</h1>
    <?php if ($erro): ?>
        <p class="aviso" role="alert"><?= e($erro[1]) ?></p>
    <?php endif; ?>
    <?php if (!$ids): ?>
        <p>Nenhum diário cadastrado para excluir.</p>
        <p class="erro-acoes"><a class="cancelar" href="diario.php">Voltar aos diários</a></p>
    <?php else: ?>
        <p class="aviso">
            <strong><?= count($ids) === 1 ? "1 diário será excluído." : count($ids) . " diários serão excluídos." ?></strong>
            As notas e observações desses diários também serão apagadas permanentemente.
        </p>
        <form method="post" action="diario_excluir_todos.php">
            <input type="hidden" name="csrf_diario" value="<?= e($_SESSION["csrf_diario"]) ?>">
            <?php if ($confirmacao): ?>
                <input type="hidden" name="confirmacao" value="<?= e($confirmacao["token"]) ?>">
                <div class="campo-arquivo">
                    <label for="senha">Senha do administrador</label>
                    <input type="password" id="senha" name="senha" autocomplete="current-password" required>
                </div>
                <button name="acao" value="excluir">Confirmar exclusão definitiva</button>
            <?php else: ?>
                <button name="acao" value="continuar">Continuar para confirmação</button>
            <?php endif; ?>
            <a class="cancelar" href="diario.php">Cancelar</a>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
