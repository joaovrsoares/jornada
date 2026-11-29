<article class="overflow-hidden rounded-2xl border border-line bg-surface shadow-2xs">
        <div class="border-b border-line px-5 py-4 sm:px-6">
            <h2 class="text-sm font-bold tracking-tight text-ink">Conta e segurança</h2>
            <p class="mt-0.5 text-xs text-muted">
                E-mail de acesso: <strong class="font-semibold text-ink-soft"><?= htmlspecialchars((string) ($email ?? '—')) ?></strong>
            </p>
        </div>

        <form method="post" action="/configuracoes/senha" class="grid grid-cols-1 gap-4 p-5 sm:p-6 lg:grid-cols-3">
            <?= \App\Core\Csrf::campo() ?>

            <div>
                <label for="senha_atual" class="block text-xs font-semibold text-ink">Senha atual</label>
                <input
                    type="password"
                    id="senha_atual"
                    name="senha_atual"
                    autocomplete="current-password"
                    required
                    class="app-input"
                >
            </div>

            <div>
                <label for="nova_senha" class="block text-xs font-semibold text-ink">Nova senha</label>
                <input
                    type="password"
                    id="nova_senha"
                    name="nova_senha"
                    minlength="8"
                    autocomplete="new-password"
                    required
                    class="app-input"
                >
                <small class="mt-1.5 block text-[11px] text-muted">Mínimo de 8 caracteres.</small>
            </div>

            <div>
                <label for="confirmar_nova_senha" class="block text-xs font-semibold text-ink">Confirmar nova senha</label>
                <input
                    type="password"
                    id="confirmar_nova_senha"
                    name="confirmar_nova_senha"
                    minlength="8"
                    autocomplete="new-password"
                    required
                    class="app-input"
                >
            </div>

            <div class="flex items-center justify-end lg:col-span-3">
                <button
                    type="submit"
                    class="inline-flex w-full cursor-pointer items-center justify-center rounded-xl border border-teal-700 bg-surface px-5 py-2.5 text-sm font-bold text-accent shadow-2xs transition-colors hover:bg-accent-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 sm:w-auto"
                >
                    Alterar senha
                </button>
            </div>
        </form>
    </article>
