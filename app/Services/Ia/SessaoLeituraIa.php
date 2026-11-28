<?php

declare(strict_types=1);

namespace App\Services\Ia;

final class SessaoLeituraIa
{
    private const CHAVE = 'ia_folha';
    private const VALIDADE = 1800;

    /** @return array<string, mixed>|null */
    public static function carregar(int $usuarioId): ?array
    {
        $sessao = $_SESSION[self::CHAVE] ?? null;

        if (!is_array($sessao)) {
            return null;
        }

        $valida = (int) ($sessao['usuario_id'] ?? 0) === $usuarioId
            && (int) ($sessao['criado_em'] ?? 0) > (time() - self::VALIDADE);

        if (!$valida) {
            self::limpar();
            return null;
        }

        return $sessao;
    }

    /** @param array<string, mixed> $sessao */
    public static function salvar(array $sessao): void
    {
        $_SESSION[self::CHAVE] = $sessao;
    }

    public static function limpar(): void
    {
        unset($_SESSION[self::CHAVE]);
    }
}
