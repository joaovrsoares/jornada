<?php

declare(strict_types=1);

namespace App\Dominio;

/**
 * Motor de apuração diária, validação de batidas com suporte a virada de meia-noite
 * e assistente do dia integrado às escalas e formatos de marcação.
 */
final class ApuradorJornada
{
    /**
     * Valida batidas de um dia considerando se a escala permite atravessar a meia-noite.
     *
     * @param array<string, mixed> $d
     */
    public static function validarBatidasComEscala(array $d, bool $permiteViradaMeiaNoite = false): ?string
    {
        if (!$permiteViradaMeiaNoite) {
            return Jornada::validarBatidas($d);
        }

        foreach (Jornada::CAMPOS_BATIDA as $campo => $rotulo) {
            if (!empty($d[$campo]) && Jornada::paraMinutos((string) $d[$campo]) === null) {
                return "Horário inválido em {$rotulo}. Utilize o formato HH:MM (00:00 a 23:59).";
            }
        }

        $e1 = !empty($d['entrada']) ? (string) $d['entrada'] : null;
        $s1 = !empty($d['saida_intervalo']) ? (string) $d['saida_intervalo'] : null;
        $e2 = !empty($d['retorno_intervalo']) ? (string) $d['retorno_intervalo'] : null;
        $s2 = !empty($d['saida']) ? (string) $d['saida'] : null;

        if (($s1 !== null || $e2 !== null || $s2 !== null) && $e1 === null) {
            return 'Registre o horário de Entrada antes de lançar as demais batidas do dia.';
        }

        if ($e2 !== null && $s1 === null) {
            return 'Registre a Saída para intervalo antes de lançar o Retorno do intervalo.';
        }

        if ($s2 !== null && $s1 !== null && $e2 === null) {
            return 'Registre o Retorno do intervalo antes de lançar a Saída final.';
        }

        $sequencia = [];
        foreach (Jornada::CAMPOS_BATIDA as $campo => $rotulo) {
            $min = Jornada::paraMinutos($d[$campo] ?? null);
            if ($min !== null) {
                $sequencia[] = [
                    'rotulo' => $rotulo,
                    'hora' => Jornada::horaCurta((string) $d[$campo]),
                    'min' => $min,
                ];
            }
        }

        if (count($sequencia) < 2) {
            return null;
        }

        $offset = 0;
        $viradas = 0;
        $primeiroAjustado = $sequencia[0]['min'];
        $anteriorAjustado = $primeiroAjustado;

        for ($i = 1, $n = count($sequencia); $i < $n; $i++) {
            $atualBruto = $sequencia[$i]['min'];
            $atualAjustado = $atualBruto + $offset;

            if ($atualAjustado <= $anteriorAjustado) {
                if ($viradas >= 1) {
                    return sprintf(
                        'Horário inválido: %s (%s) deve ser posterior a %s (%s).',
                        $sequencia[$i]['rotulo'],
                        $sequencia[$i]['hora'],
                        $sequencia[$i - 1]['rotulo'],
                        $sequencia[$i - 1]['hora']
                    );
                }

                $viradas++;
                $offset += 1440;
                $atualAjustado = $atualBruto + $offset;
            }

            if ($atualAjustado - $primeiroAjustado >= 1440) {
                return 'Horário inválido: uma única jornada não pode atingir ou ultrapassar 24 horas consecutivas.';
            }

            $anteriorAjustado = $atualAjustado;
        }

        return null;
    }

    /**
     * Normaliza os 4 campos de batida em uma linha do tempo monotônica (em minutos),
     * aplicando +1440 após a virada de meia-noite quando permitido.
     *
     * @param array<string, mixed> $r
     * @return array{entrada: ?int, saida_intervalo: ?int, retorno_intervalo: ?int, saida: ?int, cruzou_meia_noite: bool}
     */
    public static function linhaDoTempo(array $r, bool $permiteViradaMeiaNoite = false): array
    {
        $resultado = [
            'entrada' => null,
            'saida_intervalo' => null,
            'retorno_intervalo' => null,
            'saida' => null,
            'cruzou_meia_noite' => false,
        ];

        $offset = 0;
        $anterior = null;

        foreach (array_keys(Jornada::CAMPOS_BATIDA) as $campo) {
            $min = Jornada::paraMinutos($r[$campo] ?? null);
            if ($min === null) {
                continue;
            }

            $ajustado = $min + $offset;
            if ($permiteViradaMeiaNoite && $anterior !== null && $ajustado <= $anterior && $offset === 0) {
                $offset = 1440;
                $ajustado = $min + $offset;
                $resultado['cruzou_meia_noite'] = true;
            }

            $resultado[$campo] = $ajustado;
            $anterior = $ajustado;
        }

        return $resultado;
    }

    /**
     * Apura completamente um dia distinguindo horas previstas, permanência, intervalo,
     * horas efetivamente trabalhadas, extras, faltantes e marcações ausentes/incompletas.
     *
     * @param array<string, mixed>|null $registro
     * @param array<string, mixed> $diaEscala
     * @return array<string, mixed>
     */
    public static function apurarDia(?array $registro, array $diaEscala, ?string $hoje = null): array
    {
        $hoje = $hoje ?? date('Y-m-d');
        $data = (string) ($registro['data'] ?? $diaEscala['data'] ?? $hoje);
        $tipo = (string) ($registro['tipo'] ?? 'normal');

        $formato = (string) ($diaEscala['formato_marcacao'] ?? 'com_intervalo');
        $intervaloPrevisto = (int) ($diaEscala['intervalo_previsto_minutos'] ?? 0);
        $preAssinalado = !empty($diaEscala['intervalo_pre_assinalado']);
        $trabalhaPrevisto = !empty($diaEscala['trabalha_previsto']);
        $tolerancia = (int) ($diaEscala['tolerancia_minutos'] ?? 0);
        $permiteVirada = !empty($diaEscala['atravessa_meia_noite']);

        $linha = $registro !== null
            ? self::linhaDoTempo($registro, $permiteVirada)
            : ['entrada' => null, 'saida_intervalo' => null, 'retorno_intervalo' => null, 'saida' => null, 'cruzou_meia_noite' => false];

        $e1 = $linha['entrada'];
        $s1 = $linha['saida_intervalo'];
        $e2 = $linha['retorno_intervalo'];
        $s2 = $linha['saida'];

        $temAlgumaBatida = ($e1 !== null || $s1 !== null || $e2 !== null || $s2 !== null);

        // 1. Horas previstas no dia
        if (in_array($tipo, Jornada::TIPOS_OCORRENCIA, true)) {
            $minutosPrevistos = 0;
        } elseif ($tipo === 'falta') {
            $minutosPrevistos = (int) ($diaEscala['carga_prevista_minutos'] ?: $diaEscala['carga_escala_minutos']);
        } else {
            $minutosPrevistos = (int) ($diaEscala['carga_prevista_minutos'] ?? 0);
        }

        // 2. Tempo de permanência (da primeira à última batida)
        $pontosPreenchidos = array_values(array_filter([$e1, $s1, $e2, $s2], static fn(?int $v): bool => $v !== null));
        $minutosPermanencia = count($pontosPreenchidos) >= 2
            ? max(0, end($pontosPreenchidos) - $pontosPreenchidos[0])
            : 0;

        // 3. Campos exigidos e marcações ausentes
        $camposEsperados = [];
        if ($tipo === 'normal' && ($trabalhaPrevisto || $temAlgumaBatida)) {
            if ($formato === 'sem_intervalo') {
                $camposEsperados = ['entrada', 'saida'];
            } elseif ($preAssinalado && $s1 === null && $e2 === null) {
                $camposEsperados = ['entrada', 'saida'];
            } else {
                $camposEsperados = array_keys(Jornada::CAMPOS_BATIDA);
            }
        }

        // Em dia de descanso (hora extra curta <= 6h sem intervalo), não exigir 4 batidas.
        $extraCurtoEmDescanso = !$trabalhaPrevisto
            && $tipo === 'normal'
            && $e1 !== null
            && $s2 !== null
            && $s1 === null
            && $e2 === null
            && $minutosPermanencia <= 360;

        if ($extraCurtoEmDescanso) {
            $camposEsperados = ['entrada', 'saida'];
        }

        $marcacoesAusentes = [];
        foreach ($camposEsperados as $campo) {
            if ($linha[$campo] === null) {
                $marcacoesAusentes[] = $campo;
            }
        }

        // 4. Intervalo, horas trabalhadas, situação e saldo
        $minutosIntervalo = 0;
        $minutosTrabalhados = 0;
        $saldoMinutos = null;
        $minutosExtras = 0;
        $minutosFaltantes = 0;

        if ($tipo === 'falta') {
            $situacao = 'ocorrencia';
            $saldoMinutos = -$minutosPrevistos;
            $minutosFaltantes = $minutosPrevistos;
        } elseif (in_array($tipo, Jornada::TIPOS_OCORRENCIA, true)) {
            $situacao = 'ocorrencia';
            if ($e1 !== null && $s1 !== null && $e2 !== null && $s2 !== null) {
                $minutosIntervalo = max(0, $e2 - $s1);
                $minutosTrabalhados = max(0, ($s1 - $e1) + ($s2 - $e2));
            } elseif ($e1 !== null && $s2 !== null && $s1 === null && $e2 === null) {
                $minutosTrabalhados = max(0, $s2 - $e1);
            } elseif ($e1 !== null && $s1 !== null && $s2 === null) {
                $minutosTrabalhados = max(0, $s1 - $e1);
            }
            $saldoMinutos = $minutosTrabalhados;
            $minutosExtras = $minutosTrabalhados;
        } elseif (!$temAlgumaBatida) {
            if (!$trabalhaPrevisto) {
                $situacao = 'descanso';
            } elseif ($data > $hoje) {
                $situacao = 'futuro';
            } else {
                $situacao = 'ausente';
            }
        } else {
            // Dia normal com pelo menos uma batida
            $quatroBatidas = ($e1 !== null && $s1 !== null && $e2 !== null && $s2 !== null);
            $duasBatidasDiretas = ($e1 !== null && $s2 !== null && $s1 === null && $e2 === null);

            if ($quatroBatidas) {
                $minutosIntervalo = max(0, $e2 - $s1);
                $minutosTrabalhados = max(0, ($s1 - $e1) + ($s2 - $e2));
                $situacao = 'completa';
            } elseif ($duasBatidasDiretas) {
                if ($formato === 'sem_intervalo' || $extraCurtoEmDescanso) {
                    // Sem intervalo configurado: não cria desconto nem marcação artificial.
                    $minutosIntervalo = 0;
                    $minutosTrabalhados = max(0, $s2 - $e1);
                    $situacao = 'completa';
                } elseif ($preAssinalado) {
                    // Intervalo pré-assinalado (CLT art. 74, § 2º): desconta o intervalo previsto da permanência.
                    $minutosIntervalo = min($minutosPermanencia, $intervaloPrevisto);
                    $minutosTrabalhados = max(0, $minutosPermanencia - $minutosIntervalo);
                    $situacao = 'completa';
                } else {
                    // Jornada com intervalo obrigatório, mas sem batidas de intervalo:
                    // marca como incompleta sem transformar tempo de permanência em hora trabalhada/extra.
                    $minutosIntervalo = 0;
                    $minutosTrabalhados = 0;
                    $situacao = 'incompleta';
                }
            } else {
                // Dia ainda sem saída final (ou com intervalo em andamento)
                if ($e1 !== null && $s1 !== null && $s2 === null) {
                    $minutosTrabalhados = max(0, $s1 - $e1);
                    if ($e2 !== null) {
                        $minutosIntervalo = max(0, $e2 - $s1);
                    }
                }
                $situacao = ($data === $hoje) ? 'em_andamento' : 'incompleta';
            }

            if ($situacao === 'completa') {
                $diferenca = $minutosTrabalhados - $minutosPrevistos;
                if ($trabalhaPrevisto && $tolerancia > 0 && abs($diferenca) <= $tolerancia) {
                    $saldoMinutos = 0;
                } else {
                    $saldoMinutos = $diferenca;
                }

                $minutosExtras = max(0, $saldoMinutos);
                $minutosFaltantes = abs(min(0, $saldoMinutos));
            }
        }

        // Campos a exibir na UI para este registro (preservando dados históricos de intervalo caso existam)
        $temIntervaloGravado = ($s1 !== null || $e2 !== null);
        $camposExibidos = ($formato === 'sem_intervalo' && !$temIntervaloGravado)
            ? ['entrada', 'saida']
            : array_keys(Jornada::CAMPOS_BATIDA);

        return [
            'data' => $data,
            'tipo' => $tipo,
            'minutos_previstos' => $minutosPrevistos,
            'minutos_permanencia' => $minutosPermanencia,
            'minutos_intervalo' => $minutosIntervalo,
            'minutos_trabalhados' => $minutosTrabalhados,
            'minutos_extras' => $minutosExtras,
            'minutos_faltantes' => $minutosFaltantes,
            'saldo_minutos' => $saldoMinutos,
            'situacao_marcacao' => $situacao,
            'marcacoes_esperadas' => $camposEsperados,
            'marcacoes_ausentes' => $marcacoesAusentes,
            'campos_exibidos' => $camposExibidos,
            'cruzou_meia_noite' => $linha['cruzou_meia_noite'],
            'atravessa_meia_noite' => $permiteVirada,
            'formato_marcacao' => $formato,
            'trabalha_previsto' => $trabalhaPrevisto,
            'rotulo_escala_dia' => (string) ($diaEscala['rotulo_dia'] ?? ''),
        ];
    }

    /**
     * Próxima batida esperada considerando o formato de marcação da configuração do dia.
     *
     * @param array<string, mixed> $registro
     * @param array<string, mixed> $diaEscala
     */
    public static function proximaBatidaParaDia(array $registro, array $diaEscala): ?string
    {
        if (($registro['tipo'] ?? 'normal') !== 'normal') {
            return null;
        }

        $formato = (string) ($diaEscala['formato_marcacao'] ?? 'com_intervalo');
        $preAssinalado = !empty($diaEscala['intervalo_pre_assinalado']);

        if (empty($registro['entrada'])) {
            return 'entrada';
        }

        if ($formato === 'sem_intervalo' || ($preAssinalado && empty($registro['saida_intervalo']))) {
            return empty($registro['saida']) ? 'saida' : null;
        }

        if (!empty($registro['saida_intervalo']) && !empty($registro['retorno_intervalo'])) {
            return empty($registro['saida']) ? 'saida' : null;
        }

        if (!empty($registro['saida_intervalo'])) {
            return 'retorno_intervalo';
        }

        if (!empty($registro['saida'])) {
            // Dia com entrada+saída sem intervalo em jornada com intervalo: não permite lançar fora de ordem no /registrar individual
            return null;
        }

        return 'saida_intervalo';
    }

    /**
     * Sugere a etapa de batida ao ler uma foto de comprovante pela IA.
     *
     * @param array<string, mixed> $registro
     * @param array<string, mixed> $diaEscala
     * @return array{campo: string, motivo: string}|null
     */
    public static function sugerirBatidaParaDia(array $registro, ?string $horaDetectada, array $diaEscala): ?array
    {
        if (($registro['tipo'] ?? 'normal') !== 'normal') {
            return null;
        }

        if (empty($registro['entrada'])) {
            return ['campo' => 'entrada', 'motivo' => 'primeira batida do dia'];
        }

        $formato = (string) ($diaEscala['formato_marcacao'] ?? 'com_intervalo');
        $preAssinalado = !empty($diaEscala['intervalo_pre_assinalado']);
        $cargaDia = (int) ($diaEscala['carga_prevista_minutos'] ?: $diaEscala['carga_escala_minutos'] ?: 480);

        if ($formato === 'sem_intervalo' || ($preAssinalado && empty($registro['saida_intervalo']))) {
            if (!empty($registro['saida'])) {
                return null;
            }

            return [
                'campo' => 'saida',
                'motivo' => $formato === 'sem_intervalo'
                    ? 'turno único sem intervalo (' . Jornada::formatarMinutos($cargaDia) . ')'
                    : 'intervalo pré-assinalado na jornada',
            ];
        }

        if (!empty($registro['entrada']) && !empty($registro['saida'])) {
            return null;
        }

        if (!empty($registro['saida_intervalo']) && !empty($registro['retorno_intervalo'])) {
            return ['campo' => 'saida', 'motivo' => 'retorno do intervalo já registrado'];
        }

        if (!empty($registro['saida_intervalo'])) {
            return ['campo' => 'retorno_intervalo', 'motivo' => 'dia em intervalo'];
        }

        $entrada = Jornada::paraMinutos($registro['entrada'] ?? null);
        $detectada = Jornada::paraMinutos($horaDetectada);

        if ($entrada === null || $detectada === null) {
            return [
                'campo' => self::proximaBatidaParaDia($registro, $diaEscala) ?? 'saida',
                'motivo' => 'não foi possível comparar os horários; confira a etapa',
            ];
        }

        if (!empty($diaEscala['atravessa_meia_noite']) && $detectada <= $entrada) {
            $detectada += 1440;
        }

        if ($detectada <= $entrada) {
            return [
                'campo' => self::proximaBatidaParaDia($registro, $diaEscala) ?? 'saida',
                'motivo' => 'horário anterior à entrada; confira a etapa',
            ];
        }

        $diferenca = $detectada - $entrada;
        $limiar = (int) round($cargaDia * 0.75);
        $diferencaTexto = Jornada::formatarMinutos($diferenca);

        return [
            'campo' => $diferenca >= $limiar ? 'saida' : 'saida_intervalo',
            'motivo' => "diferença de {$diferencaTexto} em relação à entrada",
        ];
    }

    /**
     * Assistente de previsão de saída e sugestão de compensação respeitando a escala vigente.
     *
     * @param array<string, mixed> $registro
     * @param array<string, mixed> $diaEscala
     * @return array{saida_prevista: ?string, nota_intervalo: ?string, compensacao: ?array<string, mixed>}
     */
    public static function calcularAssistenteParaDia(
        array $registro,
        array $diaEscala,
        int $saldoAnteriorMes,
        int $diasTrabalhoRestantes
    ): array {
        $vazio = ['saida_prevista' => null, 'nota_intervalo' => null, 'compensacao' => null];

        if (($registro['tipo'] ?? 'normal') !== 'normal' || empty($diaEscala['trabalha_previsto'])) {
            return $vazio;
        }

        $cargaDia = (int) ($diaEscala['carga_prevista_minutos'] ?? 0);
        if ($cargaDia <= 0) {
            return $vazio;
        }

        $permiteVirada = !empty($diaEscala['atravessa_meia_noite']);
        $formato = (string) ($diaEscala['formato_marcacao'] ?? 'com_intervalo');
        $intervaloPrevisto = (int) ($diaEscala['intervalo_previsto_minutos'] ?? 0);
        $linha = self::linhaDoTempo($registro, $permiteVirada);

        $e1 = $linha['entrada'];
        $s1 = $linha['saida_intervalo'];
        $e2 = $linha['retorno_intervalo'];
        $s2 = $linha['saida'];

        $saidaPrevista = null;
        $saidaPrevistaMin = null;
        $notaIntervalo = null;

        if ($e1 !== null && $s2 === null) {
            if ($s1 !== null && $e2 !== null) {
                $intervalo = max(0, $e2 - $s1);
                $saidaPrevistaMin = $e1 + $cargaDia + $intervalo;
                $notaIntervalo = sprintf('considerando %d min de intervalo realizado', $intervalo);
            } elseif ($s1 !== null && $e2 === null) {
                $pausa = $intervaloPrevisto > 0 ? $intervaloPrevisto : 60;
                $saidaPrevistaMin = $e1 + $cargaDia + $pausa;
                $notaIntervalo = 'em intervalo — considerando ' . Jornada::formatarMinutos($pausa) . ' previstos';
            } elseif ($formato === 'sem_intervalo') {
                $saidaPrevistaMin = $e1 + $cargaDia;
                $notaIntervalo = 'turno único de ' . Jornada::formatarMinutos($cargaDia) . ' sem intervalo';
            } else {
                $pausa = $intervaloPrevisto > 0 ? $intervaloPrevisto : 60;
                $saidaPrevistaMin = $e1 + $cargaDia + $pausa;
                $notaIntervalo = !empty($diaEscala['intervalo_pre_assinalado'])
                    ? 'incluindo ' . Jornada::formatarMinutos($pausa) . ' de intervalo pré-assinalado'
                    : 'considerando ' . Jornada::formatarMinutos($pausa) . ' de intervalo previsto';
            }

            $saidaPrevista = Jornada::formatarHora($saidaPrevistaMin);
            if ($saidaPrevistaMin >= 1440) {
                $notaIntervalo .= ' · no dia seguinte';
            }
        }

        $compensacao = null;
        $dataRef = (string) ($registro['data'] ?? $diaEscala['data'] ?? date('Y-m-d'));
        $mesCorrente = substr($dataRef, 0, 7) === date('Y-m');

        if ($saldoAnteriorMes < 0 && $mesCorrente && $s2 === null) {
            $debito = abs($saldoAnteriorMes);

            if ($debito <= 20 || $diasTrabalhoRestantes <= 1) {
                $minutosHoje = min($debito, 120);
            } else {
                $minutosHoje = min(120, (int) ceil($debito / $diasTrabalhoRestantes));
            }

            $diasNecessarios = (int) ceil($debito / max(1, $minutosHoje));

            $compensacao = [
                'debito_total' => Jornada::formatarMinutos($debito),
                'minutos_por_dia' => $minutosHoje,
                'dias_necessarios' => $diasNecessarios,
                'dias_uteis_restantes' => $diasTrabalhoRestantes,
                'saida_com_compensacao' => $saidaPrevistaMin !== null
                    ? Jornada::formatarHora($saidaPrevistaMin + $minutosHoje)
                    : null,
            ];
        }

        return [
            'saida_prevista' => $saidaPrevista,
            'nota_intervalo' => $notaIntervalo,
            'compensacao' => $compensacao,
        ];
    }
}
