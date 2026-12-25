-- Quando un corso e' completato lo decide il corso (25/12, Alessandro).
--
-- 'lezioni': tutte le lezioni, piu' i questionari obbligatori dei moduli;
-- gli altri questionari e la verifica finale non contano. 'questionari':
-- tutte le lezioni e tutti i questionari, compresa la verifica finale. Dalla
-- stessa scelta dipendono il «completato» e l'attestato: prima erano due
-- regole diverse, uguali per tutti i corsi (`EnrollmentModel::requisiti`).
--
-- 'questionari' per i corsi che esistono gia': e' la regola che l'attestato
-- seguiva. Chi risulta completato lo resta.
--
-- Si puo' rieseguire: la colonna si aggiunge solo se manca. Il controllo
-- passa da information_schema perche' `ADD COLUMN IF NOT EXISTS` c'e' su
-- MariaDB ma non su MySQL 8.

SET @manca := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'courses' AND COLUMN_NAME = 'completato_con');
SET @sql := IF(@manca,
    'ALTER TABLE courses ADD COLUMN completato_con ENUM(''lezioni'', ''questionari'') NOT NULL DEFAULT ''questionari'' AFTER enrollment_mode',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;
