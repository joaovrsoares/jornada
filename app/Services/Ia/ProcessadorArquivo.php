<?php

declare(strict_types=1);

namespace App\Services\Ia;

final class ProcessadorArquivo
{
    private const IMAGENS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private readonly array $config)
    {
    }

    /**
     * @param array<string, mixed> $arquivo
     * @return array{
     *     origem: string,
     *     imagens: array<int, array{mime: string, dados: string, nome: string}>,
     *     texto: ?string,
     *     avisos: array<int, string>,
     *     pdf_temporario: ?string,
     *     dir_temporario: ?string
     * }
     */
    public function processar(array $arquivo): array
    {
        $erro = (int) ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($erro !== UPLOAD_ERR_OK) {
            throw new ErroIa($this->mensagemUpload($erro));
        }

        $tamanho = (int) ($arquivo['size'] ?? 0);
        $limite = ((int) $this->config['max_upload_mb']) * 1024 * 1024;

        if ($tamanho <= 0 || $tamanho > $limite) {
            throw new ErroIa('O arquivo deve ter no máximo ' . (int) $this->config['max_upload_mb'] . ' MB.');
        }

        $tmp = (string) ($arquivo['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new ErroIa('Não foi possível receber o arquivo.');
        }

        $nome = (string) ($arquivo['name'] ?? 'folha');
        $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
        $mime = $this->mime($tmp);

        if ($ext === 'pdf' || $mime === 'application/pdf') {
            return $this->processarPdf($tmp, $nome);
        }

        if ($ext === 'xlsx' || $mime === 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet') {
            if ($ext === 'xls' || $ext === 'ods') {
                throw new ErroIa('Salve a planilha como .xlsx ou .csv antes de enviar.');
            }

            $texto = (new LeitorXlsx())->paraTexto($tmp);
            return $this->resultadoTexto('xlsx', $texto, ['Planilha convertida em texto para leitura.']);
        }

        if (in_array($ext, ['xls', 'ods'], true)) {
            throw new ErroIa('Salve a planilha como .xlsx ou .csv antes de enviar.');
        }

        if ($ext === 'json' || $mime === 'application/json') {
            $texto = $this->lerTexto($tmp);

            if (json_decode($texto, true) === null && json_last_error() !== JSON_ERROR_NONE) {
                throw new ErroIa('O arquivo JSON não é válido.');
            }

            return $this->resultadoTexto('json', $texto, []);
        }

        if (in_array($ext, ['csv', 'tsv', 'txt'], true) || in_array($mime, ['text/csv', 'text/plain'], true)) {
            $texto = $this->lerTexto($tmp);
            $origem = $ext === 'csv' || $ext === 'tsv' ? 'csv' : 'texto';

            return $this->resultadoTexto($origem, $texto, []);
        }

        if (isset(self::IMAGENS[$mime])) {
            $info = @getimagesize($tmp);
            if ($info === false) {
                throw new ErroIa('O arquivo enviado não é uma imagem válida.');
            }

            $dados = file_get_contents($tmp);
            if ($dados === false) {
                throw new ErroIa('Não foi possível ler a imagem.');
            }

            return [
                'origem' => 'imagem',
                'imagens' => [[
                    'mime' => $mime,
                    'dados' => base64_encode($dados),
                    'nome' => $this->nomeSeguro($nome),
                ]],
                'texto' => null,
                'avisos' => [],
                'pdf_temporario' => null,
                'dir_temporario' => null,
            ];
        }

        if (str_starts_with($mime, 'image/') && !isset(self::IMAGENS[$mime])) {
            throw new ErroIa('Use uma imagem JPG, PNG ou WebP.');
        }

        throw new ErroIa('Formato de arquivo não suportado. Envie PDF, imagem, CSV, JSON, TXT ou XLSX.');
    }

    /**
     * @param array<string, mixed> $resultado
     * @return array<int, array{mime: string, dados: string, nome: string}>
     */
    public function paginasComoImagens(array $resultado): array
    {
        $pdf = $resultado['pdf_temporario'] ?? null;

        if (!is_string($pdf) || !is_file($pdf)) {
            throw new ErroIa('Não foi possível reler o PDF como imagem.');
        }

        $paginas = $this->contarPaginasPdf($pdf);
        $maximas = (int) $this->config['max_pdf_image_pages'];

        if ($paginas > $maximas) {
            throw new ErroIa('Este PDF tem páginas demais para leitura por imagem. Envie até ' . $maximas . ' páginas.');
        }

        return $this->pdfParaImagens($pdf, dirname($pdf), $paginas);
    }

    /**
     * @param array<string, mixed> $resultado
     */
    public function limpar(array $resultado): void
    {
        $dir = $resultado['dir_temporario'] ?? null;

        if (!is_string($dir) || $dir === '' || !is_dir($dir)) {
            return;
        }

        $itens = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($itens as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($dir);
    }

    /**
     * @return array{origem: string, imagens: array<int, array{mime: string, dados: string, nome: string}>, texto: ?string, avisos: array<int, string>, pdf_temporario: ?string, dir_temporario: ?string}
     */
    private function processarPdf(string $arquivo, string $nome): array
    {
        $dir = $this->criarDirTemporario();
        $pdf = $dir . '/folha.pdf';

        if (!move_uploaded_file($arquivo, $pdf)) {
            $this->limpar(['dir_temporario' => $dir]);
            throw new ErroIa('Não foi possível preparar o PDF para leitura.');
        }

        try {
            $paginas = $this->contarPaginasPdf($pdf);
            $maxTexto = (int) $this->config['max_pdf_text_pages'];

            if ($paginas > $maxTexto) {
                throw new ErroIa('O PDF tem páginas demais. Envie até ' . $maxTexto . ' páginas.');
            }

            $texto = $this->extrairTextoPdf($pdf);

            if (DetectorPdf::pareceFolhaTextual($texto)) {
                return [
                    'origem' => 'pdf_texto',
                    'imagens' => [],
                    'texto' => $this->limitarTexto($texto),
                    'avisos' => [],
                    'pdf_temporario' => $pdf,
                    'dir_temporario' => $dir,
                ];
            }

            $maxImagens = (int) $this->config['max_pdf_image_pages'];
            if ($paginas > $maxImagens) {
                throw new ErroIa('Este PDF parece escaneado e tem páginas demais. Envie até ' . $maxImagens . ' páginas.');
            }

            $imagens = $this->pdfParaImagens($pdf, $dir, $paginas);

            return [
                'origem' => 'pdf_imagem',
                'imagens' => $imagens,
                'texto' => null,
                'avisos' => ['PDF lido como imagem.'],
                'pdf_temporario' => $pdf,
                'dir_temporario' => $dir,
            ];
        } catch (\Throwable $e) {
            $this->limpar(['dir_temporario' => $dir]);
            throw $e;
        }
    }

    /** @return array<int, array{mime: string, dados: string, nome: string}> */
    private function pdfParaImagens(string $pdf, string $dir, int $paginas): array
    {
        $prefixo = $dir . '/pagina';
        $this->executar([
            'pdftoppm',
            '-jpeg',
            '-r',
            (string) $this->config['pdf_dpi'],
            '-scale-to',
            '1800',
            '-jpegopt',
            'quality=85',
            '-f',
            '1',
            '-l',
            (string) $paginas,
            $pdf,
            $prefixo,
        ]);

        $arquivos = glob($prefixo . '-*.jpg') ?: [];
        sort($arquivos, SORT_NATURAL);

        if ($arquivos === []) {
            throw new ErroIa('Não foi possível converter o PDF em imagem.');
        }

        $imagens = [];
        foreach ($arquivos as $indice => $arquivo) {
            $dados = file_get_contents($arquivo);
            if ($dados === false) {
                throw new ErroIa('Não foi possível ler uma página do PDF.');
            }

            $imagens[] = [
                'mime' => 'image/jpeg',
                'dados' => base64_encode($dados),
                'nome' => 'Pagina ' . ($indice + 1),
            ];
        }

        return $imagens;
    }

    private function contarPaginasPdf(string $pdf): int
    {
        $saida = $this->executar(['pdfinfo', $pdf]);

        if (preg_match('/^Pages:\s+(\d+)/m', $saida, $m) !== 1) {
            throw new ErroIa('Não foi possível identificar as páginas do PDF.');
        }

        return max(1, (int) $m[1]);
    }

    private function extrairTextoPdf(string $pdf): string
    {
        $texto = $this->executar(['pdftotext', '-layout', '-enc', 'UTF-8', $pdf, '-']);

        return trim($texto);
    }

    /** @return array{origem: string, imagens: array<int, array{mime: string, dados: string, nome: string}>, texto: string, avisos: array<int, string>, pdf_temporario: null, dir_temporario: null} */
    private function resultadoTexto(string $origem, string $texto, array $avisos): array
    {
        return [
            'origem' => $origem,
            'imagens' => [],
            'texto' => $this->limitarTexto($texto),
            'avisos' => $avisos,
            'pdf_temporario' => null,
            'dir_temporario' => null,
        ];
    }

    private function limitarTexto(string $texto): string
    {
        $texto = trim($texto);
        $maximo = (int) $this->config['max_text_chars'];

        if ($texto === '') {
            throw new ErroIa('O arquivo não contém texto legível.');
        }

        if (mb_strlen($texto) > $maximo) {
            throw new ErroIa('O conteúdo da folha é muito extenso para leitura automática.');
        }

        return $texto;
    }

    private function lerTexto(string $arquivo): string
    {
        $texto = file_get_contents($arquivo);

        if ($texto === false) {
            throw new ErroIa('Não foi possível ler o arquivo.');
        }

        if ($texto === '') {
            throw new ErroIa('O arquivo está vazio.');
        }

        if (!mb_check_encoding($texto, 'UTF-8')) {
            $texto = mb_convert_encoding($texto, 'UTF-8', 'ISO-8859-1');
        }

        return $this->limitarTexto($texto);
    }

    private function criarDirTemporario(): string
    {
        $base = __DIR__ . '/../../../storage/ia/tmp';
        $dir = $base . '/' . bin2hex(random_bytes(8));

        if (!is_dir($base) && !mkdir($base, 0775, true) && !is_dir($base)) {
            throw new ErroIa('Não foi possível preparar o armazenamento temporário.');
        }

        if (!mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new ErroIa('Não foi possível preparar o armazenamento temporário.');
        }

        return $dir;
    }

    private function mime(string $arquivo): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? finfo_file($finfo, $arquivo) : false;

        if ($finfo !== false) {
            finfo_close($finfo);
        }

        return is_string($mime) ? $mime : 'application/octet-stream';
    }

    private function nomeSeguro(string $nome): string
    {
        return mb_substr(preg_replace('/[^A-Za-z0-9._ -]/u', '', basename($nome)) ?: 'folha', 0, 80);
    }

    private function mensagemUpload(int $erro): string
    {
        return match ($erro) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'O arquivo excede o limite de envio.',
            UPLOAD_ERR_PARTIAL => 'O envio do arquivo foi interrompido. Tente novamente.',
            UPLOAD_ERR_NO_FILE => 'Selecione um arquivo para enviar.',
            default => 'Não foi possível receber o arquivo.',
        };
    }

    /**
     * @param array<int, string> $argumentos
     */
    private function executar(array $argumentos): string
    {
        $descritores = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $processo = proc_open($argumentos, $descritores, $pipes);

        if (!is_resource($processo)) {
            throw new ErroIa('Não foi possível processar o arquivo.');
        }

        fclose($pipes[0]);
        $saida = stream_get_contents($pipes[1]);
        $erro = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($processo);

        if ($status !== 0) {
            $detalhe = trim((string) $erro);

            if ($detalhe === '') {
                $detalhe = 'Comando finalizado com código ' . $status . '.';
            }

            throw new ErroIa('Não foi possível ler o arquivo enviado.', $detalhe);
        }

        return is_string($saida) ? $saida : '';
    }
}
