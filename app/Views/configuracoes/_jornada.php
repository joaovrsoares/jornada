<?php
declare(strict_types=1);

use App\Core\Csrf;
use App\Dominio\ConfiguracaoJornada;
use App\Dominio\EscalaTrabalho;
use App\Dominio\Jornada;
use App\Apresentacao\Ponto;

/** @var string $hoje */
/** @var array<string, mixed> $configVigente */
/** @var array<string, mixed>|null $proximaAgendada */
/** @var array<int, array<string, mixed>> $todasConfiguracoes */
/** @var array<string, mixed>|null $configEditando */
/** @var array<int, array<string, mixed>> $historicoJornada */
/** @var array<int, array<string, mixed>> $alertasLegaisVigente */
/** @var array<string, mixed> $marcoLegalHoje */
/** @var array<string, mixed>|null $postAnterior */
/** @var array<string, mixed>|null $simulacaoJornada */
/** @var array<int, array<string, mixed>> $ativasParaJs */

$fmtData = static function (?string $iso): string {
    if ($iso === null || $iso === '') {
        return 'em aberto';
    }
    $ts = strtotime($iso);

    return $ts !== false ? date('d/m/Y', $ts) : $iso;
};

// Valores iniciais do formulário: POST anterior > configuração sendo editada > nova vigência baseada na atual
$editando = is_array($configEditando);
$fonte = is_array($postAnterior)
    ? $postAnterior
    : ($editando ? $configEditando : $configVigente);

$ehPost = is_array($postAnterior);
$formConfigId = $editando ? (int) $configEditando['id'] : ($ehPost ? (int) ($postAnterior['configuracao_id'] ?? 0) : 0);
$formNome = $ehPost
    ? (string) ($postAnterior['nome_configuracao'] ?? '')
    : ($editando ? (string) ($configEditando['nome_configuracao'] ?? '') : '');
$formInicio = $ehPost
    ? (string) ($postAnterior['vigencia_inicio'] ?? $hoje)
    : ($editando ? (string) $configEditando['vigencia_inicio'] : date('Y-m-d', strtotime($hoje . ' +1 day')));
$formFim = $ehPost
    ? (string) ($postAnterior['vigencia_fim'] ?? '')
    : ($editando ? (string) ($configEditando['vigencia_fim'] ?? '') : '');
$formEscala = (string) ($fonte['tipo_escala'] ?? '5x2');
$formFormato = (string) ($fonte['formato_marcacao'] ?? 'com_intervalo');
$formIntervalo = $ehPost
    ? (string) ($postAnterior['intervalo_previsto'] ?? '01:00')
    : ConfiguracaoJornada::formatarDuracaoInput(max(15, (int) ($fonte['intervalo_previsto_minutos'] ?? 60)));
$formPreAssinalado = !empty($fonte['intervalo_pre_assinalado']);
$formCargaDiaria = $ehPost
    ? (string) ($postAnterior['carga_diaria_padrao'] ?? '08:00')
    : ConfiguracaoJornada::formatarDuracaoInput((int) ($fonte['carga_diaria_padrao_minutos'] ?? 480));
$formCargaSemanalManual = !empty($fonte['carga_semanal_manual']);
$formCargaSemanal = $ehPost
    ? (string) ($postAnterior['carga_semanal_prevista'] ?? '40:00')
    : ConfiguracaoJornada::formatarDuracaoInput((int) ($fonte['carga_semanal_prevista_minutos'] ?? 2400));
$formEntrada = (string) ($fonte['entrada_prevista'] ?? '');
$formSaida = (string) ($fonte['saida_prevista'] ?? '');
$formMeiaNoite = !empty($fonte['atravessa_meia_noite']);
$formTolerancia = (int) ($fonte['tolerancia_minutos'] ?? 10);
$formTrabalhaFeriados = !empty($fonte['trabalha_feriados']);
$formDataRef = $ehPost
    ? (string) ($postAnterior['data_referencia_ciclo'] ?? $formInicio)
    : (string) ($fonte['data_referencia_ciclo'] ?? $formInicio);
$formAcordo = (string) ($fonte['acordo_coletivo_ref'] ?? '');
$formMotivo = $ehPost ? (string) ($postAnterior['motivo_alteracao'] ?? '') : '';

$detalhesFonte = is_array($fonte['detalhes_escala'] ?? null) ? $fonte['detalhes_escala'] : [];
$formModoDistribuicao = $ehPost
    ? (string) ($postAnterior['modo_distribuicao'] ?? 'uniforme')
    : (string) ($detalhesFonte['modo_distribuicao'] ?? 'uniforme');
$formModo6x1 = $ehPost
    ? (string) ($postAnterior['modo_6x1'] ?? 'fixa')
    : (string) ($detalhesFonte['modo_6x1'] ?? (((int) ($detalhesFonte['semanas_ciclo'] ?? 1)) > 1 ? 'alternada' : 'fixa'));
$formSemanasCiclo = $ehPost
    ? max(2, min(4, (int) ($postAnterior['semanas_ciclo'] ?? 2)))
    : max(2, min(4, (int) ($detalhesFonte['semanas_ciclo'] ?? 2)));

// Dias de trabalho selecionados
if ($ehPost && is_array($postAnterior['dias_trabalho'] ?? null)) {
    $formDiasTrabalho = array_map('intval', $postAnterior['dias_trabalho']);
} elseif (is_array($detalhesFonte['dias_trabalho'] ?? null)) {
    $formDiasTrabalho = array_map('intval', $detalhesFonte['dias_trabalho']);
} elseif (is_array($detalhesFonte['semanas'][0]['dias'] ?? null)) {
    $formDiasTrabalho = [];
    foreach ($detalhesFonte['semanas'][0]['dias'] as $dKey => $info) {
        if (!empty($info['trabalha'])) {
            $formDiasTrabalho[] = (int) $dKey;
        }
    }
} else {
    $formDiasTrabalho = ConfiguracaoJornada::DIAS_TRABALHO_PADRAO[$formEscala] ?? [1, 2, 3, 4, 5];
}

// Folgas por semana no 6x1 alternado
$formFolgasSemana = [0, 3, 0, 6];
if ($ehPost && is_array($postAnterior['folga_semana'] ?? null)) {
    foreach ($postAnterior['folga_semana'] as $idx => $val) {
        $formFolgasSemana[(int) $idx] = (int) $val;
    }
} elseif (is_array($detalhesFonte['semanas'] ?? null)) {
    foreach ($detalhesFonte['semanas'] as $idx => $sem) {
        if (isset($sem['folga_dia'])) {
            $formFolgasSemana[(int) $idx] = (int) $sem['folga_dia'];
        }
    }
}

// Cargas por dia da semana (distribuição por dia)
$formCargasDia = [];
$formSemIntervaloDia = [];
$fonteComIntervaloPorDia = !$ehPost
    && (($fonte['formato_marcacao'] ?? '') === 'com_intervalo')
    && (($detalhesFonte['modo_distribuicao'] ?? 'uniforme') === 'por_dia');
for ($d = 0; $d <= 6; $d++) {
    if ($ehPost) {
        $formCargasDia[$d] = (string) ($postAnterior['cargas_dia'][$d] ?? $formCargaDiaria);
        $formSemIntervaloDia[$d] = !empty($postAnterior['sem_intervalo_dia'][$d]);
    } else {
        $infoDia = $detalhesFonte['semanas'][0]['dias'][(string) $d] ?? null;
        $formCargasDia[$d] = is_array($infoDia) && !empty($infoDia['carga_minutos'])
            ? ConfiguracaoJornada::formatarDuracaoInput((int) $infoDia['carga_minutos'])
            : $formCargaDiaria;
        $formSemIntervaloDia[$d] = $fonteComIntervaloPorDia
            && is_array($infoDia)
            && !empty($infoDia['trabalha'])
            && (($infoDia['formato_marcacao'] ?? '') === 'sem_intervalo');
    }
}

// Ciclo personalizado
$formCicloPersonalizado = [];
if ($ehPost && is_array($postAnterior['ciclo_personalizado'] ?? null)) {
    foreach ($postAnterior['ciclo_personalizado'] as $etapa) {
        if (is_array($etapa)) {
            $formCicloPersonalizado[] = [
                'rotulo' => (string) ($etapa['rotulo'] ?? ''),
                'trabalha' => !empty($etapa['trabalha']),
                'carga' => (string) ($etapa['carga'] ?? $formCargaDiaria),
            ];
        }
    }
} elseif (is_array($detalhesFonte['ciclo'] ?? null) && $detalhesFonte['ciclo'] !== []) {
    foreach ($detalhesFonte['ciclo'] as $etapa) {
        $formCicloPersonalizado[] = [
            'rotulo' => (string) ($etapa['rotulo'] ?? ''),
            'trabalha' => !empty($etapa['trabalha']),
            'carga' => ConfiguracaoJornada::formatarDuracaoInput((int) ($etapa['carga_minutos'] ?: 480)),
        ];
    }
} else {
    // Padrão inicial didático 5x1 para escala personalizada
    for ($i = 1; $i <= 6; $i++) {
        $formCicloPersonalizado[] = [
            'rotulo' => "Dia {$i}",
            'trabalha' => $i <= 5,
            'carga' => $i <= 5 ? '08:00' : '00:00',
        ];
    }
}

// Tira visual de 7 dias a partir de hoje para a configuração vigente
$simVigente7 = EscalaTrabalho::simularPeriodo($configVigente, $hoje, 7);
$jsonAtivas = htmlspecialchars(
    json_encode($ativasParaJs ?? [], JSON_UNESCAPED_UNICODE) ?: '[]',
    ENT_QUOTES,
    'UTF-8'
);

$rotulosAcaoHist = [
    'criada' => 'Criada',
    'agendada' => 'Agendada',
    'encerrada_automaticamente' => 'Encerrada automaticamente',
    'encerrada_manualmente' => 'Encerrada manualmente',
    'atualizada_futura' => 'Agendamento atualizado',
    'cancelada_futura' => 'Agendamento cancelado',
    'corrigida_retroativamente' => 'Correção retroativa',
    'migracao_inicial' => 'Migração inicial',
];

$exigeMotivoInicial = ($formConfigId > 0 && isset($configEditando['vigencia_inicio']) && (string) $configEditando['vigencia_inicio'] <= $hoje)
    || ($formInicio !== '' && $formInicio < $hoje);
?>

<div class="space-y-5">
    <!-- 1. Panorama atual: configuração vigente e próxima agendada -->
    <article class="overflow-hidden rounded-2xl border border-inverse-line bg-inverse text-white shadow-md">
        <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-start sm:justify-between sm:px-6">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center rounded-md bg-teal-500/20 px-2 py-0.5 font-mono text-xs font-semibold text-teal-300 ring-1 ring-inset ring-teal-400/30">
                        VIGENTE HOJE
                    </span>
                    <span class="inline-flex items-center rounded-md bg-inverse-soft px-2 py-0.5 font-mono text-xs font-semibold text-inverse-ink ring-1 ring-inset ring-inverse-line">
                        Escala <?= htmlspecialchars(ConfiguracaoJornada::ESCALAS_CURTAS[(string) $configVigente['tipo_escala']] ?? (string) $configVigente['tipo_escala']) ?>
                    </span>
                    <?php if (!empty($configVigente['atravessa_meia_noite'])): ?>
                        <span class="inline-flex items-center rounded-md bg-indigo-500/20 px-2 py-0.5 text-xs font-semibold text-indigo-300 ring-1 ring-inset ring-indigo-400/30">
                            Turno noturno
                        </span>
                    <?php endif; ?>
                </div>
                <h2 class="mt-2 text-base font-bold tracking-tight text-white">
                    <?= htmlspecialchars((string) ($configVigente['nome_configuracao'] ?: ConfiguracaoJornada::descreverResumo($configVigente))) ?>
                </h2>
                <p class="mt-0.5 text-xs text-faint">
                    Vigência: <strong class="font-mono text-inverse-ink"><?= htmlspecialchars($fmtData((string) $configVigente['vigencia_inicio'])) ?></strong>
                    até <strong class="font-mono text-inverse-ink"><?= htmlspecialchars($fmtData($configVigente['vigencia_fim'])) ?></strong>
                    <?php if (!empty($configVigente['entrada_prevista']) && !empty($configVigente['saida_prevista'])): ?>
                        · Horário previsto <span class="font-mono text-inverse-ink"><?= htmlspecialchars((string) $configVigente['entrada_prevista']) ?>–<?= htmlspecialchars((string) $configVigente['saida_prevista']) ?></span>
                    <?php endif; ?>
                </p>
            </div>

            <?php if (!empty($configVigente['id'])): ?>
                <div class="flex flex-wrap items-center gap-2">
                    <a
                        href="/configuracoes?categoria=jornada&editar=<?= (int) $configVigente['id'] ?>#form-jornada"
                        class="inline-flex items-center justify-center rounded-lg border border-inverse-line bg-inverse-soft px-3 py-2 text-xs font-semibold text-inverse-ink transition-colors hover:bg-zinc-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                    >
                        Corrigir vigente
                    </a>
                    <a
                        href="#form-jornada"
                        class="inline-flex items-center justify-center rounded-lg bg-accent px-3 py-2 text-xs font-bold text-on-accent transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                    >
                        + Agendar mudança
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-2 gap-px border-t border-inverse-line bg-inverse-soft sm:grid-cols-4">
            <div class="bg-inverse-strong px-4 py-3 sm:px-6">
                <span class="block text-xs font-medium text-faint">Carga diária</span>
                <strong class="mt-0.5 block font-mono text-base font-bold text-white tabular-nums">
                    <?= Jornada::formatarMinutos((int) $configVigente['carga_diaria_padrao_minutos']) ?>
                </strong>
            </div>
            <div class="bg-inverse-strong px-4 py-3 sm:px-6">
                <span class="block text-xs font-medium text-faint">Carga semanal</span>
                <strong class="mt-0.5 block font-mono text-base font-bold text-white tabular-nums">
                    <?= Jornada::formatarMinutos((int) $configVigente['carga_semanal_prevista_minutos']) ?>
                </strong>
            </div>
            <div class="bg-inverse-strong px-4 py-3 sm:px-6">
                <span class="block text-xs font-medium text-faint">Marcações no dia</span>
                <strong class="mt-0.5 block text-sm font-bold text-white">
                    <?= $configVigente['formato_marcacao'] === 'sem_intervalo' ? '2 batidas (turno único)' : '4 batidas (com intervalo)' ?>
                </strong>
            </div>
            <div class="bg-inverse-strong px-4 py-3 sm:px-6">
                <span class="block text-xs font-medium text-faint">Intervalo / Tolerância</span>
                <strong class="mt-0.5 block font-mono text-sm font-bold text-white tabular-nums">
                    <?= $configVigente['formato_marcacao'] === 'sem_intervalo'
                        ? 'Sem intervalo'
                        : Jornada::formatarMinutos((int) $configVigente['intervalo_previsto_minutos']) ?>
                    · ±<?= (int) $configVigente['tolerancia_minutos'] ?>m
                </strong>
            </div>
        </div>

        <div class="border-t border-inverse-line px-5 py-3.5 sm:px-6">
            <span class="block text-xs font-medium text-faint">Próximos 7 dias nesta configuração</span>
            <div class="mt-2 grid grid-cols-7 gap-1.5">
                <?php foreach ($simVigente7['dias'] as $dSim): ?>
                    <div class="rounded-lg border px-2 py-1.5 text-center <?= $dSim['trabalha_previsto'] ? 'border-teal-500/40 bg-teal-950/60 text-white' : 'border-inverse-line bg-inverse-strong text-inverse-muted' ?>">
                        <span class="block text-xs font-semibold"><?= htmlspecialchars($dSim['dia_semana']) ?></span>
                        <span class="block font-mono text-xs tabular-nums"><?= htmlspecialchars($dSim['data_curta']) ?></span>
                        <span class="mt-0.5 block truncate text-xs font-semibold <?= $dSim['trabalha_previsto'] ? 'text-teal-300' : 'text-faint' ?>">
                            <?= $dSim['trabalha_previsto']
                                ? ConfiguracaoJornada::formatarDuracaoInput((int) $dSim['carga_prevista_minutos'])
                                : ($dSim['eh_feriado'] ? 'Feriado' : 'Folga') ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </article>

    <?php if ($proximaAgendada !== null): ?>
        <article class="flex flex-col gap-4 rounded-2xl border border-info-line bg-info-soft/60 p-5 shadow-2xs sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center rounded-md bg-info-soft px-2 py-0.5 text-xs font-bold text-info-ink ring-1 ring-inset ring-info-line">
                        Próxima mudança agendada
                    </span>
                    <span class="font-mono text-xs font-semibold text-ink">
                        Início em <?= htmlspecialchars($fmtData((string) $proximaAgendada['vigencia_inicio'])) ?>
                        <?php if (!empty($proximaAgendada['vigencia_fim'])): ?>
                            até <?= htmlspecialchars($fmtData((string) $proximaAgendada['vigencia_fim'])) ?>
                        <?php endif; ?>
                    </span>
                </div>
                <p class="text-sm font-bold text-ink">
                    <?= htmlspecialchars((string) ($proximaAgendada['nome_configuracao'] ?: ConfiguracaoJornada::descreverResumo($proximaAgendada))) ?>
                </p>
                <p class="text-xs text-ink-soft">
                    <?= htmlspecialchars(ConfiguracaoJornada::descreverResumo($proximaAgendada)) ?> · Meses anteriores permanecem inalterados.
                </p>
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-2">
                <a
                    href="/configuracoes?categoria=jornada&editar=<?= (int) $proximaAgendada['id'] ?>#form-jornada"
                    class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface px-3 py-2 text-xs font-semibold text-ink transition-colors hover:bg-surface-muted"
                >
                    Editar
                </a>
                <form
                    method="post"
                    action="/configuracoes/jornada/cancelar"
                    data-confirmar="A mudança agendada para <?= htmlspecialchars($fmtData((string) $proximaAgendada['vigencia_inicio'])) ?> será cancelada e mantida apenas no histórico de auditoria."
                    data-confirmar-titulo="Cancelar mudança agendada?"
                    data-confirmar-acao="Cancelar agendamento"
                >
                    <?= Csrf::campo() ?>
                    <input type="hidden" name="configuracao_id" value="<?= (int) $proximaAgendada['id'] ?>">
                    <button
                        type="submit"
                        class="inline-flex cursor-pointer items-center justify-center rounded-lg border border-danger-line bg-surface px-3 py-2 text-xs font-semibold text-danger-ink transition-colors hover:bg-danger-soft"
                    >
                        Cancelar
                    </button>
                </form>
            </div>
        </article>
    <?php endif; ?>

    <?php if ($alertasLegaisVigente !== []): ?>
        <article class="rounded-2xl border border-warning-line bg-warning-soft/50 p-5 shadow-2xs sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-warning-ink">Avisos informativos frente à legislação vigente</h3>
                <span class="text-xs font-medium text-warning-ink">
                    Marco atual: <?= htmlspecialchars((string) $marcoLegalHoje['titulo']) ?>
                </span>
            </div>
            <p class="mt-1 text-xs text-warning-ink">
                Limites legais são exibidos apenas como referência informativa e nunca alteram automaticamente a sua jornada contratual.
            </p>
            <ul class="mt-3 space-y-2.5">
                <?php foreach ($alertasLegaisVigente as $alerta): ?>
                    <li class="rounded-xl border border-warning-line/70 bg-surface px-3.5 py-2.5 text-xs">
                        <strong class="block font-semibold text-ink"><?= htmlspecialchars($alerta['titulo']) ?></strong>
                        <p class="mt-0.5 leading-relaxed text-ink-soft"><?= htmlspecialchars($alerta['mensagem']) ?></p>
                        <span class="mt-1 block font-mono text-xs text-muted">Base: <?= htmlspecialchars($alerta['base_legal']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </article>
    <?php endif; ?>

    <!-- 2. Formulário progressivo de configuração / agendamento / edição -->
    <form
        id="form-jornada"
        method="post"
        action="/configuracoes/jornada"
        data-jornada-form
        data-hoje="<?= htmlspecialchars($hoje) ?>"
        data-vigencias="<?= $jsonAtivas ?>"
        data-editando-id="<?= (int) $formConfigId ?>"
        class="overflow-hidden rounded-2xl border border-line bg-surface shadow-2xs"
    >
        <?= Csrf::campo() ?>
        <?php if ($formConfigId > 0): ?>
            <input type="hidden" name="configuracao_id" value="<?= (int) $formConfigId ?>">
        <?php endif; ?>

        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line bg-surface-muted px-5 py-4 sm:px-6">
            <div>
                <h2 class="text-base font-bold tracking-tight text-ink">
                    <?= $formConfigId > 0 ? 'Editando configuração de jornada' : 'Nova configuração ou mudança agendada' ?>
                </h2>
                <p class="mt-0.5 text-xs text-muted">
                    <?= $formConfigId > 0
                        ? 'Alterações em vigências já iniciadas exigem motivo e ficam gravadas na trilha de auditoria.'
                        : 'Novas configurações preservam intactos os períodos passados e podem ser agendadas para datas futuras.' ?>
                </p>
            </div>
            <?php if ($formConfigId > 0): ?>
                <a
                    href="/configuracoes?categoria=jornada"
                    class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface px-3 py-1.5 text-xs font-semibold text-ink-soft hover:bg-canvas"
                >
                    Cancelar edição
                </a>
            <?php endif; ?>
        </div>

        <div class="space-y-6 p-5 sm:p-6">
            <!-- Passo 1: Vigência -->
            <fieldset class="space-y-4">
                <legend class="text-sm font-bold text-ink">1. Período de vigência</legend>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label for="vigencia_inicio" class="block text-xs font-semibold text-ink">Início da vigência</label>
                        <input
                            type="date"
                            id="vigencia_inicio"
                            name="vigencia_inicio"
                            value="<?= htmlspecialchars($formInicio) ?>"
                            required
                            class="app-input font-mono font-semibold tabular-nums"
                        >
                        <small class="mt-1 block text-xs text-muted">Pode ser hoje, futura (agendada) ou retroativa.</small>
                    </div>

                    <div>
                        <label for="vigencia_fim" class="block text-xs font-semibold text-ink">Término (opcional)</label>
                        <input
                            type="date"
                            id="vigencia_fim"
                            name="vigencia_fim"
                            value="<?= htmlspecialchars($formFim) ?>"
                            class="app-input font-mono font-semibold tabular-nums"
                        >
                        <small class="mt-1 block text-xs text-muted">Deixe vazio para vigência sem data final.</small>
                    </div>

                    <div>
                        <label for="nome_configuracao" class="block text-xs font-semibold text-ink">Rótulo (opcional)</label>
                        <input
                            type="text"
                            id="nome_configuracao"
                            name="nome_configuracao"
                            maxlength="100"
                            placeholder="Ex.: Dezembro 6h, Plantão noturno"
                            value="<?= htmlspecialchars($formNome) ?>"
                            class="app-input font-medium"
                        >
                    </div>
                </div>

                <div data-bloco-motivo class="<?= $exigeMotivoInicial ? '' : 'hidden' ?>">
                    <label for="motivo_alteracao" class="block text-xs font-semibold text-ink">
                        Motivo da alteração histórica <span class="text-danger-ink">(obrigatório para auditoria)</span>
                    </label>
                    <input
                        type="text"
                        id="motivo_alteracao"
                        name="motivo_alteracao"
                        maxlength="255"
                        placeholder="Ex.: Ajuste de carga contratual de novembro/2026 conforme aditivo"
                        value="<?= htmlspecialchars($formMotivo) ?>"
                        class="app-input"
                    >
                    <small class="mt-1 block text-xs text-muted">Esta correção ficará destacada e auditável no histórico de configurações.</small>
                </div>
            </fieldset>

            <!-- Passo 2: Escala de trabalho -->
            <fieldset class="space-y-4 border-t border-line pt-5">
                <legend class="text-sm font-bold text-ink">2. Tipo de escala</legend>
                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-5">
                    <?php foreach (ConfiguracaoJornada::ESCALAS_CURTAS as $chaveEscala => $rotuloCurto): ?>
                        <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border border-line-strong bg-surface-muted p-3 transition-colors has-[:checked]:border-accent has-[:checked]:bg-accent-soft/50">
                            <input
                                type="radio"
                                name="tipo_escala"
                                value="<?= htmlspecialchars($chaveEscala) ?>"
                                <?= $formEscala === $chaveEscala ? 'checked' : '' ?>
                                class="mt-0.5 size-4 cursor-pointer accent-teal-600"
                            >
                            <span class="min-w-0">
                                <strong class="block text-xs font-bold text-ink"><?= htmlspecialchars($rotuloCurto) ?></strong>
                                <span class="block text-xs text-muted">
                                    <?= match ($chaveEscala) {
                                        '5x2' => '5 trab. / 2 desc.',
                                        '4x3' => '4 trab. / 3 desc.',
                                        '6x1' => '6 trab. / 1 desc.',
                                        '12x36' => '12h / 36h cont.',
                                        default => 'Ciclo livre',
                                    } ?>
                                </span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <!-- Subpainel 6x1: fixa vs alternada -->
                <div data-painel-6x1 class="space-y-3 rounded-xl border border-line bg-surface-muted p-4 <?= $formEscala === '6x1' ? '' : 'hidden' ?>">
                    <span class="block text-xs font-bold text-ink">Regra de descanso na escala 6x1</span>
                    <div class="flex flex-wrap gap-4">
                        <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-ink">
                            <input type="radio" name="modo_6x1" value="fixa" <?= $formModo6x1 !== 'alternada' ? 'checked' : '' ?> class="size-4">
                            Folga fixa na semana
                        </label>
                        <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-ink">
                            <input type="radio" name="modo_6x1" value="alternada" <?= $formModo6x1 === 'alternada' ? 'checked' : '' ?> class="size-4">
                            Alternância de folgas entre semanas (revezamento)
                        </label>
                    </div>

                    <div data-6x1-alternada class="space-y-3 pt-2 <?= ($formEscala === '6x1' && $formModo6x1 === 'alternada') ? '' : 'hidden' ?>">
                        <div class="sm:max-w-xs">
                            <label for="semanas_ciclo" class="block text-xs font-semibold text-ink">Quantas semanas no revezamento?</label>
                            <select id="semanas_ciclo" name="semanas_ciclo" class="app-input font-medium">
                                <?php for ($s = 2; $s <= 4; $s++): ?>
                                    <option value="<?= $s ?>" <?= $formSemanasCiclo === $s ? 'selected' : '' ?>>Ciclo de <?= $s ?> semanas</option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <?php for ($s = 0; $s < 4; $s++): ?>
                                <div data-folga-semana-box="<?= $s ?>" class="<?= $s < $formSemanasCiclo ? '' : 'hidden' ?>">
                                    <label for="folga_semana_<?= $s ?>" class="block text-xs font-semibold text-ink">Folga na Semana <?= $s + 1 ?></label>
                                    <select id="folga_semana_<?= $s ?>" name="folga_semana[<?= $s ?>]" class="app-input text-xs font-medium">
                                        <?php foreach (Jornada::DIAS_SEMANA_COMPLETOS as $dNum => $dNome): ?>
                                            <option value="<?= $dNum ?>" <?= ($formFolgasSemana[$s] ?? 0) === $dNum ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($dNome) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>

                <!-- Subpainel dias da semana (5x2, 4x3, 6x1 fixa) -->
                <div data-painel-dias-semana class="space-y-2.5 <?= (in_array($formEscala, ['5x2', '4x3'], true) || ($formEscala === '6x1' && $formModo6x1 !== 'alternada')) ? '' : 'hidden' ?>">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-ink">Dias de trabalho na semana</span>
                        <span class="text-xs text-muted" data-resumo-dias-semana>Selecione os dias trabalhados (os demais serão descanso)</span>
                    </div>
                    <div class="grid grid-cols-7 gap-1.5">
                        <?php foreach (Jornada::DIAS_SEMANA as $dNum => $dCurto): ?>
                            <label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border border-line-strong bg-surface-muted px-2 py-2.5 text-center transition-colors has-[:checked]:border-accent has-[:checked]:bg-accent-soft has-[:checked]:text-accent">
                                <input
                                    type="checkbox"
                                    name="dias_trabalho[]"
                                    value="<?= $dNum ?>"
                                    <?= in_array($dNum, $formDiasTrabalho, true) ? 'checked' : '' ?>
                                    class="size-4 cursor-pointer accent-teal-600"
                                >
                                <span class="mt-1 text-xs font-bold"><?= htmlspecialchars($dCurto) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Data âncora do ciclo (12x36, 6x1 alternada, personalizada) -->
                <div data-painel-ancora class="rounded-xl border border-line bg-surface-muted p-4 <?= ($formEscala === '12x36' || $formEscala === 'personalizada' || ($formEscala === '6x1' && $formModo6x1 === 'alternada')) ? '' : 'hidden' ?>">
                    <div class="sm:max-w-sm">
                        <label for="data_referencia_ciclo" class="block text-xs font-semibold text-ink" data-rotulo-ancora>
                            <?= $formEscala === '12x36'
                                ? 'Data de um plantão trabalhado (âncora do ciclo 12x36)'
                                : 'Data de início do ciclo (âncora)' ?>
                        </label>
                        <input
                            type="date"
                            id="data_referencia_ciclo"
                            name="data_referencia_ciclo"
                            value="<?= htmlspecialchars($formDataRef) ?>"
                            class="app-input font-mono font-semibold tabular-nums"
                        >
                        <small class="mt-1 block text-xs text-muted">Usada para determinar matematicamente quais dias são plantão/trabalho e quais são descanso.</small>
                    </div>
                </div>

                <!-- Subpainel escala personalizada -->
                <div data-painel-personalizada class="space-y-3 rounded-xl border border-line bg-surface-muted p-4 <?= $formEscala === 'personalizada' ? '' : 'hidden' ?>">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="block text-xs font-bold text-ink">Ciclo personalizado de trabalho e descanso</span>
                            <small class="text-xs text-muted">Configure a sequência que se repete a partir da data âncora (ex.: 5x1, 4x2, 2x2).</small>
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            <button type="button" data-preset-ciclo="5x1" class="cursor-pointer rounded-lg border border-line-strong bg-surface px-2.5 py-1 text-xs font-semibold text-ink-soft hover:bg-canvas">Preset 5x1</button>
                            <button type="button" data-preset-ciclo="4x2" class="cursor-pointer rounded-lg border border-line-strong bg-surface px-2.5 py-1 text-xs font-semibold text-ink-soft hover:bg-canvas">Preset 4x2</button>
                            <button type="button" data-preset-ciclo="2x2" class="cursor-pointer rounded-lg border border-line-strong bg-surface px-2.5 py-1 text-xs font-semibold text-ink-soft hover:bg-canvas">Preset 2x2</button>
                            <button type="button" data-adicionar-etapa class="cursor-pointer rounded-lg bg-accent px-2.5 py-1 text-xs font-bold text-on-accent hover:bg-accent-hover">+ Dia no ciclo</button>
                        </div>
                    </div>

                    <div class="space-y-2" data-lista-ciclo>
                        <?php foreach ($formCicloPersonalizado as $idx => $etapa): ?>
                            <div class="grid grid-cols-12 items-center gap-2 rounded-lg border border-line bg-surface p-2.5" data-etapa-ciclo>
                                <span class="col-span-3 font-mono text-xs font-semibold text-ink" data-etapa-numero>Dia <?= $idx + 1 ?></span>
                                <input type="hidden" name="ciclo_personalizado[<?= $idx ?>][rotulo]" value="<?= htmlspecialchars($etapa['rotulo'] ?: 'Dia ' . ($idx + 1)) ?>">
                                <label class="col-span-4 inline-flex cursor-pointer items-center gap-1.5 text-xs font-medium text-ink">
                                    <input
                                        type="checkbox"
                                        name="ciclo_personalizado[<?= $idx ?>][trabalha]"
                                        value="1"
                                        <?= !empty($etapa['trabalha']) ? 'checked' : '' ?>
                                        class="size-4 accent-teal-600"
                                    >
                                    <span>Trabalho</span>
                                </label>
                                <input
                                    type="time"
                                    step="60"
                                    name="ciclo_personalizado[<?= $idx ?>][carga]"
                                    value="<?= htmlspecialchars($etapa['carga'] ?: '08:00') ?>"
                                    aria-label="Carga do dia <?= $idx + 1 ?>"
                                    class="col-span-3 rounded-lg border border-line-strong bg-surface px-2 py-1 font-mono text-xs font-semibold text-ink tabular-nums"
                                >
                                <button
                                    type="button"
                                    data-remover-etapa
                                    class="col-span-2 cursor-pointer rounded-lg px-2 py-1 text-xs font-semibold text-danger-ink hover:bg-danger-soft"
                                >
                                    Remover
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </fieldset>

            <!-- Passo 3: Formato de marcação de ponto -->
            <fieldset class="space-y-4 border-t border-line pt-5">
                <legend class="text-sm font-bold text-ink">3. Formato de marcação de ponto</legend>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line-strong bg-surface-muted p-4 transition-colors has-[:checked]:border-accent has-[:checked]:bg-accent-soft/50">
                        <input
                            type="radio"
                            name="formato_marcacao"
                            value="sem_intervalo"
                            <?= $formFormato === 'sem_intervalo' ? 'checked' : '' ?>
                            class="mt-0.5 size-4 cursor-pointer accent-teal-600"
                        >
                        <span class="min-w-0">
                            <strong class="block text-sm font-bold text-ink">Turno único, sem intervalo</strong>
                            <span class="mt-0.5 block text-xs leading-relaxed text-muted">Exige apenas <strong>2 marcações</strong>: Entrada e Saída. Campos de intervalo não serão exibidos nem cobrados como pendência.</span>
                        </span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line-strong bg-surface-muted p-4 transition-colors has-[:checked]:border-accent has-[:checked]:bg-accent-soft/50">
                        <input
                            type="radio"
                            name="formato_marcacao"
                            value="com_intervalo"
                            <?= $formFormato === 'com_intervalo' ? 'checked' : '' ?>
                            class="mt-0.5 size-4 cursor-pointer accent-teal-600"
                        >
                        <span class="min-w-0">
                            <strong class="block text-sm font-bold text-ink">Jornada com intervalo</strong>
                            <span class="mt-0.5 block text-xs leading-relaxed text-muted">Exige <strong>4 marcações</strong>: Entrada, Saída p/ intervalo, Retorno e Saída final, descontando o intervalo da permanência.</span>
                        </span>
                    </label>
                </div>

                <div data-painel-intervalo class="grid grid-cols-1 gap-4 rounded-xl border border-line bg-surface-muted p-4 sm:grid-cols-2 <?= $formFormato === 'com_intervalo' ? '' : 'hidden' ?>">
                    <div>
                        <label for="intervalo_previsto" class="block text-xs font-semibold text-ink">Duração prevista do intervalo</label>
                        <input
                            type="time"
                            step="60"
                            id="intervalo_previsto"
                            name="intervalo_previsto"
                            value="<?= htmlspecialchars($formIntervalo) ?>"
                            class="app-input font-mono font-semibold tabular-nums"
                        >
                        <small class="mt-1 block text-xs text-muted">Configurada separadamente da carga efetivamente trabalhada (ex.: 01:00).</small>
                    </div>

                    <div class="flex items-start pt-1 sm:pt-6">
                        <label class="flex cursor-pointer items-start gap-2.5 text-xs leading-relaxed text-ink-soft">
                            <input
                                type="checkbox"
                                name="intervalo_pre_assinalado"
                                value="1"
                                <?= $formPreAssinalado ? 'checked' : '' ?>
                                class="mt-0.5 size-4 shrink-0 cursor-pointer accent-teal-600"
                            >
                            <span>
                                <strong class="block font-semibold text-ink">Intervalo pré-assinalado (CLT art. 74, § 2º)</strong>
                                Quando apenas Entrada e Saída forem registradas, desconta automaticamente a duração prevista do intervalo em vez de apontar pendência.
                            </span>
                        </label>
                    </div>
                </div>
            </fieldset>

            <!-- Passo 4: Carga horária e horários previstos -->
            <fieldset class="space-y-4 border-t border-line pt-5">
                <legend class="text-sm font-bold text-ink">4. Carga horária e horários</legend>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label for="carga_diaria_padrao" class="block text-xs font-semibold text-ink">Carga diária prevista</label>
                        <input
                            type="time"
                            step="60"
                            id="carga_diaria_padrao"
                            name="carga_diaria_padrao"
                            value="<?= htmlspecialchars($formCargaDiaria) ?>"
                            required
                            class="app-input font-mono font-semibold tabular-nums"
                        >
                        <small class="mt-1 block text-xs text-muted">Horas efetivamente trabalhadas no dia (sem contar o intervalo).</small>
                    </div>

                    <div>
                        <label for="entrada_prevista" class="block text-xs font-semibold text-ink">Entrada prevista (opcional)</label>
                        <input
                            type="time"
                            step="60"
                            id="entrada_prevista"
                            name="entrada_prevista"
                            value="<?= htmlspecialchars($formEntrada) ?>"
                            class="app-input font-mono font-semibold tabular-nums"
                        >
                    </div>

                    <div>
                        <label for="saida_prevista" class="block text-xs font-semibold text-ink">Saída prevista (opcional)</label>
                        <input
                            type="time"
                            step="60"
                            id="saida_prevista"
                            name="saida_prevista"
                            value="<?= htmlspecialchars($formSaida) ?>"
                            class="app-input font-mono font-semibold tabular-nums"
                        >
                    </div>

                    <div>
                        <label for="carga_semanal_prevista" class="block text-xs font-semibold text-ink">Carga semanal prevista (HH:MM)</label>
                        <input
                            type="text"
                            id="carga_semanal_prevista"
                            name="carga_semanal_prevista"
                            value="<?= htmlspecialchars($formCargaSemanal) ?>"
                            placeholder="Ex.: 40:00"
                            <?= $formCargaSemanalManual ? '' : 'readonly' ?>
                            class="app-input font-mono font-semibold tabular-nums read-only:bg-canvas read-only:text-muted"
                        >
                        <label class="mt-1.5 inline-flex cursor-pointer items-center gap-1.5 text-xs text-muted">
                            <input
                                type="checkbox"
                                id="carga_semanal_manual"
                                name="carga_semanal_manual"
                                value="1"
                                <?= $formCargaSemanalManual ? 'checked' : '' ?>
                                class="size-3.5 cursor-pointer accent-teal-600"
                            >
                            Ajustar total semanal manualmente
                        </label>
                    </div>
                </div>

                <div class="flex flex-wrap gap-5">
                    <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-ink">
                        <input
                            type="checkbox"
                            id="atravessa_meia_noite"
                            name="atravessa_meia_noite"
                            value="1"
                            <?= $formMeiaNoite ? 'checked' : '' ?>
                            class="size-4 cursor-pointer accent-teal-600"
                        >
                        Turno noturno / jornada atravessa a meia-noite (ex.: 19:00 às 07:00)
                    </label>

                    <label
                        data-toggle-distribuicao-wrap
                        class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-ink <?= in_array($formEscala, ['5x2', '4x3', '6x1'], true) ? '' : 'hidden' ?>"
                    >
                        <input
                            type="checkbox"
                            id="modo_distribuicao_por_dia"
                            name="modo_distribuicao"
                            value="por_dia"
                            <?= $formModoDistribuicao === 'por_dia' ? 'checked' : '' ?>
                            class="size-4 cursor-pointer accent-teal-600"
                        >
                        Distribuir horas diferentes por dia da semana (ex.: 8h Seg–Sex e 4h Sáb)
                    </label>
                </div>

                <!-- Distribuição individualizada por dia da semana -->
                <div data-painel-distribuicao class="rounded-xl border border-line bg-surface-muted p-4 <?= ($formModoDistribuicao === 'por_dia' && in_array($formEscala, ['5x2', '4x3', '6x1'], true)) ? '' : 'hidden' ?>">
                    <span class="block text-xs font-bold text-ink">Carga por dia da semana</span>
                    <p class="mt-0.5 text-xs text-muted">Ajuste a carga prevista de cada dia trabalhado e marque se algum dia específico dispensa intervalo (ex.: sábado de 4h).</p>
                    <div class="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
                        <?php foreach (Jornada::DIAS_SEMANA_COMPLETOS as $dNum => $dNome): ?>
                            <div class="rounded-lg border border-line bg-surface p-2.5" data-dist-dia="<?= $dNum ?>">
                                <label for="carga_dia_<?= $dNum ?>" class="block text-xs font-semibold text-ink"><?= htmlspecialchars($dNome) ?></label>
                                <input
                                    type="time"
                                    step="60"
                                    id="carga_dia_<?= $dNum ?>"
                                    name="cargas_dia[<?= $dNum ?>]"
                                    value="<?= htmlspecialchars($formCargasDia[$dNum] ?? $formCargaDiaria) ?>"
                                    class="mt-1 block w-full rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 font-mono text-xs font-semibold text-ink tabular-nums"
                                >
                                <label class="mt-1.5 inline-flex cursor-pointer items-center gap-1.5 text-xs text-muted">
                                    <input
                                        type="checkbox"
                                        name="sem_intervalo_dia[<?= $dNum ?>]"
                                        value="1"
                                        <?= !empty($formSemIntervaloDia[$dNum]) ? 'checked' : '' ?>
                                        class="size-3.5 accent-teal-600"
                                    >
                                    Sem intervalo neste dia
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Opções complementares (progressivas) -->
                <details class="rounded-xl border border-line bg-surface-muted">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-4 py-3 text-xs font-bold text-ink">
                        <span>Opções avançadas: tolerância, feriados e acordo coletivo</span>
                        <?= Ponto::icone('chevron', 'size-4 text-muted') ?>
                    </summary>
                    <div class="grid grid-cols-1 gap-4 border-t border-line p-4 sm:grid-cols-3">
                        <div>
                            <label for="tolerancia_minutos" class="block text-xs font-semibold text-ink">Tolerância diária (min)</label>
                            <input
                                type="number"
                                id="tolerancia_minutos"
                                name="tolerancia_minutos"
                                min="0"
                                max="60"
                                value="<?= (int) $formTolerancia ?>"
                                class="app-input font-mono font-semibold tabular-nums"
                            >
                            <small class="mt-1 block text-xs text-muted">CLT art. 58, § 1º prevê 10 min diários.</small>
                        </div>

                        <div>
                            <label for="acordo_coletivo_ref" class="block text-xs font-semibold text-ink">Acordo / Convenção Coletiva (opcional)</label>
                            <input
                                type="text"
                                id="acordo_coletivo_ref"
                                name="acordo_coletivo_ref"
                                maxlength="150"
                                placeholder="Ex.: CCT 2026/2027 — compensação 12x36"
                                value="<?= htmlspecialchars($formAcordo) ?>"
                                class="app-input"
                            >
                        </div>

                        <div class="flex items-start sm:pt-6">
                            <label class="flex cursor-pointer items-start gap-2 text-xs leading-relaxed text-ink-soft">
                                <input
                                    type="checkbox"
                                    name="trabalha_feriados"
                                    value="1"
                                    <?= $formTrabalhaFeriados ? 'checked' : '' ?>
                                    class="mt-0.5 size-4 shrink-0 cursor-pointer accent-teal-600"
                                >
                                <span>
                                    <strong class="block font-semibold text-ink">Escala mantém plantão em feriados</strong>
                                    Marque se sua escala (ex.: 12x36) não dispensa automaticamente a meta em feriados nacionais.
                                </span>
                            </label>
                        </div>
                    </div>
                </details>
            </fieldset>

            <!-- Passo 5: Painel de Simulação / Prévia antes de salvar -->
            <section
                id="painel-simulacao-jornada"
                aria-live="polite"
                class="space-y-3 rounded-xl border border-accent/30 bg-accent-soft/30 p-4 sm:p-5"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-ink">Prévia e simulação antes de salvar</h3>
                        <p class="text-xs text-muted">Confira a carga horária, os dias de trabalho/descanso e as marcações exigidas antes de confirmar.</p>
                    </div>
                    <button
                        type="submit"
                        name="acao_form"
                        value="simular"
                        class="inline-flex cursor-pointer items-center justify-center rounded-lg border border-line-strong bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs transition-colors hover:bg-surface-muted"
                    >
                        Simular no servidor
                    </button>
                </div>

                <?php if (is_array($simulacaoJornada)): ?>
                    <?php
                    $simPeriodo = $simulacaoJornada['periodo'];
                    $simConflito = $simulacaoJornada['conflito'];
                    $simAlertas = $simulacaoJornada['alertas_legais'];
                    ?>
                    <div class="space-y-3 rounded-xl border border-line bg-surface p-4" data-simulacao-servidor>
                        <?php if (!$simConflito['valido']): ?>
                            <p role="alert" class="rounded-lg border border-danger-line bg-danger-soft px-3 py-2 text-xs font-semibold text-danger-ink">
                                <?= htmlspecialchars((string) $simConflito['erro']) ?>
                            </p>
                        <?php elseif (!empty($simConflito['encerrar_anterior'])): ?>
                            <p class="rounded-lg border border-info-line bg-info-soft px-3 py-2 text-xs font-medium text-info-ink">
                                Ao salvar, a configuração aberta anterior será encerrada automaticamente em
                                <strong class="font-mono"><?= htmlspecialchars($fmtData((string) $simConflito['encerrar_anterior']['novo_vigencia_fim'])) ?></strong>,
                                preservando o cálculo dos meses anteriores.
                            </p>
                        <?php endif; ?>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div class="rounded-lg border border-line bg-surface-muted p-3">
                                <span class="block text-xs text-muted">Carga semanal prevista</span>
                                <strong class="mt-0.5 block font-mono text-sm font-bold text-ink"><?= Jornada::formatarMinutos((int) $simPeriodo['carga_semanal_minutos']) ?></strong>
                            </div>
                            <div class="rounded-lg border border-line bg-surface-muted p-3">
                                <span class="block text-xs text-muted">Projeção em <?= htmlspecialchars((string) $simPeriodo['mes_referencia_nome']) ?></span>
                                <strong class="mt-0.5 block font-mono text-sm font-bold text-ink"><?= Jornada::formatarMinutos((int) $simPeriodo['minutos_previstos_mes']) ?></strong>
                                <span class="text-xs text-muted"><?= (int) $simPeriodo['dias_trabalho_mes'] ?> dias previstos</span>
                            </div>
                            <div class="rounded-lg border border-line bg-surface-muted p-3">
                                <span class="block text-xs text-muted">Marcações exigidas por dia</span>
                                <strong class="mt-0.5 block text-xs font-bold text-ink">
                                    <?= implode(' · ', array_map(static fn(string $c): string => Jornada::CAMPOS_BATIDA[$c] ?? $c, $simPeriodo['campos_exigidos'])) ?>
                                </strong>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-1.5 sm:grid-cols-7">
                            <?php foreach ($simPeriodo['dias'] as $dSim): ?>
                                <div class="rounded-lg border px-2 py-1.5 text-center <?= $dSim['trabalha_previsto'] ? 'border-accent/40 bg-accent-soft/60 text-ink' : 'border-line bg-surface-muted text-muted' ?>">
                                    <span class="block text-xs font-semibold"><?= htmlspecialchars($dSim['dia_semana']) ?> <?= htmlspecialchars($dSim['data_curta']) ?></span>
                                    <span class="block font-mono text-xs font-bold">
                                        <?= $dSim['trabalha_previsto']
                                            ? ConfiguracaoJornada::formatarDuracaoInput((int) $dSim['carga_prevista_minutos'])
                                            : ($dSim['eh_feriado'] ? 'Feriado' : 'Descanso') ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <?php if ($simAlertas !== []): ?>
                            <div class="space-y-1.5 border-t border-line pt-3">
                                <span class="block text-xs font-bold text-warning-ink">Alertas informativos da legislação para esta simulação:</span>
                                <?php foreach ($simAlertas as $alerta): ?>
                                    <p class="rounded-lg border border-warning-line bg-warning-soft/60 px-3 py-2 text-xs text-warning-ink">
                                        <strong><?= htmlspecialchars($alerta['titulo']) ?>:</strong> <?= htmlspecialchars($alerta['mensagem']) ?>
                                    </p>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div data-simulacao-cliente class="space-y-3"></div>
            </section>
        </div>

        <div class="flex flex-col gap-3 border-t border-line bg-surface-muted px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <small class="text-xs text-muted">
                As configurações anteriores não são sobrescritas; cada mês usa a regra vigente em cada data.
            </small>
            <button
                type="submit"
                name="acao_form"
                value="salvar"
                class="inline-flex w-full cursor-pointer items-center justify-center rounded-xl bg-accent px-5 py-2.5 text-sm font-bold text-on-accent shadow-xs transition-colors hover:bg-accent-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 sm:w-auto"
            >
                <?= $formConfigId > 0 ? 'Salvar correção' : 'Salvar configuração' ?>
            </button>
        </div>
    </form>

    <!-- 3. Histórico completo de configurações -->
    <article class="overflow-hidden rounded-2xl border border-line bg-surface shadow-2xs">
        <div class="border-b border-line px-5 py-4 sm:px-6">
            <h3 class="text-sm font-bold tracking-tight text-ink">Histórico de configurações e vigências</h3>
            <p class="mt-0.5 text-xs text-muted">Todas as configurações passadas, vigente e futuras ficam preservadas para garantir consistência histórica.</p>
        </div>

        <?php if ($todasConfiguracoes === []): ?>
            <p class="px-5 py-6 text-xs text-muted sm:px-6">Nenhuma configuração cadastrada ainda.</p>
        <?php else: ?>
            <ul class="divide-y divide-line">
                <?php foreach ($todasConfiguracoes as $cfg):
                    $idCfg = (int) ($cfg['id'] ?? 0);
                    $statusCfg = (string) ($cfg['status'] ?? 'ativa');
                    $inicioCfg = (string) $cfg['vigencia_inicio'];
                    $fimCfg = $cfg['vigencia_fim'];
                    $ehCancelada = $statusCfg === 'cancelada';
                    $ehFutura = !$ehCancelada && $inicioCfg > $hoje;
                    $ehVigente = !$ehCancelada && $inicioCfg <= $hoje && ($fimCfg === null || $fimCfg >= $hoje);
                    $badgeTexto = $ehCancelada
                        ? 'Cancelada'
                        : ($ehFutura ? 'Agendada' : ($ehVigente ? 'Vigente' : 'Encerrada'));
                    $badgeClasse = $ehCancelada
                        ? 'badge-tipo badge-comp-isento'
                        : ($ehFutura ? 'badge-tipo badge-tipo-atestado' : ($ehVigente ? 'badge-tipo badge-tipo-feriado' : 'badge-tipo badge-tipo-normal'));
                ?>
                    <li class="px-5 py-4 sm:px-6">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="<?= $badgeClasse ?>"><?= $badgeTexto ?></span>
                                    <span class="font-mono text-xs font-semibold text-ink tabular-nums">
                                        <?= htmlspecialchars($fmtData($inicioCfg)) ?> → <?= htmlspecialchars($fmtData($fimCfg)) ?>
                                    </span>
                                    <?php if (!empty($cfg['corrigida_retroativamente'])): ?>
                                        <span class="badge-tipo badge-comp-pendente" title="<?= htmlspecialchars((string) ($cfg['motivo_ultima_alteracao'] ?? 'Correção histórica auditada')) ?>">
                                            Corrigida retroativamente
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <p class="text-sm font-bold text-ink">
                                    <?= htmlspecialchars((string) ($cfg['nome_configuracao'] ?: ConfiguracaoJornada::descreverResumo($cfg))) ?>
                                </p>
                                <p class="text-xs text-muted">
                                    <?= htmlspecialchars(ConfiguracaoJornada::descreverResumo($cfg)) ?>
                                    · Tolerância ±<?= (int) $cfg['tolerancia_minutos'] ?> min
                                    <?php if (!empty($cfg['atravessa_meia_noite'])): ?> · Turno noturno<?php endif; ?>
                                    <?php if (!empty($cfg['intervalo_pre_assinalado'])): ?> · Intervalo pré-assinalado<?php endif; ?>
                                    <?php if (!empty($cfg['acordo_coletivo_ref'])): ?> · <?= htmlspecialchars((string) $cfg['acordo_coletivo_ref']) ?><?php endif; ?>
                                </p>
                                <?php if (!empty($cfg['motivo_ultima_alteracao'])): ?>
                                    <p class="text-xs text-ink-soft">
                                        <span class="font-medium">Registro:</span> <?= htmlspecialchars((string) $cfg['motivo_ultima_alteracao']) ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <?php if (!$ehCancelada && $idCfg > 0): ?>
                                <div class="flex shrink-0 flex-wrap items-center gap-2">
                                    <a
                                        href="/configuracoes?categoria=jornada&editar=<?= $idCfg ?>#form-jornada"
                                        class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface px-3 py-1.5 text-xs font-semibold text-ink-soft transition-colors hover:bg-surface-muted hover:text-ink"
                                    >
                                        <?= $ehFutura ? 'Editar' : 'Corrigir' ?>
                                    </a>

                                    <?php if ($ehFutura): ?>
                                        <form
                                            method="post"
                                            action="/configuracoes/jornada/cancelar"
                                            data-confirmar="Cancelar o agendamento iniciado em <?= htmlspecialchars($fmtData($inicioCfg)) ?>?"
                                            data-confirmar-titulo="Cancelar agendamento?"
                                            data-confirmar-acao="Cancelar"
                                        >
                                            <?= Csrf::campo() ?>
                                            <input type="hidden" name="configuracao_id" value="<?= $idCfg ?>">
                                            <button
                                                type="submit"
                                                class="inline-flex cursor-pointer items-center justify-center rounded-lg border border-danger-line bg-surface px-3 py-1.5 text-xs font-semibold text-danger-ink hover:bg-danger-soft"
                                            >
                                                Cancelar
                                            </button>
                                        </form>
                                    <?php elseif ($fimCfg === null): ?>
                                        <details class="relative">
                                            <summary class="inline-flex cursor-pointer list-none items-center justify-center rounded-lg border border-line-strong bg-surface px-3 py-1.5 text-xs font-semibold text-ink-soft hover:bg-surface-muted">
                                                Definir término
                                            </summary>
                                            <form method="post" action="/configuracoes/jornada/encerrar" class="mt-2 space-y-2 rounded-xl border border-line bg-surface-muted p-3">
                                                <?= Csrf::campo() ?>
                                                <input type="hidden" name="configuracao_id" value="<?= $idCfg ?>">
                                                <label class="block text-xs font-semibold text-ink">
                                                    Data final
                                                    <input type="date" name="vigencia_fim" min="<?= htmlspecialchars($inicioCfg) ?>" value="<?= htmlspecialchars($hoje) ?>" required class="mt-1 block w-full rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 font-mono text-xs text-ink">
                                                </label>
                                                <label class="block text-xs font-semibold text-ink">
                                                    Motivo (obrigatório se data passada)
                                                    <input type="text" name="motivo_alteracao" maxlength="255" placeholder="Motivo do encerramento" class="mt-1 block w-full rounded-lg border border-line-strong bg-surface px-2.5 py-1.5 text-xs text-ink">
                                                </label>
                                                <button type="submit" class="inline-flex w-full cursor-pointer items-center justify-center rounded-lg bg-accent px-3 py-1.5 text-xs font-bold text-on-accent hover:bg-accent-hover">
                                                    Confirmar término
                                                </button>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>

    <!-- 4. Trilha de auditoria das configurações -->
    <?php if ($historicoJornada !== []): ?>
        <details class="group overflow-hidden rounded-2xl border border-line bg-surface shadow-2xs">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-4 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent sm:px-6">
                <div>
                    <span class="block text-sm font-bold text-ink">Auditoria das alterações de jornada</span>
                    <span class="mt-0.5 block text-xs text-muted">Registro imutável de criações, agendamentos, encerramentos e correções retroativas.</span>
                </div>
                <span class="inline-flex shrink-0 items-center rounded-md bg-canvas px-2 py-0.5 font-mono text-xs font-semibold text-ink-soft ring-1 ring-inset ring-line">
                    <?= count($historicoJornada) ?>
                </span>
            </summary>

            <ol class="divide-y divide-line border-t border-line">
                <?php foreach ($historicoJornada as $ev):
                    $acaoEv = (string) ($ev['acao'] ?? '');
                    $antesEv = json_decode((string) ($ev['dados_antes'] ?? ''), true) ?: [];
                    $depoisEv = json_decode((string) ($ev['dados_depois'] ?? ''), true) ?: [];
                    $resumoDepois = $depoisEv !== [] ? ConfiguracaoJornada::descreverResumo($depoisEv) : '';
                ?>
                    <li class="px-5 py-3.5 text-xs sm:px-6">
                        <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                            <strong class="font-semibold text-ink"><?= htmlspecialchars($rotulosAcaoHist[$acaoEv] ?? $acaoEv) ?></strong>
                            <span class="text-faint" aria-hidden="true">·</span>
                            <span class="font-mono text-muted">Config #<?= (int) ($ev['configuracao_id'] ?? 0) ?></span>
                            <span class="text-faint" aria-hidden="true">·</span>
                            <span class="font-mono tabular-nums text-muted"><?= htmlspecialchars((string) ($ev['criado_em_br'] ?? '')) ?></span>
                        </div>
                        <?php if (!empty($ev['motivo'])): ?>
                            <p class="mt-1 text-ink-soft"><span class="font-medium">Motivo:</span> <?= htmlspecialchars((string) $ev['motivo']) ?></p>
                        <?php endif; ?>
                        <?php if ($resumoDepois !== ''): ?>
                            <p class="mt-0.5 font-mono text-muted">
                                <?= htmlspecialchars($fmtData($depoisEv['vigencia_inicio'] ?? null)) ?> → <?= htmlspecialchars($fmtData($depoisEv['vigencia_fim'] ?? null)) ?> · <?= htmlspecialchars($resumoDepois) ?>
                            </p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </details>
    <?php endif; ?>
</div>
