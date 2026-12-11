<?php
require __DIR__ . "/app/auth.php";

// Já logado? Vai direto para a página inicial do perfil.
if ($u = usuarioAtual()) {
    header("Location: " . paginaInicial($u["tipo"]));
    exit;
}

$erro = "";
$limiteMatricula = limiteCampoBanco($pdo, "Aluno", "matricula", 20);
$cpfEnviado = is_string($_POST["cpf"] ?? null) ? $_POST["cpf"] : "";
$matriculaEnviada = is_string($_POST["matricula"] ?? null) ? $_POST["matricula"] : "";
$modo = ($_POST["tipo"] ?? "") === "aluno" ? "aluno" : "funcionario";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    /* ---------- Aluno: somente matrícula ---------- */
    if ($modo === "aluno") {
        $matricula = somenteDigitos($matriculaEnviada);

        if (!matriculaValida($matricula, $limiteMatricula)) {
            $erro = "Informe uma matrícula válida com até $limiteMatricula dígitos.";
        } else {
            $sql = $pdo->prepare(
                "SELECT matricula, nome, ativo FROM Aluno WHERE matricula = ? LIMIT 1"
            );
            $sql->execute([$matricula]);
            $aluno = $sql->fetch();

            if (!$aluno || !$aluno["ativo"]) {
                $erro = "Matrícula não encontrada ou aluno inativo.";
            } else {
                iniciarSessaoUsuario([
                    "tipo" => "aluno",
                    "id"   => $aluno["matricula"],
                    "nome" => trim($aluno["nome"]),
                    "area" => null,
                ]);
                header("Location: boletim.php");
                exit;
            }
        }

    /* ---------- Administrador / Coordenador / Professor: CPF + senha ---------- */
    } else {
        $cpf   = somenteDigitos($cpfEnviado);
        $senha = is_string($_POST["senha"] ?? null) ? $_POST["senha"] : "";

        if ($cpf === "" || strlen($cpf) > 11 || $senha === "") {
            $erro = "Informe o CPF e a senha.";
        } else {
            // Compara só os dígitos, então funciona com CPF salvo com ou sem pontuação
            $sql = $pdo->prepare(
                "SELECT cpf, nome, senha, coordenador, administrador, area
                 FROM Professor
                 WHERE REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), ' ', '') = ?
                 LIMIT 1"
            );
            $sql->execute([$cpf]);
            $prof = $sql->fetch();

            if (!$prof || !senhaConfere($senha, (string) $prof["senha"])) {
                $erro = "CPF ou senha inválidos.";
            } else {
                // Migra senhas antigas (texto puro) para hash no primeiro login
                if (senhaDentroDoLimite($senha) && precisaAtualizarHash((string) $prof["senha"])) {
                    try {
                        $pdo->prepare("UPDATE Professor SET senha = ? WHERE cpf = ?")
                            ->execute([gerarHashSenha($senha), $prof["cpf"]]);
                    } catch (Throwable $ex) {
                        // coluna ainda pequena (migração não executada): o login segue normalmente
                    }
                }

                // Hierarquia: administrador > coordenador > professor
                $tipo = $prof["administrador"] ? "administrador"
                      : ($prof["coordenador"] ? "coordenador" : "professor");

                iniciarSessaoUsuario([
                    "tipo" => $tipo,
                    "id"   => $prof["cpf"],   // valor exatamente como está no banco
                    "nome" => trim($prof["nome"]),
                    "area" => trim((string) ($prof["area"] ?? "")) ?: null,
                ]);
                header("Location: index.php");
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= asset("assets/css/login.css") ?>">
    <title>Entrar - CEBM</title>
</head>
<body class="login-page">

<main class="login-card">
    <header class="login-topo">
        <img src="assets/img/logo.jpg" alt="Logo CEBM" class="login-logo">
        <h1>Centro de Excelência Barão de Mauá</h1>
        <p class="login-sub">Sistema Acadêmico</p>
    </header>

    <div class="login-abas" role="tablist" aria-label="Tipo de acesso" data-ativa="<?= $modo ?>">
        <span class="aba-indicador" aria-hidden="true"></span>
        <button type="button" id="aba-funcionario" class="aba <?= $modo === "funcionario" ? "ativa" : "" ?>"
                role="tab" aria-selected="<?= $modo === "funcionario" ? "true" : "false" ?>"
                aria-controls="form-funcionario" tabindex="<?= $modo === "funcionario" ? "0" : "-1" ?>">Funcionário</button>
        <button type="button" id="aba-aluno" class="aba <?= $modo === "aluno" ? "ativa" : "" ?>"
                role="tab" aria-selected="<?= $modo === "aluno" ? "true" : "false" ?>"
                aria-controls="form-aluno" tabindex="<?= $modo === "aluno" ? "0" : "-1" ?>">Aluno</button>
    </div>

    <div class="paineis" id="paineis">
        <form method="POST" id="form-funcionario" role="tabpanel" aria-labelledby="aba-funcionario"
              class="painel <?= $modo === "funcionario" ? "ativo" : "" ?>" data-lado="esquerda">
            <?php if ($erro && $modo === "funcionario"): ?>
                <div class="erro" role="alert"><?= e($erro) ?></div>
            <?php endif; ?>

            <input type="hidden" name="tipo" value="funcionario">
            <label for="cpf">CPF</label>
            <input type="text" id="cpf" name="cpf" inputmode="numeric" autocomplete="username"
                   placeholder="000.000.000-00" maxlength="14" data-mascara="cpf"
                   value="<?= $modo === "funcionario" ? e($cpfEnviado) : "" ?>" required>

            <label for="senha">Senha</label>
            <input type="password" id="senha" name="senha" autocomplete="current-password" required>

            <button type="submit">Entrar</button>
            <p class="login-dica">Administradores, coordenadores e professores.</p>
        </form>

        <form method="POST" id="form-aluno" role="tabpanel" aria-labelledby="aba-aluno"
              class="painel <?= $modo === "aluno" ? "ativo" : "" ?>" data-lado="direita">
            <?php if ($erro && $modo === "aluno"): ?>
                <div class="erro" role="alert"><?= e($erro) ?></div>
            <?php endif; ?>

            <input type="hidden" name="tipo" value="aluno">
            <label for="matricula">Matrícula</label>
            <input type="text" id="matricula" name="matricula" inputmode="numeric"
                   placeholder="Digite sua matrícula" data-mascara="digitos"
                   maxlength="<?= e($limiteMatricula) ?>" pattern="[0-9]{1,<?= e($limiteMatricula) ?>}"
                   value="<?= $modo === "aluno" ? e($matriculaEnviada) : "" ?>" required>

            <button type="submit">Ver meu boletim</button>
            <p class="login-dica">Use o número da matrícula que consta no seu cadastro.</p>
        </form>
    </div>
</main>

<script src="<?= asset("assets/js/campos.js") ?>" defer></script>
<script src="<?= asset("assets/js/login.js") ?>"></script>
</body>
</html>
