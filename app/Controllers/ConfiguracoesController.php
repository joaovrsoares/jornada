<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Dominio\ConfiguracaoJornada;
use App\Dominio\EscalaTrabalho;
use App\Dominio\Jornada;
use App\Dominio\LegislacaoTrabalhista;
use App\Dominio\ResolvedorConfiguracaoJornada;
use App\Repositorios\ConfiguracoesJornada;
use App\Services\CategoriasAjustes;
use App\Services\Tema;

class ConfiguracoesController extends Controller
{
    /**
     * @return array{id: int, nome: string, sobrenome: string, nome_completo: string, email: ?string, carga_diaria_minutos: int, tolerancia_minutos: int, tema: string, criado_em_data: ?string}
     */
    public static function obterUsuario(): array
    {
        $usuario = Auth::usuario() ?? [];

        $nome = (string) ($usuario['nome'] ?? 'Meu Ponto');
        $sobrenome = (string) ($usuario['sobrenome'] ?? '');

        return [
            'id' => (int) ($usuario['id'] ?? 0),
            'nome' => $nome,
            'sobrenome' => $sobrenome,
            'nome_completo' => trim($nome . ' ' . $sobrenome),
            'email' => $usuario['email'] ?? null,
            'carga_diaria_minutos' => (int) ($usuario['carga_diaria_minutos'] ?? 480),
            'tolerancia_minutos' => (int) ($usuario['tolerancia_minutos'] ?? 10),
            'tema' => Tema::normalizar($usuario['tema'] ?? null),
            'criado_em_data' => isset($usuario['criado_em_data']) && $usuario['criado_em_data'] !== ''
                ? (string) $usuario['criado_em_data']
                : null,
        ];
    }

    public function index(): void
    {
        $usuario = self::obterUsuario();
        $categoria = CategoriasAjustes::normalizar($_GET['categoria'] ?? null);
        $editarId = isset($_GET['editar']) ? (int) $_GET['editar'] : null;

        $this->renderizarAjustes($usuario, $categoria, $editarId);
    }

    public function salvar(): void
    {
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $sobrenome = trim((string) ($_POST['sobrenome'] ?? ''));
        $usuarioId = Auth::id();

        if ($usuarioId === null) {
            $this->redirect('/login');
            return;
        }

        if ($nome === '' || $sobrenome === '') {
            $this->redirecionarCategoria(CategoriasAjustes::PERFIL, ['erro' => 'Informe seu nome e sobrenome.']);
            return;
        }

        if (mb_strlen($nome) > 100 || mb_strlen($sobrenome) > 100) {
            $this->redirecionarCategoria(CategoriasAjustes::PERFIL, ['erro' => 'Nome e sobrenome devem ter no máximo 100 caracteres.']);
            return;
        }

        $stmt = Database::connection()->prepare(
            'UPDATE usuarios
             SET nome = :nome, sobrenome = :sobrenome
             WHERE id = :id'
        );
        $stmt->execute([
            'nome' => $nome,
            'sobrenome' => $sobrenome,
            'id' => $usuarioId,
        ]);

        $this->redirecionarCategoria(CategoriasAjustes::PERFIL, ['salvo' => true]);
    }

    public function salvarJornada(): void
    {
        $usuario = self::obterUsuario();
        $usuarioId = (int) $usuario['id'];

        if ($usuarioId <= 0) {
            $this->redirect('/login');
            return;
        }

        $hoje = date('Y-m-d');
        $acaoForm = (string) ($_POST['acao_form'] ?? 'salvar');
        $configId = isset($_POST['configuracao_id']) && (int) $_POST['configuracao_id'] > 0
            ? (int) $_POST['configuracao_id']
            : null;
        $motivo = trim((string) ($_POST['motivo_alteracao'] ?? ''));

        $resultado = ConfiguracaoJornada::normalizarFormulario($_POST);
        $repo = new ConfiguracoesJornada(Database::connection());

        if ($resultado['erros'] !== [] || $resultado['config'] === null) {
            $this->renderizarAjustes(
                $usuario,
                CategoriasAjustes::JORNADA,
                $configId,
                $_POST,
                $resultado['erros'],
                null,
                null,
                422
            );
            return;
        }

        $config = $resultado['config'];

        if ($acaoForm === 'simular') {
            $ativas = $repo->listarAtivas($usuarioId);
            $validacaoConflito = ResolvedorConfiguracaoJornada::validarConflitosVigencia($ativas, $config, $configId);
            $simulacao = [
                'config' => $config,
                'periodo' => EscalaTrabalho::simularPeriodo($config, (string) $config['vigencia_inicio'], 14),
                'alertas_legais' => LegislacaoTrabalhista::avaliarConformidade($config),
                'conflito' => $validacaoConflito,
            ];

            $this->renderizarAjustes(
                $usuario,
                CategoriasAjustes::JORNADA,
                $configId,
                $_POST,
                [],
                $simulacao
            );
            return;
        }

        if ($configId !== null) {
            $resp = $repo->atualizarExistente($usuarioId, $configId, $config, $hoje, $motivo);
            if (!$resp['ok']) {
                $this->renderizarAjustes(
                    $usuario,
                    CategoriasAjustes::JORNADA,
                    $configId,
                    $_POST,
                    [$resp['erro'] ?? 'Não foi possível atualizar a configuração.'],
                    null,
                    null,
                    422
                );
                return;
            }

            $this->redirecionarCategoria(CategoriasAjustes::JORNADA, [
                'jornada_sucesso' => 'Configuração atualizada e registrada na auditoria.',
            ]);
            return;
        }

        $resp = $repo->criarOuAgendar($usuarioId, $config, $hoje, $motivo);
        if (!$resp['ok']) {
            $this->renderizarAjustes(
                $usuario,
                CategoriasAjustes::JORNADA,
                null,
                $_POST,
                [$resp['erro'] ?? 'Não foi possível salvar a configuração.'],
                null,
                null,
                422
            );
            return;
        }

        $inicioBr = date('d/m/Y', strtotime((string) $config['vigencia_inicio']));
        $mensagem = (string) $config['vigencia_inicio'] > $hoje
            ? "Mudança de jornada agendada para iniciar em {$inicioBr}."
            : "Nova configuração de jornada salva (vigência a partir de {$inicioBr}).";

        if (!empty($resp['encerrou_anterior']['novo_vigencia_fim'])) {
            $fimAnteriorBr = date('d/m/Y', strtotime((string) $resp['encerrou_anterior']['novo_vigencia_fim']));
            $mensagem .= " A configuração anterior foi encerrada automaticamente em {$fimAnteriorBr}.";
        }

        $this->redirecionarCategoria(CategoriasAjustes::JORNADA, [
            'jornada_sucesso' => $mensagem,
        ]);
    }

    public function encerrarJornada(): void
    {
        $usuarioId = Auth::id();
        if ($usuarioId === null) {
            $this->redirect('/login');
            return;
        }

        $id = (int) ($_POST['configuracao_id'] ?? 0);
        $dataFim = trim((string) ($_POST['vigencia_fim'] ?? ''));
        $motivo = trim((string) ($_POST['motivo_alteracao'] ?? ''));

        if ($id <= 0) {
            $this->redirecionarCategoria(CategoriasAjustes::JORNADA, ['erro' => 'Configuração não identificada.']);
            return;
        }

        $repo = new ConfiguracoesJornada(Database::connection());
        $resp = $repo->encerrarVigencia($usuarioId, $id, $dataFim, date('Y-m-d'), $motivo);

        if (!$resp['ok']) {
            $this->redirecionarCategoria(CategoriasAjustes::JORNADA, ['erro' => $resp['erro'] ?? 'Não foi possível encerrar a vigência.']);
            return;
        }

        $this->redirecionarCategoria(CategoriasAjustes::JORNADA, [
            'jornada_sucesso' => 'Término da vigência atualizado para ' . date('d/m/Y', strtotime($dataFim)) . '.',
        ]);
    }

    public function cancelarJornadaFutura(): void
    {
        $usuarioId = Auth::id();
        if ($usuarioId === null) {
            $this->redirect('/login');
            return;
        }

        $id = (int) ($_POST['configuracao_id'] ?? 0);
        if ($id <= 0) {
            $this->redirecionarCategoria(CategoriasAjustes::JORNADA, ['erro' => 'Agendamento não identificado.']);
            return;
        }

        $repo = new ConfiguracoesJornada(Database::connection());
        $resp = $repo->cancelarAgendamentoFuturo($usuarioId, $id, date('Y-m-d'));

        if (!$resp['ok']) {
            $this->redirecionarCategoria(CategoriasAjustes::JORNADA, ['erro' => $resp['erro'] ?? 'Não foi possível cancelar o agendamento.']);
            return;
        }

        $this->redirecionarCategoria(CategoriasAjustes::JORNADA, [
            'jornada_sucesso' => 'Agendamento futuro cancelado e preservado no histórico de auditoria.',
        ]);
    }

    public function alterarTema(): void
    {
        $usuarioId = Auth::id();

        if ($usuarioId === null) {
            $this->redirect('/login');
            return;
        }

        $tema = Tema::normalizar($_POST['tema'] ?? null);

        Database::connection()
            ->prepare('UPDATE usuarios SET tema = :tema WHERE id = :id')
            ->execute(['tema' => $tema, 'id' => $usuarioId]);

        $this->redirecionarCategoria(CategoriasAjustes::APARENCIA, ['tema_salvo' => true]);
    }

    private function redirecionarCategoria(string $categoria, array $flash = []): void
    {
        $this->redirect(CategoriasAjustes::url($categoria), $flash);
    }

    public function alterarSenha(): void
    {
        $usuarioId = Auth::id();

        if ($usuarioId === null) {
            $this->redirect('/login');
            return;
        }

        $atual = (string) ($_POST['senha_atual'] ?? '');
        $nova = (string) ($_POST['nova_senha'] ?? '');
        $confirmacao = (string) ($_POST['confirmar_nova_senha'] ?? '');

        $stmt = Database::connection()->prepare(
            'SELECT senha_hash FROM usuarios WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $usuarioId]);
        $hashAtual = $stmt->fetchColumn();

        if (!is_string($hashAtual) || !password_verify($atual, $hashAtual)) {
            $this->redirecionarCategoria(CategoriasAjustes::SEGURANCA, ['erro' => 'A senha atual não confere.']);
            return;
        }

        if (strlen($nova) < 8) {
            $this->redirecionarCategoria(CategoriasAjustes::SEGURANCA, ['erro' => 'A nova senha deve ter pelo menos 8 caracteres.']);
            return;
        }

        if ($nova !== $confirmacao) {
            $this->redirecionarCategoria(CategoriasAjustes::SEGURANCA, ['erro' => 'A confirmação da nova senha não confere.']);
            return;
        }

        if ($nova === $atual) {
            $this->redirecionarCategoria(CategoriasAjustes::SEGURANCA, ['erro' => 'A nova senha precisa ser diferente da atual.']);
            return;
        }

        Database::connection()
            ->prepare('UPDATE usuarios SET senha_hash = :hash WHERE id = :id')
            ->execute([
                'hash' => password_hash($nova, PASSWORD_DEFAULT),
                'id' => $usuarioId,
            ]);

        // Renova o id de sessão após alterar uma credencial.
        session_regenerate_id(true);

        $this->redirecionarCategoria(CategoriasAjustes::SEGURANCA, ['senha_alterada' => true]);
    }

    /**
     * @param array<string, mixed> $usuario
     * @param array<string, mixed>|null $postAnterior
     * @param array<int, string> $errosJornada
     * @param array<string, mixed>|null $simulacao
     */
    private function renderizarAjustes(
        array $usuario,
        ?string $categoria,
        ?int $editarId = null,
        ?array $postAnterior = null,
        array $errosJornada = [],
        ?array $simulacao = null,
        ?string $erroGeral = null,
        int $statusHttp = 200
    ): void {
        $hoje = date('Y-m-d');
        $repo = new ConfiguracoesJornada(Database::connection());
        $resolvedor = $repo->resolvedorParaUsuario($usuario);
        $configVigente = $resolvedor->vigenteEm($hoje);
        $proximaAgendada = $resolvedor->proximaAgendada($hoje);
        $todasConfiguracoes = $repo->listarTodas((int) $usuario['id']);
        $historicoJornada = $repo->listarHistorico((int) $usuario['id'], 25);

        $configEditando = null;
        if ($editarId !== null && $editarId > 0) {
            $encontrada = $repo->buscarPorId((int) $usuario['id'], $editarId);
            if ($encontrada !== null && ($encontrada['status'] ?? 'ativa') === 'ativa') {
                $configEditando = $encontrada;
            }
        }

        $alertasLegaisVigente = LegislacaoTrabalhista::avaliarConformidade($configVigente);
        $marcoLegalHoje = LegislacaoTrabalhista::marcoParaData($hoje);

        if ($statusHttp !== 200) {
            http_response_code($statusHttp);
        }

        $dadosView = [
            'titulo' => 'Ajustes',
            'categoria' => $categoria,
            'hoje' => $hoje,
            'nome' => $usuario['nome'],
            'sobrenome' => $usuario['sobrenome'],
            'nomeCompleto' => $usuario['nome_completo'],
            'email' => $usuario['email'],
            'cargaHoraria' => Jornada::formatarHora((int) $configVigente['carga_diaria_padrao_minutos']),
            'tolerancia' => (int) $configVigente['tolerancia_minutos'],
            'tema' => $usuario['tema'],
            'configVigente' => $configVigente,
            'proximaAgendada' => $proximaAgendada,
            'todasConfiguracoes' => $todasConfiguracoes,
            'configEditando' => $configEditando,
            'historicoJornada' => $historicoJornada,
            'alertasLegaisVigente' => $alertasLegaisVigente,
            'marcoLegalHoje' => $marcoLegalHoje,
            'postAnterior' => $postAnterior,
            'errosJornada' => $errosJornada,
            'simulacaoJornada' => $simulacao,
            'ativasParaJs' => array_map(
                static fn(array $c): array => [
                    'id' => $c['id'],
                    'nome' => $c['nome_configuracao'] ?? ConfiguracaoJornada::descreverResumo($c),
                    'inicio' => $c['vigencia_inicio'],
                    'fim' => $c['vigencia_fim'],
                ],
                $resolvedor->listarAtivas()
            ),
        ];

        if ($erroGeral !== null) {
            $dadosView['erro'] = $erroGeral;
        }

        $this->view('configuracoes/index', $dadosView);
    }
}
