-- L'attestato resta quando il suo corso si elimina (01/01/2027, Alessandro).
-- Prima se ne andava con il corso: spariva dalla pagina dello studente, e la
-- verifica pubblica non lo trovava piu'. Si cancella solo con l'account.
--
--   course_title  il titolo del corso al rilascio, quello scritto sul PDF;
--                 per gli attestati gia' emessi, il titolo di oggi
--   course_id     NULL quando il corso non c'e' piu'
--
-- Si puo' rieseguire: ogni passo si fa solo se serve. Il nome della vecchia
-- chiave esterna lo ha scelto il database, quindi si cerca.

SET @manca := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificates' AND COLUMN_NAME = 'course_title');
SET @sql := IF(@manca,
    'ALTER TABLE certificates ADD COLUMN course_title VARCHAR(200) NOT NULL DEFAULT '''' AFTER course_id',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;

UPDATE certificates ce INNER JOIN courses c ON c.id = ce.course_id
   SET ce.course_title = c.title
 WHERE ce.course_title = '';

SET @chiave := (SELECT MAX(k.CONSTRAINT_NAME) FROM information_schema.KEY_COLUMN_USAGE k
                INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS r
                        ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
                       AND r.TABLE_NAME = k.TABLE_NAME
                WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = 'certificates'
                  AND k.COLUMN_NAME = 'course_id' AND k.REFERENCED_TABLE_NAME = 'courses'
                  AND r.DELETE_RULE = 'CASCADE');
SET @sql := IF(@chiave IS NOT NULL, CONCAT('ALTER TABLE certificates DROP FOREIGN KEY `', @chiave, '`'), 'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;

SET @obbligatorio := (SELECT COUNT(*) = 1 FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificates'
                        AND COLUMN_NAME = 'course_id' AND IS_NULLABLE = 'NO');
SET @sql := IF(@obbligatorio, 'ALTER TABLE certificates MODIFY COLUMN course_id INT UNSIGNED NULL', 'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;

SET @manca := (SELECT COUNT(*) = 0 FROM information_schema.TABLE_CONSTRAINTS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificates'
                 AND CONSTRAINT_NAME = 'fk_certificates_course');
SET @sql := IF(@manca,
    'ALTER TABLE certificates ADD CONSTRAINT fk_certificates_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;
