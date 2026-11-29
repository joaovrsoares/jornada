-- Adiciona a preferência de tema ao usuário.
-- Execute uma única vez em bancos criados antes desta versão:
--   docker compose -f compose.dev.yaml exec -T app \
--     mariadb -u jornada -pjornada_dev jornada < docker/db/migrations/002_tema_usuario.sql
ALTER TABLE usuarios
    ADD COLUMN IF NOT EXISTS tema ENUM('sistema', 'claro', 'escuro')
    NOT NULL DEFAULT 'sistema' AFTER tolerancia_minutos;
