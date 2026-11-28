<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Services\RelatorioMensal;

class JornadaController extends Controller
{
    public function index(): void
    {
        $mesInput = (string) ($_GET['mes'] ?? date('Y-m'));
        $mes = RegistrarController::mesValido($mesInput) ? $mesInput : date('Y-m');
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

        // O calendário mostra o mês inteiro: lançados, dias úteis em aberto,
        // fins de semana e dias futuros.
        $dias = [];
        $primeiroTs = strtotime($mes . '-01');
        $ultimoDia = (int) date('t', $primeiroTs);

        for ($dia = 1; $dia <= $ultimoDia; $dia++) {
            $data = sprintf('%s-%02d', $mes, $dia);
            $ts = strtotime($data);
            $diaSemana = (int) date('w', $ts);
            $registro = $porData[$data] ?? null;

            if ($registro !== null) {
                $estado = 'lancado';
            } elseif ($diaSemana === 0 || $diaSemana === 6) {
                $estado = 'fim_semana';
            } elseif ($data > $hoje) {
                $estado = 'futuro';
            } else {
                $estado = 'sem_lancamento';
            }

            $dias[] = [
                'data' => $data,
                'dia' => date('d/m', $ts),
                'dia_semana' => RegistrarController::DIAS_SEMANA[$diaSemana],
                'estado' => $estado,
                'rotulo_estado' => match ($estado) {
                    'futuro' => 'Ainda por vir',
                    'fim_semana' => 'Fim de semana',
                    default => 'Sem lançamento',
                },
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
            'mapaCalendario' => RegistrarController::obterMapaCalendario(),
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
