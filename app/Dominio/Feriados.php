<?php

declare(strict_types=1);

namespace App\Dominio;

/**
 * Feriados nacionais usados para não apontar faltas em dias sem lançamento.
 *
 * Inclui os feriados civis fixos, a Sexta-feira Santa e os pontos
 * facultativos de Carnaval e Corpus Christi, que fecham a maioria dos
 * escritórios. O usuário continua podendo lançar trabalho normalmente nesses
 * dias — a marcação só evita que o dia vire uma pendência de falta.
 */
final class Feriados
{
    /** @var array<int, array<string, string>> */
    private static array $cache = [];

    /**
     * @return array<string, string> data ISO => nome do feriado
     */
    public static function doAno(int $ano): array
    {
        if (isset(self::$cache[$ano])) {
            return self::$cache[$ano];
        }

        $feriados = [
            sprintf('%04d-01-01', $ano) => 'Confraternização Universal',
            sprintf('%04d-04-21', $ano) => 'Tiradentes',
            sprintf('%04d-05-01', $ano) => 'Dia do Trabalho',
            sprintf('%04d-09-07', $ano) => 'Independência',
            sprintf('%04d-10-12', $ano) => 'Nossa Senhora Aparecida',
            sprintf('%04d-11-02', $ano) => 'Finados',
            sprintf('%04d-11-15', $ano) => 'Proclamação da República',
            sprintf('%04d-12-25', $ano) => 'Natal',
        ];

        // Feriado nacional desde a Lei 14.759/2023.
        if ($ano >= 2024) {
            $feriados[sprintf('%04d-11-20', $ano)] = 'Consciência Negra';
        }

        $pascoa = self::pascoa($ano);
        $feriados[date('Y-m-d', strtotime('-2 days', $pascoa))] = 'Sexta-feira Santa';
        $feriados[date('Y-m-d', strtotime('-47 days', $pascoa))] = 'Carnaval';
        $feriados[date('Y-m-d', strtotime('+60 days', $pascoa))] = 'Corpus Christi';

        ksort($feriados);

        return self::$cache[$ano] = $feriados;
    }

    public static function nome(string $data): ?string
    {
        if (!Jornada::dataValida($data)) {
            return null;
        }

        return self::doAno((int) substr($data, 0, 4))[$data] ?? null;
    }

    public static function ehFeriado(string $data): bool
    {
        return self::nome($data) !== null;
    }

    /**
     * Domingo de Páscoa pelo algoritmo de Meeus/Jones/Butcher.
     */
    private static function pascoa(int $ano): int
    {
        $a = $ano % 19;
        $b = intdiv($ano, 100);
        $c = $ano % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mes = intdiv($h + $l - 7 * $m + 114, 31);
        $dia = (($h + $l - 7 * $m + 114) % 31) + 1;

        return (int) strtotime(sprintf('%04d-%02d-%02d 12:00:00', $ano, $mes, $dia));
    }
}
