<?php
declare(strict_types=1);

use App\Dominio\ConfiguracaoJornada;
use App\Services\CategoriasAjustes;
?>
<div class="space-y-5">
    <form method="post" action="/configuracoes" class="overflow-hidden rounded-2xl border border-line bg-surface shadow-2xs">
        <?= \App\Core\Csrf::campo() ?>
        <div class="space-y-5 p-5 sm:p-6">
            <div>
                <h2 class="text-base font-bold tracking-tight text-ink">Dados pessoais</h2>
                <p class="mt-0.5 text-xs text-muted">Seu nome aparece no cabeçalho dos relatórios e na leitura de folhas por IA.</p>
            </div>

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
        </div>

        <div class="flex flex-col gap-3 border-t border-line bg-surface-muted px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <small class="text-xs text-muted">As alterações de identificação são aplicadas imediatamente.</small>
            <button
                type="submit"
                class="inline-flex w-full cursor-pointer items-center justify-center rounded-xl bg-accent px-5 py-2.5 text-sm font-bold text-on-accent shadow-xs transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 sm:w-auto"
            >
                Salvar perfil
            </button>
        </div>
    </form>

    <?php if (!empty($configVigente) && is_array($configVigente)): ?>
        <article class="flex flex-col gap-4 rounded-2xl border border-line bg-surface p-5 shadow-2xs sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <div class="space-y-1">
                <span class="block text-xs font-semibold text-muted">Jornada em vigor hoje</span>
                <p class="text-sm font-bold text-ink"><?= htmlspecialchars(ConfiguracaoJornada::descreverResumo($configVigente)) ?></p>
                <p class="text-xs text-muted">Configure escalas, horários, intervalos, agendamentos futuros e histórico de vigências.</p>
            </div>
            <a
                href="<?= htmlspecialchars(CategoriasAjustes::url(CategoriasAjustes::JORNADA)) ?>"
                class="inline-flex shrink-0 items-center justify-center rounded-xl border border-line-strong bg-surface-muted px-4 py-2.5 text-xs font-bold text-ink transition-colors hover:border-accent/40 hover:bg-accent-soft hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
            >
                Gerenciar jornada e escalas →
            </a>
        </article>
    <?php endif; ?>
</div>
