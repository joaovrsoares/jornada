<?php
declare(strict_types=1);

/** @var string $conteudo */
/** @var string|null $titulo */
$tema = 'sistema';
?>
<!DOCTYPE html>
<html lang="pt-br" class="h-full" data-tema="sistema">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= htmlspecialchars($titulo ?? 'Jornada') ?></title>
    <?php require __DIR__ . '/identidade-visual.php'; ?>
    <?php require __DIR__ . '/tema-inicial.php'; ?>
    <link rel="stylesheet" href="/assets/css/app.css?v=<?= filemtime(__DIR__ . '/../../../public/assets/css/app.css') ?>">
</head>

<body class="landing min-h-dvh font-sans antialiased">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-surface focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-ink focus:shadow-lg">
        Pular para o conteúdo
    </a>

    <header class="border-b border-line">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
            <a href="/" class="group inline-flex items-center gap-2.5 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                <img
                    src="/assets/brand/logo-jornada-mark.svg?v=<?= $versaoBrand ?>"
                    alt=""
                    width="36"
                    height="36"
                    class="size-9 rounded-lg transition-transform group-hover:scale-[1.02]"
                >
                <span class="text-base font-bold tracking-tight text-ink">Jornada</span>
            </a>

            <nav class="hidden items-center gap-7 text-sm md:flex" aria-label="Navegação da página inicial">
                <a href="#como-funciona" class="font-medium text-ink-soft transition-colors hover:text-ink">Como funciona</a>
                <a href="#privacidade" class="font-medium text-ink-soft transition-colors hover:text-ink">Privacidade</a>
                <a href="/login" class="font-medium text-ink-soft transition-colors hover:text-ink">Entrar</a>
                <a href="/cadastro" class="inline-flex h-9 items-center rounded-lg bg-accent px-3.5 text-xs font-bold text-on-accent transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">Criar conta</a>
            </nav>

            <div class="flex items-center gap-2 md:hidden">
                <a href="/login" class="inline-flex h-9 items-center rounded-lg px-3 text-xs font-semibold text-ink-soft">Entrar</a>
                <a href="/cadastro" class="inline-flex h-9 items-center rounded-lg bg-accent px-3 text-xs font-bold text-on-accent">Criar conta</a>
            </div>
        </div>
    </header>

    <main id="conteudo">
        <?= $conteudo ?>
    </main>

    <footer class="border-t border-line">
        <div class="mx-auto flex max-w-6xl flex-col gap-3 px-4 py-7 text-xs text-muted sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <p class="m-0">Jornada - Ponto pessoal e fechamento de mês</p>
            <a href="https://github.com/joaovrsoares/jornada" target="_blank" rel="noopener noreferrer" class="font-semibold text-ink-soft underline decoration-line underline-offset-4 transition-colors hover:text-accent">Código no GitHub</a>
        </div>
    </footer>

    <script src="/assets/js/tema.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/tema.js') ?>"></script>
</body>
</html>
