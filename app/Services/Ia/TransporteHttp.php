<?php

declare(strict_types=1);

namespace App\Services\Ia;

interface TransporteHttp
{
    /**
     * @param array<int, string> $headers
     * @return array{status: int, corpo: string, erro: ?string}
     */
    public function enviar(string $url, array $headers, string $corpo, int $timeout): array;
}
