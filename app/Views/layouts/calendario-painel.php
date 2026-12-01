<div
    id="painel-calendario"
    role="region"
    class="mt-4 hidden rounded-2xl border border-inverse-line bg-inverse-strong p-4 text-white shadow-xl"
    aria-label="Calendário"
>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-1.5">
            <button
                type="button"
                id="cal-mes-anterior"
                class="inline-flex size-8 cursor-pointer items-center justify-center rounded-lg border border-inverse-line bg-inverse font-mono text-sm font-bold text-inverse-muted transition-colors hover:border-inverse-line hover:bg-inverse-soft hover:text-white"
                aria-label="Mês anterior"
            >
                ‹
            </button>
            <strong id="cal-titulo" class="min-w-40 text-center text-sm font-bold text-white" aria-live="polite"></strong>
            <button
                type="button"
                id="cal-proximo-mes"
                class="inline-flex size-8 cursor-pointer items-center justify-center rounded-lg border border-inverse-line bg-inverse font-mono text-sm font-bold text-inverse-muted transition-colors hover:border-inverse-line hover:bg-inverse-soft hover:text-white"
                aria-label="Próximo mês"
            >
                ›
            </button>
        </div>

        <button
            type="button"
            id="cal-ir-hoje"
            class="cursor-pointer rounded-lg border border-teal-500/30 bg-teal-950/60 px-2.5 py-1 text-xs font-semibold text-teal-300 transition-colors hover:bg-teal-900/70 hover:text-white"
        >
            Hoje / Mês atual
        </button>
    </div>

    <div id="cal-grade-meses" role="group" aria-label="Meses do ano" class="mb-3.5 grid grid-cols-6 gap-1 border-b border-inverse-line pb-3 sm:grid-cols-12"></div>

    <div class="grid grid-cols-7 gap-1 text-center text-xs font-semibold text-muted">
        <span>Dom</span>
        <span>Seg</span>
        <span>Ter</span>
        <span>Qua</span>
        <span>Qui</span>
        <span>Sex</span>
        <span>Sáb</span>
    </div>

    <div id="cal-grade" role="group" aria-label="Dias do mês" class="mt-1.5 grid grid-cols-7 gap-1"></div>

    <div class="mt-3.5 flex flex-wrap items-center justify-between gap-3 border-t border-inverse-line pt-3 text-xs text-faint">
        <div class="flex flex-wrap items-center gap-3">
            <span class="inline-flex items-center gap-1.5">
                <span class="size-2 rounded-full bg-success"></span>
                <span>Dia completo</span>
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="size-2 rounded-full bg-warning"></span>
                <span>Em aberto</span>
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="size-2 rounded-full bg-info"></span>
                <span>Folga / Feriado / Atest.</span>
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="size-2 rounded-full bg-red-400"></span>
                <span>Falta</span>
            </span>
        </div>
        <span id="cal-dica" class="text-xs text-muted"></span>
    </div>
</div>
