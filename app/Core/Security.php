<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Cabeçalhos de segurança, nonce da CSP e tratamento global de erros.
 *
 * A aplicação roda atrás do Caddy, que termina o TLS e repassa a requisição
 * por HTTP ao container. Por isso a detecção de HTTPS também considera o
 * cabeçalho X-Forwarded-Proto enviado pelo proxy.
 */
final class Security
{
    private static ?string $nonce = null;

    public static function nonce(): string
    {
        if (self::$nonce === null) {
            self::$nonce = base64_encode(random_bytes(16));
        }

        return self::$nonce;
    }

    public static function requisicaoSegura(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            return true;
        }

        $proto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));

        return $proto === 'https';
    }

    /**
     * Política de segurança de conteúdo usada nas páginas dinâmicas.
     *
     * O script inline do tema usa o nonce desta requisição; não há scripts
     * inline sem nonce nem handlers de evento no HTML.
     */
    public static function politicaCsp(): string
    {
        $diretivas = [
            "default-src 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'none'",
            "form-action 'self'",
            "script-src 'self' 'nonce-" . self::nonce() . "'",
            "script-src-attr 'none'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "manifest-src 'self'",
            "media-src 'self'",
            "worker-src 'self'",
        ];

        if (self::requisicaoSegura()) {
            $diretivas[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $diretivas);
    }

    public static function enviarCabecalhos(): void
    {
        header('Content-Security-Policy: ' . self::politicaCsp());
    }

    /**
     * Registra exceções não tratadas e erros fatais no log do container e
     * responde com uma página amigável, sem expor detalhes técnicos.
     */
    public static function registrarTratamentoDeErros(): void
    {
        set_exception_handler(static function (\Throwable $erro): void {
            error_log(sprintf(
                'Exceção não tratada: %s em %s:%d',
                $erro->getMessage(),
                $erro->getFile(),
                $erro->getLine()
            ));

            self::paginaErro(
                500,
                'Algo deu errado',
                'Não foi possível concluir esta ação. Tente novamente em instantes.'
            );
        });

        register_shutdown_function(static function (): void {
            $erro = error_get_last();
            $fatais = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];

            if ($erro === null || !in_array($erro['type'], $fatais, true)) {
                return;
            }

            error_log(sprintf(
                'Erro fatal: %s em %s:%d',
                (string) ($erro['message'] ?? ''),
                (string) ($erro['file'] ?? '?'),
                (int) ($erro['line'] ?? 0)
            ));

            // Se parte da página já foi enviada, um HTML novo quebraria a resposta.
            if (!headers_sent()) {
                self::paginaErro(
                    500,
                    'Algo deu errado',
                    'Não foi possível concluir esta ação. Tente novamente em instantes.'
                );
            }
        });
    }

    public static function paginaErro(int $status, string $titulo, string $mensagem): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/html; charset=UTF-8');
            header('Cache-Control: no-store');
        }

        $tituloSeguro = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
        $mensagemSegura = htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8');

        echo '<!DOCTYPE html><html lang="pt-br"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<meta name="color-scheme" content="light dark">'
            . '<title>' . $tituloSeguro . ' — Jornada</title>'
            . '<style>'
            . ':root{color-scheme:light;--fundo:#f5f5f4;--superficie:#fff;--texto:#18181b;--texto-fraco:#52525b;--acento:#0f766e}'
            . '@media (prefers-color-scheme:dark){:root{color-scheme:dark;--fundo:#09090b;--superficie:#18181b;--texto:#fafafa;--texto-fraco:#a1a1aa;--acento:#2dd4bf}}'
            . 'body{margin:0;display:grid;min-height:100dvh;place-items:center;background:var(--fundo);color:var(--texto);font-family:system-ui,-apple-system,"Segoe UI",sans-serif}'
            . 'main{max-width:28rem;padding:2rem;text-align:center}'
            . 'h1{font-size:1.25rem;margin:0 0 .5rem}'
            . 'p{margin:0 0 1.25rem;color:var(--texto-fraco);line-height:1.6}'
            . 'a{display:inline-block;border-radius:.75rem;background:var(--acento);padding:.75rem 1.25rem;color:#fff;font-weight:700;text-decoration:none}'
            . '</style></head><body><main>'
            . '<h1>' . $tituloSeguro . '</h1>'
            . '<p>' . $mensagemSegura . '</p>'
            . '<a href="/">Voltar ao Jornada</a>'
            . '</main></body></html>';

        exit;
    }
}
