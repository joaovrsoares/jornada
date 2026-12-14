-- Configurações pessoais de jornada com escalas, formato de marcação, vigência temporal e auditoria.
-- Migração não-destrutiva e idempotente para bancos já existentes:
--   docker exec jornada sh -c 'mariadb -u jornada -pjornada_dev jornada < /var/www/docker/db/migrations/20261213_configuracoes_jornada.sql'

CREATE TABLE IF NOT EXISTS configuracoes_jornada (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    nome_configuracao VARCHAR(100) NULL,
    vigencia_inicio DATE NOT NULL,
    vigencia_fim DATE NULL,
    status ENUM('ativa', 'cancelada') NOT NULL DEFAULT 'ativa',
    tipo_escala ENUM('5x2', '4x3', '6x1', '12x36', 'personalizada') NOT NULL DEFAULT '5x2',
    formato_marcacao ENUM('com_intervalo', 'sem_intervalo') NOT NULL DEFAULT 'com_intervalo',
    intervalo_previsto_minutos SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    intervalo_pre_assinalado TINYINT(1) NOT NULL DEFAULT 0,
    carga_diaria_padrao_minutos SMALLINT UNSIGNED NOT NULL DEFAULT 480,
    carga_semanal_prevista_minutos SMALLINT UNSIGNED NOT NULL DEFAULT 2400,
    carga_semanal_manual TINYINT(1) NOT NULL DEFAULT 0,
    entrada_prevista TIME NULL,
    saida_prevista TIME NULL,
    atravessa_meia_noite TINYINT(1) NOT NULL DEFAULT 0,
    tolerancia_minutos TINYINT UNSIGNED NOT NULL DEFAULT 10,
    trabalha_feriados TINYINT(1) NOT NULL DEFAULT 0,
    data_referencia_ciclo DATE NULL,
    detalhes_escala JSON NOT NULL,
    acordo_coletivo_ref VARCHAR(150) NULL,
    corrigida_retroativamente TINYINT(1) NOT NULL DEFAULT 0,
    motivo_ultima_alteracao VARCHAR(255) NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_config_jornada_vigencia (usuario_id, status, vigencia_inicio, vigencia_fim),
    CONSTRAINT fk_config_jornada_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS configuracoes_jornada_historico (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    configuracao_id INT UNSIGNED NOT NULL,
    acao ENUM('criada', 'agendada', 'encerrada_automaticamente', 'encerrada_manualmente', 'atualizada_futura', 'cancelada_futura', 'corrigida_retroativamente', 'migracao_inicial') NOT NULL,
    motivo VARCHAR(255) NULL,
    dados_antes JSON NULL,
    dados_depois JSON NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_hist_config_usuario (usuario_id, criado_em),
    KEY idx_hist_config_id (configuracao_id),
    CONSTRAINT fk_hist_config_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cria a configuração inicial para usuários existentes que ainda não possuem vigência cadastrada,
-- preservando integralmente a carga diária e a tolerância atuais sem alterar nenhum registro de ponto.
INSERT INTO configuracoes_jornada (
    usuario_id,
    nome_configuracao,
    vigencia_inicio,
    vigencia_fim,
    status,
    tipo_escala,
    formato_marcacao,
    intervalo_previsto_minutos,
    intervalo_pre_assinalado,
    carga_diaria_padrao_minutos,
    carga_semanal_prevista_minutos,
    carga_semanal_manual,
    entrada_prevista,
    saida_prevista,
    atravessa_meia_noite,
    tolerancia_minutos,
    trabalha_feriados,
    data_referencia_ciclo,
    detalhes_escala,
    acordo_coletivo_ref,
    corrigida_retroativamente,
    motivo_ultima_alteracao
)
SELECT
    u.id,
    'Jornada inicial migrada',
    LEAST(
        DATE(u.criado_em),
        COALESCE((SELECT MIN(r.data) FROM registros_ponto r WHERE r.usuario_id = u.id), DATE(u.criado_em))
    ) AS vigencia_inicio,
    NULL,
    'ativa',
    '5x2',
    IF(u.carga_diaria_minutos <= 360, 'sem_intervalo', 'com_intervalo'),
    IF(u.carga_diaria_minutos <= 360, 0, 60),
    0,
    u.carga_diaria_minutos,
    u.carga_diaria_minutos * 5,
    0,
    NULL,
    NULL,
    0,
    u.tolerancia_minutos,
    0,
    LEAST(
        DATE(u.criado_em),
        COALESCE((SELECT MIN(r.data) FROM registros_ponto r WHERE r.usuario_id = u.id), DATE(u.criado_em))
    ) AS data_referencia_ciclo,
    JSON_OBJECT(
        'modo_distribuicao', 'uniforme',
        'semanas_ciclo', 1,
        'dias_trabalho', JSON_ARRAY(1, 2, 3, 4, 5)
    ),
    NULL,
    0,
    'Migração inicial a partir do cadastro do usuário'
FROM usuarios u
WHERE NOT EXISTS (
    SELECT 1 FROM configuracoes_jornada c WHERE c.usuario_id = u.id
);

-- Registra o evento inicial na trilha de auditoria das configurações migradas.
INSERT INTO configuracoes_jornada_historico (
    usuario_id,
    configuracao_id,
    acao,
    motivo,
    dados_antes,
    dados_depois
)
SELECT
    c.usuario_id,
    c.id,
    'migracao_inicial',
    'Migração inicial a partir do cadastro do usuário',
    NULL,
    JSON_OBJECT(
        'nome_configuracao', c.nome_configuracao,
        'vigencia_inicio', DATE_FORMAT(c.vigencia_inicio, '%Y-%m-%d'),
        'vigencia_fim', IF(c.vigencia_fim IS NULL, NULL, DATE_FORMAT(c.vigencia_fim, '%Y-%m-%d')),
        'status', c.status,
        'tipo_escala', c.tipo_escala,
        'formato_marcacao', c.formato_marcacao,
        'intervalo_previsto_minutos', c.intervalo_previsto_minutos,
        'intervalo_pre_assinalado', c.intervalo_pre_assinalado,
        'carga_diaria_padrao_minutos', c.carga_diaria_padrao_minutos,
        'carga_semanal_prevista_minutos', c.carga_semanal_prevista_minutos,
        'tolerancia_minutos', c.tolerancia_minutos,
        'trabalha_feriados', c.trabalha_feriados,
        'atravessa_meia_noite', c.atravessa_meia_noite
    )
FROM configuracoes_jornada c
WHERE NOT EXISTS (
    SELECT 1 FROM configuracoes_jornada_historico h WHERE h.configuracao_id = c.id
);
