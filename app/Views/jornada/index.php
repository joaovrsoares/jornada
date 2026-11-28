<?php
declare(strict_types=1);

/** @var string $aba */
/** @var string $mes */
?>
<section class="space-y-5">
    <?php if (!empty($ia_sucesso)): ?>
        <p role="status" class="rounded-xl border border-emerald-200 border-l-4 border-l-emerald-600 bg-emerald-50 px-4 py-3.5 text-sm font-medium text-emerald-900 shadow-2xs print:hidden">
            <?= htmlspecialchars((string) $ia_sucesso) ?>
        </p>
    <?php endif; ?>

    <?php if (!empty($excluido)): ?>
        <p role="status" class="rounded-xl border border-emerald-200 border-l-4 border-l-emerald-600 bg-emerald-50 px-4 py-3.5 text-sm font-medium text-emerald-900 shadow-2xs print:hidden">
            <?= htmlspecialchars((string) $excluido) ?>
        </p>
    <?php elseif (!empty($salvo)): ?>
        <p role="status" class="rounded-xl border border-emerald-200 border-l-4 border-l-emerald-600 bg-emerald-50 px-4 py-3.5 text-sm font-medium text-emerald-900 shadow-2xs print:hidden">
            Registro atualizado.
        </p>
    <?php endif; ?>

    <?php require __DIR__ . '/../layouts/cabecalho-mes.php'; ?>

    <?php if ($aba === 'relatorio'): ?>
        <?php require __DIR__ . '/_relatorio.php'; ?>
    <?php else: ?>
        <?php require __DIR__ . '/_calendario.php'; ?>
    <?php endif; ?>
</section>
