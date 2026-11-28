<?php
declare(strict_types=1);

use App\Controllers\RegistrarController;

/** @var string $aba */
/** @var string $mes */
$nomeMes = RegistrarController::formatarMesAno($mes);
$mesCurto = mb_substr($nomeMes, 0, 3) . '/' . substr($mes, 0, 4);
$mesAnterior = RegistrarController::deslocarMes($mes, -1);
$proximoMes = RegistrarController::deslocarMes($mes, 1);
$mesDeHoje = date('Y-m');
$voltar = '/jornada?aba=' . urlencode($aba) . '&mes=' . urlencode($mes);
$linkIa = '/ia/importar?tipo=folha&mes=' . urlencode($mes) . '&voltar=' . urlencode($voltar);
$emRelatorio = $aba === 'relatorio';
$classeAbaBase = 'inline-flex h-10 items-center justify-center rounded-lg px-3.5 text-xs font-semibold transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500';
?>
<article class="overflow-hidden rounded-2xl border border-zinc-800 bg-zinc-900 text-white shadow-md print:hidden">
    <div class="px-5 py-4 sm:px-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-bold tracking-tight text-white">Meu mês</h2>
                    <span class="hidden rounded-md bg-zinc-800 px-2 py-0.5 font-mono text-[11px] font-semibold text-zinc-300 sm:inline-flex"><?= htmlspecialchars($nomeMes) ?></span>
                </div>
                <small class="mt-0.5 block text-xs text-zinc-400">
                    <?= $emRelatorio
                        ? 'Resumo, confronto e exportação do período.'
                        : 'Calendário, lançamentos e edição do período.' ?>
                </small>
            </div>

            <div class="mt-3 flex w-full items-center gap-1.5 sm:mt-0 sm:w-auto">
                <a
                    href="/jornada?aba=<?= urlencode($aba) ?>&mes=<?= urlencode($mesAnterior) ?>"
                    class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl border border-zinc-700/90 bg-zinc-800/90 font-mono text-base font-bold text-zinc-300 transition-colors hover:border-zinc-600 hover:bg-zinc-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                    title="Mês anterior (<?= htmlspecialchars(RegistrarController::formatarMesAno($mesAnterior)) ?>)"
                    aria-label="Mês anterior"
                >
                    ‹
                </a>
                <span class="inline-flex h-10 min-w-0 flex-1 items-center justify-center truncate rounded-xl border border-zinc-700/90 bg-zinc-800/90 px-2 text-sm font-bold text-white">
                    <span class="sm:hidden"><?= htmlspecialchars($mesCurto) ?></span>
                    <span class="hidden sm:inline"><?= htmlspecialchars($nomeMes) ?></span>
                </span>
                <a
                    href="/jornada?aba=<?= urlencode($aba) ?>&mes=<?= urlencode($proximoMes) ?>"
                    class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl border border-zinc-700/90 bg-zinc-800/90 font-mono text-base font-bold text-zinc-300 transition-colors hover:border-zinc-600 hover:bg-zinc-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                    title="Próximo mês (<?= htmlspecialchars(RegistrarController::formatarMesAno($proximoMes)) ?>)"
                    aria-label="Próximo mês"
                >
                    ›
                </a>
                <a
                    href="/jornada?aba=<?= urlencode($aba) ?>&mes=<?= urlencode($mesDeHoje) ?>"
                    class="inline-flex h-10 shrink-0 items-center justify-center rounded-xl border border-teal-500/30 bg-teal-950/60 px-2.5 text-[11px] font-semibold text-teal-300 transition-colors hover:bg-teal-900/70 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                >
                    Mês atual
                </a>
            </div>
        </div>

        <div class="mt-4 flex flex-col gap-3 border-t border-zinc-800 pt-3 sm:flex-row sm:items-center sm:justify-between">
            <nav aria-label="Visões do mês" class="inline-flex self-start rounded-xl bg-zinc-950 p-1 ring-1 ring-inset ring-zinc-800">
                <a
                    href="/jornada?aba=calendario&mes=<?= urlencode($mes) ?>"
                    class="<?= $classeAbaBase ?> <?= !$emRelatorio ? 'bg-white text-zinc-900 shadow-2xs' : 'text-zinc-400 hover:text-white' ?>"
                    <?= !$emRelatorio ? 'aria-current="page"' : '' ?>
                >
                    Calendário
                </a>
                <a
                    href="/jornada?aba=relatorio&mes=<?= urlencode($mes) ?>"
                    class="<?= $classeAbaBase ?> <?= $emRelatorio ? 'bg-white text-zinc-900 shadow-2xs' : 'text-zinc-400 hover:text-white' ?>"
                    <?= $emRelatorio ? 'aria-current="page"' : '' ?>
                >
                    Relatório
                </a>
            </nav>

            <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center">
                <a
                    href="<?= htmlspecialchars($linkIa) ?>"
                    class="<?= $emRelatorio ? '' : 'col-span-2' ?> inline-flex h-10 items-center justify-center gap-1.5 rounded-xl border border-teal-500/30 bg-teal-950/60 px-3.5 text-xs font-semibold text-teal-300 transition-colors hover:bg-teal-900/70 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 sm:col-auto"
                >
                    <?= RegistrarController::icone('camera', 'size-4') ?>
                    Leitura com IA
                </a>

                <?php if ($emRelatorio): ?>
                    <a
                        href="/relatorios/exportar?mes=<?= urlencode($mes) ?>"
                        class="inline-flex h-10 items-center justify-center rounded-xl border border-zinc-700/90 bg-zinc-800/90 px-3.5 text-xs font-semibold text-zinc-200 transition-colors hover:border-zinc-600 hover:bg-zinc-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                    >
                        Baixar planilha
                    </a>
                    <button
                        type="button"
                        onclick="window.print()"
                        class="col-span-2 inline-flex h-10 cursor-pointer items-center justify-center rounded-xl bg-teal-600 px-4 text-xs font-bold text-white shadow-xs transition-colors hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 sm:col-auto"
                    >
                        Imprimir / PDF
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</article>
