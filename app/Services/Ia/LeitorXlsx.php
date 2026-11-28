<?php

declare(strict_types=1);

namespace App\Services\Ia;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use DOMXPath;
use ZipArchive;

/**
 * Leitor mínimo de .xlsx usando apenas zip + DOM (sem PhpSpreadsheet).
 * Converte as células em texto tabular para a IA interpretar.
 */
final class LeitorXlsx
{
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @var array<int, bool> */
    private const FORMATOS_DATA = [
        14 => true, 15 => true, 16 => true, 17 => true,
        18 => true, 19 => true, 20 => true, 21 => true, 22 => true,
        45 => true, 46 => true, 47 => true,
    ];

    public function paraTexto(string $caminho): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new ErroIa('A leitura de planilhas não está disponível neste servidor.');
        }

        $zip = new ZipArchive();
        if ($zip->open($caminho) !== true) {
            throw new ErroIa('Não foi possível abrir a planilha.');
        }

        try {
            $shared = $this->sharedStrings($zip);
            [$estilosData, $estilosHora] = $this->estilos($zip);
            $date1904 = $this->usaData1904($zip);
            $relacionamentos = $this->relacionamentos($zip);
            $workbook = $this->xml($zip, 'xl/workbook.xml');

            $xpath = new DOMXPath($workbook);
            $xpath->registerNamespace('r', self::NS_REL);
            $abas = $xpath->query('//*[local-name()="sheets"]/*[local-name()="sheet"]');

            $partes = [];
            $totalLinhas = 0;
            $abasLidas = 0;

            foreach ($abas as $aba) {
                if (!$aba instanceof DOMElement || $abasLidas >= 3) {
                    break;
                }

                $nome = trim($aba->getAttribute('name')) ?: 'Planilha';
                $rid = $aba->getAttributeNS(self::NS_REL, 'id');

                if ($rid === '' || !isset($relacionamentos[$rid])) {
                    continue;
                }

                $alvo = $this->normalizarAlvo($relacionamentos[$rid]);
                if ($zip->locateName($alvo) === false) {
                    continue;
                }

                $linhas = $this->linhasDaAba($zip, $alvo, $shared, $estilosData, $estilosHora, $date1904, $totalLinhas);
                $abasLidas++;

                if ($linhas !== []) {
                    $partes[] = 'Aba: ' . $nome . "\n" . implode("\n", $linhas);
                }
            }

            if ($partes === []) {
                throw new ErroIa('A planilha não contém dados legíveis.');
            }

            return implode("\n\n", $partes);
        } finally {
            $zip->close();
        }
    }

    /**
     * @param array<int, string> $shared
     * @param array<int, bool> $estilosData
     * @param array<int, bool> $estilosHora
     * @return array<int, string>
     */
    private function linhasDaAba(
        ZipArchive $zip,
        string $alvo,
        array $shared,
        array $estilosData,
        array $estilosHora,
        bool $date1904,
        int &$totalLinhas
    ): array {
        $documento = $this->xml($zip, $alvo);
        $xpath = new DOMXPath($documento);
        $rows = $xpath->query('//*[local-name()="sheetData"]/*[local-name()="row"]');

        $linhas = [];

        foreach ($rows as $row) {
            if (!$row instanceof DOMElement) {
                continue;
            }

            if ($totalLinhas >= 1000) {
                throw new ErroIa('A planilha tem linhas demais para leitura automática.');
            }

            $valores = [];
            $maiorColuna = -1;
            $celulas = $xpath->query('./*[local-name()="c"]', $row);

            foreach ($celulas as $celula) {
                if (!$celula instanceof DOMElement) {
                    continue;
                }

                $coluna = $this->indiceColuna($celula->getAttribute('r'));

                if ($coluna < 0) {
                    $coluna = count($valores);
                }

                if ($coluna >= 50) {
                    continue;
                }

                $tipo = $celula->getAttribute('t');
                $estilo = (int) $celula->getAttribute('s');
                $valor = $this->primeiroTexto($xpath, './*[local-name()="v"]', $celula);
                $texto = '';

                if ($tipo === 's') {
                    $texto = $shared[(int) $valor] ?? '';
                } elseif ($tipo === 'inlineStr') {
                    $texto = $this->textos($xpath, './*[local-name()="is"]//*[local-name()="t"]', $celula);
                } elseif ($tipo === 'b') {
                    $texto = $valor === '1' ? 'VERDADEIRO' : 'FALSO';
                } elseif ($tipo === 'e') {
                    $texto = '#ERRO';
                } elseif ($tipo === 'str') {
                    $texto = $valor;
                } elseif ($valor !== '') {
                    if (!empty($estilosData[$estilo])) {
                        $texto = $this->formatarData((float) $valor, $date1904, !empty($estilosHora[$estilo]));
                    } else {
                        $texto = $valor;
                    }
                }

                $valores[$coluna] = trim($texto);
                $maiorColuna = max($maiorColuna, $coluna);
            }

            if ($maiorColuna < 0) {
                continue;
            }

            $completa = [];
            for ($i = 0; $i <= $maiorColuna; $i++) {
                $completa[] = $valores[$i] ?? '';
            }

            if (implode('', $completa) === '') {
                continue;
            }

            $linhas[] = implode("\t", $completa);
            $totalLinhas++;
        }

        return $linhas;
    }

    /** @return array<int, string> */
    private function sharedStrings(ZipArchive $zip): array
    {
        if (!$zip->locateName('xl/sharedStrings.xml')) {
            return [];
        }

        $documento = $this->xml($zip, 'xl/sharedStrings.xml');
        $xpath = new DOMXPath($documento);
        $itens = $xpath->query('//*[local-name()="si"]');
        $textos = [];

        foreach ($itens as $item) {
            $textos[] = $this->textos($xpath, './/*[local-name()="t"]', $item);
        }

        return $textos;
    }

    /** @return array{0: array<int, bool>, 1: array<int, bool>} */
    private function estilos(ZipArchive $zip): array
    {
        if (!$zip->locateName('xl/styles.xml')) {
            return [[], []];
        }

        $documento = $this->xml($zip, 'xl/styles.xml');
        $xpath = new DOMXPath($documento);

        $formatos = self::FORMATOS_DATA;
        foreach ($xpath->query('//*[local-name()="numFmts"]/*[local-name()="numFmt"]') as $numFmt) {
            if (!$numFmt instanceof DOMElement) {
                continue;
            }

            $id = (int) $numFmt->getAttribute('numFmtId');
            $codigo = (string) $numFmt->getAttribute('formatCode');
            $limpo = (string) preg_replace('/"[^"]*"/', '', $codigo);

            if (preg_match('/[dmy]/i', $limpo) === 1) {
                $formatos[$id] = true;
            }
        }

        $estilosData = [];
        $estilosHora = [];

        $xfs = $xpath->query('//*[local-name()="cellXfs"]/*[local-name()="xf"]');
        foreach ($xfs as $indice => $xf) {
            if (!$xf instanceof DOMElement) {
                continue;
            }

            $numFmtId = (int) $xf->getAttribute('numFmtId');
            $ehData = !empty($formatos[$numFmtId]);
            $codigo = $this->codigoFormato($xpath, $numFmtId);

            $horaEmbutida = in_array($numFmtId, [18, 19, 20, 21, 22, 45, 46, 47], true);

            $estilosData[$indice] = $ehData;
            $estilosHora[$indice] = $ehData && (
                $horaEmbutida
                || (
                    $codigo !== null
                    && preg_match('/[hs]/i', (string) preg_replace('/"[^"]*"/', '', $codigo)) === 1
                )
            );
        }

        return [$estilosData, $estilosHora];
    }

    private function codigoFormato(DOMXPath $xpath, int $numFmtId): ?string
    {
        $resultado = $xpath->query(
            '//*[local-name()="numFmts"]/*[local-name()="numFmt"][@numFmtId="' . $numFmtId . '"]'
        );

        $node = $resultado?->item(0);

        return $node instanceof DOMElement ? (string) $node->getAttribute('formatCode') : null;
    }

    private function usaData1904(ZipArchive $zip): bool
    {
        $documento = $this->xml($zip, 'xl/workbook.xml');
        $xpath = new DOMXPath($documento);
        $nos = $xpath->query('//*[local-name()="workbookPr"]');

        $node = $nos?->item(0);

        if (!$node instanceof DOMElement) {
            return false;
        }

        $valor = strtolower($node->getAttribute('date1904'));

        return $valor === '1' || $valor === 'true';
    }

    /** @return array<string, string> */
    private function relacionamentos(ZipArchive $zip): array
    {
        if (!$zip->locateName('xl/_rels/workbook.xml.rels')) {
            return [];
        }

        $documento = $this->xml($zip, 'xl/_rels/workbook.xml.rels');
        $xpath = new DOMXPath($documento);
        $mapa = [];

        foreach ($xpath->query('//*[local-name()="Relationship"]') as $rel) {
            if (!$rel instanceof DOMElement) {
                continue;
            }

            $id = $rel->getAttribute('Id');
            $alvo = $rel->getAttribute('Target');

            if ($id !== '' && $alvo !== '') {
                $mapa[$id] = $alvo;
            }
        }

        return $mapa;
    }

    private function normalizarAlvo(string $alvo): string
    {
        $alvo = ltrim($alvo, '/');

        if (!str_starts_with($alvo, 'xl/')) {
            $alvo = 'xl/' . $alvo;
        }

        return $alvo;
    }

    private function formatarData(float $serial, bool $date1904, bool $temHora): string
    {
        if ($serial <= 0) {
            return '';
        }

        $base = new DateTimeImmutable(
            $date1904 ? '1904-01-01 00:00:00' : '1899-12-30 00:00:00',
            new DateTimeZone('UTC')
        );

        $dias = (int) floor($serial);
        $segundos = (int) round(($serial - $dias) * 86400);

        if ($dias === 0) {
            return gmdate('H:i', $segundos);
        }

        $data = $base->modify("+{$dias} days")->modify("+{$segundos} seconds");

        return $data->format($temHora ? 'Y-m-d H:i' : 'Y-m-d');
    }

    private function indiceColuna(string $referencia): int
    {
        if (preg_match('/^([A-Z]+)\d+$/', strtoupper($referencia), $m) !== 1) {
            return -1;
        }

        $indice = 0;
        foreach (str_split($m[1]) as $letra) {
            $indice = ($indice * 26) + (ord($letra) - 64);
        }

        return $indice - 1;
    }

    private function primeiroTexto(DOMXPath $xpath, string $consulta, \DOMNode $contexto): string
    {
        $nodes = $xpath->query($consulta, $contexto);
        $node = $nodes?->item(0);

        return $node !== null ? trim((string) $node->textContent) : '';
    }

    private function textos(DOMXPath $xpath, string $consulta, \DOMNode $contexto): string
    {
        $nodes = $xpath->query($consulta, $contexto);
        $texto = '';

        if ($nodes === false) {
            return '';
        }

        foreach ($nodes as $node) {
            $texto .= (string) $node->textContent;
        }

        return trim($texto);
    }

    private function xml(ZipArchive $zip, string $nome): DOMDocument
    {
        $conteudo = $zip->getFromName($nome);

        if ($conteudo === false) {
            throw new ErroIa('A planilha enviada está incompleta.');
        }

        $documento = new DOMDocument();
        $anterior = libxml_use_internal_errors(true);

        try {
            if (!$documento->loadXML($conteudo, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new ErroIa('Não foi possível interpretar a planilha.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }

        return $documento;
    }
}
