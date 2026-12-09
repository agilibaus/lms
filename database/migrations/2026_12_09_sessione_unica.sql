-- Lo studente e' collegato da un solo dispositivo alla volta (09/12,
-- Alessandro, alla maniera di Moodle): un nuovo accesso chiude quello gia'
-- aperto. Lo studente e' il solo ruolo che paga un corso, e con le stesse
-- credenziali non si deve poterlo seguire in due nello stesso momento.
-- L'accesso alternato non si puo' impedire, e va bene cosi'.
--
-- `session_token` e' il segno dell'ultimo accesso dello studente: la sessione
-- ne porta la copia, e quando non combaciano piu' vuol dire che l'account e'
-- entrato da un'altra parte. NULL finche' lo studente non entra dopo questo
-- aggiornamento: fino ad allora nessuna sessione viene chiusa.
--
-- Si puo' rieseguire: la colonna si aggiunge solo se manca. Scritta cosi', e
-- non con `ADD COLUMN IF NOT EXISTS`, perche' quella forma la conosce
-- MariaDB ma non MySQL 8 (Laragon).

SET @manca := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
                 AND COLUMN_NAME = 'session_token');
SET @sql := IF(@manca,
    'ALTER TABLE users ADD COLUMN session_token CHAR(32) NULL DEFAULT NULL AFTER password_changed_at',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;
