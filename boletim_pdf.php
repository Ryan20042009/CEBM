<?php
require __DIR__ . "/app/auth.php";
$usuario = exigirLogin(["aluno"]);
require __DIR__ . "/app/boletim_dados.php";
require __DIR__ . "/app/pdf_cebm.php";

[$aluno, $porUnidade, $resumo, $unidades] = dadosBoletim($pdo, $usuario);
$pdf = new PdfCEBM("Boletim escolar", "Matrícula " . $aluno["matricula"]);
$pdf->AddPage();
$pdf->titulo("Boletim de " . $aluno["nome"]);
$pdf->SetFont("Helvetica", "", 10);
$pdf->MultiCell(0, 5, textoPdf("Matrícula " . $aluno["matricula"] . " · " . $aluno["serie"] . " "
    . $aluno["turma"] . " · Ano letivo " . $aluno["ano"]));
$pdf->Ln(4);

if (!$resumo) {
    $pdf->MultiCell(0, 6, textoPdf("Nenhuma disciplina cadastrada para a sua turma ainda."));
} else {
    $colunas = [["Disciplina", 117, "L"]];
    foreach ($unidades as $unidade) {
        $colunas[] = [$unidade . "ª unidade", 160 / count($unidades), "C"];
    }
    $pdf->garantirEspaco(28);
    $pdf->titulo("Resumo por disciplina");
    $pdf->cabecalhoTabela($colunas);
    $zebra = false;
    foreach ($resumo as $dados) {
        $valores = [$dados["nome"]];
        foreach ($unidades as $unidade) {
            $valores[] = notaBoletim($dados["notas"][$unidade] ?? null);
        }
        $pdf->linhaTabela($colunas, $valores, $zebra);
        $zebra = !$zebra;
    }

    $colunas = [
        ["Disciplina", 44, "L"], ["Professor", 48, "L"], ["Simulado", 21, "C"], ["Recuperação", 25, "C"],
        ["Flexíveis", 21, "C"], ["Média", 18, "C"], ["Observação", 100, "L"],
    ];
    foreach ($porUnidade as $unidade => $disciplinas) {
        $pdf->Ln(5);
        $pdf->garantirEspaco(30);
        $pdf->titulo($unidade . "ª unidade — detalhamento");
        $pdf->cabecalhoTabela($colunas);
        foreach ($disciplinas as $i => $d) {
            $temNota = temNota($d);
            $pdf->linhaTabela($colunas, [
                $d["disciplina"], $d["professor"] ?? "—", notaBoletim($d["simulado"]), notaBoletim($d["recuperacao"]),
                $temNota ? notaBoletim(somaFlexiveis($d)) : "—",
                $temNota ? notaBoletim(mediaAluno($d)) : "—",
                $d["observacao"] === null || $d["observacao"] === "" ? "—" : $d["observacao"],
            ], $i % 2 === 0);
        }
    }
    $pdf->Ln(4);
    $pdf->garantirEspaco(14);
    $pdf->SetFont("Helvetica", "", 9);
    $pdf->MultiCell(0, 5, textoPdf("Média = nota do simulado (ou da recuperação, quando houver) + soma das avaliações flexíveis. "
        . "O traço indica que o campo ainda não foi preenchido."));
}

$pdf->exibir("boletim-" . $aluno["ano"] . ".pdf");
