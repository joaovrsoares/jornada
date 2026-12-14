<?php

declare(strict_types=1);

namespace App\Apresentacao;

use App\Dominio\ApuradorJornada;
use App\Dominio\Jornada;

/**
 * Apresentação dos registros de ponto: rótulos de classe, ícones e células.
 *
 * Separado do domínio para que as regras de negócio possam ser testadas sem
 * depender de HTML ou de classes CSS.
 */
final class Ponto
{
    public const CAMPOS_BATIDA_CURTOS = [
        'entrada' => 'Entrada',
        'saida_intervalo' => 'Saí. int.',
        'retorno_intervalo' => 'Retorno',
        'saida' => 'Saída',
    ];

    public const CLASSES_TIPO = [
        'normal' => 'badge-tipo badge-tipo-normal',
        'atestado' => 'badge-tipo badge-tipo-atestado',
        'ferias' => 'badge-tipo badge-tipo-ferias',
        'folga' => 'badge-tipo badge-tipo-folga',
        'feriado' => 'badge-tipo badge-tipo-feriado',
        'falta' => 'badge-tipo badge-tipo-falta',
    ];

    public const CLASSES_TIPO_ESCURO = [
        'normal' => 'bg-zinc-800 text-zinc-300 ring-1 ring-inset ring-zinc-700',
        'atestado' => 'bg-sky-500/15 text-sky-300 ring-1 ring-inset ring-sky-400/30',
        'ferias' => 'bg-indigo-500/15 text-indigo-300 ring-1 ring-inset ring-indigo-400/30',
        'folga' => 'bg-teal-500/15 text-teal-300 ring-1 ring-inset ring-teal-400/30',
        'feriado' => 'bg-emerald-500/15 text-emerald-300 ring-1 ring-inset ring-emerald-400/30',
        'falta' => 'bg-red-500/15 text-red-300 ring-1 ring-inset ring-red-400/30',
    ];

    public const CLASSES_COMPROVACAO = [
        'comprovado' => 'badge-tipo badge-comp-provado',
        'parcial' => 'badge-tipo badge-comp-parcial',
        'pendente' => 'badge-tipo badge-comp-pendente',
        'isento' => 'badge-tipo badge-comp-isento',
    ];

    public const CLASSES_COMPROVACAO_ESCURO = [
        'comprovado' => 'bg-emerald-500/15 text-emerald-300 ring-1 ring-inset ring-emerald-400/30',
        'parcial' => 'bg-teal-500/15 text-teal-300 ring-1 ring-inset ring-teal-400/30',
        'pendente' => 'bg-amber-500/15 text-amber-300 ring-1 ring-inset ring-amber-400/30',
        'isento' => 'bg-zinc-800 text-zinc-400 ring-1 ring-inset ring-zinc-700',
    ];

    /**
     * @param array<string, mixed> $r
     * @param int|array<string, mixed> $cargaOuDiaEscala
     * @return array<string, mixed>
     */
    public static function enriquecerRegistro(
        array $r,
        int|array $cargaOuDiaEscala,
        int $toleranciaMinutos = 0,
        ?string $hoje = null
    ): array {
        $comp = Jornada::statusComprovacao($r);
        $tipo = (string) ($r['tipo'] ?? 'normal');

        if (is_array($cargaOuDiaEscala)) {
            $apurado = ApuradorJornada::apurarDia($r, $cargaOuDiaEscala, $hoje);
            $r['minutos_previstos'] = $apurado['minutos_previstos'];
            $r['minutos_permanencia'] = $apurado['minutos_permanencia'];
            $r['minutos_intervalo'] = $apurado['minutos_intervalo'];
            $r['minutos_trabalhados'] = $apurado['minutos_trabalhados'];
            $r['minutos_extras'] = $apurado['minutos_extras'];
            $r['minutos_faltantes'] = $apurado['minutos_faltantes'];
            $r['saldo_minutos'] = $apurado['saldo_minutos'];
            $r['situacao_marcacao'] = $apurado['situacao_marcacao'];
            $r['marcacoes_ausentes'] = $apurado['marcacoes_ausentes'];
            $r['campos_exibidos'] = $apurado['campos_exibidos'];
            $r['atravessa_meia_noite'] = $apurado['atravessa_meia_noite'];
            $r['cruzou_meia_noite'] = $apurado['cruzou_meia_noite'];
            $r['rotulo_escala_dia'] = $apurado['rotulo_escala_dia'];
            $r['classe_saldo'] = $apurado['situacao_marcacao'] === 'incompleta'
                ? 'badge-tipo badge-comp-pendente'
                : self::classeBadgeSaldo($r['saldo_minutos']);
        } else {
            $r['minutos_trabalhados'] = Jornada::calcularMinutos($r);
            $r['saldo_minutos'] = Jornada::calcularSaldoDia($r, $cargaOuDiaEscala, $toleranciaMinutos);
            $r['classe_saldo'] = self::classeBadgeSaldo($r['saldo_minutos']);
            $r['campos_exibidos'] = array_keys(Jornada::CAMPOS_BATIDA);
            $r['situacao_marcacao'] = !empty($r['saida']) ? 'completa' : 'em_andamento';
            $r['marcacoes_ausentes'] = [];
        }

        $r['classe_comprovacao'] = self::CLASSES_COMPROVACAO[$comp['status']];
        $r['classe_tipo'] = self::CLASSES_TIPO[$tipo] ?? self::CLASSES_TIPO['normal'];
        $r['rotulo_tipo'] = Jornada::ROTULOS_TIPO[$tipo] ?? $tipo;
        $r['rotulo_comprovacao'] = $comp['rotulo'];
        $r['texto_comprovacao'] = $comp['batidas'] === 0
            ? 'Nenhuma batida registrada'
            : "{$comp['fotos']} de {$comp['batidas']} batidas com foto do comprovante";

        return $r;
    }

    public static function classeBadgeSaldo(?int $saldo): string
    {
        if ($saldo === null) {
            return 'badge-tipo badge-saldo-neutro';
        }
        if ($saldo > 0) {
            return 'badge-tipo badge-saldo-positivo';
        }
        if ($saldo < 0) {
            return 'badge-tipo badge-saldo-negativo';
        }

        return 'badge-tipo badge-saldo-neutro';
    }

    public static function renderizarCelulaBatida(array $item, string $campo): string
    {
        $valor = Jornada::horaCurta($item[$campo] ?? null);
        if ($valor === '') {
            return '—';
        }

        if (empty($item['foto_' . $campo])) {
            return htmlspecialchars($valor);
        }

        $dataIso = (string) ($item['data'] ?? '');
        $dataBr = date('d/m/Y', strtotime($dataIso));
        $rotulo = Jornada::CAMPOS_BATIDA[$campo] ?? $campo;
        $url = '/comprovante?data=' . urlencode($dataIso) . '&campo=' . urlencode($campo);
        $titulo = "{$rotulo} — {$dataBr} às {$valor}";

        return sprintf(
            '<button type="button" class="group -m-2 inline-flex cursor-pointer items-center rounded-lg p-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600" data-comprovante-url="%s" data-comprovante-titulo="%s" title="Ver comprovante de %s">'
            . '<span class="time-comprovante inline-flex items-center gap-1 rounded-md border px-1.5 py-0.5 font-mono text-xs font-semibold tabular-nums transition-colors">%s <span class="text-xs font-bold" aria-hidden="true">✓</span></span>'
            . '</button>',
            htmlspecialchars($url),
            htmlspecialchars($titulo),
            htmlspecialchars(strtolower($rotulo)),
            htmlspecialchars($valor)
        );
    }

    public static function jsonMapaCalendario(array $mapa): string
    {
        return htmlspecialchars(
            json_encode($mapa, JSON_UNESCAPED_UNICODE) ?: '{}',
            ENT_QUOTES,
            'UTF-8'
        );
    }

    public static function icone(string $nome, string $classe = 'size-4', array $atributos = []): string
    {
        $icones = [
            'editar' => ['0 0 24 24', '<path d="M21 20.9998H13M2.5 21.4998L8.04927 19.3655C8.40421 19.229 8.58168 19.1607 8.74772 19.0716C8.8952 18.9924 9.0358 18.901 9.16804 18.7984C9.31692 18.6829 9.45137 18.5484 9.72028 18.2795L21 6.99982C22.1046 5.89525 22.1046 4.10438 21 2.99981C19.8955 1.89525 18.1046 1.89524 17 2.99981L5.72028 14.2795C5.45138 14.5484 5.31692 14.6829 5.20139 14.8318C5.09877 14.964 5.0074 15.1046 4.92823 15.2521C4.83911 15.4181 4.77085 15.5956 4.63433 15.9506L2.5 21.4998ZM2.5 21.4998L4.55812 16.1488C4.7054 15.7659 4.77903 15.5744 4.90534 15.4867C5.01572 15.4101 5.1523 15.3811 5.2843 15.4063C5.43533 15.4351 5.58038 15.5802 5.87048 15.8703L8.12957 18.1294C8.41967 18.4195 8.56472 18.5645 8.59356 18.7155C8.61877 18.8475 8.58979 18.9841 8.51314 19.0945C8.42545 19.2208 8.23399 19.2944 7.85107 19.4417L2.5 21.4998Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'],
            'excluir' => ['0 0 24 24', '<path d="M16 6V5.2C16 4.0799 16 3.51984 15.782 3.09202C15.5903 2.71569 15.2843 2.40973 14.908 2.21799C14.4802 2 13.9201 2 12.8 2H11.2C10.0799 2 9.51984 2 9.09202 2.21799C8.71569 2.40973 8.40973 2.71569 8.21799 3.09202C8 3.51984 8 4.0799 8 5.2V6M10 11.5V16.5M14 11.5V16.5M3 6H21M19 6V17.2C19 18.8802 19 19.7202 18.673 20.362C18.3854 20.9265 17.9265 21.3854 17.362 21.673C16.7202 22 15.8802 22 14.2 22H9.8C8.11984 22 7.27976 22 6.63803 21.673C6.07354 21.3854 5.6146 20.9265 5.32698 20.362C5 19.7202 5 18.8802 5 17.2V6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'],
            'calendario' => ['0 0 20 20', '<path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2Zm-1 5.5c-.69 0-1.25.56-1.25 1.25v6.5c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25v-6.5c0-.69-.56-1.25-1.25-1.25H4.75Z" clip-rule="evenodd" />'],
            'chevron' => ['0 0 20 20', '<path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />'],
            'camera' => ['0 0 20 20', '<path fill-rule="evenodd" d="M1 8a2 2 0 0 1 2-2h.93a2 2 0 0 0 1.664-.89l.812-1.22A2 2 0 0 1 8.07 3h3.86a2 2 0 0 1 1.664.89l.812 1.22A2 2 0 0 0 16.07 6H17a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8Zm13.5 3a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0ZM10 14a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" clip-rule="evenodd" />'],
            'ajustes' => ['0 0 20 20', '<path fill-rule="evenodd" d="M7.84 1.804A1 1 0 0 1 8.82 1h2.36a1 1 0 0 1 .98.804l.331 1.652a6.993 6.993 0 0 1 1.929 1.115l1.598-.54a1 1 0 0 1 1.186.447l1.18 2.044a1 1 0 0 1-.205 1.251l-1.267 1.113a7.047 7.047 0 0 1 0 2.228l1.267 1.113a1 1 0 0 1 .206 1.25l-1.18 2.045a1 1 0 0 1-1.187.447l-1.598-.54a6.993 6.993 0 0 1-1.929 1.115l-.33 1.652a1 1 0 0 1-.98.804H8.82a1 1 0 0 1-.98-.804l-.331-1.652a6.993 6.993 0 0 1-1.929-1.115l-1.598.54a1 1 0 0 1-1.186-.447l-1.18-2.044a1 1 0 0 1 .205-1.251l1.267-1.114a7.05 7.05 0 0 1 0-2.227L1.821 7.773a1 1 0 0 1-.206-1.25l1.18-2.045a1 1 0 0 1 1.187-.447l1.598.54A6.992 6.992 0 0 1 7.51 3.456l.33-1.652ZM10 13a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" clip-rule="evenodd" />'],
            'usuario' => ['0 0 20 20', '<path fill-rule="evenodd" d="M10 10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8.5a7 7 0 1 1 14 0 .75.75 0 0 1-.75.75h-12.5A.75.75 0 0 1 3 18.5Z" clip-rule="evenodd" />'],
            'paleta' => ['0 0 20 20', '<path fill-rule="evenodd" d="M10 18a8 8 0 1 1 0-16c4.42 0 8 3.13 8 7 0 2.2-1.8 4-4 4h-1.2c-.66 0-1.2.54-1.2 1.2 0 .3.11.57.3.8.2.24.3.53.3.85A2.15 2.15 0 0 1 10 18Zm-3.5-8a1.25 1.25 0 1 0 0-2.5 1.25 1.25 0 0 0 0 2.5Zm2.5-3.5a1.25 1.25 0 1 0 0-2.5 1.25 1.25 0 0 0 0 2.5Zm4 0a1.25 1.25 0 1 0 0-2.5 1.25 1.25 0 0 0 0 2.5Zm2.5 3.5a1.25 1.25 0 1 0 0-2.5 1.25 1.25 0 0 0 0 2.5Z" clip-rule="evenodd" />'],
            'escudo' => ['0 0 20 20', '<path fill-rule="evenodd" d="M10 1.5 3.5 4v5.2c0 4.05 2.77 7.72 6.5 8.8 3.73-1.08 6.5-4.75 6.5-8.8V4L10 1.5Zm3.28 6.03a.75.75 0 0 0-1.06-1.06L9 9.69 7.78 8.47a.75.75 0 0 0-1.06 1.06l1.75 1.75a.75.75 0 0 0 1.06 0l3.75-3.75Z" clip-rule="evenodd" />'],
            'download' => ['0 0 20 20', '<path fill-rule="evenodd" d="M10 2a.75.75 0 0 1 .75.75v8.19l2.72-2.72a.75.75 0 1 1 1.06 1.06l-4 4a.75.75 0 0 1-1.06 0l-4-4a.75.75 0 1 1 1.06-1.06l2.72 2.72V2.75A.75.75 0 0 1 10 2ZM4 12.75a.75.75 0 0 1 .75.75v2.5c0 .41.34.75.75.75h9c.41 0 .75-.34.75-.75v-2.5a.75.75 0 0 1 1.5 0v2.5A2.25 2.25 0 0 1 14.5 18h-9A2.25 2.25 0 0 1 3.25 15.75v-2.5a.75.75 0 0 1 .75-.75Z" clip-rule="evenodd" />'],
            'relogio' => ['0 0 20 20', '<path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-13a.75.75 0 0 0-1.5 0v5c0 .414.336.75.75.75h4a.75.75 0 0 0 0-1.5h-3.25V5Z" clip-rule="evenodd" />'],
            'info' => ['0 0 20 20', '<path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm1-11a1 1 0 1 1-2 0 1 1 0 0 1 2 0Zm-1 3a.75.75 0 0 1 .75.75v4a.75.75 0 0 1-1.5 0v-4A.75.75 0 0 1 10 10Z" clip-rule="evenodd" />'],
        ];

        [$viewBox, $conteudo] = $icones[$nome] ?? ['0 0 20 20', ''];
        $preenchimento = $viewBox === '0 0 24 24' ? 'fill="none"' : 'fill="currentColor"';

        $extras = '';
        foreach ($atributos as $atributo => $valor) {
            $extras .= ' ' . $atributo . '="' . $valor . '"';
        }

        return '<svg class="' . $classe . '"' . $extras . ' viewBox="' . $viewBox . '" ' . $preenchimento . ' aria-hidden="true">' . $conteudo . '</svg>';
    }
}
