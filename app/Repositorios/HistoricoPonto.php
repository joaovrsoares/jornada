<?php

declare(strict_types=1);

namespace App\Repositorios;

use PDO;
use PDOException;

/**
 * Trilha de auditoria dos registros de ponto.
 *
 * Cada gravação relevante recebe um registro imutável com o estado anterior e
 * o posterior em JSON, além da origem (manual ou IA) e da ação.
 */
final class HistoricoPonto
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed>|null $antes
     * @param array<string, mixed>|null $depois
     */
    public function registrar(
        int $usuarioId,
        ?int $registroId,
        string $data,
        string $origem,
        string $acao,
        ?array $antes,
        ?array $depois
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO registros_ponto_historico
                (usuario_id, registro_id, data, origem, acao, dados_antes, dados_depois)
             VALUES
                (:usuario_id, :registro_id, :data, :origem, :acao, :antes, :depois)'
        );

        try {
            $stmt->execute([
                'usuario_id' => $usuarioId,
                'registro_id' => $registroId,
                'data' => $data,
                'origem' => in_array($origem, ['manual', 'ia', 'sistema'], true) ? $origem : 'sistema',
                'acao' => $acao,
                'antes' => $antes !== null
                    ? json_encode($antes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
                    : null,
                'depois' => $depois !== null
                    ? json_encode($depois, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
                    : null,
            ]);
        } catch (PDOException $e) {
            // Restauração de banco antigo pode vir sem a tabela de auditoria.
            // O ponto continua sendo gravado; a migração restaura o histórico.
            if (self::tabelaAusente($e)) {
                error_log('HistoricoPonto: tabela ausente; rode a migração 20261201_auditoria.sql. A alteração foi gravada sem auditoria.');

                return;
            }

            throw $e;
        }
    }

    public static function tabelaAusente(PDOException $e): bool
    {
        return $e->getCode() === '42S02' || (int) ($e->errorInfo[1] ?? 0) === 1146;
    }

    /**
     * Campos relevantes para comparar dois estados do registro.
     *
     * @param array<string, mixed> $registro
     * @return array<string, ?string>
     */
    public static function snapshot(array $registro): array
    {
        $campos = [
            'tipo',
            'entrada',
            'saida_intervalo',
            'retorno_intervalo',
            'saida',
            'foto_entrada',
            'foto_saida_intervalo',
            'foto_retorno_intervalo',
            'foto_saida',
            'observacao',
        ];

        $snapshot = [];
        foreach ($campos as $campo) {
            $valor = $registro[$campo] ?? null;
            $snapshot[$campo] = $valor !== null ? (string) $valor : null;
        }

        return $snapshot;
    }
}
