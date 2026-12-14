<?php
declare(strict_types=1);

use App\Dominio\Jornada;
use App\Apresentacao\Ponto;


$tsHoje = strtotime($hoje);
$diaSemanaHojeNum = (int) date('w', $tsHoje);
$diaSemanaHoje = Jornada::DIAS_SEMANA_COMPLETOS[$diaSemanaHojeNum];
$diaEscalaHoje = $diaEscalaHoje ?? ['trabalha_previsto' => ($diaSemanaHojeNum >= 1 && $diaSemanaHojeNum <= 5), 'rotulo_dia' => 'Dia de trabalho'];
$camposHoje = $camposHoje ?? Jornada::CAMPOS_BATIDA;
$ultimoDiaBlocoHoje = $ultimoDiaBlocoHoje ?? Jornada::ehUltimoDiaUtilDaSemana($hoje);
$ehDiaUtil = !empty($diaEscalaHoje['trabalha_previsto']);
$nomeMesRef = Jornada::formatarMesAno($mesAtual);
$tipoHoje = (string) ($registroHoje['tipo'] ?? 'normal');
$ehDiaNormal = $tipoHoje === 'normal';
$rotuloProxima = $proximaBatida !== null ? Jornada::CAMPOS_BATIDA[$proximaBatida] : null;
$saidaAberta = $ehDiaNormal && $proximaBatida !== null;

if (!$ehDiaNormal) {
    $rotuloStatusHoje = Jornada::ROTULOS_TIPO[$tipoHoje] ?? $tipoHoje;
    $corStatusHoje = match ($tipoHoje) {
        'atestado' => 'bg-info',
        'ferias' => 'bg-indigo',
        'folga' => 'bg-teal-400',
        'feriado' => 'bg-success',
        'falta' => 'bg-red-400',
        default => 'bg-line-strong',
    };
} elseif ($statusHoje['batidas'] === 0) {
    $rotuloStatusHoje = 'Sem batidas';
    $corStatusHoje = 'bg-warning';
} else {
    $rotuloStatusHoje = $statusHoje['rotulo'];
    $corStatusHoje = match ($statusHoje['status']) {
        'comprovado' => 'bg-success',
        'parcial' => 'bg-teal-400',
        'pendente' => 'bg-warning',
        default => 'bg-line-strong',
    };
}

// O card do dia fica sobre fundo escuro: usa a paleta do calendário e do modal.
$classeSaldoMes = $saldoMes > 0
    ? 'text-success'
    : ($saldoMes < 0 ? 'text-danger' : 'text-white');

// Linha de orientação do dia: compensação de débito, saída prevista ou fechamento.
$compensacao = $assistente['compensacao'] ?? null;
$sugestaoRotulo = null;
$sugestaoTitulo = null;
$sugestaoDetalhe = null;

if ($ehDiaNormal && $ehDiaUtil) {
    if ($compensacao !== null) {
        $sugestaoRotulo = 'Sugestão de compensação';
        $sugestaoTitulo = '+' . $compensacao['minutos_por_dia'] . ' min por dia'
            . ($compensacao['saida_com_compensacao'] !== null
                ? ', saída às ' . $compensacao['saida_com_compensacao']
                : '');
        $diasRestantes = (int) $compensacao['dias_uteis_restantes'];
        $sugestaoDetalhe = 'Débito de ' . $compensacao['debito_total']
            . ($diasRestantes > 0
                ? ' · ' . $diasRestantes
                    . ($diasRestantes === 1 ? ' dia útil restante' : ' dias úteis restantes')
                : ' · último dia útil do mês');
    } elseif ($saidaAberta && !empty($assistente['saida_prevista'])) {
        $sugestaoRotulo = 'Saída prevista';
        $sugestaoTitulo = (string) $assistente['saida_prevista'];
        $sugestaoDetalhe = $assistente['nota_intervalo'] !== null
            ? (string) $assistente['nota_intervalo']
            : null;
    } elseif (!empty($registroHoje['saida'])) {
        $sugestaoTitulo = ($registroHoje['situacao_marcacao'] ?? '') === 'incompleta'
            ? 'Dia com marcações de intervalo pendentes.'
            : 'Dia concluído.';

        if ($ultimoDiaBlocoHoje && ($registroHoje['situacao_marcacao'] ?? '') !== 'incompleta') {
            $sugestaoTitulo .= ' Bom descanso!';
        }

        if (isset($registroHoje['saldo_minutos']) && $registroHoje['saldo_minutos'] !== null) {
            $sugestaoDetalhe = 'Saldo do dia: '
                . Jornada::formatarMinutos((int) $registroHoje['saldo_minutos'], true);
        }
    } else {
        $sugestaoTitulo = 'Ainda sem batidas hoje.';
    }
} elseif ($ehDiaNormal && !$ehDiaUtil) {
    $sugestaoTitulo = (string) ($diaEscalaHoje['rotulo_dia'] ?? 'Descanso da escala') . '.';
    $sugestaoDetalhe = 'Nenhuma carga prevista pela sua escala nesta data.';
}
$totalPendencias = count($pendencias['em_aberto']) + count($pendencias['sem_foto']) + count($pendencias['faltas']);

$estadosSemana = [
    'concluido' => ['rotulo' => 'Concluído', 'ponto' => 'bg-success', 'texto' => 'text-ink-soft'],
    'andamento' => ['rotulo' => 'Em aberto', 'ponto' => 'bg-warning', 'texto' => 'text-warning-ink'],
    'ocorrencia' => ['rotulo' => 'Ocorrência', 'ponto' => 'bg-info', 'texto' => 'text-info-ink'],
    'falta' => ['rotulo' => 'Sem lançamento', 'ponto' => 'bg-danger', 'texto' => 'text-danger-ink'],
    'sem_lancamento' => ['rotulo' => 'Sem batidas', 'ponto' => 'bg-warning', 'texto' => 'text-warning-ink'],
    'feriado' => ['rotulo' => 'Feriado', 'ponto' => 'bg-info', 'texto' => 'text-info-ink'],
    'descanso' => ['rotulo' => 'Descanso', 'ponto' => 'bg-line-strong', 'texto' => 'text-faint'],
    'fora_conta' => ['rotulo' => 'Antes do Jornada', 'ponto' => 'bg-line-strong', 'texto' => 'text-faint'],
    'futuro' => ['rotulo' => 'Previsto', 'ponto' => 'bg-line-strong', 'texto' => 'text-faint'],
];

$linhaPendencia = static function (string $data, string $detalhe, string $url): string {
    $ts = strtotime($data);
    $diaSemana = Jornada::DIAS_SEMANA[(int) date('w', $ts)];

    return '<li>'
        . '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" class="flex items-center justify-between gap-3 px-4 py-3 transition-colors hover:bg-surface-muted focus:outline-none focus-visible:bg-surface-muted focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent">'
        . '<span class="flex min-w-0 flex-wrap items-baseline gap-x-2">'
        . '<span class="font-mono text-xs font-semibold text-ink tabular-nums">' . date('d/m', $ts) . '</span>'
        . '<span class="text-xs text-muted">' . $diaSemana . '</span>'
        . '<span class="text-xs text-ink-soft">' . htmlspecialchars($detalhe, ENT_QUOTES, 'UTF-8') . '</span>'
        . '</span>'
        . '<span class="shrink-0 text-xs font-semibold text-accent underline decoration-teal-700/30 underline-offset-2">Corrigir</span>'
        . '</a>'
        . '</li>';
};
?>
<section class="space-y-5">
    <?php if (!empty($erro)): ?>
        <p role="alert" class="rounded-xl border border-danger-line border-l-4 border-l-danger bg-danger-soft px-4 py-3.5 text-sm font-medium text-danger-ink shadow-2xs">
            <?= htmlspecialchars($erro) ?>
        </p>
    <?php endif; ?>

    <article class="overflow-hidden rounded-2xl border border-inverse-line bg-inverse text-white shadow-md">
        <div class="grid grid-cols-1 divide-y bg-inverse-strong sm:grid-cols-2 sm:divide-x sm:divide-y-0">
            <div class="border-inverse-line px-5 py-4 sm:px-6">
                <span class="block text-xs font-medium text-faint">Saldo do mês</span>
                <p class="mt-0.5 font-mono text-2xl font-bold tracking-tight tabular-nums <?= $classeSaldoMes ?>">
                    <?= Jornada::formatarMinutos($saldoMes, true) ?>
                </p>
                <small class="mt-0.5 block text-xs text-muted">Soma dos dias de <?= htmlspecialchars($nomeMesRef) ?></small>
            </div>

            <div class="border-inverse-line px-5 py-4 sm:px-6">
                <span class="block text-xs font-medium text-faint">Horas no mês</span>
                <p class="mt-0.5 font-mono text-2xl font-bold tracking-tight text-white tabular-nums">
                    <?= Jornada::formatarMinutos($minutosMes) ?>
                </p>
                <small class="mt-0.5 block text-xs text-muted">
                    <?= $diasMes ?> <?= $diasMes === 1 ? 'dia contabilizado' : 'dias contabilizados' ?>
                </small>
            </div>
        </div>

        <div class="border-t border-inverse-line px-5 py-4 sm:px-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-baseline gap-x-2">
                    <span class="font-mono text-xs font-medium tracking-wide text-teal-400">HOJE</span>
                    <strong class="font-mono text-lg font-bold text-white tabular-nums"><?= date('d/m/Y', $tsHoje) ?></strong>
                    <span class="text-sm text-faint"><?= $diaSemanaHoje ?></span>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-2 rounded-lg bg-inverse-soft px-2.5 py-1 text-xs font-semibold text-inverse-ink ring-1 ring-inset ring-inverse-line">
                        <span class="size-1.5 rounded-full <?= $corStatusHoje ?>" aria-hidden="true"></span>
                        <?= htmlspecialchars($rotuloStatusHoje) ?>
                    </span>
                    <?php if (!$ehDiaNormal): ?>
                        <a
                            href="/jornada/editar?data=<?= urlencode($hoje) ?>"
                            class="inline-flex h-9 cursor-pointer items-center justify-center rounded-lg border border-inverse-line bg-inverse-soft px-3 text-xs font-semibold text-inverse-ink transition-colors hover:bg-zinc-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                        >
                            Editar este dia
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="mt-3 grid grid-cols-2 gap-2.5 <?= count($camposHoje) === 2 ? 'sm:grid-cols-2' : 'sm:grid-cols-4' ?>">
                <?php foreach ($camposHoje as $campo => $rotulo):
                    $valor = Jornada::horaCurta($registroHoje[$campo] ?? null) ?: null;
                    $ehProxima = $ehDiaNormal && $proximaBatida === $campo;
                ?>
                    <div class="rounded-xl border px-3.5 py-3 <?= $ehProxima ? 'border-teal-500/30 bg-teal-950/60' : 'border-inverse-line bg-inverse-strong' ?>">
                        <span class="text-xs font-medium <?= $ehProxima ? 'text-teal-300' : 'text-faint' ?>"><?= htmlspecialchars($rotulo) ?></span>
                        <p class="mt-1 font-mono text-lg font-bold tabular-nums <?= $valor !== null ? 'text-white' : 'text-ink-soft' ?>">
                            <?= $valor ?? '—' ?>
                        </p>
                        <?php if ($valor !== null): ?>
                            <a
                                href="/jornada/editar?data=<?= urlencode($hoje) ?>"
                                class="mt-1 inline-flex items-center text-xs font-semibold text-teal-300 underline decoration-teal-400/40 underline-offset-2 transition-colors hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                            >
                                Visualizar
                            </a>
                        <?php elseif ($ehProxima): ?>
                            <span class="text-xs font-semibold text-teal-300">próxima</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($sugestaoTitulo !== null || $saidaAberta): ?>
                <div class="mt-3 flex flex-col gap-3 border-t border-inverse-line pt-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <?php if ($sugestaoTitulo !== null): ?>
                            <?php if ($sugestaoRotulo !== null): ?>
                                <span class="block text-xs font-medium text-faint"><?= htmlspecialchars($sugestaoRotulo) ?></span>
                            <?php endif; ?>
                            <p class="mt-0.5 text-sm font-semibold text-white"><?= htmlspecialchars($sugestaoTitulo) ?></p>
                            <?php if ($sugestaoDetalhe !== null): ?>
                                <small class="block text-xs text-muted"><?= htmlspecialchars($sugestaoDetalhe) ?></small>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <?php if ($saidaAberta): ?>
                        <a
                            href="/registrar"
                            class="inline-flex w-full items-center justify-center rounded-lg bg-accent px-3.5 py-2 text-xs font-bold text-on-accent shadow-xs transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 sm:w-auto"
                        >
                            Registrar <?= htmlspecialchars($rotuloProxima) ?>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-5 lg:items-start">
        <div class="space-y-3 lg:col-span-3">
            <header class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold tracking-tight text-ink">Resumo da semana</h2>
                    <small class="text-xs text-muted"><?= $semana['inicio'] ?> – <?= $semana['fim'] ?></small>
                </div>
            </header>

            <article class="overflow-hidden rounded-xl border border-line bg-surface shadow-2xs">
                <ul class="divide-y divide-line">
                    <?php foreach ($semana['dias'] as $dia):
                        $ehHojeSemana = $dia['data'] === $hoje;
                        $registro = $dia['registro'];
                        $tipo = (string) ($registro['tipo'] ?? 'normal');
                        $temBatidas = $registro !== null && (
                            !empty($registro['entrada'])
                            || !empty($registro['saida_intervalo'])
                            || !empty($registro['retorno_intervalo'])
                            || !empty($registro['saida'])
                        );
                        $saldo = $registro['saldo_minutos'] ?? null;
                        $estado = $estadosSemana[$dia['estado']] ?? $estadosSemana['futuro'];
                    ?>
                        <li>
                            <a
                                href="<?= htmlspecialchars($dia['url'], ENT_QUOTES, 'UTF-8') ?>"
                                class="block px-4 py-3 transition-colors hover:bg-surface-muted focus:outline-none focus-visible:bg-surface-muted focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent sm:px-5"
                            >
                                <div class="flex items-center justify-between gap-3">
                                    <span class="flex min-w-0 flex-wrap items-baseline gap-x-2">
                                        <span class="w-8 font-mono text-xs font-semibold tracking-wide text-muted"><?= $dia['dia_semana'] ?></span>
                                        <span class="font-mono text-sm font-semibold tabular-nums <?= $ehHojeSemana ? 'text-accent' : 'text-ink' ?>"><?= $dia['dia'] ?></span>
                                        <?php if ($ehHojeSemana): ?>
                                            <span class="text-xs font-semibold text-accent">Hoje</span>
                                        <?php endif; ?>
                                    </span>

                                    <?php if ($temBatidas): ?>
                                        <span class="inline-flex shrink-0 items-center rounded-md px-2 py-0.5 font-mono text-xs font-semibold tabular-nums <?= Ponto::classeBadgeSaldo($saldo) ?>">
                                            <?= $saldo === null ? 'Em aberto' : Jornada::formatarMinutos($saldo, true) ?>
                                        </span>
                                    <?php elseif ($tipo !== 'normal'): ?>
                                        <span class="inline-flex shrink-0 items-center rounded-md px-2 py-0.5 text-xs font-semibold <?= Ponto::CLASSES_TIPO[$tipo] ?? Ponto::CLASSES_TIPO['normal'] ?>">
                                            <?= htmlspecialchars(Jornada::ROTULOS_TIPO[$tipo] ?? $tipo) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="flex shrink-0 items-center gap-1.5 text-xs <?= $estado['texto'] ?>">
                                            <span class="size-1.5 rounded-full <?= $estado['ponto'] ?>" aria-hidden="true"></span>
                                            <?= htmlspecialchars($estado['rotulo']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <?php if ($temBatidas):
                                    $camposSemanaDia = $dia['campos_exibidos'] ?? array_keys(Ponto::CAMPOS_BATIDA_CURTOS);
                                ?>
                                    <div class="mt-2.5 grid <?= count($camposSemanaDia) === 2 ? 'grid-cols-2' : 'grid-cols-4' ?> divide-x divide-line overflow-hidden rounded-lg border border-line bg-surface-muted">
                                        <?php foreach ($camposSemanaDia as $campo):
                                            $rotuloCurto = Ponto::CAMPOS_BATIDA_CURTOS[$campo] ?? $campo;
                                            $hora = !empty($registro[$campo]) ? substr((string) $registro[$campo], 0, 5) : null;
                                        ?>
                                            <div class="min-w-0 px-2.5 py-1.5">
                                                <span class="block truncate text-xs font-medium text-muted"><?= htmlspecialchars($rotuloCurto) ?></span>
                                                <span class="font-mono text-xs font-semibold tabular-nums <?= $hora !== null ? 'text-ink' : 'text-faint' ?>">
                                                    <?= $hora ?? '—:—' ?>
                                                </span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <a
                    href="/jornada?mes=<?= urlencode($mesAtual) ?>"
                    class="flex items-center justify-between gap-3 border-t border-line px-4 py-3 text-xs font-semibold text-accent transition-colors hover:bg-surface-muted focus:outline-none focus-visible:bg-surface-muted focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent sm:px-5"
                >
                    <span>Abrir Meu mês</span>
                    <span class="font-mono text-xs text-muted"><?= htmlspecialchars($nomeMesRef) ?></span>
                </a>
            </article>
        </div>

        <aside class="space-y-3 lg:col-span-2">
            <header class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold tracking-tight text-ink">Pendências do mês</h2>
                    <small class="text-xs text-muted">
                        <?php if ($totalPendencias > 0): ?>
                            <?= $totalPendencias ?> <?= $totalPendencias === 1 ? 'item para revisar' : 'itens para revisar' ?>
                        <?php else: ?>
                            Nenhum item em <?= htmlspecialchars($nomeMesRef) ?>.
                        <?php endif; ?>
                    </small>
                </div>
            </header>

            <?php if ($totalPendencias === 0): ?>
                <article class="rounded-xl border border-dashed border-emerald-300 bg-success-soft/60 px-5 py-8 text-center">
                    <p class="text-sm font-medium text-success-ink">Tudo em dia por aqui.</p>
                </article>
            <?php else: ?>
                <div class="space-y-3">
                    <?php if (!empty($pendencias['em_aberto'])): ?>
                        <div class="overflow-hidden rounded-xl border border-line bg-surface shadow-2xs">
                            <div class="flex items-center justify-between gap-3 border-b border-line bg-surface-muted px-4 py-2.5">
                                <span class="text-xs font-semibold text-ink-soft">Dias em aberto</span>
                                <span class="inline-flex items-center rounded-md bg-warning-soft px-2 py-0.5 text-xs font-semibold text-warning-ink ring-1 ring-inset ring-warning/20">
                                    <?= count($pendencias['em_aberto']) ?>
                                </span>
                            </div>
                            <ul class="divide-y divide-line">
                                <?php foreach ($pendencias['em_aberto'] as $item):
                                    $detalhe = (string) ($item['detalhe'] ?? ($item['proxima'] !== null
                                        ? 'Próxima: ' . Jornada::CAMPOS_BATIDA[$item['proxima']]
                                        : 'Marcação incompleta'));
                                    $urlPendencia = ($item['proxima'] !== null)
                                        ? '/registrar?data=' . urlencode($item['data'])
                                        : '/jornada/editar?data=' . urlencode($item['data']);
                                    echo $linhaPendencia(
                                        $item['data'],
                                        $detalhe,
                                        $urlPendencia
                                    );
                                endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($pendencias['sem_foto'])): ?>
                        <div class="overflow-hidden rounded-xl border border-line bg-surface shadow-2xs">
                            <div class="flex items-center justify-between gap-3 border-b border-line bg-surface-muted px-4 py-2.5">
                                <span class="text-xs font-semibold text-ink-soft">Dias sem foto</span>
                                <span class="inline-flex items-center rounded-md bg-warning-soft px-2 py-0.5 text-xs font-semibold text-warning-ink ring-1 ring-inset ring-warning/20">
                                    <?= count($pendencias['sem_foto']) ?>
                                </span>
                            </div>
                            <ul class="divide-y divide-line">
                                <?php foreach ($pendencias['sem_foto'] as $item):
                                    echo $linhaPendencia(
                                        $item['data'],
                                        $item['faltando'] . ($item['faltando'] === 1 ? ' foto faltando' : ' fotos faltando'),
                                        '/jornada/editar?data=' . urlencode($item['data'])
                                    );
                                endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($pendencias['faltas'])): ?>
                        <div class="overflow-hidden rounded-xl border border-line bg-surface shadow-2xs">
                            <div class="flex items-center justify-between gap-3 border-b border-line bg-surface-muted px-4 py-2.5">
                                <span class="text-xs font-semibold text-ink-soft">Faltas não lançadas</span>
                                <span class="inline-flex items-center rounded-md bg-danger-soft px-2 py-0.5 text-xs font-semibold text-danger-ink ring-1 ring-inset ring-danger/20">
                                    <?= count($pendencias['faltas']) ?>
                                </span>
                            </div>
                            <ul class="divide-y divide-line">
                                <?php foreach ($pendencias['faltas'] as $data):
                                    echo $linhaPendencia(
                                        $data,
                                        'Dia útil sem lançamento',
                                        '/jornada/editar?data=' . urlencode($data)
                                    );
                                endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        </aside>
    </div>
</section>
