<?php
declare(strict_types=1);

use App\Dominio\Jornada;
use App\Apresentacao\Ponto;


$nomeMesRef = Jornada::formatarMesAno($mes);
$mostrarColunasIntervalo = $usaIntervaloNoMes ?? true;
$totalPrevistoMes = (int) ($totalPrevistoMes ?? 0);
$totalIntervalo = (int) ($totalIntervalo ?? 0);
$diasIncompletos = (int) ($diasIncompletos ?? 0);
$vigenciasDoMes = is_array($vigenciasDoMes ?? null) ? $vigenciasDoMes : [];
$colspanFechamento = $mostrarColunasIntervalo ? 6 : 4;
?>
    <article class="overflow-hidden rounded-2xl border border-inverse-line bg-inverse text-white shadow-md print:border-line-strong print:bg-surface print:text-ink print:shadow-none">
        <div class="grid grid-cols-2 gap-px border-t border-inverse-line bg-inverse-soft lg:grid-cols-4 print:border-line-strong print:bg-line">
            <article class="bg-inverse-strong px-4 py-3.5 sm:px-6 sm:py-4 print:bg-surface">
                <span class="block text-xs font-medium text-faint print:text-ink-soft">Total trabalhado</span>
                <p class="mt-0.5 whitespace-nowrap font-mono text-xl font-bold tracking-tight sm:text-2xl text-white tabular-nums print:text-ink">
                    <?= Jornada::formatarMinutos($totalTrabalhado) ?>
                </p>
                <small class="mt-0.5 block text-xs text-muted print:text-ink-soft">
                    Previsto no mês: <?= Jornada::formatarMinutos($totalPrevistoMes) ?>
                    <?php if ($totalIntervalo > 0): ?> · Int.: <?= Jornada::formatarMinutos($totalIntervalo) ?><?php endif; ?>
                </small>
            </article>

            <article class="bg-inverse-strong px-4 py-3.5 sm:px-6 sm:py-4 print:bg-surface">
                <span class="block text-xs font-medium text-faint print:text-ink-soft">Horas extras (+)</span>
                <p class="mt-0.5 whitespace-nowrap font-mono text-xl font-bold tracking-tight sm:text-2xl text-success tabular-nums print:text-success-ink">
                    +<?= Jornada::formatarMinutos($horasExtras) ?>
                </p>
                <small class="mt-0.5 block text-xs text-muted print:text-ink-soft">Créditos acumulados</small>
            </article>

            <article class="bg-inverse-strong px-4 py-3.5 sm:px-6 sm:py-4 print:bg-surface">
                <span class="block text-xs font-medium text-faint print:text-ink-soft">Atrasos e faltas (-)</span>
                <p class="mt-0.5 whitespace-nowrap font-mono text-xl font-bold tracking-tight sm:text-2xl tabular-nums print:text-ink <?= $horasDebito < 0 ? 'text-danger' : 'text-white' ?>">
                    <?= Jornada::formatarMinutos($horasDebito) ?>
                </p>
                <small class="mt-0.5 block text-xs text-muted print:text-ink-soft">Débitos acumulados</small>
            </article>

            <article class="bg-inverse-strong px-4 py-3.5 sm:px-6 sm:py-4 print:bg-surface">
                <span class="block text-xs font-medium text-faint print:text-ink-soft">Saldo líquido</span>
                <p class="mt-0.5 whitespace-nowrap font-mono text-xl font-bold tracking-tight sm:text-2xl tabular-nums print:text-ink <?= $saldoLiquido > 0 ? 'text-success' : ($saldoLiquido < 0 ? 'text-danger' : 'text-white') ?>">
                    <?= Jornada::formatarMinutos($saldoLiquido, true) ?>
                </p>
                <small class="mt-0.5 block text-xs text-muted print:text-ink-soft">Resultado para confronto</small>
            </article>
        </div>

        <div class="grid grid-cols-2 gap-4 border-t border-inverse-line px-5 py-3.5 sm:px-6 lg:grid-cols-4 print:border-line-strong">
            <div>
                <small class="block text-xs font-medium text-muted print:text-ink-soft">Identificação</small>
                <strong class="mt-0.5 block text-sm font-bold text-white print:text-ink"><?= htmlspecialchars($nome) ?></strong>
            </div>
            <div>
                <small class="block text-xs font-medium text-muted print:text-ink-soft">Período de referência</small>
                <strong class="mt-0.5 block text-sm font-bold text-white print:text-ink"><?= htmlspecialchars($nomeMesRef) ?></strong>
            </div>
            <div>
                <small class="block text-xs font-medium text-muted print:text-ink-soft">Jornada vigente no período</small>
                <?php if (count($vigenciasDoMes) > 1): ?>
                    <ul class="mt-0.5 space-y-0.5 text-xs font-semibold text-white print:text-ink">
                        <?php foreach ($vigenciasDoMes as $vMes): ?>
                            <li class="font-mono tabular-nums">
                                <?= htmlspecialchars($vMes['inicio_br']) ?>–<?= htmlspecialchars($vMes['fim_br']) ?>: <?= htmlspecialchars($vMes['resumo']) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php elseif ($vigenciasDoMes !== []): ?>
                    <strong class="mt-0.5 block text-xs font-bold text-white print:text-ink">
                        <?= htmlspecialchars($vigenciasDoMes[0]['resumo']) ?>
                        <?= !empty($vigenciasDoMes[0]['tolerancia']) ? '(±' . (int) $vigenciasDoMes[0]['tolerancia'] . 'm)' : '' ?>
                    </strong>
                <?php else: ?>
                    <strong class="mt-0.5 block font-mono text-sm font-bold text-white tabular-nums print:text-ink">
                        <?= Jornada::formatarMinutos($cargaDiaria) ?>
                        <?= !empty($tolerancia) ? '(±' . (int) $tolerancia . 'm)' : '' ?>
                    </strong>
                <?php endif; ?>
            </div>
            <div>
                <small class="block text-xs font-medium text-muted print:text-ink-soft">Dias registrados</small>
                <strong class="mt-0.5 block font-mono text-sm font-bold text-white tabular-nums print:text-ink">
                    <?= count($registros) ?>
                    <?php if ($diasIncompletos > 0): ?>
                        <span class="font-sans text-xs font-semibold text-amber-300 print:text-warning-ink">
                            (<?= $diasIncompletos ?> incompleto<?= $diasIncompletos === 1 ? '' : 's' ?>)
                        </span>
                    <?php endif; ?>
                    <?php if ($ocorrencias['atestado'] || $ocorrencias['ferias'] || $ocorrencias['folga'] || $ocorrencias['falta']): ?>
                        <span class="font-sans text-xs font-normal text-faint print:text-ink-soft">
                            (<?= $ocorrencias['atestado'] ?> atest., <?= $ocorrencias['ferias'] ?> férias, <?= $ocorrencias['folga'] ?> folga, <?= $ocorrencias['falta'] ?> falta)
                        </span>
                    <?php endif; ?>
                </strong>
            </div>
        </div>
    </article>

    <details
        id="painel-confronto"
        data-trabalhado="<?= (int) $totalTrabalhado ?>"
        data-saldo="<?= (int) $saldoLiquido ?>"
        class="group rounded-2xl border border-line bg-surface shadow-2xs print:hidden"
    >
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-4 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent sm:px-6">
            <div>
                <span class="block text-sm font-bold text-ink">Simulador de confronto com o RH / Empresa</span>
                <span class="mt-0.5 block text-xs text-muted">Abra para comparar os totais da folha da empresa com o seu registro.</span>
            </div>
            <?= Ponto::icone('chevron', 'size-4 shrink-0 text-muted transition-transform duration-150 group-open:rotate-180') ?>
        </summary>

        <div class="space-y-4 border-t border-line px-5 py-5 sm:px-6">
            <small class="block text-xs text-muted">
                Digite os totais impressos na folha da empresa (ex.: <code class="rounded-sm bg-canvas px-1.5 py-0.5 font-mono text-ink">160:00</code>, <code class="rounded-sm bg-canvas px-1.5 py-0.5 font-mono text-ink">+02:15</code> ou <code class="rounded-sm bg-canvas px-1.5 py-0.5 font-mono text-ink">-01:30</code>) para apurar diferenças na hora.
            </small>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <label class="block rounded-xl border border-line bg-surface-muted p-4">
                    <span class="block text-xs font-semibold text-ink-soft">Total trabalhado na folha da empresa (HH:MM)</span>
                    <input
                        type="text"
                        id="empresa-trabalhado"
                        placeholder="Ex.: 162:30"
                        autocomplete="off"
                        class="mt-2 block w-full rounded-xl border border-line-strong bg-surface px-3.5 py-2 font-mono text-sm font-semibold text-ink tabular-nums shadow-2xs transition-colors placeholder:font-normal placeholder:text-faint focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/15"
                    >
                    <span class="mt-2 block min-h-5 font-mono text-xs font-semibold tabular-nums text-muted" id="res-trabalhado" role="status" aria-live="polite"></span>
                </label>

                <label class="block rounded-xl border border-line bg-surface-muted p-4">
                    <span class="block text-xs font-semibold text-ink-soft">Saldo do mês na folha da empresa (±HH:MM)</span>
                    <input
                        type="text"
                        id="empresa-saldo"
                        placeholder="Ex.: +01:45 ou -00:30"
                        autocomplete="off"
                        class="mt-2 block w-full rounded-xl border border-line-strong bg-surface px-3.5 py-2 font-mono text-sm font-semibold text-ink tabular-nums shadow-2xs transition-colors placeholder:font-normal placeholder:text-faint focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/15"
                    >
                    <span class="mt-2 block min-h-5 font-mono text-xs font-semibold tabular-nums text-muted" id="res-saldo" role="status" aria-live="polite"></span>
                </label>
            </div>
        </div>
    </details>

    <?php if (empty($registros)): ?>
        <article class="rounded-2xl border border-dashed border-line-strong bg-surface px-6 py-12 text-center">
            <p class="text-sm text-ink-soft">Nenhum registro encontrado para <?= htmlspecialchars($nomeMesRef) ?>.</p>
        </article>
    <?php else: ?>
        <div class="space-y-3 lg:hidden print:hidden">
            <?php foreach ($registros as $item):
                $ehHoje = false;
                $mostrarAcoes = false;
                require __DIR__ . '/../layouts/cartao-dia.php';
            endforeach; ?>
        </div>

        <article class="hidden overflow-hidden rounded-2xl border border-line bg-surface shadow-2xs lg:block print:block print:border-line-strong print:shadow-none">
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <caption class="sr-only">Relatório do mês</caption>
                    <thead>
                        <tr class="border-b border-line bg-surface-muted/90 text-xs font-semibold text-ink-soft">
                            <th scope="col" class="px-4 py-3 whitespace-nowrap">Data</th>
                            <th scope="col" class="px-3 py-3 whitespace-nowrap">Ocorrência</th>
                            <th scope="col" class="px-3 py-3 whitespace-nowrap">Entrada</th>
                            <?php if ($mostrarColunasIntervalo): ?>
                                <th scope="col" class="px-3 py-3 whitespace-nowrap">Saída int.</th>
                                <th scope="col" class="px-3 py-3 whitespace-nowrap">Retorno</th>
                            <?php endif; ?>
                            <th scope="col" class="px-3 py-3 whitespace-nowrap">Saída</th>
                            <th scope="col" class="px-3 py-3 whitespace-nowrap">Trabalhado</th>
                            <th scope="col" class="px-3 py-3 whitespace-nowrap">Saldo</th>
                            <th scope="col" class="px-3 py-3 whitespace-nowrap">Comprovante</th>
                            <th scope="col" class="px-4 py-3 whitespace-nowrap">Observação</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <?php foreach ($registros as $item):
                            $ts = strtotime($item['data']);
                            $diaSem = Jornada::DIAS_SEMANA[(int) date('w', $ts)];
                        ?>
                            <tr class="transition-colors hover:bg-surface-muted">
                                <td class="px-4 py-2.5 font-mono text-xs whitespace-nowrap tabular-nums">
                                    <strong class="font-semibold text-ink"><?= htmlspecialchars(date('d/m/Y', $ts)) ?></strong>
                                    <span class="ml-1 font-sans text-xs text-muted"><?= $diaSem ?></span>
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
                                    <?php if (!empty($item['minutos_intervalo'])): ?>
                                        <span class="block text-xs text-muted">Int. <?= Jornada::formatarMinutos((int) $item['minutos_intervalo']) ?></span>
                                    <?php endif; ?>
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
                                <td class="max-w-52 truncate px-4 py-2.5 text-xs text-muted" title="<?= htmlspecialchars($item['observacao'] ?? '') ?>">
                                    <?= htmlspecialchars($item['observacao'] ?? '—') ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 border-line bg-surface-muted font-semibold text-ink">
                            <td colspan="<?= $colspanFechamento ?>" class="px-4 py-3 text-xs">
                                <strong>Fechamento do período (<?= count($registros) ?> <?= count($registros) === 1 ? 'dia' : 'dias' ?>)</strong>
                            </td>
                            <td class="px-3 py-3 font-mono text-xs whitespace-nowrap tabular-nums">
                                <strong><?= Jornada::formatarMinutos($totalTrabalhado) ?></strong>
                            </td>
                            <td class="px-3 py-3 font-mono text-xs whitespace-nowrap tabular-nums">
                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold <?= Ponto::classeBadgeSaldo($saldoLiquido) ?>">
                                    <?= Jornada::formatarMinutos($saldoLiquido, true) ?>
                                </span>
                            </td>
                            <td colspan="2" class="px-4 py-3"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </article>
    <?php endif; ?>
