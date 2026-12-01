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
