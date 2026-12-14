<?php

declare(strict_types=1);

namespace App\Dominio;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Resolve qual configuração de jornada estava vigente em qualquer data ou período
 * e valida regras anti-conflito de vigências temporais.
 */
final class ResolvedorConfiguracaoJornada
{
    /** @var array<int, array<string, mixed>> */
    private readonly array $vigenciasAtivas;

    /** @var array<string, mixed> */
    private readonly array $fallback;

    /**
     * @param array<int, array<string, mixed>> $vigenciasAtivas
     * @param array<string, mixed>|null $fallback
     */
    public function __construct(array $vigenciasAtivas, ?array $fallback = null)
    {
        $ativas = [];
        foreach ($vigenciasAtivas as $cfg) {
            if (($cfg['status'] ?? 'ativa') !== 'ativa') {
                continue;
            }
            $ativas[] = $cfg;
        }

        usort(
            $ativas,
            static fn(array $a, array $b): int => strcmp(
                (string) ($a['vigencia_inicio'] ?? ''),
                (string) ($b['vigencia_inicio'] ?? '')
            )
        );

        $this->vigenciasAtivas = $ativas;
        $this->fallback = $fallback
            ?? ($ativas[0] ?? ConfiguracaoJornada::padraoDoUsuario([]));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarAtivas(): array
    {
        return $this->vigenciasAtivas;
    }

    /**
     * Retorna a configuração cuja vigência cobre a data consultada.
     *
     * @return array<string, mixed>
     */
    public function configuracaoParaData(string $dataIso): array
    {
        if ($this->vigenciasAtivas === []) {
            return $this->fallback;
        }

        $anteriorMaisProxima = null;

        foreach ($this->vigenciasAtivas as $cfg) {
            $inicio = (string) $cfg['vigencia_inicio'];
            $fim = $cfg['vigencia_fim'] !== null && $cfg['vigencia_fim'] !== ''
                ? (string) $cfg['vigencia_fim']
                : null;

            if ($dataIso >= $inicio && ($fim === null || $dataIso <= $fim)) {
                return $cfg;
            }

            if ($inicio <= $dataIso) {
                $anteriorMaisProxima = $cfg;
            }
        }

        if ($anteriorMaisProxima !== null) {
            return $anteriorMaisProxima + ['fallback_lacuna_vigencia' => true];
        }

        return $this->vigenciasAtivas[0] + ['fallback_anterior_vigencia' => true];
    }

    /**
     * Resolve a configuração e a escala para uma data específica.
     *
     * @return array<string, mixed>
     */
    public function resolverDia(string $dataIso): array
    {
        $config = $this->configuracaoParaData($dataIso);

        return EscalaTrabalho::resolverDia($dataIso, $config);
    }

    /**
     * Retorna a configuração vigente exatamente na data informada (ou fallback se anterior).
     *
     * @return array<string, mixed>
     */
    public function vigenteEm(string $dataIso): array
    {
        return $this->configuracaoParaData($dataIso);
    }

    /**
     * Primeira mudança futura agendada (com `vigencia_inicio > $hoje`).
     *
     * @return array<string, mixed>|null
     */
    public function proximaAgendada(?string $hoje = null): ?array
    {
        $ref = $hoje ?? date('Y-m-d');

        foreach ($this->vigenciasAtivas as $cfg) {
            if ((string) $cfg['vigencia_inicio'] > $ref) {
                return $cfg;
            }
        }

        return null;
    }

    /**
     * Lista todas as vigências distintas que incidem sobre o período `[$dataInicio, $dataFim]`.
     *
     * @return array<int, array<string, mixed>>
     */
    public function vigenciasNoPeriodo(string $dataInicio, string $dataFim): array
    {
        if ($this->vigenciasAtivas === []) {
            return [
                $this->fallback + [
                    'efetivo_inicio' => $dataInicio,
                    'efetivo_fim' => $dataFim,
                ],
            ];
        }

        $encontradas = [];

        foreach ($this->vigenciasAtivas as $cfg) {
            $inicio = (string) $cfg['vigencia_inicio'];
            $fim = $cfg['vigencia_fim'] !== null && $cfg['vigencia_fim'] !== ''
                ? (string) $cfg['vigencia_fim']
                : '9999-12-31';

            if ($inicio <= $dataFim && $fim >= $dataInicio) {
                $encontradas[] = $cfg + [
                    'efetivo_inicio' => max($inicio, $dataInicio),
                    'efetivo_fim' => min($fim, $dataFim),
                ];
            }
        }

        if ($encontradas === []) {
            return [
                $this->configuracaoParaData($dataInicio) + [
                    'efetivo_inicio' => $dataInicio,
                    'efetivo_fim' => $dataFim,
                ],
            ];
        }

        return $encontradas;
    }

    /**
     * Verdadeiro quando o dia é de trabalho e o dia seguinte é descanso na escala.
     */
    public function ehUltimoDiaTrabalhoBloco(string $dataIso): bool
    {
        if (!Jornada::dataValida($dataIso)) {
            return false;
        }

        $hoje = $this->resolverDia($dataIso);
        if (!$hoje['trabalha_escala']) {
            return false;
        }

        $amanhaIso = (new DateTimeImmutable($dataIso . ' 12:00:00', new DateTimeZone('UTC')))
            ->modify('+1 day')
            ->format('Y-m-d');
        $amanha = $this->resolverDia($amanhaIso);

        return !$amanha['trabalha_escala'];
    }

    /**
     * Conta quantos dias previstos de trabalho ainda restam no mês depois de `$dataIso`.
     */
    public function contarDiasTrabalhoRestantesMes(string $dataIso): int
    {
        if (!Jornada::dataValida($dataIso)) {
            return 0;
        }

        $utc = new DateTimeZone('UTC');
        $dt = new DateTimeImmutable($dataIso . ' 12:00:00', $utc);
        $anoMes = $dt->format('Y-m');
        $diaAtual = (int) $dt->format('j');
        $ultimoDia = (int) $dt->format('t');

        $restantes = 0;
        for ($d = $diaAtual + 1; $d <= $ultimoDia; $d++) {
            $iso = sprintf('%s-%02d', $anoMes, $d);
            if ($this->resolverDia($iso)['trabalha_previsto']) {
                $restantes++;
            }
        }

        return $restantes;
    }

    /**
     * Valida se uma nova configuração (ou edição) conflita com vigências ativas existentes.
     *
     * Regra explícita de resolução: ao criar uma nova configuração (`$ignorarId === null`),
     * se houver uma configuração anterior com vigência aberta (`vigencia_fim === null`) iniciada
     * antes de `$nova['vigencia_inicio']`, ela pode ser encerrada automaticamente na véspera
     * (`vigencia_inicio - 1 dia`), desde que nenhum outro período conflite.
     *
     * @param array<int, array<string, mixed>> $ativasExistentes
     * @param array<string, mixed> $nova
     * @return array{valido: bool, erro: ?string, encerrar_anterior: ?array<string, mixed>}
     */
    public static function validarConflitosVigencia(
        array $ativasExistentes,
        array $nova,
        ?int $ignorarId = null
    ): array {
        $novoInicio = (string) ($nova['vigencia_inicio'] ?? '');
        $novoFim = isset($nova['vigencia_fim']) && $nova['vigencia_fim'] !== ''
            ? (string) $nova['vigencia_fim']
            : null;

        if (!Jornada::dataValida($novoInicio)) {
            return ['valido' => false, 'erro' => 'Data de início de vigência inválida.', 'encerrar_anterior' => null];
        }

        if ($novoFim !== null && (!Jornada::dataValida($novoFim) || $novoFim < $novoInicio)) {
            return ['valido' => false, 'erro' => 'A data de término não pode ser anterior ao início da vigência.', 'encerrar_anterior' => null];
        }

        $novoFimCmp = $novoFim ?? '9999-12-31';
        $encerrarAnterior = null;

        $ativas = array_values(array_filter(
            $ativasExistentes,
            static fn(array $c): bool => ($c['status'] ?? 'ativa') === 'ativa'
                && ($ignorarId === null || (int) ($c['id'] ?? 0) !== $ignorarId)
        ));

        usort(
            $ativas,
            static fn(array $a, array $b): int => strcmp((string) $a['vigencia_inicio'], (string) $b['vigencia_inicio'])
        );

        foreach ($ativas as $existente) {
            $exInicio = (string) $existente['vigencia_inicio'];
            $exFim = isset($existente['vigencia_fim']) && $existente['vigencia_fim'] !== ''
                ? (string) $existente['vigencia_fim']
                : null;
            $exFimCmp = $exFim ?? '9999-12-31';

            // Verifica se existe interseção entre [novoInicio, novoFimCmp] e [exInicio, exFimCmp]
            $sobrepoe = ($novoInicio <= $exFimCmp) && ($exInicio <= $novoFimCmp);
            if (!$sobrepoe) {
                continue;
            }

            // Regra explícita: encerramento automático da vigência aberta anterior ao criar uma nova futura/posterior
            if ($ignorarId === null && $exFim === null && $exInicio < $novoInicio && $encerrarAnterior === null) {
                $vespera = (new DateTimeImmutable($novoInicio . ' 12:00:00', new DateTimeZone('UTC')))
                    ->modify('-1 day')
                    ->format('Y-m-d');

                $encerrarAnterior = [
                    'id' => (int) ($existente['id'] ?? 0),
                    'vigencia_inicio' => $exInicio,
                    'novo_vigencia_fim' => $vespera,
                    'nome_configuracao' => $existente['nome_configuracao'] ?? null,
                ];
                continue;
            }

            $periodoTexto = $exFim !== null
                ? self::dataBr($exInicio) . ' a ' . self::dataBr($exFim)
                : 'a partir de ' . self::dataBr($exInicio);

            return [
                'valido' => false,
                'erro' => "O período informado conflita com a configuração já existente ({$periodoTexto}). Ajuste as datas ou encerre/edite a configuração conflitante antes de salvar.",
                'encerrar_anterior' => null,
            ];
        }

        return [
            'valido' => true,
            'erro' => null,
            'encerrar_anterior' => $encerrarAnterior,
        ];
    }

    private static function dataBr(string $iso): string
    {
        $ts = strtotime($iso);

        return $ts !== false ? date('d/m/Y', $ts) : $iso;
    }
}
