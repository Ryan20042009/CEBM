<?php
function turmasParaDiario(PDO $pdo): array
{
    return $pdo->query(
        "SELECT t.idturma, CONCAT_WS(' - ', TRIM(s.descricao), TRIM(t.descricao), t.ano)
         FROM turma t
         INNER JOIN serie s ON s.idserie = t.idserie
         ORDER BY t.ano DESC, s.descricao, t.descricao"
    )->fetchAll(PDO::FETCH_KEY_PAIR);
}

function disciplinasParaDiario(PDO $pdo): array
{
    $stmt = $pdo->query(
        "SELECT iddisciplina, TRIM(COALESCE(area, '')) AS area,
                CONCAT_WS(' - ', TRIM(nome), NULLIF(TRIM(area), '')) AS rotulo
         FROM disciplina
         ORDER BY nome, area, iddisciplina"
    );
    return array_column($stmt->fetchAll(), null, "iddisciplina");
}

function professoresParaDiario(PDO $pdo): array
{
    return $pdo->query(
        "SELECT cpf, CONCAT_WS(' - ', TRIM(nome), NULLIF(TRIM(area), ''))
         FROM professor ORDER BY nome, cpf"
    )->fetchAll(PDO::FETCH_KEY_PAIR);
}

function bloquearTurmaDoDiario(PDO $pdo, string $idturma): void
{
    // Serializa criações e alterações de diários para a mesma turma.
    $stmt = $pdo->prepare("SELECT idturma FROM turma WHERE idturma = ? FOR UPDATE");
    $stmt->execute([$idturma]);
    if ($stmt->fetchColumn() === false) {
        throw new DomainException("A turma selecionada não está mais disponível.", 422);
    }
}
