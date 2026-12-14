<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Dominio\Feriados;
use App\Dominio\Jornada;
use App\Repositorios\ConfiguracoesJornada;
use App\Repositorios\RegistrosPonto;
use App\Services\RelatorioMensal;

class JornadaController extends Controller
{
    public function index(): void
    {
        $mesInput = (string) ($_GET['mes'] ?? date('Y-m'));
        $mes = Jornada::mesValido($mesInput) ? $mesInput : date('Y-m');
        $aba = ($_GET['aba'] ?? 'calendario') === 'relatorio' ? 'relatorio' : 'calendario';

        $usuario = ConfiguracoesController::obterUsuario();
        $usuarioId = (int) $usuario['id'];
        $cargaDiaria = (int) $usuario['carga_diaria_minutos'];
        $tolerancia = (int) $usuario['tolerancia_minutos'];

        $pdo = Database::connection();
        $resolvedor = (new ConfiguracoesJornada($pdo))->resolvedorParaUsuario($usuario);
        $dados = RelatorioMensal::carregar($usuarioId, $mes, $cargaDiaria, $tolerancia, $resolvedor);
        $registros = $dados['registros'];

        $hoje = date('Y-m-d');
        $porData = [];
        foreach ($registros as $registro) {
            $porData[(string) $registro['data']] = $registro;
        }

        $dias = [];
        $primeiroTs = strtotime($mes . '-01');
        $ultimoDia = (int) date('t', $primeiroTs);

        for ($dia = 1; $dia <= $ultimoDia; $dia++) {
            $data = sprintf('%s-%02d', $mes, $dia);
            $ts = strtotime($data);
            $diaSemana = (int) date('w', $ts);
            $registro = $porData[$data] ?? null;
            $diaEscala = $resolvedor->resolverDia($data);
            $nomeFeriado = Feriados::nome($data);
            ['estado' => $estado, 'ocorrencia' => $ocorrencia] = Jornada::classificarDia(
                $registro,
                $nomeFeriado,
                $diaSemana,
                $data,
                $hoje,
                (bool) $diaEscala['trabalha_escala'],
                !empty($diaEscala['trabalha_feriados'])
            );

            $dias[] = [
                'data' => $data,
                'dia' => date('d/m', $ts),
                'dia_semana' => Jornada::DIAS_SEMANA[$diaSemana],
                'estado' => $estado,
                'rotulo_estado' => $ocorrencia !== null
                    ? (Jornada::ROTULOS_TIPO[$ocorrencia] ?? 'Ocorrência')
                    : match ($estado) {
                        'futuro' => 'Ainda por vir',
                        'fim_semana' => 'Fim de semana',
                        'descanso' => (string) ($diaEscala['rotulo_dia'] ?: 'Descanso'),
                        default => 'Sem lançamento',
                    },
                'ocorrencia' => $ocorrencia,
                'feriado' => $nomeFeriado,
                'dia_escala' => $diaEscala,
                'registro' => $registro,
                'eh_hoje' => $data === $hoje,
            ];
        }

        $this->view('jornada/index', [
            'titulo' => 'Meu mês',
            'aba' => $aba,
            'mes' => $mes,
            'nome' => $usuario['nome_completo'],
            'cargaDiaria' => $cargaDiaria,
            'tolerancia' => $tolerancia,
            'registros' => $registros,
            'dias' => $dias,
            'mapaCalendario' => Jornada::mapaDoCalendario(
                (new RegistrosPonto($pdo))->listarDoUsuario($usuarioId)
            ),
            'totalPrevistoMes' => $dados['totalPrevistoMes'],
            'diasPrevistosMes' => $dados['diasPrevistosMes'],
            'totalTrabalhado' => $dados['totalTrabalhado'],
            'totalTrabalhadoMes' => $dados['totalTrabalhado'],
            'totalIntervalo' => $dados['totalIntervalo'],
            'totalPermanencia' => $dados['totalPermanencia'],
            'horasExtras' => $dados['horasExtras'],
            'horasDebito' => $dados['horasDebito'],
            'horasFaltantes' => $dados['horasFaltantes'],
            'saldoLiquido' => $dados['saldoLiquido'],
            'saldoMes' => $dados['saldoLiquido'],
            'diasIncompletos' => $dados['diasIncompletos'],
            'ocorrencias' => $dados['ocorrencias'],
            'vigenciasDoMes' => $dados['vigenciasDoMes'],
            'usaIntervaloNoMes' => $dados['usaIntervaloNoMes'],
        ]);
    }
}
