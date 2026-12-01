<?php
declare(strict_types=1);

use App\Dominio\Jornada;

/** @var array<int, array<string, mixed>> $historico */
$historico = $historico ?? [];

if ($historico === []) {
    return;
}

$rotulosAcao = ['criado' => 'Criado', 'atualizado' => 'Atualizado', 'excluido' => 'Excluído'];
$rotulosOrigem = ['manual' => 'Manual', 'ia' => 'Leitura com IA', 'sistema' => 'Sistema'];
$rotulosCampo = Jornada::CAMPOS_BATIDA + ['tipo' => 'Tipo', 'observacao' => 'Observação'];

$formatarValor = static function (string $campo, mixed $valor): string {
    if (str_starts_with($campo, 'foto_')) {
        return $valor !== null && $valor !== '' ? 'anexada' : 'removida';
    }

    if ($valor === null || $valor === '') {
        return '—';
    }

    if (array_key_exists($campo, Jornada::CAMPOS_BATIDA)) {
        return Jornada::horaCurta((string) $valor);
    }

    if ($campo === 'tipo') {
        return Jornada::ROTULOS_TIPO[(string) $valor] ?? (string) $valor;
    }

    return (string) $valor;
};
?>
<details class="group mt-5 overflow-hidden rounded-2xl border border-line bg-surface shadow-2xs print:hidden">
    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-4 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent sm:px-6">
        <div>
            <span class="block text-sm font-bold text-ink">Histórico do dia</span>
            <span class="mt-0.5 block text-xs text-muted">Últimas alterações registradas neste dia, com origem e valores.</span>
        </div>
        <span class="inline-flex shrink-0 items-center rounded-md bg-canvas px-2 py-0.5 font-mono text-xs font-semibold text-ink-soft ring-1 ring-inset ring-line">
            <?= count($historico) ?>
        </span>
    </summary>

    <ol class="divide-y divide-line border-t border-line">
        <?php foreach ($historico as $entrada):
            $antes = json_decode((string) ($entrada['dados_antes'] ?? ''), true) ?: [];
            $depois = json_decode((string) ($entrada['dados_depois'] ?? ''), true) ?: [];
            $campos = array_unique(array_merge(array_keys($antes), array_keys($depois)));
            $mudancas = [];

            foreach ($campos as $campo) {
                $valorAntes = $antes[$campo] ?? null;
                $valorDepois = $depois[$campo] ?? null;

                if ((string) $valorAntes === (string) $valorDepois) {
                    continue;
                }

                $mudancas[] = [
                    'rotulo' => $rotulosCampo[$campo] ?? (str_starts_with($campo, 'foto_') ? 'Foto' : $campo),
                    'antes' => $formatarValor($campo, $valorAntes),
                    'depois' => $formatarValor($campo, $valorDepois),
                ];
            }

            $acao = (string) ($entrada['acao'] ?? '');
            $origem = (string) ($entrada['origem'] ?? '');
            $classeAcao = match ($acao) {
                'criado' => 'text-success-ink',
                'excluido' => 'text-danger-ink',
                default => 'text-info-ink',
            };
        ?>
            <li class="px-5 py-3.5 sm:px-6">
                <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-xs">
                    <strong class="font-semibold <?= $classeAcao ?>"><?= htmlspecialchars($rotulosAcao[$acao] ?? $acao) ?></strong>
                    <span class="text-faint" aria-hidden="true">·</span>
                    <span class="text-muted"><?= htmlspecialchars($rotulosOrigem[$origem] ?? $origem) ?></span>
                    <span class="text-faint" aria-hidden="true">·</span>
                    <span class="font-mono tabular-nums text-muted"><?= htmlspecialchars((string) ($entrada['criado_em_br'] ?? '')) ?></span>
                </div>

                <?php if ($mudancas === []): ?>
                    <p class="mt-1.5 text-xs text-muted">Sem mudança de campos.</p>
                <?php else: ?>
                    <ul class="mt-1.5 space-y-1">
                        <?php foreach ($mudancas as $mudanca): ?>
                            <li class="flex flex-wrap items-baseline gap-x-1.5 text-xs text-ink-soft">
                                <span class="font-medium"><?= htmlspecialchars($mudanca['rotulo']) ?>:</span>
                                <span class="font-mono tabular-nums"><?= htmlspecialchars($mudanca['antes']) ?></span>
                                <span class="text-faint" aria-hidden="true">→</span>
                                <span class="font-mono font-semibold tabular-nums text-ink"><?= htmlspecialchars($mudanca['depois']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</details>
