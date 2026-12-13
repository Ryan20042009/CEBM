<?php
function dadosBoletim(PDO $pdo, array $usuario): array
{
    $stmt = $pdo->prepare(
        "SELECT a.matricula, TRIM(a.nome) AS nome,
                s.descricao AS serie, t.descricao AS turma, t.ano
         FROM aluno a
         INNER JOIN turma t ON t.idturma = a.idturma
         INNER JOIN serie s ON s.idserie = t.idserie
         WHERE a.matricula = ?"
    );
    $stmt->execute([$usuario["id"]]);
    $aluno = $stmt->fetch();
    if (!$aluno) {
        encerrarSessao();
        header("Location: login.php");
        exit;
    }

    $stmt = $pdo->prepare(
        "SELECT d.unidade, d.iddisciplina, TRIM(di.nome) AS disciplina, TRIM(p.nome) AS professor,
                av.simulado, av.recuperacao, av.flexivel1, av.flexivel2, av.flexivel3,
                av.flexivel4, av.flexivel5, av.observacao
         FROM aluno a
         INNER JOIN diario d ON d.idturma = a.idturma
         INNER JOIN disciplina di ON di.iddisciplina = d.iddisciplina
         LEFT JOIN professor p ON p.cpf = d.cpf
         LEFT JOIN avaliacoes av ON av.iddiario = d.iddiario AND av.matricula = a.matricula
         WHERE a.matricula = ?
         ORDER BY d.unidade, di.nome, d.iddiario"
    );
    $stmt->execute([$aluno["matricula"]]);

    $porUnidade = $resumo = [];
    while ($linha = $stmt->fetch()) {
        $unidade = $linha["unidade"];
        $idDisciplina = $linha["iddisciplina"];
        $porUnidade[$unidade][] = $linha;
        $resumo[$idDisciplina]["nome"] = $linha["disciplina"];
        $resumo[$idDisciplina]["notas"][$unidade] = temNota($linha) ? mediaAluno($linha) : null;
    }
    uasort($resumo, fn($a, $b) => strnatcasecmp($a["nome"], $b["nome"]));
    return [$aluno, $porUnidade, $resumo, array_keys($porUnidade)];
}

function notaBoletim($valor): string
{
    return $valor === null || $valor === "" ? "—" : number_format((float) $valor, 2, ",", ".");
}
