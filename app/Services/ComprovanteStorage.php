<?php

declare(strict_types=1);

namespace App\Services;

final class ComprovanteStorage
{
    private readonly string $base;

    public function __construct(?string $base = null)
    {
        $this->base = $base ?? __DIR__ . '/../../storage/comprovantes';
    }

    public function remover(?string $relativo): void
    {
        if ($relativo === null || $relativo === '') {
            return;
        }

        $base = realpath($this->base);

        if ($base === false) {
            return;
        }

        $caminho = realpath($base . '/' . $relativo);

        if ($caminho === false || !str_starts_with($caminho, $base . DIRECTORY_SEPARATOR)) {
            return;
        }

        if (is_file($caminho)) {
            @unlink($caminho);
        }
    }
}
