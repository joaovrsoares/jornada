<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Repositorios\ConfiguracoesJornada;
use App\Services\Ia\ComparadorFolha;
use App\Services\Ia\ErroIa;
use App\Services\Ia\ExtratorFolha;
use App\Services\Ia\ImportadorFolha;
use App\Services\Ia\LimiteUsoIa;
use App\Services\Ia\NormalizadorFolha;
use App\Services\Ia\ResumoImportacao;
use App\Services\Ia\SessaoLeituraIa;
use App\Services\Ia\ProcessadorArquivo;
use App\Services\Ia\ProvedorFactory;
use App\Dominio\Jornada;

class IaImportacaoController extends IaBaseController
{
    public function index(): void
    {
        $config = $this->config();
        $sessao = SessaoLeituraIa::carregar((int) Auth::id());
        $tipo = ($_GET['tipo'] ?? '') === 'documento' ? 'documento' : 'folha';
        $mesSelecionado = (string) ($_GET['mes'] ?? $this->mesPadrao());
        if (!Jornada::mesValido($mesSelecionado)) {
            $mesSelecionado = $this->mesPadrao();
        }
        $voltar = $this->voltarSeguro(
            $_GET['voltar'] ?? null,
            '/jornada?aba=relatorio&mes=' . urlencode($mesSelecionado)
        );

        $this->view('ia/importar', [
            'titulo' => 'Leitura com IA',
            'iaDisponivel' => $this->disponivel($config),
            'mesPadrao' => $mesSelecionado,
            'temRevisao' => $sessao !== null,
            'tipo' => $tipo,
            'voltar' => $voltar,
        ]);
    }

    public function processar(): void
    {
        $usuarioId = Auth::id();

        if ($usuarioId === null) {
            $this->redirect('/login');
            return;
        }

        $mes = (string) ($_POST['mes'] ?? $this->mesPadrao());
        if (!Jornada::mesValido($mes)) {
            $mes = $this->mesPadrao();
        }

        $tipo = ($_POST['tipo'] ?? '') === 'documento' ? 'documento' : 'folha';
        $voltar = $this->voltarSeguro(
            $_POST['voltar'] ?? null,
            '/jornada?aba=relatorio&mes=' . urlencode($mes)
        );
        $urlImportar = '/ia/importar?tipo=' . urlencode($tipo)
            . '&mes=' . urlencode($mes)
            . '&voltar=' . urlencode($voltar);

        $config = $this->config();

        if (!$this->disponivel($config)) {
            $this->redirect($urlImportar, ['erro' => 'A leitura por IA está indisponível no momento.']);
            return;
        }

        if (!(new LimiteUsoIa())->permitir($usuarioId, (int) $config['rate_limit_per_hour'])) {
            $this->redirect($urlImportar, ['erro' => 'Muitas leituras em pouco tempo. Tente novamente mais tarde.']);
            return;
        }

        if (!isset($_FILES['folha']) || !is_array($_FILES['folha'])) {
            $this->redirect($urlImportar, ['erro' => 'Selecione um arquivo para enviar.']);
            return;
        }

        $processador = new ProcessadorArquivo($config);
        $resultado = null;
        $mensagemErro = null;
        $sucesso = false;

        try {
            $resultado = $processador->processar($_FILES['folha']);
            $provedor = ProvedorFactory::criar($config);
            $extrator = new ExtratorFolha($provedor);
            $usuario = ConfiguracoesController::obterUsuario();
            $avisos = $resultado['avisos'];

            try {
                $extracao = $extrator->extrair(
                    $usuario['nome_completo'],
                    $mes,
                    $resultado['imagens'],
                    $resultado['texto']
                );
            } catch (ErroIa $e) {
                if ($resultado['origem'] !== 'pdf_texto') {
                    throw $e;
                }

                $this->registrarErro($e);
                $extracao = $this->refazerLeituraPorImagens($processador, $extrator, $resultado, $avisos, $usuario['nome_completo'], $mes);
            }

            $resolvedor = (new ConfiguracoesJornada(Database::connection()))->resolvedorParaUsuario($usuario);
            $normalizado = NormalizadorFolha::normalizar($extracao['dias'], $mes, $resolvedor);

            if ($resultado['origem'] === 'pdf_texto' && $normalizado['dias'] === []) {
                $extracao = $this->refazerLeituraPorImagens($processador, $extrator, $resultado, $avisos, $usuario['nome_completo'], $mes);
                $normalizado = NormalizadorFolha::normalizar($extracao['dias'], $mes, $resolvedor);
            }

            if ($normalizado['dias'] === []) {
                throw new ErroIa('Nenhum dia ou ocorrência foi identificado no arquivo.');
            }

            $avisos = array_values(array_unique(array_merge(
                $avisos,
                $extracao['avisos'],
                $normalizado['avisos']
            )));

            SessaoLeituraIa::salvar([
                'usuario_id' => $usuarioId,
                'criado_em' => time(),
                'mes' => $normalizado['mes'] ?? $mes,
                'tipo' => $tipo,
                'voltar' => $voltar,
                'origem' => $resultado['origem'],
                'arquivo' => mb_substr(basename((string) ($_FILES['folha']['name'] ?? 'folha')), 0, 120),
                'dias' => $normalizado['dias'],
                'avisos' => $avisos,
                'erros' => $normalizado['erros'],
                'comparacao' => null,
            ]);

            $sucesso = true;
        } catch (ErroIa $e) {
            $this->registrarErro($e);
            $mensagemErro = $e->getMessage();
        } catch (\Throwable $e) {
            error_log('IA: erro inesperado ao processar folha: ' . $e->getMessage());
            $mensagemErro = 'Não foi possível ler o arquivo. Tente novamente.';
        } finally {
            if (is_array($resultado)) {
                $processador->limpar($resultado);
            }
        }

        if ($sucesso) {
            $this->redirect('/ia/revisar?voltar=' . urlencode($voltar));
            return;
        }

        $this->redirect($urlImportar, ['erro' => $mensagemErro ?? 'Não foi possível ler o arquivo.']);
    }

    /**
     * @param array<string, mixed> $resultado
     * @param array<int, string> $avisos
     * @return array{dias: array<int, mixed>, avisos: array<int, string>}
     */
    private function refazerLeituraPorImagens(
        ProcessadorArquivo $processador,
        ExtratorFolha $extrator,
        array &$resultado,
        array &$avisos,
        string $nomeUsuario,
        string $mes
    ): array {
        $resultado['imagens'] = $processador->paginasComoImagens($resultado);
        $resultado['texto'] = null;
        $resultado['origem'] = 'pdf_imagem';
        $avisos[] = 'O texto do PDF não foi suficiente; a leitura foi refeita pelas imagens.';

        return $extrator->extrair($nomeUsuario, $mes, $resultado['imagens'], null);
    }

    public function revisar(): void
    {
        $sessao = SessaoLeituraIa::carregar((int) Auth::id());

        if ($sessao === null) {
            $this->redirect('/ia/importar', ['erro' => 'A revisão expirou. Envie o arquivo novamente.']);
            return;
        }

        $this->renderizarRevisao($sessao);
    }

    public function comparar(): void
    {
        $sessao = SessaoLeituraIa::carregar((int) Auth::id());

        if ($sessao === null) {
            $this->redirect('/ia/importar', ['erro' => 'A revisão expirou. Envie o arquivo novamente.']);
            return;
        }

        $erros = [];
        $avisos = [];

        try {
            $usuario = ConfiguracoesController::obterUsuario();
            $pdo = Database::connection();
            $resolvedor = (new ConfiguracoesJornada($pdo))->resolvedorParaUsuario($usuario);
            $diasPostados = $_POST['dias'] ?? [];
            $normalizado = NormalizadorFolha::normalizar(is_array($diasPostados) ? $diasPostados : [], (string) $sessao['mes'], $resolvedor);

            $dias = $normalizado['dias'];
            $avisos = $normalizado['avisos'];
            $erros = $normalizado['erros'];

            if ($this->temProblemas($dias)) {
                $erros[] = 'Corrija os campos destacados antes de comparar.';
            }

            if ($erros !== []) {
                $this->renderizarRevisao($sessao, [
                    'dias' => $dias,
                    'avisos' => array_values(array_unique(array_merge($sessao['avisos'], $avisos))),
                    'erros' => $erros,
                ], 422);
                return;
            }

            $mes = NormalizadorFolha::mesDosDias($dias) ?? (string) $sessao['mes'];
            $comparador = new ComparadorFolha($pdo);
            $comparacao = $comparador->comparar(
                (int) $usuario['id'],
                $mes,
                $dias,
                (int) $usuario['carga_diaria_minutos'],
                (int) $usuario['tolerancia_minutos'],
                $resolvedor
            );

            $sessao['dias'] = $dias;
            $sessao['mes'] = $mes;
            $sessao['avisos'] = array_values(array_unique(array_merge($sessao['avisos'], $avisos)));
            $sessao['erros'] = $erros;
            $sessao['comparacao'] = $comparacao;
            SessaoLeituraIa::salvar($sessao);

            $this->redirect('/ia/revisar?voltar=' . urlencode((string) ($sessao['voltar'] ?? '')));
        } catch (ErroIa $e) {
            $this->registrarErro($e);
            $this->renderizarRevisao($sessao, [
                'dias' => $sessao['dias'],
                'avisos' => $sessao['avisos'],
                'erros' => [$e->getMessage()],
            ], 422);
        }
    }

    public function incluir(): void
    {
        $sessao = SessaoLeituraIa::carregar((int) Auth::id());

        if ($sessao === null) {
            $this->redirect('/ia/importar', ['erro' => 'A revisão expirou. Envie o arquivo novamente.']);
            return;
        }

        $usuario = ConfiguracoesController::obterUsuario();

        try {
            $pdo = Database::connection();
            $resolvedor = (new ConfiguracoesJornada($pdo))->resolvedorParaUsuario($usuario);
            $formularioRevisao = ($_POST['revisao_form'] ?? '') === '1';
            $diasPostados = $_POST['dias'] ?? [];
            $base = $formularioRevisao
                ? (is_array($diasPostados) ? $diasPostados : [])
                : $sessao['dias'];
            $normalizado = NormalizadorFolha::normalizar($base, (string) $sessao['mes'], $resolvedor);

            $dias = $normalizado['dias'];
            $erros = $normalizado['erros'];

            if ($this->temProblemas($dias)) {
                $erros[] = 'Corrija os campos destacados antes de incluir.';
            }

            if ($erros !== []) {
                $this->renderizarRevisao($sessao, [
                    'dias' => $dias,
                    'avisos' => array_values(array_unique(array_merge($sessao['avisos'], $normalizado['avisos']))),
                    'erros' => $erros,
                ], 422);
                return;
            }

            $mes = NormalizadorFolha::mesDosDias($dias) ?? (string) $sessao['mes'];
            $resumo = ResumoImportacao::calcular($pdo, (int) $usuario['id'], $mes, $dias);

            if (($resumo['dias_existentes'] > 0 || $resumo['fotos_removidas'] > 0)
                && ($_POST['confirmar_substituicao'] ?? '') !== '1'
            ) {
                $this->renderizarRevisao($sessao, [
                    'dias' => $dias,
                    'avisos' => array_values(array_unique(array_merge($sessao['avisos'], $normalizado['avisos']))),
                    'erros' => ['Marque a confirmação de substituição antes de incluir.'],
                ], 422);
                return;
            }

            $resultado = (new ImportadorFolha($pdo))->importar((int) $usuario['id'], $dias, $resolvedor);

            SessaoLeituraIa::limpar();

            $mensagem = sprintf(
                'Leitura incluída: %d dia(s) novo(s), %d atualizado(s), %d ignorado(s).',
                $resultado['incluidos'],
                $resultado['atualizados'],
                $resultado['ignorados']
            );

            if ($resultado['fotos_removidas'] > 0) {
                $mensagem .= ' ' . $resultado['fotos_removidas'] . ' comprovante(s) antigo(s) removido(s).';
            }

            if (($resultado['folgas_fim_semana_removidas'] ?? 0) > 0) {
                $mensagem .= ' ' . $resultado['folgas_fim_semana_removidas'] . ' folga(s) antiga(s) de fim de semana removida(s).';
            }

            $destino = $this->voltarSeguro(
                $sessao['voltar'] ?? null,
                '/jornada?aba=relatorio&mes=' . urlencode($mes)
            );

            $this->redirect($destino, ['ia_sucesso' => $mensagem]);
        } catch (ErroIa $e) {
            $this->registrarErro($e);
            $this->renderizarRevisao($sessao, [
                'dias' => $sessao['dias'],
                'avisos' => $sessao['avisos'],
                'erros' => [$e->getMessage()],
            ], 422);
        } catch (\Throwable $e) {
            error_log('IA: erro ao importar folha: ' . $e->getMessage());
            $this->renderizarRevisao($sessao, [
                'dias' => $sessao['dias'],
                'avisos' => $sessao['avisos'],
                'erros' => ['Não foi possível incluir a leitura. Nenhum dado foi alterado.'],
            ], 500);
        }
    }

    public function descartar(): void
    {
        $sessao = SessaoLeituraIa::carregar((int) Auth::id());
        SessaoLeituraIa::limpar();

        $destino = is_array($sessao)
            ? $this->voltarSeguro($sessao['voltar'] ?? null, '/ia/importar')
            : '/ia/importar';

        $this->redirect($destino);
    }

    /**
     * @param array<string, mixed> $sessao
     * @param array{dias?: array<int, array<string, mixed>>, avisos?: array<int, string>, erros?: array<int, string>}|null $substituicao
     */
    private function renderizarRevisao(array $sessao, ?array $substituicao = null, int $status = 200): void
    {
        $dias = $substituicao['dias'] ?? $sessao['dias'];
        $avisos = $substituicao['avisos'] ?? $sessao['avisos'];
        $erros = $substituicao['erros'] ?? $sessao['erros'];

        $mes = NormalizadorFolha::mesDosDias($dias) ?? (string) $sessao['mes'];
        $usuario = ConfiguracoesController::obterUsuario();
        $resumo = ResumoImportacao::calcular(Database::connection(), (int) $usuario['id'], $mes, $dias);

        http_response_code($status);

        $this->view('ia/revisar', [
            'titulo' => 'Revisar leitura',
            'tipo' => (string) ($sessao['tipo'] ?? 'folha'),
            'voltar' => $this->voltarSeguro(
                $sessao['voltar'] ?? null,
                '/jornada?aba=relatorio&mes=' . urlencode($mes)
            ),
            'sessao' => $sessao,
            'dias' => $dias,
            'avisos' => $avisos,
            'erros' => $erros,
            'mes' => $mes,
            'comparacao' => $sessao['comparacao'] ?? null,
            'resumoExistente' => $resumo,
        ]);
    }

    /** @param array<int, array<string, mixed>> $dias */
    private function temProblemas(array $dias): bool
    {
        foreach ($dias as $dia) {
            if (!empty($dia['problemas']) || (string) ($dia['data'] ?? '') === '') {
                return true;
            }
        }

        return false;
    }

    private function voltarSeguro(mixed $valor, string $padrao): string
    {
        if (!is_string($valor) || $valor === '') {
            return $padrao;
        }

        if (!str_starts_with($valor, '/') || str_starts_with($valor, '//')) {
            return $padrao;
        }

        if (preg_match('#^/(jornada|registrar)(\?|$)#', $valor) !== 1) {
            return $padrao;
        }

        return $valor;
    }

    private function mesPadrao(): string
    {
        return date('Y-m', strtotime('first day of last month'));
    }

}
