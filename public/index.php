<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\Router;
use App\Core\Security;

date_default_timezone_set('America/Sao_Paulo');

require_once __DIR__ . '/../app/Core/Autoloader.php';

// Exceções e erros fatais viram uma página amigável e são registrados no log
// do container; o php.ini de produção desliga a exibição de erros.
Security::registrarTratamentoDeErros();

// Atrás do Caddy o container recebe HTTP; o proxy informa o esquema original.
$https = Security::requisicaoSegura();

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');

// Sessão persistente: no PWA do iPhone o cookie de sessão era descartado
// quando o app era fechado, exigindo login a cada abertura. O mesmo vale para
// a coleta de lixo do PHP, que por padrão expira a sessão em 24 minutos.
$segundosSessao = 60 * 60 * 24 * 30;

// Mantém as sessões no storage montado no host para sobreviver a reinícios do
// container; se o diretório não estiver disponível, usa o caminho padrão do PHP.
$diretorioSessoes = dirname(__DIR__) . '/storage/sessoes';
if (!is_dir($diretorioSessoes)) {
    @mkdir($diretorioSessoes, 0770, true);
}
if (is_dir($diretorioSessoes) && is_writable($diretorioSessoes)) {
    ini_set('session.save_path', $diretorioSessoes);
}

ini_set('session.gc_maxlifetime', (string) $segundosSessao);

session_set_cookie_params([
    'lifetime' => $segundosSessao,
    'path' => '/',
    'domain' => '',
    'secure' => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

Env::load(__DIR__ . '/../.env.local');

// CSP com nonce por requisição; os demais cabeçalhos vêm do nginx.
Security::enviarCabecalhos();

Auth::iniciar();

$router = new Router();

require_once __DIR__ . '/../routes/web.php';

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$caminho = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($caminho !== '/') {
    $caminho = rtrim($caminho, '/');
}

# Rotas acessíveis sem sessão. As demais exigem uma conta autenticada.
$rotasPublicas = ['/', '/login', '/cadastro'];

if (!in_array($caminho, $rotasPublicas, true) && !Auth::check()) {
    header('Location: /login');
    exit;
}

# Protege todos os envios de formulário contra CSRF.
if ($metodo === 'POST') {
    Csrf::exigir();
}

$router->dispatch($metodo, $_SERVER['REQUEST_URI'] ?? '/');
