<?php
require __DIR__ . "/app/auth.php";
require __DIR__ . "/app/desempenho_dados.php";
$usuario = exigirLogin(PERFIS_FUNCIONARIO);
require __DIR__ . "/app/pdf_cebm.php";

[$filtros, $escopo, $parametros, $ativos] = filtrosDesempenho($pdo, $usuario, $_GET);
[$geral, $areas, $disciplinas, $diarios, $abaixo] = dadosDesempenho($pdo, $escopo, $parametros, true);
$pendentes = $geral["previstos"] - $geral["lancados"];
$limite = numDesempenho(MEDIA_MINIMA);

class RelatorioPDF extends PdfCEBM
{
    public const ERRO = [166, 52, 68];
    public const OK = [25, 94, 82];

    /** Cartão de indicador (rótulo pequeno + valor grande). */
    public function indicador(float $x, float $y, float $w, string $rotulo, string $valor): void
    {
        $this->SetFillColor(...self::VINHO_CLARO);
        $this->Rect($x, $y, $w, 20, "F");
        $this->SetFillColor(...self::VINHO);
        $this->Rect($x, $y, 1.6, 20, "F");

        $this->SetXY($x + 5, $y + 3);
        $this->SetFont("Helvetica", "", 9);
        $this->SetTextColor(...self::CINZA);
        $this->Cell($w - 7, 4, textoPdf($rotulo), 0, 2);

        $this->SetFont("Helvetica", "B", 15);
        $this->SetTextColor(47, 52, 59);
        $this->Cell($w - 7, 9, textoPdf($valor), 0, 0);
        $this->SetTextColor(0);
    }

    private function setor(float $x, float $y, float $raio, float $de, float $ate, array $cor): void
    {
        $this->SetFillColor(...$cor);
        $caminho = sprintf("%.3F %.3F m", $x * $this->k, ($this->h - $y) * $this->k);
        $passos = (int) ceil(($ate - $de) / 3);
        for ($i = 0; $i <= $passos; $i++) {
            $angulo = deg2rad($de + ($ate - $de) * $i / $passos);
            $px = $x + $raio * sin($angulo);
            $py = $y - $raio * cos($angulo);
            $caminho .= sprintf(" %.3F %.3F l", $px * $this->k, ($this->h - $py) * $this->k);
        }
        $this->_out($caminho . " h f");
    }

    public function graficoSetores(float $x, float $y, array $grafico): void
    {
        $this->SetDrawColor(...self::BORDA);
        $this->Rect($x, $y, 136, 53);
        $this->SetXY($x + 5, $y + 3);
        $this->SetFont("Helvetica", "B", 11);
        $this->Cell(126, 5, textoPdf($grafico["titulo"]), 0, 2);
        $this->SetFont("Helvetica", "", 9.5);
        $this->SetTextColor(...self::CINZA);
        $this->Cell(126, 5, textoPdf($grafico["base"]));
        $this->SetTextColor(0);

        $total = array_sum(array_column($grafico["partes"], "valor"));
        if (!$total) {
            $this->SetXY($x + 5, $y + 24);
            $this->MultiCell(126, 5, textoPdf($grafico["semDados"]));
            return;
        }

        $angulo = 0.0;
        $legendaY = $y + 21;
        foreach ($grafico["partes"] as $parte) {
            if ($parte["valor"] > 0) {
                $fim = $angulo + 360 * $parte["valor"] / $total;
                $this->setor($x + 23, $y + 33, 15, $angulo, $fim, $parte["cor"]);
                $angulo = $fim;
            }
            $this->SetFillColor(...$parte["cor"]);
            $this->Rect($x + 45, $legendaY + 1, 3, 3, "F");
            $this->SetXY($x + 51, $legendaY);
            $this->SetFont("Helvetica", "", 9.5);
            $percentual = numDesempenho(percentualDesempenho($parte["valor"], $total), 1, "%");
            $this->Cell(80, 5, textoPdf($parte["rotulo"] . "  " . $parte["valor"] . " (" . $percentual . ")"));
            $legendaY += 11;
        }
    }

    private function eixoMedias(string $titulo): void
    {
        $this->titulo($titulo);
        $this->SetFont("Helvetica", "", 9);
        $this->SetTextColor(...self::CINZA);
        $this->Cell(0, 5, textoPdf("Escala de 0 a 10. A linha tracejada indica a referência de "
            . numDesempenho(MEDIA_MINIMA) . "."), 0, 1);
        $y = $this->GetY();
        $this->SetXY(91, $y);
        $this->Cell(6, 5, "0", 0, 0, "C");
        $this->SetXY(94 + 91 * MEDIA_MINIMA / 10 - 7, $y);
        $this->Cell(14, 5, numDesempenho(MEDIA_MINIMA), 0, 0, "C");
        $this->SetXY(182, $y);
        $this->Cell(6, 5, "10", 0, 0, "C");
        $this->SetY($y + 6);
        $this->SetTextColor(0);
    }

    public function graficoBarras(string $titulo, array $grupos): void
    {
        $this->garantirEspaco(31);
        $this->eixoMedias($titulo);
        foreach ($grupos as $grupo) {
            if ($this->GetY() + 9 > $this->PageBreakTrigger) {
                $this->AddPage();
                $this->eixoMedias($titulo . " (continuação)");
            }
            $y = $this->GetY();
            $media = mediaDesempenho($grupo);
            $rotulo = $grupo["rotulo"] . (isset($grupo["area"]) ? " (" . $grupo["area"] . ")" : "");
            $this->SetFont("Helvetica", "", 9);
            $this->Cell(81, 8, $this->cortar($rotulo, 81));
            $this->SetFillColor(231, 236, 240);
            $this->Rect(94, $y + 2.5, 91, 3, "F");
            if ($media !== null && $media > 0) {
                $this->SetFillColor(...($media < MEDIA_MINIMA ? self::ERRO : self::OK));
                $this->Rect(94, $y + 2.5, min(10, $media) / 10 * 91, 3, "F");
            }
            $meta = 94 + 91 * MEDIA_MINIMA / 10;
            $this->SetDrawColor(47, 52, 59);
            for ($marca = 1; $marca <= 6; $marca += 2) {
                $this->Line($meta, $y + $marca, $meta, $y + $marca + 1);
            }
            $this->SetXY(190, $y);
            $this->SetFont("Helvetica", "B", 9.5);
            $rotuloMedia = $media !== null ? numDesempenho($media) : ($grupo["previstos"] ? "Sem notas" : "Sem alunos");
            $this->Cell(23, 8, textoPdf($rotuloMedia));
            $this->SetFont("Helvetica", "", 9);
            $detalhe = $grupo["previstos"] ? $grupo["lancados"] . " de " . $grupo["previstos"] . " com nota" : "";
            if ($media !== null) {
                $detalhe .= " · " . $grupo["abaixo"] . " abaixo";
            }
            $this->Cell(74, 8, textoPdf($detalhe));
            $this->SetDrawColor(...self::BORDA);
            $this->Line(10, $y + 8, 287, $y + 8);
            $this->SetY($y + 8);
        }
        $this->Ln(4);
    }
}

$pdf = new RelatorioPDF("Relatório de desempenho acadêmico", "Gerado por " . $usuario["nome"]
    . " (" . rotuloPerfil($usuario["tipo"]) . ")");
$pdf->SetAuthor($usuario["nome"], true);
$pdf->AddPage();

$pdf->SetFont("Helvetica", "B", 16);
$pdf->SetTextColor(...RelatorioPDF::VINHO);
$pdf->Cell(0, 8, textoPdf("Resumo do desempenho"), 0, 1);
$pdf->SetFont("Helvetica", "", 10);
$pdf->SetTextColor(...RelatorioPDF::CINZA);
$pdf->MultiCell(0, 5, textoPdf(escopoDesempenho($usuario)));
$rotulos = [];
foreach ($ativos as $nome => $valor) {
    $rotulos[] = $filtros[$nome]["opcoes"][$valor];
}
$pdf->MultiCell(0, 5, textoPdf($rotulos ? implode(" · ", $rotulos) : "Todos os anos, turmas e unidades disponíveis"));
$pdf->SetTextColor(0);

if (!$geral["diarios"]) {
    $pdf->Ln(5);
    $pdf->SetFont("Helvetica", "", 12);
    $pdf->Cell(0, 8, textoPdf("Nenhum diário corresponde aos filtros deste relatório."), 0, 1);
    $pdf->exibir("relatorio-desempenho.pdf");
    exit;
}

$pdf->Ln(4);
$y = $pdf->GetY();
$indicadores = [
    ["Média das notas lançadas", $geral["lancados"] ? numDesempenho(mediaDesempenho($geral)) . " / 10" : "Sem notas"],
    ["Abaixo de " . $limite, $geral["lancados"] ? $geral["abaixo"] . " de " . $geral["lancados"] : "Sem notas"],
    ["Notas que faltam", $geral["previstos"] ? $pendentes . " de " . $geral["previstos"] : "Sem alunos"],
    ["Diários no relatório", (string) $geral["diarios"]],
];
foreach ($indicadores as $i => [$rotulo, $valor]) {
    $pdf->indicador(10 + $i * 70.25, $y, 66.25, $rotulo, $valor);
}
$pdf->SetY($y + 23);
$pdf->SetFont("Helvetica", "", 10);
if (!$geral["lancados"]) {
    $pdf->MultiCell(0, 5, textoPdf($geral["previstos"] ? "Ainda não há notas lançadas." : "Nenhum aluno ativo nos diários selecionados."));
} elseif ($pendentes) {
    $pdf->MultiCell(0, 5, textoPdf("Ainda faltam notas. Leia a média e o desempenho como resultados parciais."));
}
$pdf->Ln(3);

$y = $pdf->GetY();
foreach (setoresDesempenho($geral) as $i => $grafico) {
    $pdf->graficoSetores(10 + $i * 141, $y, $grafico);
}
$pdf->SetY($y + 57);
$pdf->SetFont("Helvetica", "", 9.5);
$pdf->MultiCell(0, 5, textoPdf("Cada contagem corresponde a um aluno em um diário. Um aluno pode aparecer em mais de um diário. "
    . "As médias usam apenas os registros com nota."));
$pdf->MultiCell(0, 5, textoPdf("A nota do diário é o simulado (ou a recuperação, quando lançada) somado às avaliações flexíveis."));
$pdf->Ln(4);

$prioridades = array_filter($diarios, fn($d) => $d["abaixo"] > 0);
usort($prioridades, fn($a, $b) => [$b["abaixo"], $b["abaixo"] / $b["lancados"]]
    <=> [$a["abaixo"], $a["abaixo"] / $a["lancados"]]);
if ($prioridades) {
    $colunas = [["Disciplina", 70, "L"], ["Turma / ano", 50, "L"], ["Unidade", 20, "C"],
        ["Professor", 70, "L"], ["Abaixo de " . $limite, 32, "C"], ["Com nota", 35, "C"]];
    $pdf->garantirEspaco(26);
    $pdf->titulo("Diários com mais resultados abaixo da média (até 5)");
    $pdf->cabecalhoTabela($colunas);
    foreach (array_slice($prioridades, 0, 5) as $i => $d) {
        $pdf->linhaTabela($colunas, [$d["disciplina"], $d["turma"] . " / " . $d["ano"], $d["unidade"],
            $d["professor"] ?: "—", $d["abaixo"], $d["lancados"]], $i % 2 === 0);
    }
    $pdf->Ln(5);
}

$pdf->graficoBarras("Média por área", $areas);
$pdf->graficoBarras("Média por disciplina", $disciplinas);

$colunasDiario = [
    ["Disciplina", 44, "L"], ["Área", 28, "L"], ["Turma / ano", 43, "L"], ["Professor", 49, "L"],
    ["Unidade", 16, "C"], ["Com nota", 22, "C"], ["Média", 21, "C"], ["Abaixo de " . $limite, 23, "C"], ["Situação", 31, "C"],
];
$pdf->garantirEspaco(26);
$pdf->titulo("Detalhe por diário");
$pdf->cabecalhoTabela($colunasDiario);
$zebra = false;
foreach ($diarios as $d) {
    $situacao = match (true) {
        $d["previstos"] === 0 => "Sem alunos",
        $d["lancados"] === 0 => "Sem notas",
        $d["lancados"] < $d["previstos"] => "Parcial",
        default => "Completo",
    };
    $pdf->linhaTabela($colunasDiario, [
        $d["disciplina"], $d["area"], $d["turma"] . " / " . $d["ano"], $d["professor"] ?: "—",
        $d["unidade"], $d["lancados"] . " de " . $d["previstos"], numDesempenho(mediaDesempenho($d)),
        $d["lancados"] ? $d["abaixo"] : "—", $situacao,
    ], $zebra);
    $zebra = !$zebra;
}

$colunasAlunos = [
    ["Aluno", 60, "L"], ["Matrícula", 25, "L"], ["Disciplina", 44, "L"], ["Turma / ano", 40, "L"],
    ["Unidade", 16, "C"], ["Nota", 20, "C"], ["Observação", 72, "L"],
];

$pdf->Ln(6);
$pdf->garantirEspaco(26);
$pdf->titulo("Alunos abaixo de " . $limite . " por diário");
if (!$abaixo) {
    $pdf->SetFont("Helvetica", "", 10);
    $pdf->MultiCell(0, 5, textoPdf($geral["lancados"]
        ? "Nenhum resultado abaixo da média entre as notas lançadas."
        : "Ainda não há notas lançadas."));
} else {
    $pdf->cabecalhoTabela($colunasAlunos);
    foreach ($abaixo as $i => $a) {
        $pdf->linhaTabela($colunasAlunos, [$a["aluno"], $a["matricula"], $a["disciplina"],
            $a["turma"] . " / " . $a["ano"], $a["unidade"], numDesempenho($a["nota"]), $a["observacao"] ?: "—"],
            $i % 2 === 0);
    }
}

$pdf->exibir("relatorio-desempenho-" . date("Y-m-d") . ".pdf");
