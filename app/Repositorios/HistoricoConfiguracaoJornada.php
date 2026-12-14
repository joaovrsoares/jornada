<?php

declare(strict_types=1);

namespace App\Repositorios;

use PDO;
use PDOException;

/**
 * Trilha de auditoria imutável das configurações pessoais de jornada.
 */
final class HistoricoConfiguracaoJornada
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
        int $configuracaoId,
        string $acao,
        ?string $motivo,
        ?array $antes,
        ?array $depois
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO configuracoes_jornada_historico
                (usuario_id, configuracao_id, acao, motivo, dados_antes, dados_depois)
             VALUES
                (:usuario_id, :configuracao_id, :acao, :motivo, :antes, :depois)'
        );

        try {
            $stmt->execute([
                'usuario_id' => $usuarioId,
                'configuracao_id' => $configuracaoId,
                'acao' => $acao,
                'motivo' => $motivo !== null && trim($motivo) !== '' ? mb_substr(trim($motivo), 0, 255) : null,
                'antes' => $antes !== null
                    ? json_encode($antes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
                    : null,
                'depois' => $depois !== null
                    ? json_encode($depois, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
                    : null,
            ]);
        } catch (PDOException $e) {
            if (self::tabelaAusente($e)) {
                error_log('HistoricoConfiguracaoJornada: tabela ausente; rode a migração 20261213_configuracoes_jornada.sql.');

                return;
            }

            throw $e;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarDoUsuario(int $usuarioId, int $limite = 30): array
    {
        $limite = max(1, min(100, $limite));

        $stmt = $this->pdo->prepare(
            "SELECT id, configuracao_id, acao, motivo, dados_antes, dados_depois,
                    DATE_FORMAT(criado_em, '%d/%m/%Y %H:%i') AS criado_em_br
             FROM configuracoes_jornada_historico
             WHERE usuario_id = :usuario_id
             ORDER BY id DESC
             LIMIT :limite"
        );
        $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);

        try {
            $stmt->execute();

            return $stmt->fetchAll();
        } catch (PDOException $e) {
            if (self::tabelaAusente($e)) {
                error_log('HistoricoConfiguracaoJornada: tabela ausente; rode a migração 20261213_configuracoes_jornada.sql.');

                return [];
            }

            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function snapshot(array $config): array
    {
        $campos = [
            'nome_configuracao',
            'vigencia_inicio',
            'vigencia_fim',
            'status',
            'tipo_escala',
            'formato_marcacao',
            'intervalo_previsto_minutos',
            'intervalo_pre_assinalado',
            'carga_diaria_padrao_minutos',
            'carga_semanal_prevista_minutos',
            'carga_semanal_manual',
            'entrada_prevista',
            'saida_prevista',
            'atravessa_meia_noite',
            'tolerancia_minutos',
            'trabalha_feriados',
            'data_referencia_ciclo',
            'detalhes_escala',
            'acordo_coletivo_ref',
            'corrigida_retroativamente',
        ];

        $snap = [];
        foreach ($campos as $campo) {
            $snap[$campo] = $config[$campo] ?? null;
        }

        return $snap;
    }

    public static function tabelaAusente(PDOException $e): bool
    {
        return $e->getCode() === '42S02' || (int) ($e->errorInfo[1] ?? 0) === 1146;
    }
}
