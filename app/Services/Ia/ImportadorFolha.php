<?php

declare(strict_types=1);

namespace App\Services\Ia;

use App\Controllers\RegistrarController;
use App\Services\ComprovanteStorage;
use PDO;
use Throwable;

final class ImportadorFolha
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<int, array<string, mixed>> $dias
     * @return array{incluidos: int, atualizados: int, ignorados: int, fotos_removidas: int, folgas_fim_semana_removidas: int}
     */
    public function importar(int $usuarioId, array $dias): array
    {
        $resultado = [
            'incluidos' => 0,
            'atualizados' => 0,
            'ignorados' => 0,
            'fotos_removidas' => 0,
            'folgas_fim_semana_removidas' => 0,
        ];

        $fotosParaRemover = [];
        $storage = new ComprovanteStorage();

        $this->pdo->beginTransaction();

        try {
            // Folgas antigas de sábado/domingo são redundantes: o calendário já
            // trata o fim de semana como não útil. Remove apenas registros vazios.
            $mes = NormalizadorFolha::mesDosDias($dias);

            if ($mes !== null) {
                $stmtFolgas = $this->pdo->prepare(
                    "DELETE FROM registros_ponto
                     WHERE usuario_id = :usuario_id
                       AND data LIKE :mes
                       AND tipo = 'folga'
                       AND entrada IS NULL
                       AND saida_intervalo IS NULL
                       AND retorno_intervalo IS NULL
                       AND saida IS NULL
                       AND foto_entrada IS NULL
                       AND foto_saida_intervalo IS NULL
                       AND foto_retorno_intervalo IS NULL
                       AND foto_saida IS NULL
                       AND DAYOFWEEK(data) IN (1, 7)"
                );
                $stmtFolgas->execute([
                    'usuario_id' => $usuarioId,
                    'mes' => $mes . '-%',
                ]);
                $resultado['folgas_fim_semana_removidas'] = $stmtFolgas->rowCount();
            }

            foreach ($dias as $dia) {
                $data = (string) ($dia['data'] ?? '');

                if (!RegistrarController::dataValida($data)) {
                    continue;
                }

                $tipo = (string) ($dia['tipo'] ?? 'normal');
                if (!array_key_exists($tipo, RegistrarController::ROTULOS_TIPO)) {
                    $tipo = 'normal';
                }

                $tempos = [];
                foreach (array_keys(RegistrarController::CAMPOS_BATIDA) as $campo) {
                    $tempos[$campo] = RegistrarController::paraMinutos($dia[$campo] ?? null) !== null
                        ? RegistrarController::horaCurta((string) $dia[$campo])
                        : null;
                }

                $semHorarios = array_filter($tempos, static fn(?string $v): bool => $v !== null) === [];

                if (!$semHorarios && $tipo === 'falta') {
                    $tipo = 'normal';
                }

                $fimDeSemanaIgnorado = RegistrarController::ehFimDeSemana($data)
                    && !in_array($tipo, ['feriado', 'atestado', 'ferias'], true);

                if ($semHorarios && ($fimDeSemanaIgnorado || $tipo === 'normal')) {
                    $resultado['ignorados']++;
                    continue;
                }

                $stmt = $this->pdo->prepare(
                    'SELECT * FROM registros_ponto
                     WHERE usuario_id = :usuario_id AND data = :data
                     FOR UPDATE'
                );
                $stmt->execute([
                    'usuario_id' => $usuarioId,
                    'data' => $data,
                ]);
                $existente = $stmt->fetch();

                if (!$existente) {
                    $this->inserir($usuarioId, $data, $tipo, $tempos);
                    $resultado['incluidos']++;
                    continue;
                }

                $plano = PlanoAtualizacaoDia::calcular($existente, ['tipo' => $tipo] + $tempos);
                $mudouHorario = $plano['campos_mudados'] !== [];

                if (!$mudouHorario && !$plano['mudou_tipo']) {
                    $resultado['ignorados']++;
                    continue;
                }

                foreach ($plano['fotos_remover'] as $foto) {
                    $fotosParaRemover[] = $foto;
                }

                if ($mudouHorario) {
                    $this->atualizarHorarios(
                        $usuarioId,
                        $data,
                        $tipo,
                        $tempos,
                        $plano['campos_mudados'],
                        $plano['fotos_mover']
                    );
                } else {
                    $this->atualizarTipo($usuarioId, $data, $tipo);
                }

                $resultado['atualizados']++;
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }

        foreach (array_unique($fotosParaRemover) as $foto) {
            $storage->remover($foto);
            $resultado['fotos_removidas']++;
        }

        return $resultado;
    }

    /** @param array<string, ?string> $tempos */
    private function inserir(int $usuarioId, string $data, string $tipo, array $tempos): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO registros_ponto
                (usuario_id, data, tipo, entrada, saida_intervalo, retorno_intervalo, saida, observacao)
             VALUES
                (:usuario_id, :data, :tipo, :entrada, :saida_intervalo, :retorno_intervalo, :saida, NULL)'
        );
        $stmt->execute([
            'usuario_id' => $usuarioId,
            'data' => $data,
            'tipo' => $tipo,
            'entrada' => $tempos['entrada'],
            'saida_intervalo' => $tempos['saida_intervalo'],
            'retorno_intervalo' => $tempos['retorno_intervalo'],
            'saida' => $tempos['saida'],
        ]);
    }

    /**
     * @param array<string, ?string> $tempos
     * @param array<int, string> $camposMudados
     * @param array<string, string> $fotosMover
     */
    private function atualizarHorarios(int $usuarioId, string $data, string $tipo, array $tempos, array $camposMudados, array $fotosMover = []): void
    {
        $sets = [
            'tipo = :tipo',
            'entrada = :entrada',
            'saida_intervalo = :saida_intervalo',
            'retorno_intervalo = :retorno_intervalo',
            'saida = :saida',
        ];

        // Preserva o comprovante dos campos que continuaram iguais; remove
        // somente a foto do horário que realmente mudou. Fotos de horários
        // que apenas trocaram de campo são remanejadas.
        $parametros = [
            'tipo' => $tipo,
            'entrada' => $tempos['entrada'],
            'saida_intervalo' => $tempos['saida_intervalo'],
            'retorno_intervalo' => $tempos['retorno_intervalo'],
            'saida' => $tempos['saida'],
            'usuario_id' => $usuarioId,
            'data' => $data,
        ];

        foreach (array_keys(RegistrarController::CAMPOS_BATIDA) as $campo) {
            if (isset($fotosMover[$campo])) {
                $sets[] = 'foto_' . $campo . ' = :foto_' . $campo;
                $parametros['foto_' . $campo] = $fotosMover[$campo];
            } elseif (in_array($campo, $camposMudados, true)) {
                $sets[] = 'foto_' . $campo . ' = NULL';
            }
        }

        $stmt = $this->pdo->prepare(
            'UPDATE registros_ponto
             SET ' . implode(', ', $sets) . '
             WHERE usuario_id = :usuario_id AND data = :data'
        );
        $stmt->execute($parametros);
    }

    private function atualizarTipo(int $usuarioId, string $data, string $tipo): void
    {
        $this->pdo->prepare(
            'UPDATE registros_ponto SET tipo = :tipo
             WHERE usuario_id = :usuario_id AND data = :data'
        )->execute([
            'tipo' => $tipo,
            'usuario_id' => $usuarioId,
            'data' => $data,
        ]);
    }
}
