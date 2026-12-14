<?php

declare(strict_types=1);

namespace App\Dominio;

/**
 * Normalização e validação de uma configuração pessoal de jornada de trabalho.
 *
 * Representa exclusivamente a jornada contratual individual e a escala do
 * usuário em um período de vigência — sem misturá-la com limites legais.
 */
final class ConfiguracaoJornada
{
    public const ESCALAS = [
        '5x2' => '5x2 (5 dias de trabalho e 2 de descanso)',
        '4x3' => '4x3 (4 dias de trabalho e 3 de descanso)',
        '6x1' => '6x1 (6 dias de trabalho e 1 de descanso)',
        '12x36' => '12x36 (12h de trabalho por 36h de descanso)',
        'personalizada' => 'Personalizada (ciclo configurável)',
    ];

    public const ESCALAS_CURTAS = [
        '5x2' => '5x2',
        '4x3' => '4x3',
        '6x1' => '6x1',
        '12x36' => '12x36',
        'personalizada' => 'Personalizada',
    ];

    public const FORMATOS_MARCACAO = [
        'com_intervalo' => 'Jornada com intervalo (4 marcações)',
        'sem_intervalo' => 'Turno único, sem intervalo (2 marcações)',
    ];

    public const DIAS_TRABALHO_PADRAO = [
        '5x2' => [1, 2, 3, 4, 5],
        '4x3' => [1, 2, 3, 4],
        '6x1' => [1, 2, 3, 4, 5, 6],
    ];

    public const QUANTIDADE_DIAS_ESCALA_SEMANAL = [
        '5x2' => 5,
        '4x3' => 4,
        '6x1' => 6,
    ];

    /**
     * Gera uma configuração compatível a partir dos campos legados de `usuarios`.
     *
     * @param array<string, mixed> $usuario
     * @return array<string, mixed>
     */
    public static function padraoDoUsuario(array $usuario, ?string $vigenciaInicio = null): array
    {
        $carga = max(15, min(1440, (int) ($usuario['carga_diaria_minutos'] ?? 480)));
        $tolerancia = max(0, min(60, (int) ($usuario['tolerancia_minutos'] ?? 10)));
        $semIntervalo = $carga <= 360;
        $inicio = ($vigenciaInicio !== null && Jornada::dataValida($vigenciaInicio))
            ? $vigenciaInicio
            : ((isset($usuario['criado_em_data']) && Jornada::dataValida((string) $usuario['criado_em_data']))
                ? (string) $usuario['criado_em_data']
                : date('Y-m-d'));

        return [
            'id' => null,
            'usuario_id' => (int) ($usuario['id'] ?? 0),
            'nome_configuracao' => 'Jornada padrão',
            'vigencia_inicio' => $inicio,
            'vigencia_fim' => null,
            'status' => 'ativa',
            'tipo_escala' => '5x2',
            'formato_marcacao' => $semIntervalo ? 'sem_intervalo' : 'com_intervalo',
            'intervalo_previsto_minutos' => $semIntervalo ? 0 : 60,
            'intervalo_pre_assinalado' => false,
            'carga_diaria_padrao_minutos' => $carga,
            'carga_semanal_prevista_minutos' => $carga * 5,
            'carga_semanal_manual' => false,
            'entrada_prevista' => null,
            'saida_prevista' => null,
            'atravessa_meia_noite' => false,
            'tolerancia_minutos' => $tolerancia,
            'trabalha_feriados' => false,
            'data_referencia_ciclo' => $inicio,
            'detalhes_escala' => [
                'modo_distribuicao' => 'uniforme',
                'semanas_ciclo' => 1,
                'dias_trabalho' => [1, 2, 3, 4, 5],
            ],
            'acordo_coletivo_ref' => null,
            'corrigida_retroativamente' => false,
            'motivo_ultima_alteracao' => null,
        ];
    }

    /**
     * Normaliza um registro lido da tabela `configuracoes_jornada`.
     *
     * @param array<string, mixed> $linha
     * @return array<string, mixed>
     */
    public static function normalizarDeBanco(array $linha): array
    {
        $detalhes = $linha['detalhes_escala'] ?? [];
        if (is_string($detalhes)) {
            $decodificado = json_decode($detalhes, true);
            $detalhes = is_array($decodificado) ? $decodificado : [];
        } elseif (!is_array($detalhes)) {
            $detalhes = [];
        }

        $tipoEscala = (string) ($linha['tipo_escala'] ?? '5x2');
        if (!array_key_exists($tipoEscala, self::ESCALAS)) {
            $tipoEscala = '5x2';
        }

        $formato = (string) ($linha['formato_marcacao'] ?? 'com_intervalo');
        if (!array_key_exists($formato, self::FORMATOS_MARCACAO)) {
            $formato = 'com_intervalo';
        }

        $vigenciaInicio = (string) ($linha['vigencia_inicio'] ?? date('Y-m-d'));
        $vigenciaFim = isset($linha['vigencia_fim']) && $linha['vigencia_fim'] !== ''
            ? (string) $linha['vigencia_fim']
            : null;
        $dataRef = isset($linha['data_referencia_ciclo']) && $linha['data_referencia_ciclo'] !== ''
            ? (string) $linha['data_referencia_ciclo']
            : $vigenciaInicio;

        return [
            'id' => isset($linha['id']) ? (int) $linha['id'] : null,
            'usuario_id' => (int) ($linha['usuario_id'] ?? 0),
            'nome_configuracao' => isset($linha['nome_configuracao']) && trim((string) $linha['nome_configuracao']) !== ''
                ? trim((string) $linha['nome_configuracao'])
                : null,
            'vigencia_inicio' => $vigenciaInicio,
            'vigencia_fim' => $vigenciaFim,
            'status' => (string) ($linha['status'] ?? 'ativa'),
            'tipo_escala' => $tipoEscala,
            'formato_marcacao' => $formato,
            'intervalo_previsto_minutos' => $formato === 'sem_intervalo'
                ? 0
                : max(0, (int) ($linha['intervalo_previsto_minutos'] ?? 60)),
            'intervalo_pre_assinalado' => $formato === 'com_intervalo' && !empty($linha['intervalo_pre_assinalado']),
            'carga_diaria_padrao_minutos' => max(15, (int) ($linha['carga_diaria_padrao_minutos'] ?? 480)),
            'carga_semanal_prevista_minutos' => max(15, (int) ($linha['carga_semanal_prevista_minutos'] ?? 2400)),
            'carga_semanal_manual' => !empty($linha['carga_semanal_manual']),
            'entrada_prevista' => !empty($linha['entrada_prevista']) ? Jornada::horaCurta((string) $linha['entrada_prevista']) : null,
            'saida_prevista' => !empty($linha['saida_prevista']) ? Jornada::horaCurta((string) $linha['saida_prevista']) : null,
            'atravessa_meia_noite' => !empty($linha['atravessa_meia_noite']),
            'tolerancia_minutos' => max(0, min(60, (int) ($linha['tolerancia_minutos'] ?? 10))),
            'trabalha_feriados' => !empty($linha['trabalha_feriados']),
            'data_referencia_ciclo' => $dataRef,
            'detalhes_escala' => $detalhes,
            'acordo_coletivo_ref' => isset($linha['acordo_coletivo_ref']) && trim((string) $linha['acordo_coletivo_ref']) !== ''
                ? trim((string) $linha['acordo_coletivo_ref'])
                : null,
            'corrigida_retroativamente' => !empty($linha['corrigida_retroativamente']),
            'motivo_ultima_alteracao' => isset($linha['motivo_ultima_alteracao']) && trim((string) $linha['motivo_ultima_alteracao']) !== ''
                ? trim((string) $linha['motivo_ultima_alteracao'])
                : null,
            'criado_em' => $linha['criado_em'] ?? null,
            'atualizado_em' => $linha['atualizado_em'] ?? null,
        ];
    }

    /**
     * Valida e normaliza uma configuração vinda de formulário ou API interna.
     *
     * @param array<string, mixed> $entrada
     * @return array{config: ?array<string, mixed>, erros: array<int, string>}
     */
    public static function normalizarFormulario(array $entrada): array
    {
        $erros = [];

        $nomeConfig = trim((string) ($entrada['nome_configuracao'] ?? ''));
        if (mb_strlen($nomeConfig) > 100) {
            $erros[] = 'O nome da configuração deve ter no máximo 100 caracteres.';
        }

        $vigenciaInicio = trim((string) ($entrada['vigencia_inicio'] ?? ''));
        if (!Jornada::dataValida($vigenciaInicio)) {
            $erros[] = 'Informe uma data válida de início de vigência.';
        }

        $vigenciaFimTexto = trim((string) ($entrada['vigencia_fim'] ?? ''));
        $vigenciaFim = $vigenciaFimTexto === '' ? null : $vigenciaFimTexto;
        if ($vigenciaFim !== null) {
            if (!Jornada::dataValida($vigenciaFim)) {
                $erros[] = 'A data de término de vigência informada é inválida.';
            } elseif (Jornada::dataValida($vigenciaInicio) && $vigenciaFim < $vigenciaInicio) {
                $erros[] = 'A data de término de vigência não pode ser anterior à data de início.';
            }
        }

        $tipoEscala = (string) ($entrada['tipo_escala'] ?? '5x2');
        if (!array_key_exists($tipoEscala, self::ESCALAS)) {
            $erros[] = 'Selecione uma escala de trabalho válida.';
            $tipoEscala = '5x2';
        }

        $formatoMarcacao = (string) ($entrada['formato_marcacao'] ?? 'com_intervalo');
        if (!array_key_exists($formatoMarcacao, self::FORMATOS_MARCACAO)) {
            $erros[] = 'Selecione um formato de marcação válido.';
            $formatoMarcacao = 'com_intervalo';
        }

        $intervaloMinutos = 0;
        $intervaloPreAssinalado = false;
        if ($formatoMarcacao === 'com_intervalo') {
            $intervaloMinutos = self::interpretarDuracao(
                $entrada['intervalo_previsto'] ?? $entrada['intervalo_previsto_minutos'] ?? 60
            );
            if ($intervaloMinutos === null || $intervaloMinutos < 1 || $intervaloMinutos > 360) {
                $erros[] = 'Informe uma duração de intervalo entre 00:01 e 06:00.';
                $intervaloMinutos = 60;
            }
            $intervaloPreAssinalado = !empty($entrada['intervalo_pre_assinalado']);
        }

        $entradaPrevista = self::normalizarHoraOpcional($entrada['entrada_prevista'] ?? null, 'Horário previsto de entrada', $erros);
        $saidaPrevista = self::normalizarHoraOpcional($entrada['saida_prevista'] ?? null, 'Horário previsto de saída', $erros);
        $atravessaMeiaNoite = !empty($entrada['atravessa_meia_noite']);

        if ($entradaPrevista !== null && $saidaPrevista !== null) {
            $minEnt = (int) Jornada::paraMinutos($entradaPrevista);
            $minSai = (int) Jornada::paraMinutos($saidaPrevista);
            if ($minSai <= $minEnt) {
                $atravessaMeiaNoite = true;
            }
        }

        // Carga diária padrão: aceita HH:MM ou minutos; se vazia e entrada/saída preenchidas, calcula automaticamente.
        $cargaInformada = $entrada['carga_diaria_padrao'] ?? $entrada['carga_diaria_padrao_minutos'] ?? null;
        $cargaDiaria = self::interpretarDuracao($cargaInformada);

        if ($cargaDiaria === null && $entradaPrevista !== null && $saidaPrevista !== null) {
            $minEnt = (int) Jornada::paraMinutos($entradaPrevista);
            $minSai = (int) Jornada::paraMinutos($saidaPrevista);
            $permanencia = $atravessaMeiaNoite && $minSai <= $minEnt
                ? ($minSai + 1440) - $minEnt
                : $minSai - $minEnt;
            $cargaCalculada = $permanencia - $intervaloMinutos;
            if ($cargaCalculada > 0 && $cargaCalculada <= 1440) {
                $cargaDiaria = $cargaCalculada;
            }
        }

        if ($cargaDiaria === null) {
            $cargaDiaria = $tipoEscala === '12x36' ? 720 : 480;
        }

        if ($cargaDiaria < 15 || $cargaDiaria > 1440) {
            $erros[] = 'A carga horária diária prevista deve ficar entre 00:15 e 24:00.';
        }

        $tolerancia = (int) ($entrada['tolerancia_minutos'] ?? 10);
        if ($tolerancia < 0 || $tolerancia > 60) {
            $erros[] = 'A tolerância diária deve ficar entre 0 e 60 minutos.';
            $tolerancia = max(0, min(60, $tolerancia));
        }

        $trabalhaFeriados = !empty($entrada['trabalha_feriados']);

        $dataRefTexto = trim((string) ($entrada['data_referencia_ciclo'] ?? ''));
        $dataRef = $dataRefTexto !== '' ? $dataRefTexto : $vigenciaInicio;
        if ($dataRef !== '' && !Jornada::dataValida($dataRef)) {
            $erros[] = 'A data de referência do ciclo é inválida.';
        }

        $acordoRef = trim((string) ($entrada['acordo_coletivo_ref'] ?? ''));
        if (mb_strlen($acordoRef) > 150) {
            $erros[] = 'A referência de acordo/convenção coletiva deve ter no máximo 150 caracteres.';
        }

        // Montagem dos detalhes específicos da escala
        [$detalhesEscala, $cargaSemanalCalculada] = self::montarDetalhesEscala(
            $tipoEscala,
            $entrada,
            $cargaDiaria,
            $formatoMarcacao,
            $intervaloMinutos,
            $entradaPrevista,
            $saidaPrevista,
            $atravessaMeiaNoite,
            $erros
        );

        $cargaSemanalManual = !empty($entrada['carga_semanal_manual']);
        if ($cargaSemanalManual) {
            $manual = self::interpretarDuracao(
                $entrada['carga_semanal_prevista'] ?? $entrada['carga_semanal_prevista_minutos'] ?? null,
                true
            );
            if ($manual === null || $manual < 15 || $manual > 6000) {
                $erros[] = 'A carga horária semanal manual deve ficar entre 00:15 e 100:00.';
                $cargaSemanalPrevista = $cargaSemanalCalculada;
            } else {
                $cargaSemanalPrevista = $manual;
            }
        } else {
            $cargaSemanalPrevista = $cargaSemanalCalculada;
        }

        if ($erros !== []) {
            return ['config' => null, 'erros' => array_values(array_unique($erros))];
        }

        return [
            'config' => [
                'nome_configuracao' => $nomeConfig !== '' ? $nomeConfig : null,
                'vigencia_inicio' => $vigenciaInicio,
                'vigencia_fim' => $vigenciaFim,
                'status' => 'ativa',
                'tipo_escala' => $tipoEscala,
                'formato_marcacao' => $formatoMarcacao,
                'intervalo_previsto_minutos' => $intervaloMinutos,
                'intervalo_pre_assinalado' => $intervaloPreAssinalado,
                'carga_diaria_padrao_minutos' => $cargaDiaria,
                'carga_semanal_prevista_minutos' => $cargaSemanalPrevista,
                'carga_semanal_manual' => $cargaSemanalManual,
                'entrada_prevista' => $entradaPrevista,
                'saida_prevista' => $saidaPrevista,
                'atravessa_meia_noite' => $atravessaMeiaNoite,
                'tolerancia_minutos' => $tolerancia,
                'trabalha_feriados' => $trabalhaFeriados,
                'data_referencia_ciclo' => $dataRef,
                'detalhes_escala' => $detalhesEscala,
                'acordo_coletivo_ref' => $acordoRef !== '' ? $acordoRef : null,
            ],
            'erros' => [],
        ];
    }

    /**
     * Interpreta duração em formato `HH:MM`, `H:MM` ou inteiro em minutos.
     */
    public static function interpretarDuracao(mixed $valor, bool $aceitaMaisDe24h = false): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_int($valor)) {
            return $valor;
        }

        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }

        if (ctype_digit($texto)) {
            return (int) $texto;
        }

        $padrao = $aceitaMaisDe24h
            ? '/^(\d{1,3}):([0-5]\d)$/'
            : '/^(?:([01]?\d|2[0-3]):([0-5]\d)|(24):(00))$/';

        if (!preg_match($padrao, $texto, $m)) {
            return null;
        }

        if (isset($m[3]) && $m[3] === '24') {
            return 1440;
        }

        return ((int) $m[1] * 60) + (int) $m[2];
    }

    /**
     * Formata minutos em `HH:MM` mesmo acima de 24h (ex.: 2640 → `44:00`).
     */
    public static function formatarDuracaoInput(int $minutos): string
    {
        $abs = max(0, $minutos);

        return sprintf('%02d:%02d', intdiv($abs, 60), $abs % 60);
    }

    /**
     * Resumo legível de uma configuração para cabeçalhos e cards.
     *
     * @param array<string, mixed> $config
     */
    public static function descreverResumo(array $config): string
    {
        $escala = self::ESCALAS_CURTAS[(string) ($config['tipo_escala'] ?? '5x2')] ?? (string) ($config['tipo_escala'] ?? '5x2');
        $diaria = Jornada::formatarMinutos((int) ($config['carga_diaria_padrao_minutos'] ?? 480));
        $semanal = Jornada::formatarMinutos((int) ($config['carga_semanal_prevista_minutos'] ?? 2400));
        $formato = ($config['formato_marcacao'] ?? 'com_intervalo') === 'sem_intervalo'
            ? 'sem intervalo'
            : 'com intervalo';

        if (($config['tipo_escala'] ?? '') === '12x36') {
            return "{$escala} · {$diaria}/plantão · {$formato}";
        }

        return "{$escala} · {$diaria}/dia ({$semanal}/sem) · {$formato}";
    }

    /**
     * @param array<int, string> $erros
     */
    private static function normalizarHoraOpcional(mixed $valor, string $rotulo, array &$erros): ?string
    {
        $texto = trim((string) ($valor ?? ''));
        if ($texto === '') {
            return null;
        }

        $curta = Jornada::horaCurta($texto);
        if (Jornada::paraMinutos($curta) === null) {
            $erros[] = "{$rotulo} inválido. Utilize o formato HH:MM.";

            return null;
        }

        return $curta;
    }

    /**
     * @param array<string, mixed> $entrada
     * @param array<int, string> $erros
     * @return array{0: array<string, mixed>, 1: int}
     */
    private static function montarDetalhesEscala(
        string $tipoEscala,
        array $entrada,
        int $cargaDiaria,
        string $formatoMarcacao,
        int $intervaloMinutos,
        ?string $entradaPrevista,
        ?string $saidaPrevista,
        bool $atravessaMeiaNoite,
        array &$erros
    ): array {
        if ($tipoEscala === '12x36') {
            $detalhes = [
                'horas_trabalho_ciclo' => 12,
                'horas_descanso_ciclo' => 36,
                'dias_ciclo' => 2,
            ];
            $semanal = (int) round(($cargaDiaria / 2) * 7);

            return [$detalhes, max(15, $semanal)];
        }

        if ($tipoEscala === 'personalizada') {
            $brutoCiclo = $entrada['ciclo_personalizado'] ?? ($entrada['detalhes_escala']['ciclo'] ?? null);
            $ciclo = [];

            if (is_array($brutoCiclo)) {
                foreach ($brutoCiclo as $indice => $etapa) {
                    if (!is_array($etapa)) {
                        continue;
                    }

                    $trabalha = !empty($etapa['trabalha']);
                    $cargaEtapa = 0;
                    $formatoEtapa = $formatoMarcacao;
                    $intervaloEtapa = $intervaloMinutos;
                    $viradaEtapa = $atravessaMeiaNoite;

                    if ($trabalha) {
                        $cargaEtapa = self::interpretarDuracao($etapa['carga'] ?? $etapa['carga_minutos'] ?? $cargaDiaria) ?? $cargaDiaria;
                        if ($cargaEtapa < 15 || $cargaEtapa > 1440) {
                            $erros[] = 'A carga do dia ' . ($indice + 1) . ' do ciclo personalizado deve ficar entre 00:15 e 24:00.';
                            $cargaEtapa = $cargaDiaria;
                        }
                        if (!empty($etapa['sem_intervalo'])) {
                            $formatoEtapa = 'sem_intervalo';
                            $intervaloEtapa = 0;
                        } elseif (isset($etapa['formato_marcacao']) && array_key_exists((string) $etapa['formato_marcacao'], self::FORMATOS_MARCACAO)) {
                            $formatoEtapa = (string) $etapa['formato_marcacao'];
                            $intervaloEtapa = $formatoEtapa === 'sem_intervalo'
                                ? 0
                                : (self::interpretarDuracao($etapa['intervalo_minutos'] ?? $intervaloMinutos) ?? $intervaloMinutos);
                        }
                        if (array_key_exists('atravessa_meia_noite', $etapa)) {
                            $viradaEtapa = !empty($etapa['atravessa_meia_noite']);
                        }
                    }

                    $rotulo = trim((string) ($etapa['rotulo'] ?? ''));
                    $ciclo[] = [
                        'rotulo' => $rotulo !== '' ? mb_substr($rotulo, 0, 40) : 'Dia ' . (count($ciclo) + 1),
                        'trabalha' => $trabalha,
                        'carga_minutos' => $cargaEtapa,
                        'formato_marcacao' => $formatoEtapa,
                        'intervalo_minutos' => $intervaloEtapa,
                        'atravessa_meia_noite' => $viradaEtapa,
                    ];
                }
            }

            if (count($ciclo) < 2 || count($ciclo) > 56) {
                $erros[] = 'A escala personalizada precisa ter entre 2 e 56 dias no ciclo.';
                $ciclo = [
                    ['rotulo' => 'Dia 1', 'trabalha' => true, 'carga_minutos' => $cargaDiaria, 'formato_marcacao' => $formatoMarcacao, 'intervalo_minutos' => $intervaloMinutos, 'atravessa_meia_noite' => $atravessaMeiaNoite],
                    ['rotulo' => 'Dia 2', 'trabalha' => false, 'carga_minutos' => 0, 'formato_marcacao' => $formatoMarcacao, 'intervalo_minutos' => 0, 'atravessa_meia_noite' => false],
                ];
            } else {
                $diasTrab = count(array_filter($ciclo, static fn(array $e): bool => $e['trabalha']));
                $diasDesc = count($ciclo) - $diasTrab;
                if ($diasTrab < 1 || $diasDesc < 1) {
                    $erros[] = 'A escala personalizada deve conter pelo menos 1 dia de trabalho e 1 dia de descanso no ciclo.';
                }
            }

            $somaCiclo = array_sum(array_column($ciclo, 'carga_minutos'));
            $semanal = (int) round(($somaCiclo / max(1, count($ciclo))) * 7);

            return [
                [
                    'dias_ciclo' => count($ciclo),
                    'ciclo' => $ciclo,
                ],
                max(15, $semanal),
            ];
        }

        // Escalas semanais: 5x2, 4x3, 6x1 (com suporte a distribuição por dia e alternância no 6x1)
        $esperado = self::QUANTIDADE_DIAS_ESCALA_SEMANAL[$tipoEscala] ?? 5;
        $modoDistribuicao = ($entrada['modo_distribuicao'] ?? ($entrada['detalhes_escala']['modo_distribuicao'] ?? 'uniforme')) === 'por_dia'
            ? 'por_dia'
            : 'uniforme';

        $modo6x1 = $tipoEscala === '6x1'
            ? (string) ($entrada['modo_6x1'] ?? (((int) ($entrada['detalhes_escala']['semanas_ciclo'] ?? 1)) > 1 ? 'alternada' : 'fixa'))
            : 'fixa';

        $cargasPorDiaInput = is_array($entrada['cargas_dia'] ?? null) ? $entrada['cargas_dia'] : [];
        $semIntervaloDiaInput = is_array($entrada['sem_intervalo_dia'] ?? null) ? $entrada['sem_intervalo_dia'] : [];

        if ($tipoEscala === '6x1' && $modo6x1 === 'alternada') {
            $semanasCiclo = max(2, min(4, (int) ($entrada['semanas_ciclo'] ?? ($entrada['detalhes_escala']['semanas_ciclo'] ?? 2))));
            $folgasSemana = is_array($entrada['folga_semana'] ?? null)
                ? $entrada['folga_semana']
                : [];
            $semanasExistentes = is_array($entrada['detalhes_escala']['semanas'] ?? null)
                ? $entrada['detalhes_escala']['semanas']
                : [];

            $semanas = [];
            $somaSemanas = 0;

            for ($s = 0; $s < $semanasCiclo; $s++) {
                $folgaDia = null;
                if (isset($folgasSemana[$s]) && $folgasSemana[$s] !== '') {
                    $folgaDia = (int) $folgasSemana[$s];
                } elseif (isset($semanasExistentes[$s]['folga_dia'])) {
                    $folgaDia = (int) $semanasExistentes[$s]['folga_dia'];
                } else {
                    // Padrão didático: Semana 1 domingo (0), Semana 2 quarta (3), Semana 3 domingo (0), Semana 4 sábado (6).
                    $padroes = [0, 3, 0, 6];
                    $folgaDia = $padroes[$s % 4];
                }

                if ($folgaDia < 0 || $folgaDia > 6) {
                    $erros[] = 'Dia de folga inválido na semana ' . ($s + 1) . ' da escala 6x1.';
                    $folgaDia = 0;
                }

                $diasSemana = [];
                for ($d = 0; $d <= 6; $d++) {
                    $trabalha = $d !== $folgaDia;
                    $cargaDia = 0;
                    $formatoDia = $formatoMarcacao;
                    $intervaloDia = $intervaloMinutos;

                    if ($trabalha) {
                        if ($modoDistribuicao === 'por_dia') {
                            $valorDia = $cargasPorDiaInput[$d]
                                ?? ($semanasExistentes[$s]['dias'][(string) $d]['carga_minutos'] ?? $cargaDiaria);
                            $cargaDia = self::interpretarDuracao($valorDia) ?? $cargaDiaria;
                            if ($cargaDia < 15 || $cargaDia > 1440) {
                                $erros[] = 'Carga inválida para ' . Jornada::DIAS_SEMANA_COMPLETOS[$d] . '.';
                                $cargaDia = $cargaDiaria;
                            }
                            if ($formatoMarcacao === 'com_intervalo') {
                                $herdarExcecao = empty($cargasPorDiaInput)
                                    && !array_key_exists('sem_intervalo_dia', $entrada)
                                    && (($entrada['detalhes_escala']['modo_distribuicao'] ?? '') === 'por_dia');
                                $semIntDia = !empty($semIntervaloDiaInput[$d])
                                    || ($herdarExcecao && (($semanasExistentes[$s]['dias'][(string) $d]['formato_marcacao'] ?? null) === 'sem_intervalo'));
                                if ($semIntDia) {
                                    $formatoDia = 'sem_intervalo';
                                    $intervaloDia = 0;
                                }
                            }
                        } else {
                            $cargaDia = $cargaDiaria;
                        }
                    }

                    $diasSemana[(string) $d] = [
                        'trabalha' => $trabalha,
                        'carga_minutos' => $cargaDia,
                        'formato_marcacao' => $formatoDia,
                        'intervalo_minutos' => $trabalha ? $intervaloDia : 0,
                        'entrada' => $trabalha ? $entradaPrevista : null,
                        'saida' => $trabalha ? $saidaPrevista : null,
                    ];
                    $somaSemanas += $cargaDia;
                }

                $semanas[] = [
                    'folga_dia' => $folgaDia,
                    'dias' => $diasSemana,
                ];
            }

            $semanal = (int) round($somaSemanas / $semanasCiclo);

            return [
                [
                    'modo_distribuicao' => $modoDistribuicao,
                    'modo_6x1' => 'alternada',
                    'semanas_ciclo' => $semanasCiclo,
                    'semanas' => $semanas,
                ],
                max(15, $semanal),
            ];
        }

        // Padrão semanal de 1 semana (5x2, 4x3, 6x1 fixa)
        $diasTrabalhoBrutos = $entrada['dias_trabalho']
            ?? ($entrada['detalhes_escala']['dias_trabalho'] ?? null);

        if ($diasTrabalhoBrutos === null && isset($entrada['detalhes_escala']['semanas'][0]['dias']) && is_array($entrada['detalhes_escala']['semanas'][0]['dias'])) {
            $diasTrabalhoBrutos = [];
            foreach ($entrada['detalhes_escala']['semanas'][0]['dias'] as $dKey => $info) {
                if (!empty($info['trabalha'])) {
                    $diasTrabalhoBrutos[] = (int) $dKey;
                }
            }
        }

        if (!is_array($diasTrabalhoBrutos) || $diasTrabalhoBrutos === []) {
            $diasTrabalho = self::DIAS_TRABALHO_PADRAO[$tipoEscala] ?? [1, 2, 3, 4, 5];
        } else {
            $diasTrabalho = array_values(array_unique(array_filter(
                array_map(static fn(mixed $v): int => (int) $v, $diasTrabalhoBrutos),
                static fn(int $d): bool => $d >= 0 && $d <= 6
            )));
            sort($diasTrabalho);
        }

        if (count($diasTrabalho) !== $esperado) {
            $descansoEsperado = 7 - $esperado;
            $erros[] = sprintf(
                'A escala %s exige exatamente %d dias de trabalho e %d de descanso (selecionados: %d).',
                $tipoEscala,
                $esperado,
                $descansoEsperado,
                count($diasTrabalho)
            );
        }

        $diasExistentes = is_array($entrada['detalhes_escala']['semanas'][0]['dias'] ?? null)
            ? $entrada['detalhes_escala']['semanas'][0]['dias']
            : [];
        $diasMapa = [];
        $somaSemanal = 0;

        for ($d = 0; $d <= 6; $d++) {
            $trabalha = in_array($d, $diasTrabalho, true);
            $cargaDia = 0;
            $formatoDia = $formatoMarcacao;
            $intervaloDia = $intervaloMinutos;

            if ($trabalha) {
                if ($modoDistribuicao === 'por_dia') {
                    $valorDia = $cargasPorDiaInput[$d]
                        ?? ($diasExistentes[(string) $d]['carga_minutos'] ?? $cargaDiaria);
                    $cargaDia = self::interpretarDuracao($valorDia) ?? $cargaDiaria;
                    if ($cargaDia < 15 || $cargaDia > 1440) {
                        $erros[] = 'Carga inválida para ' . Jornada::DIAS_SEMANA_COMPLETOS[$d] . '.';
                        $cargaDia = $cargaDiaria;
                    }
                    if ($formatoMarcacao === 'com_intervalo') {
                        $herdarExcecao = empty($cargasPorDiaInput)
                            && !array_key_exists('sem_intervalo_dia', $entrada)
                            && (($entrada['detalhes_escala']['modo_distribuicao'] ?? '') === 'por_dia');
                        $semIntDia = !empty($semIntervaloDiaInput[$d])
                            || ($herdarExcecao && (($diasExistentes[(string) $d]['formato_marcacao'] ?? null) === 'sem_intervalo'));
                        if ($semIntDia) {
                            $formatoDia = 'sem_intervalo';
                            $intervaloDia = 0;
                        }
                    }
                } else {
                    $cargaDia = $cargaDiaria;
                }
            }

            $diasMapa[(string) $d] = [
                'trabalha' => $trabalha,
                'carga_minutos' => $cargaDia,
                'formato_marcacao' => $formatoDia,
                'intervalo_minutos' => $trabalha ? $intervaloDia : 0,
                'entrada' => $trabalha ? $entradaPrevista : null,
                'saida' => $trabalha ? $saidaPrevista : null,
            ];
            $somaSemanal += $cargaDia;
        }

        $detalhes = [
            'modo_distribuicao' => $modoDistribuicao,
            'semanas_ciclo' => 1,
            'dias_trabalho' => $diasTrabalho,
            'semanas' => [
                ['dias' => $diasMapa],
            ],
        ];
        if ($tipoEscala === '6x1') {
            $detalhes['modo_6x1'] = 'fixa';
        }

        return [$detalhes, max(15, $somaSemanal)];
    }
}
