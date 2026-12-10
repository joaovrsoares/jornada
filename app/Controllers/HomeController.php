<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Dominio\Feriados;
use App\Dominio\Jornada;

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
        $cargaDiaria = $usuario['carga_diaria_minutos'];
        $tolerancia = $usuario['tolerancia_minutos'];
        $criadoEm = $usuario['criado_em_data'] ?? null;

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
            $r['minutos_trabalhados'] = Jornada::calcularMinutos($r);
            $r['saldo_minutos'] = Jornada::calcularSaldoDia($r, $cargaDiaria, $tolerancia);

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

        $registroHoje = Jornada::REGISTRO_VAZIO + [
            'data' => $hoje,
            'minutos_trabalhados' => 0,
            'saldo_minutos' => null,
        ];

        $saldoAnteriorMes = 0;
        foreach ($registrosMes as $r) {
            if ($r['data'] === $hoje) {
                $registroHoje = $r;
            } elseif ($r['saldo_minutos'] !== null) {
                $saldoAnteriorMes += $r['saldo_minutos'];
            }
        }

        $proximaBatida = Jornada::proximaBatida($registroHoje, $cargaDiaria);

        $this->view('home/index', [
            'titulo' => 'Painel',
            'hoje' => $hoje,
            'mesAtual' => $mesAtual,
            'registroHoje' => $registroHoje,
            'proximaBatida' => $proximaBatida,
            'statusHoje' => Jornada::statusComprovacao($registroHoje),
            'assistente' => Jornada::calcularAssistenteDia($registroHoje, $cargaDiaria, $saldoAnteriorMes),
            'minutosMes' => $minutosMes,
            'diasMes' => $diasMes,
            'saldoMes' => $saldoMes,
            'saldoAcumulado' => $saldoAcumulado,
            'semana' => self::montarSemana($todos, $hoje, $criadoEm),
            'pendencias' => self::montarPendencias(self::indexarPorData($registrosMes), $mesAtual, $hoje, $criadoEm, $cargaDiaria),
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
     * Dias úteis da semana corrente (segunda a sexta) com o estado de cada um:
     * concluído, em aberto, ocorrência, falta ou ainda por vir.
     *
     * @param array<int, array<string, mixed>> $registros
     * @return array{inicio: string, fim: string, dias: array<int, array{data: string, dia_semana: string, dia: string, estado: string, registro: ?array<string, mixed>, url: string}>}
     */
    private static function montarSemana(array $registros, string $hoje, ?string $criadoEm = null): array
    {
        $porData = self::indexarPorData($registros);
        $inicioTs = strtotime('monday this week', strtotime($hoje));
        $dias = [];

        for ($i = 0; $i < 5; $i++) {
            $ts = strtotime("+{$i} day", $inicioTs);
            $data = date('Y-m-d', $ts);
            $registro = $porData[$data] ?? null;
            $estado = 'sem_lancamento';

            if ($registro !== null) {
                $tipo = (string) ($registro['tipo'] ?? 'normal');

                if ($tipo !== 'normal') {
                    $estado = 'ocorrencia';
                } elseif (!empty($registro['saida'])) {
                    $estado = 'concluido';
                } elseif (!empty($registro['entrada'])) {
                    $estado = 'andamento';
                }
            } elseif ($criadoEm !== null && $data < $criadoEm) {
                // Dias anteriores ao cadastro não são pendência do usuário.
                $estado = 'fora_conta';
            } elseif (Feriados::ehFeriado($data)) {
                $estado = 'feriado';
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
                'registro' => $registro,
                'url' => $registro !== null
                    ? '/jornada/editar?data=' . urlencode($data)
                    : '/registrar?data=' . urlencode($data),
            ];
        }

        return [
            'inicio' => date('d/m', $inicioTs),
            'fim' => date('d/m', strtotime('+4 day', $inicioTs)),
            'dias' => $dias,
        ];
    }

    /**
     * Pendências do mês corrente: dias em aberto, comprovantes incompletos e
     * dias úteis anteriores a hoje que nunca foram lançados.
     *
     * @param array<string, array<string, mixed>> $porData
     * @return array{em_aberto: array<int, array{data: string, proxima: ?string}>, sem_foto: array<int, array{data: string, faltando: int}>, faltas: array<int, string>}
     */
    private static function montarPendencias(array $porData, string $mes, string $hoje, ?string $criadoEm = null, int $cargaDiaria = 480): array
    {
        $emAberto = [];
        $semFoto = [];

        foreach ($porData as $data => $r) {
            if ($data >= $hoje || ($r['tipo'] ?? 'normal') !== 'normal') {
                continue;
            }

            if (empty($r['saida'])) {
                $emAberto[] = ['data' => $data, 'proxima' => Jornada::proximaBatida($r, $cargaDiaria)];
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

        // Não aponta como falta o período anterior ao cadastro na conta.
        if ($primeiraData !== null && $criadoEm !== null && $criadoEm > $primeiraData) {
            $primeiraData = $criadoEm;
        }

        $faltas = [];
        if ($primeiraData !== null) {
            $cursor = strtotime($mes . '-01');
            $limite = strtotime($hoje . ' -1 day');

            while ($cursor !== false && $limite !== false && $cursor <= $limite) {
                $data = date('Y-m-d', $cursor);
                $diaSemana = (int) date('w', $cursor);

                // Só dias úteis, a partir do primeiro lançamento do mês (evita
                // apontar como falta o período anterior ao início do uso).
                if ($diaSemana >= 1 && $diaSemana <= 5
                    && $data >= $primeiraData
                    && !isset($porData[$data])
                    && !Feriados::ehFeriado($data)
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
