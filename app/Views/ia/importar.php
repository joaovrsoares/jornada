<?php
declare(strict_types=1);

use App\Core\Csrf;

/** @var bool $iaDisponivel */
/** @var string $mesPadrao */
/** @var bool $temRevisao */
/** @var string $tipo */
/** @var string $voltar */

$tipo = ($tipo ?? 'folha') === 'documento' ? 'documento' : 'folha';
$voltar = (string) ($voltar ?? '/jornada?aba=relatorio&mes=' . $mesPadrao);
$origemLabel = str_starts_with($voltar, '/registrar') ? 'Registrar' : 'Meu mês';
$ehDocumento = $tipo === 'documento';
$linkFolha = '/ia/importar?tipo=folha&mes=' . urlencode($mesPadrao) . '&voltar=' . urlencode($voltar);
$linkDocumento = '/ia/importar?tipo=documento&mes=' . urlencode($mesPadrao) . '&voltar=' . urlencode($voltar);
?>

<section class="space-y-5">
    <?php if (!empty($erro)): ?>
        <p role="alert" class="rounded-xl border border-danger-line border-l-4 border-l-danger bg-danger-soft px-4 py-3.5 text-sm font-medium text-danger-ink shadow-2xs">
            <?= htmlspecialchars((string) $erro) ?>
        </p>
    <?php endif; ?>

    <nav aria-label="Trilha de navegação" class="flex flex-wrap items-center gap-1.5 text-xs text-muted">
        <a href="<?= htmlspecialchars($voltar) ?>" class="inline-flex min-h-8 items-center rounded-sm font-medium text-ink-soft transition-colors hover:text-ink hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">
            <?= htmlspecialchars($origemLabel) ?>
        </a>
        <span aria-hidden="true">/</span>
        <span class="font-semibold text-ink">Leitura com IA</span>
    </nav>

    <article class="overflow-hidden rounded-2xl border border-inverse-line bg-inverse text-white shadow-md">
        <div class="px-5 py-5 sm:px-6">
            <h2 class="text-base font-bold tracking-tight text-white">Leitura com IA</h2>
            <p class="mt-1 text-sm text-faint">
                <?= $ehDocumento
                    ? 'Envie um atestado médico ou documento de férias. A IA calcula o período e você revisa antes de incluir.'
                    : 'Envie o espelho de ponto em PDF, imagem ou planilha. A leitura organiza os dias e horários para você revisar antes de comparar ou incluir.' ?>
            </p>

            <nav aria-label="Tipo de leitura" class="mt-4 inline-flex rounded-xl bg-inverse-strong p-1 ring-1 ring-inset ring-inverse-line">
                <a href="<?= htmlspecialchars($linkFolha) ?>" class="inline-flex h-10 items-center justify-center rounded-lg px-3.5 text-xs font-semibold transition-colors <?= !$ehDocumento ? 'bg-surface text-ink shadow-2xs' : 'text-faint hover:text-white' ?>" <?= !$ehDocumento ? 'aria-current="page"' : '' ?>>
                    Folha de ponto
                </a>
                <a href="<?= htmlspecialchars($linkDocumento) ?>" class="inline-flex h-10 items-center justify-center rounded-lg px-3.5 text-xs font-semibold transition-colors <?= $ehDocumento ? 'bg-surface text-ink shadow-2xs' : 'text-faint hover:text-white' ?>" <?= $ehDocumento ? 'aria-current="page"' : '' ?>>
                    Atestado ou férias
                </a>
            </nav>
        </div>
    </article>

    <?php if ($temRevisao): ?>
        <article class="flex flex-col gap-3 rounded-xl border border-accent/30 bg-accent-soft/60 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-sm font-semibold text-accent">Você tem uma leitura em revisão.</p>
                <p class="mt-0.5 text-xs text-accent">Continue de onde parou ou envie outro arquivo para substituir.</p>
            </div>
            <a href="/ia/revisar" class="inline-flex shrink-0 items-center justify-center rounded-lg bg-accent px-4 py-2 text-xs font-bold text-on-accent transition-colors hover:bg-accent-hover">
                Continuar revisão
            </a>
        </article>
    <?php endif; ?>

    <?php if (!$iaDisponivel): ?>
        <article class="rounded-2xl border border-dashed border-line-strong bg-surface px-6 py-10 text-center shadow-2xs">
            <p class="text-sm font-semibold text-ink">Leitura por IA indisponível no momento.</p>
            <p class="mt-1 text-xs text-muted">O envio de arquivos continua disponível quando a leitura automática for ativada.</p>
        </article>
    <?php else: ?>
        <form id="form-ia-upload" method="post" action="/ia/importar" enctype="multipart/form-data" data-ia-upload class="overflow-hidden rounded-2xl border border-line bg-surface shadow-2xs">
            <?= Csrf::campo() ?>
            <input type="hidden" name="tipo" value="<?= htmlspecialchars($tipo) ?>">
            <input type="hidden" name="voltar" value="<?= htmlspecialchars($voltar) ?>">

            <div class="grid grid-cols-1 gap-5 p-5 sm:p-6 lg:grid-cols-3">
                <div class="lg:col-span-2">
                    <label for="folha" class="block text-xs font-semibold text-ink"><?= $ehDocumento ? 'Arquivo do atestado ou férias' : 'Arquivo da folha de ponto' ?></label>
                    <label for="folha" data-drop-zone class="mt-1.5 flex min-h-12 cursor-pointer items-center gap-2.5 rounded-xl border border-line-strong bg-surface px-3.5 py-2.5 shadow-2xs transition-colors hover:bg-surface-muted focus-within:border-accent focus-within:ring-3 focus-within:ring-accent/15">
                        <svg class="size-4 shrink-0 text-accent" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M12 16V4m0 0 4 4m-4-4-4 4M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        <span class="min-w-0 truncate text-sm font-medium text-ink" data-ia-file-nome>Escolher arquivo</span>
                        <input
                            type="file"
                            id="folha"
                            name="folha"
                            accept=".pdf,.jpg,.jpeg,.png,.webp,.csv,.tsv,.txt,.json,.xlsx,application/pdf,image/jpeg,image/png,image/webp,text/csv,text/plain,application/json,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            required
                            class="sr-only"
                            data-ia-file
                        >
                    </label>
                    <small class="mt-2 block text-xs text-muted">
                        <?= $ehDocumento
                            ? 'PDF, JPG, PNG ou WebP. Para documento escaneado, use uma imagem nítida.'
                            : 'PDF, JPG, PNG, WebP, CSV, JSON, TXT ou XLSX. Para PDFs escaneados, use uma imagem nítida.' ?>
                    </small>
                </div>

                <div>
                    <label for="mes" class="block text-xs font-semibold text-ink">Mês de referência</label>
                    <input
                        type="month"
                        id="mes"
                        name="mes"
                        value="<?= htmlspecialchars($mesPadrao) ?>"
                        required
                        class="mt-1.5 block w-full rounded-xl border border-line-strong bg-surface px-3.5 py-2.5 text-sm font-medium text-ink shadow-2xs transition-colors focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/15"
                    >
                </div>
            </div>

            <div class="flex flex-col gap-3 border-t border-line bg-surface-muted px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <p class="max-w-xl text-xs leading-relaxed text-muted">
                    O arquivo será enviado ao provedor de IA apenas para leitura. Nenhum ponto é alterado sem a sua revisão e confirmação.
                </p>
                <button
                    type="submit"
                    class="inline-flex w-full shrink-0 cursor-pointer items-center justify-center gap-2 rounded-xl bg-accent px-5 py-2.5 text-sm font-bold text-on-accent shadow-xs transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
                >
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 16V4m0 0 4 4m-4-4-4 4M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span data-ia-texto><?= $ehDocumento ? 'Ler documento' : 'Ler folha' ?></span>
                </button>
            </div>
        </form>
    <?php endif; ?>
</section>
