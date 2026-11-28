<?php

declare(strict_types=1);

namespace App\Services;

use App\Controllers\RegistrarController;
use App\Core\Database;

final class RelatorioMensal
{
    /**
     * @return array{
     *     mes: string,
     *     registros: array<int, array<string, mixed>>,
     *     totalTrabalhado: int,
     *     horasExtras: int,
     *     horasDebito: int,
     *     saldoLiquido: int,
     *     ocorrencias: array<string, int>
     * }
     */
    public static function carregar(int $usuarioId, string $mes, int $cargaDiaria, int $tolerancia): array
    {
        $mes = RegistrarController::mesValido($mes) ? $mes : date('Y-m');

        $stmt = Database::connection()->prepare(
            'SELECT * FROM registros_ponto
             WHERE usuario_id = :usuario_id AND data LIKE :mes
             ORDER BY data ASC'
        );
        $stmt->execute([
            'usuario_id' => $usuarioId,
            'mes' => $mes . '-%',
        ]);
        $registros = $stmt->fetchAll();

        $totalTrabalhado = 0;
        $horasExtras = 0;
        $horasDebito = 0;
        $saldoLiquido = 0;
        $ocorrencias = [
            'normal' => 0,
            'atestado' => 0,
            'ferias' => 0,
            'folga' => 0,
            'feriado' => 0,
            'falta' => 0,
        ];

        foreach ($registros as &$registro) {
            $registro = RegistrarController::enriquecerRegistro($registro, $cargaDiaria, $tolerancia);
            $totalTrabalhado += (int) $registro['minutos_trabalhados'];

            $tipo = (string) ($registro['tipo'] ?? 'normal');
            if (isset($ocorrencias[$tipo])) {
                $ocorrencias[$tipo]++;
            }

            if ($registro['saldo_minutos'] !== null) {
                $saldo = (int) $registro['saldo_minutos'];
                $saldoLiquido += $saldo;

                if ($saldo > 0) {
                    $horasExtras += $saldo;
                } elseif ($saldo < 0) {
                    $horasDebito += $saldo;
                }
            }
        }
        unset($registro);

        return [
            'mes' => $mes,
            'registros' => $registros,
            'totalTrabalhado' => $totalTrabalhado,
            'horasExtras' => $horasExtras,
            'horasDebito' => $horasDebito,
            'saldoLiquido' => $saldoLiquido,
            'ocorrencias' => $ocorrencias,
        ];
    }
}
