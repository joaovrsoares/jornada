CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    sobrenome VARCHAR(100) NOT NULL DEFAULT '',
    email VARCHAR(150) NOT NULL,
    senha_hash VARCHAR(255) NOT NULL,
    carga_diaria_minutos SMALLINT UNSIGNED NOT NULL DEFAULT 480,
    tolerancia_minutos TINYINT UNSIGNED NOT NULL DEFAULT 10,
    tema ENUM('sistema', 'claro', 'escuro') NOT NULL DEFAULT 'sistema',
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_usuarios_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registros_ponto (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    data DATE NOT NULL,
    tipo ENUM('normal', 'atestado', 'ferias', 'folga', 'feriado', 'falta') NOT NULL DEFAULT 'normal',
    entrada TIME NULL,
    saida_intervalo TIME NULL,
    retorno_intervalo TIME NULL,
    saida TIME NULL,
    foto_entrada VARCHAR(255) NULL,
    foto_saida_intervalo VARCHAR(255) NULL,
    foto_retorno_intervalo VARCHAR(255) NULL,
    foto_saida VARCHAR(255) NULL,
    observacao VARCHAR(255) NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_usuario_data (usuario_id, data),
    CONSTRAINT fk_registro_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registros_ponto_historico (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    registro_id INT UNSIGNED NULL,
    data DATE NOT NULL,
    origem ENUM('manual', 'ia', 'sistema') NOT NULL DEFAULT 'sistema',
    acao ENUM('criado', 'atualizado', 'excluido') NOT NULL,
    dados_antes JSON NULL,
    dados_depois JSON NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_historico_usuario_data (usuario_id, data),
    KEY idx_historico_registro (registro_id),
    CONSTRAINT fk_historico_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
