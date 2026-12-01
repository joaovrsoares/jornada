<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Services\CategoriasAjustes;
use App\Services\Tema;
use App\Dominio\Jornada;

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
        $minutos = $usuario['carga_diaria_minutos'];

        $categoria = CategoriasAjustes::normalizar($_GET['categoria'] ?? null);

        $this->view('configuracoes/index', [
            'titulo' => 'Ajustes',
            'categoria' => $categoria,
            'nome' => $usuario['nome'],
            'sobrenome' => $usuario['sobrenome'],
            'nomeCompleto' => $usuario['nome_completo'],
            'email' => $usuario['email'],
            'cargaHoraria' => Jornada::formatarHora($minutos),
            'tolerancia' => $usuario['tolerancia_minutos'],
            'tema' => $usuario['tema'],
        ]);
    }

    public function salvar(): void
    {
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $sobrenome = trim((string) ($_POST['sobrenome'] ?? ''));
        $minutosTotais = max(1, Jornada::paraMinutos($_POST['carga_horaria'] ?? null) ?? 480);
        $tolerancia = max(0, min(60, (int) ($_POST['tolerancia_minutos'] ?? 10)));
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
             SET nome = :nome, sobrenome = :sobrenome, carga_diaria_minutos = :minutos, tolerancia_minutos = :tolerancia
             WHERE id = :id'
        );
        $stmt->execute([
            'nome' => $nome,
            'sobrenome' => $sobrenome,
            'minutos' => $minutosTotais,
            'tolerancia' => $tolerancia,
            'id' => $usuarioId,
        ]);

        $this->redirecionarCategoria(CategoriasAjustes::PERFIL, ['salvo' => true]);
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
}
