-- Gli account inattivi (01/01/2027, Alessandro): dopo 24 mesi senza accessi
-- l'account di uno studente si cancella, con due avvisi prima
-- (`App\Core\AccountInattivi`).
--
--   inactivity_notice_at    quando e' PARTITO il primo avviso; NULL = nessuno
--   inactivity_reminder_at  quando e' partito il secondo
--   inactivity_delete_on    il giorno della cancellazione scritto nell'email
--   inactivity_failed_at    l'ultimo avviso che non e' partito: si riprova
--                           il giorno dopo, e intanto non si cancella
--
-- Le quattro colonne tornano NULL quando lo studente accede. La
-- cancellazione nasce spenta: finche' non si accende in Impostazioni ›
-- Privacy, qui non si scrive niente.
--
-- Si puo' rieseguire: le colonne si aggiungono solo se mancano.

SET @manca := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'inactivity_notice_at');
SET @sql := IF(@manca,
    'ALTER TABLE users
        ADD COLUMN inactivity_notice_at DATETIME NULL DEFAULT NULL AFTER deletion_requested_at,
        ADD COLUMN inactivity_reminder_at DATETIME NULL DEFAULT NULL AFTER inactivity_notice_at,
        ADD COLUMN inactivity_delete_on DATE NULL DEFAULT NULL AFTER inactivity_reminder_at,
        ADD COLUMN inactivity_failed_at DATETIME NULL DEFAULT NULL AFTER inactivity_delete_on',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;
