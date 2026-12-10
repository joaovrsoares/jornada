<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Dominio\Feriados;
use App\Dominio\Jornada;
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

        $dados = RelatorioMensal::carregar($usuarioId, $mes, $cargaDiaria, $tolerancia);
        $registros = $dados['registros'];

        $hoje = date('Y-m-d');
        $porData = [];
        foreach ($registros as $registro) {
            $porData[(string) $registro['data']] = $registro;
        }

        // O calendário mostra o mês inteiro: dias lançados, ocorrências
        // (folga, férias, atestado, feriado), dias úteis em aberto, fins de
        // semana e dias futuros. O feriado automático entra como ocorrência
        // mesmo sem registro no banco e prevalece sobre o fim de semana
        // (docs/DECISIONS.md, 16); o dia continua editável para lançar
        // trabalho normalmente.
        $dias = [];
        $primeiroTs = strtotime($mes . '-01');
        $ultimoDia = (int) date('t', $primeiroTs);

        for ($dia = 1; $dia <= $ultimoDia; $dia++) {
            $data = sprintf('%s-%02d', $mes, $dia);
            $ts = strtotime($data);
            $diaSemana = (int) date('w', $ts);
            $registro = $porData[$data] ?? null;
            $nomeFeriado = Feriados::nome($data);
            ['estado' => $estado, 'ocorrencia' => $ocorrencia] = Jornada::classificarDia(
                $registro,
                $nomeFeriado,
                $diaSemana,
                $data,
                $hoje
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
                        default => 'Sem lançamento',
                    },
                'ocorrencia' => $ocorrencia,
                'feriado' => $nomeFeriado,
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
                (new RegistrosPonto(Database::connection()))->listarDoUsuario($usuarioId)
            ),
            'totalTrabalhado' => $dados['totalTrabalhado'],
            'totalTrabalhadoMes' => $dados['totalTrabalhado'],
            'horasExtras' => $dados['horasExtras'],
            'horasDebito' => $dados['horasDebito'],
            'saldoLiquido' => $dados['saldoLiquido'],
            'saldoMes' => $dados['saldoLiquido'],
            'ocorrencias' => $dados['ocorrencias'],
        ]);
    }
}
