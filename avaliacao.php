<?php
require __DIR__ . "/app/auth.php";

// Aluno não acessa esta página (tem o boletim)
$usuario = exigirLogin(PERFIS_FUNCIONARIO);

$camposNotas = [
    "simulado", "recuperacao",
    "flexivel1", "flexivel2", "flexivel3", "flexivel4", "flexivel5"
];
$camposPermitidos = array_merge($camposNotas, ["observacao"]);
$limiteObservacao = limiteCampoBanco($pdo, "avaliacoes", "observacao", 255);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    header("Content-Type: application/json; charset=UTF-8");

    try {
        $iddiario = filter_var($_POST["iddiario"] ?? "", FILTER_VALIDATE_INT);
        $matricula = filter_var($_POST["matricula"] ?? "", FILTER_VALIDATE_INT);
        $campo = $_POST["campo"] ?? "";
        $valor = $_POST["valor"] ?? "";

        if ($iddiario <= 0 || $matricula <= 0) {
            throw new DomainException("Diário ou matrícula inválidos.", 422);
        }

        // A gestão de diários usa o mesmo bloqueio para editar ou excluir.
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT idturma FROM diario WHERE iddiario = ? FOR UPDATE");
        $stmt->execute([$iddiario]);
        $idturma = $stmt->fetchColumn();
        if ($idturma === false) {
            throw new DomainException("Diário de classe não encontrado.", 404);
        }

        // Autorização: só edita quem é o professor do diário (ou o administrador)
        if (!podeEditarDiario($pdo, $usuario, $iddiario)) {
            throw new DomainException("Você não tem permissão para editar as avaliações deste diário.", 403);
        }

        $stmt = $pdo->prepare("SELECT 1 FROM aluno WHERE matricula = ? AND idturma = ? AND ativo = 1");
        $stmt->execute([$matricula, $idturma]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException("O aluno não está ativo na turma deste diário.", 422);
        }

        if (!in_array($campo, $camposPermitidos, true)) {
            throw new DomainException("Campo inválido.", 422);
        }

        if ($campo === "observacao") {
            if (!textoDentroDoLimite($valor, $limiteObservacao, false)) {
                throw new DomainException("A observação pode ter até $limiteObservacao caracteres.", 422);
            }
            $valorBanco = trim($valor);
        } elseif ($valor === "") {
            $valorBanco = null;
        } else {
            if (!is_string($valor) || !preg_match('/\A(?:[0-9]+(?:[.,][0-9]{0,2})?|[.,][0-9]{1,2})\z/', $valor)) {
                throw new DomainException("Digite uma nota com até duas casas decimais.", 422);
            }
            $valorBanco = (float) str_replace(",", ".", $valor);
            if ($valorBanco > 5) {
                throw new DomainException("Bloqueado: a nota deve estar entre 0 e 5.", 422);
            }
        }

        if (in_array($campo, array_slice($camposNotas, 2), true)) {
            $stmt = $pdo->prepare(
                "SELECT flexivel1, flexivel2, flexivel3, flexivel4, flexivel5
                 FROM avaliacoes WHERE iddiario = ? AND matricula = ? LIMIT 1"
            );
            $stmt->execute([$iddiario, $matricula]);
            $dados = $stmt->fetch() ?: [];

            $soma = 0;
            for ($i = 1; $i <= 5; $i++) {
                $nome = "flexivel$i";
                $nota = $nome === $campo ? $valorBanco : ($dados[$nome] ?? null);
                if ($nota !== null && $nota !== "") {
                    $soma += (float) $nota;
                }
            }

            // round(): evita que 2.5 + 2.5 + 0.1 - 0.1 etc. estourem por erro de ponto flutuante
            if (round($soma, 2) > 5) {
                $sobra = max(0, round(5 - ($soma - ($valorBanco ?? 0)), 2));
                throw new DomainException(
                    "Bloqueado: a soma das avaliações flexíveis não pode ultrapassar 5. "
                    . "Máximo permitido para este campo: " . number_format($sobra, 2, ",", ".") . ".",
                    422
                );
            }
        }

        $stmt = $pdo->prepare(
            "SELECT idavaliacoes FROM avaliacoes
             WHERE iddiario = ? AND matricula = ? LIMIT 1"
        );
        $stmt->execute([$iddiario, $matricula]);
        $id = $stmt->fetchColumn();

        if ($id) {
            $sql = "UPDATE avaliacoes SET `$campo` = ? WHERE idavaliacoes = ?";
            $pdo->prepare($sql)->execute([$valorBanco, $id]);
        } else {
            $sql = "INSERT INTO avaliacoes (iddiario, matricula, `$campo`) VALUES (?, ?, ?)";
            $pdo->prepare($sql)->execute([$iddiario, $matricula, $valorBanco]);
        }

        $pdo->commit();
        echo json_encode(["sucesso" => true, "mensagem" => "Salvo com sucesso."]);
    } catch (DomainException $e) {
        http_response_code($e->getCode());
        echo json_encode(["sucesso" => false, "mensagem" => $e->getMessage()]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        tratarErroInesperado($e);
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
    exit;
}

$iddiarioSelecionado = !empty($_GET["iddiario"]) ? exigirIdPositivo($_GET["iddiario"]) : 0;

[$filtro, $paramsFiltro] = filtroDiariosVisiveis($usuario);

$stmt = $pdo->prepare(
    "SELECT d.iddiario, d.idturma, d.unidade, d.cpf, d.iddisciplina, t.ano,
            di.nome AS disciplina, t.descricao AS turma,
            s.descricao AS serie, p.nome AS professor
     FROM diario d
     INNER JOIN disciplina di ON di.iddisciplina = d.iddisciplina
     INNER JOIN turma t ON t.idturma = d.idturma
     INNER JOIN serie s ON s.idserie = t.idserie
     LEFT JOIN professor p ON p.cpf = d.cpf
     WHERE $filtro
     ORDER BY t.ano DESC, t.descricao, di.nome, d.unidade"
);
$stmt->execute($paramsFiltro);
$diarios = $stmt->fetchAll();

// Marca em cada diário se o usuário pode editar (usado no select e na tabela)
$ehAdmin = $usuario["tipo"] === "administrador";
foreach ($diarios as &$dia) {
    $dia["editavel"] = $ehAdmin || (string) $dia["cpf"] === (string) $usuario["id"];
}
unset($dia);

// O diário só vale se estiver entre os que o usuário pode ver
$diarioSelecionado = $ultimoDiario = null;
foreach ($diarios as $diario) {
    $id = (int) $diario["iddiario"];
    if ($id === $iddiarioSelecionado) {
        $diarioSelecionado = $diario;
    }
    if ($id === ($_SESSION["ultimo_diario_edicao"] ?? null) && $diario["editavel"]) {
        $ultimoDiario = $diario;
    }
}
if ($iddiarioSelecionado && !$diarioSelecionado) {
    erroHttp(404, "Este diário não está disponível para o seu perfil.", "avaliacao.php");
}
$podeEditar = $diarioSelecionado !== null && $diarioSelecionado["editavel"];

$alunos = [];
$comNota = $abaixo = 0;
if ($podeEditar) {
    $_SESSION["ultimo_diario_edicao"] = $iddiarioSelecionado;
}
if ($diarioSelecionado) {
    $sql = $pdo->prepare(
        "SELECT a.matricula, TRIM(a.nome) AS nome,
                av.simulado, av.recuperacao,
                av.flexivel1, av.flexivel2, av.flexivel3,
                av.flexivel4, av.flexivel5, av.observacao
         FROM diario d
         INNER JOIN aluno a ON a.idturma = d.idturma
         LEFT JOIN avaliacoes av
             ON av.iddiario = d.iddiario AND av.matricula = a.matricula
         WHERE d.iddiario = ? AND a.ativo = 1
         ORDER BY a.nome"
    );
    $sql->execute([$iddiarioSelecionado]);
    $alunos = $sql->fetchAll();
    foreach ($alunos as $aluno) {
        if (temNota($aluno)) {
            $comNota++;
            $abaixo += (int) (mediaAluno($aluno) < MEDIA_MINIMA);
        }
    }
    $linkDesempenho = "graficos.php?" . http_build_query([
        "idturma" => $diarioSelecionado["idturma"],
        "disciplina" => $diarioSelecionado["iddisciplina"],
        "unidade" => $diarioSelecionado["unidade"],
    ]);
}

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= asset("assets/css/style.css") ?>">
    <link rel="stylesheet" href="<?= asset("assets/css/pesquisa.css") ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link rel="stylesheet" href="<?= asset("assets/css/avaliacao.css") ?>">
    <title>Avaliações</title>
</head>
<body>
<header>
    <a href="index.php"><img src="assets/img/images.png" alt="Início"></a>
    <?php barraUsuario(); ?>
</header>

<div class="pagina-titulo">
    <h1>Avaliações</h1>
    <?php if ($ehAdmin): ?>
        <a href="diario.php">Gerenciar diários de classe</a>
    <?php endif; ?>
</div>

<form method="GET" action="avaliacao.php" class="form-diario" id="form-diario">
    <label for="iddiario">Diário</label>
    <select name="iddiario" id="iddiario" data-pesquisa required>
        <option value="">Selecione um diário</option>
        <?php foreach ($diarios as $diario): ?>
            <option value="<?= e($diario["iddiario"]) ?>"
                <?= $iddiarioSelecionado === (int) $diario["iddiario"] ? "selected" : "" ?>>
                <?= e(trim($diario["disciplina"]) . " · " . trim($diario["serie"]) . " " . trim($diario["turma"]) .
                    " · " . $diario["unidade"] . "ª unidade · " . $diario["ano"] .
                    ($diario["editavel"] ? "" : " (somente leitura)")) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button id="abrir-diario" type="submit">Abrir diário</button>
    <?php if (!$diarioSelecionado && $ultimoDiario): ?>
        <a href="avaliacao.php?iddiario=<?= e($ultimoDiario["iddiario"]) ?>">
            Retomar último diário: <?= e($ultimoDiario["disciplina"]) ?> · <?= e($ultimoDiario["serie"] . " " . $ultimoDiario["turma"]) ?>
            · <?= e($ultimoDiario["unidade"]) ?>ª unidade · <?= e($ultimoDiario["ano"]) ?>
        </a>
    <?php endif; ?>
</form>

<?php if (!$diarios): ?>
    <p class="aviso">Nenhum diário disponível para o seu perfil.</p>
<?php endif; ?>

<?php if ($diarioSelecionado): ?>
    <section class="diario-contexto pagina-titulo" aria-labelledby="diario-contexto-titulo">
        <div>
            <h2 id="diario-contexto-titulo"><?= e(trim($diarioSelecionado["disciplina"])) ?></h2>
            <p><?= e($diarioSelecionado["serie"] . " " . $diarioSelecionado["turma"]) ?> ·
                <?= e($diarioSelecionado["unidade"]) ?>ª unidade · <?= e($diarioSelecionado["ano"]) ?></p>
            <p>Professor responsável: <?= e(trim($diarioSelecionado["professor"] ?? "") ?: "—") ?></p>
        </div>
        <a href="<?= e($linkDesempenho) ?>" class="cancelar">Desempenho deste diário</a>
    </section>

    <?php if (!$podeEditar): ?>
        <p class="aviso">
            <i class="fa-solid fa-lock"></i>
            Modo somente leitura: você pode visualizar este diário, mas não editar as avaliações.
        </p>
    <?php endif; ?>

    <?php if ($alunos): ?>
        <section id="painel-avaliacao" class="painel-avaliacao"
                 data-diario="<?= e($iddiarioSelecionado) ?>" data-media-minima="<?= e(MEDIA_MINIMA) ?>">
            <dl class="avaliacao-resumo">
                <div><dt>Alunos ativos</dt><dd><?= count($alunos) ?></dd></div>
                <div><dt>Com nota</dt><dd id="total-com-nota"><?= $comNota ?></dd></div>
                <div><dt>Sem nota</dt><dd id="total-sem-nota"><?= count($alunos) - $comNota ?></dd></div>
                <div><dt>Abaixo de <?= number_format(MEDIA_MINIMA, 2, ",", ".") ?></dt><dd id="total-abaixo"><?= $abaixo ?></dd></div>
            </dl>
            <div class="avaliacao-filtros" id="avaliacao-filtros" hidden>
                <div class="campo-arquivo">
                    <label for="buscar-aluno">Buscar aluno</label>
                    <input type="search" id="buscar-aluno" placeholder="Nome ou matrícula">
                </div>
                <div class="campo-arquivo">
                    <label for="situacao-nota">Situação da nota</label>
                    <select id="situacao-nota">
                        <option value="">Todos os alunos</option>
                        <option value="sem-nota">Sem nota</option>
                        <option value="abaixo">Abaixo da média</option>
                        <option value="na-media">Na média ou acima</option>
                    </select>
                </div>
                <p id="total-visiveis" role="status"></p>
            </div>
            <?php if ($podeEditar): ?>
                <div class="avaliacao-salvamento">
                    <p id="estado-salvamento" role="status">As alterações são salvas ao sair do campo.</p>
                    <button type="button" id="salvar-pendencias" hidden>Salvar alterações pendentes</button>
                </div>
            <?php endif; ?>
            <p id="avaliacao-vazia" class="aviso" hidden>Nenhum aluno corresponde à busca e ao filtro.</p>
            <div class="avaliacao-rolagem" role="region" aria-label="Tabela de notas" tabindex="0" id="tabela-rolagem">
        <table class="avaliacao-tabela">
            <thead>
                <tr>
                    <th scope="col" class="avaliacao-aluno">Aluno / matrícula</th>
                    <th>Simulado</th>
                    <th>Recuperação</th>
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                        <th>Flexível <?= $i ?></th>
                    <?php endfor; ?>
                    <th>Média</th>
                    <th>Observação</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($alunos as $aluno): ?>
                <tr data-aluno data-situacao="<?= !temNota($aluno) ? "sem-nota" : (mediaAluno($aluno) < MEDIA_MINIMA ? "abaixo" : "na-media") ?>">
                    <th scope="row" class="avaliacao-aluno">
                        <span><?= e($aluno["nome"]) ?></span>
                        <small><?= e($aluno["matricula"]) ?></small>
                    </th>

                    <?php foreach (["simulado", "recuperacao"] as $campo): ?>
                        <td>
                            <input type="number" class="campo-nota"
                                data-matricula="<?= e($aluno["matricula"]) ?>"
                                data-campo="<?= $campo ?>"
                                aria-label="<?= e(($campo === "simulado" ? "Simulado" : "Recuperação") . " de " . $aluno["nome"]) ?>"
                                value="<?= $aluno[$campo] !== null ? e($aluno[$campo]) : "" ?>"
                                inputmode="decimal" min="0" max="5" step="0.01"
                                <?= $podeEditar ? "" : "readonly" ?>>
                        </td>
                    <?php endforeach; ?>

                    <?php for ($i = 1; $i <= 5; $i++): ?>
                        <?php $campo = "flexivel$i"; ?>
                        <td>
                            <input type="number" class="campo-nota"
                                data-matricula="<?= e($aluno["matricula"]) ?>"
                                data-campo="<?= $campo ?>"
                                aria-label="<?= e("Flexível " . $i . " de " . $aluno["nome"]) ?>"
                                value="<?= $aluno[$campo] !== null ? e($aluno[$campo]) : "" ?>"
                                inputmode="decimal" min="0" max="5" step="0.01"
                                <?= $podeEditar ? "" : "readonly" ?>>
                        </td>
                    <?php endfor; ?>

                    <td><span class="media"><?= temNota($aluno) ? number_format(mediaAluno($aluno), 2, ",", ".") : "—" ?></span></td>

                    <td>
                        <input type="text" class="campo-nota"
                            data-matricula="<?= e($aluno["matricula"]) ?>"
                            data-campo="observacao" aria-label="<?= e("Observação de " . $aluno["nome"]) ?>" maxlength="<?= e($limiteObservacao) ?>"
                            value="<?= e($aluno["observacao"] ?? "") ?>"
                            <?= $podeEditar ? "" : "readonly" ?>>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
            </div>
        </section>
    <?php else: ?>
        <p>Nenhum aluno encontrado para esta turma.</p>
    <?php endif; ?>
<?php endif; ?>

<script src="<?= asset("assets/js/avaliacao.js") ?>" defer></script>
<script src="<?= asset("assets/js/pesquisa.js") ?>" defer></script>
</body>
</html>
