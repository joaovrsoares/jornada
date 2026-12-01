-- Auditoria dos registros de ponto: carimbos de tempo e histórico de alterações.
-- Execute uma única vez em bancos criados antes desta versão:
--   docker exec jornada sh -c 'mariadb -u jornada -pjornada_dev jornada < /var/www/docker/db/migrations/20261201_auditoria.sql'

ALTER TABLE registros_ponto
    ADD COLUMN IF NOT EXISTS criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;

ALTER TABLE registros_ponto
    ADD COLUMN IF NOT EXISTS atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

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
