<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Limite de tentativas de login por e-mail.
 *
 * Janela deslizante guardada em arquivo com flock, no mesmo espírito do
 * LimiteUsoIa — sem tabela nova nem infraestrutura extra. Falhas de
 * armazenamento liberam o acesso para nunca trancar o usuário por problema
 * de disco.
 */
final class LimiteTentativasLogin
{
    private const JANELA_SEGUNDOS = 900;
    private const MAXIMO_TENTATIVAS = 5;

    public function __construct(
        private readonly ?string $base = null,
        private readonly int $janelaSegundos = self::JANELA_SEGUNDOS,
        private readonly int $maximoTentativas = self::MAXIMO_TENTATIVAS
    ) {
    }

    public function permitir(string $email): bool
    {
        if ($this->maximoTentativas <= 0) {
            return true;
        }

        $this->limparAntigos();

        $handle = $this->abrir($email, false);

        if ($handle === null) {
            return true;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return true;
            }

            return count($this->lerMarcas($handle)) < $this->maximoTentativas;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function registrarFalha(string $email): void
    {
        if ($this->maximoTentativas <= 0) {
            return;
        }

        $handle = $this->abrir($email, true);

        if ($handle === null) {
            return;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return;
            }

            $marcas = $this->lerMarcas($handle);
            $marcas[] = time();

            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, (string) json_encode($marcas));
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function limpar(string $email): void
    {
        $arquivo = $this->arquivo($email);

        if ($arquivo !== null && is_file($arquivo)) {
            @unlink($arquivo);
        }
    }

    private function base(): string
    {
        return $this->base ?? __DIR__ . '/../../storage/seguranca/login';
    }

    private function arquivo(string $email): ?string
    {
        $normalizado = mb_strtolower(trim($email));

        if ($normalizado === '') {
            return null;
        }

        // O hash evita gravar o e-mail em claro no nome do arquivo.
        return $this->base() . '/' . hash('sha256', $normalizado) . '.json';
    }

    /**
     * @return resource|null
     */
    private function abrir(string $email, bool $criar)
    {
        $arquivo = $this->arquivo($email);

        if ($arquivo === null) {
            return null;
        }

        if (!$criar && !is_file($arquivo)) {
            return null;
        }

        if ($criar) {
            $dir = dirname($arquivo);

            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                error_log('LimiteTentativasLogin: não foi possível criar o diretório de limites.');

                return null;
            }
        }

        $handle = @fopen($arquivo, 'c+');

        return $handle !== false ? $handle : null;
    }

    /**
     * @param resource $handle
     * @return array<int, int>
     */
    private function lerMarcas($handle): array
    {
        rewind($handle);
        $conteudo = stream_get_contents($handle);
        $marcas = [];

        if (is_string($conteudo) && $conteudo !== '') {
            $decodificado = json_decode($conteudo, true);

            if (is_array($decodificado)) {
                $limite = time() - $this->janelaSegundos;

                foreach ($decodificado as $marca) {
                    if ((is_int($marca) || is_numeric($marca)) && (int) $marca > $limite) {
                        $marcas[] = (int) $marca;
                    }
                }
            }
        }

        return $marcas;
    }

    /**
     * Remove arquivos de tentativas antigas de tempos em tempos para o
     * diretório não crescer com tentativas de e-mails diferentes.
     */
    private function limparAntigos(): void
    {
        if (random_int(1, 100) !== 1) {
            return;
        }

        $arquivos = @glob($this->base() . '/*.json');

        if (!is_array($arquivos)) {
            return;
        }

        $limite = time() - max($this->janelaSegundos, 3600);

        foreach ($arquivos as $arquivo) {
            $modificado = @filemtime($arquivo);

            if ($modificado !== false && $modificado < $limite) {
                @unlink($arquivo);
            }
        }
    }
}
