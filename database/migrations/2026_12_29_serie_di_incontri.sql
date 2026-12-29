-- La serie di un incontro che si ripete (29/12, Alessandro): serve a
-- spostare o eliminare un incontro insieme ai successivi. Il valore e' l'id
-- del primo; NULL per un incontro da solo.
--
-- Si puo' rieseguire.

SET @manca := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'live_sessions' AND COLUMN_NAME = 'serie');
SET @sql := IF(@manca,
    'ALTER TABLE live_sessions ADD COLUMN serie INT UNSIGNED NULL AFTER id, ADD KEY idx_serie (serie, starts_at)',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;

-- Le serie gia' create: le righe nate insieme (entro due secondi), dalla
-- stessa persona, con lo stesso titolo, modulo e gruppo.
UPDATE live_sessions s
INNER JOIN (
    SELECT a.id, MIN(b.id) AS primo
    FROM live_sessions a
    INNER JOIN live_sessions b
            ON b.created_by = a.created_by AND b.title = a.title
           AND b.module_id <=> a.module_id AND b.group_id <=> a.group_id
           AND ABS(TIMESTAMPDIFF(SECOND, b.created_at, a.created_at)) <= 2
    GROUP BY a.id
    HAVING COUNT(*) > 1
) nate ON nate.id = s.id
SET s.serie = nate.primo
WHERE s.serie IS NULL;
