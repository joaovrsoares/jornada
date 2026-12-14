<?php
declare(strict_types=1);

use App\Dominio\Jornada;
use App\Apresentacao\Ponto;


$jsonMapaCalendario = Ponto::jsonMapaCalendario($mapaCalendario ?? []);
$mostrarColunasIntervalo = $usaIntervaloNoMes ?? true;
$colspanSemBatidas = $mostrarColunasIntervalo ? 8 : 6;
?>
    <article
        class="overflow-hidden rounded-2xl border border-inverse-line bg-inverse text-white shadow-md"
        id="widget-calendario"
        data-escopo="mes"
        data-rota-base="/jornada/editar"
        data-rota-mes="/jornada"
        data-mes-selecionado="<?= htmlspecialchars($mes) ?>"
        data-hoje="<?= date('Y-m-d') ?>"
        data-registros="<?= $jsonMapaCalendario ?>"
    >
        <div class="flex flex-wrap items-start justify-between gap-3 px-5 py-4 sm:px-6">
            <div>
                <h3 class="text-sm font-bold tracking-tight text-white">Calendário do mês</h3>
                <p class="mt-0.5 text-xs text-faint">Clique em um dia para lançar ou editar. Horários com ✓ abrem o comprovante.</p>
            </div>
            <button
                type="button"
                id="btn-calendario"
                aria-expanded="false"
                aria-controls="painel-calendario"
                class="inline-flex h-9 cursor-pointer items-center gap-2 rounded-xl border border-inverse-line bg-inverse-soft/90 px-3.5 text-xs font-semibold text-inverse-ink transition-colors hover:border-teal-500/60 hover:bg-zinc-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                title="Abrir calendário"
            >
                <?= Ponto::icone('calendario', 'size-4 text-teal-400') ?>
                Abrir calendário
                <?= Ponto::icone('chevron', 'size-4 text-faint transition-transform duration-150', ['id' => 'icone-calendario-seta']) ?>
            </button>
        </div>

        <div class="px-5 pb-4 sm:px-6">
            <?php require __DIR__ . '/../layouts/calendario-painel.php'; ?>
        </div>

        <div class="grid grid-cols-1 divide-y divide-inverse-line border-t border-inverse-line bg-inverse-strong sm:grid-cols-2 sm:divide-x sm:divide-y-0">
            <div class="px-5 py-4 sm:px-6">
                <span class="block text-xs font-medium text-faint">Horas registradas</span>
                <p class="mt-0.5 whitespace-nowrap font-mono text-2xl font-bold tracking-tight text-white tabular-nums">
                    <?= Jornada::formatarMinutos($totalTrabalhadoMes) ?>
                </p>
                <small class="mt-0.5 block text-xs text-muted">
                    <?= count($registros) ?> <?= count($registros) === 1 ? 'dia lançado' : 'dias lançados' ?> em <?= htmlspecialchars(Jornada::formatarMesAno($mes)) ?>
                </small>
            </div>

            <div class="px-5 py-4 sm:px-6">
                <span class="block text-xs font-medium text-faint">Saldo do mês</span>
                <p class="mt-0.5 whitespace-nowrap font-mono text-2xl font-bold tracking-tight tabular-nums <?= $saldoMes > 0 ? 'text-success' : ($saldoMes < 0 ? 'text-danger' : 'text-white') ?>">
                    <?= Jornada::formatarMinutos($saldoMes, true) ?>
                </p>
                <small class="mt-0.5 block text-xs text-muted">Confronto com a jornada diária</small>
            </div>
        </div>
    </article>

    <div class="space-y-3 lg:hidden">
        <?php foreach ($dias as $dia):
            $ts = strtotime($dia['data']);
            $ehHoje = $dia['eh_hoje'];
            $registro = $dia['registro'];
            $ocorrencia = $dia['ocorrencia'];
            $urlEditar = '/jornada/editar?data=' . urlencode($dia['data']);

            if ($ocorrencia !== null): ?>
                <?php /* Ocorrência (folga, férias, atestado, feriado): dia sem horários nem batidas. */ ?>
                <article class="flex items-center justify-between gap-3 rounded-xl border bg-surface px-4 py-2.5 shadow-2xs <?= $ehHoje ? 'border-accent/30' : 'border-line' ?>">
                    <div class="flex min-w-0 flex-wrap items-baseline gap-x-2">
                        <strong class="font-mono text-sm font-bold tabular-nums <?= $ehHoje ? 'text-accent' : 'text-ink' ?>"><?= $dia['dia'] ?></strong>
                        <span class="text-xs text-muted"><?= $dia['dia_semana'] ?></span>
                        <?php if ($ehHoje): ?>
                            <span class="inline-flex items-center rounded-md bg-accent-soft px-1.5 py-0.5 text-xs font-semibold text-accent ring-1 ring-inset ring-accent/20">Hoje</span>
                        <?php endif; ?>
                        <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium <?= Ponto::CLASSES_TIPO[$ocorrencia] ?? Ponto::CLASSES_TIPO['normal'] ?>"<?php if ($dia['feriado'] !== null): ?> title="<?= htmlspecialchars($dia['feriado']) ?>"<?php endif; ?>><?= htmlspecialchars($dia['rotulo_estado']) ?></span>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        <?php if ($registro !== null): ?>
                            <?php $item = $registro; $estilo = 'cartao'; require __DIR__ . '/../layouts/acoes-registro.php'; ?>
                        <?php else: ?>
                            <a
                                href="<?= $urlEditar ?>"
                                class="inline-flex size-9 items-center justify-center rounded-lg border border-line bg-surface text-ink-soft transition-colors hover:border-accent/40 hover:bg-accent-soft hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                                title="Editar dia"
                                aria-label="Editar <?= htmlspecialchars($dia['dia']) ?>"
                            >
                                <?= Ponto::icone('editar') ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php elseif ($registro === null): ?>
            <article class="flex items-center justify-between gap-3 rounded-xl border bg-surface px-4 py-2.5 shadow-2xs <?= $ehHoje ? 'border-accent/30' : 'border-line' ?>">
                <div class="flex min-w-0 flex-wrap items-baseline gap-x-2">
                    <strong class="font-mono text-sm font-bold tabular-nums <?= $ehHoje ? 'text-accent' : 'text-ink' ?>"><?= $dia['dia'] ?></strong>
                    <span class="text-xs text-muted"><?= $dia['dia_semana'] ?></span>
                    <?php if ($ehHoje): ?>
                        <span class="inline-flex items-center rounded-md bg-accent-soft px-1.5 py-0.5 text-xs font-semibold text-accent ring-1 ring-inset ring-accent/20">Hoje</span>
                    <?php endif; ?>
                    <span class="text-xs text-faint"><?= $dia['rotulo_estado'] ?></span>
                </div>
                <a
                    href="<?= $urlEditar ?>"
                    class="inline-flex size-9 shrink-0 items-center justify-center rounded-lg border border-line bg-surface text-ink-soft transition-colors hover:border-accent/40 hover:bg-accent-soft hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                    title="Lançar ponto"
                    aria-label="Lançar ponto de <?= htmlspecialchars($dia['dia']) ?>"
                >
                    <?= Ponto::icone('editar') ?>
                </a>
            </article>
        <?php else:
            $item = $registro;
            $mostrarAcoes = true;
            require __DIR__ . '/../layouts/cartao-dia.php';
        endif; endforeach; ?>
        </div>

        <article class="hidden overflow-hidden rounded-2xl border border-line bg-surface shadow-2xs lg:block">
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <caption class="sr-only">Lançamentos do mês</caption>
                    <thead>
                        <tr class="border-b border-line bg-surface-muted/90 text-xs font-semibold text-ink-soft">
                            <th scope="col" class="px-4 py-3 whitespace-nowrap">Data</th>
                            <th scope="col" class="px-3 py-3 whitespace-nowrap">Tipo</th>
                            <th scope="col" class="px-3 py-3 whitespace-nowrap">Entrada</th>
                            <?php if ($mostrarColunasIntervalo): ?>
                                <th scope="col" class="px-3 py-3 whitespace-nowrap">Saída int.</th>
                                <th scope="col" class="px-3 py-3 whitespace-nowrap">Retorno</th>
                            <?php endif; ?>
                            <th scope="col" class="px-3 py-3 whitespace-nowrap">Saída</th>
                            <th scope="col" class="px-3 py-3 whitespace-nowrap">Total</th>
                            <th scope="col" class="px-3 py-3 whitespace-nowrap">Saldo</th>
                            <th scope="col" class="px-3 py-3 whitespace-nowrap">Comprovante</th>
                            <th scope="col" class="px-3 py-3 whitespace-nowrap">Obs.</th>
                            <th scope="col" class="px-4 py-3 text-right whitespace-nowrap">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <?php foreach ($dias as $dia):
                            $ts = strtotime($dia['data']);
                            $ehHoje = $dia['eh_hoje'];
                            $registro = $dia['registro'];
                            $ocorrencia = $dia['ocorrencia'];

                            if ($ocorrencia !== null):
                                /* Ocorrência: sem horários nem batidas, só o tipo do dia. */
                        ?>
                            <tr class="transition-colors <?= $ehHoje ? 'bg-accent-soft/60 hover:bg-accent-soft/80' : 'hover:bg-surface-muted' ?>">
                                <td class="px-4 py-2.5 font-mono text-xs whitespace-nowrap tabular-nums">
                                    <strong class="font-semibold text-ink"><?= htmlspecialchars($dia['dia']) ?></strong>
                                    <span class="ml-1 font-sans text-xs text-muted"><?= $dia['dia_semana'] ?></span>
                                    <?php if ($ehHoje): ?>
                                        <span class="ml-1 inline-flex items-center rounded-md bg-accent-soft px-1.5 py-0.5 text-xs font-semibold text-accent ring-1 ring-inset ring-accent/20">Hoje</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium <?= Ponto::CLASSES_TIPO[$ocorrencia] ?? Ponto::CLASSES_TIPO['normal'] ?>"<?php if ($dia['feriado'] !== null): ?> title="<?= htmlspecialchars($dia['feriado']) ?>"<?php endif; ?>><?= htmlspecialchars($dia['rotulo_estado']) ?></span>
                                </td>
                                <td colspan="<?= $colspanSemBatidas ?>" class="px-3 py-2.5 text-xs text-faint">Sem batidas</td>
                                <td class="px-4 py-2.5 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1">
                                        <?php if ($registro !== null): ?>
                                            <?php $item = $registro; $estilo = 'tabela'; require __DIR__ . '/../layouts/acoes-registro.php'; ?>
                                        <?php else: ?>
                                            <a
                                                href="/jornada/editar?data=<?= urlencode($dia['data']) ?>"
                                                class="inline-flex size-8 items-center justify-center rounded-lg text-muted transition-colors hover:bg-accent-soft hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                                                title="Editar dia"
                                                aria-label="Editar <?= htmlspecialchars($dia['dia']) ?>"
                                            >
                                                <?= Ponto::icone('editar') ?>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php elseif ($registro === null): ?>
                            <tr class="text-muted <?= $ehHoje ? 'bg-accent-soft/40' : '' ?>">
                                <td class="px-4 py-2.5 font-mono text-xs whitespace-nowrap tabular-nums">
                                    <strong class="font-semibold text-ink-soft"><?= htmlspecialchars($dia['dia']) ?></strong>
                                    <span class="ml-1 font-sans text-xs text-muted"><?= $dia['dia_semana'] ?></span>
                                    <?php if ($ehHoje): ?>
                                        <span class="ml-1 inline-flex items-center rounded-md bg-accent-soft px-1.5 py-0.5 text-xs font-semibold text-accent ring-1 ring-inset ring-accent/20">Hoje</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <span class="inline-flex items-center rounded-md bg-canvas px-2 py-0.5 text-xs font-medium text-ink-soft ring-1 ring-inset ring-line"><?= $dia['rotulo_estado'] ?></span>
                                </td>
                                <td class="px-3 py-2.5 font-mono text-xs text-faint">—</td>
                                <?php if ($mostrarColunasIntervalo): ?>
                                    <td class="px-3 py-2.5 font-mono text-xs text-faint">—</td>
                                    <td class="px-3 py-2.5 font-mono text-xs text-faint">—</td>
                                <?php endif; ?>
                                <td class="px-3 py-2.5 font-mono text-xs text-faint">—</td>
                                <td class="px-3 py-2.5 font-mono text-xs text-faint">—</td>
                                <td class="px-3 py-2.5 font-mono text-xs text-faint">—</td>
                                <td class="px-3 py-2.5 text-xs text-faint">—</td>
                                <td class="px-3 py-2.5 text-xs text-faint">—</td>
                                <td class="px-4 py-2.5 text-right whitespace-nowrap">
                                    <a
                                        href="/jornada/editar?data=<?= urlencode($dia['data']) ?>"
                                        class="inline-flex size-8 items-center justify-center rounded-lg text-muted transition-colors hover:bg-accent-soft hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                                        title="Lançar ponto"
                                        aria-label="Lançar ponto de <?= htmlspecialchars($dia['dia']) ?>"
                                    >
                                        <?= Ponto::icone('editar') ?>
                                    </a>
                                </td>
                            </tr>
                        <?php else:
                            $item = $registro;
                            $diaSem = $dia['dia_semana'];
                        ?>
                            <tr class="transition-colors <?= $ehHoje ? 'bg-accent-soft/60 hover:bg-accent-soft/80' : 'hover:bg-surface-muted' ?>">
                                <td class="px-4 py-2.5 font-mono text-xs whitespace-nowrap tabular-nums">
                                    <strong class="font-semibold text-ink"><?= htmlspecialchars(date('d/m', $ts)) ?></strong>
                                    <span class="ml-1 font-sans text-xs text-muted"><?= $diaSem ?></span>
                                    <?php if ($ehHoje): ?>
                                        <span class="ml-1 inline-flex items-center rounded-md bg-accent-soft px-1.5 py-0.5 text-xs font-semibold text-accent ring-1 ring-inset ring-accent/20">Hoje</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium <?= $item['classe_tipo'] ?>">
                                        <?= htmlspecialchars($item['rotulo_tipo']) ?>
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 font-mono text-xs whitespace-nowrap tabular-nums text-ink-soft"><?= Ponto::renderizarCelulaBatida($item, 'entrada') ?></td>
                                <?php if ($mostrarColunasIntervalo): ?>
                                    <td class="px-3 py-2.5 font-mono text-xs whitespace-nowrap tabular-nums text-ink-soft"><?= Ponto::renderizarCelulaBatida($item, 'saida_intervalo') ?></td>
                                    <td class="px-3 py-2.5 font-mono text-xs whitespace-nowrap tabular-nums text-ink-soft"><?= Ponto::renderizarCelulaBatida($item, 'retorno_intervalo') ?></td>
                                <?php endif; ?>
                                <td class="px-3 py-2.5 font-mono text-xs whitespace-nowrap tabular-nums text-ink-soft"><?= Ponto::renderizarCelulaBatida($item, 'saida') ?></td>
                                <td class="px-3 py-2.5 font-mono text-xs whitespace-nowrap tabular-nums">
                                    <strong class="font-semibold text-ink"><?= Jornada::formatarMinutos($item['minutos_trabalhados']) ?></strong>
                                </td>
                                <td class="px-3 py-2.5 font-mono text-xs whitespace-nowrap tabular-nums">
                                    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold <?= $item['classe_saldo'] ?>">
                                        <?= $item['saldo_minutos'] === null
                                            ? (($item['situacao_marcacao'] ?? '') === 'incompleta' ? 'Incompleto' : 'Aberto')
                                            : Jornada::formatarMinutos($item['saldo_minutos'], true) ?>
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold <?= $item['classe_comprovacao'] ?>">
                                        <?= htmlspecialchars($item['rotulo_comprovacao']) ?>
                                    </span>
                                </td>
                                <td class="max-w-48 truncate px-3 py-2.5 text-xs text-muted" title="<?= htmlspecialchars($item['observacao'] ?? '') ?>">
                                    <?= htmlspecialchars($item['observacao'] ?? '—') ?>
                                </td>
                                <td class="px-4 py-2.5 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1">
                                        <?php $estilo = 'tabela'; require __DIR__ . '/../layouts/acoes-registro.php'; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>
