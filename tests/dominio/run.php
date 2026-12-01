<?php

declare(strict_types=1);

use App\Dominio\Feriados;
use App\Dominio\Jornada;
use App\Apresentacao\Ponto;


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

// Datas fixas: 2026-12-04 é sexta-feira; 05 e 06 são fim de semana.
$diaUtil = '2026-12-04';
$sabado = '2026-12-05';

// ---------------------------------------------------------------
// Datas e horários
// ---------------------------------------------------------------
verificar(Jornada::dataValida('2026-12-01'), 'aceita data válida');
verificar(!Jornada::dataValida('2026-02-29'), 'rejeita 29/02 em ano não bissexto');
verificar(Jornada::dataValida('2024-02-29'), 'aceita 29/02 em ano bissexto');
verificar(!Jornada::dataValida('01/12/2026'), 'rejeita data fora do padrão ISO');

verificar(Jornada::mesValido('2026-12'), 'aceita mês válido');
verificar(!Jornada::mesValido('2026-13'), 'rejeita mês 13');
verificar(!Jornada::mesValido('2026-1'), 'rejeita mês sem dois dígitos');

verificar(Jornada::deslocarMes('2026-01', -1) === '2025-12', 'volta um mês cruzando o ano');
verificar(Jornada::deslocarMes('2026-12', 1) === '2027-01', 'avança um mês cruzando o ano');

verificar(Jornada::paraMinutos('08:30') === 510, 'converte 08:30 em minutos');
verificar(Jornada::paraMinutos('23:59') === 1439, 'aceita o último minuto do dia');
verificar(Jornada::paraMinutos('24:00') === null, 'rejeita 24:00');
verificar(Jornada::paraMinutos('8:00') === null, 'rejeita hora sem dois dígitos');
verificar(Jornada::paraMinutos(null) === null, 'trata horário ausente');

verificar(Jornada::horaCurta('08:30:00') === '08:30', 'corta os segundos do horário');
verificar(Jornada::formatarHora(510) === '08:30', 'formata minutos em HH:MM');
verificar(Jornada::formatarMinutos(-75, true) === '-01h 15min', 'formata saldo negativo com sinal');
verificar(Jornada::formatarMinutos(75, true) === '+01h 15min', 'formata saldo positivo com sinal');

verificar(Jornada::ehFimDeSemana($sabado), 'identifica sábado');
verificar(!Jornada::ehFimDeSemana($diaUtil), 'não trata sexta como fim de semana');

// ---------------------------------------------------------------
// Validação de batidas
// ---------------------------------------------------------------
$completo = [
    'entrada' => '08:00',
    'saida_intervalo' => '12:00',
    'retorno_intervalo' => '13:00',
    'saida' => '17:00',
];

verificar(Jornada::validarBatidas($completo) === null, 'aceita jornada completa válida');
verificar(Jornada::validarBatidas(['entrada' => '08:00', 'saida' => '17:00']) === null, 'aceita dia sem intervalo');

$foraDeOrdem = $completo;
$foraDeOrdem['saida'] = '11:00';
$erro = Jornada::validarBatidas($foraDeOrdem);
verificar($erro !== null && str_contains($erro, 'posterior'), 'rejeita batidas fora de ordem');

$semEntrada = ['saida_intervalo' => '12:00'];
$erro = Jornada::validarBatidas($semEntrada);
verificar($erro !== null && str_contains($erro, 'Entrada'), 'exige entrada antes das demais batidas');

$semSaidaIntervalo = ['entrada' => '08:00', 'retorno_intervalo' => '13:00'];
$erro = Jornada::validarBatidas($semSaidaIntervalo);
verificar($erro !== null && str_contains($erro, 'Saída para intervalo'), 'exige saída para intervalo antes do retorno');

$semRetorno = ['entrada' => '08:00', 'saida_intervalo' => '12:00', 'saida' => '17:00'];
$erro = Jornada::validarBatidas($semRetorno);
verificar($erro !== null && str_contains($erro, 'Retorno do intervalo'), 'exige retorno antes da saída final');

$horaInvalida = ['entrada' => '25:00'];
$erro = Jornada::validarBatidas($horaInvalida);
verificar($erro !== null && str_contains($erro, 'Horário inválido'), 'rejeita horário inexistente');

// ---------------------------------------------------------------
// Cálculo de minutos e saldo
// ---------------------------------------------------------------
$registro = ['data' => $diaUtil] + $completo;
verificar(Jornada::calcularMinutos($registro) === 480, 'soma 8h na jornada completa');

verificar(
    Jornada::calcularMinutos(['entrada' => '08:00', 'saida' => '17:00']) === 540,
    'calcula jornada direta sem intervalo'
);
verificar(
    Jornada::calcularMinutos(['entrada' => '08:00', 'saida_intervalo' => '12:00']) === 240,
    'calcula período parcial até a saída para intervalo'
);
verificar(Jornada::calcularMinutos([]) === 0, 'dia vazio não tem minutos');

verificar(Jornada::calcularSaldoDia($registro, 480, 10) === 0, 'saldo zerado com jornada exata');
verificar(Jornada::calcularSaldoDia(['data' => $diaUtil, 'tipo' => 'falta'], 480) === -480, 'falta desconta a jornada');
verificar(Jornada::calcularSaldoDia(['data' => $diaUtil, 'tipo' => 'feriado'], 480) === 0, 'feriado sem batidas não gera saldo');
verificar(Jornada::calcularSaldoDia(['data' => $diaUtil, 'tipo' => 'normal', 'entrada' => '08:00'], 480) === null, 'dia incompleto fica em aberto');

$quase = $registro;
$quase['saida'] = '16:58';
verificar(Jornada::calcularSaldoDia($quase, 480, 10) === 0, 'tolerância absorve diferença pequena');
verificar(Jornada::calcularSaldoDia($quase, 480, 0) === -2, 'sem tolerância o saldo é exato');

$fimDeSemana = ['data' => $sabado] + $completo;
verificar(Jornada::calcularSaldoDia($fimDeSemana, 480, 10) === 480, 'trabalho no fim de semana conta integral');

// ---------------------------------------------------------------
// Estado do dia e comprovação
// ---------------------------------------------------------------
verificar(Jornada::proximaBatida([]) === 'entrada', 'próxima batida começa na entrada');
verificar(Jornada::proximaBatida(['entrada' => '08:00']) === 'saida_intervalo', 'segue para a saída do intervalo');
verificar(Jornada::proximaBatida($completo) === null, 'dia completo não tem próxima batida');

$status = Jornada::statusComprovacao([]);
verificar($status['status'] === 'isento' && $status['rotulo'] === '—', 'dia sem batidas é isento');

$status = Jornada::statusComprovacao(['entrada' => '08:00', 'saida' => '17:00', 'foto_entrada' => 'x.jpg']);
verificar($status['status'] === 'parcial' && $status['rotulo'] === 'Fotos 1/2', 'comprovação parcial conta as fotos');

$status = Jornada::statusComprovacao([
    'entrada' => '08:00',
    'saida' => '17:00',
    'foto_entrada' => 'x.jpg',
    'foto_saida' => 'y.jpg',
]);
verificar($status['status'] === 'comprovado', 'todas as batidas com foto são comprovadas');

// ---------------------------------------------------------------
// Assistente do dia
// ---------------------------------------------------------------
$assistente = Jornada::calcularAssistenteDia(['data' => $diaUtil, 'entrada' => '08:00'], 480, 0);
verificar($assistente['saida_prevista'] === '17:00', 'estima a saída com 1h de intervalo');
verificar(is_string($assistente['nota_intervalo']) && str_contains($assistente['nota_intervalo'], 'estimando'), 'avisa que o intervalo é estimado');

$comIntervalo = ['data' => $diaUtil, 'entrada' => '08:00', 'saida_intervalo' => '12:00', 'retorno_intervalo' => '13:00'];
$assistente = Jornada::calcularAssistenteDia($comIntervalo, 480, 0);
verificar($assistente['saida_prevista'] === '17:00', 'considera o intervalo realizado');
verificar(str_contains((string) $assistente['nota_intervalo'], '60 min'), 'informa o intervalo realizado');

$assistente = Jornada::calcularAssistenteDia(['data' => $sabado, 'entrada' => '08:00'], 480, 0);
verificar($assistente['saida_prevista'] === null, 'não sugere saída no fim de semana');

$assistente = Jornada::calcularAssistenteDia(['data' => $diaUtil, 'tipo' => 'feriado'], 480, 0);
verificar($assistente['saida_prevista'] === null, 'não sugere saída em ocorrência');

// ---------------------------------------------------------------
// Mapa do calendário
// ---------------------------------------------------------------
$json = Ponto::jsonMapaCalendario(['2026-12-01' => 'concluido']);
verificar(str_contains($json, '&quot;2026-12-01&quot;'), 'escapa o JSON do mapa para uso em atributo');

// ---------------------------------------------------------------
// Feriados nacionais
// ---------------------------------------------------------------
verificar(Feriados::ehFeriado('2026-01-01'), 'reconhece feriado fixo');
verificar(Feriados::ehFeriado('2026-04-03'), 'reconhece Sexta-feira Santa');
verificar(Feriados::ehFeriado('2026-02-17'), 'reconhece Carnaval');
verificar(Feriados::ehFeriado('2026-06-04'), 'reconhece Corpus Christi');
verificar(!Feriados::ehFeriado('2026-12-24'), 'não trata véspera de Natal como feriado');
verificar(Feriados::nome('2026-12-25') === 'Natal', 'nomeia o feriado');
verificar(Feriados::ehFeriado('2024-11-20'), 'Consciência Negra vale a partir de 2024');
verificar(!Feriados::ehFeriado('2023-11-20'), 'Consciência Negra não valia em 2023');
verificar(Feriados::ehFeriado('2025-04-18') && Feriados::ehFeriado('2025-03-04'), 'calcula os móveis de 2025');

echo "\n{$total} verificações, {$falhas} falha(s).\n";
exit($falhas === 0 ? 0 : 1);
