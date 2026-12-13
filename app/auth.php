<?php
/**
 * Autenticação e autorização do sistema.
 *
 * Perfis (campo "tipo" na sessão):
 *   administrador -> acesso total
 *   coordenador   -> vê os diários da sua área; edita só onde é o professor
 *   professor     -> vê e edita só os diários em que é o responsável
 *   aluno         -> vê apenas o próprio boletim
 *
 * Uso nas páginas:
 *   require __DIR__ . "/app/auth.php";
 *   exigirLogin(["administrador"]);   // lista de perfis permitidos
 */
require_once dirname(__DIR__) . "/config/conexao.php";

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        "httponly" => true,
        "samesite" => "Lax",
    ]);
    session_start();
}

const PERFIS_FUNCIONARIO = ["administrador", "coordenador", "professor"];

/* ---------------------------------------------------------------- *
 *  Sessão
 * ---------------------------------------------------------------- */

/** URL de um arquivo estático com versão (muda quando o arquivo muda, evitando cache antigo). */
function asset(string $arquivo): string
{
    $caminho = dirname(__DIR__) . "/" . $arquivo;
    return $arquivo . (is_file($caminho) ? "?v=" . filemtime($caminho) : "");
}

function usuarioAtual(): ?array
{
    return $_SESSION["usuario"] ?? null;
}

function iniciarSessaoUsuario(array $usuario): void
{
    session_regenerate_id(true); // evita fixação de sessão
    $_SESSION["usuario"] = $usuario;
}

function encerrarSessao(): void
{
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $p = session_get_cookie_params();
        setcookie(session_name(), "", time() - 42000, $p["path"], $p["domain"], $p["secure"], $p["httponly"]);
    }
    session_destroy();
}

function paginaInicial(string $tipo): string
{
    return $tipo === "aluno" ? "boletim.php" : "index.php";
}

function rotuloPerfil(string $tipo): string
{
    return [
        "administrador" => "Administrador",
        "coordenador"   => "Coordenador",
        "professor"     => "Professor",
        "aluno"         => "Aluno",
    ][$tipo] ?? $tipo;
}

/* ---------------------------------------------------------------- *
 *  Guardas de acesso
 * ---------------------------------------------------------------- */

/** Exige login e (opcionalmente) um dos perfis informados. */
function exigirLogin(array $perfisPermitidos = []): array
{
    $usuario = usuarioAtual();

    if (!$usuario) {
        if (requisicaoDeNota()) {
            erroHttp(403, "Sua sessão expirou. Entre novamente para salvar as notas.", "login.php");
        }
        header("Location: login.php");
        exit;
    }

    if ($perfisPermitidos && !in_array($usuario["tipo"], $perfisPermitidos, true)) {
        negarAcesso($usuario);
    }

    return $usuario;
}

function negarAcesso(array $usuario): void
{
    erroHttp(403, "Seu perfil (" . rotuloPerfil($usuario["tipo"]) . ") não tem permissão para acessar esta página.",
        paginaInicial($usuario["tipo"]));
}

/** Barra com nome, perfil e botão Sair (para usar dentro do <header>). */
function barraUsuario(): void
{
    $u = usuarioAtual();
    if (!$u) {
        return;
    }
    $detalhe = rotuloPerfil($u["tipo"]);
    if ($u["tipo"] === "coordenador" && !empty($u["area"])) {
        $detalhe .= " · " . $u["area"];
    }
    echo '<div class="usuario-info"><span><i class="fa-solid fa-circle-user"></i> '
       . e($u["nome"]) . ' <small>(' . e($detalhe) . ')</small></span>'
       . '<a href="logout.php" class="header-link">Sair</a></div>';
}

/* ---------------------------------------------------------------- *
 *  Senhas (funcionários)
 * ---------------------------------------------------------------- */

/** Aceita hash moderno e também senha antiga em texto puro (legado). */
function senhaConfere(string $digitada, string $salva): bool
{
    if (!empty(password_get_info($salva)["algo"])) {
        return password_verify($digitada, $salva);
    }
    return hash_equals($salva, $digitada);
}

function precisaAtualizarHash(string $salva): bool
{
    return empty(password_get_info($salva)["algo"])
        || password_needs_rehash($salva, PASSWORD_DEFAULT);
}

function gerarHashSenha(string $senha): string
{
    return password_hash($senha, PASSWORD_DEFAULT);
}

function somenteDigitos(string $valor): string
{
    return preg_replace("/\D/", "", $valor);
}

const LIMITE_SENHA_BYTES = 72; // Limite do bcrypt, usado por PASSWORD_DEFAULT.

function senhaDentroDoLimite(string $senha): bool
{
    return strlen($senha) <= LIMITE_SENHA_BYTES && !str_contains($senha, "\0");
}

function limiteCampoBanco(PDO $pdo, string $tabela, string $coluna, int $padrao): int
{
    $stmt = $pdo->prepare(
        "SELECT COALESCE(CHARACTER_MAXIMUM_LENGTH, NUMERIC_PRECISION)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = LOWER(?) AND COLUMN_NAME = ?
         LIMIT 1"
    );
    $stmt->execute([$tabela, $coluna]);
    $limite = (int) $stmt->fetchColumn();
    return $limite > 0 ? min($limite, 65535) : $padrao;
}

function textoDentroDoLimite($valor, int $limite, bool $obrigatorio = true): bool
{
    if (!is_string($valor) || ($obrigatorio && trim($valor) === "")) {
        return false;
    }
    $tamanho = preg_match_all('/./us', $valor);
    return $tamanho !== false && $tamanho <= $limite;
}

function matriculaValida($valor, int $limite): bool
{
    return is_string($valor) && $valor !== "" && strlen($valor) <= $limite
        && strspn($valor, "0123456789") === strlen($valor) && trim($valor, "0") !== "";
}

/* ---------------------------------------------------------------- *
 *  Permissões sobre diários
 * ---------------------------------------------------------------- */

/**
 * Retorna [$where, $params] com o filtro de diários que o usuário pode VER.
 * Espera os aliases: d = diario, di = disciplina.
 */
function filtroDiariosVisiveis(array $u): array
{
    switch ($u["tipo"]) {
        case "administrador":
            return ["1 = 1", []];

        case "coordenador":
            // Diários da sua área + os diários em que ele mesmo é o professor
            return ["(di.area = ? OR d.cpf = ?)", [(string) ($u["area"] ?? ""), $u["id"]]];

        default: // professor
            return ["d.cpf = ?", [$u["id"]]];
    }
}

/** O usuário pode EDITAR as avaliações deste diário? */
function podeEditarDiario(PDO $pdo, array $u, int $iddiario): bool
{
    if ($u["tipo"] === "administrador") {
        return true;
    }

    if (!in_array($u["tipo"], ["coordenador", "professor"], true)) {
        return false;
    }

    // Coordenador e professor: somente onde são o professor responsável
    $stmt = $pdo->prepare("SELECT 1 FROM diario WHERE iddiario = ? AND cpf = ? LIMIT 1");
    $stmt->execute([$iddiario, $u["id"]]);
    return (bool) $stmt->fetchColumn();
}

/* ---------------------------------------------------------------- *
 *  Cálculo da média (compartilhado por avaliacao.php e boletim.php)
 * ---------------------------------------------------------------- */

const MEDIA_MINIMA = 6.0;

function mediaAluno(array $aluno): float
{
    $principal = $aluno["recuperacao"] !== null
        ? (float) $aluno["recuperacao"]
        : (float) ($aluno["simulado"] ?? 0);

    return $principal + somaFlexiveis($aluno);
}

function somaFlexiveis(array $aluno): float
{
    $soma = 0;
    for ($i = 1; $i <= 5; $i++) {
        $soma += (float) ($aluno["flexivel$i"] ?? 0);
    }
    return $soma;
}

function temNota(array $aluno): bool
{
    foreach (["simulado", "recuperacao", "flexivel1", "flexivel2", "flexivel3", "flexivel4", "flexivel5"] as $c) {
        if (($aluno[$c] ?? null) !== null) {
            return true;
        }
    }
    return false;
}
