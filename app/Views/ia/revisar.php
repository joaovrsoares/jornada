<?php
declare(strict_types=1);

use App\Controllers\RegistrarController;
use App\Core\Csrf;

/** @var array<string, mixed> $sessao */
/** @var array<int, array<string, mixed>> $dias */
/** @var array<int, string> $avisos */
/** @var array<int, string> $erros */
/** @var string $mes */
/** @var array<string, mixed>|null $comparacao */
/** @var array<string, mixed> $resumoExistente */
/** @var string $tipo */
/** @var string $voltar */

$nomeMes = RegistrarController::formatarMesAno($mes);
$ehDocumento = ($tipo ?? 'folha') === 'documento';
$voltar = (string) ($voltar ?? '/jornada?aba=relatorio&mes=' . $mes);
$origemLabel = str_starts_with($voltar, '/registrar') ? 'Registrar' : 'Meu mês';
$origens = [
    'pdf_texto' => 'PDF (texto)',
    'pdf_imagem' => 'PDF (imagem)',
    'imagem' => 'Imagem',
    'csv' => 'CSV',
    'json' => 'JSON',
    'texto' => 'Texto',
    'xlsx' => 'Planilha',
];
$origem = $origens[(string) ($sessao['origem'] ?? '')] ?? 'Arquivo';
$existentes = $resumoExistente['existentes'] ?? [];
$diasExistentes = (int) ($resumoExistente['dias_existentes'] ?? 0);
$fotosRemovidas = (int) ($resumoExistente['fotos_removidas'] ?? 0);
$problemas = [];

foreach ($dias as $indice => $dia) {
    foreach (($dia['problemas'] ?? []) as $problema) {
        $problemas[] = [
            'indice' => $indice,
            'data' => (string) ($dia['data'] ?? ''),
            'texto' => (string) $problema,
        ];
    }
}

$rotulosTipo = RegistrarController::ROTULOS_TIPO;
$classesTipo = RegistrarController::CLASSES_TIPO;
$statusComparacao = [
    'igual' => ['Igual', 'bg-emerald-50 text-emerald-800 ring-emerald-600/20'],
    'divergente' => ['Divergente', 'bg-amber-50 text-amber-800 ring-amber-600/20'],
    'so_folha' => ['Só na folha', 'bg-sky-50 text-sky-800 ring-sky-600/20'],
    'so_jornada' => ['Só no Jornada', 'bg-stone-100 text-zinc-700 ring-stone-300/80'],
    'final_semana' => ['Final de semana', 'bg-stone-100 text-zinc-500 ring-stone-300/70'],
];
?>
<section class="space-y-5">
    <nav aria-label="Trilha de navegação" class="flex flex-wrap items-center gap-1.5 text-xs text-zinc-500">
        <a href="<?= htmlspecialchars($voltar) ?>" class="inline-flex min-h-8 items-center rounded-sm font-medium text-zinc-600 transition-colors hover:text-zinc-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600">
            <?= htmlspecialchars($origemLabel) ?>
        </a>
        <span aria-hidden="true">/</span>
        <a href="/ia/importar?tipo=<?= urlencode($ehDocumento ? 'documento' : 'folha') ?>&mes=<?= urlencode($mes) ?>&voltar=<?= urlencode($voltar) ?>" class="inline-flex min-h-8 items-center rounded-sm font-medium text-zinc-600 transition-colors hover:text-zinc-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600">
            Leitura com IA
        </a>
        <span aria-hidden="true">/</span>
        <span class="font-semibold text-zinc-900">Revisar</span>
    </nav>

    <?php if ($erros !== []): ?>
        <div role="alert" class="rounded-xl border border-red-200 border-l-4 border-l-red-600 bg-red-50 px-4 py-3.5 text-sm text-red-900 shadow-2xs">
            <strong class="block font-semibold">Revise antes de continuar:</strong>
            <ul class="mt-1 list-inside list-disc space-y-0.5">
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($problemas !== []): ?>
        <div role="alert" class="rounded-xl border border-amber-200 border-l-4 border-l-amber-500 bg-amber-50 px-4 py-3.5 text-sm text-amber-900 shadow-2xs">
            <strong class="block font-semibold">Campos para corrigir:</strong>
            <ul class="mt-1 list-inside list-disc space-y-0.5">
                <?php foreach (array_slice($problemas, 0, 12) as $problema): ?>
                    <li>
                        <?php if ($problema['data'] !== ''): ?>
                            <span class="font-mono font-semibold"><?= htmlspecialchars(date('d/m/Y', strtotime($problema['data']))) ?>:</span>
                        <?php endif; ?>
                        <?= htmlspecialchars($problema['texto']) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($avisos !== []): ?>
        <details class="group overflow-hidden rounded-xl border border-stone-200 bg-white shadow-2xs">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3.5 text-sm text-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-teal-600">
                <span class="flex items-center gap-2">
                    <strong class="text-xs font-semibold text-zinc-900">Avisos da leitura</strong>
                    <span class="inline-flex items-center rounded-md bg-stone-100 px-1.5 py-0.5 text-[10px] font-semibold text-zinc-600"><?= count($avisos) ?></span>
                </span>
                <?= RegistrarController::icone('chevron', 'size-4 shrink-0 text-zinc-500 transition-transform duration-150 group-open:rotate-180') ?>
            </summary>
            <ul class="list-inside list-disc space-y-0.5 border-t border-stone-200 px-4 py-3 text-xs leading-relaxed text-zinc-600">
                <?php foreach ($avisos as $aviso): ?>
                    <li><?= htmlspecialchars($aviso) ?></li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

    <article class="overflow-hidden rounded-2xl border border-zinc-800 bg-zinc-900 text-white shadow-md">
        <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <h2 class="text-base font-bold tracking-tight text-white">Revisar leitura</h2>
                <p class="mt-1 text-xs text-zinc-400">
                    <?= htmlspecialchars((string) ($sessao['arquivo'] ?? 'Folha enviada')) ?>
                    · <?= htmlspecialchars($origem) ?>
                    · <span class="font-mono"><?= htmlspecialchars($nomeMes) ?></span>
                </p>
            </div>

            <div class="flex items-center gap-2">
                <a href="<?= htmlspecialchars($voltar) ?>" class="inline-flex items-center justify-center rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-xs font-semibold text-zinc-300 transition-colors hover:bg-zinc-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500">
                    Voltar
                </a>
                <form method="post" action="/ia/descartar">
                    <?= Csrf::campo() ?>
                    <button type="submit" class="inline-flex cursor-pointer items-center justify-center rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-xs font-semibold text-zinc-300 transition-colors hover:bg-zinc-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500">
                        Recomeçar
                    </button>
                </form>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-px border-t border-zinc-800 bg-zinc-800 sm:grid-cols-4">
            <div class="bg-zinc-950 px-4 py-3.5 sm:px-6">
                <span class="block text-[11px] font-medium text-zinc-400">Dias e ocorrências</span>
                <p class="mt-0.5 font-mono text-xl font-bold text-white tabular-nums"><?= count($dias) ?></p>
            </div>
            <div class="bg-zinc-950 px-4 py-3.5 sm:px-6">
                <span class="block text-[11px] font-medium text-zinc-400">Já existem</span>
                <p class="mt-0.5 font-mono text-xl font-bold text-white tabular-nums"><?= $diasExistentes ?></p>
            </div>
            <div class="bg-zinc-950 px-4 py-3.5 sm:px-6">
                <span class="block text-[11px] font-medium text-zinc-400">Fotos a remover</span>
                <p class="mt-0.5 font-mono text-xl font-bold <?= $fotosRemovidas > 0 ? 'text-amber-300' : 'text-white' ?> tabular-nums"><?= $fotosRemovidas ?></p>
            </div>
            <div class="bg-zinc-950 px-4 py-3.5 sm:px-6">
                <span class="block text-[11px] font-medium text-zinc-400">Mês</span>
                <p class="mt-0.5 font-mono text-sm font-bold text-white"><?= htmlspecialchars($nomeMes) ?></p>
            </div>
        </div>
    </article>

    <form id="form-ia-revisao" method="post" action="/ia/comparar" data-ia-revisao class="space-y-4">
        <?= Csrf::campo() ?>
        <input type="hidden" name="revisao_form" value="1">

        <article class="overflow-hidden rounded-2xl border border-stone-200/90 bg-white shadow-2xs">
            <div class="flex flex-col gap-3 border-b border-stone-200/90 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <div>
                    <h3 class="text-sm font-bold tracking-tight text-zinc-900">Dias e ocorrências</h3>
                    <p class="mt-0.5 text-xs text-zinc-500">Corrija, adicione ou remova dias antes de comparar ou incluir. Feriados, folgas, faltas, atestados e férias podem ficar sem horários.</p>
                </div>
                <button
                    type="button"
                    data-adicionar-dia
                    class="inline-flex shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-stone-300 bg-white px-3 py-2 text-xs font-semibold text-zinc-700 shadow-2xs transition-colors hover:bg-stone-50"
                >
                    + Adicionar dia
                </button>
            </div>

            <p class="px-5 pb-2 text-[11px] text-zinc-500 lg:hidden">Deslize a tabela para os lados para ver todos os campos.</p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[60rem] border-collapse text-sm">
                    <thead class="bg-stone-50 text-left text-[11px] font-semibold text-zinc-500">
                        <tr>
                            <th class="px-4 py-2.5">Data</th>
                            <th class="px-3 py-2.5">Tipo</th>
                            <th class="px-3 py-2.5">Entrada</th>
                            <th class="px-3 py-2.5">Saída int.</th>
                            <th class="px-3 py-2.5">Retorno</th>
                            <th class="px-3 py-2.5">Saída</th>
                            <th class="px-3 py-2.5">Situação</th>
                            <th class="px-3 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-200/80" data-linhas-dias data-proximo-indice="<?= count($dias) ?>">
                        <?php foreach ($dias as $indice => $dia):
                            $data = (string) ($dia['data'] ?? '');
                            $tipoDia = (string) ($dia['tipo'] ?? 'normal');
                            $existente = $data !== '' ? ($existentes[$data] ?? null) : null;
                            $tipoExistente = $existente !== null ? (string) ($existente['tipo'] ?? 'normal') : 'normal';
                            $temProblema = !empty($dia['problemas']) || $data === '';
                            $situacao = $temProblema ? 'Revisar' : ($existente !== null ? 'Já existe' : 'Novo');
                            $classeSituacao = $temProblema
                                ? 'bg-amber-50 text-amber-800 ring-amber-600/20'
                                : ($existente !== null ? 'bg-sky-50 text-sky-800 ring-sky-600/20' : 'bg-emerald-50 text-emerald-800 ring-emerald-600/20');
                        ?>
                            <tr data-linha-dia>
                                <td class="px-4 py-2.5">
                                    <input type="date" name="dias[<?= (int) $indice ?>][data]" value="<?= htmlspecialchars($data) ?>" class="block w-36 rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 font-mono text-xs text-zinc-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/15">
                                </td>
                                <td class="px-3 py-2.5">
                                    <select name="dias[<?= (int) $indice ?>][tipo]" class="block w-32 rounded-lg border border-stone-300 bg-white px-2 py-1.5 text-xs font-medium text-zinc-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/15">
                                        <?php foreach ($rotulosTipo as $valorTipo => $rotuloTipo): ?>
                                            <option value="<?= htmlspecialchars($valorTipo) ?>" <?= $tipoDia === $valorTipo ? 'selected' : '' ?>><?= htmlspecialchars($rotuloTipo) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td class="px-3 py-2.5">
                                    <input type="time" step="60" name="dias[<?= (int) $indice ?>][entrada]" value="<?= htmlspecialchars((string) ($dia['entrada'] ?? '')) ?>" class="block w-28 rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 font-mono text-xs text-zinc-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/15">
                                </td>
                                <td class="px-3 py-2.5">
                                    <input type="time" step="60" name="dias[<?= (int) $indice ?>][saida_intervalo]" value="<?= htmlspecialchars((string) ($dia['saida_intervalo'] ?? '')) ?>" class="block w-28 rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 font-mono text-xs text-zinc-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/15">
                                </td>
                                <td class="px-3 py-2.5">
                                    <input type="time" step="60" name="dias[<?= (int) $indice ?>][retorno_intervalo]" value="<?= htmlspecialchars((string) ($dia['retorno_intervalo'] ?? '')) ?>" class="block w-28 rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 font-mono text-xs text-zinc-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/15">
                                </td>
                                <td class="px-3 py-2.5">
                                    <input type="time" step="60" name="dias[<?= (int) $indice ?>][saida]" value="<?= htmlspecialchars((string) ($dia['saida'] ?? '')) ?>" class="block w-28 rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 font-mono text-xs text-zinc-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/15">
                                </td>
                                <td class="px-3 py-2.5">
                                    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold ring-1 ring-inset <?= $classeSituacao ?>"><?= $situacao ?></span>
                                    <?php if ($existente !== null && $tipoExistente !== 'normal'): ?>
                                        <span class="ml-1 inline-flex items-center rounded-md px-1.5 py-0.5 text-[10px] font-semibold <?= $classesTipo[$tipoExistente] ?? $classesTipo['normal'] ?>"><?= htmlspecialchars($rotulosTipo[$tipoExistente] ?? $tipoExistente) ?></span>
                                    <?php endif; ?>
                                    <?php if ($existente !== null && (int) ($existente['fotos_total'] ?? 0) > 0): ?>
                                        <span class="ml-1 inline-flex items-center rounded-md bg-stone-100 px-1.5 py-0.5 text-[10px] font-semibold text-zinc-600"><?= (int) $existente['fotos_total'] ?> foto(s)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2.5 text-right">
                                    <button type="button" data-remover-dia class="cursor-pointer rounded-lg px-2 py-1 text-xs font-semibold text-red-700 transition-colors hover:bg-red-50" aria-label="Remover este dia">Remover</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>

        <template id="modelo-dia-revisao">
            <tr data-linha-dia>
                <td class="px-4 py-2.5">
                    <input type="date" name="dias[__INDICE__][data]" class="block w-36 rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 font-mono text-xs text-zinc-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/15">
                </td>
                <td class="px-3 py-2.5">
                    <select name="dias[__INDICE__][tipo]" class="block w-32 rounded-lg border border-stone-300 bg-white px-2 py-1.5 text-xs font-medium text-zinc-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/15">
                        <?php foreach ($rotulosTipo as $valorTipo => $rotuloTipo): ?>
                            <option value="<?= htmlspecialchars($valorTipo) ?>" <?= $valorTipo === 'normal' ? 'selected' : '' ?>><?= htmlspecialchars($rotuloTipo) ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td class="px-3 py-2.5">
                    <input type="time" step="60" name="dias[__INDICE__][entrada]" class="block w-28 rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 font-mono text-xs text-zinc-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/15">
                </td>
                <td class="px-3 py-2.5">
                    <input type="time" step="60" name="dias[__INDICE__][saida_intervalo]" class="block w-28 rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 font-mono text-xs text-zinc-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/15">
                </td>
                <td class="px-3 py-2.5">
                    <input type="time" step="60" name="dias[__INDICE__][retorno_intervalo]" class="block w-28 rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 font-mono text-xs text-zinc-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/15">
                </td>
                <td class="px-3 py-2.5">
                    <input type="time" step="60" name="dias[__INDICE__][saida]" class="block w-28 rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 font-mono text-xs text-zinc-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/15">
                </td>
                <td class="px-3 py-2.5">
                    <span class="inline-flex items-center rounded-md bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800 ring-1 ring-inset ring-amber-600/20">Revisar</span>
                </td>
                <td class="px-3 py-2.5 text-right">
                    <button type="button" data-remover-dia class="cursor-pointer rounded-lg px-2 py-1 text-xs font-semibold text-red-700 transition-colors hover:bg-red-50">Remover</button>
                </td>
            </tr>
        </template>

        <?php if ($diasExistentes > 0 || $fotosRemovidas > 0): ?>
            <article class="rounded-2xl border border-amber-200 bg-amber-50/70 p-5 shadow-2xs sm:p-6">
                <h3 class="text-sm font-bold text-amber-950">Atualização de dias existentes</h3>
                <p class="mt-1 text-xs leading-relaxed text-amber-900">
                    <?= $diasExistentes ?> dia(s) já existem no Jornada e serão atualizados com os horários revisados.
                    <?php if ($fotosRemovidas > 0): ?>
                        <?= $fotosRemovidas ?> comprovante(s) antigo(s) serão removidos porque o horário daquele campo mudou.
                    <?php endif; ?>
                </p>
                <label class="mt-3 flex cursor-pointer items-start gap-2.5 text-xs leading-relaxed text-amber-950">
                    <input type="checkbox" name="confirmar_substituicao" value="1" class="mt-0.5 size-4 shrink-0 cursor-pointer rounded border-amber-300 text-amber-700 focus:ring-amber-600">
                    <span>Entendi que os dias existentes serão atualizados e que comprovantes incompatíveis serão removidos.</span>
                </label>
            </article>
        <?php endif; ?>


    <?php if ($comparacao !== null): ?>
        <?php
        $totais = $comparacao['totais'];
        $linhas = $comparacao['linhas'];
        ?>
        <article class="overflow-hidden rounded-2xl border border-stone-200/90 bg-white shadow-2xs">
            <div class="border-b border-stone-200/90 px-5 py-4 sm:px-6">
                <h3 class="text-sm font-bold tracking-tight text-zinc-900">Confronto com o Jornada</h3>
                <p class="mt-0.5 text-xs text-zinc-500">Nada foi alterado. Confira as diferenças antes de incluir.</p>
            </div>

            <div class="grid grid-cols-2 gap-px border-b border-stone-200 bg-stone-200 lg:grid-cols-4">
                <div class="bg-stone-50 px-4 py-3.5 sm:px-6">
                    <span class="block text-[11px] font-medium text-zinc-500">Total na folha</span>
                    <p class="mt-0.5 font-mono text-lg font-bold text-zinc-900 tabular-nums"><?= RegistrarController::formatarMinutos((int) $totais['total_folha']) ?></p>
                </div>
                <div class="bg-stone-50 px-4 py-3.5 sm:px-6">
                    <span class="block text-[11px] font-medium text-zinc-500">Total no Jornada</span>
                    <p class="mt-0.5 font-mono text-lg font-bold text-zinc-900 tabular-nums"><?= RegistrarController::formatarMinutos((int) $totais['total_jornada']) ?></p>
                </div>
                <div class="bg-stone-50 px-4 py-3.5 sm:px-6">
                    <span class="block text-[11px] font-medium text-zinc-500">Diferença de horas</span>
                    <p class="mt-0.5 font-mono text-lg font-bold tabular-nums <?= $totais['diferenca_total'] > 0 ? 'text-emerald-700' : ($totais['diferenca_total'] < 0 ? 'text-red-600' : 'text-zinc-900') ?>"><?= RegistrarController::formatarMinutos((int) $totais['diferenca_total'], true) ?></p>
                </div>
                <div class="bg-stone-50 px-4 py-3.5 sm:px-6">
                    <span class="block text-[11px] font-medium text-zinc-500">Diferença de saldo</span>
                    <p class="mt-0.5 font-mono text-lg font-bold tabular-nums <?= $totais['diferenca_saldo'] > 0 ? 'text-emerald-700' : ($totais['diferenca_saldo'] < 0 ? 'text-red-600' : 'text-zinc-900') ?>"><?= RegistrarController::formatarMinutos((int) $totais['diferenca_saldo'], true) ?></p>
                </div>
            </div>

            <div class="flex flex-wrap gap-x-4 gap-y-1 border-b border-stone-200/90 px-5 py-3 text-[11px] text-zinc-500 sm:px-6">
                <span><strong class="font-semibold text-zinc-700"><?= (int) $totais['dias_folha'] ?></strong> dias na folha</span>
                <span><strong class="font-semibold text-zinc-700"><?= (int) $totais['dias_jornada'] ?></strong> dias no Jornada</span>
                <span><strong class="font-semibold text-amber-700"><?= (int) $totais['divergentes'] ?></strong> divergentes</span>
                <span><strong class="font-semibold text-sky-700"><?= (int) $totais['so_folha'] ?></strong> só na folha</span>
                <span><strong class="font-semibold text-zinc-700"><?= (int) $totais['so_jornada'] ?></strong> só no Jornada</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[54rem] border-collapse text-sm">
                    <thead class="bg-stone-50 text-left text-[11px] font-semibold text-zinc-500">
                        <tr>
                            <th class="px-4 py-2.5">Data</th>
                            <th class="px-3 py-2.5">Jornada</th>
                            <th class="px-3 py-2.5">Folha enviada</th>
                            <th class="px-3 py-2.5">Horas</th>
                            <th class="px-3 py-2.5">Diferença</th>
                            <th class="px-3 py-2.5">Situação</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-200/80">
                        <?php foreach ($linhas as $linha):
                            [$rotulo, $classe] = $statusComparacao[$linha['status']] ?? $statusComparacao['igual'];
                            $folha = $linha['folha'];
                            $jornada = $linha['jornada'];
                            $tipoFolha = (string) ($folha['tipo'] ?? 'normal');
                            $tipoJornada = (string) ($jornada['tipo'] ?? 'normal');
                            $mostrarTipoFolha = $linha['status'] !== 'final_semana' && $tipoFolha !== 'normal';
                            $mostrarTipoJornada = $linha['status'] !== 'final_semana' && $tipoJornada !== 'normal';
                            $fmt = static function (array|null $registro): string {
                                if ($registro === null) {
                                    return '—';
                                }

                                $horas = [];
                                foreach (array_keys(RegistrarController::CAMPOS_BATIDA) as $campo) {
                                    $hora = RegistrarController::horaCurta($registro[$campo] ?? null);
                                    if ($hora !== null && $hora !== '') {
                                        $horas[] = $hora;
                                    }
                                }

                                return $horas === [] ? '—' : implode(' · ', $horas);
                            };
                        ?>
                            <tr>
                                <td class="whitespace-nowrap px-4 py-2.5 font-mono text-xs font-semibold text-zinc-900"><?= htmlspecialchars($linha['data_br']) ?></td>
                                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-zinc-600">
                                    <?php if ($mostrarTipoJornada): ?>
                                        <span class="mr-1 inline-flex items-center rounded-md px-1.5 py-0.5 font-sans text-[10px] font-semibold <?= $classesTipo[$tipoJornada] ?? $classesTipo['normal'] ?>"><?= htmlspecialchars($rotulosTipo[$tipoJornada] ?? $tipoJornada) ?></span>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($fmt($jornada)) ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-zinc-900">
                                    <?php if ($mostrarTipoFolha): ?>
                                        <span class="mr-1 inline-flex items-center rounded-md px-1.5 py-0.5 font-sans text-[10px] font-semibold <?= $classesTipo[$tipoFolha] ?? $classesTipo['normal'] ?>"><?= htmlspecialchars($rotulosTipo[$tipoFolha] ?? $tipoFolha) ?></span>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($fmt($folha)) ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-zinc-600">
                                    <?= $linha['minutos_jornada'] !== null ? RegistrarController::formatarMinutos((int) $linha['minutos_jornada']) : '—' ?>
                                    /
                                    <?= $linha['minutos_folha'] !== null ? RegistrarController::formatarMinutos((int) $linha['minutos_folha']) : '—' ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs <?= ($linha['diferencas']['total'] ?? 0) > 0 ? 'text-emerald-700' : (($linha['diferencas']['total'] ?? 0) < 0 ? 'text-red-600' : 'text-zinc-400') ?>">
                                    <?= $linha['diferencas']['total'] !== null ? RegistrarController::formatarMinutos((int) $linha['diferencas']['total'], true) : '—' ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5">
                                    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold ring-1 ring-inset <?= $classe ?>"><?= $rotulo ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>
    <?php endif; ?>
        <div class="flex flex-col-reverse gap-3 rounded-2xl border border-stone-200/90 bg-white p-5 shadow-2xs sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <p class="text-xs text-zinc-500">A comparação não altera o sistema. A inclusão só acontece depois da sua confirmação.</p>
            <div class="flex flex-col gap-2 sm:flex-row">
                <button type="submit" class="inline-flex cursor-pointer items-center justify-center rounded-xl border border-stone-300 bg-white px-5 py-2.5 text-sm font-bold text-zinc-800 shadow-2xs transition-colors hover:bg-stone-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2">
                    Comparar
                </button>
                <button type="submit" formaction="/ia/incluir" class="inline-flex cursor-pointer items-center justify-center rounded-xl bg-teal-700 px-5 py-2.5 text-sm font-bold text-white shadow-xs transition-colors hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2">
                    Incluir dados no sistema
                </button>
            </div>
        </div>
    </form>

</section>
