<?php

declare(strict_types=1);

namespace App\Dominio;

/**
 * Regras de negócio do ponto: horários, batidas, saldo e assistente do dia.
 *
 * Funções puras (sem banco e sem HTTP) para poderem ser testadas e
 * reaproveitadas por controladores, serviços e views.
 */
final class Jornada
{
    public const CAMPOS_BATIDA = [
        'entrada' => 'Entrada',
        'saida_intervalo' => 'Saída para intervalo',
        'retorno_intervalo' => 'Retorno do intervalo',
        'saida' => 'Saída',
    ];

    public const ROTULOS_TIPO = [
        'normal' => 'Normal',
        'atestado' => 'Atestado',
        'ferias' => 'Férias',
        'folga' => 'Folga',
        'feriado' => 'Feriado',
        'falta' => 'Falta',
    ];

    public const DIAS_SEMANA = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

    public const DIAS_SEMANA_COMPLETOS = [
        'Domingo',
        'Segunda-feira',
        'Terça-feira',
        'Quarta-feira',
        'Quinta-feira',
        'Sexta-feira',
        'Sábado',
    ];

    public const TIPOS_OCORRENCIA = ['atestado', 'ferias', 'feriado', 'folga'];

    /**
     * Ocorrências que podem ser lançadas direto no /registrar, sem horários.
     */
    public const TIPOS_LANCAMENTO = ['falta', 'folga', 'ferias', 'feriado', 'atestado'];

    public const REGISTRO_VAZIO = [
        'tipo' => 'normal',
        'entrada' => null,
        'saida_intervalo' => null,
        'retorno_intervalo' => null,
        'saida' => null,
        'foto_entrada' => null,
        'foto_saida_intervalo' => null,
        'foto_retorno_intervalo' => null,
        'foto_saida' => null,
        'observacao' => null,
    ];

    public static function proximaBatida(array $registro): ?string
    {
        foreach (array_keys(self::CAMPOS_BATIDA) as $campo) {
            if (empty($registro[$campo])) {
                return $campo;
            }
        }

        return null;
    }

    public static function statusComprovacao(array $r): array
    {
        $batidas = 0;
        $fotos = 0;

        foreach (array_keys(self::CAMPOS_BATIDA) as $campo) {
            if (!empty($r[$campo])) {
                $batidas++;
                if (!empty($r['foto_' . $campo])) {
                    $fotos++;
                }
            }
        }

        if ($batidas === 0) {
            return ['batidas' => 0, 'fotos' => 0, 'status' => 'isento', 'rotulo' => '—'];
        }

        return [
            'batidas' => $batidas,
            'fotos' => $fotos,
            'status' => $fotos === $batidas ? 'comprovado' : ($fotos > 0 ? 'parcial' : 'pendente'),
            'rotulo' => $fotos > 0 ? "Fotos {$fotos}/{$batidas}" : 'Sem foto',
        ];
    }

    public static function horaCurta(?string $hora): string
    {
        return $hora ? substr($hora, 0, 5) : '';
    }

    public static function dataValida(string $data): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $data, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    public static function mesValido(string $mes): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $mes, $m)) {
            return false;
        }

        return checkdate((int) $m[2], 1, (int) $m[1]);
    }

    /**
     * Sábados e domingos são a única folga semanal considerada pelo sistema,
     * então a sexta-feira é sempre o último dia útil da semana.
     */
    public static function ehUltimoDiaUtilDaSemana(string $data): bool
    {
        return (int) date('N', strtotime($data)) === 5;
    }

    public static function ehFimDeSemana(string $data): bool
    {
        if (!self::dataValida($data)) {
            return false;
        }

        return (int) date('N', strtotime($data)) >= 6;
    }

    public static function deslocarMes(string $anoMes, int $deltaMeses): string
    {
        $ts = strtotime($anoMes . '-01 ' . ($deltaMeses >= 0 ? "+{$deltaMeses}" : (string) $deltaMeses) . ' month');

        return date('Y-m', $ts ?: time());
    }

    /**
     * @param array<int, array<string, mixed>> $registros
     * @return array<string, string>
     */
    public static function mapaDoCalendario(array $registros): array
    {
        $mapa = [];

        foreach ($registros as $reg) {
            $status = self::statusDoRegistro($reg);
            if ($status !== 'vazio') {
                $mapa[(string) $reg['data']] = $status;
            }
        }

        return $mapa;
    }

    public static function statusDoRegistro(array $r): string
    {
        $tipo = (string) ($r['tipo'] ?? 'normal');

        if ($tipo === 'falta') {
            return 'falta';
        }

        if (in_array($tipo, self::TIPOS_OCORRENCIA, true)) {
            return 'ocorrencia';
        }

        if (!empty($r['saida'])) {
            return 'concluido';
        }

        if (!empty($r['entrada'])) {
            return 'andamento';
        }

        return 'vazio';
    }

    public static function paraMinutos(?string $hora): ?int
    {
        if ($hora === null || $hora === '') {
            return null;
        }

        $curta = substr(trim($hora), 0, 5);
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $curta)) {
            return null;
        }

        [$h, $m] = explode(':', $curta);

        return ((int) $h * 60) + (int) $m;
    }

    public static function validarBatidas(array $d): ?string
    {
        foreach (self::CAMPOS_BATIDA as $campo => $rotulo) {
            if (!empty($d[$campo]) && self::paraMinutos((string) $d[$campo]) === null) {
                return "Horário inválido em {$rotulo}. Utilize o formato HH:MM (00:00 a 23:59).";
            }
        }

        $e1 = $d['entrada'] ?? null;
        $s1 = $d['saida_intervalo'] ?? null;
        $e2 = $d['retorno_intervalo'] ?? null;
        $s2 = $d['saida'] ?? null;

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
        foreach (self::CAMPOS_BATIDA as $campo => $rotulo) {
            $min = self::paraMinutos($d[$campo] ?? null);
            if ($min !== null) {
                $sequencia[] = [
                    'rotulo' => $rotulo,
                    'hora' => self::horaCurta($d[$campo]),
                    'min' => $min,
                ];
            }
        }

        for ($i = 1, $n = count($sequencia); $i < $n; $i++) {
            $anterior = $sequencia[$i - 1];
            $atual = $sequencia[$i];
            if ($atual['min'] <= $anterior['min']) {
                return sprintf(
                    'Horário inválido: %s (%s) deve ser posterior a %s (%s).',
                    $atual['rotulo'],
                    $atual['hora'],
                    $anterior['rotulo'],
                    $anterior['hora']
                );
            }
        }

        return null;
    }

    public static function calcularAssistenteDia(array $r, int $cargaDiariaMinutos, int $saldoAnteriorMes): array
    {
        $vazio = ['saida_prevista' => null, 'nota_intervalo' => null, 'compensacao' => null];

        if (($r['tipo'] ?? 'normal') !== 'normal') {
            return $vazio;
        }

        $dataRef = (string) ($r['data'] ?? date('Y-m-d'));
        $diaSemana = (int) date('w', strtotime($dataRef));
        if ($diaSemana === 0 || $diaSemana === 6) {
            return $vazio;
        }

        $e1 = self::paraMinutos($r['entrada'] ?? null);
        $s1 = self::paraMinutos($r['saida_intervalo'] ?? null);
        $e2 = self::paraMinutos($r['retorno_intervalo'] ?? null);
        $s2 = self::paraMinutos($r['saida'] ?? null);

        $saidaPrevista = null;
        $saidaPrevistaMin = null;
        $notaIntervalo = null;

        if ($e1 !== null && $s2 === null) {
            if ($s1 !== null && $e2 !== null) {
                $intervalo = $e2 - $s1;
                $saidaPrevistaMin = $e1 + $cargaDiariaMinutos + $intervalo;
                $notaIntervalo = sprintf('considerando %d min de intervalo realizado', $intervalo);
            } elseif ($s1 !== null && $e2 === null) {
                $saidaPrevistaMin = $e1 + $cargaDiariaMinutos + 60;
                $notaIntervalo = 'em intervalo — estimando 1h de pausa';
            } else {
                $saidaPrevistaMin = $e1 + $cargaDiariaMinutos + 60;
                $notaIntervalo = 'estimando 1h de intervalo (ou ' . self::formatarHora($e1 + $cargaDiariaMinutos) . ' direto)';
            }
            $saidaPrevista = self::formatarHora($saidaPrevistaMin);
        }

        $compensacao = null;
        $mesCorrente = substr($dataRef, 0, 7) === date('Y-m');
        if ($saldoAnteriorMes < 0 && $mesCorrente && $s2 === null) {
            $debito = abs($saldoAnteriorMes);
            $diasUteisRestantes = self::contarDiasUteisRestantes($dataRef);

            if ($debito <= 20 || $diasUteisRestantes <= 1) {
                $minutosHoje = min($debito, 120);
            } else {
                // Espalha o débito igualmente pelos dias úteis que ainda restam
                // no mês (sem piso artificial, para não encurtar o prazo).
                $minutosHoje = min(120, (int) ceil($debito / $diasUteisRestantes));
            }
            $diasNecessarios = (int) ceil($debito / $minutosHoje);

            $compensacao = [
                'debito_total' => self::formatarMinutos($debito),
                'minutos_por_dia' => $minutosHoje,
                'dias_necessarios' => $diasNecessarios,
                'dias_uteis_restantes' => $diasUteisRestantes,
                'saida_com_compensacao' => $saidaPrevistaMin !== null ? self::formatarHora($saidaPrevistaMin + $minutosHoje) : null,
            ];
        }

        return [
            'saida_prevista' => $saidaPrevista,
            'nota_intervalo' => $notaIntervalo,
            'compensacao' => $compensacao,
        ];
    }

    /**
     * Dias úteis que ainda restam no mês depois da data de referência. A
     * própria data não entra na conta: a compensação começa no dia seguinte.
     */
    private static function contarDiasUteisRestantes(string $dataIso): int
    {
        $ts = strtotime($dataIso);
        $ultimoDia = (int) date('t', $ts);
        $anoMes = date('Y-m-', $ts);

        $uteis = 0;
        for ($d = (int) date('j', $ts) + 1; $d <= $ultimoDia; $d++) {
            $sem = (int) date('w', strtotime($anoMes . sprintf('%02d', $d)));
            if ($sem >= 1 && $sem <= 5) {
                $uteis++;
            }
        }

        return $uteis;
    }

    public static function calcularMinutos(array $r): int
    {
        $e1 = self::paraMinutos($r['entrada'] ?? null);
        $s1 = self::paraMinutos($r['saida_intervalo'] ?? null);
        $e2 = self::paraMinutos($r['retorno_intervalo'] ?? null);
        $s2 = self::paraMinutos($r['saida'] ?? null);

        if ($e1 !== null && $s1 !== null && $e2 !== null && $s2 !== null) {
            return max(0, ($s1 - $e1) + ($s2 - $e2));
        }

        if ($e1 !== null && $s2 !== null && $s1 === null && $e2 === null) {
            return max(0, $s2 - $e1);
        }

        if ($e1 !== null && $s1 !== null && $s2 === null) {
            return max(0, $s1 - $e1);
        }

        return 0;
    }

    public static function calcularSaldoDia(array $r, int $cargaDiariaMinutos, int $toleranciaMinutos = 0): ?int
    {
        $tipo = $r['tipo'] ?? 'normal';
        $trabalhado = self::calcularMinutos($r);

        if (in_array($tipo, self::TIPOS_OCORRENCIA, true)) {
            return $trabalhado;
        }

        $diaSemana = isset($r['data']) ? (int) date('w', strtotime((string) $r['data'])) : 1;
        $fimDeSemana = ($diaSemana === 0 || $diaSemana === 6);
        $metaDia = $fimDeSemana ? 0 : $cargaDiariaMinutos;

        if ($tipo === 'falta') {
            return -$metaDia;
        }

        if (empty($r['saida'])) {
            return null;
        }

        $diferenca = $trabalhado - $metaDia;

        if (!$fimDeSemana && $toleranciaMinutos > 0 && abs($diferenca) <= $toleranciaMinutos) {
            return 0;
        }

        return $diferenca;
    }

    public static function formatarHora(int $minutos): string
    {
        return sprintf('%02d:%02d', intdiv($minutos, 60) % 24, $minutos % 60);
    }

    public static function formatarMinutos(int $minutos, bool $exibirSinal = false): string
    {
        $sinal = $minutos < 0 ? '-' : ($exibirSinal && $minutos > 0 ? '+' : '');
        $abs = abs($minutos);

        return sprintf('%s%02dh %02dmin', $sinal, intdiv($abs, 60), $abs % 60);
    }

    public static function formatarMesAno(string $anoMes): string
    {
        $meses = [
            '01' => 'Janeiro', '02' => 'Fevereiro', '03' => 'Março', '04' => 'Abril',
            '05' => 'Maio', '06' => 'Junho', '07' => 'Julho', '08' => 'Agosto',
            '09' => 'Setembro', '10' => 'Outubro', '11' => 'Novembro', '12' => 'Dezembro',
        ];
        [$ano, $mes] = array_pad(explode('-', $anoMes), 2, '');

        return ($meses[$mes] ?? $mes) . ' de ' . $ano;
    }
}
