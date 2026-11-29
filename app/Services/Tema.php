<?php

declare(strict_types=1);

namespace App\Services;

final class Tema
{
    public const SISTEMA = 'sistema';
    public const CLARO = 'claro';
    public const ESCURO = 'escuro';

    public static function normalizar(mixed $valor): string
    {
        return in_array($valor, [self::SISTEMA, self::CLARO, self::ESCURO], true)
            ? (string) $valor
            : self::SISTEMA;
    }
}
