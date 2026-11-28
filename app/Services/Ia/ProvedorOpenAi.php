<?php

declare(strict_types=1);

namespace App\Services\Ia;

final class ProvedorOpenAi implements ProvedorVisao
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
                'type' => 'image_url',
                'image_url' => [
                    'url' => 'data:' . $imagem['mime'] . ';base64,' . $imagem['dados'],
                ],
            ];
        }

        $dadosRequisicao = [
            'model' => $this->config['model'],
            'messages' => [
                ['role' => 'user', 'content' => $conteudo],
            ],
            'max_tokens' => (int) $this->config['max_tokens'],
            'temperature' => 0.1,
            'stream' => false,
        ];

        if (!empty($this->config['json_mode'])) {
            $dadosRequisicao['response_format'] = ['type' => 'json_object'];
        }

        if (!empty($this->config['disable_thinking'])) {
            $dadosRequisicao['thinking'] = ['type' => 'disabled'];
        }

        $dados = (new ClienteProvedor($this->transporte))->enviar(
            (string) $this->config['endpoint'],
            [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->config['api_key'],
            ],
            $dadosRequisicao,
            (int) $this->config['timeout']
        );

        $textoResposta = $dados['choices'][0]['message']['content'] ?? null;

        if (is_array($textoResposta)) {
            $partes = [];
            foreach ($textoResposta as $parte) {
                if (is_array($parte) && isset($parte['text'])) {
                    $partes[] = (string) $parte['text'];
                }
            }
            $textoResposta = implode("\n", $partes);
        }

        if (!is_string($textoResposta) || trim($textoResposta) === '') {
            $escolha = $dados['choices'][0] ?? [];
            $mensagem = is_array($escolha['message'] ?? null) ? $escolha['message'] : [];
            $detalhe = 'finish_reason=' . (string) ($escolha['finish_reason'] ?? '?')
                . '; content_len=' . (is_string($textoResposta) ? strlen($textoResposta) : 0)
                . '; reasoning_len=' . strlen((string) ($mensagem['reasoning_content'] ?? ''))
                . '; usage=' . json_encode($dados['usage'] ?? [], JSON_UNESCAPED_UNICODE)
                . '; keys=' . implode(',', array_keys($dados));

            throw new ErroIa('Não foi possível extrair dados desta folha. Tente novamente ou envie uma imagem mais nítida.', $detalhe);
        }

        return $textoResposta;
    }
}
