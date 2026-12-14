<?php

declare(strict_types=1);

namespace App\Services\Ia;

use App\Dominio\ApuradorJornada;
use App\Dominio\Jornada;
use App\Dominio\ResolvedorConfiguracaoJornada;


final class NormalizadorFolha
{
    /**
     * @param array<int|string, mixed> $diasBrutos
     * @return array{
     *     dias: array<int, array{data: string, tipo: string, entrada: ?string, saida_intervalo: ?string, retorno_intervalo: ?string, saida: ?string, problemas: array<int, string>}>,
     *     avisos: array<int, string>,
     *     erros: array<int, string>,
     *     mes: ?string
     * }
     */
    public static function normalizar(
        array $diasBrutos,
        string $mesReferencia,
        ?ResolvedorConfiguracaoJornada $resolvedor = null
    ): array {
        $mesReferencia = Jornada::mesValido($mesReferencia) ? $mesReferencia : date('Y-m');
        $avisos = [];
        $erros = [];
        $porData = [];
        $linhasSemData = [];
        $ignorouFimDeSemana = false;

        foreach ($diasBrutos as $bruto) {
            if (!is_array($bruto)) {
                continue;
            }

            $problemas = [];
            $dataBruta = (string) ($bruto['data'] ?? '');
            $data = ValoresIa::data($dataBruta, $mesReferencia);
            if ($data === null) {
                if (trim($dataBruta) !== '') {
                    $problemas[] = 'Data inválida.';
                }
                $data = '';
            }

            $tipoBruto = $bruto['tipo'] ?? $bruto['status'] ?? $bruto['observacao'] ?? null;
            $tipo = ValoresIa::tipo($tipoBruto);
            if ($tipo === null) {
                $tipo = 'normal';
                if (is_scalar($tipoBruto) && trim((string) $tipoBruto) !== '') {
                    $problemas[] = 'Tipo de dia não reconhecido; usando Normal.';
                }
            }

            $horas = [];
            foreach (Jornada::CAMPOS_BATIDA as $campo => $rotulo) {
                $valorHora = $bruto[$campo] ?? null;
                $horas[$campo] = ValoresIa::hora($valorHora);
                if ($horas[$campo] === null && !ValoresIa::horaAusente($valorHora)) {
                    $problemas[] = 'Horário inválido em ' . $rotulo . '.';
                }
            }

            $linha = [
                'data' => $data,
                'tipo' => $tipo,
                'periodo' => !empty($bruto['periodo']),
                'entrada' => $horas['entrada'],
                'saida_intervalo' => $horas['saida_intervalo'],
                'retorno_intervalo' => $horas['retorno_intervalo'],
                'saida' => $horas['saida'],
                'problemas' => $problemas,
            ];

            $temHorario = $linha['entrada'] !== null
                || $linha['saida_intervalo'] !== null
                || $linha['retorno_intervalo'] !== null
                || $linha['saida'] !== null;

            // Feriados, folgas, faltas e atestados podem existir sem horários.
            // Mantém também linhas com erro para que o usuário consiga corrigir.
            if (!$temHorario && $linha['tipo'] === 'normal' && $problemas === []) {
                continue;
            }

            if ($data === '') {
                $linha['problemas'][] = 'Informe uma data válida.';
                $linhasSemData[] = $linha;
                continue;
            }

            // Se existe pelo menos uma batida, o dia não é falta: pode ser
            // apenas uma marcação incompleta do relógio de ponto.
            if ($temHorario && $linha['tipo'] === 'falta') {
                $linha['tipo'] = 'normal';
                $avisos[] = 'Dia ' . self::dataBr($data) . ' marcado como FALTA, mas possui marcações; tratado como dia normal.';
            }

            $diaEscala = $resolvedor !== null ? $resolvedor->resolverDia($data) : null;
            $ehDescansoSemTrabalho = $diaEscala !== null
                ? empty($diaEscala['trabalha_escala'])
                : \App\Dominio\Jornada::ehFimDeSemana($data);
            $permiteVirada = $diaEscala !== null && !empty($diaEscala['atravessa_meia_noite']);

            // Dias de descanso da escala (ou finais de semana no modo padrão) sem batidas
            // são desconsiderados; feriado, atestado e férias continuam sendo ocorrências válidas.
            if (
                !$temHorario
                && $problemas === []
                && $ehDescansoSemTrabalho
                && !in_array($linha['tipo'], ['feriado', 'atestado', 'ferias'], true)
            ) {
                $ignorouFimDeSemana = true;
                continue;
            }

            if ($temHorario) {
                $erroSequencia = ApuradorJornada::validarBatidasComEscala($linha, $permiteVirada);
                if ($erroSequencia !== null) {
                    $linha['problemas'][] = $erroSequencia;
                }
            }

            if (isset($porData[$data])) {
                $avisos[] = 'A data ' . self::dataBr($data) . ' apareceu mais de uma vez; os horários foram combinados.';

                foreach (array_keys(Jornada::CAMPOS_BATIDA) as $campo) {
                    if ($linha[$campo] !== null) {
                        $porData[$data][$campo] = $linha[$campo];
                    }
                }

                if (!empty($linha['periodo'])) {
                    $porData[$data]['periodo'] = true;
                }

                if ($linha['tipo'] !== 'normal') {
                    if ($porData[$data]['tipo'] !== 'normal' && $porData[$data]['tipo'] !== $linha['tipo']) {
                        $linha['problemas'][] = 'A mesma data aparece com tipos diferentes; confira o tipo correto.';
                    }

                    $porData[$data]['tipo'] = $linha['tipo'];
                }

                $porData[$data]['problemas'] = array_values(array_unique(array_merge(
                    $porData[$data]['problemas'],
                    $linha['problemas']
                )));
            } else {
                $porData[$data] = $linha;
            }
        }

        foreach ($linhasSemData as $linha) {
            $porData[] = $linha;
        }

        if ($ignorouFimDeSemana) {
            $avisos[] = 'Finais de semana sem marcações foram desconsiderados.';
        }

        if (count($porData) > 62) {
            $erros[] = 'A folha tem dias demais para importação.';
        }

        if ($porData === []) {
            $erros[] = 'Nenhum dia com horários ou ocorrências foi identificado na folha.';
        }

        $datasValidas = [];
        foreach ($porData as $linha) {
            if ($linha['data'] !== '') {
                $datasValidas[] = $linha['data'];
            }
        }

        $meses = [];
        foreach ($datasValidas as $data) {
            $meses[substr($data, 0, 7)] = true;
        }

        if (count($meses) > 1) {
            $todasPeriodo = true;
            foreach ($porData as $linha) {
                if (empty($linha['periodo'])) {
                    $todasPeriodo = false;
                    break;
                }
            }

            if ($todasPeriodo) {
                $avisos[] = 'O período informado atravessa mais de um mês; os dias serão lançados nas datas correspondentes.';
            } else {
                $erros[] = 'As datas da folha pertencem a meses diferentes. Corrija as datas antes de continuar.';
            }
        }

        $mes = count($meses) === 1 ? array_key_first($meses) : null;

        if ($mes !== null && $mes !== $mesReferencia) {
            $avisos[] = 'As datas são de ' . self::mesBr($mes) . ', diferente do mês selecionado (' . self::mesBr($mesReferencia) . ').';
        }

        usort($porData, static function (array $a, array $b): int {
            if ($a['data'] === '') {
                return $b['data'] === '' ? 0 : 1;
            }

            if ($b['data'] === '') {
                return -1;
            }

            return $a['data'] <=> $b['data'];
        });

        return [
            'dias' => array_values($porData),
            'avisos' => array_values(array_unique($avisos)),
            'erros' => $erros,
            'mes' => $mes,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $dias
     */
    public static function mesDosDias(array $dias): ?string
    {
        $meses = [];

        foreach ($dias as $dia) {
            $data = (string) ($dia['data'] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) === 1) {
                $meses[substr($data, 0, 7)] = true;
            }
        }

        return count($meses) === 1 ? array_key_first($meses) : null;
    }

    private static function dataBr(string $data): string
    {
        $ts = strtotime($data);

        return $ts !== false ? date('d/m/Y', $ts) : $data;
    }

    private static function mesBr(string $mes): string
    {
        $ts = strtotime($mes . '-01');

        return $ts !== false ? date('m/Y', $ts) : $mes;
    }
}
