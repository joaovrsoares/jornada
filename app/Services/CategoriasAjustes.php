<?php

declare(strict_types=1);

namespace App\Services;

final class CategoriasAjustes
{
    public const PERFIL = 'perfil';
    public const JORNADA = 'jornada';
    public const APARENCIA = 'aparencia';
    public const SEGURANCA = 'seguranca';
    public const APLICATIVO = 'aplicativo';
    public const SOBRE = 'sobre';

    /** @return array<string, array{rotulo: string, descricao: string, icone: string}> */
    public static function todas(): array
    {
        return [
            self::PERFIL => [
                'rotulo' => 'Perfil',
                'descricao' => 'Seu nome e identificação nos relatórios.',
                'icone' => 'usuario',
            ],
            self::JORNADA => [
                'rotulo' => 'Jornada e escalas',
                'descricao' => 'Escala, horários, intervalo e histórico de vigências.',
                'icone' => 'relogio',
            ],
            self::APARENCIA => [
                'rotulo' => 'Aparência',
                'descricao' => 'Tema claro, escuro ou de acordo com o sistema.',
                'icone' => 'paleta',
            ],
            self::SEGURANCA => [
                'rotulo' => 'Conta e segurança',
                'descricao' => 'E-mail de acesso e senha.',
                'icone' => 'escudo',
            ],
            self::APLICATIVO => [
                'rotulo' => 'Aplicativo',
                'descricao' => 'Instalação do Jornada no dispositivo.',
                'icone' => 'download',
            ],
            self::SOBRE => [
                'rotulo' => 'Sobre',
                'descricao' => 'Informações e código-fonte do Jornada.',
                'icone' => 'info',
            ],
        ];
    }

    public static function normalizar(mixed $valor): ?string
    {
        return is_string($valor) && array_key_exists($valor, self::todas())
            ? $valor
            : null;
    }

    public static function url(string $categoria): string
    {
        return '/configuracoes?categoria=' . rawurlencode($categoria);
    }
}
