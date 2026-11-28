<?php

declare(strict_types=1);

namespace App\Services\Ia;

final class DetectorPdf
{
    /**
     * Decide se o texto extraído de um PDF tem dados suficientes para ir
     * diretamente à IA, em vez de rasterizar as páginas.
     */
    public static function pareceFolhaTextual(string $texto): bool
    {
        $texto = trim($texto);

        if (mb_strlen($texto) < 80) {
            return false;
        }

        $datas = preg_match_all(
            '/\b\d{1,2}[\/.\-]\d{1,2}(?:[\/.\-]\d{2,4})?\b/u',
            $texto
        ) ?: 0;

        $horas = preg_match_all(
            '/\b\d{1,2}\s*[:hH]\s*\d{2}\b/u',
            $texto
        ) ?: 0;

        $documento = preg_match(
            '/\b(atestado|afastamento|f[eé]rias|licen[cç]a|folga|feriado|certificado)\b/iu',
            $texto
        ) === 1;

        return $datas >= 1 && ($horas >= 2 || $documento);
    }
}
