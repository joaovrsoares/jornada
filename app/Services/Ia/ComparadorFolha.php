<?php

declare(strict_types=1);

namespace App\Services\Ia;

use App\Dominio\ApuradorJornada;
use App\Dominio\ConfiguracaoJornada;
use App\Dominio\Jornada;
use App\Dominio\ResolvedorConfiguracaoJornada;
use App\Repositorios\ConfiguracoesJornada;
use PDO;

final class ComparadorFolha
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Compara os registros do mês gravados no banco com os dias revisados do espelho da empresa,
     * respeitando a configuração de jornada vigente em cada data.
     *
     * @param array<int, array<string, mixed>> $diasRevisados
     * @return array<string, mixed>
     */
    public function comparar(
        int $usuarioId,
        string $mes,
        array $diasRevisados,
        int $cargaDiaria = 480,
        int $tolerancia = 10,
        ?ResolvedorConfiguracaoJornada $resolvedor = null
    ): array {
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

        if ($resolvedor === null) {
            $resolvedor = (new ConfiguracoesJornada($this->pdo))->resolvedorParaUsuario([
                'id' => $usuarioId,
                'carga_diaria_minutos' => $cargaDiaria,
                'tolerancia_minutos' => $tolerancia,
            ]);
        }

        return self::compararRegistros($mes, $jornadaPorData, $diasRevisados, $resolvedor);
    }

    /**
     * Núcleo puro da comparação mensal (testável sem PDO).
     *
     * @param array<string, array<string, mixed>> $jornadaPorData
     * @param array<int, array<string, mixed>> $diasRevisados
     * @return array<string, mixed>
     */
    public static function compararRegistros(
        string $mes,
        array $jornadaPorData,
        array $diasRevisados,
        ResolvedorConfiguracaoJornada $resolvedor,
        ?string $hoje = null
    ): array {
        $hoje = $hoje ?? date('Y-m-d');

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
            'incompletos_jornada' => 0,
            'incompletos_folha' => 0,
            'total_previsto' => 0,
            'total_folha' => 0,
            'total_jornada' => 0,
            'intervalo_folha' => 0,
            'intervalo_jornada' => 0,
            'extras_folha' => 0,
            'extras_jornada' => 0,
            'faltantes_folha' => 0,
            'faltantes_jornada' => 0,
            'saldo_folha' => 0,
            'saldo_jornada' => 0,
        ];

        foreach ($datas as $data) {
            $folha = $folhaPorData[$data] ?? null;
            $jornada = $jornadaPorData[$data] ?? null;
            $diaEscala = $resolvedor->resolverDia($data);
            $permiteVirada = !empty($diaEscala['atravessa_meia_noite']);

            $folhaNormalizada = $folha !== null ? [
                'data' => $data,
                'tipo' => (string) ($folha['tipo'] ?? 'normal'),
                'entrada' => $folha['entrada'] ?? null,
                'saida_intervalo' => $folha['saida_intervalo'] ?? null,
                'retorno_intervalo' => $folha['retorno_intervalo'] ?? null,
                'saida' => $folha['saida'] ?? null,
            ] : null;

            $apFolha = $folhaNormalizada !== null
                ? ApuradorJornada::apurarDia($folhaNormalizada, $diaEscala, $hoje)
                : null;
            $apJornada = $jornada !== null
                ? ApuradorJornada::apurarDia($jornada, $diaEscala, $hoje)
                : null;

            $minutosPrevistos = $apJornada !== null
                ? (int) $apJornada['minutos_previstos']
                : ($apFolha !== null ? (int) $apFolha['minutos_previstos'] : (int) $diaEscala['carga_prevista_minutos']);

            $minutosFolha = $apFolha !== null ? (int) $apFolha['minutos_trabalhados'] : null;
            $minutosJornada = $apJornada !== null ? (int) $apJornada['minutos_trabalhados'] : null;
            $intervaloFolha = $apFolha !== null ? (int) $apFolha['minutos_intervalo'] : null;
            $intervaloJornada = $apJornada !== null ? (int) $apJornada['minutos_intervalo'] : null;
            $saldoFolha = $apFolha !== null ? $apFolha['saldo_minutos'] : null;
            $saldoJornada = $apJornada !== null ? $apJornada['saldo_minutos'] : null;

            $linhaFolha = $folhaNormalizada !== null ? ApuradorJornada::linhaDoTempo($folhaNormalizada, $permiteVirada) : null;
            $linhaJornada = $jornada !== null ? ApuradorJornada::linhaDoTempo($jornada, $permiteVirada) : null;

            $diferencas = [];
            foreach (array_keys(Jornada::CAMPOS_BATIDA) as $campo) {
                $a = $linhaFolha[$campo] ?? null;
                $b = $linhaJornada[$campo] ?? null;
                $diferencas[$campo] = ($a === null || $b === null) ? null : ($a - $b);
            }

            $diferencas['intervalo'] = ($intervaloFolha === null || $intervaloJornada === null)
                ? null
                : ($intervaloFolha - $intervaloJornada);
            $diferencas['total'] = ($minutosFolha === null || $minutosJornada === null)
                ? null
                : ($minutosFolha - $minutosJornada);
            $diferencas['saldo'] = ($saldoFolha === null || $saldoJornada === null)
                ? null
                : ($saldoFolha - $saldoJornada);

            $ehDescansoEscala = empty($diaEscala['trabalha_escala']);
            $semBatidas = !self::temBatida($folhaNormalizada) && !self::temBatida($jornada);
            $ocorrenciaEspecial = in_array((string) ($folhaNormalizada['tipo'] ?? 'normal'), ['feriado', 'atestado', 'ferias'], true)
                || in_array((string) ($jornada['tipo'] ?? 'normal'), ['feriado', 'atestado', 'ferias'], true);

            $statusDescanso = Jornada::ehFimDeSemana($data) ? 'final_semana' : 'descanso_escala';

            $status = match (true) {
                $ehDescansoEscala && $semBatidas && !$ocorrenciaEspecial => $statusDescanso,
                $folha !== null && $jornada === null => 'so_folha',
                $folha === null && $jornada !== null => 'so_jornada',
                self::temDiferenca($diferencas, $folhaNormalizada, $jornada) => 'divergente',
                default => 'igual',
            };

            if ($status === 'so_folha') {
                $totais['so_folha']++;
            } elseif ($status === 'so_jornada') {
                $totais['so_jornada']++;
            } elseif ($status === 'divergente') {
                $totais['divergentes']++;
            }

            if ($apJornada !== null && ($apJornada['situacao_marcacao'] ?? '') === 'incompleta') {
                $totais['incompletos_jornada']++;
            }
            if ($apFolha !== null && ($apFolha['situacao_marcacao'] ?? '') === 'incompleta') {
                $totais['incompletos_folha']++;
            }

            $totais['total_previsto'] += $minutosPrevistos;

            if ($minutosFolha !== null) {
                $totais['total_folha'] += $minutosFolha;
            }
            if ($minutosJornada !== null) {
                $totais['total_jornada'] += $minutosJornada;
            }
            if ($intervaloFolha !== null) {
                $totais['intervalo_folha'] += $intervaloFolha;
            }
            if ($intervaloJornada !== null) {
                $totais['intervalo_jornada'] += $intervaloJornada;
            }
            if ($apFolha !== null) {
                $totais['extras_folha'] += (int) $apFolha['minutos_extras'];
                $totais['faltantes_folha'] += (int) $apFolha['minutos_faltantes'];
            }
            if ($apJornada !== null) {
                $totais['extras_jornada'] += (int) $apJornada['minutos_extras'];
                $totais['faltantes_jornada'] += (int) $apJornada['minutos_faltantes'];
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
                'minutos_previstos' => $minutosPrevistos,
                'minutos_folha' => $minutosFolha,
                'minutos_jornada' => $minutosJornada,
                'intervalo_folha' => $intervaloFolha,
                'intervalo_jornada' => $intervaloJornada,
                'saldo_folha' => $saldoFolha,
                'saldo_jornada' => $saldoJornada,
                'situacao_folha' => $apFolha['situacao_marcacao'] ?? null,
                'situacao_jornada' => $apJornada['situacao_marcacao'] ?? null,
                'ausentes_folha' => $apFolha['marcacoes_ausentes'] ?? [],
                'ausentes_jornada' => $apJornada['marcacoes_ausentes'] ?? [],
                'diferencas' => $diferencas,
                'status' => $status,
            ];
        }

        $totais['diferenca_total'] = $totais['total_folha'] - $totais['total_jornada'];
        $totais['diferenca_saldo'] = $totais['saldo_folha'] - $totais['saldo_jornada'];

        $ultimoDiaMes = Jornada::mesValido($mes)
            ? sprintf('%s-%02d', $mes, (int) date('t', strtotime($mes . '-01')))
            : date('Y-m-t');
        $vigencias = $resolvedor->vigenciasNoPeriodo($mes . '-01', $ultimoDiaMes);

        return [
            'mes' => $mes,
            'linhas' => $linhas,
            'totais' => $totais,
            'vigencias' => array_map(
                static fn(array $v): string => date('d/m', strtotime((string) $v['efetivo_inicio']))
                    . '–' . date('d/m', strtotime((string) $v['efetivo_fim']))
                    . ': ' . ConfiguracaoJornada::descreverResumo($v),
                $vigencias
            ),
        ];
    }

    private static function temBatida(?array $registro): bool
    {
        if ($registro === null) {
            return false;
        }

        foreach (array_keys(Jornada::CAMPOS_BATIDA) as $campo) {
            if (Jornada::paraMinutos($registro[$campo] ?? null) !== null) {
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
    private static function temDiferenca(array $diferencas, ?array $folha, ?array $jornada): bool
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

        foreach (array_keys(Jornada::CAMPOS_BATIDA) as $campo) {
            $a = Jornada::paraMinutos($folha[$campo] ?? null);
            $b = Jornada::paraMinutos($jornada[$campo] ?? null);

            if ($a !== $b) {
                return true;
            }
        }

        return false;
    }
}
