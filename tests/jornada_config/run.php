<?php

declare(strict_types=1);

use App\Controllers\RegistrarController;
use App\Core\Database;
use App\Core\Env;
use App\Dominio\ApuradorJornada;
use App\Dominio\ConfiguracaoJornada;
use App\Dominio\EscalaTrabalho;
use App\Dominio\Jornada;
use App\Dominio\LegislacaoTrabalhista;
use App\Dominio\ResolvedorConfiguracaoJornada;
use App\Repositorios\ConfiguracoesJornada;
use App\Repositorios\RegistrosPonto;
use App\Services\Ia\ComparadorFolha;
use App\Services\Ia\NormalizadorFolha;
use App\Services\RelatorioMensal;

ini_set('display_errors', '1');

require __DIR__ . '/../../app/Core/Autoloader.php';

date_default_timezone_set('America/Sao_Paulo');

$falhas = 0;
$total = 0;

function verificar(bool $condicao, string $mensagem): void
{
    global $falhas, $total;
    $total++;

    if ($condicao) {
        echo "ok - {$mensagem}\n";
    } else {
        $falhas++;
        echo "FALHA - {$mensagem}\n";
    }
}

function criarConfigValida(array $entrada): array
{
    $res = ConfiguracaoJornada::normalizarFormulario($entrada);
    if ($res['erros'] !== [] || $res['config'] === null) {
        throw new RuntimeException('Configuração de teste inválida: ' . implode('; ', $res['erros']));
    }

    return $res['config'];
}

// ---------------------------------------------------------------
// 1. Usuário com jornada 5x2 de 8 horas e intervalo (4 marcações)
// ---------------------------------------------------------------
$cfg5x2_8h = criarConfigValida([
    'nome_configuracao' => '5x2 Padrão 8h',
    'vigencia_inicio' => '2026-01-01',
    'vigencia_fim' => '2026-11-30',
    'tipo_escala' => '5x2',
    'formato_marcacao' => 'com_intervalo',
    'intervalo_previsto' => '01:00',
    'entrada_prevista' => '08:00',
    'saida_prevista' => '17:00',
    'carga_diaria_padrao' => '08:00',
    'tolerancia_minutos' => 10,
]);

verificar($cfg5x2_8h['carga_diaria_padrao_minutos'] === 480, '5x2 8h: carga diária de 480 min');
verificar($cfg5x2_8h['carga_semanal_prevista_minutos'] === 2400, '5x2 8h: carga semanal automática de 40h (2400 min)');
verificar($cfg5x2_8h['intervalo_previsto_minutos'] === 60, '5x2 8h: intervalo separado de 60 min');

$diaSexNov = EscalaTrabalho::resolverDia('2026-11-27', $cfg5x2_8h); // sexta-feira
$diaSabNov = EscalaTrabalho::resolverDia('2026-11-28', $cfg5x2_8h); // sábado
verificar($diaSexNov['trabalha_previsto'] === true && $diaSexNov['carga_prevista_minutos'] === 480, '5x2 8h: sexta 27/11/2026 prevê 8h');
verificar($diaSabNov['trabalha_previsto'] === false && $diaSabNov['carga_prevista_minutos'] === 0, '5x2 8h: sábado 28/11/2026 é descanso');
verificar(count($diaSexNov['campos_esperados']) === 4, '5x2 8h: exige 4 marcações');

$ap5x2_8h = ApuradorJornada::apurarDia([
    'data' => '2026-11-27',
    'tipo' => 'normal',
    'entrada' => '08:00',
    'saida_intervalo' => '12:00',
    'retorno_intervalo' => '13:00',
    'saida' => '17:20',
], $diaSexNov, '2026-12-13');

verificar($ap5x2_8h['minutos_permanencia'] === 560, '5x2 8h: permanência 08:00–17:20 = 560 min (9h20)');
verificar($ap5x2_8h['minutos_intervalo'] === 60, '5x2 8h: intervalo realizado = 60 min');
verificar($ap5x2_8h['minutos_trabalhados'] === 500, '5x2 8h: trabalhado líquido = 500 min (8h20)');
verificar($ap5x2_8h['saldo_minutos'] === 20 && $ap5x2_8h['minutos_extras'] === 20 && $ap5x2_8h['minutos_faltantes'] === 0, '5x2 8h: +20 min extras exatos');
verificar($ap5x2_8h['marcacoes_ausentes'] === [] && $ap5x2_8h['situacao_marcacao'] === 'completa', '5x2 8h: 4 marcações fecham o dia sem pendências');

// ---------------------------------------------------------------
// 2. Usuário com jornada 5x2 de 6 horas sem intervalo (2 marcações)
// ---------------------------------------------------------------
$cfg5x2_6h = criarConfigValida([
    'nome_configuracao' => 'Dezembro 6h direto',
    'vigencia_inicio' => '2026-12-01',
    'vigencia_fim' => '2026-12-31',
    'tipo_escala' => '5x2',
    'formato_marcacao' => 'sem_intervalo',
    'entrada_prevista' => '08:00',
    'saida_prevista' => '14:00',
    'carga_diaria_padrao' => '06:00',
    'tolerancia_minutos' => 10,
]);

verificar($cfg5x2_6h['intervalo_previsto_minutos'] === 0, '5x2 6h sem intervalo: intervalo zerado');
verificar($cfg5x2_6h['carga_semanal_prevista_minutos'] === 1800, '5x2 6h sem intervalo: 30h semanais (1800 min)');

$diaQuiDez = EscalaTrabalho::resolverDia('2026-12-03', $cfg5x2_6h); // quinta-feira
verificar($diaQuiDez['campos_esperados'] === ['entrada', 'saida'], '5x2 6h sem intervalo: exige apenas entrada e saída');
verificar(
    ApuradorJornada::proximaBatidaParaDia(['tipo' => 'normal', 'entrada' => '08:00'], $diaQuiDez) === 'saida',
    '5x2 6h sem intervalo: após entrada, próxima batida é saída direta'
);

$ap5x2_6h = ApuradorJornada::apurarDia([
    'data' => '2026-12-03',
    'tipo' => 'normal',
    'entrada' => '08:00',
    'saida' => '14:00',
], $diaQuiDez, '2026-12-13');

verificar($ap5x2_6h['minutos_permanencia'] === 360 && $ap5x2_6h['minutos_intervalo'] === 0, '5x2 6h sem intervalo: não cria desconto de intervalo');
verificar($ap5x2_6h['minutos_trabalhados'] === 360 && $ap5x2_6h['saldo_minutos'] === 0, '5x2 6h sem intervalo: 360 min exatos e saldo 0');
verificar($ap5x2_6h['marcacoes_ausentes'] === [] && $ap5x2_6h['situacao_marcacao'] === 'completa', '5x2 6h sem intervalo: zero pendências de intervalo');
verificar($ap5x2_6h['campos_exibidos'] === ['entrada', 'saida'], '5x2 6h sem intervalo: UI exibe somente 2 campos');

// ---------------------------------------------------------------
// 3. Usuário com jornada 6x1 (distribuição por dia + alternância de folgas)
// ---------------------------------------------------------------
$cfg6x1Dist = criarConfigValida([
    'nome_configuracao' => '6x1 Comercial 44h',
    'vigencia_inicio' => '2026-10-01',
    'vigencia_fim' => '2026-12-15',
    'tipo_escala' => '6x1',
    'modo_6x1' => 'fixa',
    'dias_trabalho' => [1, 2, 3, 4, 5, 6],
    'modo_distribuicao' => 'por_dia',
    'formato_marcacao' => 'com_intervalo',
    'intervalo_previsto' => '01:00',
    'carga_diaria_padrao' => '08:00',
    'cargas_dia' => [1 => '08:00', 2 => '08:00', 3 => '08:00', 4 => '08:00', 5 => '08:00', 6 => '04:00'],
    'sem_intervalo_dia' => [6 => '1'],
    'tolerancia_minutos' => 10,
]);

verificar($cfg6x1Dist['carga_semanal_prevista_minutos'] === 2640, '6x1 distribuída (5×8h + 1×4h): soma semanal exata de 44h (2640 min)');
$sab6x1 = EscalaTrabalho::resolverDia('2026-11-28', $cfg6x1Dist);
$dom6x1 = EscalaTrabalho::resolverDia('2026-11-29', $cfg6x1Dist);
verificar($sab6x1['trabalha_previsto'] === true && $sab6x1['carga_prevista_minutos'] === 240, '6x1 distribuída: sábado prevê 4h (240 min)');
verificar($sab6x1['formato_marcacao'] === 'sem_intervalo' && $sab6x1['campos_esperados'] === ['entrada', 'saida'], '6x1 distribuída: sábado de 4h exige 2 batidas sem intervalo');
verificar($dom6x1['trabalha_previsto'] === false, '6x1 distribuída: domingo é folga');

// 6x1 com alternância de folga entre semanas (Semana 1 folga domingo; Semana 2 folga quarta e trabalha domingo)
$cfg6x1Alt = criarConfigValida([
    'nome_configuracao' => '6x1 Revezamento 7h20',
    'vigencia_inicio' => '2026-11-02', // segunda-feira
    'vigencia_fim' => '2026-12-15',
    'tipo_escala' => '6x1',
    'modo_6x1' => 'alternada',
    'semanas_ciclo' => 2,
    'folga_semana' => [0 => 0, 1 => 3], // Sem 1: domingo; Sem 2: quarta
    'data_referencia_ciclo' => '2026-11-02',
    'formato_marcacao' => 'com_intervalo',
    'intervalo_previsto' => '01:00',
    'carga_diaria_padrao' => '07:20',
]);

verificar($cfg6x1Alt['carga_semanal_prevista_minutos'] === 2640, '6x1 alternada 7h20×6: 44h semanais');
verificar(EscalaTrabalho::resolverDia('2026-11-08', $cfg6x1Alt)['trabalha_escala'] === false, '6x1 alternada Sem 1: domingo 08/11 é folga');
verificar(EscalaTrabalho::resolverDia('2026-11-04', $cfg6x1Alt)['trabalha_escala'] === true, '6x1 alternada Sem 1: quarta 04/11 é trabalho');
verificar(EscalaTrabalho::resolverDia('2026-11-11', $cfg6x1Alt)['trabalha_escala'] === false, '6x1 alternada Sem 2: quarta 11/11 é folga');
verificar(EscalaTrabalho::resolverDia('2026-11-15', $cfg6x1Alt)['trabalha_escala'] === true, '6x1 alternada Sem 2: domingo 15/11 é trabalho');

// ---------------------------------------------------------------
// 4. Usuário com jornada 4x3
// ---------------------------------------------------------------
$cfg4x3 = criarConfigValida([
    'nome_configuracao' => '4x3 Seg a Qui',
    'vigencia_inicio' => '2026-12-01',
    'tipo_escala' => '4x3',
    'dias_trabalho' => [1, 2, 3, 4],
    'formato_marcacao' => 'com_intervalo',
    'intervalo_previsto' => '01:00',
    'carga_diaria_padrao' => '08:00',
    'tolerancia_minutos' => 10,
]);

verificar($cfg4x3['carga_semanal_prevista_minutos'] === 1920, '4x3 8h: soma semanal de 32h (1920 min)');
$qui4x3 = EscalaTrabalho::resolverDia('2026-12-03', $cfg4x3);
$sex4x3 = EscalaTrabalho::resolverDia('2026-12-04', $cfg4x3);
verificar($qui4x3['trabalha_previsto'] === true && $qui4x3['carga_prevista_minutos'] === 480, '4x3: quinta 03/12 prevê 8h');
verificar($sex4x3['trabalha_previsto'] === false && $sex4x3['carga_prevista_minutos'] === 0, '4x3: sexta 04/12 é descanso da escala');
$apExtraSex4x3 = ApuradorJornada::apurarDia([
    'data' => '2026-12-04',
    'tipo' => 'normal',
    'entrada' => '09:00',
    'saida' => '12:00',
], $sex4x3, '2026-12-13');
verificar($apExtraSex4x3['minutos_trabalhados'] === 180 && $apExtraSex4x3['saldo_minutos'] === 180, '4x3: trabalho extra de 3h na sexta de descanso conta 100% como extra');

// ---------------------------------------------------------------
// 5. Usuário com jornada 12x36 (e legislação EC 141 / Decreto 13.173)
// ---------------------------------------------------------------
$cfg12x36 = criarConfigValida([
    'nome_configuracao' => 'Plantão Noturno 12x36',
    'vigencia_inicio' => '2026-11-30',
    'tipo_escala' => '12x36',
    'data_referencia_ciclo' => '2026-11-30',
    'formato_marcacao' => 'sem_intervalo',
    'entrada_prevista' => '19:00',
    'saida_prevista' => '07:00',
    'atravessa_meia_noite' => '1',
    'carga_diaria_padrao' => '12:00',
    'trabalha_feriados' => '1',
    'tolerancia_minutos' => 10,
]);

verificar($cfg12x36['atravessa_meia_noite'] === true, '12x36 noturno: atravessa_meia_noite ativado');
verificar($cfg12x36['carga_semanal_prevista_minutos'] === 2520, '12x36: média semanal calculada de 42h (2520 min)');
verificar(EscalaTrabalho::resolverDia('2026-11-30', $cfg12x36)['trabalha_previsto'] === true, '12x36: dia âncora 30/11 é plantão');
verificar(EscalaTrabalho::resolverDia('2026-12-01', $cfg12x36)['trabalha_previsto'] === false, '12x36: 01/12 é descanso 36h');
verificar(EscalaTrabalho::resolverDia('2026-12-02', $cfg12x36)['trabalha_previsto'] === true, '12x36: 02/12 volta a ser plantão');
verificar(EscalaTrabalho::resolverDia('2026-12-25', $cfg12x36)['trabalha_previsto'] === false, '12x36: 25/12 (25 dias após 30/11, ímpar) é descanso');
verificar(EscalaTrabalho::resolverDia('2026-12-26', $cfg12x36)['trabalha_previsto'] === true, '12x36: 26/12 (26 dias após 30/11, par) é plantão');

$alertas12x36 = LegislacaoTrabalhista::avaliarConformidade($cfg12x36);
$codigos12x36 = array_column($alertas12x36, 'codigo');
verificar(in_array('transicao_ec141_plena_40h', $codigos12x36, true), '12x36: alerta informativo sobre transição de 40h (16/12/2027) e art. 3º do Decreto 13.173/2026');
verificar(LegislacaoTrabalhista::marcoParaData('2026-12-15')['limite_semanal_minutos'] === 2640, 'Legislação até 15/12/2026: teto de 44h');
verificar(LegislacaoTrabalhista::marcoParaData('2026-12-16')['limite_semanal_minutos'] === 2520, 'Legislação em 16/12/2026 (EC 141): teto de 42h e 2 RSR');
verificar(LegislacaoTrabalhista::marcoParaData('2027-12-16')['limite_semanal_minutos'] === 2400, 'Legislação em 16/12/2027 (EC 141): teto de 40h e divisor 200');

// ---------------------------------------------------------------
// 6. Jornada que atravessa a meia-noite (com e sem intervalo + validação)
// ---------------------------------------------------------------
$diaPlantao = EscalaTrabalho::resolverDia('2026-12-02', $cfg12x36);
verificar(
    ApuradorJornada::validarBatidasComEscala(['entrada' => '19:00', 'saida' => '07:00'], true) === null,
    'Meia-noite: aceita 19:00 → 07:00 quando virada é permitida'
);
verificar(
    ApuradorJornada::validarBatidasComEscala(['entrada' => '19:00', 'saida' => '07:00'], false) !== null,
    'Diurno: continua rejeitando 19:00 → 07:00 quando virada não é permitida'
);
verificar(
    ApuradorJornada::validarBatidasComEscala(['entrada' => '19:00', 'saida_intervalo' => '02:00', 'retorno_intervalo' => '01:00', 'saida' => '07:00'], true) !== null,
    'Meia-noite: rejeita dupla virada inconsistente (02:00 → 01:00)'
);

$apPlantao = ApuradorJornada::apurarDia([
    'data' => '2026-12-02',
    'tipo' => 'normal',
    'entrada' => '19:00',
    'saida' => '07:00',
], $diaPlantao, '2026-12-13');
verificar($apPlantao['minutos_trabalhados'] === 720 && $apPlantao['saldo_minutos'] === 0 && $apPlantao['cruzou_meia_noite'] === true, 'Meia-noite sem intervalo: 19:00→07:00 soma 720 min (12h) e saldo 0');

$cfgNoturno4 = criarConfigValida([
    'vigencia_inicio' => '2026-12-01',
    'tipo_escala' => '5x2',
    'formato_marcacao' => 'com_intervalo',
    'intervalo_previsto' => '01:00',
    'entrada_prevista' => '22:00',
    'saida_prevista' => '06:00',
    'atravessa_meia_noite' => '1',
    'carga_diaria_padrao' => '07:00',
]);
$apNoturno4 = ApuradorJornada::apurarDia([
    'data' => '2026-12-02',
    'tipo' => 'normal',
    'entrada' => '22:00',
    'saida_intervalo' => '02:00',
    'retorno_intervalo' => '03:00',
    'saida' => '06:00',
], EscalaTrabalho::resolverDia('2026-12-02', $cfgNoturno4), '2026-12-13');
verificar($apNoturno4['minutos_permanencia'] === 480 && $apNoturno4['minutos_intervalo'] === 60 && $apNoturno4['minutos_trabalhados'] === 420 && $apNoturno4['saldo_minutos'] === 0, 'Meia-noite com intervalo: 22:00→02:00/03:00→06:00 = 420 min trabalhados e 60 min intervalo');

// ---------------------------------------------------------------
// 7. Alteração de jornada no meio de um mês (01–15 vs 16–31)
// ---------------------------------------------------------------
$cfgDezParte1 = criarConfigValida([
    'vigencia_inicio' => '2026-12-01',
    'vigencia_fim' => '2026-12-15',
    'tipo_escala' => '5x2',
    'formato_marcacao' => 'com_intervalo',
    'intervalo_previsto' => '01:00',
    'carga_diaria_padrao' => '08:00',
    'tolerancia_minutos' => 10,
]) + ['id' => 101];

$cfgDezParte2 = criarConfigValida([
    'vigencia_inicio' => '2026-12-16',
    'vigencia_fim' => '2026-12-31',
    'tipo_escala' => '5x2',
    'formato_marcacao' => 'sem_intervalo',
    'carga_diaria_padrao' => '06:00',
    'tolerancia_minutos' => 10,
]) + ['id' => 102];

$resMeioMes = new ResolvedorConfiguracaoJornada([$cfgDezParte1, $cfgDezParte2]);
$d15 = $resMeioMes->resolverDia('2026-12-15'); // terça
$d16 = $resMeioMes->resolverDia('2026-12-16'); // quarta
verificar($d15['carga_prevista_minutos'] === 480 && $d15['formato_marcacao'] === 'com_intervalo', 'Meio do mês: 15/12 usa 8h com intervalo');
verificar($d16['carga_prevista_minutos'] === 360 && $d16['formato_marcacao'] === 'sem_intervalo', 'Meio do mês: 16/12 usa 6h sem intervalo');
verificar(count($resMeioMes->vigenciasNoPeriodo('2026-12-01', '2026-12-31')) === 2, 'Meio do mês: vigenciasNoPeriodo retorna as 2 vigências do mês');

// ---------------------------------------------------------------
// 8 & 9. Configuração futura agendada + consulta histórica após várias mudanças
// (Cenário real: até 30/11/2026 8h c/ int → dez/2026 6h s/ int → jan/2027 8h c/ int)
// ---------------------------------------------------------------
$cfgJan2027 = criarConfigValida([
    'nome_configuracao' => 'Retorno 8h Janeiro 2027',
    'vigencia_inicio' => '2027-01-01',
    'tipo_escala' => '5x2',
    'formato_marcacao' => 'com_intervalo',
    'intervalo_previsto' => '01:00',
    'carga_diaria_padrao' => '08:00',
    'tolerancia_minutos' => 10,
]) + ['id' => 3];

$resHistorico = new ResolvedorConfiguracaoJornada([
    $cfg5x2_8h + ['id' => 1],
    $cfg5x2_6h + ['id' => 2],
    $cfgJan2027,
]);

$vigHoje = $resHistorico->vigenteEm('2026-12-13');
$proxFutura = $resHistorico->proximaAgendada('2026-12-13');
verificar($vigHoje['id'] === 2 && $vigHoje['carga_diaria_padrao_minutos'] === 360, 'Histórico/Futuro: em 13/12/2026 a vigente é a de 6h sem intervalo');
verificar($proxFutura !== null && $proxFutura['id'] === 3 && $proxFutura['vigencia_inicio'] === '2027-01-01', 'Futuro agendado: proximaAgendada identifica retorno em 01/01/2027');

$apNov = ApuradorJornada::apurarDia(
    ['data' => '2026-11-26', 'tipo' => 'normal', 'entrada' => '08:00', 'saida_intervalo' => '12:00', 'retorno_intervalo' => '13:00', 'saida' => '17:00'],
    $resHistorico->resolverDia('2026-11-26'),
    '2026-12-13'
);
$apDez = ApuradorJornada::apurarDia(
    ['data' => '2026-12-10', 'tipo' => 'normal', 'entrada' => '08:00', 'saida' => '14:00'],
    $resHistorico->resolverDia('2026-12-10'),
    '2026-12-13'
);
$apJan = ApuradorJornada::apurarDia(
    ['data' => '2027-01-04', 'tipo' => 'normal', 'entrada' => '08:00', 'saida_intervalo' => '12:00', 'retorno_intervalo' => '13:00', 'saida' => '17:00'],
    $resHistorico->resolverDia('2027-01-04'),
    '2027-01-10'
);

verificar($apNov['minutos_previstos'] === 480 && $apNov['saldo_minutos'] === 0, 'Consulta histórica nov/2026: mantém meta de 8h e saldo 0 após mudanças posteriores');
verificar($apDez['minutos_previstos'] === 360 && $apDez['saldo_minutos'] === 0 && $apDez['minutos_intervalo'] === 0, 'Consulta dez/2026: usa 6h sem intervalo e saldo 0');
verificar($apJan['minutos_previstos'] === 480 && $apJan['saldo_minutos'] === 0, 'Consulta jan/2027: aplica configuração futura agendada de 8h');

// ---------------------------------------------------------------
// 10. Comparação entre registros pessoais e espelho mensal (com mudança no meio do mês)
// ---------------------------------------------------------------
$jornadaPessoal = [
    '2026-12-15' => [
        'data' => '2026-12-15', 'tipo' => 'normal',
        'entrada' => '08:00', 'saida_intervalo' => '12:00', 'retorno_intervalo' => '13:00', 'saida' => '17:30',
    ], // 8h30 trabalhadas (+30m extra sob meta de 8h)
    '2026-12-16' => [
        'data' => '2026-12-16', 'tipo' => 'normal',
        'entrada' => '08:00', 'saida_intervalo' => null, 'retorno_intervalo' => null, 'saida' => '14:00',
    ], // 6h trabalhadas (saldo 0 sob meta de 6h sem intervalo)
];
$espelhoEmpresa = [
    [
        'data' => '2026-12-15', 'tipo' => 'normal',
        'entrada' => '08:00', 'saida_intervalo' => '12:00', 'retorno_intervalo' => '13:00', 'saida' => '17:00',
    ], // empresa registrou 17:00 em vez de 17:30 (-30 min divergência)
    [
        'data' => '2026-12-16', 'tipo' => 'normal',
        'entrada' => '08:00', 'saida_intervalo' => null, 'retorno_intervalo' => null, 'saida' => '14:00',
    ], // igual
];

$comp = ComparadorFolha::compararRegistros('2026-12', $jornadaPessoal, $espelhoEmpresa, $resMeioMes, '2026-12-20');
verificar($comp['totais']['divergentes'] === 1, 'Comparação mensal: identifica exatamente 1 dia divergente (15/12)');
verificar($comp['totais']['total_previsto'] === 840, 'Comparação mensal: previsto combina 480 (15/12) + 360 (16/12) = 840 min');
verificar($comp['totais']['total_jornada'] === 870 && $comp['totais']['total_folha'] === 840, 'Comparação mensal: trabalhado Jornada 870 min vs Folha 840 min');
verificar($comp['totais']['diferenca_total'] === -30 && $comp['totais']['diferenca_saldo'] === -30, 'Comparação mensal: diferença exata de -30 min (empresa deixou de computar 30 min extras)');
verificar($comp['linhas'][1]['status'] === 'igual' && $comp['linhas'][1]['intervalo_jornada'] === 0, 'Comparação mensal: 16/12 igual sob 6h sem intervalo');

// NormalizadorFolha com escala 12x36 noturna aceita turno 19:00→07:00 no sábado
$res12x36 = new ResolvedorConfiguracaoJornada([$cfg12x36 + ['id' => 10]]);
$normNoturno = NormalizadorFolha::normalizar([
    ['data' => '2026-12-06', 'tipo' => 'normal', 'entrada' => '19:00', 'saida' => '07:00'], // domingo de plantão (6 dias após 30/11)
], '2026-12', $res12x36);
verificar(count($normNoturno['dias']) === 1 && $normNoturno['dias'][0]['problemas'] === [], 'NormalizadorFolha: aceita plantão noturno 19:00→07:00 em domingo da 12x36');

// ---------------------------------------------------------------
// 11. Marcações incompletas (saída ausente e intervalo ausente vs pré-assinalado)
// ---------------------------------------------------------------
$apSemSaida = ApuradorJornada::apurarDia([
    'data' => '2026-11-26',
    'tipo' => 'normal',
    'entrada' => '08:00',
], $diaSexNov, '2026-12-13');
verificar($apSemSaida['situacao_marcacao'] === 'incompleta' && $apSemSaida['saldo_minutos'] === null, 'Incompleta (sem saída): fica incompleta com saldo nulo');
verificar($apSemSaida['marcacoes_ausentes'] === ['saida_intervalo', 'retorno_intervalo', 'saida'], 'Incompleta (sem saída): lista as 3 batidas ausentes');

$apSemIntervaloObrigatorio = ApuradorJornada::apurarDia([
    'data' => '2026-11-27',
    'tipo' => 'normal',
    'entrada' => '08:00',
    'saida' => '17:00',
], $diaSexNov, '2026-12-13');
verificar($apSemIntervaloObrigatorio['situacao_marcacao'] === 'incompleta', 'Incompleta (intervalo ausente em jornada com intervalo): marcada como incompleta');
verificar($apSemIntervaloObrigatorio['marcacoes_ausentes'] === ['saida_intervalo', 'retorno_intervalo'], 'Incompleta (intervalo ausente): aponta exatamente saida_intervalo e retorno_intervalo');
verificar($apSemIntervaloObrigatorio['minutos_permanencia'] === 540 && $apSemIntervaloObrigatorio['minutos_trabalhados'] === 0 && $apSemIntervaloObrigatorio['saldo_minutos'] === null, 'Incompleta (intervalo ausente): não transforma 9h de permanência em +1h extra falsa');

$cfgPreAssinalado = criarConfigValida([
    'vigencia_inicio' => '2026-11-01',
    'tipo_escala' => '5x2',
    'formato_marcacao' => 'com_intervalo',
    'intervalo_previsto' => '01:00',
    'intervalo_pre_assinalado' => '1',
    'carga_diaria_padrao' => '08:00',
]);
$apPre = ApuradorJornada::apurarDia([
    'data' => '2026-11-27',
    'tipo' => 'normal',
    'entrada' => '08:00',
    'saida' => '17:00',
], EscalaTrabalho::resolverDia('2026-11-27', $cfgPreAssinalado), '2026-12-13');
verificar($apPre['situacao_marcacao'] === 'completa' && $apPre['minutos_intervalo'] === 60 && $apPre['minutos_trabalhados'] === 480 && $apPre['saldo_minutos'] === 0, 'Intervalo pré-assinalado: desconta 60 min previstos de 9h permanência → 8h trabalhadas e saldo 0');

// ---------------------------------------------------------------
// 12. Conflitos de vigência e alteração retroativa auditada
// ---------------------------------------------------------------
$ativasTeste = [
    $cfg5x2_8h + ['id' => 1],
    $cfg5x2_6h + ['id' => 2],
    $cfgJan2027,
];

$conflitoSobreposicao = ResolvedorConfiguracaoJornada::validarConflitosVigencia($ativasTeste, [
    'vigencia_inicio' => '2026-12-15',
    'vigencia_fim' => '2026-12-20',
]);
verificar($conflitoSobreposicao['valido'] === false && str_contains((string) $conflitoSobreposicao['erro'], 'conflita'), 'Vigência: bloqueia sobreposição com período fechado existente');

$encerramentoAuto = ResolvedorConfiguracaoJornada::validarConflitosVigencia(
    [array_merge($cfg5x2_8h, ['id' => 1, 'vigencia_fim' => null])],
    ['vigencia_inicio' => '2026-12-01', 'vigencia_fim' => null]
);
verificar(
    $encerramentoAuto['valido'] === true && ($encerramentoAuto['encerrar_anterior']['novo_vigencia_fim'] ?? null) === '2026-11-30',
    'Vigência: regra explícita encerra vigência aberta anterior em 30/11/2026 ao criar nova em 01/12/2026'
);

// Escala personalizada (ciclo 5x1: 5 dias de trabalho + 1 dia de descanso = ciclo de 6 dias)
$cfg5x1 = criarConfigValida([
    'nome_configuracao' => 'Personalizada 5x1',
    'vigencia_inicio' => '2026-12-01',
    'tipo_escala' => 'personalizada',
    'data_referencia_ciclo' => '2026-12-01',
    'formato_marcacao' => 'com_intervalo',
    'intervalo_previsto' => '01:00',
    'carga_diaria_padrao' => '07:20',
    'ciclo_personalizado' => [
        ['rotulo' => 'Dia 1', 'trabalha' => '1', 'carga' => '07:20'],
        ['rotulo' => 'Dia 2', 'trabalha' => '1', 'carga' => '07:20'],
        ['rotulo' => 'Dia 3', 'trabalha' => '1', 'carga' => '07:20'],
        ['rotulo' => 'Dia 4', 'trabalha' => '1', 'carga' => '07:20'],
        ['rotulo' => 'Dia 5', 'trabalha' => '1', 'carga' => '07:20'],
        ['rotulo' => 'Folga', 'trabalha' => '', 'carga' => '00:00'],
    ],
]);
verificar(EscalaTrabalho::resolverDia('2026-12-05', $cfg5x1)['trabalha_escala'] === true, 'Personalizada 5x1: 5º dia do ciclo (05/12) é trabalho');
verificar(EscalaTrabalho::resolverDia('2026-12-06', $cfg5x1)['trabalha_escala'] === false, 'Personalizada 5x1: 6º dia do ciclo (06/12) é descanso');
verificar(EscalaTrabalho::resolverDia('2026-12-12', $cfg5x1)['trabalha_escala'] === false, 'Personalizada 5x1: folga desloca para sábado 12/12 no ciclo seguinte');

// ---------------------------------------------------------------
// 13. Regressões BUG-02: isolamento de sem_intervalo_dia na transição sem_intervalo -> com_intervalo
// ---------------------------------------------------------------
$renderizarCheckboxesSemIntervalo = static function (array $configVigente, ?array $configEditando = null): array {
    $_SESSION['_csrf'] = 'csrf_teste_regressao';
    $hoje = '2026-12-13';
    $proximaAgendada = null;
    $todasConfiguracoes = [$configVigente];
    $historicoJornada = [];
    $alertasLegaisVigente = [];
    $marcoLegalHoje = ['titulo' => 'Marco Teste'];
    $postAnterior = null;
    $simulacaoJornada = null;
    $ativasParaJs = [];

    ob_start();
    require __DIR__ . '/../../app/Views/configuracoes/_jornada.php';
    $html = (string) ob_get_clean();

    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
    $xpath = new DOMXPath($dom);
    $marcados = [];
    foreach ($xpath->query('//form[@id="form-jornada"]//input[starts-with(@name, "sem_intervalo_dia")]') as $inp) {
        if ($inp instanceof DOMElement) {
            $marcados[$inp->getAttribute('name')] = $inp->hasAttribute('checked');
        }
    }

    return $marcados;
};

// T2.1: A partir de vigência 5x2 6h sem_intervalo, checkboxes sem_intervalo_dia[0..6] devem iniciar desmarcados
$marcadosAposSemInt = $renderizarCheckboxesSemIntervalo($cfg5x2_6h + ['id' => 10, 'status' => 'ativa']);
$nenhumMarcado = count($marcadosAposSemInt) === 7 && !in_array(true, $marcadosAposSemInt, true);
verificar($nenhumMarcado, 'T2.1: _jornada.php não pré-marca sem_intervalo_dia[0..6] quando vigência anterior era sem_intervalo');

$novaComIntPorDia = criarConfigValida([
    'vigencia_inicio' => '2027-01-01',
    'tipo_escala' => '6x1',
    'modo_6x1' => 'fixa',
    'dias_trabalho' => [1, 2, 3, 4, 5, 6],
    'formato_marcacao' => 'com_intervalo',
    'intervalo_previsto' => '01:00',
    'carga_diaria_padrao' => '08:00',
    'modo_distribuicao' => 'por_dia',
    'cargas_dia' => [1 => '08:00', 2 => '08:00', 3 => '08:00', 4 => '08:00', 5 => '08:00', 6 => '04:00'],
    'sem_intervalo_dia' => [6 => '1'],
]);
$seg2027 = EscalaTrabalho::resolverDia('2027-01-04', $novaComIntPorDia);
$sab2027 = EscalaTrabalho::resolverDia('2027-01-09', $novaComIntPorDia);
verificar(
    $seg2027['formato_marcacao'] === 'com_intervalo' && $seg2027['intervalo_previsto_minutos'] === 60 && count($seg2027['campos_esperados']) === 4,
    'T2.1: nova 6x1 com_intervalo + por_dia resolve segunda-feira com intervalo de 60 min e 4 batidas'
);
verificar(
    $sab2027['formato_marcacao'] === 'sem_intervalo' && $sab2027['intervalo_previsto_minutos'] === 0,
    'T2.1: sábado marcado como exceção permanece sem_intervalo'
);

// T2.2: 6x1 alternada + por_dia permite reverter dia que antes estava sem_intervalo para com_intervalo
$cfg6x1AltAntiga = criarConfigValida([
    'vigencia_inicio' => '2026-11-02',
    'tipo_escala' => '6x1',
    'modo_6x1' => 'alternada',
    'semanas_ciclo' => 2,
    'folga_semana' => [0 => 0, 1 => 3],
    'data_referencia_ciclo' => '2026-11-02',
    'formato_marcacao' => 'sem_intervalo',
    'carga_diaria_padrao' => '06:00',
]);
$cfg6x1AltRevertida = criarConfigValida([
    'vigencia_inicio' => '2027-01-04',
    'tipo_escala' => '6x1',
    'modo_6x1' => 'alternada',
    'semanas_ciclo' => 2,
    'folga_semana' => [0 => 0, 1 => 3],
    'data_referencia_ciclo' => '2027-01-04',
    'formato_marcacao' => 'com_intervalo',
    'intervalo_previsto' => '01:00',
    'carga_diaria_padrao' => '07:20',
    'modo_distribuicao' => 'por_dia',
    'cargas_dia' => [0 => '07:20', 1 => '07:20', 2 => '07:20', 3 => '07:20', 4 => '07:20', 5 => '07:20', 6 => '07:20'],
    'sem_intervalo_dia' => [],
    'detalhes_escala' => $cfg6x1AltAntiga['detalhes_escala'],
]);
$seg6x1Rev = EscalaTrabalho::resolverDia('2027-01-04', $cfg6x1AltRevertida);
verificar(
    $seg6x1Rev['formato_marcacao'] === 'com_intervalo' && $seg6x1Rev['intervalo_previsto_minutos'] === 60,
    'T2.2: 6x1 alternada + por_dia reverte corretamente para com_intervalo quando sem_intervalo_dia está vazio'
);

// T2.3: Editar 6x1 com_intervalo + por_dia preserva apenas sábado marcado e simularPeriodo reflete formato efetivo
$marcadosEdit6x1 = $renderizarCheckboxesSemIntervalo($cfg5x2_8h + ['id' => 1, 'status' => 'ativa'], $cfg6x1Dist + ['id' => 20, 'status' => 'ativa']);
verificar(
    ($marcadosEdit6x1['sem_intervalo_dia[6]'] ?? false) === true
    && ($marcadosEdit6x1['sem_intervalo_dia[1]'] ?? true) === false
    && ($marcadosEdit6x1['sem_intervalo_dia[5]'] ?? true) === false,
    'T2.3: edição de 6x1 com_intervalo + por_dia preserva somente sábado (6) pré-marcado'
);

$cfgTodosSemIntPorDia = criarConfigValida([
    'vigencia_inicio' => '2027-01-01',
    'tipo_escala' => '5x2',
    'formato_marcacao' => 'com_intervalo',
    'intervalo_previsto' => '01:00',
    'carga_diaria_padrao' => '06:00',
    'modo_distribuicao' => 'por_dia',
    'cargas_dia' => [1 => '06:00', 2 => '06:00', 3 => '06:00', 4 => '06:00', 5 => '06:00'],
    'sem_intervalo_dia' => [1 => '1', 2 => '1', 3 => '1', 4 => '1', 5 => '1'],
]);
$simTodosSemInt = EscalaTrabalho::simularPeriodo($cfgTodosSemIntPorDia, '2027-01-01', 14);
$simMisto6x1 = EscalaTrabalho::simularPeriodo($novaComIntPorDia, '2027-01-01', 14);
verificar(
    $simTodosSemInt['campos_exigidos'] === ['entrada', 'saida'],
    'T2.3: simularPeriodo reporta 2 batidas quando todos os dias trabalhados são sem_intervalo'
);
verificar(
    count($simMisto6x1['campos_exigidos']) === 4,
    'T2.3: simularPeriodo reporta 4 batidas quando há dias trabalhados com_intervalo'
);

// Parte B (Integrada com MariaDB no banco isolado jornada_test, revertida via rollBack)
$envPath = __DIR__ . '/../../.env.local';
$exigirBancoTeste = (string) ($_ENV['JORNADA_REQUIRE_TEST_DB'] ?? getenv('JORNADA_REQUIRE_TEST_DB') ?: '') === '1';
if (is_file($envPath)) {
    Env::load($envPath);
}

$bancoTeste = (string) ($_ENV['DB_TEST_DATABASE'] ?? getenv('DB_TEST_DATABASE') ?: '');
$_ENV['DB_DATABASE'] = $bancoTeste !== '' ? $bancoTeste : 'jornada_test';

$pdo = null;
if (is_file($envPath) || $exigirBancoTeste) {
    try {
        $pdo = Database::connection();
    } catch (PDOException $e) {
        if ($exigirBancoTeste) {
            throw $e;
        }
        // Em CI sem MariaDB rodando, a parte pura já validou todos os cenários de domínio.
        echo "info - MariaDB indisponível neste ambiente; executados somente testes puros ({$e->getMessage()})\n";
    }
}

if ($pdo !== null) {
    $bancoConectado = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    if (!str_ends_with($bancoConectado, '_test')) {
        throw new RuntimeException("Segurança de teste violada: conexão ativa em '{$bancoConectado}', esperado banco terminado em '_test'.");
    }
    verificar($bancoConectado === $_ENV['DB_DATABASE'], "DB: conectado exclusivamente ao banco isolado {$bancoConectado}");

    $pdo->beginTransaction();

    try {
        // Cria usuário efêmero apenas dentro da transação (revertido ao final)
        $emailTeste = 'teste.vigencia.' . bin2hex(random_bytes(4)) . '@example.invalid';
        $pdo->prepare(
            'INSERT INTO usuarios (nome, sobrenome, email, senha_hash, carga_diaria_minutos, tolerancia_minutos)
             VALUES (:n, :s, :e, :h, 480, 10)'
        )->execute([
            'n' => 'Teste',
            's' => 'Vigencia',
            'e' => $emailTeste,
            'h' => password_hash('SenhaTeste123!', PASSWORD_DEFAULT),
        ]);
        $uid = (int) $pdo->lastInsertId();
        $repo = new ConfiguracoesJornada($pdo);

        // 1) Configuração inicial (aberta desde 2026-01-01: 8h com intervalo)
        $r1 = $repo->criarOuAgendar($uid, criarConfigValida([
            'nome_configuracao' => 'Inicial 8h',
            'vigencia_inicio' => '2026-01-01',
            'tipo_escala' => '5x2',
            'formato_marcacao' => 'com_intervalo',
            'intervalo_previsto' => '01:00',
            'carga_diaria_padrao' => '08:00',
        ]), '2026-12-13');
        verificar($r1['ok'] === true && !empty($r1['id']), 'DB: cria configuração inicial de 8h');

        // 2) Nova configuração a partir de 01/12/2026 (6h sem intervalo) encerra a anterior em 30/11/2026
        $r2 = $repo->criarOuAgendar($uid, criarConfigValida([
            'nome_configuracao' => 'Dezembro 6h',
            'vigencia_inicio' => '2026-12-01',
            'tipo_escala' => '5x2',
            'formato_marcacao' => 'sem_intervalo',
            'carga_diaria_padrao' => '06:00',
        ]), '2026-12-13', 'Mudança de dezembro para 6h diretas');
        verificar($r2['ok'] === true && ($r2['encerrou_anterior']['novo_vigencia_fim'] ?? null) === '2026-11-30', 'DB: encerra automaticamente a vigência anterior em 30/11/2026');

        // 3) Agendamento futuro para 01/01/2027 (retorno a 8h)
        $r3 = $repo->criarOuAgendar($uid, criarConfigValida([
            'nome_configuracao' => 'Retorno 8h 2027',
            'vigencia_inicio' => '2027-01-01',
            'tipo_escala' => '5x2',
            'formato_marcacao' => 'com_intervalo',
            'intervalo_previsto' => '01:00',
            'carga_diaria_padrao' => '08:00',
        ]), '2026-12-13');
        verificar($r3['ok'] === true, 'DB: agenda mudança futura para 01/01/2027');

        // 4) Alteração retroativa sem motivo deve ser recusada
        $semMotivo = $repo->atualizarExistente($uid, (int) $r1['id'], criarConfigValida([
            'nome_configuracao' => 'Inicial 8h corrigida',
            'vigencia_inicio' => '2026-01-01',
            'vigencia_fim' => '2026-11-30',
            'tipo_escala' => '5x2',
            'formato_marcacao' => 'com_intervalo',
            'intervalo_previsto' => '01:00',
            'carga_diaria_padrao' => '08:00',
            'tolerancia_minutos' => 5,
        ]), '2026-12-13', '');
        verificar($semMotivo['ok'] === false, 'DB: rejeita correção retroativa sem justificativa para auditoria');

        // 5) Alteração retroativa COM motivo é gravada, marcada e auditada
        $comMotivo = $repo->atualizarExistente($uid, (int) $r1['id'], criarConfigValida([
            'nome_configuracao' => 'Inicial 8h corrigida',
            'vigencia_inicio' => '2026-01-01',
            'vigencia_fim' => '2026-11-30',
            'tipo_escala' => '5x2',
            'formato_marcacao' => 'com_intervalo',
            'intervalo_previsto' => '01:00',
            'carga_diaria_padrao' => '08:00',
            'tolerancia_minutos' => 5,
        ]), '2026-12-13', 'Correção da tolerância contratual de novembro');
        verificar($comMotivo['ok'] === true, 'DB: aceita correção retroativa com motivo');

        $corrigida = $repo->buscarPorId($uid, (int) $r1['id']);
        $hist = $repo->listarHistorico($uid, 20);
        $acoesHist = array_column($hist, 'acao');
        verificar($corrigida !== null && $corrigida['corrigida_retroativamente'] === true, 'DB: marca configuracao como corrigida_retroativamente = true');
        verificar(in_array('corrigida_retroativamente', $acoesHist, true) && in_array('encerrada_automaticamente', $acoesHist, true) && in_array('agendada', $acoesHist, true), 'DB: trilha de auditoria preserva criação, encerramento automático, agendamento e correção retroativa');

        // 6) RelatorioMensal com registros reais em nov/2026 e dez/2026 usa cada vigência
        $pdo->prepare(
            'INSERT INTO registros_ponto (usuario_id, data, tipo, entrada, saida_intervalo, retorno_intervalo, saida)
             VALUES (:u, "2026-11-26", "normal", "08:00", "12:00", "13:00", "17:00"),
                    (:u2, "2026-12-03", "normal", "08:00", NULL, NULL, "14:00")'
        )->execute(['u' => $uid, 'u2' => $uid]);

        $relNov = RelatorioMensal::carregar($uid, '2026-11');
        $relDez = RelatorioMensal::carregar($uid, '2026-12');
        verificar($relNov['totalTrabalhado'] === 480 && $relNov['saldoLiquido'] === 0 && $relNov['usaIntervaloNoMes'] === true, 'DB RelatorioMensal nov/2026: apura 8h c/ intervalo e saldo 0');
        verificar($relDez['totalTrabalhado'] === 360 && $relDez['saldoLiquido'] === 0 && $relDez['usaIntervaloNoMes'] === false, 'DB RelatorioMensal dez/2026: apura 6h s/ intervalo e saldo 0');
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        ConfiguracoesJornada::limparCache();
    }

    // 7) T1.2 (Integrado em jornada_test): sincronização offline de saída matinal em plantão noturno aberto (D -> D-1)
    $emailOffline = 'teste.offline.' . bin2hex(random_bytes(4)) . '@example.invalid';
    $pdo->prepare(
        'INSERT INTO usuarios (nome, sobrenome, email, senha_hash, carga_diaria_minutos, tolerancia_minutos)
         VALUES (:n, :s, :e, :h, 720, 10)'
    )->execute([
        'n' => 'Teste',
        's' => 'Offline',
        'e' => $emailOffline,
        'h' => password_hash('SenhaTeste123!', PASSWORD_DEFAULT),
    ]);
    $uidOffline = (int) $pdo->lastInsertId();

    try {
        $usuarioOffline = [
            'id' => $uidOffline,
            'carga_diaria_minutos' => 720,
            'tolerancia_minutos' => 10,
            'criado_em_data' => '2026-12-01',
        ];
        $repoCfgOff = new ConfiguracoesJornada($pdo);
        $repoRegOff = new RegistrosPonto($pdo);

        // Escala 12x36 noturna vigente em 2026-12-13..2026-12-20
        $resOffNoturno = $repoCfgOff->criarOuAgendar($uidOffline, criarConfigValida([
            'nome_configuracao' => 'Plantão 12x36 Noturno',
            'vigencia_inicio' => '2026-12-01',
            'vigencia_fim' => '2026-12-20',
            'tipo_escala' => '12x36',
            'data_referencia_ciclo' => '2026-12-13',
            'formato_marcacao' => 'sem_intervalo',
            'entrada_prevista' => '19:00',
            'saida_prevista' => '07:00',
            'atravessa_meia_noite' => '1',
            'carga_diaria_padrao' => '12:00',
        ]), '2026-12-13', 'Setup teste offline noturno');
        verificar($resOffNoturno['ok'] === true, 'T1.2 DB: cria escala 12x36 noturna em jornada_test');

        // Plantão aberto iniciado em 2026-12-13 às 19:00
        $repoRegOff->salvarDia($uidOffline, '2026-12-13', array_merge(Jornada::REGISTRO_VAZIO, ['entrada' => '19:00']));

        // Saída offline às 07:00 registrada com data=2026-12-14 (D+1) deve fechar o plantão de 2026-12-13 (D)
        $respSaidaMatinal = RegistrarController::aplicarPontoOffline($pdo, $usuarioOffline, '2026-12-14', 'saida', '07:00');
        $reg13 = $repoRegOff->buscarDoDia($uidOffline, '2026-12-13');
        $reg14 = $repoRegOff->buscarDoDia($uidOffline, '2026-12-14');
        verificar(
            $respSaidaMatinal['status_http'] === 200
            && ($respSaidaMatinal['corpo']['data'] ?? null) === '2026-12-13'
            && Jornada::horaCurta($reg13['saida'] ?? null) === '07:00'
            && $reg14 === null,
            'T1.2 DB: saída offline em D+1 às 07:00 fecha plantão noturno de D (2026-12-13) sem criar registro em D+1'
        );

        // Guarda negativa 1: campo=entrada em D+1 (mesmo com plantão noturno aberto em D) grava em D+1, nunca sobrescreve D
        $repoRegOff->salvarDia($uidOffline, '2026-12-15', array_merge(Jornada::REGISTRO_VAZIO, ['entrada' => '19:00']));
        $respEntradaD1 = RegistrarController::aplicarPontoOffline($pdo, $usuarioOffline, '2026-12-16', 'entrada', '07:00');
        $reg15 = $repoRegOff->buscarDoDia($uidOffline, '2026-12-15');
        $reg16 = $repoRegOff->buscarDoDia($uidOffline, '2026-12-16');
        verificar(
            $respEntradaD1['status_http'] === 200
            && ($respEntradaD1['corpo']['data'] ?? null) === '2026-12-16'
            && Jornada::horaCurta($reg15['entrada'] ?? null) === '19:00'
            && empty($reg15['saida'])
            && Jornada::horaCurta($reg16['entrada'] ?? null) === '07:00',
            'T1.2 DB: entrada em D+1 grava em D+1 e não altera plantão aberto em D'
        );

        // Guarda negativa 2: escala diurna (atravessa_meia_noite = false) aberta em D-1 rejeita saída em D com HTTP 422
        $resOffDiurno = $repoCfgOff->criarOuAgendar($uidOffline, criarConfigValida([
            'nome_configuracao' => 'Diurno 5x2',
            'vigencia_inicio' => '2026-12-21',
            'tipo_escala' => '5x2',
            'formato_marcacao' => 'com_intervalo',
            'intervalo_previsto' => '01:00',
            'carga_diaria_padrao' => '08:00',
        ]), '2026-12-13');
        verificar($resOffDiurno['ok'] === true, 'T1.2 DB: cria escala diurna a partir de 21/12/2026');

        $repoRegOff->salvarDia($uidOffline, '2026-12-21', array_merge(Jornada::REGISTRO_VAZIO, ['entrada' => '08:00']));
        $respDiurno = RegistrarController::aplicarPontoOffline($pdo, $usuarioOffline, '2026-12-22', 'saida', '07:00');
        $reg21 = $repoRegOff->buscarDoDia($uidOffline, '2026-12-21');
        verificar(
            $respDiurno['status_http'] === 422 && empty($reg21['saida']),
            'T1.2 DB: escala diurna (sem virada de meia-noite) rejeita saída em D+1 com HTTP 422'
        );
    } finally {
        $pdo->prepare('DELETE FROM usuarios WHERE id = :id')->execute(['id' => $uidOffline]);
        ConfiguracoesJornada::limparCache();
    }
}

echo "\n{$total} verificações, {$falhas} falha(s).\n";
exit($falhas > 0 ? 1 : 0);
