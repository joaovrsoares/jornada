<?php

declare(strict_types=1);

namespace App\Services\Ia;

final class ProvedorFactory
{
    /**
     * @param array<string, mixed> $config
     */
    public static function criar(array $config, ?TransporteHttp $transporte = null): ProvedorVisao
    {
        if (!ConfiguracaoIa::disponivel($config)) {
            throw new ErroIa('A leitura por IA ainda não foi configurada.');
        }

        $transporte ??= new TransporteCurl();
        $wire = strtolower((string) ($config['wire'] ?? 'openai'));

        return match ($wire) {
            'openai' => new ProvedorOpenAi($config, $transporte),
            'anthropic' => new ProvedorAnthropic($config, $transporte),
            default => throw new ErroIa('Formato de API de IA não suportado.'),
        };
    }
}
