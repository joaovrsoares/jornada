<?php

declare(strict_types=1);

namespace App\Services\Ia;

final class ProvedorAnthropic implements ProvedorVisao
{
    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly array $config,
        private readonly TransporteHttp $transporte
    ) {
    }

    public function extrair(string $prompt, array $imagens, ?string $texto): string
    {
        $conteudo = [
            ['type' => 'text', 'text' => $prompt],
        ];

        if ($texto !== null && trim($texto) !== '') {
            $conteudo[] = [
                'type' => 'text',
                'text' => "DADOS EXTRAÍDOS DA FOLHA DE PONTO:\n" . $texto,
            ];
        }

        foreach ($imagens as $imagem) {
            $conteudo[] = [
                'type' => 'image',
                'source' => [
                    'type' => 'base64',
                    'media_type' => $imagem['mime'],
                    'data' => $imagem['dados'],
                ],
            ];
        }

        $dados = (new ClienteProvedor($this->transporte))->enviar(
            (string) $this->config['endpoint'],
            [
                'Content-Type: application/json',
                'x-api-key: ' . $this->config['api_key'],
                'anthropic-version: ' . $this->config['anthropic_version'],
            ],
            [
                'model' => $this->config['model'],
                'max_tokens' => (int) $this->config['max_tokens'],
                'temperature' => 0.1,
                'messages' => [
                    ['role' => 'user', 'content' => $conteudo],
                ],
            ],
            (int) $this->config['timeout']
        );

        if (!isset($dados['content']) || !is_array($dados['content'])) {
            throw new ErroIa('A leitura retornou uma resposta inesperada.', 'Formato de resposta inválido.');
        }

        $partes = [];
        foreach ($dados['content'] as $bloco) {
            if (is_array($bloco) && ($bloco['type'] ?? '') === 'text' && isset($bloco['text'])) {
                $partes[] = (string) $bloco['text'];
            }
        }

        if ($partes === []) {
            $detalhe = 'stop_reason=' . (string) ($dados['stop_reason'] ?? '?')
                . '; usage=' . json_encode($dados['usage'] ?? [], JSON_UNESCAPED_UNICODE)
                . '; keys=' . implode(',', array_keys($dados));

            throw new ErroIa('Não foi possível extrair dados desta folha. Tente novamente ou envie uma imagem mais nítida.', $detalhe);
        }

        return implode("\n", $partes);
    }
}
