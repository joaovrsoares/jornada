<?php

declare(strict_types=1);

namespace App\Services;

use App\Apresentacao\Ponto;
use App\Core\Database;
use App\Dominio\ConfiguracaoJornada;
use App\Dominio\Jornada;
use App\Dominio\ResolvedorConfiguracaoJornada;
use App\Repositorios\ConfiguracoesJornada;

final class RelatorioMensal
{
    /**
     * Carrega e apura os registros de um mês respeitando a configuração vigente
     * em cada data (inclusive em meses com mudança de jornada no meio do período).
     *
     * @return array<string, mixed>
     */
    public static function carregar(
        int $usuarioId,
        string $mes,
        int $cargaDiariaLegada = 480,
        int $toleranciaLegada = 10,
        ?ResolvedorConfiguracaoJornada $resolvedor = null
    ): array {
        $mes = Jornada::mesValido($mes) ? $mes : date('Y-m');
        $hoje = date('Y-m-d');
        $pdo = Database::connection();

        if ($resolvedor === null) {
            $repo = new ConfiguracoesJornada($pdo);
            $resolvedor = $repo->resolvedorParaUsuario([
                'id' => $usuarioId,
                'carga_diaria_minutos' => $cargaDiariaLegada,
                'tolerancia_minutos' => $toleranciaLegada,
            ]);
        }

        $stmt = $pdo->prepare(
            'SELECT * FROM registros_ponto
             WHERE usuario_id = :usuario_id AND data LIKE :mes
             ORDER BY data ASC'
        );
        $stmt->execute([
            'usuario_id' => $usuarioId,
            'mes' => $mes . '-%',
        ]);
        $registros = $stmt->fetchAll();

        $porData = [];
        foreach ($registros as $r) {
            $porData[(string) $r['data']] = $r;
        }

        $primeiroDia = $mes . '-01';
        $ultimoDiaNum = (int) date('t', strtotime($primeiroDia));
        $ultimoDia = sprintf('%s-%02d', $mes, $ultimoDiaNum);

        // Total previsto do mês inteiro segundo a vigência de cada data
        $totalPrevistoMes = 0;
        $diasPrevistosMes = 0;
        $usaIntervaloNoMes = false;

        for ($d = 1; $d <= $ultimoDiaNum; $d++) {
            $iso = sprintf('%s-%02d', $mes, $d);
            $diaEscala = $resolvedor->resolverDia($iso);
            $reg = $porData[$iso] ?? null;

            if (($diaEscala['formato_marcacao'] ?? 'com_intervalo') === 'com_intervalo') {
                $usaIntervaloNoMes = true;
            }

            if ($reg !== null && (!empty($reg['saida_intervalo']) || !empty($reg['retorno_intervalo']))) {
                $usaIntervaloNoMes = true;
            }

            $tipoDia = (string) ($reg['tipo'] ?? 'normal');
            if ($reg !== null && in_array($tipoDia, Jornada::TIPOS_OCORRENCIA, true)) {
                continue;
            }

            if ($tipoDia === 'falta') {
                $meta = (int) ($diaEscala['carga_prevista_minutos'] ?: $diaEscala['carga_escala_minutos']);
                if ($meta > 0) {
                    $totalPrevistoMes += $meta;
                    $diasPrevistosMes++;
                }
                continue;
            }

            if (!empty($diaEscala['trabalha_previsto'])) {
                $totalPrevistoMes += (int) $diaEscala['carga_prevista_minutos'];
                $diasPrevistosMes++;
            }
        }

        $totalTrabalhado = 0;
        $totalIntervalo = 0;
        $totalPermanencia = 0;
        $horasExtras = 0;
        $horasDebito = 0;
        $saldoLiquido = 0;
        $diasIncompletos = 0;
        $ocorrencias = [
            'normal' => 0,
            'atestado' => 0,
            'ferias' => 0,
            'folga' => 0,
            'feriado' => 0,
            'falta' => 0,
        ];

        foreach ($registros as &$registro) {
            $diaEscala = $resolvedor->resolverDia((string) $registro['data']);
            $registro = Ponto::enriquecerRegistro($registro, $diaEscala, 0, $hoje);

            $totalTrabalhado += (int) ($registro['minutos_trabalhados'] ?? 0);
            $totalIntervalo += (int) ($registro['minutos_intervalo'] ?? 0);
            $totalPermanencia += (int) ($registro['minutos_permanencia'] ?? 0);

            if (($registro['situacao_marcacao'] ?? '') === 'incompleta') {
                $diasIncompletos++;
            }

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

        $vigenciasDoMes = $resolvedor->vigenciasNoPeriodo($primeiroDia, $ultimoDia);
        $resumosVigencias = array_map(
            static function (array $v): array {
                return [
                    'inicio_br' => date('d/m/Y', strtotime((string) $v['efetivo_inicio'])),
                    'fim_br' => date('d/m/Y', strtotime((string) $v['efetivo_fim'])),
                    'resumo' => ConfiguracaoJornada::descreverResumo($v),
                    'tolerancia' => (int) ($v['tolerancia_minutos'] ?? 10),
                ];
            },
            $vigenciasDoMes
        );

        return [
            'mes' => $mes,
            'registros' => $registros,
            'totalPrevistoMes' => $totalPrevistoMes,
            'diasPrevistosMes' => $diasPrevistosMes,
            'totalTrabalhado' => $totalTrabalhado,
            'totalIntervalo' => $totalIntervalo,
            'totalPermanencia' => $totalPermanencia,
            'horasExtras' => $horasExtras,
            'horasDebito' => $horasDebito,
            'horasFaltantes' => abs($horasDebito),
            'saldoLiquido' => $saldoLiquido,
            'diasIncompletos' => $diasIncompletos,
            'ocorrencias' => $ocorrencias,
            'vigenciasDoMes' => $resumosVigencias,
            'usaIntervaloNoMes' => $usaIntervaloNoMes,
        ];
    }
}
