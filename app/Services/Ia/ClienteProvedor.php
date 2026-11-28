<?php

declare(strict_types=1);

namespace App\Services\Ia;

final class ClienteProvedor
{
    public function __construct(private readonly TransporteHttp $transporte)
    {
    }

    /**
     * @param array<int, string> $headers
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function enviar(string $endpoint, array $headers, array $payload, int $timeout): array
    {
        $corpo = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($corpo === false) {
            throw new ErroIa('Não foi possível preparar a solicitação de leitura.');
        }

        $resposta = $this->transporte->enviar($endpoint, $headers, $corpo, $timeout);

        if ($resposta['erro'] !== null) {
            throw new ErroIa('Não foi possível concluir a leitura da folha.', $resposta['erro']);
        }

        if ($resposta['status'] < 200 || $resposta['status'] >= 300) {
            throw new ErroIa(
                'O serviço de leitura recusou a solicitação.',
                'HTTP ' . $resposta['status'] . ': ' . mb_substr($resposta['corpo'], 0, 800)
            );
        }

        $dados = json_decode($resposta['corpo'], true);
        if (!is_array($dados)) {
            throw new ErroIa('A leitura retornou uma resposta inesperada.', 'JSON inválido na resposta do provedor.');
        }

        return $dados;
    }
}
