<?php

declare(strict_types=1);

namespace App\Dominio;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Motor operacional das escalas de trabalho (5x2, 4x3, 6x1 fixa/alternada, 12x36 e personalizada).
 *
 * Resolve de forma determinística, para qualquer data ISO YYYY-MM-DD, se o dia é
 * de trabalho ou descanso, qual a carga horária prevista, quantas marcações são
 * exigidas e se a jornada atravessa a meia-noite.
 */
final class EscalaTrabalho
{
    /**
     * Resolve as regras aplicáveis a uma data específica sob uma configuração de jornada.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function resolverDia(string $dataIso, array $config): array
    {
        $utc = new DateTimeZone('UTC');
        $dtAlvo = new DateTimeImmutable($dataIso . ' 12:00:00', $utc);
        $diaSemana = (int) $dtAlvo->format('w'); // 0 = Dom .. 6 = Sáb

        $tipoEscala = (string) ($config['tipo_escala'] ?? '5x2');
        $formatoBase = (string) ($config['formato_marcacao'] ?? 'com_intervalo');
        $intervaloBase = $formatoBase === 'sem_intervalo'
            ? 0
            : max(0, (int) ($config['intervalo_previsto_minutos'] ?? 60));
        $preAssinaladoBase = $formatoBase === 'com_intervalo' && !empty($config['intervalo_pre_assinalado']);
        $cargaBase = max(15, (int) ($config['carga_diaria_padrao_minutos'] ?? 480));
        $entradaBase = !empty($config['entrada_prevista']) ? Jornada::horaCurta((string) $config['entrada_prevista']) : null;
        $saidaBase = !empty($config['saida_prevista']) ? Jornada::horaCurta((string) $config['saida_prevista']) : null;
        $viradaBase = !empty($config['atravessa_meia_noite']);
        $tolerancia = max(0, min(60, (int) ($config['tolerancia_minutos'] ?? 10)));
        $trabalhaFeriados = !empty($config['trabalha_feriados']);
        $detalhes = is_array($config['detalhes_escala'] ?? null) ? $config['detalhes_escala'] : [];
        $ancoraTexto = (string) ($config['data_referencia_ciclo'] ?? $config['vigencia_inicio'] ?? $dataIso);
        if (!Jornada::dataValida($ancoraTexto)) {
            $ancoraTexto = $dataIso;
        }

        $trabalhaEscala = false;
        $cargaEscala = 0;
        $formatoDia = $formatoBase;
        $intervaloDia = $intervaloBase;
        $entradaDia = $entradaBase;
        $saidaDia = $saidaBase;
        $viradaDia = $viradaBase;
        $rotuloDia = 'Descanso';
        $posicaoCiclo = null;

        if ($tipoEscala === '12x36') {
            $delta = self::diferencaDias($ancoraTexto, $dataIso);
            $indice = self::moduloPositivo($delta, 2);
            $posicaoCiclo = $indice;
            $trabalhaEscala = ($indice === 0);
            $cargaEscala = $trabalhaEscala ? $cargaBase : 0;
            $rotuloDia = $trabalhaEscala ? 'Plantão 12x36' : 'Descanso 36h';
        } elseif ($tipoEscala === 'personalizada') {
            $ciclo = is_array($detalhes['ciclo'] ?? null) ? array_values($detalhes['ciclo']) : [];
            $tamanho = count($ciclo);

            if ($tamanho > 0) {
                $delta = self::diferencaDias($ancoraTexto, $dataIso);
                $indice = self::moduloPositivo($delta, $tamanho);
                $etapa = $ciclo[$indice];
                $posicaoCiclo = $indice;
                $trabalhaEscala = !empty($etapa['trabalha']);
                $cargaEscala = $trabalhaEscala ? max(15, (int) ($etapa['carga_minutos'] ?? $cargaBase)) : 0;

                if ($trabalhaEscala) {
                    $formatoDia = (string) ($etapa['formato_marcacao'] ?? $formatoBase);
                    $intervaloDia = $formatoDia === 'sem_intervalo'
                        ? 0
                        : max(0, (int) ($etapa['intervalo_minutos'] ?? $intervaloBase));
                    if (array_key_exists('atravessa_meia_noite', $etapa)) {
                        $viradaDia = !empty($etapa['atravessa_meia_noite']);
                    }
                    $rotuloDia = trim((string) ($etapa['rotulo'] ?? '')) ?: 'Dia de trabalho';
                } else {
                    $rotuloDia = 'Descanso da escala';
                }
            }
        } else {
            // Escalas semanais: 5x2, 4x3, 6x1 (fixa ou alternada por semanas)
            $semanas = is_array($detalhes['semanas'] ?? null) ? array_values($detalhes['semanas']) : [];
            $semanasCiclo = max(1, (int) ($detalhes['semanas_ciclo'] ?? count($semanas)));

            if ($semanas !== []) {
                $indiceSemana = 0;
                if ($semanasCiclo > 1 && count($semanas) >= $semanasCiclo) {
                    $segundaAncora = self::segundaDaSemana($ancoraTexto);
                    $segundaAlvo = self::segundaDaSemana($dataIso);
                    $deltaSemanas = intdiv(self::diferencaDias($segundaAncora, $segundaAlvo), 7);
                    $indiceSemana = self::moduloPositivo($deltaSemanas, $semanasCiclo);
                }

                $posicaoCiclo = $indiceSemana;
                $infoDia = $semanas[$indiceSemana]['dias'][(string) $diaSemana] ?? null;

                if (is_array($infoDia)) {
                    $trabalhaEscala = !empty($infoDia['trabalha']);
                    $cargaEscala = $trabalhaEscala ? max(15, (int) ($infoDia['carga_minutos'] ?? $cargaBase)) : 0;
                    if ($trabalhaEscala) {
                        $formatoDia = (string) ($infoDia['formato_marcacao'] ?? $formatoBase);
                        $intervaloDia = $formatoDia === 'sem_intervalo'
                            ? 0
                            : max(0, (int) ($infoDia['intervalo_minutos'] ?? $intervaloBase));
                        if (!empty($infoDia['entrada'])) {
                            $entradaDia = Jornada::horaCurta((string) $infoDia['entrada']);
                        }
                        if (!empty($infoDia['saida'])) {
                            $saidaDia = Jornada::horaCurta((string) $infoDia['saida']);
                        }
                        $rotuloDia = 'Dia de trabalho';
                    } else {
                        $rotuloDia = ($diaSemana === 0 || $diaSemana === 6) ? 'Fim de semana' : 'Descanso da escala';
                    }
                }
            } else {
                // Fallback para detalhes simplificados (ex.: seed inicial com dias_trabalho)
                $diasTrabalho = is_array($detalhes['dias_trabalho'] ?? null)
                    ? array_map(static fn(mixed $v): int => (int) $v, $detalhes['dias_trabalho'])
                    : (ConfiguracaoJornada::DIAS_TRABALHO_PADRAO[$tipoEscala] ?? [1, 2, 3, 4, 5]);
                $trabalhaEscala = in_array($diaSemana, $diasTrabalho, true);
                $cargaEscala = $trabalhaEscala ? $cargaBase : 0;
                $rotuloDia = $trabalhaEscala
                    ? 'Dia de trabalho'
                    : (($diaSemana === 0 || $diaSemana === 6) ? 'Fim de semana' : 'Descanso da escala');
            }
        }

        $nomeFeriado = Feriados::nome($dataIso);
        $ehFeriadoNacional = $nomeFeriado !== null;
        $dispensadoPorFeriado = $trabalhaEscala && $ehFeriadoNacional && !$trabalhaFeriados;
        $trabalhaPrevisto = $trabalhaEscala && !$dispensadoPorFeriado;
        $cargaPrevista = $trabalhaPrevisto ? $cargaEscala : 0;

        if ($dispensadoPorFeriado) {
            $rotuloDia = 'Feriado';
        }

        if ($formatoDia !== 'com_intervalo' && $formatoDia !== 'sem_intervalo') {
            $formatoDia = $formatoBase;
        }

        $preAssinaladoDia = $formatoDia === 'com_intervalo' && $preAssinaladoBase;
        $camposEsperados = $formatoDia === 'sem_intervalo'
            ? ['entrada', 'saida']
            : array_keys(Jornada::CAMPOS_BATIDA);

        return [
            'data' => $dataIso,
            'dia_semana' => $diaSemana,
            'configuracao_id' => $config['id'] ?? null,
            'tipo_escala' => $tipoEscala,
            'trabalha_escala' => $trabalhaEscala,
            'trabalha_feriados' => $trabalhaFeriados,
            'eh_feriado_nacional' => $ehFeriadoNacional,
            'nome_feriado' => $nomeFeriado,
            'dispensado_por_feriado' => $dispensadoPorFeriado,
            'trabalha_previsto' => $trabalhaPrevisto,
            'carga_escala_minutos' => $cargaEscala,
            'carga_prevista_minutos' => $cargaPrevista,
            'formato_marcacao' => $formatoDia,
            'campos_esperados' => $camposEsperados,
            'intervalo_previsto_minutos' => $formatoDia === 'sem_intervalo' ? 0 : $intervaloDia,
            'intervalo_pre_assinalado' => $preAssinaladoDia,
            'entrada_prevista' => $trabalhaEscala ? $entradaDia : null,
            'saida_prevista' => $trabalhaEscala ? $saidaDia : null,
            'atravessa_meia_noite' => $viradaDia,
            'tolerancia_minutos' => $tolerancia,
            'posicao_ciclo' => $posicaoCiclo,
            'rotulo_dia' => $rotuloDia,
        ];
    }

    /**
     * Simula a aplicação da configuração em uma janela de dias reais e no mês de referência.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function simularPeriodo(array $config, string $dataInicio, int $quantidadeDias = 14): array
    {
        if (!Jornada::dataValida($dataInicio)) {
            $dataInicio = date('Y-m-d');
        }

        $quantidadeDias = max(7, min(31, $quantidadeDias));
        $utc = new DateTimeZone('UTC');
        $cursor = new DateTimeImmutable($dataInicio . ' 12:00:00', $utc);

        $diasSimulados = [];
        for ($i = 0; $i < $quantidadeDias; $i++) {
            $dt = $cursor->modify("+{$i} day");
            $iso = $dt->format('Y-m-d');
            $res = self::resolverDia($iso, $config);
            $diasSimulados[] = [
                'data' => $iso,
                'data_curta' => $dt->format('d/m'),
                'dia_semana' => Jornada::DIAS_SEMANA[(int) $dt->format('w')],
                'trabalha_previsto' => $res['trabalha_previsto'],
                'trabalha_escala' => $res['trabalha_escala'],
                'eh_feriado' => $res['eh_feriado_nacional'],
                'nome_feriado' => $res['nome_feriado'],
                'carga_prevista_minutos' => $res['carga_prevista_minutos'],
                'formato_marcacao' => $res['formato_marcacao'],
                'rotulo_dia' => $res['rotulo_dia'],
            ];
        }

        // Projeção do mês inteiro onde a vigência inicia
        $mesRef = substr($dataInicio, 0, 7);
        $primeiroDiaMes = new DateTimeImmutable($mesRef . '-01 12:00:00', $utc);
        $totalDiasMes = (int) $primeiroDiaMes->format('t');
        $diasTrabalhoMes = 0;
        $diasDescansoMes = 0;
        $feriadosUteisMes = 0;
        $minutosPrevistosMes = 0;
        $algumDiaComIntervalo = false;

        for ($d = 1; $d <= $totalDiasMes; $d++) {
            $isoMes = sprintf('%s-%02d', $mesRef, $d);
            $resMes = self::resolverDia($isoMes, $config);

            if ($resMes['trabalha_previsto']) {
                $diasTrabalhoMes++;
                $minutosPrevistosMes += (int) $resMes['carga_prevista_minutos'];
                if ($resMes['formato_marcacao'] === 'com_intervalo') {
                    $algumDiaComIntervalo = true;
                }
            } elseif ($resMes['dispensado_por_feriado']) {
                $feriadosUteisMes++;
            } else {
                $diasDescansoMes++;
            }
        }

        if ($diasTrabalhoMes > 0) {
            $camposBase = $algumDiaComIntervalo
                ? array_keys(Jornada::CAMPOS_BATIDA)
                : ['entrada', 'saida'];
        } else {
            $camposBase = ($config['formato_marcacao'] ?? 'com_intervalo') === 'sem_intervalo'
                ? ['entrada', 'saida']
                : array_keys(Jornada::CAMPOS_BATIDA);
        }

        return [
            'mes_referencia' => $mesRef,
            'mes_referencia_nome' => Jornada::formatarMesAno($mesRef),
            'dias' => $diasSimulados,
            'dias_trabalho_mes' => $diasTrabalhoMes,
            'dias_descanso_mes' => $diasDescansoMes,
            'feriados_uteis_mes' => $feriadosUteisMes,
            'minutos_previstos_mes' => $minutosPrevistosMes,
            'carga_semanal_minutos' => (int) ($config['carga_semanal_prevista_minutos'] ?? 2400),
            'campos_exigidos' => $camposBase,
        ];
    }

    /**
     * Número de dias de descanso por semana efetiva (usado para alertas de RSR da EC 141/2026).
     *
     * @param array<string, mixed> $config
     */
    public static function mediaDiasDescansoSemanal(array $config): float
    {
        $tipo = (string) ($config['tipo_escala'] ?? '5x2');
        $detalhes = is_array($config['detalhes_escala'] ?? null) ? $config['detalhes_escala'] : [];

        if ($tipo === '12x36') {
            return 3.5;
        }

        if ($tipo === 'personalizada') {
            $ciclo = is_array($detalhes['ciclo'] ?? null) ? $detalhes['ciclo'] : [];
            if ($ciclo === []) {
                return 2.0;
            }
            $descanso = count(array_filter($ciclo, static fn(array $e): bool => empty($e['trabalha'])));

            return ($descanso / count($ciclo)) * 7.0;
        }

        $semanas = is_array($detalhes['semanas'] ?? null) ? $detalhes['semanas'] : [];
        if ($semanas !== []) {
            $totalDescanso = 0;
            foreach ($semanas as $semana) {
                $dias = is_array($semana['dias'] ?? null) ? $semana['dias'] : [];
                foreach ($dias as $dia) {
                    if (empty($dia['trabalha'])) {
                        $totalDescanso++;
                    }
                }
            }

            return $totalDescanso / count($semanas);
        }

        $trabalho = ConfiguracaoJornada::QUANTIDADE_DIAS_ESCALA_SEMANAL[$tipo] ?? 5;

        return (float) (7 - $trabalho);
    }

    /**
     * Maior carga diária configurada em qualquer dia de trabalho da escala.
     *
     * @param array<string, mixed> $config
     */
    public static function maiorCargaDiariaMinutos(array $config): int
    {
        $base = (int) ($config['carga_diaria_padrao_minutos'] ?? 480);
        $detalhes = is_array($config['detalhes_escala'] ?? null) ? $config['detalhes_escala'] : [];
        $maior = $base;

        if (isset($detalhes['semanas']) && is_array($detalhes['semanas'])) {
            $maiorSemana = 0;
            foreach ($detalhes['semanas'] as $semana) {
                foreach (($semana['dias'] ?? []) as $dia) {
                    if (!empty($dia['trabalha'])) {
                        $maiorSemana = max($maiorSemana, (int) ($dia['carga_minutos'] ?? 0));
                    }
                }
            }
            if ($maiorSemana > 0) {
                $maior = $maiorSemana;
            }
        } elseif (isset($detalhes['ciclo']) && is_array($detalhes['ciclo'])) {
            $maiorCiclo = 0;
            foreach ($detalhes['ciclo'] as $etapa) {
                if (!empty($etapa['trabalha'])) {
                    $maiorCiclo = max($maiorCiclo, (int) ($etapa['carga_minutos'] ?? 0));
                }
            }
            if ($maiorCiclo > 0) {
                $maior = $maiorCiclo;
            }
        }

        return $maior;
    }

    /**
     * Diferença assinada em dias inteiros (`$destino - $origem`).
     */
    public static function diferencaDias(string $origemIso, string $destinoIso): int
    {
        $utc = new DateTimeZone('UTC');
        $a = new DateTimeImmutable($origemIso . ' 12:00:00', $utc);
        $b = new DateTimeImmutable($destinoIso . ' 12:00:00', $utc);

        return (int) $a->diff($b)->format('%r%a');
    }

    private static function segundaDaSemana(string $dataIso): string
    {
        $utc = new DateTimeZone('UTC');
        $dt = new DateTimeImmutable($dataIso . ' 12:00:00', $utc);
        $isoDia = (int) $dt->format('N'); // 1 (Seg) .. 7 (Dom)
        $voltar = $isoDia - 1;

        return $voltar > 0 ? $dt->modify("-{$voltar} day")->format('Y-m-d') : $dataIso;
    }

    private static function moduloPositivo(int $valor, int $modulo): int
    {
        return (($valor % $modulo) + $modulo) % $modulo;
    }
}
