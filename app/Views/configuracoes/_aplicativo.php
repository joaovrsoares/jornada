<article id="pwa-instalacao" class="overflow-hidden rounded-2xl border border-line bg-surface shadow-2xs">
    <div class="border-b border-line px-5 py-4 sm:px-6">
        <h2 class="text-sm font-bold tracking-tight text-ink">Aplicativo</h2>
        <p class="mt-0.5 text-xs text-muted">Instale o Jornada no celular ou no computador e abra como um aplicativo.</p>
    </div>

    <div id="pwa-instalado" class="hidden items-start gap-3 p-5 sm:p-6">
        <span class="mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-success-soft text-success-ink ring-1 ring-inset ring-success-line">
            <svg class="size-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd" />
            </svg>
        </span>
        <div>
            <p class="text-sm font-bold text-ink">O aplicativo já está instalado e configurado.</p>
            <p class="mt-0.5 text-xs leading-relaxed text-muted">Você já está usando o Jornada como aplicativo.</p>
        </div>
    </div>

    <div id="pwa-nao-instalado" class="p-5 sm:p-6">
        <div id="pwa-instalacao-conteudo">
            <p id="pwa-descricao" class="text-sm leading-relaxed text-ink-soft"></p>

            <button
                type="button"
                id="pwa-instalar"
                class="mt-4 hidden w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-accent px-4 py-2.5 text-sm font-bold text-on-accent shadow-xs transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
            >
                <svg class="size-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M12 3v12m0 0 4-4m-4 4-4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                Instalar aplicativo
            </button>

            <div id="pwa-tutorial" class="mt-5 hidden rounded-xl border border-line bg-surface-muted p-4 sm:p-5">
                <div class="flex items-start gap-3">
                    <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-surface text-accent ring-1 ring-inset ring-line">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M12 15V3m0 0L8 7m4-4 4 4M5 13v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </span>
                    <div>
                        <strong id="pwa-tutorial-titulo" class="block text-sm font-bold text-ink">Adicionar à Tela de Início</strong>
                        <p id="pwa-tutorial-descricao" class="mt-1 text-xs leading-relaxed text-ink-soft">Toque no ícone de Compartilhar e escolha <strong class="font-semibold text-ink">Adicionar à Tela de Início</strong>.</p>
                    </div>
                </div>
                <ol id="pwa-tutorial-passos" class="mt-4 list-inside list-decimal space-y-1.5 text-xs leading-relaxed text-muted">
                    <li>Abra o menu de compartilhamento do navegador.</li>
                    <li>Escolha “Adicionar à Tela de Início”.</li>
                    <li>Confirme o nome e toque em “Adicionar”.</li>
                </ol>
                <p class="mt-3 text-xs leading-relaxed text-muted">O Jornada abrirá como aplicativo e ficará junto dos seus outros apps.</p>
            </div>

            <div id="pwa-guia" class="mt-5 hidden grid-cols-1 gap-3 sm:grid-cols-3">
                <div class="rounded-xl border border-line bg-surface-muted p-4">
                    <span class="text-xs font-semibold text-ink">Android</span>
                    <p class="mt-1 text-xs leading-relaxed text-ink-soft">Use o botão de instalação ou o menu do navegador.</p>
                </div>
                <div class="rounded-xl border border-line bg-surface-muted p-4">
                    <span class="text-xs font-semibold text-ink">iPhone / iPad</span>
                    <p class="mt-1 text-xs leading-relaxed text-ink-soft">Toque em Compartilhar e depois em <strong class="font-semibold text-ink-soft">Adicionar à Tela de Início</strong>.</p>
                </div>
                <div class="rounded-xl border border-line bg-surface-muted p-4">
                    <span class="text-xs font-semibold text-ink">Computador</span>
                    <p class="mt-1 text-xs leading-relaxed text-ink-soft">Use o ícone de instalação na barra de endereço ou o menu do navegador.</p>
                </div>
            </div>
        </div>
    </div>

    <p id="pwa-status" role="status" aria-live="polite" class="hidden border-t border-line bg-surface-muted px-5 py-3 text-xs font-medium text-accent sm:px-6"></p>
</article>
