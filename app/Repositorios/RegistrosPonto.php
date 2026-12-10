<?php

declare(strict_types=1);

namespace App\Repositorios;

use App\Dominio\Jornada;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

/**
 * Acesso aos registros de ponto.
 *
 * Concentra todo o SQL da tabela e grava a trilha de auditoria dentro da mesma
 * transação da alteração, para que banco e histórico nunca divirjam.
 */
final class RegistrosPonto
{
    private readonly HistoricoPonto $historico;

    public function __construct(private readonly PDO $pdo)
    {
        $this->historico = new HistoricoPonto($pdo);
    }

    public function buscarDoDia(int $usuarioId, string $data): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM registros_ponto
             WHERE usuario_id = :usuario_id AND data = :data
             LIMIT 1'
        );
        $stmt->execute([
            'usuario_id' => $usuarioId,
            'data' => $data,
        ]);

        $registro = $stmt->fetch();

        return $registro !== false ? $registro : null;
    }

    public function buscarPorId(int $usuarioId, int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM registros_ponto
             WHERE id = :id AND usuario_id = :usuario_id
             LIMIT 1'
        );
        $stmt->execute([
            'id' => $id,
            'usuario_id' => $usuarioId,
        ]);

        $registro = $stmt->fetch();

        return $registro !== false ? $registro : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarDoUsuario(int $usuarioId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM registros_ponto
             WHERE usuario_id = :usuario_id
             ORDER BY data DESC'
        );
        $stmt->execute(['usuario_id' => $usuarioId]);

        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function historicoDoDia(int $usuarioId, string $data, int $limite = 10): array
    {
        $limite = max(1, min(50, $limite));

        $stmt = $this->pdo->prepare(
            "SELECT id, acao, origem, dados_antes, dados_depois,
                    DATE_FORMAT(criado_em, '%d/%m/%Y %H:%i') AS criado_em_br
             FROM registros_ponto_historico
             WHERE usuario_id = :usuario_id AND data = :data
             ORDER BY id DESC
             LIMIT :limite"
        );
        $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
        $stmt->bindValue(':data', $data);
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);

        try {
            $stmt->execute();

            return $stmt->fetchAll();
        } catch (PDOException $e) {
            // Banco restaurado sem a tabela de auditoria: a edição continua
            // funcionando, apenas sem exibir o histórico.
            if (HistoricoPonto::tabelaAusente($e)) {
                error_log('RegistrosPonto: tabela de histórico ausente; rode a migração 20261201_auditoria.sql.');

                return [];
            }

            throw $e;
        }
    }

    public function obterFoto(int $usuarioId, string $data, string $campo): ?string
    {
        $this->validarCampo($campo);

        $registro = $this->buscarDoDia($usuarioId, $data);
        $foto = $registro['foto_' . $campo] ?? null;

        return is_string($foto) && $foto !== '' ? $foto : null;
    }

    /**
     * Insere ou atualiza o dia inteiro (horários, tipo, fotos e observação).
     *
     * @param array<string, mixed> $dados
     */
    public function salvarDia(int $usuarioId, string $data, array $dados, string $origem = 'manual'): void
    {
        $this->pdo->beginTransaction();

        try {
            $antes = $this->buscarDoDia($usuarioId, $data);

            $stmt = $this->pdo->prepare(
                'INSERT INTO registros_ponto
                    (usuario_id, data, tipo, entrada, saida_intervalo, retorno_intervalo, saida,
                     foto_entrada, foto_saida_intervalo, foto_retorno_intervalo, foto_saida, observacao)
                 VALUES
                    (:usuario_id, :data, :tipo, :entrada, :saida_intervalo, :retorno_intervalo, :saida,
                     :foto_entrada, :foto_saida_intervalo, :foto_retorno_intervalo, :foto_saida, :observacao)
                 ON DUPLICATE KEY UPDATE
                    tipo = VALUES(tipo),
                    entrada = VALUES(entrada),
                    saida_intervalo = VALUES(saida_intervalo),
                    retorno_intervalo = VALUES(retorno_intervalo),
                    saida = VALUES(saida),
                    foto_entrada = VALUES(foto_entrada),
                    foto_saida_intervalo = VALUES(foto_saida_intervalo),
                    foto_retorno_intervalo = VALUES(foto_retorno_intervalo),
                    foto_saida = VALUES(foto_saida),
                    observacao = VALUES(observacao)'
            );

            $stmt->execute([
                'usuario_id' => $usuarioId,
                'data' => $data,
                'tipo' => (string) ($dados['tipo'] ?? 'normal'),
                'entrada' => $dados['entrada'] ?? null,
                'saida_intervalo' => $dados['saida_intervalo'] ?? null,
                'retorno_intervalo' => $dados['retorno_intervalo'] ?? null,
                'saida' => $dados['saida'] ?? null,
                'foto_entrada' => $dados['foto_entrada'] ?? null,
                'foto_saida_intervalo' => $dados['foto_saida_intervalo'] ?? null,
                'foto_retorno_intervalo' => $dados['foto_retorno_intervalo'] ?? null,
                'foto_saida' => $dados['foto_saida'] ?? null,
                'observacao' => $dados['observacao'] ?? null,
            ]);

            $this->registrarSeMudou($usuarioId, $data, $origem, $antes);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Lança uma ocorrência e zera horários e fotos do dia.
     */
    public function salvarOcorrencia(int $usuarioId, string $data, string $tipo, ?string $observacao, string $origem = 'manual'): void
    {
        $this->pdo->beginTransaction();

        try {
            $antes = $this->buscarDoDia($usuarioId, $data);

            $stmt = $this->pdo->prepare(
                'INSERT INTO registros_ponto
                    (usuario_id, data, tipo, entrada, saida_intervalo, retorno_intervalo, saida,
                     foto_entrada, foto_saida_intervalo, foto_retorno_intervalo, foto_saida, observacao)
                 VALUES
                    (:usuario_id, :data, :tipo, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, :observacao)
                 ON DUPLICATE KEY UPDATE
                    tipo = VALUES(tipo),
                    entrada = NULL,
                    saida_intervalo = NULL,
                    retorno_intervalo = NULL,
                    saida = NULL,
                    foto_entrada = NULL,
                    foto_saida_intervalo = NULL,
                    foto_retorno_intervalo = NULL,
                    foto_saida = NULL,
                    observacao = VALUES(observacao)'
            );

            $stmt->execute([
                'usuario_id' => $usuarioId,
                'data' => $data,
                'tipo' => $tipo,
                'observacao' => $observacao,
            ]);

            $this->registrarSeMudou($usuarioId, $data, $origem, $antes);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Atualiza apenas o tipo do dia (ex.: reverter uma ocorrência para normal).
     */
    public function atualizarTipo(int $usuarioId, string $data, string $tipo, string $origem = 'manual'): void
    {
        $this->pdo->beginTransaction();

        try {
            $antes = $this->buscarDoDia($usuarioId, $data);

            if ($antes === null) {
                $this->pdo->commit();

                return;
            }

            $this->pdo->prepare(
                'UPDATE registros_ponto SET tipo = :tipo
                 WHERE usuario_id = :usuario_id AND data = :data'
            )->execute([
                'tipo' => $tipo,
                'usuario_id' => $usuarioId,
                'data' => $data,
            ]);

            $this->registrarSeMudou($usuarioId, $data, $origem, $antes);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Remove apenas uma batida (e a foto do campo), preservando o resto do dia.
     */
    public function definirBatidaNula(int $usuarioId, string $data, string $campo, string $origem = 'manual'): void
    {
        $this->validarCampo($campo);

        $this->pdo->beginTransaction();

        try {
            $antes = $this->buscarDoDia($usuarioId, $data);

            if ($antes === null) {
                $this->pdo->commit();

                return;
            }

            $colunaFoto = 'foto_' . $campo;
            $this->pdo->prepare(
                "UPDATE registros_ponto SET {$campo} = NULL, {$colunaFoto} = NULL
                 WHERE usuario_id = :usuario_id AND data = :data"
            )->execute([
                'usuario_id' => $usuarioId,
                'data' => $data,
            ]);

            $this->registrarSeMudou($usuarioId, $data, $origem, $antes);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Desanexa a foto de um campo sem alterar o horário.
     */
    public function removerFotoDoCampo(int $usuarioId, string $data, string $campo, string $origem = 'manual'): void
    {
        $this->validarCampo($campo);

        $this->pdo->beginTransaction();

        try {
            $antes = $this->buscarDoDia($usuarioId, $data);

            if ($antes === null) {
                $this->pdo->commit();

                return;
            }

            $this->pdo->prepare(
                'UPDATE registros_ponto SET foto_' . $campo . ' = NULL
                 WHERE usuario_id = :usuario_id AND data = :data'
            )->execute([
                'usuario_id' => $usuarioId,
                'data' => $data,
            ]);

            $this->registrarSeMudou($usuarioId, $data, $origem, $antes);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    public function excluirPorId(int $usuarioId, int $id, string $origem = 'manual'): int
    {
        $this->pdo->beginTransaction();

        try {
            $antes = $this->buscarPorId($usuarioId, $id);

            if ($antes === null) {
                $this->pdo->commit();

                return 0;
            }

            $stmt = $this->pdo->prepare(
                'DELETE FROM registros_ponto WHERE id = :id AND usuario_id = :usuario_id'
            );
            $stmt->execute([
                'id' => $id,
                'usuario_id' => $usuarioId,
            ]);
            $removidos = $stmt->rowCount();

            if ($removidos > 0) {
                $this->historico->registrar(
                    $usuarioId,
                    $id,
                    (string) $antes['data'],
                    $origem,
                    'excluido',
                    HistoricoPonto::snapshot($antes),
                    null
                );
            }

            $this->pdo->commit();

            return $removidos;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Compara o estado anterior com o atual e grava a auditoria somente
     * quando algo realmente mudou.
     */
    private function registrarSeMudou(int $usuarioId, string $data, string $origem, ?array $antes): void
    {
        $depois = $this->buscarDoDia($usuarioId, $data);

        if ($depois === null) {
            return;
        }

        $snapshotAntes = $antes !== null ? HistoricoPonto::snapshot($antes) : null;
        $snapshotDepois = HistoricoPonto::snapshot($depois);

        if ($snapshotAntes === $snapshotDepois) {
            return;
        }

        $this->historico->registrar(
            $usuarioId,
            (int) $depois['id'],
            $data,
            $origem,
            $antes === null ? 'criado' : 'atualizado',
            $snapshotAntes,
            $snapshotDepois
        );
    }

    private function validarCampo(string $campo): void
    {
        if (!array_key_exists($campo, Jornada::CAMPOS_BATIDA)) {
            throw new InvalidArgumentException('Campo de batida inválido: ' . $campo);
        }
    }
}
