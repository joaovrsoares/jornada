<?php

declare(strict_types=1);

namespace App\Services\Ia;

interface ProvedorVisao
{
    /**
     * @param array<int, array{mime: string, dados: string, nome: string}> $imagens
     *
     * @return string Texto bruto devolvido pelo modelo.
     */
    public function extrair(string $prompt, array $imagens, ?string $texto): string;
}
