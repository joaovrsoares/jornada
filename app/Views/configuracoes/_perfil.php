    <form method="post" action="/configuracoes" class="overflow-hidden rounded-2xl border border-line bg-surface shadow-2xs">
        <?= \App\Core\Csrf::campo() ?>
        <div class="space-y-5 p-5 sm:p-6">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="nome" class="block text-xs font-semibold text-ink">Nome</label>
                <input
                    type="text"
                    id="nome"
                    name="nome"
                    value="<?= htmlspecialchars($nome) ?>"
                    required
                    maxlength="100"
                    autocomplete="given-name"
                    class="app-input font-medium"
                >
                <small class="mt-1.5 block text-xs text-muted">Aparece no cabeçalho do relatório.</small>
            </div>

            <div>
                <label for="sobrenome" class="block text-xs font-semibold text-ink">Sobrenome</label>
                <input
                    type="text"
                    id="sobrenome"
                    name="sobrenome"
                    value="<?= htmlspecialchars($sobrenome ?? '') ?>"
                    required
                    maxlength="100"
                    autocomplete="family-name"
                    class="app-input font-medium"
                >
                </div>
            </div>

            <div class="sm:max-w-md">
                <label for="carga_horaria" class="block text-xs font-semibold text-ink">Jornada diária contratada (Seg a Sex)</label>
                <input
                    type="time" step="60"
                    id="carga_horaria"
                    name="carga_horaria"
                    value="<?= htmlspecialchars($cargaHoraria) ?>"
                    required
                    class="app-input font-mono font-semibold tabular-nums"
                >
                <small class="mt-1.5 block text-xs text-muted">Horas por dia útil (ex.: 08:00 para 40h/sem ou 08:48 para 44h/sem). Sábados e domingos contam 100% como hora extra.</small>
            </div>

            <div class="sm:max-w-md">
                <label for="tolerancia_minutos" class="block text-xs font-semibold text-ink">Tolerância diária (em minutos)</label>
                <input
                    type="number"
                    id="tolerancia_minutos"
                    name="tolerancia_minutos"
                    min="0"
                    max="60"
                    value="<?= (int) $tolerancia ?>"
                    required
                    class="app-input font-mono font-semibold tabular-nums"
                >
                <small class="mt-1.5 block text-xs text-muted">Variações diárias até esse limite não geram hora extra nem desconto.</small>
            </div>
        </div>

        <div class="flex flex-col gap-3 border-t border-line bg-surface-muted px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <small class="text-xs text-muted">As alterações são aplicadas imediatamente.</small>
            <button
                type="submit"
                class="inline-flex w-full cursor-pointer items-center justify-center rounded-xl bg-accent px-5 py-2.5 text-sm font-bold text-on-accent shadow-xs transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 sm:w-auto"
            >
                Salvar alterações
            </button>
        </div>
    </form>
