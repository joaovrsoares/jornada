<?php

declare(strict_types=1);

namespace App\Services\Ia;

final class ConfiguracaoIa
{
    /** @return array<string, mixed> */
    public static function carregar(): array
    {
        static $config = null;

        if ($config === null) {
            $config = require __DIR__ . '/../../../config/ia.php';
        }

        return $config;
    }

    /** @param array<string, mixed> $config */
    public static function disponivel(array $config): bool
    {
        return !empty($config['enabled'])
            && in_array((string) ($config['wire'] ?? ''), ['openai', 'anthropic'], true)
            && trim((string) ($config['api_key'] ?? '')) !== ''
            && trim((string) ($config['endpoint'] ?? '')) !== ''
            && trim((string) ($config['model'] ?? '')) !== '';
    }
}
