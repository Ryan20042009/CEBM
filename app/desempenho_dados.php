<?php
/**
 * Os mesmos filtros e o mesmo cálculo alimentam o painel e o PDF.
 * As opções vêm apenas dos diários visíveis ao perfil autenticado.
 */
function filtrosDesempenho(PDO $pdo, array $usuario, array $consulta): array
{
    [$escopo, $parametros] = filtroDiariosVisiveis($usuario);
    $areaSql = "TRIM(COALESCE(di.area, ''))";
    $filtros = [
        "area" => ["rotulo" => "Área", "todos" => "Todas as áreas", "sql" => $areaSql, "opcoes" => []],
        "disciplina" => ["rotulo" => "Disciplina", "todos" => "Todas as disciplinas", "sql" => "di.iddisciplina", "opcoes" => []],
        "ano" => ["rotulo" => "Ano letivo", "todos" => "Todos os anos", "sql" => "t.ano", "opcoes" => []],
        "idturma" => ["rotulo" => "Turma", "todos" => "Todas as turmas", "sql" => "t.idturma", "opcoes" => []],
        "unidade" => ["rotulo" => "Unidade", "todos" => "Todas as unidades", "sql" => "d.unidade", "opcoes" => []],
    ];
    $stmt = $pdo->prepare(
        "SELECT DISTINCT $areaSql AS area, di.iddisciplina, TRIM(di.nome) AS disciplina, d.unidade,
                t.idturma, t.ano, CONCAT_WS(' ', TRIM(s.descricao), TRIM(t.descricao)) AS turma
         FROM diario d
         INNER JOIN disciplina di ON di.iddisciplina = d.iddisciplina
         INNER JOIN turma t ON t.idturma = d.idturma
         INNER JOIN serie s ON s.idserie = t.idserie
         WHERE $escopo
         ORDER BY t.ano DESC, turma, disciplina, d.unidade"
    );
    $stmt->execute($parametros);
    while ($linha = $stmt->fetch()) {
        $area = nomeAreaDesempenho($linha["area"]);
        $filtros["area"]["opcoes"]["a:" . $linha["area"]] = $area;
        $filtros["disciplina"]["opcoes"][$linha["iddisciplina"]] = $linha["disciplina"] . " · " . $area;
        $filtros["ano"]["opcoes"][$linha["ano"]] = (string) $linha["ano"];
        $filtros["idturma"]["opcoes"][$linha["idturma"]] = $linha["turma"] . " · " . $linha["ano"];
        $filtros["unidade"]["opcoes"][$linha["unidade"]] = $linha["unidade"] . "ª unidade";
    }
    asort($filtros["area"]["opcoes"], SORT_NATURAL | SORT_FLAG_CASE);
    asort($filtros["disciplina"]["opcoes"], SORT_NATURAL | SORT_FLAG_CASE);
    ksort($filtros["unidade"]["opcoes"], SORT_NUMERIC);

    $ativos = [];
    foreach ($filtros as $nome => &$filtro) {
        $valor = $consulta[$nome] ?? "";
        if (($nome === "idturma" || $nome === "unidade") && $valor === "0") {
            $valor = ""; // Links antigos do PDF usavam 0 para a opção “todas”.
        }
        if (!is_string($valor)) {
            erroHttp(400, "Os filtros precisam ser escolhidos no formulário.", "graficos.php");
        }
        if ($valor !== "" && !isset($filtro["opcoes"][$valor])) {
            erroHttp(422, "Um dos filtros selecionados não está disponível para este relatório.", "graficos.php");
        }
        $filtro["valor"] = $valor;
        if ($valor !== "") {
            $escopo .= " AND " . $filtro["sql"] . " = ?";
            $parametros[] = $nome === "area" ? substr($valor, 2) : $valor;
            $ativos[$nome] = $valor;
        }
    }
    unset($filtro);
    return [$filtros, $escopo, $parametros, $ativos];
}

function nomeAreaDesempenho(string $area): string
{
    return $area === "" ? "Sem área cadastrada" : $area;
}

function escopoDesempenho(array $usuario): string
{
    return match ($usuario["tipo"]) {
        "administrador" => "Todos os diários",
        "coordenador" => !empty($usuario["area"])
            ? "Diários da área " . $usuario["area"] . " e sob sua responsabilidade"
            : "Diários sob sua responsabilidade",
        default => "Diários sob sua responsabilidade",
    };
}

function somarDesempenho(array &$grupo, bool $novoDiario, bool $temAluno, ?float $nota): void
{
    $grupo["diarios"] += (int) $novoDiario;
    $grupo["previstos"] += (int) $temAluno;
    if ($nota !== null) {
        $grupo["lancados"]++;
        $grupo["soma"] += $nota;
        $grupo["abaixo"] += (int) ($nota < MEDIA_MINIMA);
    }
}

function dadosDesempenho(PDO $pdo, string $escopo, array $parametros, bool $detalhar = false): array
{
    $base = ["diarios" => 0, "previstos" => 0, "lancados" => 0, "soma" => 0.0, "abaixo" => 0];
    $geral = $base;
    $areas = $disciplinas = $diarios = $abaixo = [];
    $stmt = $pdo->prepare(
        "SELECT d.iddiario, d.unidade, di.iddisciplina, TRIM(di.nome) AS disciplina,
                TRIM(COALESCE(di.area, '')) AS area, t.ano,
                CONCAT_WS(' ', TRIM(s.descricao), TRIM(t.descricao)) AS turma,
                TRIM(p.nome) AS professor, a.matricula, TRIM(a.nome) AS aluno,
                av.simulado, av.recuperacao, av.flexivel1, av.flexivel2,
                av.flexivel3, av.flexivel4, av.flexivel5, av.observacao
         FROM diario d
         INNER JOIN disciplina di ON di.iddisciplina = d.iddisciplina
         INNER JOIN turma t ON t.idturma = d.idturma
         INNER JOIN serie s ON s.idserie = t.idserie
         LEFT JOIN professor p ON p.cpf = d.cpf
         LEFT JOIN aluno a ON a.idturma = d.idturma AND a.ativo = 1
         LEFT JOIN avaliacoes av ON av.iddiario = d.iddiario AND av.matricula = a.matricula
         WHERE $escopo
         ORDER BY t.ano DESC, turma, disciplina, d.unidade, d.iddiario, aluno"
    );
    $stmt->execute($parametros);
    $ultimoDiario = null;
    while ($linha = $stmt->fetch()) {
        $id = $linha["iddiario"];
        $novo = $id !== $ultimoDiario;
        $ultimoDiario = $id;
        $area = $linha["area"];
        $disciplina = $linha["iddisciplina"];
        $nomeArea = nomeAreaDesempenho($area);
        $areas[$area] ??= ["rotulo" => $nomeArea] + $base;
        $disciplinas[$disciplina] ??= ["rotulo" => $linha["disciplina"], "area" => $nomeArea] + $base;

        $temAluno = $linha["matricula"] !== null;
        $nota = $temAluno && temNota($linha) ? mediaAluno($linha) : null;
        somarDesempenho($geral, $novo, $temAluno, $nota);
        somarDesempenho($areas[$area], $novo, $temAluno, $nota);
        somarDesempenho($disciplinas[$disciplina], $novo, $temAluno, $nota);

        if ($detalhar) {
            $dadosDiario = [
                "disciplina" => $linha["disciplina"], "area" => $nomeArea,
                "turma" => $linha["turma"], "ano" => $linha["ano"], "unidade" => $linha["unidade"],
                "professor" => $linha["professor"] ?? "",
            ];
            $diarios[$id] ??= $dadosDiario + $base;
            somarDesempenho($diarios[$id], $novo, $temAluno, $nota);
            if ($nota !== null && $nota < MEDIA_MINIMA) {
                $abaixo[] = $dadosDiario + [
                    "matricula" => $linha["matricula"], "aluno" => $linha["aluno"],
                    "nota" => $nota, "observacao" => trim($linha["observacao"] ?? ""),
                ];
            }
        }
    }
    $porNome = fn($a, $b) => strnatcasecmp($a["rotulo"], $b["rotulo"])
        ?: strnatcasecmp($a["area"] ?? "", $b["area"] ?? "");
    uasort($areas, $porNome);
    uasort($disciplinas, $porNome);
    return [$geral, $areas, $disciplinas, $diarios, $abaixo];
}

function mediaDesempenho(array $grupo): ?float
{
    return $grupo["lancados"] ? $grupo["soma"] / $grupo["lancados"] : null;
}

function percentualDesempenho(int $parte, int $total): ?float
{
    return $total ? 100 * $parte / $total : null;
}

function numDesempenho(?float $valor, int $casas = 2, string $sufixo = ""): string
{
    return $valor === null ? "—" : number_format($valor, $casas, ",", ".") . $sufixo;
}

function setoresDesempenho(array $grupo): array
{
    return [
        ["titulo" => "Lançamento de notas", "base" => "Alunos ativos por diário", "semDados" => "Nenhum aluno ativo neste recorte.",
            "partes" => [
                ["rotulo" => "Com nota", "valor" => $grupo["lancados"], "cor" => [25, 94, 82]],
                ["rotulo" => "Sem nota", "valor" => $grupo["previstos"] - $grupo["lancados"], "cor" => [180, 111, 33]],
            ]],
        ["titulo" => "Resultados das notas lançadas", "base" => "Apenas alunos com nota no diário", "semDados" => "Ainda não há notas lançadas.",
            "partes" => [
                ["rotulo" => numDesempenho(MEDIA_MINIMA) . " ou mais", "valor" => $grupo["lancados"] - $grupo["abaixo"], "cor" => [25, 94, 82]],
                ["rotulo" => "Abaixo de " . numDesempenho(MEDIA_MINIMA), "valor" => $grupo["abaixo"], "cor" => [166, 52, 68]],
            ]],
    ];
}
