<?php
declare(strict_types=1);

use App\Core\Csrf;

/** @var string $email */
/** @var string|null $erro */
$email = $email ?? '';
$erro = $erro ?? null;
?>
<section class="w-full max-w-md">
    <div class="mb-5 text-center">
        <h1 class="text-2xl font-bold tracking-tight text-ink sm:text-3xl">Entrar na sua conta</h1>
        <p class="mt-1.5 text-sm text-ink-soft">Seu ponto, seus comprovantes e seus relatórios em um só lugar.</p>
    </div>

    <div class="overflow-hidden rounded-2xl border border-line bg-surface shadow-xs">
        <?php if ($erro !== null): ?>
            <p role="alert" class="border-b border-danger-line border-l-4 border-l-danger bg-danger-soft px-5 py-3.5 text-sm font-medium text-danger-ink">
                <?= htmlspecialchars($erro) ?>
            </p>
        <?php endif; ?>

        <form method="post" action="/login" class="space-y-4 p-5 sm:p-6">
            <?= Csrf::campo() ?>

            <div>
                <label for="email" class="block text-xs font-semibold text-ink">E-mail</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= htmlspecialchars($email) ?>"
                    autocomplete="email"
                    inputmode="email"
                    required
                    autofocus
                    class="app-input"
                    placeholder="voce@exemplo.com"
                >
            </div>

            <div>
                <label for="senha" class="block text-xs font-semibold text-ink">Senha</label>
                <input
                    type="password"
                    id="senha"
                    name="senha"
                    autocomplete="current-password"
                    required
                    class="app-input"
                >
            </div>

            <button
                type="submit"
                class="inline-flex w-full cursor-pointer items-center justify-center rounded-xl bg-accent px-5 py-3 text-sm font-bold text-on-accent shadow-xs transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2"
            >
                Entrar
            </button>
        </form>

        <div class="border-t border-line bg-surface-muted px-5 py-4 text-center text-xs text-ink-soft sm:px-6">
            Ainda não tem conta?
            <a href="/cadastro" class="font-semibold text-accent underline decoration-teal-700/30 underline-offset-2 hover:text-accent">
                Criar conta gratuitamente
            </a>
        </div>
    </div>
</section>
