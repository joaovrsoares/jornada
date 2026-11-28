-- Aplica em bancos existentes que ainda não têm o tipo "ferias".
-- Em instalações novas, docker/db/init.sql já cria o ENUM atualizado.
ALTER TABLE registros_ponto
    MODIFY COLUMN tipo ENUM('normal', 'atestado', 'ferias', 'folga', 'feriado', 'falta')
    NOT NULL DEFAULT 'normal';
