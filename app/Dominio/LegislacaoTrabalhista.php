<?php

declare(strict_types=1);

namespace App\Dominio;

/**
 * Catálogo temporal de limites legais de jornada e repouso no Brasil.
 *
 * Mantido estritamente separado da jornada contratual individual:
 * gera apenas alertas informativos quando uma configuração pessoal diverge
 * de limites constitucionais/legais vigentes no período, sem nunca alterar
 * silenciosamente a configuração do usuário.
 */
final class LegislacaoTrabalhista
{
    /**
     * Marcos cronológicos oficiais de duração do trabalho e RSR.
     *
     * Fontes oficiais:
     * - Constituição Federal de 1988, art. 7º, XIII, XIV e XV; CLT (DL 5.452/1943)
     * - Emenda Constitucional nº 141, de 16/10/2026 (arts. 1º a 10)
     * - Decreto nº 13.173, de 19/11/2026 (arts. 1º a 7º)
     *
     * @return array<int, array<string, mixed>>
     */
    public static function marcosLegais(): array
    {
        return [
            [
                'codigo' => 'cf88_clt_pre_ec141',
                'titulo' => 'CF/88 (redação anterior à EC 141/2026) e CLT',
                'vigencia_inicio' => null,
                'vigencia_fim' => '2026-12-15',
                'limite_diario_minutos' => 480,
                'limite_semanal_minutos' => 2640,
                'rsr_minimo_dias_semana' => 1,
                'divisor_mensal_padrao' => 220,
                'intervalo_4a6h_minutos' => 15,
                'intervalo_acima_6h_minutos' => 60,
                'intervalo_maximo_minutos' => 120,
                'interjornada_minima_minutos' => 660,
                'base_legal' => 'CF/88 art. 7º, XIII e XV (redação original); CLT arts. 58, 66 e 71',
            ],
            [
                'codigo' => 'ec141_transicao_42h',
                'titulo' => 'EC nº 141/2026 (1ª etapa de transição) e Decreto nº 13.173/2026',
                'vigencia_inicio' => '2026-12-16',
                'vigencia_fim' => '2027-12-15',
                'limite_diario_minutos' => 480,
                'limite_semanal_minutos' => 2520,
                'rsr_minimo_dias_semana' => 2,
                'divisor_mensal_padrao' => 210,
                'intervalo_4a6h_minutos' => 15,
                'intervalo_acima_6h_minutos' => 60,
                'intervalo_maximo_minutos' => 120,
                'interjornada_minima_minutos' => 660,
                'base_legal' => 'EC nº 141/2026, arts. 6º, I, 7º e 10, I; Decreto nº 13.173/2026, arts. 3º e 5º, I',
            ],
            [
                'codigo' => 'ec141_plena_40h',
                'titulo' => 'EC nº 141/2026 (vigência plena) e Decreto nº 13.173/2026',
                'vigencia_inicio' => '2027-12-16',
                'vigencia_fim' => null,
                'limite_diario_minutos' => 480,
                'limite_semanal_minutos' => 2400,
                'rsr_minimo_dias_semana' => 2,
                'divisor_mensal_padrao' => 200,
                'intervalo_4a6h_minutos' => 15,
                'intervalo_acima_6h_minutos' => 60,
                'intervalo_maximo_minutos' => 120,
                'interjornada_minima_minutos' => 660,
                'base_legal' => 'CF/88 art. 7º, XIII, XV e § 2º (EC nº 141/2026, art. 6º, II); Decreto nº 13.173/2026, arts. 3º e 5º, II',
            ],
        ];
    }

    /**
     * Retorna o marco legal vigente em uma data específica.
     *
     * @return array<string, mixed>
     */
    public static function marcoParaData(string $dataIso): array
    {
        $marcos = self::marcosLegais();

        foreach ($marcos as $marco) {
            $inicio = $marco['vigencia_inicio'] ?? '0000-01-01';
            $fim = $marco['vigencia_fim'] ?? '9999-12-31';

            if ($dataIso >= $inicio && $dataIso <= $fim) {
                return $marco;
            }
        }

        return $marcos[count($marcos) - 1];
    }

    /**
     * Avalia uma configuração pessoal frente aos limites legais aplicáveis no seu
     * período de vigência e retorna apenas alertas informativos.
     *
     * @param array<string, mixed> $config
     * @return array<int, array{nivel: string, codigo: string, titulo: string, mensagem: string, base_legal: string}>
     */
    public static function avaliarConformidade(array $config): array
    {
        $alertas = [];
        $inicio = (string) ($config['vigencia_inicio'] ?? date('Y-m-d'));
        $fim = isset($config['vigencia_fim']) && $config['vigencia_fim'] !== ''
            ? (string) $config['vigencia_fim']
            : null;
        $fimAvaliacao = $fim ?? '2028-01-01';

        $tipoEscala = (string) ($config['tipo_escala'] ?? '5x2');
        $cargaSemanal = (int) ($config['carga_semanal_prevista_minutos'] ?? 2400);
        $maiorCargaDiaria = EscalaTrabalho::maiorCargaDiariaMinutos($config);
        $mediaDescansoSemanal = EscalaTrabalho::mediaDiasDescansoSemanal($config);
        $formato = (string) ($config['formato_marcacao'] ?? 'com_intervalo');
        $intervaloMin = (int) ($config['intervalo_previsto_minutos'] ?? 0);
        $temAcordo = !empty($config['acordo_coletivo_ref']);

        $marcoInicio = self::marcoParaData($inicio);
        $marcosNoPeriodo = [];
        foreach (self::marcosLegais() as $marco) {
            $mInicio = $marco['vigencia_inicio'] ?? '0000-01-01';
            $mFim = $marco['vigencia_fim'] ?? '9999-12-31';
            if ($mInicio <= $fimAvaliacao && $mFim >= $inicio) {
                $marcosNoPeriodo[] = $marco;
            }
        }

        // 1. Limite semanal no marco inicial da vigência
        $limiteSemanalInicial = (int) $marcoInicio['limite_semanal_minutos'];
        if ($cargaSemanal > $limiteSemanalInicial) {
            if ($tipoEscala === '12x36') {
                $alertas[] = [
                    'nivel' => 'aviso',
                    'codigo' => 'limite_semanal_12x36',
                    'titulo' => 'Média semanal da escala 12x36 acima do teto constitucional',
                    'mensagem' => sprintf(
                        'A média semanal configurada (%s) supera o limite constitucional vigente no início do período (%s). Pelo art. 3º do Decreto nº 13.173/2026, na 12x36 o excedente à média constitucional no mês-calendário enseja compensação ou pagamento de horas extras conforme acordo ou convenção coletiva.',
                        Jornada::formatarMinutos($cargaSemanal),
                        Jornada::formatarMinutos($limiteSemanalInicial)
                    ),
                    'base_legal' => (string) $marcoInicio['base_legal'],
                ];
            } else {
                $alertas[] = [
                    'nivel' => 'aviso',
                    'codigo' => 'limite_semanal_excedido',
                    'titulo' => 'Carga semanal acima do limite constitucional vigente',
                    'mensagem' => sprintf(
                        'A carga semanal configurada (%s) ultrapassa o limite constitucional normal de %s vigente em %s (divisor padrão %d). A sua configuração foi mantida sem alteração; verifique se há regime de compensação por ACT/CCT ou exceção legal aplicável (como contratos públicos em aditamento — art. 9º da EC 141 — ou eventual norma específica para ME/EPP — art. 5º).',
                        Jornada::formatarMinutos($cargaSemanal),
                        Jornada::formatarMinutos($limiteSemanalInicial),
                        self::dataBr($inicio),
                        (int) $marcoInicio['divisor_mensal_padrao']
                    ),
                    'base_legal' => (string) $marcoInicio['base_legal'],
                ];
            }
        }

        // 2. Transições legais alcançadas por esta vigência (ex.: 16/12/2026 → 42h/2 RSR; 16/12/2027 → 40h)
        foreach ($marcosNoPeriodo as $marco) {
            if ($marco['codigo'] === $marcoInicio['codigo']) {
                continue;
            }

            $dataTransicao = (string) ($marco['vigencia_inicio'] ?? '');
            $limiteFuturo = (int) $marco['limite_semanal_minutos'];
            $rsrFuturo = (int) $marco['rsr_minimo_dias_semana'];
            $excedeSemanalFuturo = $cargaSemanal > $limiteFuturo;
            $excedeRsrFuturo = $mediaDescansoSemanal + 0.001 < $rsrFuturo;

            if ($excedeSemanalFuturo || $excedeRsrFuturo) {
                $motivos = [];
                if ($excedeSemanalFuturo) {
                    $motivos[] = 'teto semanal reduzido para ' . Jornada::formatarMinutos($limiteFuturo)
                        . ' (divisor ' . (int) $marco['divisor_mensal_padrao'] . ')';
                }
                if ($excedeRsrFuturo) {
                    $motivos[] = "repouso semanal mínimo de {$rsrFuturo} dias";
                }

                $complemento12x36 = $tipoEscala === '12x36'
                    ? ' Na escala 12x36 (média de 42h/sem), o art. 3º do Decreto nº 13.173/2026 prevê compensação ou pagamento das horas excedentes conforme ACT/CCT.'
                    : ' Você poderá agendar uma nova vigência a partir dessa data caso seu contrato seja adaptado.';

                $alertas[] = [
                    'nivel' => 'info',
                    'codigo' => 'transicao_' . $marco['codigo'],
                    'titulo' => 'Transição legal prevista durante esta vigência (' . self::dataBr($dataTransicao) . ')',
                    'mensagem' => sprintf(
                        'A partir de %s entra em vigor: %s.%s',
                        self::dataBr($dataTransicao),
                        implode(' e ', $motivos),
                        $complemento12x36
                    ),
                    'base_legal' => (string) $marco['base_legal'],
                ];
            }
        }

        // 3. Repouso semanal remunerado (RSR) no marco inicial
        $rsrMinimo = (int) $marcoInicio['rsr_minimo_dias_semana'];
        if ($mediaDescansoSemanal + 0.001 < $rsrMinimo) {
            $alertas[] = [
                'nivel' => 'aviso',
                'codigo' => 'rsr_inferior_minimo',
                'titulo' => 'Dias de descanso abaixo do repouso semanal constitucional',
                'mensagem' => sprintf(
                    'A escala %s prevê média de %.1f dia(s) de descanso por semana, abaixo dos %d dias de RSR vigentes a partir de %s. O art. 7º, § 2º da CF (EC 141/2026) admite regime compensatório por ACT/CCT que garanta média de 2 dias de RSR no mês-calendário, com pelo menos 1 dia de folga dentro de cada semana.',
                    ConfiguracaoJornada::ESCALAS_CURTAS[$tipoEscala] ?? $tipoEscala,
                    $mediaDescansoSemanal,
                    $rsrMinimo,
                    self::dataBr((string) ($marcoInicio['vigencia_inicio'] ?? $inicio))
                ),
                'base_legal' => 'CF/88 art. 7º, XV e § 2º (EC nº 141/2026, art. 10, I)',
            ];
        }

        // 4. Limite diário normal (8h em escalas regulares)
        if ($tipoEscala !== '12x36' && $maiorCargaDiaria > (int) $marcoInicio['limite_diario_minutos']) {
            $notaTransicao = $marcoInicio['codigo'] === 'ec141_transicao_42h'
                ? ' Durante a transição de 42h (16/12/2026 a 15/12/2027), o art. 7º da EC nº 141/2026 autoriza ACT/CCT a ampliar a duração diária para distribuir as 42h em 5 dias.'
                : '';

            $alertas[] = [
                'nivel' => 'info',
                'codigo' => 'limite_diario_normal',
                'titulo' => 'Carga diária acima de 8 horas normais',
                'mensagem' => sprintf(
                    'Há dia(s) configurados com %s de trabalho. O limite constitucional normal é de 8h diárias, admitida compensação por acordo/convenção coletiva (CLT art. 59).%s%s',
                    Jornada::formatarMinutos($maiorCargaDiaria),
                    $notaTransicao,
                    $temAcordo ? ' Referência de acordo informada na configuração.' : ''
                ),
                'base_legal' => 'CF/88 art. 7º, XIII; CLT art. 59; EC nº 141/2026, art. 7º',
            ];
        }

        // 5. Regras de intervalo intrajornada (CLT art. 71)
        if ($maiorCargaDiaria > 360) {
            if ($formato === 'sem_intervalo' || $intervaloMin < 60) {
                $alertas[] = [
                    'nivel' => 'aviso',
                    'codigo' => 'intervalo_acima_6h',
                    'titulo' => 'Atenção ao intervalo intrajornada em jornadas acima de 6h',
                    'mensagem' => $formato === 'sem_intervalo'
                        ? 'Para jornadas superiores a 6 horas, o art. 71 da CLT prevê intervalo mínimo de 1 hora (reduzível até 30 min por ACT/CCT — art. 611-A, III; na 12x36, observável ou indenizado conforme art. 59-A). Sua escolha de turno único foi preservada sem descontos automáticos.'
                        : sprintf(
                            'O intervalo previsto (%s) é inferior a 1 hora para jornada acima de 6h. A redução até 30 minutos depende de previsão em ACT/CCT (CLT art. 611-A, III).',
                            Jornada::formatarMinutos($intervaloMin)
                        ),
                    'base_legal' => 'CLT arts. 59-A, 71 e 611-A, III',
                ];
            } elseif ($intervaloMin > 120) {
                $alertas[] = [
                    'nivel' => 'info',
                    'codigo' => 'intervalo_acima_2h',
                    'titulo' => 'Intervalo previsto superior a 2 horas',
                    'mensagem' => 'O art. 71 da CLT limita o intervalo intrajornada a 2 horas, salvo acordo escrito ou convenção coletiva em contrário.',
                    'base_legal' => 'CLT art. 71, caput',
                ];
            }
        } elseif ($maiorCargaDiaria > 240 && $formato === 'sem_intervalo') {
            $alertas[] = [
                'nivel' => 'info',
                'codigo' => 'intervalo_4a6h_informativo',
                'titulo' => 'Pausa legal de 15 minutos em jornadas de 4h a 6h',
                'mensagem' => 'Para jornadas entre 4h e 6h, o art. 71, § 1º da CLT prevê pausa de 15 minutos. Como muitos relógios de ponto exigem apenas Entrada e Saída nesse regime, o modo Turno único não criará campos nem descontos automáticos.',
                'base_legal' => 'CLT art. 71, § 1º',
            ];
        }

        // 6. Observação sobre trabalho noturno (CLT art. 73)
        if (!empty($config['atravessa_meia_noite'])) {
            $alertas[] = [
                'nivel' => 'info',
                'codigo' => 'hora_noturna_relogio',
                'titulo' => 'Apuração noturna em horas-relógio',
                'mensagem' => 'A apuração diária soma horas-relógio exatas para confronto direto com os comprovantes. No trabalho urbano entre 22:00 e 05:00 (CLT art. 73), a empresa pode aplicar hora noturna reduzida (52min30s) e adicional noturno separadamente no holerite ou no espelho.',
                'base_legal' => 'CLT art. 73, §§ 1º e 2º',
            ];
        }

        return $alertas;
    }

    private static function dataBr(string $iso): string
    {
        $ts = strtotime($iso);

        return $ts !== false ? date('d/m/Y', $ts) : $iso;
    }
}
