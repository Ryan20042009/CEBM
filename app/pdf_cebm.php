<?php
require_once dirname(__DIR__) . "/vendor/fpdf/fpdf.php";

function textoPdf(string $texto): string
{
    if (function_exists("iconv")) {
        $codificado = @iconv("UTF-8", "windows-1252//TRANSLIT//IGNORE", $texto);
        if ($codificado !== false) {
            return $codificado;
        }
    }
    if (function_exists("mb_convert_encoding")) {
        return mb_convert_encoding($texto, "Windows-1252", "UTF-8");
    }
    erroHttp(503, "A geração de PDF está indisponível. Consulte os dados na tela do sistema.");
}

class PdfCEBM extends FPDF
{
    public const VINHO = [118, 18, 20];
    public const VINHO_CLARO = [247, 233, 233];
    public const CINZA = [78, 87, 101];
    public const BORDA = [223, 227, 232];

    private string $emitidoEm;
    private string $subtitulo;
    private string $rodape;

    public function __construct(string $subtitulo, string $rodape = "")
    {
        parent::__construct("L", "mm", "A4");
        $this->SetMargins(10, 30, 10);
        $this->SetAutoPageBreak(true, 16);
        $this->AliasNbPages();
        $this->SetTitle($subtitulo . " - CEBM", true);
        $this->SetCreator("Sistema Acadêmico CEBM", true);
        $this->emitidoEm = (new DateTimeImmutable("now", new DateTimeZone("America/Fortaleza")))->format("d/m/Y H:i");
        $this->subtitulo = $subtitulo;
        $this->rodape = $rodape;
    }

    public function exibir(string $arquivo): void
    {
        $conteudo = $this->Output("S");
        header("Content-Type: application/pdf");
        header('Content-Disposition: inline; filename="' . rawurlencode($arquivo) . '"');
        header("Cache-Control: private, no-store");
        echo $conteudo;
    }

    public function Header(): void
    {
        $this->SetFillColor(...self::VINHO);
        $this->Rect(0, 0, $this->GetPageWidth(), 22, "F");
        $this->SetFillColor(166, 42, 46);
        $this->Rect(0, 22, $this->GetPageWidth(), 1.2, "F");

        $logo = dirname(__DIR__) . "/assets/img/logo.jpg";
        if (is_file($logo)) {
            $this->Image($logo, 10, 3.5, 15, 15);
        }

        $this->SetTextColor(255, 255, 255);
        $this->SetXY(29, 5);
        $this->SetFont("Helvetica", "B", 13);
        $this->Cell(180, 6, textoPdf("Centro de Excelência Barão de Mauá - CEBM"), 0, 2);
        $this->SetFont("Helvetica", "", 9);
        $this->Cell(180, 5, textoPdf($this->subtitulo));

        $this->SetXY($this->GetPageWidth() - 80, 8);
        $this->Cell(70, 5, textoPdf("Emitido em " . $this->emitidoEm), 0, 0, "R");
        $this->SetY(30);
        $this->SetTextColor(0);
    }

    public function Footer(): void
    {
        $this->SetY(-12);
        $this->SetDrawColor(...self::BORDA);
        $this->Line(10, $this->GetY(), $this->GetPageWidth() - 10, $this->GetY());
        $this->SetFont("Helvetica", "", 8);
        $this->SetTextColor(...self::CINZA);
        $this->Cell(205, 8, $this->cortar($this->rodape, 205));
        $this->Cell(0, 8, textoPdf("Página " . $this->PageNo() . " de {nb}"), 0, 0, "R");
        $this->SetTextColor(0);
    }

    public function cortar(string $texto, float $largura): string
    {
        $texto = textoPdf($texto);
        $limite = $largura - 2 * $this->cMargin;
        if ($this->GetStringWidth($texto) <= $limite) {
            return $texto;
        }
        while ($texto !== "" && $this->GetStringWidth($texto . "...") > $limite) {
            $texto = substr($texto, 0, -1);
        }
        return rtrim($texto) . "...";
    }

    public function titulo(string $texto): void
    {
        $this->SetFont("Helvetica", "B", 11);
        $this->SetTextColor(...self::VINHO);
        $this->MultiCell(0, 7, textoPdf($texto));
        $this->SetDrawColor(...self::VINHO);
        $this->Line($this->GetX(), $this->GetY(), $this->GetPageWidth() - $this->rMargin, $this->GetY());
        $this->SetTextColor(0);
        $this->Ln(3);
    }

    public function garantirEspaco(float $altura): void
    {
        if ($this->GetY() + $altura > $this->PageBreakTrigger) {
            $this->AddPage();
        }
    }

    private function quebrarTexto(string $texto, float $largura): array
    {
        $limite = $largura - 2 * $this->cMargin;
        $linhas = [];
        foreach (explode("\n", str_replace(["\r\n", "\r", "\t"], ["\n", "\n", " "], textoPdf($texto))) as $paragrafo) {
            $linha = "";
            foreach (preg_split('/ +/', trim($paragrafo)) as $palavra) {
                $candidata = $linha === "" ? $palavra : $linha . " " . $palavra;
                if ($this->GetStringWidth($candidata) <= $limite) {
                    $linha = $candidata;
                    continue;
                }
                if ($linha !== "") {
                    $linhas[] = $linha;
                    $linha = "";
                }
                // Nomes e observações muito longos também podem conter trechos sem espaços.
                foreach (str_split($palavra) as $letra) {
                    if ($linha !== "" && $this->GetStringWidth($linha . $letra) > $limite) {
                        $linhas[] = $linha;
                        $linha = "";
                    }
                    $linha .= $letra;
                }
            }
            $linhas[] = $linha;
        }
        return $linhas;
    }

    private function desenharTabela(array $colunas, array $celulas, int $inicio, int $linhas, array $cor): void
    {
        $alturaLinha = 4.6;
        $altura = $linhas * $alturaLinha + 2.4;
        $x = $this->lMargin;
        $y = $this->GetY();
        $this->SetFillColor(...$cor);
        foreach ($colunas as $i => [, $largura, $alin]) {
            $this->Rect($x, $y, $largura, $altura, "F");
            for ($l = 0; $l < $linhas; $l++) {
                $this->SetXY($x, $y + 1.2 + $l * $alturaLinha);
                $this->Cell($largura, $alturaLinha, $celulas[$i][$l + $inicio] ?? "", 0, 0, $alin);
            }
            $x += $largura;
        }
        $this->SetY($y + $altura);
    }

    public function cabecalhoTabela(array $colunas): void
    {
        $this->SetFont("Helvetica", "B", 9);
        $this->SetTextColor(255, 255, 255);
        $celulas = array_map(fn($c) => $this->quebrarTexto($c[0], $c[1]), $colunas);
        $this->desenharTabela($colunas, $celulas, 0, max(array_map("count", $celulas)), self::VINHO);
        $this->SetTextColor(0);
    }

    public function linhaTabela(array $colunas, array $valores, bool $zebra): void
    {
        $this->SetFont("Helvetica", "", 9);
        $celulas = [];
        foreach ($colunas as $i => [, $largura]) {
            $celulas[] = $this->quebrarTexto((string) $valores[$i], $largura);
        }
        $total = max(array_map("count", $celulas));
        $capacidade = fn() => (int) floor(($this->PageBreakTrigger - $this->GetY() - 2.4) / 4.6);
        if ($capacidade() < $total) {
            $this->AddPage();
            $this->cabecalhoTabela($colunas);
            $this->SetFont("Helvetica", "", 9);
        }
        for ($inicio = 0; $inicio < $total;) {
            if ($capacidade() < 1) {
                $this->AddPage();
                $this->cabecalhoTabela($colunas);
                $this->SetFont("Helvetica", "", 9);
            }
            $linhas = min($total - $inicio, $capacidade());
            $this->desenharTabela($colunas, $celulas, $inicio, $linhas, $zebra ? [248, 245, 246] : [255, 255, 255]);
            $this->SetDrawColor(...self::BORDA);
            $this->Line($this->lMargin, $this->GetY(), $this->GetPageWidth() - $this->rMargin, $this->GetY());
            $inicio += $linhas;
        }
    }
}
