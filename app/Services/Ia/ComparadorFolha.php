<?php

declare(strict_types=1);

namespace App\Services\Ia;

use App\Controllers\RegistrarController;
use PDO;

final class ComparadorFolha
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<int, array<string, mixed>> $diasRevisados
     * @return array<string, mixed>
     */
    public function comparar(int $usuarioId, string $mes, array $diasRevisados, int $cargaDiaria, int $tolerancia): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM registros_ponto
             WHERE usuario_id = :usuario_id AND data LIKE :mes
             ORDER BY data ASC'
        );
        $stmt->execute([
            'usuario_id' => $usuarioId,
            'mes' => $mes . '-%',
        ]);

        $jornadaPorData = [];
        foreach ($stmt->fetchAll() as $registro) {
            $jornadaPorData[(string) $registro['data']] = $registro;
        }

        $folhaPorData = [];
        foreach ($diasRevisados as $dia) {
            $data = (string) ($dia['data'] ?? '');
            if ($data !== '') {
                $folhaPorData[$data] = $dia;
            }
        }

        $datas = array_values(array_unique(array_merge(
            array_keys($folhaPorData),
            array_keys($jornadaPorData)
        )));
        sort($datas);

        $linhas = [];
        $totais = [
            'dias_folha' => count($folhaPorData),
            'dias_jornada' => count($jornadaPorData),
            'so_folha' => 0,
            'so_jornada' => 0,
            'divergentes' => 0,
            'total_folha' => 0,
            'total_jornada' => 0,
            'saldo_folha' => 0,
            'saldo_jornada' => 0,
        ];

        foreach ($datas as $data) {
            $folha = $folhaPorData[$data] ?? null;
            $jornada = $jornadaPorData[$data] ?? null;

            $folhaNormalizada = $folha !== null ? [
                'data' => $data,
                'tipo' => (string) ($folha['tipo'] ?? 'normal'),
                'entrada' => $folha['entrada'] ?? null,
                'saida_intervalo' => $folha['saida_intervalo'] ?? null,
                'retorno_intervalo' => $folha['retorno_intervalo'] ?? null,
                'saida' => $folha['saida'] ?? null,
            ] : null;

            $minutosFolha = $folhaNormalizada !== null ? RegistrarController::calcularMinutos($folhaNormalizada) : null;
            $minutosJornada = $jornada !== null ? RegistrarController::calcularMinutos($jornada) : null;

            $saldoFolha = $folhaNormalizada !== null
                ? RegistrarController::calcularSaldoDia($folhaNormalizada, $cargaDiaria, $tolerancia)
                : null;
            $saldoJornada = $jornada !== null
                ? RegistrarController::calcularSaldoDia($jornada, $cargaDiaria, $tolerancia)
                : null;

            $diferencas = [];
            foreach (array_keys(RegistrarController::CAMPOS_BATIDA) as $campo) {
                $a = RegistrarController::paraMinutos($folhaNormalizada[$campo] ?? null);
                $b = RegistrarController::paraMinutos($jornada[$campo] ?? null);
                $diferencas[$campo] = ($a === null || $b === null) ? null : ($a - $b);
            }

            $diferencas['total'] = ($minutosFolha === null || $minutosJornada === null)
                ? null
                : ($minutosFolha - $minutosJornada);

            $fimDeSemana = RegistrarController::ehFimDeSemana($data);
            $semBatidas = !$this->temBatida($folhaNormalizada) && !$this->temBatida($jornada);
            $ocorrenciaEspecial = in_array((string) ($folhaNormalizada['tipo'] ?? 'normal'), ['feriado', 'atestado', 'ferias'], true)
                || in_array((string) ($jornada['tipo'] ?? 'normal'), ['feriado', 'atestado', 'ferias'], true);

            $status = match (true) {
                $fimDeSemana && $semBatidas && !$ocorrenciaEspecial => 'final_semana',
                $folha !== null && $jornada === null => 'so_folha',
                $folha === null && $jornada !== null => 'so_jornada',
                $this->temDiferenca($diferencas, $folha, $jornada) => 'divergente',
                default => 'igual',
            };

            if ($status === 'so_folha') {
                $totais['so_folha']++;
            } elseif ($status === 'so_jornada') {
                $totais['so_jornada']++;
            } elseif ($status === 'divergente') {
                $totais['divergentes']++;
            }

            if ($minutosFolha !== null) {
                $totais['total_folha'] += $minutosFolha;
            }
            if ($minutosJornada !== null) {
                $totais['total_jornada'] += $minutosJornada;
            }
            if ($saldoFolha !== null) {
                $totais['saldo_folha'] += $saldoFolha;
            }
            if ($saldoJornada !== null) {
                $totais['saldo_jornada'] += $saldoJornada;
            }

            $linhas[] = [
                'data' => $data,
                'data_br' => date('d/m/Y', strtotime($data)),
                'folha' => $folhaNormalizada,
                'jornada' => $jornada,
                'minutos_folha' => $minutosFolha,
                'minutos_jornada' => $minutosJornada,
                'saldo_folha' => $saldoFolha,
                'saldo_jornada' => $saldoJornada,
                'diferencas' => $diferencas,
                'status' => $status,
            ];
        }

        $totais['diferenca_total'] = $totais['total_folha'] - $totais['total_jornada'];
        $totais['diferenca_saldo'] = $totais['saldo_folha'] - $totais['saldo_jornada'];

        return [
            'mes' => $mes,
            'linhas' => $linhas,
            'totais' => $totais,
        ];
    }

    private function temBatida(?array $registro): bool
    {
        if ($registro === null) {
            return false;
        }

        foreach (array_keys(RegistrarController::CAMPOS_BATIDA) as $campo) {
            if (RegistrarController::paraMinutos($registro[$campo] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, ?int> $diferencas
     * @param array<string, mixed>|null $folha
     * @param array<string, mixed>|null $jornada
     */
    private function temDiferenca(array $diferencas, ?array $folha, ?array $jornada): bool
    {
        if ($folha === null || $jornada === null) {
            return false;
        }

        if ((string) ($folha['tipo'] ?? 'normal') !== (string) ($jornada['tipo'] ?? 'normal')) {
            return true;
        }

        foreach ($diferencas as $diferenca) {
            if ($diferenca !== null && $diferenca !== 0) {
                return true;
            }
        }

        // Campos presentes em um lado e ausentes no outro contam como divergência.
        foreach (array_keys(RegistrarController::CAMPOS_BATIDA) as $campo) {
            $a = RegistrarController::paraMinutos($folha[$campo] ?? null);
            $b = RegistrarController::paraMinutos($jornada[$campo] ?? null);

            if ($a !== $b) {
                return true;
            }
        }

        return false;
    }
}
