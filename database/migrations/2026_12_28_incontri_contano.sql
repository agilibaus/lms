-- Gli incontri dal vivo contano, si' o no (27/12, Alessandro: «Semplifichiamo»).
--
-- `courses.incontri_previsti`, il numero di 2026_12_27_incontri_previsti.sql,
-- diventa `courses.incontri_contano`: accesa nei corsi che avevano un numero.
-- Quanti servono lo dice il calendario (`IncontriCorsoModel`).
--
-- Si puo' rieseguire: ogni passo si fa solo se serve.

SET @nuova := (SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'courses' AND COLUMN_NAME = 'incontri_contano');
SET @sql := IF(@nuova = 0,
    'ALTER TABLE courses ADD COLUMN incontri_contano TINYINT(1) NOT NULL DEFAULT 0 AFTER completato_con',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;

SET @vecchia := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'courses' AND COLUMN_NAME = 'incontri_previsti');
SET @sql := IF(@vecchia = 1, 'UPDATE courses SET incontri_contano = 1 WHERE incontri_previsti IS NOT NULL', 'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;

SET @sql := IF(@vecchia = 1, 'ALTER TABLE courses DROP COLUMN incontri_previsti', 'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;
