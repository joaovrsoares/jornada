<?php

declare(strict_types=1);

namespace App\Repositorios;

use App\Dominio\ConfiguracaoJornada;
use App\Dominio\Jornada;
use App\Dominio\ResolvedorConfiguracaoJornada;
use PDO;
use PDOException;
use Throwable;

/**
 * Repositório transacional das configurações temporais de jornada.
 *
 * Mantém cache em memória por usuário durante a requisição, garante não-conflito
 * de vigências com bloqueio transacional (`FOR UPDATE`) e grava auditoria imutável.
 */
final class ConfiguracoesJornada
{
    /** @var array<int, array<int, array<string, mixed>>> */
    private static array $cacheAtivas = [];

    private readonly HistoricoConfiguracaoJornada $historico;

    public function __construct(private readonly PDO $pdo)
    {
        $this->historico = new HistoricoConfiguracaoJornada($pdo);
    }

    public static function limparCache(?int $usuarioId = null): void
    {
        if ($usuarioId === null) {
            self::$cacheAtivas = [];

            return;
        }

        unset(self::$cacheAtivas[$usuarioId]);
    }

    /**
     * Carrega o resolvedor temporal de configurações para o usuário (1 consulta por requisição).
     *
     * @param array<string, mixed> $usuario
     */
    public function resolvedorParaUsuario(array $usuario): ResolvedorConfiguracaoJornada
    {
        $usuarioId = (int) ($usuario['id'] ?? 0);
        $fallback = ConfiguracaoJornada::padraoDoUsuario($usuario);

        if ($usuarioId <= 0) {
            return new ResolvedorConfiguracaoJornada([], $fallback);
        }

        $ativas = $this->listarAtivas($usuarioId);

        return new ResolvedorConfiguracaoJornada($ativas, $fallback);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarAtivas(int $usuarioId): array
    {
        if (isset(self::$cacheAtivas[$usuarioId])) {
            return self::$cacheAtivas[$usuarioId];
        }

        try {
            $stmt = $this->pdo->prepare(
                "SELECT * FROM configuracoes_jornada
                 WHERE usuario_id = :usuario_id AND status = 'ativa'
                 ORDER BY vigencia_inicio ASC, id ASC"
            );
            $stmt->execute(['usuario_id' => $usuarioId]);
            $linhas = $stmt->fetchAll();

            $normalizadas = array_map(
                static fn(array $l): array => ConfiguracaoJornada::normalizarDeBanco($l),
                $linhas
            );

            self::$cacheAtivas[$usuarioId] = $normalizadas;

            return $normalizadas;
        } catch (PDOException $e) {
            if (HistoricoConfiguracaoJornada::tabelaAusente($e)) {
                error_log('ConfiguracoesJornada: tabela ausente; rode a migração 20261213_configuracoes_jornada.sql.');

                return [];
            }

            throw $e;
        }
    }

    /**
     * Lista todas as configurações (ativas e canceladas) em ordem cronológica reversa.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarTodas(int $usuarioId): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT * FROM configuracoes_jornada
                 WHERE usuario_id = :usuario_id
                 ORDER BY vigencia_inicio DESC, id DESC'
            );
            $stmt->execute(['usuario_id' => $usuarioId]);

            return array_map(
                static fn(array $l): array => ConfiguracaoJornada::normalizarDeBanco($l),
                $stmt->fetchAll()
            );
        } catch (PDOException $e) {
            if (HistoricoConfiguracaoJornada::tabelaAusente($e)) {
                error_log('ConfiguracoesJornada: tabela ausente; rode a migração 20261213_configuracoes_jornada.sql.');

                return [];
            }

            throw $e;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $usuarioId, int $id): ?array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT * FROM configuracoes_jornada
                 WHERE id = :id AND usuario_id = :usuario_id
                 LIMIT 1'
            );
            $stmt->execute([
                'id' => $id,
                'usuario_id' => $usuarioId,
            ]);
            $linha = $stmt->fetch();

            return $linha !== false ? ConfiguracaoJornada::normalizarDeBanco($linha) : null;
        } catch (PDOException $e) {
            if (HistoricoConfiguracaoJornada::tabelaAusente($e)) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarHistorico(int $usuarioId, int $limite = 30): array
    {
        return $this->historico->listarDoUsuario($usuarioId, $limite);
    }

    /**
     * Garante uma configuração padrão ao cadastrar nova conta.
     */
    public function garantirConfiguracaoInicial(
        int $usuarioId,
        int $cargaMinutos = 480,
        int $tolerancia = 10,
        ?string $vigenciaInicio = null
    ): void {
        try {
            $ativas = $this->listarAtivas($usuarioId);
            if ($ativas !== []) {
                return;
            }

            $inicio = ($vigenciaInicio !== null && Jornada::dataValida($vigenciaInicio))
                ? $vigenciaInicio
                : date('Y-m-d');
            $config = ConfiguracaoJornada::padraoDoUsuario([
                'id' => $usuarioId,
                'carga_diaria_minutos' => $cargaMinutos,
                'tolerancia_minutos' => $tolerancia,
            ], $inicio);

            $iniciouTransacao = !$this->pdo->inTransaction();
            if ($iniciouTransacao) {
                $this->pdo->beginTransaction();
            }

            try {
                $novoId = $this->inserirLinha($usuarioId, $config, false, 'Configuração inicial da conta');
                $salva = $this->buscarPorId($usuarioId, $novoId);
                if ($salva !== null) {
                    $this->historico->registrar(
                        $usuarioId,
                        $novoId,
                        'criada',
                        'Configuração inicial da conta',
                        null,
                        HistoricoConfiguracaoJornada::snapshot($salva)
                    );
                }

                if ($iniciouTransacao) {
                    $this->pdo->commit();
                }

                self::limparCache($usuarioId);
            } catch (Throwable $e) {
                if ($iniciouTransacao && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }

                throw $e;
            }
        } catch (PDOException $e) {
            if (HistoricoConfiguracaoJornada::tabelaAusente($e)) {
                error_log('ConfiguracoesJornada: tabela ausente ao criar configuração inicial.');

                return;
            }

            throw $e;
        }
    }

    /**
     * Cria uma nova vigência (atual, futura agendada ou histórica sem sobreposição).
     *
     * @param array<string, mixed> $configNormalizada
     * @return array{ok: bool, id?: int, erro?: string, encerrou_anterior?: ?array<string, mixed>}
     */
    public function criarOuAgendar(
        int $usuarioId,
        array $configNormalizada,
        string $hoje,
        ?string $motivo = null
    ): array {
        $motivoLimpo = trim((string) ($motivo ?? ''));
        $ehRetroativa = (string) $configNormalizada['vigencia_inicio'] < $hoje;

        $iniciouTransacao = !$this->pdo->inTransaction();
        if ($iniciouTransacao) {
            $this->pdo->beginTransaction();
        }

        try {
            $ativas = $this->bloquearAtivas($usuarioId);

            if ($ehRetroativa && $ativas !== [] && mb_strlen($motivoLimpo) < 5) {
                if ($iniciouTransacao) {
                    $this->pdo->rollBack();
                }

                return [
                    'ok' => false,
                    'erro' => 'Informe um motivo (mínimo de 5 caracteres) ao cadastrar uma configuração com vigência retroativa.',
                ];
            }

            $validacao = ResolvedorConfiguracaoJornada::validarConflitosVigencia($ativas, $configNormalizada);
            if (!$validacao['valido']) {
                if ($iniciouTransacao) {
                    $this->pdo->rollBack();
                }

                return [
                    'ok' => false,
                    'erro' => $validacao['erro'] ?? 'Conflito de vigência.',
                ];
            }

            $encerrarAnterior = $validacao['encerrar_anterior'];
            if ($encerrarAnterior !== null && (int) $encerrarAnterior['id'] > 0) {
                $anteriorAntes = $this->buscarPorId($usuarioId, (int) $encerrarAnterior['id']);
                $stmtFim = $this->pdo->prepare(
                    'UPDATE configuracoes_jornada
                     SET vigencia_fim = :fim
                     WHERE id = :id AND usuario_id = :usuario_id'
                );
                $stmtFim->execute([
                    'fim' => $encerrarAnterior['novo_vigencia_fim'],
                    'id' => (int) $encerrarAnterior['id'],
                    'usuario_id' => $usuarioId,
                ]);
                $anteriorDepois = $this->buscarPorId($usuarioId, (int) $encerrarAnterior['id']);

                if ($anteriorAntes !== null && $anteriorDepois !== null) {
                    $this->historico->registrar(
                        $usuarioId,
                        (int) $encerrarAnterior['id'],
                        'encerrada_automaticamente',
                        'Encerrada automaticamente pela nova vigência iniciada em ' . date('d/m/Y', strtotime((string) $configNormalizada['vigencia_inicio'])),
                        HistoricoConfiguracaoJornada::snapshot($anteriorAntes),
                        HistoricoConfiguracaoJornada::snapshot($anteriorDepois)
                    );
                }
            }

            $marcarRetroativa = $ehRetroativa && $ativas !== [];
            $novoId = $this->inserirLinha(
                $usuarioId,
                $configNormalizada,
                $marcarRetroativa,
                $motivoLimpo !== '' ? $motivoLimpo : null
            );

            $novaSalva = $this->buscarPorId($usuarioId, $novoId);
            $acao = (string) $configNormalizada['vigencia_inicio'] > $hoje
                ? 'agendada'
                : ($marcarRetroativa ? 'corrigida_retroativamente' : 'criada');

            if ($novaSalva !== null) {
                $this->historico->registrar(
                    $usuarioId,
                    $novoId,
                    $acao,
                    $motivoLimpo !== '' ? $motivoLimpo : null,
                    null,
                    HistoricoConfiguracaoJornada::snapshot($novaSalva)
                );
            }

            $this->sincronizarColunasLegadasUsuario($usuarioId, $hoje);

            if ($iniciouTransacao) {
                $this->pdo->commit();
            }

            self::limparCache($usuarioId);

            return [
                'ok' => true,
                'id' => $novoId,
                'encerrou_anterior' => $encerrarAnterior,
            ];
        } catch (Throwable $e) {
            if ($iniciouTransacao && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Atualiza uma configuração existente (futura ou correção histórica auditada).
     *
     * @param array<string, mixed> $configNormalizada
     * @return array{ok: bool, erro?: string}
     */
    public function atualizarExistente(
        int $usuarioId,
        int $id,
        array $configNormalizada,
        string $hoje,
        ?string $motivo = null
    ): array {
        $motivoLimpo = trim((string) ($motivo ?? ''));

        $iniciouTransacao = !$this->pdo->inTransaction();
        if ($iniciouTransacao) {
            $this->pdo->beginTransaction();
        }

        try {
            $ativas = $this->bloquearAtivas($usuarioId);
            $existente = null;
            foreach ($ativas as $cfg) {
                if ((int) $cfg['id'] === $id) {
                    $existente = $cfg;
                    break;
                }
            }

            if ($existente === null) {
                if ($iniciouTransacao) {
                    $this->pdo->rollBack();
                }

                return ['ok' => false, 'erro' => 'Configuração não encontrada ou já cancelada.'];
            }

            $ehHistorica = ((string) $existente['vigencia_inicio'] <= $hoje)
                || ((string) $configNormalizada['vigencia_inicio'] <= $hoje);

            if ($ehHistorica && mb_strlen($motivoLimpo) < 5) {
                if ($iniciouTransacao) {
                    $this->pdo->rollBack();
                }

                return [
                    'ok' => false,
                    'erro' => 'Informe o motivo da correção histórica (mínimo de 5 caracteres) para registro na auditoria.',
                ];
            }

            $validacao = ResolvedorConfiguracaoJornada::validarConflitosVigencia($ativas, $configNormalizada, $id);
            if (!$validacao['valido']) {
                if ($iniciouTransacao) {
                    $this->pdo->rollBack();
                }

                return ['ok' => false, 'erro' => $validacao['erro'] ?? 'Conflito de vigência.'];
            }

            $corrigidaRetro = $ehHistorica || !empty($existente['corrigida_retroativamente']);
            $stmt = $this->pdo->prepare(
                'UPDATE configuracoes_jornada SET
                    nome_configuracao = :nome_configuracao,
                    vigencia_inicio = :vigencia_inicio,
                    vigencia_fim = :vigencia_fim,
                    tipo_escala = :tipo_escala,
                    formato_marcacao = :formato_marcacao,
                    intervalo_previsto_minutos = :intervalo_previsto_minutos,
                    intervalo_pre_assinalado = :intervalo_pre_assinalado,
                    carga_diaria_padrao_minutos = :carga_diaria_padrao_minutos,
                    carga_semanal_prevista_minutos = :carga_semanal_prevista_minutos,
                    carga_semanal_manual = :carga_semanal_manual,
                    entrada_prevista = :entrada_prevista,
                    saida_prevista = :saida_prevista,
                    atravessa_meia_noite = :atravessa_meia_noite,
                    tolerancia_minutos = :tolerancia_minutos,
                    trabalha_feriados = :trabalha_feriados,
                    data_referencia_ciclo = :data_referencia_ciclo,
                    detalhes_escala = :detalhes_escala,
                    acordo_coletivo_ref = :acordo_coletivo_ref,
                    corrigida_retroativamente = :corrigida_retroativamente,
                    motivo_ultima_alteracao = :motivo_ultima_alteracao
                 WHERE id = :id AND usuario_id = :usuario_id'
            );

            $stmt->execute([
                'nome_configuracao' => $configNormalizada['nome_configuracao'],
                'vigencia_inicio' => $configNormalizada['vigencia_inicio'],
                'vigencia_fim' => $configNormalizada['vigencia_fim'],
                'tipo_escala' => $configNormalizada['tipo_escala'],
                'formato_marcacao' => $configNormalizada['formato_marcacao'],
                'intervalo_previsto_minutos' => (int) $configNormalizada['intervalo_previsto_minutos'],
                'intervalo_pre_assinalado' => !empty($configNormalizada['intervalo_pre_assinalado']) ? 1 : 0,
                'carga_diaria_padrao_minutos' => (int) $configNormalizada['carga_diaria_padrao_minutos'],
                'carga_semanal_prevista_minutos' => (int) $configNormalizada['carga_semanal_prevista_minutos'],
                'carga_semanal_manual' => !empty($configNormalizada['carga_semanal_manual']) ? 1 : 0,
                'entrada_prevista' => $configNormalizada['entrada_prevista'],
                'saida_prevista' => $configNormalizada['saida_prevista'],
                'atravessa_meia_noite' => !empty($configNormalizada['atravessa_meia_noite']) ? 1 : 0,
                'tolerancia_minutos' => (int) $configNormalizada['tolerancia_minutos'],
                'trabalha_feriados' => !empty($configNormalizada['trabalha_feriados']) ? 1 : 0,
                'data_referencia_ciclo' => $configNormalizada['data_referencia_ciclo'],
                'detalhes_escala' => json_encode($configNormalizada['detalhes_escala'], JSON_UNESCAPED_UNICODE),
                'acordo_coletivo_ref' => $configNormalizada['acordo_coletivo_ref'],
                'corrigida_retroativamente' => $corrigidaRetro ? 1 : 0,
                'motivo_ultima_alteracao' => $motivoLimpo !== '' ? mb_substr($motivoLimpo, 0, 255) : ($existente['motivo_ultima_alteracao'] ?? null),
                'id' => $id,
                'usuario_id' => $usuarioId,
            ]);

            $depois = $this->buscarPorId($usuarioId, $id);
            if ($depois !== null) {
                $this->historico->registrar(
                    $usuarioId,
                    $id,
                    $ehHistorica ? 'corrigida_retroativamente' : 'atualizada_futura',
                    $motivoLimpo !== '' ? $motivoLimpo : null,
                    HistoricoConfiguracaoJornada::snapshot($existente),
                    HistoricoConfiguracaoJornada::snapshot($depois)
                );
            }

            $this->sincronizarColunasLegadasUsuario($usuarioId, $hoje);

            if ($iniciouTransacao) {
                $this->pdo->commit();
            }

            self::limparCache($usuarioId);

            return ['ok' => true];
        } catch (Throwable $e) {
            if ($iniciouTransacao && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Define ou altera a data de término de uma vigência ativa.
     *
     * @return array{ok: bool, erro?: string}
     */
    public function encerrarVigencia(
        int $usuarioId,
        int $id,
        string $dataFim,
        string $hoje,
        ?string $motivo = null
    ): array {
        if (!Jornada::dataValida($dataFim)) {
            return ['ok' => false, 'erro' => 'Informe uma data de término válida.'];
        }

        $motivoLimpo = trim((string) ($motivo ?? ''));

        $iniciouTransacao = !$this->pdo->inTransaction();
        if ($iniciouTransacao) {
            $this->pdo->beginTransaction();
        }

        try {
            $ativas = $this->bloquearAtivas($usuarioId);
            $existente = null;
            foreach ($ativas as $cfg) {
                if ((int) $cfg['id'] === $id) {
                    $existente = $cfg;
                    break;
                }
            }

            if ($existente === null) {
                if ($iniciouTransacao) {
                    $this->pdo->rollBack();
                }

                return ['ok' => false, 'erro' => 'Configuração não encontrada.'];
            }

            if ($dataFim < (string) $existente['vigencia_inicio']) {
                if ($iniciouTransacao) {
                    $this->pdo->rollBack();
                }

                return ['ok' => false, 'erro' => 'A data de término não pode ser anterior ao início da vigência.'];
            }

            $ehRetroativa = $dataFim < $hoje;
            if ($ehRetroativa && mb_strlen($motivoLimpo) < 5) {
                if ($iniciouTransacao) {
                    $this->pdo->rollBack();
                }

                return ['ok' => false, 'erro' => 'Informe um motivo (mínimo de 5 caracteres) para encerrar a vigência em data passada.'];
            }

            $candidata = $existente;
            $candidata['vigencia_fim'] = $dataFim;
            $validacao = ResolvedorConfiguracaoJornada::validarConflitosVigencia($ativas, $candidata, $id);
            if (!$validacao['valido']) {
                if ($iniciouTransacao) {
                    $this->pdo->rollBack();
                }

                return ['ok' => false, 'erro' => $validacao['erro'] ?? 'Conflito de vigência.'];
            }

            $this->pdo->prepare(
                'UPDATE configuracoes_jornada
                 SET vigencia_fim = :fim,
                     corrigida_retroativamente = IF(:retro = 1, 1, corrigida_retroativamente),
                     motivo_ultima_alteracao = COALESCE(:motivo, motivo_ultima_alteracao)
                 WHERE id = :id AND usuario_id = :usuario_id'
            )->execute([
                'fim' => $dataFim,
                'retro' => $ehRetroativa ? 1 : 0,
                'motivo' => $motivoLimpo !== '' ? mb_substr($motivoLimpo, 0, 255) : null,
                'id' => $id,
                'usuario_id' => $usuarioId,
            ]);

            $depois = $this->buscarPorId($usuarioId, $id);
            if ($depois !== null) {
                $this->historico->registrar(
                    $usuarioId,
                    $id,
                    $ehRetroativa ? 'corrigida_retroativamente' : 'encerrada_manualmente',
                    $motivoLimpo !== '' ? $motivoLimpo : 'Término de vigência definido manualmente',
                    HistoricoConfiguracaoJornada::snapshot($existente),
                    HistoricoConfiguracaoJornada::snapshot($depois)
                );
            }

            $this->sincronizarColunasLegadasUsuario($usuarioId, $hoje);

            if ($iniciouTransacao) {
                $this->pdo->commit();
            }

            self::limparCache($usuarioId);

            return ['ok' => true];
        } catch (Throwable $e) {
            if ($iniciouTransacao && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Cancela uma configuração futura agendada preservando-a no histórico/auditoria.
     *
     * @return array{ok: bool, erro?: string}
     */
    public function cancelarAgendamentoFuturo(int $usuarioId, int $id, string $hoje, ?string $motivo = null): array
    {
        $iniciouTransacao = !$this->pdo->inTransaction();
        if ($iniciouTransacao) {
            $this->pdo->beginTransaction();
        }

        try {
            $ativas = $this->bloquearAtivas($usuarioId);
            $existente = null;
            foreach ($ativas as $cfg) {
                if ((int) $cfg['id'] === $id) {
                    $existente = $cfg;
                    break;
                }
            }

            if ($existente === null) {
                if ($iniciouTransacao) {
                    $this->pdo->rollBack();
                }

                return ['ok' => false, 'erro' => 'Agendamento não encontrado ou já cancelado.'];
            }

            if ((string) $existente['vigencia_inicio'] <= $hoje) {
                if ($iniciouTransacao) {
                    $this->pdo->rollBack();
                }

                return ['ok' => false, 'erro' => 'Apenas configurações futuras (ainda não iniciadas) podem ser canceladas. Para configurações já vigentes, utilize o encerramento ou a correção auditada.'];
            }

            $motivoLimpo = trim((string) ($motivo ?? ''));
            $this->pdo->prepare(
                "UPDATE configuracoes_jornada
                 SET status = 'cancelada',
                     motivo_ultima_alteracao = COALESCE(:motivo, motivo_ultima_alteracao)
                 WHERE id = :id AND usuario_id = :usuario_id"
            )->execute([
                'motivo' => $motivoLimpo !== '' ? mb_substr($motivoLimpo, 0, 255) : 'Agendamento futuro cancelado pelo usuário',
                'id' => $id,
                'usuario_id' => $usuarioId,
            ]);

            $depois = $this->buscarPorId($usuarioId, $id);
            if ($depois !== null) {
                $this->historico->registrar(
                    $usuarioId,
                    $id,
                    'cancelada_futura',
                    $motivoLimpo !== '' ? $motivoLimpo : 'Agendamento futuro cancelado pelo usuário',
                    HistoricoConfiguracaoJornada::snapshot($existente),
                    HistoricoConfiguracaoJornada::snapshot($depois)
                );
            }

            if ($iniciouTransacao) {
                $this->pdo->commit();
            }

            self::limparCache($usuarioId);

            return ['ok' => true];
        } catch (Throwable $e) {
            if ($iniciouTransacao && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function bloquearAtivas(int $usuarioId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM configuracoes_jornada
             WHERE usuario_id = :usuario_id AND status = 'ativa'
             ORDER BY vigencia_inicio ASC, id ASC
             FOR UPDATE"
        );
        $stmt->execute(['usuario_id' => $usuarioId]);

        return array_map(
            static fn(array $l): array => ConfiguracaoJornada::normalizarDeBanco($l),
            $stmt->fetchAll()
        );
    }

    /**
     * @param array<string, mixed> $config
     */
    private function inserirLinha(
        int $usuarioId,
        array $config,
        bool $corrigidaRetroativamente,
        ?string $motivo
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO configuracoes_jornada (
                usuario_id, nome_configuracao, vigencia_inicio, vigencia_fim, status,
                tipo_escala, formato_marcacao, intervalo_previsto_minutos, intervalo_pre_assinalado,
                carga_diaria_padrao_minutos, carga_semanal_prevista_minutos, carga_semanal_manual,
                entrada_prevista, saida_prevista, atravessa_meia_noite,
                tolerancia_minutos, trabalha_feriados, data_referencia_ciclo,
                detalhes_escala, acordo_coletivo_ref,
                corrigida_retroativamente, motivo_ultima_alteracao
             ) VALUES (
                :usuario_id, :nome_configuracao, :vigencia_inicio, :vigencia_fim, :status,
                :tipo_escala, :formato_marcacao, :intervalo_previsto_minutos, :intervalo_pre_assinalado,
                :carga_diaria_padrao_minutos, :carga_semanal_prevista_minutos, :carga_semanal_manual,
                :entrada_prevista, :saida_prevista, :atravessa_meia_noite,
                :tolerancia_minutos, :trabalha_feriados, :data_referencia_ciclo,
                :detalhes_escala, :acordo_coletivo_ref,
                :corrigida_retroativamente, :motivo_ultima_alteracao
             )'
        );

        $stmt->execute([
            'usuario_id' => $usuarioId,
            'nome_configuracao' => $config['nome_configuracao'] ?? null,
            'vigencia_inicio' => $config['vigencia_inicio'],
            'vigencia_fim' => $config['vigencia_fim'] ?? null,
            'status' => 'ativa',
            'tipo_escala' => $config['tipo_escala'] ?? '5x2',
            'formato_marcacao' => $config['formato_marcacao'] ?? 'com_intervalo',
            'intervalo_previsto_minutos' => (int) ($config['intervalo_previsto_minutos'] ?? 0),
            'intervalo_pre_assinalado' => !empty($config['intervalo_pre_assinalado']) ? 1 : 0,
            'carga_diaria_padrao_minutos' => (int) ($config['carga_diaria_padrao_minutos'] ?? 480),
            'carga_semanal_prevista_minutos' => (int) ($config['carga_semanal_prevista_minutos'] ?? 2400),
            'carga_semanal_manual' => !empty($config['carga_semanal_manual']) ? 1 : 0,
            'entrada_prevista' => $config['entrada_prevista'] ?? null,
            'saida_prevista' => $config['saida_prevista'] ?? null,
            'atravessa_meia_noite' => !empty($config['atravessa_meia_noite']) ? 1 : 0,
            'tolerancia_minutos' => (int) ($config['tolerancia_minutos'] ?? 10),
            'trabalha_feriados' => !empty($config['trabalha_feriados']) ? 1 : 0,
            'data_referencia_ciclo' => $config['data_referencia_ciclo'] ?? $config['vigencia_inicio'],
            'detalhes_escala' => json_encode($config['detalhes_escala'] ?? [], JSON_UNESCAPED_UNICODE),
            'acordo_coletivo_ref' => $config['acordo_coletivo_ref'] ?? null,
            'corrigida_retroativamente' => $corrigidaRetroativamente ? 1 : 0,
            'motivo_ultima_alteracao' => $motivo !== null ? mb_substr($motivo, 0, 255) : null,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Mantém as colunas legadas `usuarios.carga_diaria_minutos` e `tolerancia_minutos`
     * alinhadas com a configuração vigente hoje, sem jamais destruir vigências passadas.
     */
    private function sincronizarColunasLegadasUsuario(int $usuarioId, string $hoje): void
    {
        self::limparCache($usuarioId);
        $ativas = $this->listarAtivas($usuarioId);
        if ($ativas === []) {
            return;
        }

        $resolvedor = new ResolvedorConfiguracaoJornada($ativas);
        $vigente = $resolvedor->vigenteEm($hoje);

        $this->pdo->prepare(
            'UPDATE usuarios
             SET carga_diaria_minutos = :carga, tolerancia_minutos = :tolerancia
             WHERE id = :id'
        )->execute([
            'carga' => max(15, min(1440, (int) ($vigente['carga_diaria_padrao_minutos'] ?? 480))),
            'tolerancia' => max(0, min(60, (int) ($vigente['tolerancia_minutos'] ?? 10))),
            'id' => $usuarioId,
        ]);
    }
}
