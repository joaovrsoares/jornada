<?php
declare(strict_types=1);

/** @var string $conteudo */
/** @var string|null $titulo */
?>
<!DOCTYPE html>
<html lang="pt-br" class="h-full" data-tema="sistema">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= htmlspecialchars($titulo ?? 'Acesso') ?> — Jornada</title>
    <?php require __DIR__ . '/identidade-visual.php'; ?>
    <?php $tema = 'sistema'; require __DIR__ . '/tema-inicial.php'; ?>
    <link rel="stylesheet" href="/assets/css/app.css?v=<?= filemtime(__DIR__ . '/../../../public/assets/css/app.css') ?>">
</head>

<body class="flex min-h-dvh flex-col bg-canvas font-sans text-base leading-normal text-ink antialiased selection:bg-accent-soft selection:text-accent">
    <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col px-4 py-6 sm:px-6 sm:py-8">
        <header class="flex items-center justify-between gap-4">
            <a href="/login" class="group inline-flex items-center gap-2.5 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                <img
                    src="/assets/brand/logo-jornada-mark.svg?v=<?= $versaoBrand ?>"
                    alt=""
                    width="36"
                    height="36"
                    class="size-9 rounded-lg shadow-2xs transition-transform group-hover:scale-[1.02]"
                >
                <div class="flex flex-col">
                    <span class="text-base font-bold leading-none tracking-tight text-ink">Jornada</span>
                    <span class="pwa-tagline mt-0.5 font-mono text-xs font-medium text-muted">ponto &amp; auditoria</span>
                </div>
            </a>

        </header>

        <main class="flex flex-1 items-center justify-center py-8 sm:py-10">
            <?= $conteudo ?>
        </main>

        <footer class="border-t border-line pt-5 text-center text-xs text-muted">
            <p class="m-0 font-mono">Jornada · <?= date('Y') ?></p>
        </footer>
    </div>

    <script src="/assets/js/tema.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/tema.js') ?>"></script>
    <script src="/assets/js/pwa.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/pwa.js') ?>"></script>
    <script src="/assets/js/acessibilidade.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/acessibilidade.js') ?>"></script>
</body>
</html>
