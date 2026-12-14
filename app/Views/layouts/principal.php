<?php
    declare (strict_types=1);

    use App\Core\Auth;
    use App\Core\Csrf;
    use App\Core\Database;
    use App\Repositorios\ConfiguracoesJornada;
    use App\Services\Tema;
    use App\Apresentacao\Ponto;

    /** @var string $conteudo */
    /** @var string|null $titulo */
    /** @var string|null $rotaAtual */
    $rotaAtual = $rotaAtual ?? '/';
    $usuarioAtual = Auth::usuario();
    $nomeUsuario = (string) ($usuarioAtual['nome_completo'] ?? 'Minha conta');
    $primeiroNome = trim((string) ($usuarioAtual['nome'] ?? '')) ?: $nomeUsuario;
    $emailUsuario = (string) ($usuarioAtual['email'] ?? '');
    $inicialUsuario = strtoupper(substr($primeiroNome, 0, 1) ?: 'J');
    $emIa = str_starts_with($rotaAtual, '/ia');
    $iaVoltar = (string) ($_GET['voltar'] ?? '');
    $emRegistrar = str_starts_with($rotaAtual, '/registrar') || ($emIa && str_starts_with($iaVoltar, '/registrar'));
    $emMeuMes = str_starts_with($rotaAtual, '/jornada')
        || str_starts_with($rotaAtual, '/relatorios')
        || ($emIa && !$emRegistrar);
    $emConfig = str_starts_with($rotaAtual, '/configuracoes');
    $tema = Tema::normalizar($usuarioAtual['tema'] ?? null);
    $formatoHojeLayout = 'com_intervalo';
    if (is_array($usuarioAtual) && !empty($usuarioAtual['id'])) {
        try {
            $diaLayout = (new ConfiguracoesJornada(Database::connection()))
                ->resolvedorParaUsuario($usuarioAtual)
                ->resolverDia(date('Y-m-d'));
            $formatoHojeLayout = (string) ($diaLayout['formato_marcacao'] ?? 'com_intervalo');
        } catch (\Throwable) {
            $formatoHojeLayout = ((int) ($usuarioAtual['carga_diaria_minutos'] ?? 480) <= 360)
                ? 'sem_intervalo'
                : 'com_intervalo';
        }
    }

    // Preserva o mês em exibição ao alternar entre as áreas do mês.
    $mesNav = $mes ?? $mesAtual ?? null;
    if ($mesNav === null && isset($_GET['mes']) && is_string($_GET['mes']) && preg_match('/^\d{4}-\d{2}$/', $_GET['mes'])) {
        $mesNav = $_GET['mes'];
    }
    if ($mesNav === null && $emRegistrar && isset($_GET['data']) && is_string($_GET['data']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['data'])) {
        $mesNav = substr($_GET['data'], 0, 7);
    }
    $mesNav = is_string($mesNav) && preg_match('/^\d{4}-\d{2}$/', $mesNav) ? $mesNav : null;
    $sufixoMes = $mesNav !== null ? '?mes=' . urlencode($mesNav) : '';

    $navDesktopBase = 'inline-flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-sm transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-accent';
    $navDesktopAtivo = 'bg-surface font-semibold text-ink shadow-2xs ring-1 ring-line';
    $navDesktopInativo = 'font-medium text-ink-soft hover:text-ink';

    $navMobileBase = 'flex flex-col items-center justify-center gap-1 py-1.5 text-xs transition-colors focus:outline-none';
    $navMobileAtivo = 'font-semibold text-accent';
    $navMobileInativo = 'font-medium text-muted hover:text-ink';
?>
<!DOCTYPE html>
<html lang="pt-br" class="h-full<?= $tema === 'escuro' ? ' dark' : '' ?>" data-tema="<?= htmlspecialchars($tema) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= htmlspecialchars($titulo ?? 'Jornada') ?> — Jornada</title>
    <?php require __DIR__ . '/identidade-visual.php'; ?>
    <?php require __DIR__ . '/tema-inicial.php'; ?>
    <link rel="stylesheet" href="/assets/css/app.css?v=<?= filemtime(__DIR__ . '/../../../public/assets/css/app.css') ?>">
</head>

<body data-usuario-id="<?= (int) ($usuarioAtual['id'] ?? 0) ?>" data-usuario-nome="<?= htmlspecialchars($primeiroNome) ?>" data-formato-marcacao="<?= htmlspecialchars($formatoHojeLayout) ?>" class="flex min-h-dvh flex-col bg-canvas pb-[calc(5rem+env(safe-area-inset-bottom))] font-sans text-base leading-normal text-ink antialiased selection:bg-accent-soft selection:text-accent md:pb-0 print:bg-surface print:pb-0">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-surface focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-ink focus:shadow-lg">
        Pular para o conteúdo
    </a>

    <header class="app-glass sticky top-0 z-30 border-b border-line print:hidden">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
            <div class="flex items-center gap-3">
                <a href="/<?= $sufixoMes ?>" class="group inline-flex items-center gap-2.5 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                    <img
                        src="/assets/brand/logo-jornada-mark.svg?v=<?= $versaoBrand ?>"
                        alt=""
                        width="36"
                        height="36"
                        class="size-9 rounded-lg shadow-2xs transition-transform group-hover:scale-[1.02]"
                    >
                    <div class="flex flex-col">
                        <span class="text-base font-bold tracking-tight text-ink leading-none">Jornada</span>
                        <span class="pwa-tagline mt-0.5 font-mono text-xs font-medium text-muted">ponto &amp; auditoria</span>
                    </div>
                </a>
            </div>

            <nav class="hidden md:flex md:items-center md:gap-1 md:rounded-xl md:bg-canvas md:p-1 md:ring-1 md:ring-inset md:ring-line" aria-label="Navegação principal">
                <a href="/<?= $sufixoMes ?>" class="<?= $navDesktopBase ?> <?= $rotaAtual === '/' ? $navDesktopAtivo : $navDesktopInativo ?>" <?= $rotaAtual === '/' ? 'aria-current="page"' : '' ?>>
                    Painel
                </a>
                <a href="/registrar" class="<?= $navDesktopBase ?> <?= $emRegistrar ? $navDesktopAtivo : $navDesktopInativo ?>" <?= $emRegistrar ? 'aria-current="page"' : '' ?>>
                    Registrar
                </a>
                <a href="/jornada<?= $sufixoMes ?>" class="<?= $navDesktopBase ?> <?= $emMeuMes ? $navDesktopAtivo : $navDesktopInativo ?>" <?= $emMeuMes ? 'aria-current="page"' : '' ?>>
                    Meu mês
                </a>
            </nav>

            <div class="relative flex min-w-0 items-center justify-end" data-menu-perfil>
                <button
                    type="button"
                    data-menu-perfil-botao
                    aria-expanded="false"
                    aria-controls="menu-perfil-painel"
                    aria-label="Abrir menu da conta"
                    title="<?= htmlspecialchars($nomeUsuario) ?> — abrir menu da conta"
                    class="inline-flex min-w-0 cursor-pointer items-center gap-2 rounded-full p-0.5 text-sm font-semibold text-ink transition-colors hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 aria-expanded:bg-canvas"
                >
                    <span class="max-w-24 truncate pl-1.5 md:max-w-40 lg:max-w-64">
                        <?= htmlspecialchars($primeiroNome) ?>
                    </span>
                    <span
                        class="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-inverse text-xs font-bold text-white ring-1 ring-inset ring-inverse-line"
                        aria-hidden="true"
                    >
                        <?= htmlspecialchars($inicialUsuario) ?>
                    </span>
                </button>

                <noscript>
                    <span class="ml-2 flex items-center gap-2">
                        <a href="/configuracoes" class="rounded-lg border border-line bg-surface-muted px-2.5 py-2 text-xs font-medium text-ink-soft hover:bg-canvas">Ajustes</a>
                        <form method="post" action="/logout">
                            <?= Csrf::campo() ?>
                            <button type="submit" class="cursor-pointer rounded-lg border border-line bg-surface-muted px-2.5 py-2 text-xs font-medium text-danger-ink hover:bg-danger-soft">Sair</button>
                        </form>
                    </span>
                </noscript>
            </div>
        </div>
    </header>

    <div
        id="menu-perfil-painel"
        data-menu-perfil-painel
        class="app-glass fixed top-[4.5rem] right-[max(1rem,calc((100vw-72rem)/2+1.5rem))] z-50 hidden w-64 overflow-hidden rounded-2xl border border-line shadow-xl"
    >
                    <div class="border-b border-line px-4 py-3.5">
                        <p class="truncate text-sm font-bold text-ink"><?= htmlspecialchars($nomeUsuario) ?></p>
                        <p class="mt-0.5 truncate text-xs text-muted"><?= htmlspecialchars($emailUsuario !== '' ? $emailUsuario : 'Conta Jornada') ?></p>
                    </div>

                    <div class="p-1.5">
                        <a
                            href="/configuracoes"
                            class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-ink-soft transition-colors hover:bg-canvas hover:text-ink focus:outline-none focus-visible:bg-canvas focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent"
                        >
                            <?= Ponto::icone('ajustes', 'size-4 text-muted') ?>
                            Ajustes
                        </a>

                        <form method="post" action="/logout" class="mt-0.5">
                            <?= Csrf::campo() ?>
                            <button
                                type="submit"
                                class="flex w-full cursor-pointer items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm font-medium text-danger-ink transition-colors hover:bg-danger-soft hover:text-danger-ink focus:outline-none focus-visible:bg-danger-soft focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-danger"
                            >
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                Sair
                            </button>
                        </form>
                    </div>
                </div>


    <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col px-4 pt-6 pb-10 sm:px-6 sm:pt-8 print:max-w-none print:p-0">
        <header class="hidden print:mb-4 print:flex print:items-center print:justify-between print:border-b print:border-line-strong print:pb-2">
            <h1 class="text-lg font-bold tracking-tight text-ink"><?= htmlspecialchars($titulo ?? 'Jornada') ?></h1>
            <span class="font-mono text-xs text-muted tabular-nums"><?= date('d/m/Y') ?></span>
        </header>

        <main id="conteudo" class="flex-1">
            <h1 class="sr-only"><?= htmlspecialchars($titulo ?? 'Jornada') ?></h1>
            <?= $conteudo ?>
        </main>
    </div>

    <nav
        aria-label="Navegação rápida mobile"
        class="nav-mobile app-glass fixed inset-x-0 bottom-0 z-40 border-t border-line md:hidden print:hidden"
    >
        <div class="mx-auto grid h-16 max-w-md grid-cols-4 items-center px-2">
            <a href="/<?= $sufixoMes ?>" class="<?= $navMobileBase ?> <?= $rotaAtual === '/' ? $navMobileAtivo : $navMobileInativo ?>" <?= $rotaAtual === '/' ? 'aria-current="page"' : '' ?>>
                <svg class="size-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M9.293 2.293a1 1 0 0 1 1.414 0l7 7A1 1 0 0 1 17 11h-1v6a1 1 0 0 1-1 1h-2a1 1 0 0 1-1-1v-3a1 1 0 0 0-1-1H9a1 1 0 0 0-1 1v3a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-6H3a1 1 0 0 1-.707-1.707l7-7Z" clip-rule="evenodd" />
                </svg>
                <span>Painel</span>
            </a>

            <a href="/registrar" class="<?= $navMobileBase ?> <?= $emRegistrar ? $navMobileAtivo : $navMobileInativo ?>" <?= $emRegistrar ? 'aria-current="page"' : '' ?>>
                <svg class="size-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-11.25a.75.75 0 0 0-1.5 0v2.5h-2.5a.75.75 0 0 0 0 1.5h2.5v2.5a.75.75 0 0 0 1.5 0v-2.5h2.5a.75.75 0 0 0 0-1.5h-2.5v-2.5Z" clip-rule="evenodd" />
                </svg>
                <span>Registrar</span>
            </a>

            <a href="/jornada<?= $sufixoMes ?>" class="<?= $navMobileBase ?> <?= $emMeuMes ? $navMobileAtivo : $navMobileInativo ?>" <?= $emMeuMes ? 'aria-current="page"' : '' ?>>
                <?= Ponto::icone('calendario', 'size-5') ?>
                <span>Meu mês</span>
            </a>

            <a href="/configuracoes" class="<?= $navMobileBase ?> <?= $emConfig ? $navMobileAtivo : $navMobileInativo ?>" <?= $emConfig ? 'aria-current="page"' : '' ?>>
                <?= Ponto::icone('ajustes', 'size-5') ?>
                <span>Ajustes</span>
            </a>
        </div>
    </nav>

    <dialog
        id="modal-comprovante"
        aria-labelledby="modal-titulo"
        class="m-auto w-full max-w-xl overflow-hidden rounded-2xl border border-inverse-line bg-inverse p-0 text-white shadow-2xl backdrop:bg-inverse-strong/70 backdrop:backdrop-blur-[2px]"
    >
        <header class="flex items-center justify-between gap-4 border-b border-inverse-line bg-inverse px-5 py-3.5">
            <div class="flex items-center gap-2">
                <span class="size-2 rounded-full bg-success" aria-hidden="true"></span>
                <strong id="modal-titulo" class="font-mono text-xs font-semibold text-inverse-ink">Comprovante de ponto</strong>
            </div>
            <div class="flex items-center gap-2">
                <a
                    href="#"
                    id="modal-download"
                    download
                    class="inline-flex items-center justify-center rounded-lg border border-inverse-line bg-inverse-soft px-3 py-1.5 text-xs font-semibold text-inverse-ink transition-colors hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                >
                    Baixar comprovante
                </a>
                <button
                    type="button"
                    id="modal-fechar"
                    class="inline-flex cursor-pointer items-center justify-center rounded-lg bg-inverse-soft px-3 py-1.5 text-xs font-semibold text-inverse-muted transition-colors hover:bg-zinc-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                >
                    Fechar
                </button>
            </div>
        </header>
        <div class="max-h-[78dvh] overflow-auto bg-canvas p-5 text-center">
            <img id="modal-imagem" src="" alt="Foto do comprovante de ponto" class="mx-auto h-auto max-w-full rounded-lg border border-line-strong bg-surface shadow-md">
        </div>
    </dialog>

    <dialog
        id="dialogo-confirmacao"
        aria-labelledby="confirmacao-titulo"
        aria-describedby="confirmacao-mensagem"
        class="m-auto w-[calc(100%-2rem)] max-w-md overflow-hidden rounded-2xl border border-inverse-line bg-inverse p-0 text-white shadow-2xl backdrop:bg-inverse-strong/70 backdrop:backdrop-blur-[2px]"
    >
        <div class="flex items-start gap-3 px-5 pt-5 pb-4 sm:px-6">
            <span
                id="confirmacao-icone"
                class="mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-danger/15 text-red-300 ring-1 ring-inset ring-red-400/30"
            >
                <svg class="size-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </span>
            <div class="min-w-0">
                <strong id="confirmacao-titulo" class="block text-base font-bold tracking-tight text-white">Confirmar ação</strong>
                <p id="confirmacao-mensagem" class="mt-1 text-sm leading-relaxed text-faint"></p>
            </div>
        </div>
        <div class="flex flex-col-reverse gap-2 border-t border-inverse-line bg-inverse-strong px-5 py-3.5 sm:flex-row sm:justify-end sm:px-6">
            <button
                type="button"
                id="confirmacao-cancelar"
                class="inline-flex w-full cursor-pointer items-center justify-center rounded-xl border border-inverse-line bg-inverse-soft px-4 py-2.5 text-sm font-semibold text-inverse-ink transition-colors hover:bg-zinc-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 sm:w-auto"
            >
                Cancelar
            </button>
            <button
                type="button"
                id="confirmacao-aceitar"
                class="inline-flex w-full cursor-pointer items-center justify-center rounded-xl bg-danger px-4 py-2.5 text-sm font-bold text-on-accent shadow-xs transition-colors hover:bg-danger focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 focus-visible:ring-offset-zinc-900 sm:w-auto"
            >
                Confirmar
            </button>
        </div>
    </dialog>

    <dialog
        id="dialogo-origem-foto"
        aria-labelledby="origem-foto-titulo"
        aria-describedby="origem-foto-descricao"
        class="m-auto w-[calc(100%-2rem)] max-w-sm overflow-hidden rounded-2xl border border-inverse-line bg-inverse p-0 text-white shadow-2xl backdrop:bg-inverse-strong/70 backdrop:backdrop-blur-[2px]"
    >
        <div class="px-5 pt-5 pb-4">
            <strong id="origem-foto-titulo" class="block text-base font-bold tracking-tight text-white">Anexar foto do comprovante</strong>
            <p id="origem-foto-descricao" class="mt-1 text-xs leading-relaxed text-faint">Escolha se deseja tirar uma foto agora ou selecionar da galeria.</p>

            <div class="mt-4 flex flex-col gap-2.5">
                <button
                    type="button"
                    id="origem-foto-camera"
                    class="flex w-full cursor-pointer items-center gap-3 rounded-xl border border-teal-500/40 bg-teal-600/15 px-4 py-3 text-left transition-colors hover:bg-teal-600/25 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                >
                    <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-teal-500/20 text-teal-300 ring-1 ring-inset ring-teal-400/30">
                        <?= Ponto::icone('camera', 'size-5') ?>
                    </span>
                    <span class="min-w-0">
                        <strong class="block text-sm font-bold text-white">Tirar foto</strong>
                        <span class="block text-xs text-inverse-muted">Abrir a câmera agora</span>
                    </span>
                </button>

                <button
                    type="button"
                    id="origem-foto-galeria"
                    class="flex w-full cursor-pointer items-center gap-3 rounded-xl border border-inverse-line bg-inverse-soft px-4 py-3 text-left transition-colors hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                >
                    <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-zinc-700/80 text-inverse-ink ring-1 ring-inset ring-zinc-600">
                        <svg class="size-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M1 5.25A2.25 2.25 0 0 1 3.25 3h13.5A2.25 2.25 0 0 1 19 5.25v9.5A2.25 2.25 0 0 1 16.75 17H3.25A2.25 2.25 0 0 1 1 14.75v-9.5Zm1.5 5.81v3.69c0 .414.336.75.75.75h13.5a.75.75 0 0 0 .75-.75v-2.69l-2.22-2.219a.75.75 0 0 0-1.06 0l-1.91 1.909.47.47a.75.75 0 1 1-1.06 1.06L6.53 8.091a.75.75 0 0 0-1.06 0l-2.97 2.97ZM12 7a1 1 0 1 1-2 0 1 1 0 0 1 2 0Z" clip-rule="evenodd" />
                        </svg>
                    </span>
                    <span class="min-w-0">
                        <strong class="block text-sm font-bold text-white">Escolher da galeria</strong>
                        <span class="block text-xs text-inverse-muted">Selecionar uma foto já salva</span>
                    </span>
                </button>
            </div>
        </div>
        <div class="border-t border-inverse-line bg-inverse-strong px-5 py-3">
            <button
                type="button"
                id="origem-foto-cancelar"
                class="inline-flex w-full cursor-pointer items-center justify-center rounded-xl border border-inverse-line bg-inverse-soft px-4 py-2.5 text-sm font-semibold text-inverse-ink transition-colors hover:bg-zinc-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
            >
                Cancelar
            </button>
        </div>
    </dialog>

    <script src="/assets/js/tema.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/tema.js') ?>"></script>
    <script src="/assets/js/menu-perfil.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/menu-perfil.js') ?>"></script>
    <script src="/assets/js/ia-folha.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/ia-folha.js') ?>"></script>
    <script src="/assets/js/pwa.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/pwa.js') ?>"></script>
    <script src="/assets/js/app.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/app.js') ?>"></script>
    <script src="/assets/js/ia-comprovante.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/ia-comprovante.js') ?>"></script>
    <script src="/assets/js/acessibilidade.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/acessibilidade.js') ?>"></script>
    <script src="/assets/js/fila-ponto.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/fila-ponto.js') ?>"></script>
    <script src="/assets/js/jornada-config.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/jornada-config.js') ?>"></script>
</body>
</html>
