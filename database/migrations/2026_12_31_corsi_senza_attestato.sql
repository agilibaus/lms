-- I corsi senza attestato (31/12, Alessandro): «Rilascia l'attestato alla
-- fine del corso», nella scheda del corso, attiva per tutti.
--
-- `enrollments.avviso_completato` dice quale email «Corso completato» lo
-- studente ha gia' avuto, perche' ne arrivi una sola: con l'attestato o
-- senza. Chi ha gia' finito, o ha gia' un attestato, parte da 'attestato'.
--
-- Si puo' rieseguire: ogni passo si fa solo se serve.

SET @manca := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'courses' AND COLUMN_NAME = 'rilascia_attestato');
SET @sql := IF(@manca,
    'ALTER TABLE courses ADD COLUMN rilascia_attestato TINYINT(1) NOT NULL DEFAULT 1 AFTER incontri_contano',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;

SET @manca := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enrollments' AND COLUMN_NAME = 'avviso_completato');
SET @sql := IF(@manca,
    'ALTER TABLE enrollments ADD COLUMN avviso_completato ENUM(''attestato'', ''senza'') NULL DEFAULT NULL AFTER completed_at',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;

SET @sql := IF(@manca,
    'UPDATE enrollments e
     LEFT JOIN certificates ce ON ce.user_id = e.user_id AND ce.course_id = e.course_id
     SET e.avviso_completato = ''attestato''
     WHERE e.completed_at IS NOT NULL OR ce.id IS NOT NULL',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;
