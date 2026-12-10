<?php

declare(strict_types=1);

use App\Services\Ia\DetectorPdf;
use App\Services\Ia\ExpansorPeriodos;
use App\Services\Ia\ExtratorComprovante;
use App\Services\Ia\ExtratorFolha;
use App\Services\Ia\LeitorXlsx;
use App\Services\Ia\NormalizadorFolha;
use App\Services\Ia\PlanoAtualizacaoDia;
use App\Services\Ia\ProvedorAnthropic;
use App\Services\Ia\ProvedorOpenAi;
use App\Services\Ia\ProvedorVisao;
use App\Services\Ia\TransporteHttp;

require __DIR__ . '/../../app/Core/Autoloader.php';

// O php.ini de produção desliga display_errors; nos testes o erro precisa
// aparecer no terminal.
ini_set('display_errors', '1');

date_default_timezone_set('America/Sao_Paulo');

$falhas = 0;
$total = 0;

function verificar(bool $condicao, string $mensagem): void
{
    global $falhas, $total;
    $total++;

    if ($condicao) {
        echo "ok - {$mensagem}\n";
    } else {
        $falhas++;
        echo "FALHA - {$mensagem}\n";
    }
}

final class TransporteFake implements TransporteHttp
{
    /** @var array<int, array<string, mixed>> */
    public array $capturas = [];

    public function __construct(private readonly string $resposta)
    {
    }

    public function enviar(string $url, array $headers, string $corpo, int $timeout): array
    {
        $this->capturas[] = compact('url', 'headers', 'corpo', 'timeout');

        return ['status' => 200, 'corpo' => $this->resposta, 'erro' => null];
    }
}

final class ProvedorFake implements ProvedorVisao
{
    public ?string $ultimoPrompt = null;

    public function __construct(private readonly string $resposta)
    {
    }

    public function extrair(string $prompt, array $imagens, ?string $texto): string
    {
        $this->ultimoPrompt = $prompt;

        return $this->resposta;
    }
}

// Normalização
$normalizado = NormalizadorFolha::normalizar([[
    'data' => '01/10/2026',
    'entrada' => '8h',
    'saida_intervalo' => '12:00',
    'retorno_intervalo' => '13:00',
    'saida' => '17:00',
]], '2026-10');

verificar(count($normalizado['dias']) === 1, 'normaliza um dia');
verificar($normalizado['dias'][0]['data'] === '2026-10-01', 'converte data DD/MM/YYYY');
verificar($normalizado['dias'][0]['entrada'] === '08:00', 'converte hora 8h');
verificar($normalizado['dias'][0]['problemas'] === [], 'dia válido sem problemas');

$sequencia = NormalizadorFolha::normalizar([[
    'data' => '2026-10-02',
    'entrada' => '12:00',
    'saida_intervalo' => '08:00',
    'retorno_intervalo' => '13:00',
    'saida' => '17:00',
]], '2026-10');
verificar($sequencia['dias'][0]['problemas'] !== [], 'detecta sequência inválida');

$duplicado = NormalizadorFolha::normalizar([
    ['data' => '2026-10-03', 'entrada' => '08:00'],
    ['data' => '2026-10-03', 'saida' => '17:00'],
], '2026-10');
verificar(count($duplicado['dias']) === 1, 'combina datas duplicadas');
verificar($duplicado['dias'][0]['entrada'] === '08:00' && $duplicado['dias'][0]['saida'] === '17:00', 'mantém horários combinados');

$mesMisto = NormalizadorFolha::normalizar([
    ['data' => '2026-10-03', 'entrada' => '08:00'],
    ['data' => '2026-11-03', 'entrada' => '08:00'],
], '2026-10');
verificar($mesMisto['erros'] !== [], 'bloqueia meses diferentes');

// Tipos de dia
$feriado = NormalizadorFolha::normalizar([[
    'data' => '2026-11-02',
    'tipo' => 'FERIADO',
]], '2026-11');
verificar(count($feriado['dias']) === 1, 'aceita feriado sem horários');
verificar($feriado['dias'][0]['tipo'] === 'feriado', 'normaliza tipo feriado');
verificar($feriado['dias'][0]['problemas'] === [], 'feriado sem horários não tem problema');

$normalVazio = NormalizadorFolha::normalizar([[
    'data' => '2026-11-03',
    'tipo' => 'normal',
]], '2026-11');
verificar($normalVazio['dias'] === [], 'ignora dia normal sem horários');

$faltaComHorario = NormalizadorFolha::normalizar([[
    'data' => '2026-11-04',
    'tipo' => 'FALTA',
    'entrada' => '08:00',
]], '2026-11');
verificar(
    count($faltaComHorario['dias']) === 1 && $faltaComHorario['dias'][0]['tipo'] === 'normal',
    'não considera falta quando há pelo menos uma batida'
);
$avisoFalta = false;
foreach ($faltaComHorario['avisos'] as $aviso) {
    if (str_contains($aviso, 'FALTA')) {
        $avisoFalta = true;
    }
}
verificar($avisoFalta, 'avisa que FALTA com marcação foi tratada como normal');

$faltaSemHorario = NormalizadorFolha::normalizar([[
    'data' => '2026-11-06',
    'tipo' => 'FALTA',
]], '2026-11');
verificar(count($faltaSemHorario['dias']) === 1 && $faltaSemHorario['dias'][0]['tipo'] === 'falta', 'mantém falta sem batidas em dia útil');

$fimDeSemana = NormalizadorFolha::normalizar([[
    'data' => '2026-10-03',
    'tipo' => 'FOLGA',
]], '2026-10');
verificar($fimDeSemana['dias'] === [], 'ignora sábado sem batidas mesmo marcado como folga');
$avisoFimDeSemana = false;
foreach ($fimDeSemana['avisos'] as $aviso) {
    if (str_contains($aviso, 'Finais de semana')) {
        $avisoFimDeSemana = true;
    }
}
verificar($avisoFimDeSemana, 'avisa que finais de semana foram desconsiderados');

$feriadoFimDeSemana = NormalizadorFolha::normalizar([[
    'data' => '2026-11-15',
    'tipo' => 'FERIADO',
]], '2026-11');
verificar(count($feriadoFimDeSemana['dias']) === 1 && $feriadoFimDeSemana['dias'][0]['tipo'] === 'feriado', 'mantém feriado no domingo');

$fimDeSemanaTrabalhado = NormalizadorFolha::normalizar([[
    'data' => '2026-10-03',
    'tipo' => 'normal',
    'entrada' => '08:00',
]], '2026-10');
verificar(count($fimDeSemanaTrabalhado['dias']) === 1, 'mantém sábado com batida');

$tipoInvalido = NormalizadorFolha::normalizar([[
    'data' => '2026-11-05',
    'tipo' => 'inventado',
]], '2026-11');
verificar(count($tipoInvalido['dias']) === 1 && $tipoInvalido['dias'][0]['problemas'] !== [], 'sinaliza tipo desconhecido');

// Expansão de atestado/férias
$periodoAtestado = ExpansorPeriodos::expandir([[
    'tipo' => 'atestado',
    'data_inicio' => '2026-11-01',
    'dias' => 10,
]], '2026-11');
verificar(count($periodoAtestado['dias']) === 10, 'expande 10 dias de atestado');
verificar($periodoAtestado['dias'][0]['tipo'] === 'atestado' && $periodoAtestado['dias'][0]['periodo'] === true, 'marca os dias de atestado');
verificar(in_array('2026-11-01', array_column($periodoAtestado['dias'], 'data'), true), 'inclui domingo no atestado');

$periodoFerias = ExpansorPeriodos::expandir([[
    'tipo' => 'ferias',
    'data_inicio' => '2026-11-15',
    'data_fim' => '2026-11-24',
]], '2026-11');
verificar(count($periodoFerias['dias']) === 10, 'expande período de férias');
verificar(in_array('2026-11-21', array_column($periodoFerias['dias'], 'data'), true), 'inclui sábado nas férias');

$periodoInvalido = ExpansorPeriodos::expandir([[
    'tipo' => 'atestado',
    'data_inicio' => 'data errada',
    'dias' => 10,
]], '2026-11');
verificar($periodoInvalido['dias'] === [] && $periodoInvalido['avisos'] !== [], 'ignora período com data inválida');

$periodoCruzado = ExpansorPeriodos::expandir([[
    'tipo' => 'atestado',
    'data_inicio' => '2026-10-28',
    'dias' => 10,
]], '2026-10');
$normalizadoCruzado = NormalizadorFolha::normalizar($periodoCruzado['dias'], '2026-10');
verificar(count($normalizadoCruzado['dias']) === 10 && $normalizadoCruzado['erros'] === [], 'aceita atestado que atravessa o mês');

$ferias = NormalizadorFolha::normalizar([[
    'data' => '2026-11-15',
    'tipo' => 'FÉRIAS',
]], '2026-11');
verificar(count($ferias['dias']) === 1 && $ferias['dias'][0]['tipo'] === 'ferias', 'normaliza tipo férias');

// Detecção de PDF textual
$textoPdf = "Folha de ponto\n01/10/2026 08:00 12:00 13:00 17:00\n02/10/2026 08:00 12:00 13:00 17:00";
verificar(DetectorPdf::pareceFolhaTextual($textoPdf), 'detecta PDF com dados textuais');
verificar(!DetectorPdf::pareceFolhaTextual('apenas uma imagem sem texto'), 'rejeita texto insuficiente');

$textoAtestado = "CLINICA SAO LUCAS - Documento ficticio para teste\nATESTADO MEDICO\nPaciente: Marina Tavares Ficticia\nAtesto que necessita de afastamento por 3 dias a contar de 15/09/2026.\nData do atendimento: 15/09/2026 as 09:40.";
verificar(DetectorPdf::pareceFolhaTextual($textoAtestado), 'detecta atestado textual mesmo com uma única hora');

// Provedor OpenAI: payload e parsing
$transporte = new TransporteFake((string) json_encode([
    'choices' => [['message' => ['content' => '{"dias":[]}']]],
], JSON_UNESCAPED_UNICODE));

$config = [
    'model' => 'modelo-teste',
    'endpoint' => 'https://exemplo.test/chat/completions',
    'api_key' => 'chave-teste',
    'max_tokens' => 1000,
    'timeout' => 20,
    'anthropic_version' => '2023-06-01',
    'json_mode' => true,
    'disable_thinking' => true,
];

$openai = new ProvedorOpenAi($config, $transporte);
$resposta = $openai->extrair('prompt', [
    ['mime' => 'image/png', 'dados' => 'YWJj', 'nome' => 'pagina'],
], 'texto de apoio');

verificar($resposta === '{"dias":[]}', 'OpenAI devolve conteúdo');
$corpo = json_decode($transporte->capturas[0]['corpo'], true);
verificar(($corpo['messages'][0]['content'][0]['text'] ?? null) === 'prompt', 'OpenAI envia prompt');
verificar(($corpo['messages'][0]['content'][1]['text'] ?? null) !== null, 'OpenAI envia texto');
verificar(($corpo['messages'][0]['content'][2]['image_url']['url'] ?? null) === 'data:image/png;base64,YWJj', 'OpenAI envia imagem');
verificar(($corpo['response_format']['type'] ?? null) === 'json_object', 'OpenAI solicita JSON');
verificar(($corpo['thinking']['type'] ?? null) === 'disabled', 'OpenAI desativa raciocínio quando configurado');

// Provedor Anthropic: payload e parsing
$transporteAnthropic = new TransporteFake((string) json_encode([
    'content' => [['type' => 'text', 'text' => '{"dias":[]}']],
], JSON_UNESCAPED_UNICODE));

$anthropic = new ProvedorAnthropic($config, $transporteAnthropic);
$respostaAnthropic = $anthropic->extrair('prompt', [], 'dados');
verificar($respostaAnthropic === '{"dias":[]}', 'Anthropic devolve conteúdo');
$corpoAnthropic = json_decode($transporteAnthropic->capturas[0]['corpo'], true);
verificar(($corpoAnthropic['messages'][0]['content'][0]['text'] ?? null) === 'prompt', 'Anthropic envia prompt');
verificar(($corpoAnthropic['messages'][0]['content'][1]['text'] ?? null) !== null, 'Anthropic envia texto');

// Extrator com JSON cercado por markdown
$extrator = new ExtratorFolha(new ProvedorFake("```json\n{\"dias\":[{\"data\":\"2026-10-01\",\"entrada\":\"08:00\"}],\"avisos\":[\"teste\"]}\n```"));
$extracao = $extrator->extrair('Maria', '2026-10', [], null);
verificar(count($extracao['dias']) === 1, 'extrai JSON com cerca markdown');
verificar($extracao['avisos'] === ['teste'], 'preserva avisos');

// Extrator integrado com períodos
$extratorPeriodo = new ExtratorFolha(new ProvedorFake((string) json_encode([
    'periodos' => [['tipo' => 'atestado', 'data_inicio' => '2026-11-01', 'dias' => 10]],
    'avisos' => [],
], JSON_UNESCAPED_UNICODE)));
$extracaoPeriodo = $extratorPeriodo->extrair('Maria', '2026-11', [], null);
verificar(count($extracaoPeriodo['dias']) === 10, 'extrator expande período de atestado');
verificar($extracaoPeriodo['dias'][0]['tipo'] === 'atestado', 'extrator mantém tipo do período');

// Plano de atualização e comprovantes
$existenteFoto = [
    'tipo' => 'normal',
    'entrada' => '08:00',
    'saida_intervalo' => '12:00',
    'retorno_intervalo' => null,
    'saida' => '17:00',
    'foto_entrada' => 'entrada.jpg',
    'foto_saida_intervalo' => null,
    'foto_retorno_intervalo' => null,
    'foto_saida' => 'saida.jpg',
];
$planoMovido = PlanoAtualizacaoDia::calcular($existenteFoto, [
    'tipo' => 'normal',
    'entrada' => '08:05',
    'saida_intervalo' => '12:00',
    'retorno_intervalo' => '08:00',
    'saida' => '17:00',
]);
verificar(($planoMovido['fotos_mover']['retorno_intervalo'] ?? null) === 'entrada.jpg', 'remaneja foto quando o mesmo horário troca de campo');
verificar($planoMovido['fotos_remover'] === [], 'não remove foto remanejada');

$planoRemovido = PlanoAtualizacaoDia::calcular($existenteFoto, [
    'tipo' => 'normal',
    'entrada' => '08:05',
    'saida_intervalo' => '12:00',
    'retorno_intervalo' => null,
    'saida' => '17:00',
]);
verificar($planoRemovido['fotos_remover'] === ['entrada.jpg'], 'remove foto quando o horário muda de fato');
verificar($planoRemovido['fotos_total'] === 2, 'conta fotos existentes');

// Leitura de comprovante de ponto
$provedorComprovanteBr = new ProvedorFake((string) json_encode([
    'data' => '04/12/2026',
    'hora' => '08:01',
    'avisos' => [],
], JSON_UNESCAPED_UNICODE));
$comprovanteBr = (new ExtratorComprovante($provedorComprovanteBr))->extrair([], null);
verificar($comprovanteBr['data'] === '2026-12-04', 'interpreta data ambígua do comprovante como DD/MM/YYYY');
verificar(
    $provedorComprovanteBr->ultimoPrompt !== null
    && str_contains($provedorComprovanteBr->ultimoPrompt, 'DD/MM/YYYY')
    && str_contains($provedorComprovanteBr->ultimoPrompt, 'MM/DD/YYYY')
    && str_contains($provedorComprovanteBr->ultimoPrompt, '"data": "DD/MM/YYYY"'),
    'prompt do comprovante orienta formato brasileiro DD/MM/YYYY sem ambiguidade'
);

$extratorComprovante = new ExtratorComprovante(new ProvedorFake((string) json_encode([
    'data' => '2026-11-13',
    'hora' => '13:29',
    'avisos' => ['Uma batida visível.'],
], JSON_UNESCAPED_UNICODE)));
$comprovante = $extratorComprovante->extrair([], null);
verificar($comprovante['data'] === '2026-11-13', 'extrai data ISO do comprovante');
verificar($comprovante['hora'] === '13:29', 'extrai horário do comprovante');
verificar($comprovante['avisos'] === ['Uma batida visível.'], 'preserva avisos do comprovante');

// Leitor XLSX mínimo
$arquivoXlsx = sys_get_temp_dir() . '/jornada-teste-' . bin2hex(random_bytes(4)) . '.xlsx';
$zip = new ZipArchive();
verificar($zip->open($arquivoXlsx, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'cria zip de teste');

$serial = (new DateTimeImmutable('1899-12-30'))->diff(new DateTimeImmutable('2026-10-01'))->days;

$zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Folha" sheetId="1" r:id="rId1"/></sheets></workbook>');
$zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
$zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Data</t></si><si><t>João</t></si><si><t>Entrada</t></si></sst>');
$zip->addFromString('xl/styles.xml', '<?xml version="1.0"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cellXfs><xf numFmtId="0"/><xf numFmtId="14"/></cellXfs></styleSheet>');
$zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>2</v></c></row><row r="2"><c r="A2" t="s"><v>1</v></c><c r="B2" s="1"><v>' . $serial . '</v></c></row></sheetData></worksheet>');
$zip->close();

try {
    $textoXlsx = (new LeitorXlsx())->paraTexto($arquivoXlsx);
    verificar(str_contains($textoXlsx, 'Aba: Folha'), 'XLSX identifica aba');
    verificar(str_contains($textoXlsx, 'João'), 'XLSX lê shared strings');
    verificar(str_contains($textoXlsx, '2026-10-01'), 'XLSX converte data serial');
} catch (Throwable $e) {
    verificar(false, 'XLSX: ' . $e->getMessage());
} finally {
    @unlink($arquivoXlsx);
}

echo "\n{$total} verificações, {$falhas} falha(s).\n";
exit($falhas === 0 ? 0 : 1);
