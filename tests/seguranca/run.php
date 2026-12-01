<?php

declare(strict_types=1);

use App\Core\Security;
use App\Services\LimiteTentativasLogin;

ini_set('display_errors', '1');

require __DIR__ . '/../../app/Core/Autoloader.php';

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

function removerDiretorio(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }

    $itens = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($itens as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }

    @rmdir($dir);
}

// ---------------------------------------------------------------
// Limite de tentativas de login
// ---------------------------------------------------------------
$base = sys_get_temp_dir() . '/jornada-seguranca-' . bin2hex(random_bytes(6));
$limite = new LimiteTentativasLogin($base, 900, 3);

verificar($limite->permitir('ana@exemplo.com'), 'login liberado sem tentativas anteriores');

$limite->registrarFalha('Ana@Exemplo.com');
$limite->registrarFalha('ANA@exemplo.com');
$limite->registrarFalha('ana@exemplo.com');

verificar(!$limite->permitir('ana@exemplo.com'), 'bloqueia após 3 falhas (e-mail sem distinção de caixa)');
verificar($limite->permitir('outra@exemplo.com'), 'não bloqueia outro e-mail');

$limite->limpar('ana@exemplo.com');
verificar($limite->permitir('ana@exemplo.com'), 'limpar tentativas libera o acesso');

$limite->registrarFalha('ana@exemplo.com');
$expirado = new LimiteTentativasLogin($base, -1, 1);
verificar($expirado->permitir('ana@exemplo.com'), 'tentativa fora da janela é descartada');

$semDisco = new LimiteTentativasLogin('/dev/null/impossivel', 900, 1);
$semDisco->registrarFalha('ana@exemplo.com');
verificar($semDisco->permitir('ana@exemplo.com'), 'falha de armazenamento libera o acesso');

removerDiretorio($base);

// ---------------------------------------------------------------
// Cabeçalhos de segurança e CSP
// ---------------------------------------------------------------
$nonce = Security::nonce();
verificar($nonce === Security::nonce(), 'nonce é estável dentro da mesma requisição');
verificar(preg_match('#^[A-Za-z0-9+/=]{20,}$#', $nonce) === 1, 'nonce tem formato base64 válido');

$politica = Security::politicaCsp();
verificar(str_contains($politica, "default-src 'self'"), 'CSP restringe a origem padrão');
verificar(str_contains($politica, "script-src 'self' 'nonce-" . $nonce . "'"), 'CSP permite o script do tema pelo nonce');
verificar(str_contains($politica, "script-src-attr 'none'"), 'CSP bloqueia handlers inline');
verificar(str_contains($politica, "frame-ancestors 'none'"), 'CSP impede incorporação em iframes');
verificar(str_contains($politica, "object-src 'none'"), 'CSP bloqueia plugins');

// ---------------------------------------------------------------
// Detecção de HTTPS atrás do proxy
// ---------------------------------------------------------------
$httpsOriginal = $_SERVER['HTTPS'] ?? null;
$protoOriginal = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null;

unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
verificar(!Security::requisicaoSegura(), 'HTTP puro não é tratado como seguro');

$_SERVER['HTTPS'] = 'on';
verificar(Security::requisicaoSegura(), 'reconhece HTTPS terminado no próprio servidor');

$_SERVER['HTTPS'] = 'off';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
verificar(Security::requisicaoSegura(), 'reconhece HTTPS informado pelo proxy');

$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
verificar(!Security::requisicaoSegura(), 'proxy informando HTTP não é tratado como seguro');

if ($httpsOriginal === null) {
    unset($_SERVER['HTTPS']);
} else {
    $_SERVER['HTTPS'] = $httpsOriginal;
}

if ($protoOriginal === null) {
    unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
} else {
    $_SERVER['HTTP_X_FORWARDED_PROTO'] = $protoOriginal;
}

echo "\n{$total} verificações, {$falhas} falha(s).\n";
exit($falhas === 0 ? 0 : 1);
