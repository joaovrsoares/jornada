<?php

declare(strict_types=1);

namespace App\Services\Ia;

use JsonException;

final class RespostaJson
{
    /** @return array<string, mixed> */
    public static function decodificar(string $resposta, string $contexto = 'A leitura'): array
    {
        $texto = trim($resposta);
        $texto = (string) preg_replace('/^```(?:json)?\s*/i', '', $texto);
        $texto = (string) preg_replace('/\s*```$/', '', $texto);

        $inicio = strpos($texto, '{');
        $fim = strrpos($texto, '}');

        if ($inicio === false || $fim === false || $fim <= $inicio) {
            throw new ErroIa($contexto . ' não retornou um JSON válido.');
        }

        try {
            $dados = json_decode(substr($texto, $inicio, $fim - $inicio + 1), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ErroIa($contexto . ' retornou dados em formato inválido.', $e->getMessage());
        }

        if (!is_array($dados)) {
            throw new ErroIa($contexto . ' retornou dados em formato inválido.');
        }

        return $dados;
    }
}
