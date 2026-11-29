<?php
declare(strict_types=1);

use App\Core\Csrf;

/** @var string $nome */
/** @var string $sobrenome */
/** @var string $email */
/** @var array<int, string> $erros */
/** @var array{id: int, nome: string}|null $contaLegada */
/** @var bool $vincularLegado */
$nome = $nome ?? '';
$sobrenome = $sobrenome ?? '';
$email = $email ?? '';
$erros = $erros ?? [];
$contaLegada = $contaLegada ?? null;
$vincularLegado = $vincularLegado ?? false;
?>
<section class="w-full max-w-lg">
    <div class="mb-5 text-center">
        <h1 class="text-2xl font-bold tracking-tight text-ink sm:text-3xl">Criar sua conta</h1>
        <p class="mt-1.5 text-sm text-ink-soft">Um histórico de ponto separado, privado e acessível só para você.</p>
    </div>

    <div class="overflow-hidden rounded-2xl border border-line bg-surface shadow-xs">
        <?php if ($erros !== []): ?>
            <div role="alert" class="border-b border-danger-line border-l-4 border-l-danger bg-danger-soft px-5 py-3.5 text-sm text-danger-ink">
                <strong class="block font-semibold">Não foi possível criar a conta:</strong>
                <ul class="mt-1 list-inside list-disc space-y-0.5">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= htmlspecialchars($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="/cadastro" class="space-y-4 p-5 sm:p-6">
            <?= Csrf::campo() ?>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="nome" class="block text-xs font-semibold text-ink">Nome</label>
                    <input
                        type="text"
                        id="nome"
                        name="nome"
                        value="<?= htmlspecialchars($nome) ?>"
                        maxlength="100"
                        minlength="2"
                        autocomplete="given-name"
                        required
                        autofocus
                        class="app-input"
                        placeholder="João Vitor"
                    >
                </div>

                <div>
                    <label for="sobrenome" class="block text-xs font-semibold text-ink">Sobrenome</label>
                    <input
                        type="text"
                        id="sobrenome"
                        name="sobrenome"
                        value="<?= htmlspecialchars($sobrenome) ?>"
                        maxlength="100"
                        minlength="2"
                        autocomplete="family-name"
                        required
                        class="app-input"
                        placeholder="Soares da Rosa"
                    >
                </div>
            </div>

            <div>
                <label for="email" class="block text-xs font-semibold text-ink">E-mail</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= htmlspecialchars($email) ?>"
                    maxlength="150"
                    autocomplete="email"
                    inputmode="email"
                    required
                    class="app-input"
                    placeholder="voce@exemplo.com"
                >
                <small class="mt-1.5 block text-[11px] text-muted">Será o seu login. Não compartilhamos seu e-mail.</small>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="senha" class="block text-xs font-semibold text-ink">Senha</label>
                    <input
                        type="password"
                        id="senha"
                        name="senha"
                        minlength="8"
                        autocomplete="new-password"
                        required
                        class="app-input"
                    >
                    <small class="mt-1.5 block text-[11px] text-muted">Mínimo de 8 caracteres.</small>
                </div>

                <div>
                    <label for="confirmar_senha" class="block text-xs font-semibold text-ink">Confirmar senha</label>
                    <input
                        type="password"
                        id="confirmar_senha"
                        name="confirmar_senha"
                        minlength="8"
                        autocomplete="new-password"
                        required
                        class="app-input"
                    >
                </div>
            </div>

            <?php if ($contaLegada !== null): ?>
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-warning-line bg-warning-soft/70 p-3.5">
                    <input
                        type="checkbox"
                        name="vincular_legado"
                        value="1"
                        <?= $vincularLegado ? 'checked' : '' ?>
                        class="mt-0.5 size-4 shrink-0 cursor-pointer rounded border-line-strong text-accent focus:ring-accent"
                    >
                    <span class="text-xs leading-relaxed text-warning-ink">
                        <strong class="block font-semibold">Vincular o histórico de ponto existente</strong>
                        Encontramos uma conta antiga (“<?= htmlspecialchars($contaLegada['nome']) ?>”) sem login.
                        Marque para trazer os registros e comprovantes dela para esta nova conta.
                    </span>
                </label>
            <?php endif; ?>

            <button
                type="submit"
                class="inline-flex w-full cursor-pointer items-center justify-center rounded-xl bg-accent px-5 py-3 text-sm font-bold text-on-accent shadow-xs transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2"
            >
                Criar conta e entrar
            </button>
        </form>

        <div class="border-t border-line bg-surface-muted px-5 py-4 text-center text-xs text-ink-soft sm:px-6">
            Já tem uma conta?
            <a href="/login" class="font-semibold text-accent underline decoration-teal-700/30 underline-offset-2 hover:text-accent">
                Entrar
            </a>
        </div>
    </div>
</section>
