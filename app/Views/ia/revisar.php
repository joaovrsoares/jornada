<?php
declare(strict_types=1);

use App\Core\Csrf;
use App\Dominio\Jornada;
use App\Apresentacao\Ponto;

/** @var array<string, mixed> $sessao */
/** @var array<int, array<string, mixed>> $dias */
/** @var array<int, string> $avisos */
/** @var array<int, string> $erros */
/** @var string $mes */
/** @var array<string, mixed>|null $comparacao */
/** @var array<string, mixed> $resumoExistente */
/** @var string $tipo */
/** @var string $voltar */

$nomeMes = Jornada::formatarMesAno($mes);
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

$rotulosTipo = Jornada::ROTULOS_TIPO;
$classesTipo = Ponto::CLASSES_TIPO;
$statusComparacao = [
    'igual' => ['Igual', 'bg-success-soft text-success-ink ring-success/20'],
    'divergente' => ['Divergente', 'bg-warning-soft text-warning-ink ring-warning/20'],
    'so_folha' => ['Só na folha', 'bg-info-soft text-info-ink ring-info/20'],
    'so_jornada' => ['Só no Jornada', 'bg-canvas text-ink-soft ring-line-strong'],
    'final_semana' => ['Final de semana', 'bg-canvas text-muted ring-line-strong'],
    'descanso_escala' => ['Descanso da escala', 'bg-canvas text-muted ring-line-strong'],
];
?>
<section class="space-y-5">
    <nav aria-label="Trilha de navegação" class="flex flex-wrap items-center gap-1.5 text-xs text-muted">
        <a href="<?= htmlspecialchars($voltar) ?>" class="inline-flex min-h-8 items-center rounded-sm font-medium text-ink-soft transition-colors hover:text-ink hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">
            <?= htmlspecialchars($origemLabel) ?>
        </a>
        <span aria-hidden="true">/</span>
        <a href="/ia/importar?tipo=<?= urlencode($ehDocumento ? 'documento' : 'folha') ?>&mes=<?= urlencode($mes) ?>&voltar=<?= urlencode($voltar) ?>" class="inline-flex min-h-8 items-center rounded-sm font-medium text-ink-soft transition-colors hover:text-ink hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">
            Leitura com IA
        </a>
        <span aria-hidden="true">/</span>
        <span class="font-semibold text-ink">Revisar</span>
    </nav>

    <?php if ($erros !== []): ?>
        <div role="alert" class="rounded-xl border border-danger-line border-l-4 border-l-danger bg-danger-soft px-4 py-3.5 text-sm text-danger-ink shadow-2xs">
            <strong class="block font-semibold">Revise antes de continuar:</strong>
            <ul class="mt-1 list-inside list-disc space-y-0.5">
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($problemas !== []): ?>
        <div role="alert" class="rounded-xl border border-warning-line border-l-4 border-l-amber-500 bg-warning-soft px-4 py-3.5 text-sm text-warning-ink shadow-2xs">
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
        <details class="group overflow-hidden rounded-xl border border-line bg-surface shadow-2xs">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3.5 text-sm text-ink-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent">
                <span class="flex items-center gap-2">
                    <strong class="text-xs font-semibold text-ink">Avisos da leitura</strong>
                    <span class="inline-flex items-center rounded-md bg-canvas px-1.5 py-0.5 text-xs font-semibold text-ink-soft"><?= count($avisos) ?></span>
                </span>
                <?= Ponto::icone('chevron', 'size-4 shrink-0 text-muted transition-transform duration-150 group-open:rotate-180') ?>
            </summary>
            <ul class="list-inside list-disc space-y-0.5 border-t border-line px-4 py-3 text-xs leading-relaxed text-ink-soft">
                <?php foreach ($avisos as $aviso): ?>
                    <li><?= htmlspecialchars($aviso) ?></li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

    <article class="overflow-hidden rounded-2xl border border-inverse-line bg-inverse text-white shadow-md">
        <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <h2 class="text-base font-bold tracking-tight text-white">Revisar leitura</h2>
                <p class="mt-1 text-xs text-faint">
                    <?= htmlspecialchars((string) ($sessao['arquivo'] ?? 'Folha enviada')) ?>
                    · <?= htmlspecialchars($origem) ?>
                    · <span class="font-mono"><?= htmlspecialchars($nomeMes) ?></span>
                </p>
            </div>

            <div class="flex items-center gap-2">
                <a href="<?= htmlspecialchars($voltar) ?>" class="inline-flex items-center justify-center rounded-lg border border-inverse-line bg-inverse-soft px-3 py-2 text-xs font-semibold text-inverse-muted transition-colors hover:bg-zinc-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500">
                    Voltar
                </a>
                <form method="post" action="/ia/descartar">
                    <?= Csrf::campo() ?>
                    <button type="submit" class="inline-flex cursor-pointer items-center justify-center rounded-lg border border-inverse-line bg-inverse-soft px-3 py-2 text-xs font-semibold text-inverse-muted transition-colors hover:bg-zinc-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500">
                        Recomeçar
                    </button>
                </form>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-px border-t border-inverse-line bg-inverse-soft sm:grid-cols-4">
            <div class="bg-inverse-strong px-4 py-3.5 sm:px-6">
                <span class="block text-xs font-medium text-faint">Dias e ocorrências</span>
                <p class="mt-0.5 font-mono text-xl font-bold text-white tabular-nums"><?= count($dias) ?></p>
            </div>
            <div class="bg-inverse-strong px-4 py-3.5 sm:px-6">
                <span class="block text-xs font-medium text-faint">Já existem</span>
                <p class="mt-0.5 font-mono text-xl font-bold text-white tabular-nums"><?= $diasExistentes ?></p>
            </div>
            <div class="bg-inverse-strong px-4 py-3.5 sm:px-6">
                <span class="block text-xs font-medium text-faint">Fotos a remover</span>
                <p class="mt-0.5 font-mono text-xl font-bold <?= $fotosRemovidas > 0 ? 'text-amber-300' : 'text-white' ?> tabular-nums"><?= $fotosRemovidas ?></p>
            </div>
            <div class="bg-inverse-strong px-4 py-3.5 sm:px-6">
                <span class="block text-xs font-medium text-faint">Mês</span>
                <p class="mt-0.5 font-mono text-sm font-bold text-white"><?= htmlspecialchars($nomeMes) ?></p>
            </div>
        </div>
    </article>

    <form id="form-ia-revisao" method="post" action="/ia/comparar" data-ia-revisao class="space-y-4">
        <?= Csrf::campo() ?>
        <input type="hidden" name="revisao_form" value="1">

        <article class="overflow-hidden rounded-2xl border border-line bg-surface shadow-2xs">
            <div class="flex flex-col gap-3 border-b border-line px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <div>
                    <h3 class="text-sm font-bold tracking-tight text-ink">Dias e ocorrências</h3>
                    <p class="mt-0.5 text-xs text-muted">Corrija, adicione ou remova dias antes de comparar ou incluir. Feriados, folgas, faltas, atestados e férias podem ficar sem horários.</p>
                </div>
                <button
                    type="button"
                    data-adicionar-dia
                    class="inline-flex shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-line-strong bg-surface px-3 py-2 text-xs font-semibold text-ink-soft shadow-2xs transition-colors hover:bg-surface-muted"
                >
                    + Adicionar dia
                </button>
            </div>

            <p class="px-5 pb-2 text-xs text-muted lg:hidden">Deslize a tabela para os lados para ver todos os campos.</p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[60rem] border-collapse text-sm">
                    <caption class="sr-only">Dias e ocorrências da leitura</caption>
                    <thead class="bg-surface-muted text-left text-xs font-semibold text-muted">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">Data</th>
                            <th scope="col" class="px-3 py-2.5">Tipo</th>
                            <th scope="col" class="px-3 py-2.5">Entrada</th>
                            <th scope="col" class="px-3 py-2.5">Saída int.</th>
                            <th scope="col" class="px-3 py-2.5">Retorno</th>
                            <th scope="col" class="px-3 py-2.5">Saída</th>
                            <th scope="col" class="px-3 py-2.5">Situação</th>
                            <th scope="col" class="px-3 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line" data-linhas-dias data-proximo-indice="<?= count($dias) ?>">
                        <?php foreach ($dias as $indice => $dia):
                            $data = (string) ($dia['data'] ?? '');
                            $rotuloData = $data !== '' ? 'de ' . date('d/m/Y', strtotime($data)) : 'do novo dia';
                            $tipoDia = (string) ($dia['tipo'] ?? 'normal');
                            $existente = $data !== '' ? ($existentes[$data] ?? null) : null;
                            $tipoExistente = $existente !== null ? (string) ($existente['tipo'] ?? 'normal') : 'normal';
                            $temProblema = !empty($dia['problemas']) || $data === '';
                            $situacao = $temProblema ? 'Revisar' : ($existente !== null ? 'Já existe' : 'Novo');
                            $classeSituacao = $temProblema
                                ? 'bg-warning-soft text-warning-ink ring-warning/20'
                                : ($existente !== null ? 'bg-info-soft text-info-ink ring-info/20' : 'bg-success-soft text-success-ink ring-success/20');
                        ?>
                            <tr data-linha-dia>
                                <td class="px-4 py-2.5">
                                    <input type="date" name="dias[<?= (int) $indice ?>][data]" value="<?= htmlspecialchars($data) ?>" aria-label="Data <?= htmlspecialchars($rotuloData) ?>" class="block w-36 rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 font-mono text-xs text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/15">
                                </td>
                                <td class="px-3 py-2.5">
                                    <select name="dias[<?= (int) $indice ?>][tipo]" aria-label="Tipo <?= htmlspecialchars($rotuloData) ?>" class="block w-32 rounded-lg border border-line-strong bg-surface px-2 py-1.5 text-xs font-medium text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/15">
                                        <?php foreach ($rotulosTipo as $valorTipo => $rotuloTipo): ?>
                                            <option value="<?= htmlspecialchars($valorTipo) ?>" <?= $tipoDia === $valorTipo ? 'selected' : '' ?>><?= htmlspecialchars($rotuloTipo) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td class="px-3 py-2.5">
                                    <input type="time" step="60" name="dias[<?= (int) $indice ?>][entrada]" value="<?= htmlspecialchars((string) ($dia['entrada'] ?? '')) ?>" aria-label="Entrada <?= htmlspecialchars($rotuloData) ?>" class="block w-28 rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 font-mono text-xs text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/15">
                                </td>
                                <td class="px-3 py-2.5">
                                    <input type="time" step="60" name="dias[<?= (int) $indice ?>][saida_intervalo]" value="<?= htmlspecialchars((string) ($dia['saida_intervalo'] ?? '')) ?>" aria-label="Saída para intervalo <?= htmlspecialchars($rotuloData) ?>" class="block w-28 rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 font-mono text-xs text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/15">
                                </td>
                                <td class="px-3 py-2.5">
                                    <input type="time" step="60" name="dias[<?= (int) $indice ?>][retorno_intervalo]" value="<?= htmlspecialchars((string) ($dia['retorno_intervalo'] ?? '')) ?>" aria-label="Retorno do intervalo <?= htmlspecialchars($rotuloData) ?>" class="block w-28 rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 font-mono text-xs text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/15">
                                </td>
                                <td class="px-3 py-2.5">
                                    <input type="time" step="60" name="dias[<?= (int) $indice ?>][saida]" value="<?= htmlspecialchars((string) ($dia['saida'] ?? '')) ?>" aria-label="Saída <?= htmlspecialchars($rotuloData) ?>" class="block w-28 rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 font-mono text-xs text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/15">
                                </td>
                                <td class="px-3 py-2.5">
                                    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold ring-1 ring-inset <?= $classeSituacao ?>"><?= $situacao ?></span>
                                    <?php if ($existente !== null && $tipoExistente !== 'normal'): ?>
                                        <span class="ml-1 inline-flex items-center rounded-md px-1.5 py-0.5 text-xs font-semibold <?= $classesTipo[$tipoExistente] ?? $classesTipo['normal'] ?>"><?= htmlspecialchars($rotulosTipo[$tipoExistente] ?? $tipoExistente) ?></span>
                                    <?php endif; ?>
                                    <?php if ($existente !== null && (int) ($existente['fotos_total'] ?? 0) > 0): ?>
                                        <span class="ml-1 inline-flex items-center rounded-md bg-canvas px-1.5 py-0.5 text-xs font-semibold text-ink-soft"><?= (int) $existente['fotos_total'] ?> foto(s)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2.5 text-right">
                                    <button type="button" data-remover-dia class="cursor-pointer rounded-lg px-2 py-1 text-xs font-semibold text-danger-ink transition-colors hover:bg-danger-soft" aria-label="Remover este dia">Remover</button>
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
                    <input type="date" name="dias[__INDICE__][data]" aria-label="Data do novo dia" class="block w-36 rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 font-mono text-xs text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/15">
                </td>
                <td class="px-3 py-2.5">
                    <select name="dias[__INDICE__][tipo]" aria-label="Tipo do novo dia" class="block w-32 rounded-lg border border-line-strong bg-surface px-2 py-1.5 text-xs font-medium text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/15">
                        <?php foreach ($rotulosTipo as $valorTipo => $rotuloTipo): ?>
                            <option value="<?= htmlspecialchars($valorTipo) ?>" <?= $valorTipo === 'normal' ? 'selected' : '' ?>><?= htmlspecialchars($rotuloTipo) ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td class="px-3 py-2.5">
                    <input type="time" step="60" name="dias[__INDICE__][entrada]" aria-label="Entrada do novo dia" class="block w-28 rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 font-mono text-xs text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/15">
                </td>
                <td class="px-3 py-2.5">
                    <input type="time" step="60" name="dias[__INDICE__][saida_intervalo]" aria-label="Saída para intervalo do novo dia" class="block w-28 rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 font-mono text-xs text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/15">
                </td>
                <td class="px-3 py-2.5">
                    <input type="time" step="60" name="dias[__INDICE__][retorno_intervalo]" aria-label="Retorno do intervalo do novo dia" class="block w-28 rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 font-mono text-xs text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/15">
                </td>
                <td class="px-3 py-2.5">
                    <input type="time" step="60" name="dias[__INDICE__][saida]" aria-label="Saída do novo dia" class="block w-28 rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 font-mono text-xs text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/15">
                </td>
                <td class="px-3 py-2.5">
                    <span class="inline-flex items-center rounded-md bg-warning-soft px-2 py-0.5 text-xs font-semibold text-warning-ink ring-1 ring-inset ring-warning/20">Revisar</span>
                </td>
                <td class="px-3 py-2.5 text-right">
                    <button type="button" data-remover-dia class="cursor-pointer rounded-lg px-2 py-1 text-xs font-semibold text-danger-ink transition-colors hover:bg-danger-soft">Remover</button>
                </td>
            </tr>
        </template>

        <?php if ($diasExistentes > 0 || $fotosRemovidas > 0): ?>
            <article class="rounded-2xl border border-warning-line bg-warning-soft/70 p-5 shadow-2xs sm:p-6">
                <h3 class="text-sm font-bold text-warning-ink">Atualização de dias existentes</h3>
                <p class="mt-1 text-xs leading-relaxed text-warning-ink">
                    <?= $diasExistentes ?> dia(s) já existem no Jornada e serão atualizados com os horários revisados.
                    <?php if ($fotosRemovidas > 0): ?>
                        <?= $fotosRemovidas ?> comprovante(s) antigo(s) serão removidos porque o horário daquele campo mudou.
                    <?php endif; ?>
                </p>
                <label class="mt-3 flex cursor-pointer items-start gap-2.5 text-xs leading-relaxed text-warning-ink">
                    <input type="checkbox" name="confirmar_substituicao" value="1" class="mt-0.5 size-4 shrink-0 cursor-pointer rounded border-warning-line text-warning-ink focus:ring-warning">
                    <span>Entendi que os dias existentes serão atualizados e que comprovantes incompatíveis serão removidos.</span>
                </label>
            </article>
        <?php endif; ?>


    <?php if ($comparacao !== null): ?>
        <?php
        $totais = $comparacao['totais'];
        $linhas = $comparacao['linhas'];
        ?>
        <article class="overflow-hidden rounded-2xl border border-line bg-surface shadow-2xs">
            <div class="border-b border-line px-5 py-4 sm:px-6">
                <h3 class="text-sm font-bold tracking-tight text-ink">Confronto com o Jornada</h3>
                <p class="mt-0.5 text-xs text-muted">Nada foi alterado. Confira as diferenças antes de incluir.</p>
            </div>

            <div class="grid grid-cols-2 gap-px border-b border-line bg-line lg:grid-cols-4">
                <div class="bg-surface-muted px-4 py-3.5 sm:px-6">
                    <span class="block text-xs font-medium text-muted">Total na folha</span>
                    <p class="mt-0.5 font-mono text-lg font-bold text-ink tabular-nums"><?= Jornada::formatarMinutos((int) $totais['total_folha']) ?></p>
                </div>
                <div class="bg-surface-muted px-4 py-3.5 sm:px-6">
                    <span class="block text-xs font-medium text-muted">Total no Jornada</span>
                    <p class="mt-0.5 font-mono text-lg font-bold text-ink tabular-nums"><?= Jornada::formatarMinutos((int) $totais['total_jornada']) ?></p>
                </div>
                <div class="bg-surface-muted px-4 py-3.5 sm:px-6">
                    <span class="block text-xs font-medium text-muted">Diferença de horas</span>
                    <p class="mt-0.5 font-mono text-lg font-bold tabular-nums <?= $totais['diferenca_total'] > 0 ? 'text-success-ink' : ($totais['diferenca_total'] < 0 ? 'text-danger' : 'text-ink') ?>"><?= Jornada::formatarMinutos((int) $totais['diferenca_total'], true) ?></p>
                </div>
                <div class="bg-surface-muted px-4 py-3.5 sm:px-6">
                    <span class="block text-xs font-medium text-muted">Diferença de saldo</span>
                    <p class="mt-0.5 font-mono text-lg font-bold tabular-nums <?= $totais['diferenca_saldo'] > 0 ? 'text-success-ink' : ($totais['diferenca_saldo'] < 0 ? 'text-danger' : 'text-ink') ?>"><?= Jornada::formatarMinutos((int) $totais['diferenca_saldo'], true) ?></p>
                </div>
            </div>

            <div class="flex flex-wrap gap-x-4 gap-y-1 border-b border-line px-5 py-3 text-xs text-muted sm:px-6">
                <span><strong class="font-semibold text-ink-soft"><?= (int) $totais['dias_folha'] ?></strong> dias na folha</span>
                <span><strong class="font-semibold text-ink-soft"><?= (int) $totais['dias_jornada'] ?></strong> dias no Jornada</span>
                <?php if (isset($totais['total_previsto'])): ?>
                    <span>Previsto: <strong class="font-mono font-semibold text-ink-soft"><?= Jornada::formatarMinutos((int) $totais['total_previsto']) ?></strong></span>
                <?php endif; ?>
                <span><strong class="font-semibold text-warning-ink"><?= (int) $totais['divergentes'] ?></strong> divergentes</span>
                <span><strong class="font-semibold text-sky-700"><?= (int) $totais['so_folha'] ?></strong> só na folha</span>
                <span><strong class="font-semibold text-ink-soft"><?= (int) $totais['so_jornada'] ?></strong> só no Jornada</span>
                <?php if (!empty($totais['incompletos_jornada']) || !empty($totais['incompletos_folha'])): ?>
                    <span class="font-semibold text-warning-ink">
                        Incompletos: <?= (int) ($totais['incompletos_jornada'] ?? 0) ?> Jornada / <?= (int) ($totais['incompletos_folha'] ?? 0) ?> folha
                    </span>
                <?php endif; ?>
            </div>
            <?php if (!empty($comparacao['vigencias']) && is_array($comparacao['vigencias'])): ?>
                <div class="border-b border-line bg-surface-muted/60 px-5 py-2 text-xs text-muted sm:px-6">
                    <span class="font-semibold text-ink-soft">Vigência aplicada:</span>
                    <?= htmlspecialchars(implode(' · ', $comparacao['vigencias'])) ?>
                </div>
            <?php endif; ?>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[54rem] border-collapse text-sm">
                    <caption class="sr-only">Confronto com o Jornada</caption>
                    <thead class="bg-surface-muted text-left text-xs font-semibold text-muted">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">Data</th>
                            <th scope="col" class="px-3 py-2.5">Jornada</th>
                            <th scope="col" class="px-3 py-2.5">Folha enviada</th>
                            <th scope="col" class="px-3 py-2.5">Horas</th>
                            <th scope="col" class="px-3 py-2.5">Diferença</th>
                            <th scope="col" class="px-3 py-2.5">Situação</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <?php foreach ($linhas as $linha):
                            [$rotulo, $classe] = $statusComparacao[$linha['status']] ?? $statusComparacao['igual'];
                            $folha = $linha['folha'];
                            $jornada = $linha['jornada'];
                            $tipoFolha = (string) ($folha['tipo'] ?? 'normal');
                            $tipoJornada = (string) ($jornada['tipo'] ?? 'normal');
                            $mostrarTipoFolha = !in_array($linha['status'], ['final_semana', 'descanso_escala'], true) && $tipoFolha !== 'normal';
                            $mostrarTipoJornada = !in_array($linha['status'], ['final_semana', 'descanso_escala'], true) && $tipoJornada !== 'normal';
                            $fmt = static function (array|null $registro): string {
                                if ($registro === null) {
                                    return '—';
                                }

                                $horas = [];
                                foreach (array_keys(Jornada::CAMPOS_BATIDA) as $campo) {
                                    $hora = Jornada::horaCurta($registro[$campo] ?? null);
                                    if ($hora !== null && $hora !== '') {
                                        $horas[] = $hora;
                                    }
                                }

                                return $horas === [] ? '—' : implode(' · ', $horas);
                            };
                        ?>
                            <tr>
                                <td class="whitespace-nowrap px-4 py-2.5 font-mono text-xs font-semibold text-ink"><?= htmlspecialchars($linha['data_br']) ?></td>
                                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-ink-soft">
                                    <?php if ($mostrarTipoJornada): ?>
                                        <span class="mr-1 inline-flex items-center rounded-md px-1.5 py-0.5 font-sans text-xs font-semibold <?= $classesTipo[$tipoJornada] ?? $classesTipo['normal'] ?>"><?= htmlspecialchars($rotulosTipo[$tipoJornada] ?? $tipoJornada) ?></span>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($fmt($jornada)) ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-ink">
                                    <?php if ($mostrarTipoFolha): ?>
                                        <span class="mr-1 inline-flex items-center rounded-md px-1.5 py-0.5 font-sans text-xs font-semibold <?= $classesTipo[$tipoFolha] ?? $classesTipo['normal'] ?>"><?= htmlspecialchars($rotulosTipo[$tipoFolha] ?? $tipoFolha) ?></span>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($fmt($folha)) ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-ink-soft">
                                    <?= $linha['minutos_jornada'] !== null ? Jornada::formatarMinutos((int) $linha['minutos_jornada']) : '—' ?>
                                    /
                                    <?= $linha['minutos_folha'] !== null ? Jornada::formatarMinutos((int) $linha['minutos_folha']) : '—' ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs <?= ($linha['diferencas']['total'] ?? 0) > 0 ? 'text-success-ink' : (($linha['diferencas']['total'] ?? 0) < 0 ? 'text-danger' : 'text-faint') ?>">
                                    <?= $linha['diferencas']['total'] !== null ? Jornada::formatarMinutos((int) $linha['diferencas']['total'], true) : '—' ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5">
                                    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold ring-1 ring-inset <?= $classe ?>"><?= $rotulo ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>
    <?php endif; ?>
        <div class="flex flex-col-reverse gap-3 rounded-2xl border border-line bg-surface p-5 shadow-2xs sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <p class="text-xs text-muted">A comparação não altera o sistema. A inclusão só acontece depois da sua confirmação.</p>
            <div class="flex flex-col gap-2 sm:flex-row">
                <button type="submit" class="inline-flex cursor-pointer items-center justify-center rounded-xl border border-line-strong bg-surface px-5 py-2.5 text-sm font-bold text-ink shadow-2xs transition-colors hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2">
                    Comparar
                </button>
                <button type="submit" formaction="/ia/incluir" class="inline-flex cursor-pointer items-center justify-center rounded-xl bg-accent px-5 py-2.5 text-sm font-bold text-on-accent shadow-xs transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2">
                    Incluir dados no sistema
                </button>
            </div>
        </div>
    </form>

</section>
