<?php
declare(strict_types=1);

use App\Services\CategoriasAjustes;
use App\Apresentacao\Ponto;

/** @var string|null $categoria */
$categoriaAtual = $categoria ?? null;
$categoriaConteudo = $categoriaAtual ?? CategoriasAjustes::PERFIL;
$categorias = CategoriasAjustes::todas();
?>
<section class="space-y-5">
    <?php if (!empty($erro)): ?>
        <p role="alert" class="rounded-xl border border-danger-line border-l-4 border-l-danger bg-danger-soft px-4 py-3.5 text-sm font-medium text-danger-ink shadow-2xs">
            <?= htmlspecialchars((string) $erro) ?>
        </p>
    <?php endif; ?>

    <?php if (!empty($errosJornada) && is_array($errosJornada)): ?>
        <div role="alert" class="rounded-xl border border-danger-line border-l-4 border-l-danger bg-danger-soft px-4 py-3.5 text-sm text-danger-ink shadow-2xs">
            <strong class="block font-semibold">Revise a configuração de jornada:</strong>
            <ul class="mt-1 list-inside list-disc space-y-0.5 text-xs">
                <?php foreach ($errosJornada as $msgErro): ?>
                    <li><?= htmlspecialchars((string) $msgErro) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!empty($jornada_sucesso)): ?>
        <p role="status" class="rounded-xl border border-success-line border-l-4 border-l-success bg-success-soft px-4 py-3.5 text-sm font-medium text-success-ink shadow-2xs">
            <?= htmlspecialchars((string) $jornada_sucesso) ?>
        </p>
    <?php endif; ?>

    <?php if (!empty($senha_alterada)): ?>
        <p role="status" class="rounded-xl border border-success-line border-l-4 border-l-success bg-success-soft px-4 py-3.5 text-sm font-medium text-success-ink shadow-2xs">
            Senha alterada com sucesso.
        </p>
    <?php endif; ?>

    <?php if (!empty($salvo)): ?>
        <p role="status" class="rounded-xl border border-success-line border-l-4 border-l-success bg-success-soft px-4 py-3.5 text-sm font-medium text-success-ink shadow-2xs">
            Alterações salvas.
        </p>
    <?php endif; ?>

    <?php if (!empty($tema_salvo)): ?>
        <p role="status" class="rounded-xl border border-success-line border-l-4 border-l-success bg-success-soft px-4 py-3.5 text-sm font-medium text-success-ink shadow-2xs">
            Aparência atualizada.
        </p>
    <?php endif; ?>

    <div class="lg:grid lg:grid-cols-[15rem_minmax(0,1fr)] lg:items-start lg:gap-6">
        <aside class="hidden lg:block">
            <div class="app-glass sticky top-24 overflow-hidden rounded-2xl border border-line shadow-2xs">
                <div class="border-b border-line px-5 py-4">
                    <h2 class="text-sm font-bold tracking-tight text-ink">Ajustes</h2>
                    <p class="mt-0.5 text-xs leading-relaxed text-muted">Escolha uma categoria para configurar.</p>
                </div>
                <nav class="space-y-1 p-2" aria-label="Categorias de ajustes">
                    <?php foreach ($categorias as $chave => $item): ?>
                        <a
                            href="/configuracoes?categoria=<?= urlencode($chave) ?>"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-accent <?= $categoriaConteudo === $chave ? 'bg-accent-soft font-semibold text-accent' : 'font-medium text-ink-soft hover:bg-surface-muted hover:text-ink' ?>"
                            <?= $categoriaConteudo === $chave ? 'aria-current="page"' : '' ?>
                        >
                            <?= Ponto::icone($item['icone'], 'size-4 shrink-0') ?>
                            <?= htmlspecialchars($item['rotulo']) ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </div>
        </aside>

        <div class="lg:hidden <?= $categoriaAtual === null ? '' : 'hidden' ?>">
            <div class="rounded-2xl border border-line bg-surface p-5 shadow-2xs sm:p-6">
                <h1 class="text-xl font-bold tracking-tight text-ink">Ajustes</h1>
                <p class="mt-1 text-sm text-muted">Escolha uma categoria para configurar o Jornada.</p>

                <nav class="mt-5 grid gap-3" aria-label="Categorias de ajustes">
                    <?php foreach ($categorias as $chave => $item): ?>
                        <a
                            href="/configuracoes?categoria=<?= urlencode($chave) ?>"
                            class="flex items-center gap-3 rounded-xl border border-line bg-surface p-4 transition-colors hover:border-accent/40 hover:bg-accent-soft/30 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                        >
                            <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-surface-muted text-muted ring-1 ring-inset ring-line">
                                <?= Ponto::icone($item['icone'], 'size-5') ?>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-bold text-ink"><?= htmlspecialchars($item['rotulo']) ?></span>
                                <span class="mt-0.5 block text-xs leading-relaxed text-muted"><?= htmlspecialchars($item['descricao']) ?></span>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </div>
        </div>

        <div class="<?= $categoriaAtual === null ? 'hidden lg:block' : '' ?>">
            <?php if ($categoriaAtual !== null): ?>
                <a href="/configuracoes" class="mb-4 inline-flex items-center gap-1.5 rounded-lg text-sm font-semibold text-accent transition-colors hover:text-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent lg:hidden">
                    <span aria-hidden="true">←</span>
                    Voltar aos ajustes
                </a>
            <?php endif; ?>

            <?php require __DIR__ . '/_' . $categoriaConteudo . '.php'; ?>
        </div>
    </div>
</section>
