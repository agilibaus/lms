-- Il codice identificativo dei gruppi (26/12, Alessandro).
--
-- Lo stesso corso si ripete con gruppi diversi che si chiamano allo stesso
-- modo («Giallo»): il codice, a testo libero e facoltativo, li distingue
-- (l'anno, l'ente che finanzia). Lo vede solo lo staff. Unica e' la coppia
-- nome e codice (`GroupModel::nomeUsato`). I gruppi che esistono gia'
-- restano senza codice.
--
-- Si puo' rieseguire: la colonna si aggiunge solo se manca. Il controllo
-- passa da information_schema perche' `ADD COLUMN IF NOT EXISTS` c'e' su
-- MariaDB ma non su MySQL 8.

SET @manca := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'groups' AND COLUMN_NAME = 'code');
SET @sql := IF(@manca,
    'ALTER TABLE `groups` ADD COLUMN code VARCHAR(60) NULL DEFAULT NULL AFTER name',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;
