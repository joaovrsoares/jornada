<?php

declare(strict_types=1);

namespace App\Services\Ia;

use App\Controllers\RegistrarController;

final class ValoresIa
{
    public static function data(mixed $valor, ?string $mesReferencia = null): ?string
    {
        if (!is_scalar($valor)) {
            return null;
        }

        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $m) === 1) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1])
                ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3])
                : null;
        }

        if (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{2,4})$/', $texto, $m) === 1) {
            $ano = (int) $m[3];
            if ($ano < 100) {
                $ano += 2000;
            }

            return checkdate((int) $m[2], (int) $m[1], $ano)
                ? sprintf('%04d-%02d-%02d', $ano, $m[2], $m[1])
                : null;
        }

        if (preg_match('/^(\d{1,2})[\/.-](\d{1,2})$/', $texto, $m) === 1) {
            $referencia = $mesReferencia !== null && RegistrarController::mesValido($mesReferencia)
                ? $mesReferencia
                : date('Y-m');
            [$ano, $mes] = array_map('intval', explode('-', $referencia));

            return checkdate($mes, (int) $m[1], $ano)
                ? sprintf('%04d-%02d-%02d', $ano, $mes, $m[1])
                : null;
        }

        return null;
    }

    public static function hora(mixed $valor): ?string
    {
        if (!is_scalar($valor) || self::horaAusente($valor)) {
            return null;
        }

        $texto = trim((string) $valor);

        if (preg_match('/^(\d{1,2})\s*[hH]$/', $texto, $m) === 1) {
            $texto = $m[1] . ':00';
        } else {
            $texto = str_replace(['h', 'H', '.'], ':', $texto);
        }

        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $texto, $m) !== 1) {
            if (preg_match('/^(\d{1,2})$/', $texto, $m) !== 1) {
                return null;
            }

            $m[2] = '00';
        }

        $hora = (int) $m[1];
        $minuto = (int) $m[2];

        return $hora <= 23 && $minuto <= 59
            ? sprintf('%02d:%02d', $hora, $minuto)
            : null;
    }

    public static function horaAusente(mixed $valor): bool
    {
        if ($valor === null || is_array($valor)) {
            return true;
        }

        $texto = trim((string) $valor);

        return $texto === '' || in_array($texto, ['-', '--', '--:--', '—', '–'], true);
    }

    public static function tipo(mixed $valor): ?string
    {
        if (!is_scalar($valor)) {
            return null;
        }

        $texto = trim((string) $valor);
        if ($texto === '') {
            return 'normal';
        }

        $texto = strtr(mb_strtolower($texto), [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ]);

        return match (true) {
            $texto === 'normal', $texto === 'trabalho', $texto === 'expediente', $texto === 'dia normal' => 'normal',
            $texto === 'atestado', str_contains($texto, 'atestado') => 'atestado',
            $texto === 'ferias', str_contains($texto, 'ferias') => 'ferias',
            $texto === 'folga', str_contains($texto, 'folga') => 'folga',
            $texto === 'feriado', str_contains($texto, 'feriado') => 'feriado',
            $texto === 'falta', str_contains($texto, 'falta') => 'falta',
            default => null,
        };
    }
}
