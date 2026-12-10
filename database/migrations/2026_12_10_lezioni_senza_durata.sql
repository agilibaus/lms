-- La lezione non ha piu' una durata scritta a mano (10/12, Alessandro).
--
-- Il campo «Durata (secondi)» del modulo della lezione non serviva: la
-- durata del video la dichiara il lettore appena lo studente lo apre, e
-- resta in `lesson_video_progress.duration_seconds`. Quella della lezione
-- era solo un ripiego, nessuna lezione la usava, e scritta sbagliata
-- (in minuti invece che in secondi) avrebbe falsato le percentuali.
--
-- Toglie la colonna `lessons.duration_seconds`. La colonna con lo stesso
-- nome di `lesson_video_progress` resta: e' quella del lettore.
--
-- Si puo' rieseguire: la colonna si toglie solo se c'e'. Scritta con
-- `information_schema`, e non con `DROP COLUMN IF EXISTS`, perche' quella
-- forma la conosce MariaDB ma non MySQL 8 (Laragon).

SET @presente := (SELECT COUNT(*) > 0 FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lessons'
                    AND COLUMN_NAME = 'duration_seconds');
SET @sql := IF(@presente,
    'ALTER TABLE lessons DROP COLUMN duration_seconds',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;
