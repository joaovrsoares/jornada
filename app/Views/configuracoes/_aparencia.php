<article class="app-card overflow-hidden rounded-2xl border">
        <div class="border-b border-line px-5 py-4 sm:px-6">
            <h2 class="text-sm font-bold tracking-tight text-ink">Aparência</h2>
            <p class="mt-0.5 text-xs text-muted">Escolha como o Jornada deve aparecer. A opção “De acordo com o sistema” acompanha o tema do dispositivo.</p>
        </div>

        <form method="post" action="/configuracoes/tema" data-tema-form>
            <?= \App\Core\Csrf::campo() ?>
            <fieldset class="p-5 sm:p-6">
                <legend class="sr-only">Tema da interface</legend>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <?php
                    $opcoesTema = [
                        'claro' => ['Claro', 'Fundo claro e texto escuro', 'sol'],
                        'escuro' => ['Escuro', 'Fundo escuro e texto claro', 'lua'],
                        'sistema' => ['De acordo com o sistema', 'Acompanha o tema do dispositivo', 'monitor'],
                    ];
                    foreach ($opcoesTema as $valorTema => [$rotuloTema, $descricaoTema, $iconeTema]):
                    ?>
                        <label class="group relative flex cursor-pointer items-start gap-3 rounded-xl border border-line-strong bg-surface p-4 transition-colors hover:border-accent/50 has-[:checked]:border-accent has-[:checked]:bg-accent-soft has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent/40">
                            <input type="radio" name="tema" value="<?= $valorTema ?>" class="sr-only" data-tema-opcao <?= $tema === $valorTema ? 'checked' : '' ?>>
                            <span class="mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-lg bg-surface-muted text-muted ring-1 ring-inset ring-line group-has-[:checked]:bg-accent group-has-[:checked]:text-on-accent group-has-[:checked]:ring-accent">
                                <?php if ($iconeTema === 'sol'): ?>
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="4" stroke="currentColor" stroke-width="2"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                                <?php elseif ($iconeTema === 'lua'): ?>
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20.5 14.5A8.5 8.5 0 0 1 9.5 3.5a8.5 8.5 0 1 0 11 11Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
                                <?php else: ?>
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3" y="4" width="18" height="13" rx="2" stroke="currentColor" stroke-width="2"/><path d="M8 21h8M12 17v4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                                <?php endif; ?>
                            </span>
                            <span class="min-w-0">
                                <span class="block text-sm font-bold text-ink"><?= $rotuloTema ?></span>
                                <span class="mt-0.5 block text-xs leading-relaxed text-muted"><?= $descricaoTema ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>


                <noscript>
                    <div class="mt-4 flex justify-end">
                        <button type="submit" class="inline-flex w-full cursor-pointer items-center justify-center rounded-xl bg-accent px-4 py-2.5 text-sm font-bold text-on-accent shadow-xs transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 sm:w-auto">
                            Salvar aparência
                        </button>
                    </div>
                </noscript>
            </fieldset>
        </form>
    </article>
