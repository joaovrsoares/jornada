<?php

declare(strict_types=1);

namespace App\Services\Ia;

use App\Controllers\RegistrarController;
use DateTimeImmutable;

final class ExpansorPeriodos
{
    /**
     * Expande períodos de atestado/férias em dias individuais, incluindo
     * sábados, domingos e feriados.
     *
     * @param mixed $periodos
     * @return array{dias: array<int, array{data: string, tipo: string, periodo: bool}>, avisos: array<int, string>}
     */
    public static function expandir(mixed $periodos, string $mesReferencia): array
    {
        $dias = [];
        $avisos = [];

        if (!is_array($periodos)) {
            return ['dias' => [], 'avisos' => []];
        }

        foreach ($periodos as $periodo) {
            if (!is_array($periodo)) {
                continue;
            }

            $tipo = ValoresIa::tipo($periodo['tipo'] ?? null);
            if (!in_array($tipo, ['atestado', 'ferias', 'folga', 'feriado'], true)) {
                $avisos[] = 'Período ignorado: tipo de ocorrência não reconhecido.';
                continue;
            }

            $inicio = ValoresIa::data((string) ($periodo['data_inicio'] ?? ''), $mesReferencia);
            if ($inicio === null) {
                $avisos[] = 'Período de ' . self::rotulo($tipo) . ' ignorado: data inicial inválida.';
                continue;
            }

            $fim = ValoresIa::data((string) ($periodo['data_fim'] ?? ''), $mesReferencia);
            $quantidade = null;

            if ($fim !== null && $fim >= $inicio) {
                $quantidade = (int) (new DateTimeImmutable($inicio))->diff(new DateTimeImmutable($fim))->days + 1;
            } else {
                $diasInformados = filter_var($periodo['dias'] ?? null, FILTER_VALIDATE_INT);
                if (!is_int($diasInformados) || $diasInformados < 1) {
                    $avisos[] = 'Período de ' . self::rotulo($tipo) . ' ignorado: informe a data final ou a quantidade de dias.';
                    continue;
                }

                $quantidade = $diasInformados;
            }

            if ($quantidade > 366) {
                $quantidade = 366;
                $avisos[] = 'Período de ' . self::rotulo($tipo) . ' limitado a 366 dias.';
            }

            $cursor = new DateTimeImmutable($inicio);
            $ultimo = $cursor->modify('+' . ($quantidade - 1) . ' days');

            for ($i = 0; $i < $quantidade; $i++) {
                $dias[] = [
                    'data' => $cursor->modify('+' . $i . ' days')->format('Y-m-d'),
                    'tipo' => $tipo,
                    'periodo' => true,
                ];
            }

            $avisos[] = 'Período de ' . self::rotulo($tipo) . ' de '
                . $cursor->format('d/m/Y') . ' a ' . $ultimo->format('d/m/Y')
                . ' incluído (' . $quantidade . ' dia(s), contando fins de semana).';
        }

        return ['dias' => $dias, 'avisos' => $avisos];
    }

    private static function rotulo(string $tipo): string
    {
        return RegistrarController::ROTULOS_TIPO[$tipo] ?? $tipo;
    }
}
