-- Quanti incontri dal vivo prevede un corso (27/12, Alessandro).
--
-- Se c'e' un numero, per completare il corso e avere l'attestato lo studente
-- deve essere presente a tutti gli incontri su un modulo del corso, e gli
-- incontri contano nella percentuale (`IncontriPrevistiModel`). NULL, come
-- per i corsi che esistono gia': gli incontri non contano, come prima.
--
-- Si puo' rieseguire: la colonna si aggiunge solo se manca. Il controllo
-- passa da information_schema perche' `ADD COLUMN IF NOT EXISTS` c'e' su
-- MariaDB ma non su MySQL 8.

SET @manca := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'courses' AND COLUMN_NAME = 'incontri_previsti');
SET @sql := IF(@manca,
    'ALTER TABLE courses ADD COLUMN incontri_previsti TINYINT UNSIGNED NULL DEFAULT NULL AFTER completato_con',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;
