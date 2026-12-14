<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Dominio\Jornada;
use App\Repositorios\ConfiguracoesJornada;
use App\Services\RelatorioMensal;

class RelatoriosController extends Controller
{
    public function index(): void
    {
        $mesInput = (string) ($_GET['mes'] ?? date('Y-m'));
        $mes = Jornada::mesValido($mesInput) ? $mesInput : date('Y-m');

        $this->redirect('/jornada?aba=relatorio&mes=' . urlencode($mes));
    }

    public function exportar(): void
    {
        $usuario = ConfiguracoesController::obterUsuario();
        $mesInput = (string) ($_GET['mes'] ?? date('Y-m'));
        $resolvedor = (new ConfiguracoesJornada(Database::connection()))->resolvedorParaUsuario($usuario);
        $dados = RelatorioMensal::carregar(
            (int) $usuario['id'],
            $mesInput,
            (int) $usuario['carga_diaria_minutos'],
            (int) $usuario['tolerancia_minutos'],
            $resolvedor
        );
        $mes = $dados['mes'];

        header('Content-Type: text/csv; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"espelho-ponto-{$mes}.csv\"");

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $linha = static fn(array $row) => fputcsv($out, $row, ';', '"', '');

        $linha([
            'Data',
            'Ocorrencia',
            'Entrada',
            'Saida Intervalo',
            'Retorno Intervalo',
            'Saida',
            'Previsto',
            'Intervalo',
            'Total Trabalhado',
            'Saldo do Dia',
            'Comprovante',
            'Observacao',
        ]);

        foreach ($dados['registros'] as $registro) {
            if ($registro['saldo_minutos'] === null) {
                $saldoStr = ($registro['situacao_marcacao'] ?? '') === 'incompleta'
                    ? 'Incompleto'
                    : 'Em andamento';
            } else {
                $saldoStr = Jornada::formatarMinutos((int) $registro['saldo_minutos'], true);
            }
            $comp = Jornada::statusComprovacao($registro);

            $linha([
                date('d/m/Y', strtotime((string) $registro['data'])),
                $registro['tipo'],
                Jornada::horaCurta($registro['entrada'] ?? null),
                Jornada::horaCurta($registro['saida_intervalo'] ?? null),
                Jornada::horaCurta($registro['retorno_intervalo'] ?? null),
                Jornada::horaCurta($registro['saida'] ?? null),
                Jornada::formatarMinutos((int) ($registro['minutos_previstos'] ?? 0)),
                Jornada::formatarMinutos((int) ($registro['minutos_intervalo'] ?? 0)),
                Jornada::formatarMinutos((int) $registro['minutos_trabalhados']),
                $saldoStr,
                $comp['rotulo'],
                $registro['observacao'] ?? '',
            ]);
        }

        $linha([]);
        $linha([
            'FECHAMENTO',
            count($dados['registros']) . ' dias',
            '',
            '',
            '',
            '',
            Jornada::formatarMinutos((int) $dados['totalPrevistoMes']),
            Jornada::formatarMinutos((int) $dados['totalIntervalo']),
            Jornada::formatarMinutos($dados['totalTrabalhado']),
            Jornada::formatarMinutos($dados['saldoLiquido'], true),
            '',
            '',
        ]);

        fclose($out);
        exit;
    }
}
