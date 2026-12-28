-- L'avviso al gruppo (28/12, Alessandro): un messaggio del tutor o
-- dell'Amministratore, in cima a «I miei corsi» dei partecipanti finche' non
-- premono «Ho letto» o finche' non passa la data. Uno solo per gruppo.
--
-- Si puo' rieseguire.

CREATE TABLE IF NOT EXISTS group_notices (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_id        INT UNSIGNED NOT NULL,
    author_id       INT UNSIGNED NULL,
    notice          VARCHAR(300) NOT NULL,
    visible_until   DATE NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_notice_group (group_id),
    FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
    FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS group_notice_reads (
    notice_id       INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    read_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notice_id, user_id),
    FOREIGN KEY (notice_id) REFERENCES group_notices(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
