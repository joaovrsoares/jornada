<?php
declare(strict_types=1);

use App\Dominio\Jornada;
use App\Apresentacao\Ponto;


$classesComprovacaoEscuro = Ponto::CLASSES_COMPROVACAO_ESCURO;
$classesPasso = [
    'preenchida' => 'border-inverse-line bg-inverse-soft/90 text-white',
    'proxima' => 'border-teal-400 bg-teal-950/60 text-white ring-1 ring-teal-400/40',
    'pendente' => 'border-inverse-line bg-inverse/60 text-inverse-muted',
];
$tsAlvo = strtotime($registroAtual['data']);
$diaAnterior = date('Y-m-d', strtotime($registroAtual['data'] . ' -1 day'));
$proximoDia = date('Y-m-d', strtotime($registroAtual['data'] . ' +1 day'));
$statusDia = Jornada::statusComprovacao($registroAtual);
$editandoDia = $modo === 'completo';
$urlBaseDia = $editandoDia ? '/jornada/editar' : '/registrar';
$classeBadgeDia = $classesComprovacaoEscuro[$statusDia['status']] ?? $classesComprovacaoEscuro['isento'];
$dataParam = urlencode($registroAtual['data']);
$urlMeuMes = '/jornada?mes=' . urlencode(substr($registroAtual['data'], 0, 7));
$jsonMapaCalendario = Ponto::jsonMapaCalendario($mapaCalendario ?? []);
$tipoDia = (string) ($registroAtual['tipo'] ?? 'normal');
$ehOcorrencia = $tipoDia !== 'normal';
$rotuloTipoDia = Jornada::ROTULOS_TIPO[$tipoDia] ?? $tipoDia;
$classeTipoDiaEscuro = Ponto::CLASSES_TIPO_ESCURO[$tipoDia] ?? Ponto::CLASSES_TIPO_ESCURO['normal'];
$temHorarioDia = false;
foreach (array_keys($camposBatida) as $campoDia) {
    $temHorarioDia = $temHorarioDia || !empty($registroAtual[$campoDia]);
}
$diaDireto = count($camposBatida) === 2
    || (!empty($registroAtual['entrada'])
        && !empty($registroAtual['saida'])
        && empty($registroAtual['saida_intervalo'])
        && empty($registroAtual['retorno_intervalo']));
$diaEscala = $diaEscala ?? [];
$ultimoDiaBloco = $ultimoDiaBloco ?? Jornada::ehUltimoDiaUtilDaSemana($registroAtual['data']);
$plantaoNoturnoAberto = $plantaoNoturnoAberto ?? null;
?>
<section class="space-y-5">
    <?php if (!empty($ia_sucesso)): ?>
        <p role="status" class="rounded-xl border border-success-line border-l-4 border-l-success bg-success-soft px-4 py-3.5 text-sm font-medium text-success-ink shadow-2xs">
            <?= htmlspecialchars((string) $ia_sucesso) ?>
        </p>
    <?php endif; ?>

    <?php if (!empty($erro)): ?>
        <p role="alert" class="rounded-xl border border-danger-line border-l-4 border-l-danger bg-danger-soft px-4 py-3.5 text-sm font-medium text-danger-ink shadow-2xs">
            <?= htmlspecialchars($erro) ?>
        </p>
    <?php elseif (!empty($ocorrencia)): ?>
        <p role="status" class="rounded-xl border border-success-line border-l-4 border-l-success bg-success-soft px-4 py-3.5 text-sm font-medium text-success-ink shadow-2xs">
            <?= htmlspecialchars($ocorrencia) ?>
        </p>
    <?php elseif (!empty($foto_removida)): ?>
        <p role="status" class="rounded-xl border border-success-line border-l-4 border-l-success bg-success-soft px-4 py-3.5 text-sm font-medium text-success-ink shadow-2xs">
            Foto de <?= htmlspecialchars($foto_removida) ?> removida. O horário da batida foi mantido.
        </p>
    <?php elseif (!empty($batida_removida)): ?>
        <p role="status" class="rounded-xl border border-success-line border-l-4 border-l-success bg-success-soft px-4 py-3.5 text-sm font-medium text-success-ink shadow-2xs">
            Batida de <?= htmlspecialchars((string) $batida_removida) ?> removida.
        </p>
    <?php elseif (!empty($salvo)): ?>
        <p role="status" class="rounded-xl border border-success-line border-l-4 border-l-success bg-success-soft px-4 py-3.5 text-sm font-medium text-success-ink shadow-2xs">
            Ponto salvo para <?= htmlspecialchars(date('d/m/Y', $tsAlvo)) ?>.
        </p>
    <?php endif; ?>

    <?php if ($registroAtual['data'] > $hoje): ?>
        <p class="rounded-xl border border-warning-line border-l-4 border-l-amber-500 bg-warning-soft px-4 py-3.5 text-sm font-medium text-warning-ink shadow-2xs">
            Data no futuro (<?= htmlspecialchars(date('d/m/Y', $tsAlvo)) ?>). O lançamento é permitido, mas confira a data antes de salvar.
        </p>
    <?php endif; ?>

    <?php if ($plantaoNoturnoAberto !== null): ?>
        <div class="flex flex-col gap-2 rounded-xl border border-info-line border-l-4 border-l-info bg-info-soft px-4 py-3.5 text-sm text-info-ink shadow-2xs sm:flex-row sm:items-center sm:justify-between">
            <span>
                Plantão noturno iniciado em <strong class="font-mono"><?= htmlspecialchars($plantaoNoturnoAberto['data_br']) ?></strong> às <strong class="font-mono"><?= htmlspecialchars($plantaoNoturnoAberto['entrada']) ?></strong> ainda está em aberto.
            </span>
            <a
                href="/registrar?data=<?= urlencode($plantaoNoturnoAberto['data']) ?>"
                class="inline-flex shrink-0 items-center justify-center rounded-lg bg-accent px-3 py-1.5 text-xs font-bold text-on-accent hover:bg-accent-hover"
            >
                Concluir saída do plantão de ontem →
            </a>
        </div>
    <?php endif; ?>

    <?php if ($editandoDia): ?>
        <nav aria-label="Trilha de navegação" class="flex flex-wrap items-center gap-1.5 text-xs text-muted">
            <a
                href="<?= $urlMeuMes ?>"
                class="rounded-sm font-medium text-ink-soft transition-colors hover:text-ink hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
            >
                Meu mês
            </a>
            <span aria-hidden="true">/</span>
            <span class="font-semibold text-ink">Editando dia <?= date('d/m/Y', $tsAlvo) ?></span>
        </nav>
    <?php endif; ?>

    <?php if ($registroAtual['data'] !== $hoje): ?>
        <div class="flex flex-wrap items-center justify-end gap-2">
            <a
                id="link-meu-mes-data"
                href="<?= $urlMeuMes ?>"
                class="inline-flex h-10 items-center justify-center rounded-lg border border-line-strong bg-surface px-3 text-xs font-semibold text-ink-soft shadow-2xs transition-colors hover:bg-surface-muted hover:text-ink"
            >
                Ver no Meu mês
            </a>
            <a
                href="<?= $urlBaseDia ?>"
                class="inline-flex h-10 items-center justify-center rounded-lg bg-accent px-3 text-xs font-semibold text-on-accent transition-colors hover:bg-accent-hover"
            >
                Ir para hoje
            </a>
        </div>
    <?php endif; ?>

    <article class="overflow-hidden rounded-2xl border border-line bg-surface shadow-xs">
        <header
            class="bg-inverse px-5 py-5 text-white sm:px-6"
            id="widget-calendario"
            data-escopo="dia"
            data-rota-base="<?= $urlBaseDia ?>"
            data-data-selecionada="<?= htmlspecialchars($registroAtual['data']) ?>"
            data-mes-selecionado="<?= htmlspecialchars(substr($registroAtual['data'], 0, 7)) ?>"
            data-hoje="<?= htmlspecialchars($hoje) ?>"
            data-registros="<?= $jsonMapaCalendario ?>"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="font-mono text-xs font-medium text-teal-400">
                            <?php if ($editandoDia): ?>
                                <span id="rotulo-data-selecionada"><?= !empty($registroAtual['id']) ? 'EDITANDO DIA' : 'LANÇANDO DIA' ?></span>
                            <?php else: ?>
                                <span id="rotulo-data-selecionada"><?= $registroAtual['data'] === $hoje ? 'HOJE' : 'DATA SELECIONADA' ?></span>
                            <?php endif; ?>
                        </span>
                        <span class="text-ink-soft" aria-hidden="true">·</span>
                        <span id="dia-semana-selecionado" class="text-xs text-inverse-muted"><?= Jornada::DIAS_SEMANA_COMPLETOS[(int) date('w', $tsAlvo)] ?></span>
                        <?php if ($ehOcorrencia): ?>
                            <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold <?= $classeTipoDiaEscuro ?>">
                                <?= htmlspecialchars($rotuloTipoDia) ?>
                            </span>
                        <?php elseif ($statusDia['batidas'] > 0): ?>
                            <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold <?= $classeBadgeDia ?>">
                                <?= htmlspecialchars($statusDia['rotulo']) ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="mt-2 flex flex-wrap items-center gap-1.5">
                        <a
                            id="link-dia-anterior"
                            href="<?= $urlBaseDia ?>?data=<?= urlencode($diaAnterior) ?>"
                            class="inline-flex size-9 items-center justify-center rounded-xl border font-mono text-base font-bold transition-colors focus:outline-none focus-visible:ring-2 border-inverse-line bg-inverse-soft/90 text-inverse-muted hover:border-inverse-line hover:bg-zinc-700 hover:text-white focus-visible:ring-teal-500"
                            title="Dia anterior (<?= htmlspecialchars(date('d/m/Y', strtotime($diaAnterior))) ?>)"
                            aria-label="Dia anterior"
                        >
                            ‹
                        </a>

                        <button
                            type="button"
                            id="btn-calendario"
                            aria-expanded="false"
                            aria-controls="painel-calendario"
                            class="inline-flex h-9 cursor-pointer items-center gap-2.5 rounded-xl border px-3.5 font-mono text-base font-bold tracking-tight tabular-nums transition-colors focus:outline-none focus-visible:ring-2 sm:text-lg border-inverse-line bg-inverse-soft/90 text-white hover:border-teal-500/60 hover:bg-inverse-soft focus-visible:ring-teal-500"
                            title="Abrir calendário para escolher outra data"
                        >
                            <?= Ponto::icone('calendario', 'size-4 text-teal-400') ?>
                            <span id="data-selecionada-texto"><?= htmlspecialchars(date('d/m/Y', $tsAlvo)) ?></span>
                            <?= Ponto::icone('chevron', 'size-4 transition-transform duration-150 text-faint', ['id' => 'icone-calendario-seta']) ?>
                        </button>

                        <a
                            id="link-proximo-dia"
                            href="<?= $urlBaseDia ?>?data=<?= urlencode($proximoDia) ?>"
                            class="inline-flex size-9 items-center justify-center rounded-xl border font-mono text-base font-bold transition-colors focus:outline-none focus-visible:ring-2 border-inverse-line bg-inverse-soft/90 text-inverse-muted hover:border-inverse-line hover:bg-zinc-700 hover:text-white focus-visible:ring-teal-500"
                            title="Próximo dia (<?= htmlspecialchars(date('d/m/Y', strtotime($proximoDia))) ?>)"
                            aria-label="Próximo dia"
                        >
                            ›
                        </a>
                    </div>
                </div>

            </div>

            <?php require __DIR__ . '/../layouts/calendario-painel.php'; ?>

            <?php if ($modo === 'individual'): ?>
                <?php if ($ehOcorrencia): ?>
                    <div class="mt-5 rounded-xl border border-inverse-line bg-inverse-soft/90 px-4 py-3">
                        <strong class="block text-sm font-bold text-white">Dia marcado como <?= htmlspecialchars($rotuloTipoDia) ?></strong>
                        <span class="mt-0.5 block text-xs text-faint">Nenhum horário é esperado neste dia — o lançamento entra no espelho sem batidas.</span>
                    </div>
                <?php else: ?>
                <div class="mt-5 grid grid-cols-2 gap-2.5 <?= $diaDireto ? 'sm:grid-cols-2' : 'sm:grid-cols-4' ?>" role="group" aria-label="Andamento do dia">
                    <?php
                    $indicePasso = 1;
                    foreach ($camposBatida as $campo => $rotulo):
                        if ($diaDireto && in_array($campo, ['saida_intervalo', 'retorno_intervalo'], true)) {
                            continue;
                        }
                        $valor = Jornada::horaCurta($registroAtual[$campo] ?? null);
                        $temFoto = !empty($registroAtual['foto_' . $campo]);
                        $estado = $valor !== '' ? 'preenchida' : ($proximaBatida === $campo ? 'proxima' : 'pendente');
                        $classeCardPasso = $classesPasso[$estado];
                        $urlFoto = '/comprovante?data=' . urlencode($registroAtual['data']) . '&campo=' . urlencode($campo);
                    ?>
                        <div class="flex flex-col justify-between gap-1.5 rounded-xl border p-3 transition-colors <?= $classeCardPasso ?>">
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-xs font-medium text-faint"><?= htmlspecialchars($rotulo) ?></span>
                                <span class="font-mono text-xs text-muted">0<?= $indicePasso++ ?></span>
                            </div>
                            <strong class="font-mono text-xl font-bold tracking-tight tabular-nums">
                                <?= $valor !== '' ? htmlspecialchars($valor) : '—:—' ?>
                            </strong>
                            <?php if ($valor !== ''): ?>
                                <?php if ($temFoto): ?>
                                    <button
                                        type="button"
                                        class="mt-0.5 inline-flex cursor-pointer items-center gap-1 self-start text-left text-xs font-semibold text-success hover:text-emerald-300 hover:underline focus:outline-none"
                                        data-comprovante-url="<?= htmlspecialchars($urlFoto) ?>"
                                        data-comprovante-titulo="<?= htmlspecialchars($rotulo . ' — ' . date('d/m/Y', $tsAlvo) . ' às ' . $valor) ?>"
                                    >
                                        ✓ Comprovante salvo (ver)
                                    </button>
                                <?php else: ?>
                                    <span class="mt-0.5 text-xs font-medium text-amber-400/90">Sem foto</span>
                                <?php endif; ?>
                            <?php elseif ($proximaBatida === $campo): ?>
                                <span class="mt-0.5 text-xs font-semibold text-teal-300">● Próxima batida</span>
                            <?php else: ?>
                                <span class="mt-0.5 text-xs text-ink-soft">Aguardando</span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </header>

        <div class="p-5 sm:p-6 space-y-6">
            <?php if ($modo === 'individual'): ?>
                <?php if (!$ehOcorrencia): ?>
                <?php if (!empty($assistente['saida_prevista']) || !empty($assistente['compensacao'])): ?>
                    <div class="space-y-2 rounded-xl border border-line bg-surface-muted px-4 py-3.5 text-sm text-ink">
                        <?php if (!empty($assistente['saida_prevista'])): ?>
                            <div class="flex flex-wrap items-baseline gap-1.5">
                                <span class="text-xs font-medium text-ink-soft">Previsão de encerramento:</span>
                                <strong class="font-mono text-sm font-bold text-ink tabular-nums"><?= htmlspecialchars($assistente['saida_prevista']) ?></strong>
                                <small class="text-xs text-muted">(<?= htmlspecialchars($assistente['nota_intervalo']) ?>)</small>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($assistente['compensacao'])):
                            $comp = $assistente['compensacao'];
                            $diasRestantes = (int) $comp['dias_uteis_restantes'];
                            $rotuloRestantes = $diasRestantes === 0
                                ? 'sem dias úteis restantes no mês'
                                : $diasRestantes . ($diasRestantes === 1 ? ' dia útil restante' : ' dias úteis restantes');
                            $classeDivisorComp = !empty($assistente['saida_prevista'])
                                ? 'border-t border-line pt-2'
                                : '';
                        ?>
                            <div class="flex flex-col gap-0.5 text-xs sm:text-sm <?= $classeDivisorComp ?>">
                                <span>
                                    Saldo acumulado no mês (<strong class="font-mono font-semibold text-danger-ink tabular-nums">-<?= htmlspecialchars($comp['debito_total']) ?></strong>):
                                    <?php if ($comp['dias_necessarios'] === 1): ?>
                                        compensar <strong class="font-semibold text-ink">+<?= (int) $comp['minutos_por_dia'] ?> min hoje</strong> quita o débito.
                                    <?php elseif ($diasRestantes > 0 && $comp['dias_necessarios'] <= $diasRestantes): ?>
                                        sugestão de <strong class="font-semibold text-ink">+<?= (int) $comp['minutos_por_dia'] ?> min/dia</strong> até o fim do mês (<strong class="font-semibold text-ink"><?= htmlspecialchars($rotuloRestantes) ?></strong>).
                                    <?php else: ?>
                                        sugestão de <strong class="font-semibold text-ink">+<?= (int) $comp['minutos_por_dia'] ?> min/dia</strong> pelos próximos <?= (int) $comp['dias_necessarios'] ?> dias úteis (<strong class="font-semibold text-ink"><?= htmlspecialchars($rotuloRestantes) ?></strong>).
                                    <?php endif; ?>
                                </span>
                                <?php if (!empty($comp['saida_com_compensacao'])): ?>
                                    <small class="text-xs text-muted">
                                        Saindo às <strong class="font-mono font-semibold text-ink tabular-nums"><?= htmlspecialchars($comp['saida_com_compensacao']) ?></strong> hoje você cumpre a compensação sugerida.
                                    </small>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="/registrar" enctype="multipart/form-data" class="space-y-5">
                    <?= \App\Core\Csrf::campo() ?>
                    <input type="hidden" name="data" id="input-data" value="<?= htmlspecialchars($registroAtual['data']) ?>">

                    <?php if ($proximaBatida !== null): ?>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-12">
                        <div class="block min-w-0 sm:col-span-5">
                            <div class="flex h-5 items-center justify-between text-xs font-semibold text-ink-soft">
                                <label for="input-hora">Horário da batida</label>
                                <button
                                    type="button"
                                    id="btn-agora"
                                    class="inline-flex h-8 cursor-pointer items-center rounded-md bg-accent-soft px-2.5 font-mono text-xs font-bold text-accent transition-colors hover:bg-accent-soft focus:outline-none"
                                >
                                    Agora
                                </button>
                            </div>
                            <input
                                type="time" step="60"
                                name="hora"
                                id="input-hora"
                                value="<?= htmlspecialchars($agora) ?>"
                                <?= $proximaBatida === null ? 'disabled' : '' ?>
                                required
                                class="mt-1.5 block w-full min-w-0 max-w-full rounded-xl border border-line-strong bg-surface px-3.5 py-2.5 font-mono text-sm font-semibold text-ink tabular-nums shadow-2xs transition-colors focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/15 disabled:cursor-not-allowed disabled:bg-canvas disabled:text-faint"
                            >
                        </div>

                        <label class="block min-w-0 sm:col-span-7">
                            <span class="flex h-5 items-center text-xs font-semibold text-ink-soft">Etapa da jornada</span>
                            <select
                                name="campo"
                                <?= $proximaBatida === null ? 'disabled' : '' ?>
                                class="mt-1.5 block w-full min-w-0 max-w-full rounded-xl border border-line-strong bg-surface px-3.5 py-2.5 text-sm font-medium text-ink shadow-2xs transition-colors focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/15 disabled:cursor-not-allowed disabled:bg-canvas disabled:text-faint"
                            >
                                <?php foreach ($camposBatida as $campo => $rotulo):
                                    $jaLancada = !empty($registroAtual[$campo]);
                                ?>
                                    <option
                                        value="<?= $campo ?>"
                                        <?= $proximaBatida === $campo ? 'selected' : '' ?>
                                        <?= $jaLancada ? 'disabled' : '' ?>
                                    >
                                        <?= htmlspecialchars($rotulo) ?>
                                        <?= $jaLancada ? ' (registrada às ' . Jornada::horaCurta($registroAtual[$campo]) . ')' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <?php endif; ?>

                    <?php if ($proximaBatida === null): ?>
                        <div class="rounded-xl border border-line bg-surface-muted p-4 text-sm text-ink-soft">
                            <?php if (count($camposBatida) === 2 || $diaDireto): ?>
                                Entrada e saída registradas em <strong class="font-mono font-semibold"><?= htmlspecialchars(date('d/m/Y', $tsAlvo)) ?></strong> — dia completo.
                            <?php else: ?>
                                Todas as 4 batidas de <strong class="font-mono font-semibold"><?= htmlspecialchars(date('d/m/Y', $tsAlvo)) ?></strong> já foram registradas.
                            <?php endif; ?>
                            <?php if ($ultimoDiaBloco): ?>
                                <strong class="font-semibold text-ink">Bom descanso!</strong>
                            <?php endif; ?>
                            Para corrigir algum horário ou anexar comprovante, <a href="/jornada/editar?data=<?= $dataParam ?>" class="font-semibold text-accent hover:underline">edite este dia no Meu mês</a>.
                        </div>
                    <?php else: ?>
                        <div class="rounded-xl border border-dashed border-line-strong bg-surface-muted p-4" data-drop-zone>
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <span class="flex items-center gap-2 text-xs font-semibold text-ink">
                                        <?= Ponto::icone('camera', 'size-4 text-accent') ?>
                                        <span>Foto do comprovante</span>
                                    </span>
                                    <small class="mt-1 block text-xs text-muted">A IA lê a data e o horário do comprovante e preenche o lançamento; a foto fica registrada para consulta posterior.</small>
                                </div>
                                <label class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-line-strong bg-surface px-3 py-2 text-xs font-semibold text-ink shadow-2xs transition-colors hover:bg-canvas focus-within:ring-2 focus-within:ring-accent">
                                    <?= Ponto::icone('camera', 'size-3.5 text-muted') ?>
                                    <span>Anexar foto</span>
                                    <input
                                        type="file"
                                        name="foto"
                                        accept="image/jpeg,image/png,image/webp"
                                        data-comprimir
                                        data-ia-comprovante
                                        class="sr-only"
                                    >
                                </label>
                            </div>
                            <p class="mt-1.5 hidden rounded-lg border border-accent/30 bg-accent-soft px-2.5 py-2 text-xs font-medium text-accent" data-ia-comprovante-status role="status" aria-live="polite"></p>
                        </div>

                        <button
                            type="submit"
                            class="inline-flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-accent px-5 py-3 text-sm font-bold text-on-accent shadow-xs transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 sm:w-auto disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            <span>Bater ponto</span>
                        </button>
                    <?php endif; ?>
                </form>
                <?php endif; ?>

                <div class="rounded-xl border border-line bg-surface-muted p-4 sm:p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <strong class="block text-sm font-bold text-ink">Ocorrência no dia</strong>
                            <small class="mt-0.5 block text-xs text-muted">Falta, folga, feriado ou atestado — sem precisar lançar horários.</small>
                        </div>
                        <?php if ($ehOcorrencia): ?>
                            <form method="post" action="/registrar/ocorrencia">
                                <?= \App\Core\Csrf::campo() ?>
                                <input type="hidden" name="data" value="<?= htmlspecialchars($registroAtual['data']) ?>">
                                <input type="hidden" name="tipo" value="normal">
                                <button
                                    type="submit"
                                    class="inline-flex cursor-pointer items-center justify-center rounded-lg border border-line-strong bg-surface px-3 py-1.5 text-xs font-semibold text-ink-soft shadow-2xs transition-colors hover:bg-surface-muted hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                                >
                                    Reverter para dia normal
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <form
                        method="post"
                        action="/registrar/ocorrencia"
                        class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-end"
                        <?php if ($temHorarioDia): ?>
                            data-confirmar="Lançar esta ocorrência remove os horários e comprovantes já registrados em <?= date('d/m/Y', $tsAlvo) ?>."
                            data-confirmar-titulo="Substituir o dia por uma ocorrência?"
                            data-confirmar-acao="Lançar ocorrência"
                        <?php endif; ?>
                    >
                        <?= \App\Core\Csrf::campo() ?>
                        <input type="hidden" name="data" value="<?= htmlspecialchars($registroAtual['data']) ?>">
                        <label class="block flex-1">
                            <span class="block text-xs font-semibold text-ink-soft">Tipo de ocorrência</span>
                            <select
                                name="tipo"
                                required
                                class="mt-1.5 block w-full rounded-xl border border-line-strong bg-surface px-3.5 py-2.5 text-sm font-medium text-ink shadow-2xs transition-colors focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/15 pr-10"
                            >
                                <option value="" disabled <?= $ehOcorrencia ? '' : 'selected' ?>>Selecione o tipo</option>
                                <?php foreach (Jornada::TIPOS_LANCAMENTO as $valorTipo): ?>
                                    <option value="<?= $valorTipo ?>" <?= $ehOcorrencia && $tipoDia === $valorTipo ? 'selected' : '' ?>>
                                        <?= Jornada::ROTULOS_TIPO[$valorTipo] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button
                            type="submit"
                            class="inline-flex w-full cursor-pointer items-center justify-center rounded-xl border border-line-strong bg-surface px-4 py-2.5 text-sm font-bold text-ink shadow-2xs transition-colors hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-accent sm:w-auto"
                        >
                            <?= $ehOcorrencia ? 'Atualizar ocorrência' : 'Lançar ocorrência' ?>
                        </button>
                    </form>
                </div>
            <?php else: ?>
                <form method="post" action="/jornada/editar" enctype="multipart/form-data" class="space-y-5">
                    <?= \App\Core\Csrf::campo() ?>
                    <input type="hidden" name="data" value="<?= htmlspecialchars($registroAtual['data']) ?>">

                    <div class="max-w-sm">
                        <label class="block">
                            <span class="block text-xs font-semibold text-ink-soft">Tipo de ocorrência no dia</span>
                            <select
                                name="tipo"
                                class="mt-1.5 block w-full rounded-xl border border-line-strong bg-surface px-3.5 py-2.5 text-sm font-medium text-ink shadow-2xs transition-colors focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/15"
                            >
                                <?php foreach (Jornada::ROTULOS_TIPO as $valor => $rotulo): ?>
                                    <option value="<?= $valor ?>" <?= ($registroAtual['tipo'] ?? 'normal') === $valor ? 'selected' : '' ?>>
                                        <?= $rotulo ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>

                    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 <?= count($camposBatida) === 2 ? 'lg:grid-cols-2' : 'lg:grid-cols-4' ?>">
                        <?php
                        $numCol = 1;
                        foreach ($camposBatida as $campo => $rotulo):
                            $valor = Jornada::horaCurta($registroAtual[$campo] ?? null);
                            $temFoto = !empty($registroAtual['foto_' . $campo]);
                            $urlFoto = '/comprovante?data=' . urlencode($registroAtual['data']) . '&campo=' . urlencode($campo);
                        ?>
                            <div class="flex flex-col gap-2 rounded-xl border border-line bg-surface-muted p-3.5">
                                <div class="flex items-center justify-between gap-2">
                                    <label for="hora-<?= $campo ?>" class="block text-xs font-semibold text-ink">
                                        <?= htmlspecialchars($rotulo) ?>
                                    </label>
                                    <span class="font-mono text-xs text-faint">0<?= $numCol++ ?></span>
                                </div>

                                <div class="flex items-end gap-2">
                                    <input
                                        type="time" step="60"
                                        id="hora-<?= $campo ?>"
                                        name="<?= $campo ?>"
                                        value="<?= htmlspecialchars($valor) ?>"
                                        class="block w-full min-w-0 flex-1 rounded-lg border border-line-strong bg-surface px-3 py-2 font-mono text-sm font-semibold text-ink tabular-nums shadow-2xs transition-colors focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/15"
                                    >

                                    <?php if ($valor !== ''): ?>
                                        <button
                                            type="submit"
                                            form="form-excluir-batida-<?= $campo ?>"
                                            class="mb-0.5 inline-flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-danger-line bg-surface text-danger-ink transition-colors hover:bg-danger-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-danger"
                                            title="Excluir apenas <?= htmlspecialchars(mb_strtolower($rotulo, 'UTF-8')) ?>"
                                            aria-label="Excluir apenas <?= htmlspecialchars(mb_strtolower($rotulo, 'UTF-8')) ?>"
                                        >
                                            <?= Ponto::icone('excluir', 'size-4') ?>
                                        </button>
                                    <?php endif; ?>
                                </div>

                                <div data-foto-campo data-drop-zone>
                                    <span class="block text-xs font-medium text-muted">Foto do comprovante</span>

                                    <?php if ($temFoto): ?>
                                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                            <button
                                                type="button"
                                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-success-soft px-2.5 py-1.5 text-xs font-semibold text-success-ink ring-1 ring-inset ring-success/20 transition-colors hover:bg-success-line/30 focus:outline-none focus-visible:ring-2 focus-visible:ring-success"
                                                data-comprovante-url="<?= htmlspecialchars($urlFoto) ?>"
                                                data-comprovante-titulo="<?= htmlspecialchars($rotulo . ' — ' . date('d/m/Y', $tsAlvo) . ' às ' . $valor) ?>"
                                            >
                                                Ver comprovante
                                            </button>
                                            <button
                                                type="submit"
                                                form="form-remover-<?= $campo ?>"
                                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-danger-line bg-surface px-2.5 py-1.5 text-xs font-semibold text-danger-ink transition-colors hover:border-danger-line hover:bg-danger-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-danger"
                                            >
                                                Remover foto
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <label class="mt-1.5 inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 text-xs font-semibold text-ink shadow-2xs transition-colors hover:bg-surface-muted focus-within:ring-2 focus-within:ring-accent">
                                            <?= Ponto::icone('camera', 'size-3.5 text-muted') ?>
                                            <span>Anexar foto</span>
                                            <input
                                                type="file"
                                                name="foto_<?= $campo ?>"
                                                accept="image/jpeg,image/png,image/webp"
                                                data-comprimir
                                                class="sr-only"
                                            >
                                        </label>
                                        <small class="mt-1 block text-xs text-muted" data-status-foto></small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div>
                        <label class="block">
                            <span class="block text-xs font-semibold text-ink-soft">Observação (opcional)</span>
                            <input
                                type="text"
                                name="observacao"
                                maxlength="255"
                                placeholder="Ex.: Relógio da empresa sem papel, consulta médica, hora extra autorizada"
                                value="<?= htmlspecialchars($registroAtual['observacao'] ?? '') ?>"
                                class="mt-1.5 block w-full rounded-xl border border-line-strong bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs transition-colors placeholder:text-faint focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/15"
                            >
                        </label>
                    </div>

                    <div class="flex flex-col gap-3 border-t border-line pt-5 sm:flex-row sm:items-center sm:justify-between">
                        <button
                            type="submit"
                            class="inline-flex w-full cursor-pointer items-center justify-center rounded-xl bg-accent px-5 py-3 text-sm font-bold text-on-accent shadow-xs transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 sm:w-auto disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            Salvar dia
                        </button>

                        <?php if (!empty($registroAtual['id'])): ?>
                            <button
                                type="submit"
                                form="form-excluir-dia"
                                class="inline-flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-danger-line bg-surface px-4 py-2.5 text-sm font-semibold text-danger-ink shadow-2xs transition-colors hover:border-danger-line hover:bg-danger-soft hover:text-danger-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-danger sm:w-auto"
                            >
                                <?= Ponto::icone('excluir', 'size-4') ?>
                                Excluir dia
                            </button>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if (!empty($registroAtual['id'])): ?>
                    <form
                        id="form-excluir-dia"
                        method="post"
                        action="/registrar/excluir"
                        class="hidden"
                        data-confirmar="O registro de <?= date('d/m/Y', $tsAlvo) ?> será excluído permanentemente, junto com os comprovantes anexados."
                        data-confirmar-titulo="Excluir registro?"
                        data-confirmar-acao="Excluir"
                    >
                        <?= \App\Core\Csrf::campo() ?>
                        <input type="hidden" name="id" value="<?= (int) $registroAtual['id'] ?>">
                        <input type="hidden" name="mes" value="<?= htmlspecialchars(substr($registroAtual['data'], 0, 7)) ?>">
                    </form>
                <?php endif; ?>

                <?php foreach (array_keys($camposBatida) as $campoRemover): ?>
                    <form
                        id="form-remover-<?= $campoRemover ?>"
                        method="post"
                        action="/registrar/remover-foto"
                        class="hidden"
                        data-confirmar="A foto do comprovante de <?= htmlspecialchars($camposBatida[$campoRemover]) ?> será removida. O horário da batida é mantido."
                        data-confirmar-titulo="Remover foto?"
                        data-confirmar-acao="Remover foto"
                    >
                        <?= \App\Core\Csrf::campo() ?>
                        <input type="hidden" name="data" value="<?= htmlspecialchars($registroAtual['data']) ?>">
                        <input type="hidden" name="remover_foto" value="<?= $campoRemover ?>">
                    </form>
                <?php endforeach; ?>

                <?php foreach (array_keys($camposBatida) as $campoExcluir): ?>
                    <form
                        id="form-excluir-batida-<?= $campoExcluir ?>"
                        method="post"
                        action="/registrar/excluir-batida"
                        class="hidden"
                        data-confirmar="A batida de <?= htmlspecialchars(mb_strtolower($camposBatida[$campoExcluir], 'UTF-8')) ?> será removida apenas deste dia."
                        data-confirmar-titulo="Excluir batida?"
                        data-confirmar-acao="Excluir batida"
                    >
                        <?= \App\Core\Csrf::campo() ?>
                        <input type="hidden" name="data" value="<?= htmlspecialchars($registroAtual['data']) ?>">
                        <input type="hidden" name="campo" value="<?= $campoExcluir ?>">
                    </form>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </article>

    <?php require __DIR__ . '/_historico.php'; ?>
</section>
