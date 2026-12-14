<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Dominio\ApuradorJornada;
use App\Dominio\Jornada;
use App\Dominio\ResolvedorConfiguracaoJornada;
use App\Repositorios\ConfiguracoesJornada;

class HomeController extends Controller
{
    public function index(): void
    {
        if (!Auth::check()) {
            $this->view('landing/index', [
                'titulo' => 'Jornada — ponto & auditoria',
                'exemploPonto' => self::exemploPonto(),
            ], 'landing');
            return;
        }

        $pdo = Database::connection();
        $hoje = date('Y-m-d');
        $mesAtual = date('Y-m');

        $usuario = ConfiguracoesController::obterUsuario();
        $usuarioId = $usuario['id'];
        $criadoEm = $usuario['criado_em_data'] ?? null;
        $resolvedor = (new ConfiguracoesJornada($pdo))->resolvedorParaUsuario($usuario);

        $stmtTodos = $pdo->prepare(
            'SELECT * FROM registros_ponto WHERE usuario_id = :usuario_id ORDER BY data DESC'
        );
        $stmtTodos->execute(['usuario_id' => $usuarioId]);
        $todos = $stmtTodos->fetchAll();

        $registrosMes = [];
        $minutosMes = 0;
        $diasMes = 0;
        $saldoMes = 0;
        $saldoAcumulado = 0;

        foreach ($todos as &$r) {
            $diaEscalaReg = $resolvedor->resolverDia((string) $r['data']);
            $apurado = ApuradorJornada::apurarDia($r, $diaEscalaReg, $hoje);
            $r['minutos_trabalhados'] = $apurado['minutos_trabalhados'];
            $r['minutos_intervalo'] = $apurado['minutos_intervalo'];
            $r['minutos_previstos'] = $apurado['minutos_previstos'];
            $r['saldo_minutos'] = $apurado['saldo_minutos'];
            $r['situacao_marcacao'] = $apurado['situacao_marcacao'];
            $r['marcacoes_ausentes'] = $apurado['marcacoes_ausentes'];
            $r['campos_exibidos'] = $apurado['campos_exibidos'];

            if ($r['saldo_minutos'] !== null) {
                $saldoAcumulado += $r['saldo_minutos'];
            }

            if (str_starts_with((string) $r['data'], $mesAtual)) {
                $registrosMes[] = $r;
                $minutosMes += $r['minutos_trabalhados'];
                $diasMes++;
                if ($r['saldo_minutos'] !== null) {
                    $saldoMes += $r['saldo_minutos'];
                }
            }
        }
        unset($r);

        $diaEscalaHoje = $resolvedor->resolverDia($hoje);
        $registroHoje = Jornada::REGISTRO_VAZIO + [
            'data' => $hoje,
            'minutos_trabalhados' => 0,
            'saldo_minutos' => null,
            'situacao_marcacao' => 'ausente',
            'campos_exibidos' => $diaEscalaHoje['campos_esperados'],
        ];

        $saldoAnteriorMes = 0;
        foreach ($registrosMes as $r) {
            if ($r['data'] === $hoje) {
                $registroHoje = $r;
            } elseif ($r['saldo_minutos'] !== null) {
                $saldoAnteriorMes += $r['saldo_minutos'];
            }
        }

        $proximaBatida = ApuradorJornada::proximaBatidaParaDia($registroHoje, $diaEscalaHoje);
        $temIntervaloHoje = !empty($registroHoje['saida_intervalo']) || !empty($registroHoje['retorno_intervalo']);
        $camposHoje = (($diaEscalaHoje['formato_marcacao'] ?? 'com_intervalo') === 'sem_intervalo' && !$temIntervaloHoje)
            ? ['entrada' => Jornada::CAMPOS_BATIDA['entrada'], 'saida' => Jornada::CAMPOS_BATIDA['saida']]
            : Jornada::CAMPOS_BATIDA;

        $diasRestantesMes = $resolvedor->contarDiasTrabalhoRestantesMes($hoje);

        $this->view('home/index', [
            'titulo' => 'Painel',
            'hoje' => $hoje,
            'mesAtual' => $mesAtual,
            'registroHoje' => $registroHoje,
            'diaEscalaHoje' => $diaEscalaHoje,
            'camposHoje' => $camposHoje,
            'ultimoDiaBlocoHoje' => $resolvedor->ehUltimoDiaTrabalhoBloco($hoje),
            'proximaBatida' => $proximaBatida,
            'statusHoje' => Jornada::statusComprovacao($registroHoje),
            'assistente' => ApuradorJornada::calcularAssistenteParaDia($registroHoje, $diaEscalaHoje, $saldoAnteriorMes, $diasRestantesMes),
            'minutosMes' => $minutosMes,
            'diasMes' => $diasMes,
            'saldoMes' => $saldoMes,
            'saldoAcumulado' => $saldoAcumulado,
            'semana' => self::montarSemana($todos, $hoje, $resolvedor, $criadoEm),
            'pendencias' => self::montarPendencias(self::indexarPorData($registrosMes), $mesAtual, $hoje, $resolvedor, $criadoEm),
        ]);
    }

    /**
     * Dia útil usado no cartão de exemplo da landing. Fins de semana mostram
     * a sexta anterior para não sugerir uma rotina de trabalho no fim de semana.
     *
     * @return array{dia: int, dia_semana: string, mes_ano: string}
     */
    private static function exemploPonto(): array
    {
        $timestamp = strtotime('today') ?: time();
        $diaSemana = (int) date('w', $timestamp);

        if ($diaSemana === 0) {
            $timestamp = strtotime('-2 days', $timestamp) ?: $timestamp;
        } elseif ($diaSemana === 6) {
            $timestamp = strtotime('-1 day', $timestamp) ?: $timestamp;
        }

        $diaSemana = (int) date('w', $timestamp);

        return [
            'dia' => (int) date('j', $timestamp),
            'dia_semana' => mb_strtolower(Jornada::DIAS_SEMANA_COMPLETOS[$diaSemana], 'UTF-8'),
            'mes_ano' => mb_strtolower(Jornada::formatarMesAno(date('Y-m', $timestamp)), 'UTF-8'),
        ];
    }

    private static function indexarPorData(array $registros): array
    {
        $porData = [];
        foreach ($registros as $r) {
            $porData[(string) $r['data']] = $r;
        }

        return $porData;
    }

    /**
     * Semana corrente (segunda a domingo) respeitando os dias de trabalho e
     * descanso definidos pela escala vigente em cada data.
     *
     * @param array<int, array<string, mixed>> $registros
     * @return array{inicio: string, fim: string, dias: array<int, array<string, mixed>>}
     */
    private static function montarSemana(
        array $registros,
        string $hoje,
        ResolvedorConfiguracaoJornada $resolvedor,
        ?string $criadoEm = null
    ): array {
        $porData = self::indexarPorData($registros);
        $inicioTs = strtotime('monday this week', strtotime($hoje));
        $dias = [];

        for ($i = 0; $i < 7; $i++) {
            $ts = strtotime("+{$i} day", $inicioTs);
            $data = date('Y-m-d', $ts);
            $registro = $porData[$data] ?? null;
            $diaEscala = $resolvedor->resolverDia($data);
            $estado = 'sem_lancamento';

            if ($registro !== null) {
                $tipo = (string) ($registro['tipo'] ?? 'normal');

                if ($tipo !== 'normal') {
                    $estado = 'ocorrencia';
                } elseif (($registro['situacao_marcacao'] ?? '') === 'completa') {
                    $estado = 'concluido';
                } elseif (!empty($registro['entrada'])) {
                    $estado = 'andamento';
                }
            } elseif ($criadoEm !== null && $data < $criadoEm) {
                $estado = 'fora_conta';
            } elseif (!empty($diaEscala['dispensado_por_feriado'])) {
                $estado = 'feriado';
            } elseif (empty($diaEscala['trabalha_escala'])) {
                $estado = 'descanso';
            } elseif ($data > $hoje) {
                $estado = 'futuro';
            } elseif ($data < $hoje) {
                $estado = 'falta';
            }

            $dias[] = [
                'data' => $data,
                'dia_semana' => Jornada::DIAS_SEMANA[(int) date('w', $ts)],
                'dia' => date('d/m', $ts),
                'estado' => $estado,
                'rotulo_escala' => (string) ($diaEscala['rotulo_dia'] ?? ''),
                'campos_exibidos' => $registro['campos_exibidos'] ?? $diaEscala['campos_esperados'],
                'registro' => $registro,
                'url' => $registro !== null
                    ? '/jornada/editar?data=' . urlencode($data)
                    : '/registrar?data=' . urlencode($data),
            ];
        }

        return [
            'inicio' => date('d/m', $inicioTs),
            'fim' => date('d/m', strtotime('+6 day', $inicioTs)),
            'dias' => $dias,
        ];
    }

    /**
     * Pendências do mês corrente: dias em aberto/incompletos, comprovantes sem foto e
     * dias previstos pela escala sem lançamento.
     *
     * @param array<string, array<string, mixed>> $porData
     * @return array{em_aberto: array<int, array{data: string, proxima: ?string, detalhe: string}>, sem_foto: array<int, array{data: string, faltando: int}>, faltas: array<int, string>}
     */
    private static function montarPendencias(
        array $porData,
        string $mes,
        string $hoje,
        ResolvedorConfiguracaoJornada $resolvedor,
        ?string $criadoEm = null
    ): array {
        $emAberto = [];
        $semFoto = [];

        foreach ($porData as $data => $r) {
            if ($data >= $hoje || ($r['tipo'] ?? 'normal') !== 'normal') {
                continue;
            }

            $situacao = (string) ($r['situacao_marcacao'] ?? '');
            if ($situacao === 'incompleta' || $situacao === 'em_andamento') {
                $ausentes = is_array($r['marcacoes_ausentes'] ?? null) ? $r['marcacoes_ausentes'] : [];
                $diaEscala = $resolvedor->resolverDia($data);
                $proxima = ApuradorJornada::proximaBatidaParaDia($r, $diaEscala);
                if ($ausentes !== []) {
                    $rotulosAusentes = array_map(
                        static fn(string $c): string => Jornada::CAMPOS_BATIDA[$c] ?? $c,
                        $ausentes
                    );
                    $detalhe = 'Falta: ' . implode(', ', $rotulosAusentes);
                } elseif ($proxima !== null) {
                    $detalhe = 'Próxima: ' . Jornada::CAMPOS_BATIDA[$proxima];
                } else {
                    $detalhe = 'Marcação incompleta';
                }

                $emAberto[] = [
                    'data' => $data,
                    'proxima' => $proxima,
                    'detalhe' => $detalhe,
                ];
                continue;
            }

            $comp = Jornada::statusComprovacao($r);
            if ($comp['batidas'] > 0 && $comp['fotos'] < $comp['batidas']) {
                $semFoto[] = [
                    'data' => $data,
                    'faltando' => $comp['batidas'] - $comp['fotos'],
                ];
            }
        }

        usort($emAberto, static fn(array $a, array $b): int => $a['data'] <=> $b['data']);
        usort($semFoto, static fn(array $a, array $b): int => $a['data'] <=> $b['data']);

        $primeiraData = $porData === [] ? null : min(array_keys($porData));

        if ($primeiraData !== null && $criadoEm !== null && $criadoEm > $primeiraData) {
            $primeiraData = $criadoEm;
        }

        $faltas = [];
        if ($primeiraData !== null) {
            $cursor = strtotime($mes . '-01');
            $limite = strtotime($hoje . ' -1 day');

            while ($cursor !== false && $limite !== false && $cursor <= $limite) {
                $data = date('Y-m-d', $cursor);
                $diaEscala = $resolvedor->resolverDia($data);

                if (
                    !empty($diaEscala['trabalha_previsto'])
                    && $data >= $primeiraData
                    && !isset($porData[$data])
                ) {
                    $faltas[] = $data;
                }

                $cursor = strtotime('+1 day', $cursor);
            }
        }

        return [
            'em_aberto' => $emAberto,
            'sem_foto' => $semFoto,
            'faltas' => $faltas,
        ];
    }
}
