<?php
function linhasDeTexto(string $caminho, string $formato): Generator
{
    $arquivo = fopen($caminho, "rb");
    if (!$arquivo) {
        throw new RuntimeException("Não foi possível abrir o arquivo temporário.");
    }

    try {
        if (fread($arquivo, 3) !== "\xEF\xBB\xBF") {
            rewind($arquivo);
        }

        if ($formato === "csv") {
            $inicio = ftell($arquivo);
            $separador = ",";
            for ($n = 0; $n < 30 && ($amostra = fgets($arquivo)) !== false; $n++) {
                foreach ([";", "\t", ","] as $opcao) {
                    $colunas = str_getcsv($amostra, $opcao, '"', "");
                    if (count($colunas) > 1 && preg_match('/\A(?:[0-9]+|matr[ií]cula(?: do aluno)?)\z/iu', trim($colunas[0]))) {
                        $separador = $opcao;
                        break 2;
                    }
                }
            }
            fseek($arquivo, $inicio);
        }

        for ($numero = 1; ; $numero++) {
            if ($formato === "csv") {
                $colunas = fgetcsv($arquivo, 0, $separador, '"', "");
                if ($colunas === false) {
                    break;
                }
            } else {
                $linha = fgets($arquivo);
                if ($linha === false) {
                    break;
                }
                $colunas = explode(",", $linha, 2);
            }
            yield $numero => [$colunas[0] ?? "", $colunas[1] ?? ""];
        }
        if (!feof($arquivo)) {
            throw new RuntimeException("Falha na leitura do arquivo temporário.");
        }
    } finally {
        fclose($arquivo);
    }
}

function xmlDaPlanilha(ZipArchive $zip, string $caminho, int $limite): string
{
    $item = $zip->statName($caminho);
    if (!$item) {
        throw new DomainException("A planilha está incompleta. Abra o arquivo e salve uma nova cópia em .xlsx.", 422);
    }
    if ($item["size"] > $limite) {
        throw new DomainException("A planilha é grande demais para ler. Divida os alunos em arquivos menores.", 413);
    }
    $xml = $zip->getFromName($caminho, $limite + 1);
    if ($xml === false || $xml === "" || str_contains($xml, "\0") || stripos($xml, "<!DOCTYPE") !== false) {
        throw new DomainException("O conteúdo da planilha é inválido. Salve uma nova cópia em .xlsx.", 422);
    }
    if (strlen($xml) > $limite) {
        throw new DomainException("A planilha é grande demais para ler. Divida os alunos em arquivos menores.", 413);
    }
    return $xml;
}

function lerXmlDaPlanilha(string $xml): SimpleXMLElement
{
    $documento = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
    if ($documento === false) {
        throw new DomainException("O conteúdo da planilha é inválido. Salve uma nova cópia em .xlsx.", 422);
    }
    return $documento;
}

function caminhoDaPlanilha(string $alvo): string
{
    $caminho = str_starts_with($alvo, "/") ? ltrim($alvo, "/") : "xl/" . $alvo;
    if (!preg_match('~\Axl/(?:[a-zA-Z0-9_. -]+/)*[a-zA-Z0-9_. -]+\.xml\z~', $caminho)
        || array_intersect(explode("/", $caminho), [".", ".."])) {
        throw new DomainException("A primeira aba da planilha tem um caminho inválido.", 422);
    }
    return $caminho;
}

function elementosDaPlanilha(string $xml, string $elemento, string $pai): Generator
{
    $leitor = new XMLReader();
    libxml_clear_errors();
    if (!$leitor->XML($xml, null, LIBXML_NONET)) {
        throw new DomainException("Não foi possível ler o conteúdo da planilha.", 422);
    }
    try {
        $nivelPai = null;
        while ($leitor->read()) {
            if ($leitor->nodeType === XMLReader::ELEMENT && $leitor->localName === $pai) {
                $nivelPai = $leitor->isEmptyElement ? null : $leitor->depth;
            } elseif ($leitor->nodeType === XMLReader::END_ELEMENT && $leitor->depth === $nivelPai) {
                $nivelPai = null;
            } elseif ($leitor->nodeType === XMLReader::ELEMENT && $nivelPai !== null
                && $leitor->depth === $nivelPai + 1 && $leitor->localName === $elemento) {
                $trecho = $leitor->readOuterXml();
                if ($trecho === "") {
                    throw new DomainException("Não foi possível ler uma das linhas da planilha.", 422);
                }
                yield lerXmlDaPlanilha($trecho);
            }
        }
        if (libxml_get_last_error() !== false) {
            throw new DomainException("Não foi possível ler todo o conteúdo da planilha.", 422);
        }
    } finally {
        $leitor->close();
    }
}

function textoDaCelula(SimpleXMLElement $celula): string
{
    $partes = $celula->xpath('./*[local-name()="t"] | ./*[local-name()="r"]/*[local-name()="t"]');
    return implode("", array_map("strval", $partes ?: []));
}

function inteiroDaPlanilha(string $valor): string
{
    if (!preg_match('/\A([0-9]+)(?:\.([0-9]+))?(?:[eE]([+-]?[0-9]{1,3}))?\z/', $valor, $partes)) {
        return $valor;
    }
    $posicao = strlen($partes[1]) + (int) ($partes[3] ?? 0);
    $digitos = $partes[1] . ($partes[2] ?? "");
    if ($posicao <= 0 || $posicao > 65 || trim(substr($digitos, $posicao), "0") !== "") {
        return $valor;
    }
    return str_pad(substr($digitos, 0, $posicao), $posicao, "0");
}

function linhasDaPlanilha(string $caminho): Generator
{
    if (!class_exists(ZipArchive::class) || !class_exists(XMLReader::class) || !function_exists("simplexml_load_string")) {
        throw new DomainException("O servidor precisa das extensões ZIP, XMLReader e SimpleXML para abrir .xlsx. Você também pode exportar a planilha como CSV.", 503);
    }

    $zip = new ZipArchive();
    if ($zip->open($caminho, ZipArchive::RDONLY) !== true) {
        throw new DomainException("Não foi possível abrir o arquivo como planilha .xlsx. Salve uma nova cópia ou use CSV.", 422);
    }
    $estadoLibxml = libxml_use_internal_errors(true);
    try {
        $livro = lerXmlDaPlanilha(xmlDaPlanilha($zip, "xl/workbook.xml", 1048576));
        $relacoes = lerXmlDaPlanilha(xmlDaPlanilha($zip, "xl/_rels/workbook.xml.rels", 1048576));
        $abas = $livro->xpath('/*[local-name()="workbook"]/*[local-name()="sheets"]/*[local-name()="sheet"]');
        $primeira = $abas[0] ?? null;
        $id = $primeira ? (string) ($primeira->xpath('@*[local-name()="id"]')[0] ?? "") : "";
        $planilha = $caminhoTextos = null;
        foreach ($relacoes->xpath('/*[local-name()="Relationships"]/*[local-name()="Relationship"]') ?: [] as $relacao) {
            if ((string) $relacao["TargetMode"] === "External") {
                continue;
            }
            $tipo = (string) $relacao["Type"];
            if ($id !== "" && (string) $relacao["Id"] === $id && str_ends_with($tipo, "/worksheet")) {
                $planilha = caminhoDaPlanilha((string) $relacao["Target"]);
            } elseif (str_ends_with($tipo, "/sharedStrings")) {
                $caminhoTextos = caminhoDaPlanilha((string) $relacao["Target"]);
            }
        }

        if ($planilha === null) {
            throw new DomainException("A primeira aba do arquivo precisa ser uma planilha de alunos.", 422);
        }

        $textos = [];
        if ($caminhoTextos !== null) {
            $xml = xmlDaPlanilha($zip, $caminhoTextos, 12 * 1024 * 1024);
            foreach (elementosDaPlanilha($xml, "si", "sst") as $item) {
                $textos[] = textoDaCelula($item);
            }
            unset($xml);
        }

        $xml = xmlDaPlanilha($zip, $planilha, 12 * 1024 * 1024);
        $numero = 0;
        foreach (elementosDaPlanilha($xml, "row", "sheetData") as $linha) {
            $numero = (int) ($linha["r"] ?? 0) ?: $numero + 1;
            $colunas = ["A" => "", "B" => ""];
            $posicao = 0;
            foreach ($linha->xpath('./*[local-name()="c"]') ?: [] as $celula) {
                $ref = (string) $celula["r"];
                $coluna = $ref === "" ? (["A", "B"][$posicao] ?? "") : rtrim($ref, "0123456789");
                $posicao = $coluna === "A" ? 1 : 2;
                if (!isset($colunas[$coluna])) {
                    continue;
                }

                $tipo = (string) $celula["t"];
                $valor = (string) ($celula->xpath('./*[local-name()="v"]')[0] ?? "");
                if ($tipo === "s") {
                    if (!isset($textos[$valor])) {
                        throw new DomainException("A planilha contém uma célula de texto inválida.", 422);
                    }
                    $valor = $textos[$valor];
                } elseif ($tipo === "inlineStr") {
                    $trecho = $celula->xpath('./*[local-name()="is"]')[0] ?? null;
                    $valor = $trecho ? textoDaCelula($trecho) : "";
                } elseif ($coluna === "A" && ($tipo === "" || $tipo === "n")) {
                    $valor = inteiroDaPlanilha($valor);
                } elseif ($tipo === "e") {
                    $valor = "\0";
                }
                $colunas[$coluna] = $valor;
            }
            yield $numero => [$colunas["A"], $colunas["B"]];
        }
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($estadoLibxml);
        $zip->close();
    }
}
