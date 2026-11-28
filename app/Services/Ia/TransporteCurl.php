<?php

declare(strict_types=1);

namespace App\Services\Ia;

final class TransporteCurl implements TransporteHttp
{
    public function enviar(string $url, array $headers, string $corpo, int $timeout): array
    {
        $curl = curl_init($url);

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $corpo,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING => '',
        ]);

        $resposta = curl_exec($curl);
        $erro = curl_error($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        curl_close($curl);

        return [
            'status' => $status,
            'corpo' => is_string($resposta) ? $resposta : '',
            'erro' => $erro !== '' ? $erro : null,
        ];
    }
}
