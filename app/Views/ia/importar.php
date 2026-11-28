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
        <p role="alert" class="rounded-xl border border-red-200 border-l-4 border-l-red-600 bg-red-50 px-4 py-3.5 text-sm font-medium text-red-900 shadow-2xs">
            <?= htmlspecialchars((string) $erro) ?>
        </p>
    <?php endif; ?>

    <nav aria-label="Trilha de navegação" class="flex flex-wrap items-center gap-1.5 text-xs text-zinc-500">
        <a href="<?= htmlspecialchars($voltar) ?>" class="inline-flex min-h-8 items-center rounded-sm font-medium text-zinc-600 transition-colors hover:text-zinc-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600">
            <?= htmlspecialchars($origemLabel) ?>
        </a>
        <span aria-hidden="true">/</span>
        <span class="font-semibold text-zinc-900">Leitura com IA</span>
    </nav>

    <article class="overflow-hidden rounded-2xl border border-zinc-800 bg-zinc-900 text-white shadow-md">
        <div class="px-5 py-5 sm:px-6">
            <h2 class="text-base font-bold tracking-tight text-white">Leitura com IA</h2>
            <p class="mt-1 text-sm text-zinc-400">
                <?= $ehDocumento
                    ? 'Envie um atestado médico ou documento de férias. A IA calcula o período e você revisa antes de incluir.'
                    : 'Envie o espelho de ponto em PDF, imagem ou planilha. A leitura organiza os dias e horários para você revisar antes de comparar ou incluir.' ?>
            </p>

            <nav aria-label="Tipo de leitura" class="mt-4 inline-flex rounded-xl bg-zinc-950 p-1 ring-1 ring-inset ring-zinc-800">
                <a href="<?= htmlspecialchars($linkFolha) ?>" class="inline-flex h-10 items-center justify-center rounded-lg px-3.5 text-xs font-semibold transition-colors <?= !$ehDocumento ? 'bg-white text-zinc-900 shadow-2xs' : 'text-zinc-400 hover:text-white' ?>" <?= !$ehDocumento ? 'aria-current="page"' : '' ?>>
                    Folha de ponto
                </a>
                <a href="<?= htmlspecialchars($linkDocumento) ?>" class="inline-flex h-10 items-center justify-center rounded-lg px-3.5 text-xs font-semibold transition-colors <?= $ehDocumento ? 'bg-white text-zinc-900 shadow-2xs' : 'text-zinc-400 hover:text-white' ?>" <?= $ehDocumento ? 'aria-current="page"' : '' ?>>
                    Atestado ou férias
                </a>
            </nav>
        </div>
    </article>

    <?php if ($temRevisao): ?>
        <article class="flex flex-col gap-3 rounded-xl border border-teal-200 bg-teal-50/60 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-sm font-semibold text-teal-950">Você tem uma leitura em revisão.</p>
                <p class="mt-0.5 text-xs text-teal-800">Continue de onde parou ou envie outro arquivo para substituir.</p>
            </div>
            <a href="/ia/revisar" class="inline-flex shrink-0 items-center justify-center rounded-lg bg-teal-700 px-4 py-2 text-xs font-bold text-white transition-colors hover:bg-teal-800">
                Continuar revisão
            </a>
        </article>
    <?php endif; ?>

    <?php if (!$iaDisponivel): ?>
        <article class="rounded-2xl border border-dashed border-stone-300 bg-white px-6 py-10 text-center shadow-2xs">
            <p class="text-sm font-semibold text-zinc-800">Leitura por IA indisponível no momento.</p>
            <p class="mt-1 text-xs text-zinc-500">O envio de arquivos continua disponível quando a leitura automática for ativada.</p>
        </article>
    <?php else: ?>
        <form id="form-ia-upload" method="post" action="/ia/importar" enctype="multipart/form-data" data-ia-upload class="overflow-hidden rounded-2xl border border-stone-200/90 bg-white shadow-2xs">
            <?= Csrf::campo() ?>
            <input type="hidden" name="tipo" value="<?= htmlspecialchars($tipo) ?>">
            <input type="hidden" name="voltar" value="<?= htmlspecialchars($voltar) ?>">

            <div class="grid grid-cols-1 gap-5 p-5 sm:p-6 lg:grid-cols-3">
                <div class="lg:col-span-2">
                    <label for="folha" class="block text-xs font-semibold text-zinc-800"><?= $ehDocumento ? 'Arquivo do atestado ou férias' : 'Arquivo da folha de ponto' ?></label>
                    <label for="folha" class="mt-1.5 flex min-h-12 cursor-pointer items-center gap-2.5 rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 shadow-2xs transition-colors hover:bg-stone-50 focus-within:border-teal-600 focus-within:ring-3 focus-within:ring-teal-600/15">
                        <svg class="size-4 shrink-0 text-teal-700" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M12 16V4m0 0 4 4m-4-4-4 4M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        <span class="min-w-0 truncate text-sm font-medium text-zinc-800" data-ia-file-nome>Escolher arquivo</span>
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
                    <small class="mt-2 block text-xs text-zinc-500">
                        <?= $ehDocumento
                            ? 'PDF, JPG, PNG ou WebP. Para documento escaneado, use uma imagem nítida.'
                            : 'PDF, JPG, PNG, WebP, CSV, JSON, TXT ou XLSX. Para PDFs escaneados, use uma imagem nítida.' ?>
                    </small>
                </div>

                <div>
                    <label for="mes" class="block text-xs font-semibold text-zinc-800">Mês de referência</label>
                    <input
                        type="month"
                        id="mes"
                        name="mes"
                        value="<?= htmlspecialchars($mesPadrao) ?>"
                        required
                        class="mt-1.5 block w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm font-medium text-zinc-900 shadow-2xs transition-colors focus:border-teal-600 focus:outline-none focus:ring-3 focus:ring-teal-600/15"
                    >
                </div>
            </div>

            <div class="flex flex-col gap-3 border-t border-stone-200/90 bg-stone-50/60 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <p class="max-w-xl text-xs leading-relaxed text-zinc-500">
                    O arquivo será enviado ao provedor de IA apenas para leitura. Nenhum ponto é alterado sem a sua revisão e confirmação.
                </p>
                <button
                    type="submit"
                    class="inline-flex w-full shrink-0 cursor-pointer items-center justify-center gap-2 rounded-xl bg-teal-700 px-5 py-2.5 text-sm font-bold text-white shadow-xs transition-colors hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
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
