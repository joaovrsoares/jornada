<?php

declare(strict_types=1);

namespace App\Services\Ia;

use App\Dominio\Jornada;
use App\Dominio\ResolvedorConfiguracaoJornada;
use App\Repositorios\ConfiguracoesJornada;
use App\Repositorios\HistoricoPonto;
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
    public function importar(
        int $usuarioId,
        array $dias,
        ?ResolvedorConfiguracaoJornada $resolvedor = null
    ): array {
        $resultado = [
            'incluidos' => 0,
            'atualizados' => 0,
            'ignorados' => 0,
            'fotos_removidas' => 0,
            'folgas_fim_semana_removidas' => 0,
        ];

        $fotosParaRemover = [];
        $storage = new ComprovanteStorage();
        $historico = new HistoricoPonto($this->pdo);

        if ($resolvedor === null) {
            $resolvedor = (new ConfiguracoesJornada($this->pdo))->resolvedorParaUsuario(['id' => $usuarioId]);
        }

        $this->pdo->beginTransaction();

        try {
            // Folgas antigas vazias em dias que JÁ são descanso na escala vigente são redundantes.
            // Nunca remove folgas lançadas em sábados/domingos que são dias escalados (ex.: 6x1 ou 12x36).
            $mes = NormalizadorFolha::mesDosDias($dias);

            if ($mes !== null) {
                $condicaoFolgas = "usuario_id = :usuario_id
                       AND data LIKE :mes
                       AND tipo = 'folga'
                       AND entrada IS NULL
                       AND saida_intervalo IS NULL
                       AND retorno_intervalo IS NULL
                       AND saida IS NULL
                       AND foto_entrada IS NULL
                       AND foto_saida_intervalo IS NULL
                       AND foto_retorno_intervalo IS NULL
                       AND foto_saida IS NULL";

                $stmtSelecionadas = $this->pdo->prepare(
                    "SELECT * FROM registros_ponto WHERE {$condicaoFolgas} FOR UPDATE"
                );
                $stmtSelecionadas->execute([
                    'usuario_id' => $usuarioId,
                    'mes' => $mes . '-%',
                ]);
                $candidatasFolga = $stmtSelecionadas->fetchAll();

                $stmtRemoverPorId = $this->pdo->prepare(
                    'DELETE FROM registros_ponto WHERE id = :id AND usuario_id = :usuario_id'
                );

                foreach ($candidatasFolga as $folga) {
                    $dataFolga = (string) $folga['data'];
                    $diaEscalaFolga = $resolvedor->resolverDia($dataFolga);
                    if (!empty($diaEscalaFolga['trabalha_escala'])) {
                        continue;
                    }

                    $stmtRemoverPorId->execute([
                        'id' => (int) $folga['id'],
                        'usuario_id' => $usuarioId,
                    ]);
                    if ($stmtRemoverPorId->rowCount() > 0) {
                        $resultado['folgas_fim_semana_removidas']++;
                        $historico->registrar(
                            $usuarioId,
                            (int) $folga['id'],
                            $dataFolga,
                            'ia',
                            'excluido',
                            HistoricoPonto::snapshot($folga),
                            null
                        );
                    }
                }
            }

            foreach ($dias as $dia) {
                $data = (string) ($dia['data'] ?? '');

                if (!Jornada::dataValida($data)) {
                    continue;
                }

                $tipo = (string) ($dia['tipo'] ?? 'normal');
                if (!array_key_exists($tipo, Jornada::ROTULOS_TIPO)) {
                    $tipo = 'normal';
                }

                $tempos = [];
                foreach (array_keys(Jornada::CAMPOS_BATIDA) as $campo) {
                    $tempos[$campo] = Jornada::paraMinutos($dia[$campo] ?? null) !== null
                        ? Jornada::horaCurta((string) $dia[$campo])
                        : null;
                }

                $semHorarios = array_filter($tempos, static fn(?string $v): bool => $v !== null) === [];

                if (!$semHorarios && $tipo === 'falta') {
                    $tipo = 'normal';
                }

                $diaEscala = $resolvedor->resolverDia($data);
                $descansoIgnorado = empty($diaEscala['trabalha_escala'])
                    && !in_array($tipo, ['feriado', 'atestado', 'ferias'], true);

                if ($semHorarios && ($descansoIgnorado || $tipo === 'normal')) {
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
                    $novoId = $this->inserir($usuarioId, $data, $tipo, $tempos);
                    $novo = $this->buscarDoDia($usuarioId, $data);

                    if ($novo !== null) {
                        $historico->registrar(
                            $usuarioId,
                            $novoId,
                            $data,
                            'ia',
                            'criado',
                            null,
                            HistoricoPonto::snapshot($novo)
                        );
                    }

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

                $novo = $this->buscarDoDia($usuarioId, $data);

                if ($novo !== null) {
                    $historico->registrar(
                        $usuarioId,
                        (int) $novo['id'],
                        $data,
                        'ia',
                        'atualizado',
                        HistoricoPonto::snapshot($existente),
                        HistoricoPonto::snapshot($novo)
                    );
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
    private function inserir(int $usuarioId, string $data, string $tipo, array $tempos): int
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

        return (int) $this->pdo->lastInsertId();
    }

    private function buscarDoDia(int $usuarioId, string $data): ?array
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

        foreach (array_keys(Jornada::CAMPOS_BATIDA) as $campo) {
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
