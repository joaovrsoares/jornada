<?php
declare(strict_types=1);

use App\Dominio\Jornada;
use App\Apresentacao\Ponto;


/** @var array<string, mixed> $item */
/** @var bool $ehHoje */
/** @var bool $mostrarAcoes */
/** @var string $mes */

$ts = strtotime((string) $item['data']);
$diaSem = Jornada::DIAS_SEMANA[(int) date('w', $ts)];
$camposCartao = is_array($item['campos_exibidos'] ?? null)
    ? $item['campos_exibidos']
    : array_keys(Ponto::CAMPOS_BATIDA_CURTOS);
$incompleto = ($item['situacao_marcacao'] ?? '') === 'incompleta';
$rotuloSaldo = $item['saldo_minutos'] === null
    ? ($incompleto ? 'Incompleto' : 'Aberto')
    : Jornada::formatarMinutos((int) $item['saldo_minutos'], true);
?>
<article class="rounded-xl border bg-surface shadow-2xs <?= $ehHoje ? 'border-accent/30' : 'border-line' ?>">
    <div class="px-4 py-3.5">
        <header class="flex flex-wrap items-start justify-between gap-2">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <strong class="font-mono text-sm font-bold text-ink tabular-nums"><?= htmlspecialchars(date('d/m/Y', $ts)) ?></strong>
                <span class="text-xs text-muted"><?= $diaSem ?></span>
                <?php if ($ehHoje): ?>
                    <span class="inline-flex items-center rounded-md bg-accent-soft px-1.5 py-0.5 text-xs font-semibold text-accent ring-1 ring-inset ring-accent/20">Hoje</span>
                <?php endif; ?>
                <span class="inline-flex items-center rounded-md px-1.5 py-0.5 text-xs font-medium <?= $item['classe_tipo'] ?>">
                    <?= htmlspecialchars($item['rotulo_tipo']) ?>
                </span>
            </div>
            <span
                class="inline-flex shrink-0 items-center rounded-md px-2 py-0.5 text-xs font-semibold <?= $item['classe_comprovacao'] ?>"
                title="<?= htmlspecialchars($item['texto_comprovacao']) ?>"
            >
                <?= htmlspecialchars($item['rotulo_comprovacao']) ?>
            </span>
        </header>

        <dl class="mt-3 grid <?= count($camposCartao) === 2 ? 'grid-cols-2' : 'grid-cols-4' ?> divide-x divide-line overflow-hidden rounded-lg border border-line bg-surface-muted">
            <?php foreach ($camposCartao as $campo):
                $rotuloCurto = Ponto::CAMPOS_BATIDA_CURTOS[$campo] ?? $campo;
            ?>
                <div class="min-w-0 px-2.5 py-2">
                    <dt class="truncate text-xs font-medium text-muted"><?= $rotuloCurto ?></dt>
                    <dd class="mt-0.5 font-mono text-sm font-semibold text-ink tabular-nums">
                        <?= Ponto::renderizarCelulaBatida($item, $campo) ?>
                    </dd>
                </div>
            <?php endforeach; ?>
        </dl>

        <?php if (!empty($item['observacao'])): ?>
            <p class="mt-2.5 text-xs leading-relaxed text-muted">
                <span class="font-medium text-ink-soft">Obs.:</span> <?= htmlspecialchars($item['observacao']) ?>
            </p>
        <?php endif; ?>

        <footer class="mt-3 flex flex-wrap items-center gap-2 <?= $mostrarAcoes ? 'justify-between' : '' ?>">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs text-muted">
                    <?= $incompleto && !empty($item['minutos_permanencia']) ? 'Permanência' : 'Trabalhado' ?>
                    <strong class="ml-1 font-mono text-xs font-semibold text-ink tabular-nums">
                        <?= Jornada::formatarMinutos((int) ($incompleto && !empty($item['minutos_permanencia']) ? $item['minutos_permanencia'] : $item['minutos_trabalhados'])) ?>
                    </strong>
                </span>
                <?php if (!empty($item['minutos_intervalo'])): ?>
                    <span class="text-xs text-muted">
                        Int. <strong class="font-mono font-semibold text-ink tabular-nums"><?= Jornada::formatarMinutos((int) $item['minutos_intervalo']) ?></strong>
                    </span>
                <?php endif; ?>
                <span class="inline-flex items-center rounded-md px-2 py-0.5 font-mono text-xs font-semibold tabular-nums <?= $item['classe_saldo'] ?>">
                    <?= $rotuloSaldo ?>
                </span>
            </div>

            <?php if ($mostrarAcoes): ?>
                <div class="ml-auto inline-flex items-center gap-1">
                    <?php $estilo = 'cartao'; require __DIR__ . '/acoes-registro.php'; ?>
                </div>
            <?php endif; ?>
        </footer>
    </div>
</article>
