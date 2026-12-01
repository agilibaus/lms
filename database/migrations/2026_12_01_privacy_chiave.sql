-- La chiave esterna fra l'utente e la versione dell'informativa che gli e'
-- stata comunicata (01/12): users.privacy_version_id -> privacy_versions.id,
-- ON DELETE SET NULL. Se l'ALTER si ferma, c'e' un utente che punta a una
-- versione che non esiste piu': va corretto a mano prima, con un SQL a parte.
--
-- Si puo' rieseguire: la chiave si aggiunge solo se manca.

SET @manca := (SELECT COUNT(*) = 0 FROM information_schema.TABLE_CONSTRAINTS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
                 AND CONSTRAINT_NAME = 'fk_users_privacy_version');
SET @sql := IF(@manca,
    'ALTER TABLE users ADD CONSTRAINT fk_users_privacy_version FOREIGN KEY (privacy_version_id) REFERENCES privacy_versions(id) ON DELETE SET NULL',
    'DO 0');
PREPARE passo FROM @sql;
EXECUTE passo;
DEALLOCATE PREPARE passo;
