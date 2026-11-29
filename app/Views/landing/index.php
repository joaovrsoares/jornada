<?php
declare(strict_types=1);

/** @var array{dia: int, dia_semana: string, mes_ano: string} $exemploPonto */
?>
<section class="landing-grid border-b border-line">
    <div class="mx-auto grid max-w-6xl grid-cols-1 items-center gap-12 px-4 py-14 sm:px-6 sm:py-20 lg:grid-cols-[1.05fr_0.95fr] lg:gap-16 lg:py-24">
        <div class="max-w-xl">
            <p class="font-mono text-xs font-semibold tracking-[0.02em] text-accent">Ponto pessoal</p>
            <h1 class="landing-title mt-5 text-ink">Tenha como provar.</h1>
            <p class="mt-7 max-w-lg text-base leading-relaxed text-ink-soft sm:text-lg">Registre entrada, intervalo, retorno e saída. Anexe a foto do comprovante do seu ponto e, no fim do mês, confira o histórico com o espelho da empresa.</p>
            <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
                <a href="/cadastro" class="inline-flex h-11 items-center justify-center rounded-xl bg-accent px-5 text-sm font-bold text-on-accent transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">Criar minha conta</a>
                <a href="/login" class="inline-flex h-11 items-center justify-center rounded-xl border border-line-strong px-5 text-sm font-semibold text-ink transition-colors hover:border-accent/40 hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">Já tenho conta</a>
            </div>
            <p class="mt-5 text-xs leading-relaxed text-muted">Os dados ficam na sua conta e não são compartilhados com o empregador.</p>
        </div>

        <div class="landing-art" aria-label="Exemplo de um dia registrado no Jornada">
            <div class="landing-timecard">
                <div class="flex items-center justify-between border-b border-white/10 pb-4">
                    <span class="font-mono text-[10px] font-bold tracking-[0.08em] text-teal-300">Jornada</span>
                    <span class="font-mono text-[10px] text-zinc-400"><?= htmlspecialchars($exemploPonto['mes_ano']) ?></span>
                </div>
                <div class="flex items-end justify-between gap-4 pt-6">
                    <div>
                        <p class="font-mono text-[10px] text-zinc-400"><?= htmlspecialchars($exemploPonto['dia_semana']) ?></p>
                        <p class="landing-day mt-1 text-3xl font-bold text-white sm:text-4xl"><?= $exemploPonto['dia'] ?></p>
                    </div>
                    <span class="landing-stamp">confere</span>
                </div>
                <div class="mt-6 divide-y divide-white/10 border-y border-white/10">
                    <div class="landing-punch"><span>Entrada</span><span class="font-mono text-lg font-bold text-white">07:58</span><span class="landing-proof">foto ✓</span></div>
                    <div class="landing-punch"><span>Saída para intervalo</span><span class="font-mono text-lg font-bold text-white">11:49</span><span class="landing-proof">foto ✓</span></div>
                    <div class="landing-punch"><span>Retorno do intervalo</span><span class="font-mono text-lg font-bold text-white">13:31</span><span class="landing-proof">foto ✓</span></div>
                    <div class="landing-punch"><span>Saída</span><span class="font-mono text-lg font-bold text-white">17:44</span><span class="landing-proof">foto ✓</span></div>
                </div>
                <div class="flex items-end justify-between gap-4 pt-5">
                    <div>
                        <p class="font-mono text-[10px] text-zinc-400">saldo do mês</p>
                        <p class="mt-1 font-mono text-xl font-bold text-teal-300">+00h 50min</p>
                    </div>
                    <span class="font-mono text-[10px] text-zinc-500">4 de 4 comprovantes</span>
                </div>
            </div>
        </div>
    </div>
</section>

<section id="como-funciona" class="border-b border-line">
    <div class="mx-auto max-w-6xl px-4 py-14 sm:px-6 sm:py-20">
        <div class="grid gap-5 lg:grid-cols-[0.8fr_1.2fr] lg:gap-16">
            <div>
                <h2 class="max-w-sm text-3xl font-bold tracking-[-0.035em] text-ink sm:text-4xl">O histórico do mês fica pronto para conferir.</h2>
            </div>
        </div>
        <div class="landing-ledger mt-12">
            <div class="landing-ledger-row">
                <span class="landing-ledger-number">01</span>
                <div><h3 class="text-base font-bold text-ink">Registre as batidas</h3><p class="mt-1 text-sm leading-relaxed text-muted">Entrada, intervalo, retorno e saída. Anexe a foto do comprovante quando quiser, não precisa ser na hora.</p></div>
            </div>
            <div class="landing-ledger-row">
                <span class="landing-ledger-number">02</span>
                <div><h3 class="text-base font-bold text-ink">Deixe a IA preencher para você</h3><p class="mt-1 text-sm leading-relaxed text-muted">Anexe qualquer comprovante e a IA preenche o ponto, atestado, férias, declaração de comparecimento etc.</p></div>
            </div>
            <div class="landing-ledger-row">
                <span class="landing-ledger-number">03</span>
                <div><h3 class="text-base font-bold text-ink">Feche com o RH</h3><p class="mt-1 text-sm leading-relaxed text-muted">Compare o seu histórico com o espelho da empresa, baixe a planilha ou imprima o relatório.</p></div>
            </div>
        </div>
    </div>
</section>

<section id="privacidade" class="border-b border-line">
    <div class="mx-auto max-w-6xl gap-10 px-4 py-14 sm:px-6 sm:py-20 lg:grid-cols-[1fr_0.7fr] lg:items-end lg:gap-16">
        <div>
            <h2 class="max-w-xl text-3xl font-bold tracking-[-0.035em] text-ink sm:text-4xl">Os registros ficam na sua conta.</h2>
            <p class="mt-5 text-sm leading-relaxed text-ink-soft">
                O acesso é individual. Seus comprovantes são anexados aos registros e você escolhe o que exportar.<br>
                Todos os documentos que você encaminhar para a IA são descartados imediatamente após revisados.
            </p>
        </div>
    </div>
</section>
