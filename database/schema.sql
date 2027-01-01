-- =====================================================
-- LMS Schema — MySQL 8+
-- Corsi video + materiali, quiz, certificati, report
-- =====================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------
-- Utenti
-- ---------------------------------------------------
CREATE TABLE users (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email           VARCHAR(190) NOT NULL UNIQUE,
    contact_email   VARCHAR(255) NULL,       -- l'email che il tutor da' ai suoi studenti (benvenuto del corso)
    password_hash   VARCHAR(255) NOT NULL,
    -- Quando la password e' stata cambiata l'ultima volta. La sessione ne
    -- tiene una copia presa all'accesso: se le due non combaciano piu', la
    -- sessione e' stata aperta con la password vecchia e viene chiusa.
    password_changed_at DATETIME NULL,
    -- Il segno dell'ultimo accesso di uno studente (09/12): la sessione ne
    -- porta la copia, e quando non combaciano piu' l'account e' entrato da
    -- un altro dispositivo e quella sessione viene chiusa. Solo studenti.
    session_token   CHAR(32) NULL DEFAULT NULL,
    -- 1 quando la password l'ha generata un admin: finche' resta 1 l'utente
    -- vede solo la pagina di cambio password.
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    -- Quando ha visto il video di benvenuto. NULL = non ancora: al primo
    -- accesso viene portato alla pagina del benvenuto, una volta sola e solo
    -- se un video e' configurato. Si puo' comunque rivedere dal profilo.
    welcome_seen_at DATETIME NULL DEFAULT NULL,
    -- 1 quando l'account nasce da un'importazione e l'email con la password
    -- non e' ancora partita. La manda `bin/invita-utenti`, a scaglioni.
    -- Nessuna password viene conservata in attesa: si genera al momento
    -- dell'invio.
    invite_pending TINYINT(1) NOT NULL DEFAULT 0,
    -- Nome e cognome separati (migrazione 2026_10_07_nome_cognome.sql): il nome
    -- completo e' calcolato, e nessuno lo scrive. `name_display` e' come lo
    -- studente compare agli altri studenti: nome e cognome, solo il nome, o le
    -- sole iniziali. Tutor e admin vedono sempre nome e cognome.
    first_name      VARCHAR(100) NOT NULL DEFAULT '',
    last_name       VARCHAR(100) NOT NULL DEFAULT '',
    -- NULL: lo studente non ha ancora scelto, e gli altri lo vedono con le
    -- sole iniziali (migrazione 2026_10_08_primo_accesso.sql).
    name_display    ENUM('full','first','initials') NULL DEFAULT NULL,
    full_name       VARCHAR(201) AS (TRIM(CONCAT(first_name, ' ', last_name))) STORED,
    role            ENUM('admin','supervisore','tutor','assistente','studente') NOT NULL DEFAULT 'studente',
    -- assistente e' assegnato "sotto" un tutor (aiuta il tutor, non l'admin)
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    -- NULL = indirizzo non ancora confermato: l'utente non puo' accedere
    -- (gli account creati da admin/tutor e dall'installer nascono gia' verificati)
    email_verified_at DATETIME NULL,
    -- Profilo compilato dall'utente
    bio             TEXT NULL,
    phone           VARCHAR(40) NULL,
    city            VARCHAR(120) NULL,
    -- Percorso relativo a /storage (mai un URL pubblico)
    avatar_path     VARCHAR(255) NULL,
    -- Indirizzo personale del calendario (.ics da sottoscrivere). NULL
    -- finche' non lo si chiede: un segreto mai creato non si puo' rubare.
    -- E' una credenziale, non un identificativo: chi ha il link vede gli
    -- impegni di questa persona senza fare l'accesso. Si rigenera dal
    -- profilo, e rigenerarlo invalida il link vecchio.
    calendar_token  VARCHAR(64) NULL DEFAULT NULL,
    -- Quando e' stato creato e quando e' stato letto l'ultima volta: una
    -- credenziale di cui non si sa niente non si sa nemmeno quando
    -- revocarla. Non si registra CHI ha letto: la data basta a decidere,
    -- il resto sarebbe un registro di abitudini che nessuno ha chiesto.
    calendar_token_created_at DATETIME NULL DEFAULT NULL,
    calendar_token_used_at    DATETIME NULL DEFAULT NULL,
    -- L'ultimo accesso alla piattaforma, scritto al piu' ogni cinque minuti
    -- («Studenti fermi», 2026_10_20). Solo l'ultima volta, non ogni accesso.
    last_seen_at    DATETIME NULL DEFAULT NULL,
    -- Privacy (2026_11_18_privacy.sql): l'ultima versione dell'informativa
    -- comunicata (registrazione, email «Il tuo accesso», avviso chiuso), e
    -- quando lo studente ha chiesto la cancellazione dei suoi dati.
    privacy_version_id INT UNSIGNED NULL DEFAULT NULL,
    deletion_requested_at DATETIME NULL DEFAULT NULL,
    -- Gli account inattivi (2027_01_01_account_inattivi.sql): i due avvisi
    -- partiti, il giorno della cancellazione scritto nell'email, e l'ultimo
    -- avviso non partito. Tutte NULL finche' lo studente non e' in scadenza.
    inactivity_notice_at   DATETIME NULL DEFAULT NULL,
    inactivity_reminder_at DATETIME NULL DEFAULT NULL,
    inactivity_delete_on   DATE NULL DEFAULT NULL,
    inactivity_failed_at   DATETIME NULL DEFAULT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    -- Indici con i nomi delle migrazioni che li hanno creati
    -- (2026_10_04_agenda_calendario.sql, 2026_10_05_importazione_utenti.sql):
    -- un database installato da qui e uno aggiornato a migrazioni sono uguali.
    UNIQUE KEY uq_users_calendar_token (calendar_token),
    KEY idx_invite_pending (invite_pending),
    CONSTRAINT fk_users_privacy_version FOREIGN KEY (privacy_version_id) REFERENCES privacy_versions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- I permessi dei ruoli stanno nel codice (`app/Auth/Ruoli.php`) dal 26/10:
-- la tabella `role_permissions`, che non si leggeva piu', e' stata tolta il
-- 16/11 (migrazione 2026_11_16_via_tabelle_morte.sql).

-- ---------------------------------------------------
-- Gruppi (classi/coorti + assegnazione corsi a gruppi)
-- ---------------------------------------------------
-- ---------------------------------------------------
-- Impostazioni modificabili dal pannello
-- ---------------------------------------------------
-- Chiavi con gli stessi nomi delle variabili del .env: se manca la riga,
-- vale il file. Svuotare un valore dal pannello restituisce il comando al .env.
CREATE TABLE settings (
    setting_key     VARCHAR(100) NOT NULL PRIMARY KEY,
    setting_value   TEXT NULL,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by      INT UNSIGNED NULL,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Assistenti e tutor che affiancano: un assistente puo' affiancare piu' tutor.
-- Li assegna solo l'admin.
CREATE TABLE assistant_tutors (
    assistant_id    INT UNSIGNED NOT NULL,
    tutor_id        INT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (assistant_id, tutor_id),
    INDEX idx_assistant_tutors_tutor (tutor_id),
    FOREIGN KEY (assistant_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (tutor_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `groups` (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(150) NOT NULL,
    -- Distingue i gruppi con lo stesso nome (2026_12_26_codice_gruppo.sql):
    -- facoltativo, solo per lo staff; il formato e' in GroupModel.
    code            VARCHAR(60) NULL DEFAULT NULL,
    description     TEXT,
    whatsapp_url    VARCHAR(255) NULL,       -- link di invito al gruppo WhatsApp (benvenuto del corso)
    -- Logo del gruppo: PNG quadrato in /storage/group-logos, servito da
    -- /admin/groups/{id}/logo. NULL = riquadro con le iniziali.
    logo_path       VARCHAR(255),
    tutor_id        INT UNSIGNED NULL,          -- tutor responsabile del gruppo/coorte
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (tutor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE group_members (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_id        INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    joined_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_group_user (group_id, user_id),
    FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Corsi assegnati a un intero gruppo (in aggiunta alle iscrizioni individuali in 'enrollments')
CREATE TABLE group_course_access (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_id        INT UNSIGNED NOT NULL,
    course_id       INT UNSIGNED NOT NULL,
    granted_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_group_course (group_id, course_id),
    FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- «Il giro del cerchio» nella pagina del gruppo (2026_10_12): la domanda del
-- tutor o dell'admin, l'ultima e' quella aperta, e le risposte dei partecipanti.
CREATE TABLE group_questions (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_id        INT UNSIGNED NOT NULL,
    author_id       INT UNSIGNED NULL,
    question        VARCHAR(300) NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_group_created (group_id, created_at),
    FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
    FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE group_answers (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    question_id     INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    answer          VARCHAR(200) NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NULL DEFAULT NULL,
    hidden_at       DATETIME NULL DEFAULT NULL,
    hidden_by       INT UNSIGNED NULL,
    UNIQUE KEY uq_question_user (question_id, user_id),
    FOREIGN KEY (question_id) REFERENCES group_questions(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (hidden_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- L'avviso al gruppo (2026_12_28), uno per gruppo, e chi ha premuto «Ho letto».
CREATE TABLE group_notices (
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

CREATE TABLE group_notice_reads (
    notice_id       INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    read_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notice_id, user_id),
    FOREIGN KEY (notice_id) REFERENCES group_notices(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------
-- Corsi
-- ---------------------------------------------------
CREATE TABLE courses (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title           VARCHAR(200) NOT NULL,
    slug            VARCHAR(220) NOT NULL UNIQUE,
    -- Obiettivo del corso, facoltativo: 1.000 caratteri di testo visibile,
    -- con qualche tag HTML (11/10, `TestoBreve`). Anche la descrizione
    -- accetta gli stessi tag, con 3.000 caratteri di testo visibile.
    objective       TEXT NULL DEFAULT NULL,
    description     TEXT,
    -- Percorso relativo a /storage della copertina (misura grande); accanto sta
    -- la misura piccola con lo stesso nome piu' "-card". Un valore http(s)://
    -- viene invece usato come indirizzo esterno.
    cover_image     VARCHAR(255),
    -- Testo alternativo dell'immagine; se vuoto la vista usa il titolo.
    cover_alt       VARCHAR(255),
    is_published    TINYINT(1) NOT NULL DEFAULT 0,
    -- Presso chi e' la bozza (2026_11_14_bozza_presso.sql): la modifica solo
    -- lui, l'altro la legge. Un solo passaggio, dal supervisore
    -- all'Amministratore: 'invio' del supervisore o 'ripresa'
    -- dell'Amministratore, con la data. Sui corsi pubblicati non conta.
    presso          ENUM('supervisore','amministratore') NOT NULL DEFAULT 'amministratore',
    passato_il      DATETIME NULL DEFAULT NULL,
    passaggio       ENUM('invio','ripresa') NULL DEFAULT NULL,
    -- come ci si iscrive: 'open' iscrizione immediata dal catalogo,
    -- 'request' richiesta da approvare, 'closed' solo admin/tutor o gruppi,
    -- 'paid' a pagamento su Stripe (2026_11_06_corsi_a_pagamento.sql)
    enrollment_mode ENUM('open','request','closed','paid') NOT NULL DEFAULT 'closed',
    -- Quando il corso e' completato, e con lui l'attestato
    -- (2026_12_25_corso_completato.sql): 'lezioni' = le lezioni e i soli
    -- questionari obbligatori, 'questionari' = le lezioni e tutti i
    -- questionari. Si sceglie finche' il corso non ha iscritti.
    completato_con  ENUM('lezioni','questionari') NOT NULL DEFAULT 'questionari',
    -- Se per completarlo serve la presenza agli incontri dal vivo
    -- (2026_12_27_incontri_previsti.sql e 2026_12_28_incontri_contano.sql).
    incontri_contano TINYINT(1) NOT NULL DEFAULT 0,
    -- Se alla fine del corso si rilascia l'attestato (2026_12_31_corsi_senza_attestato.sql)
    rilascia_attestato TINYINT(1) NOT NULL DEFAULT 1,
    -- Solo per i corsi a pagamento: il prezzo in centesimi di euro, prima degli
    -- sconti; il link di pagamento di Stripe e il suo identificativo (plink_...).
    price_cents     INT UNSIGNED NULL DEFAULT NULL,
    payment_link_url VARCHAR(255) NULL DEFAULT NULL,
    payment_link_id VARCHAR(64) NULL DEFAULT NULL,
    -- Ordine deciso da chi amministra: vale nell'elenco dei corsi, in Gestione
    -- corsi e nel catalogo degli studenti.
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    -- Da quando il corso chiede le tre parole alla fine di ogni modulo
    -- (2026_10_21_tre_parole.sql). NULL = non le chiede.
    three_words_since DATETIME NULL DEFAULT NULL,
    created_by      INT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------
-- Moduli (raggruppano le lezioni all'interno di un corso)
-- ---------------------------------------------------
CREATE TABLE modules (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id       INT UNSIGNED NOT NULL,
    title           VARCHAR(200) NOT NULL,
    -- Obiettivo del modulo, facoltativo: 1.000 caratteri di testo visibile,
    -- con qualche tag HTML (11/10, `TestoBreve`).
    objective       TEXT NULL DEFAULT NULL,
    position        INT UNSIGNED NOT NULL DEFAULT 0,
    -- se 1, i moduli successivi restano bloccati finche' il quiz di questo modulo non e' superato
    quiz_required   TINYINT(1) NOT NULL DEFAULT 0,
    -- se 1, e' la verifica finale del corso (28/10): solo il questionario,
    -- sempre in fondo, una per corso; si apre con gli altri moduli completati
    is_final        TINYINT(1) NOT NULL DEFAULT 0,
    -- vuoto = sempre aperto; con una data il modulo si apre in quel momento (§8.7)
    available_from  DATETIME NULL DEFAULT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    INDEX idx_course_position (course_id, position),
    INDEX idx_modules_available_from (available_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- La data di apertura di un modulo per un gruppo (26/10): vale per gli
-- studenti del gruppo al posto di quella del modulo (`ModuleModel::dataPer`).
-- Nessuna riga = il gruppo segue la data del corso.
CREATE TABLE group_module_dates (
    group_id        INT UNSIGNED NOT NULL,
    module_id       INT UNSIGNED NOT NULL,
    available_from  DATETIME NOT NULL,
    PRIMARY KEY (group_id, module_id),
    KEY idx_group_module_dates_module (module_id),
    CONSTRAINT fk_group_module_dates_group FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
    CONSTRAINT fk_group_module_dates_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un'email di sblocco gia' mandata. La riga si scrive PRIMA dell'invio:
-- la chiave unica e' cio' che impedisce i doppioni.
CREATE TABLE module_unlock_notifications (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    module_id  INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NOT NULL,
    sent_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_module_user (module_id, user_id),
    FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------
-- Lezioni (video + materiali scaricabili)
-- ---------------------------------------------------
CREATE TABLE lessons (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    module_id       INT UNSIGNED NOT NULL,
    title           VARCHAR(200) NOT NULL,
    content_html    MEDIUMTEXT,                 -- testo/istruzioni della lezione (oltre i 64 KB di TEXT)
    video_provider  ENUM('bunny','cloudflare','self_hosted','none') NOT NULL DEFAULT 'none',
    video_ref       VARCHAR(255),                -- video ID o percorso file
    position        INT UNSIGNED NOT NULL DEFAULT 0,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE,
    INDEX idx_module_position (module_id, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Materiali scaricabili collegati a una lezione (PDF, audio, ecc.)
CREATE TABLE lesson_materials (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lesson_id       INT UNSIGNED NOT NULL,
    file_name       VARCHAR(255) NOT NULL,
    file_path       VARCHAR(255) NOT NULL,
    file_type       VARCHAR(50),
    file_size_bytes INT UNSIGNED,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
    INDEX idx_lesson_materials_order (lesson_id, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chi ha scaricato un materiale, e quando la prima volta
-- (2026_11_17_materiali_scaricati.sql): solo gli studenti.
CREATE TABLE material_downloads (
    material_id     INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    first_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (material_id, user_id),
    FOREIGN KEY (material_id) REFERENCES lesson_materials(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_material_downloads_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Le versioni dell'informativa privacy (2026_11_18_privacy.sql): la piu'
-- recente e' in vigore; una correzione la cambia senza crearne una nuova.
CREATE TABLE privacy_versions (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    content_html    MEDIUMTEXT NOT NULL,
    published_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    corrected_at    DATETIME NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contenuti H5P di una lezione (2026_10_23_h5p_lezioni.sql): messi nel testo
-- con un segnaposto <div data-h5p="id">, o dopo il testo. Nessun punteggio.
CREATE TABLE lesson_h5p (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lesson_id       INT UNSIGNED NOT NULL,
    h5p_dir         VARCHAR(100) NOT NULL,
    h5p_library     VARCHAR(120) NOT NULL,
    h5p_title       VARCHAR(200) NOT NULL DEFAULT '',
    h5p_file        VARCHAR(255) NOT NULL,
    position        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_lesson_h5p_order (lesson_id, position),
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------
-- Iscrizioni
-- ---------------------------------------------------
CREATE TABLE enrollments (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    course_id       INT UNSIGNED NOT NULL,
    enrolled_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at    DATETIME NULL,
    -- Quale «Corso completato» ha gia' avuto: con l'attestato o senza
    -- (2026_12_31_corsi_senza_attestato.sql); NULL nessuna
    avviso_completato ENUM('attestato','senza') NULL DEFAULT NULL,
    progress_pct    DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    confirmation_pending TINYINT(1) NOT NULL DEFAULT 0,  -- «Iscrizione confermata» in coda per bin/avvisi (2026_10_12)
    last_visit_at   DATETIME NULL DEFAULT NULL,  -- l'ultima visita al corso, al piu' ogni cinque minuti («Studenti fermi», 2026_10_20)
    UNIQUE KEY uq_user_course (user_id, course_id),
    INDEX idx_confirmation_pending (confirmation_pending),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tracciamento completamento singola lezione
CREATE TABLE lesson_progress (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    lesson_id       INT UNSIGNED NOT NULL,
    completed_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_lesson (user_id, lesson_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Da dove riprende lo studente. Una riga per studente e lezione, sovrascritta:
-- sta in tabella e non nel browser perche' la ripresa deve funzionare anche
-- cambiando dispositivo.
CREATE TABLE lesson_video_progress (
    user_id          INT UNSIGNED NOT NULL,
    lesson_id        INT UNSIGNED NOT NULL,
    position_seconds INT UNSIGNED NOT NULL DEFAULT 0,
    duration_seconds INT UNSIGNED NULL,       -- durata dichiarata dal player
    first_seen_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, lesson_id),
    INDEX idx_lezione (lesson_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quali parti del video ha guardato. Gli intervalli arrivano gia' uniti:
-- chi guarda una lezione intera lascia una riga, non una al minuto. Da qui
-- escono la percentuale vista e il tempo guardato del rendiconto.
-- `end_seconds` e' escluso, cosi' due intervalli che si toccano si uniscono
-- senza contare due volte il secondo di confine.
CREATE TABLE lesson_video_intervals (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    lesson_id     INT UNSIGNED NOT NULL,
    start_seconds INT UNSIGNED NOT NULL,
    end_seconds   INT UNSIGNED NOT NULL,
    recorded_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_studente_lezione (user_id, lesson_id, start_seconds),
    INDEX idx_lezione (lesson_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------
-- Quiz
-- ---------------------------------------------------
CREATE TABLE quizzes (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    module_id       INT UNSIGNED NOT NULL,
    title           VARCHAR(200) NOT NULL,
    passing_score_pct INT UNSIGNED NOT NULL DEFAULT 70,
    -- 'domande' come finora, o 'h5p': un contenuto H5P (Lumi) al posto delle
    -- domande (2026_10_22_h5p.sql). Cartella sotto storage/h5p scelta da
    -- Pistacchio, tipo di contenuto, nome del file caricato.
    kind            ENUM('domande', 'h5p') NOT NULL DEFAULT 'domande',
    h5p_dir         VARCHAR(100) NULL DEFAULT NULL,
    h5p_library     VARCHAR(120) NULL DEFAULT NULL,
    h5p_file        VARCHAR(255) NULL DEFAULT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quiz_questions (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quiz_id         INT UNSIGNED NOT NULL,
    question_text   TEXT NOT NULL,
    -- multiple_choice: piu' risposte corrette, vale «tutto o niente».
    -- open: risposta scritta, raccolta ma non valutata (vedi §8 del promemoria).
    question_type   ENUM('single_choice','true_false','multiple_choice','open') NOT NULL DEFAULT 'single_choice',
    position        INT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quiz_options (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    question_id     INT UNSIGNED NOT NULL,
    option_text     VARCHAR(500) NOT NULL,
    is_correct      TINYINT(1) NOT NULL DEFAULT 0,
    position        INT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (question_id) REFERENCES quiz_questions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quiz_attempts (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    quiz_id         INT UNSIGNED NOT NULL,
    score_pct       DECIMAL(5,2) NOT NULL,
    passed          TINYINT(1) NOT NULL DEFAULT 0,
    -- Il punteggio di un questionario H5P come lo dice l'esercizio («5 su 5»).
    h5p_raw         DECIMAL(8,2) NULL DEFAULT NULL,
    h5p_max         DECIMAL(8,2) NULL DEFAULT NULL,
    attempted_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE,
    INDEX idx_user_quiz (user_id, quiz_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Una riga per opzione scelta: la domanda a risposta multipla ne produce
-- piu' d'una per la stessa domanda. La risposta aperta non punta a nessuna
-- opzione e porta il proprio testo in `answer_text`.
--
-- `ON DELETE SET NULL` sull'opzione e non CASCADE: correggere un'opzione di
-- una domanda non deve cancellare le risposte gia' date dagli studenti.
CREATE TABLE quiz_attempt_answers (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attempt_id      INT UNSIGNED NOT NULL,
    question_id     INT UNSIGNED NOT NULL,
    selected_option_id INT UNSIGNED NULL,
    answer_text     TEXT NULL,
    is_correct      TINYINT(1) NOT NULL,
    FOREIGN KEY (attempt_id) REFERENCES quiz_attempts(id) ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES quiz_questions(id) ON DELETE CASCADE,
    -- Il nome e' quello di 2026_10_01_quiz_tipi_domanda.sql.
    CONSTRAINT fk_risposta_opzione
        FOREIGN KEY (selected_option_id) REFERENCES quiz_options(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------
-- Certificati
-- ---------------------------------------------------
CREATE TABLE certificates (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    -- NULL quando il corso e' stato eliminato: l'attestato resta, con il
    -- titolo che il corso aveva al rilascio (2027_01_01_attestati_senza_corso.sql)
    course_id       INT UNSIGNED NULL,
    course_title    VARCHAR(200) NOT NULL DEFAULT '',
    certificate_code VARCHAR(40) NOT NULL UNIQUE,   -- codice per verifica pubblica
    file_path       VARCHAR(255) NOT NULL,
    issued_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    issued_by       INT UNSIGNED NULL,               -- NULL = emissione automatica del sistema
    revoked_at      DATETIME NULL,                   -- valorizzato = certificato revocato (non ri-emesso in automatico)
    revoked_reason  VARCHAR(255) NULL,
    UNIQUE KEY uq_user_course_cert (user_id, course_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_certificates_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL,
    FOREIGN KEY (issued_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------
-- Token monouso: verifica indirizzo email e reset password
-- ---------------------------------------------------
CREATE TABLE user_tokens (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    purpose         ENUM('email_verification','password_reset') NOT NULL,
    -- in tabella finisce solo l'hash: chi legge il database non puo' usare i token
    token_hash      CHAR(64) NOT NULL,
    expires_at      DATETIME NOT NULL,
    used_at         DATETIME NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_token_hash (token_hash),
    INDEX idx_user_purpose (user_id, purpose),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------
-- Richieste di iscrizione (corsi con enrollment_mode = 'request')
-- ---------------------------------------------------
CREATE TABLE enrollment_requests (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    course_id       INT UNSIGNED NOT NULL,
    status          ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    message         VARCHAR(1000) NULL,            -- due righe di presentazione dello studente (max 1.000, 2026_10_10)
    requested_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at      DATETIME NULL,
    decided_by      INT UNSIGNED NULL,
    UNIQUE KEY uq_user_course_request (user_id, course_id),
    INDEX idx_course_status (course_id, status),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------
-- Sessioni live (Google Meet)
-- ---------------------------------------------------
CREATE TABLE live_sessions (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    serie           INT UNSIGNED NULL,          -- l'id del primo, se l'incontro si ripete (2026_12_29)
    module_id       INT UNSIGNED NULL,          -- sessione legata a un modulo di corso...
    group_id        INT UNSIGNED NULL,          -- ...e/o a un gruppo specifico (almeno uno dei due valorizzato)
    title           VARCHAR(200) NOT NULL,
    description     TEXT,
    starts_at       DATETIME NOT NULL,
    ends_at         DATETIME NOT NULL,
    google_event_id VARCHAR(255),                -- id evento Google Calendar (per update/cancel successivi)
    meet_link       VARCHAR(255),
    invites_sent_at DATETIME NULL DEFAULT NULL,  -- ultimo invio degli inviti: il promemoria parte solo dopo (2026_10_12)
    created_by      INT UNSIGNED NOT NULL,       -- tutor/admin che ha creato la sessione
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_serie (serie, starts_at),
    FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE,
    FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A chi e' gia' partito il promemoria di un incontro (bin/avvisi, 2026_10_12):
-- la riga si scrive prima dell'invio, la chiave unica impedisce i doppioni.
CREATE TABLE live_session_reminders (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id      INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    sent_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_session_user (session_id, user_id),
    FOREIGN KEY (session_id) REFERENCES live_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A chi e' gia' partito l'invito a un incontro (bin/avvisi, 2026_12_06): gli
-- inviti partono da soli, la riga si scrive prima dell'invio.
CREATE TABLE live_session_invites (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id      INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    sent_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_session_user (session_id, user_id),
    FOREIGN KEY (session_id) REFERENCES live_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- «Ci sarò» per un incontro dal vivo, dalla pagina del gruppo (2026_10_12)
CREATE TABLE live_session_rsvps (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id      INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_session_user (session_id, user_id),
    FOREIGN KEY (session_id) REFERENCES live_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Presenze alle sessioni live (per il report)
CREATE TABLE live_session_attendance (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id      INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    joined_at       DATETIME NULL,
    -- 'platform': ingresso tracciato dal link interno; 'manual': segnato dal tutor
    source          ENUM('platform','manual') NOT NULL DEFAULT 'platform',
    UNIQUE KEY uq_session_user (session_id, user_id),
    FOREIGN KEY (session_id) REFERENCES live_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Il benvenuto del tutor all'inizio di un corso, e le visite che decidono se
-- mostrarlo completo o ridotto (migrazione 2026_10_07_benvenuto_tutor.sql).
-- La foto non sta qui: e' quella del profilo del tutor (2026_10_09_foto_tutor.sql).
CREATE TABLE course_tutor_welcomes (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id       INT UNSIGNED NOT NULL,
    tutor_id        INT UNSIGNED NOT NULL,
    audio_path      VARCHAR(255) NOT NULL,
    -- Il testo di quello che il tutor dice: senza, l'audio non e' accessibile
    -- a chi non sente o non puo' ascoltare in quel momento (WCAG 1.2.1).
    transcript      TEXT NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_course_tutor (course_id, tutor_id),
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (tutor_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quante volte uno studente ha aperto la pagina di un corso con un
-- benvenuto, e se l'ha ascoltato fino in fondo. Serve solo a decidere se
-- mostrarlo completo o ridotto a una riga: completo nelle prime tre visite,
-- ridotto dalla quarta **o** appena l'ha ascoltato, la prima delle due
-- (scelta di Elena). Una riga per studente e corso, non una per visita.
-- Le visite alla pagina del corso con un obiettivo (11/10): l'obiettivo e'
-- completo nelle prime tre, poi ridotto a una riga (`App\Core\Obiettivo`).
CREATE TABLE course_objective_views (
    user_id         INT UNSIGNED NOT NULL,
    course_id       INT UNSIGNED NOT NULL,
    visits          INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, course_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE course_welcome_views (
    user_id         INT UNSIGNED NOT NULL,
    course_id       INT UNSIGNED NOT NULL,
    visits          INT UNSIGNED NOT NULL DEFAULT 0,
    listened_at     DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (user_id, course_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Le domande degli studenti e l'archivio delle risposte (migrazione
-- 2026_10_07_domande.sql).
CREATE TABLE course_questions (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id       INT UNSIGNED NOT NULL,
    -- NULL: il corso in generale. Se il modulo viene eliminato la domanda
    -- resta, e passa al corso in generale.
    module_id       INT UNSIGNED NULL,
    -- NULL se lo studente viene eliminato: la domanda pubblicata resta, senza
    -- autore.
    student_id      INT UNSIGNED NULL,
    -- Il tutor del gruppo dello studente quando ha fatto la domanda. NULL:
    -- nessun tutor (iscritto dal catalogo), la vede solo l'admin.
    tutor_id        INT UNSIGNED NULL,
    question        TEXT NOT NULL,
    answer          TEXT NULL,
    status          ENUM('pending', 'published', 'discarded') NOT NULL DEFAULT 'pending',
    answered_by     INT UNSIGNED NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    answered_at     DATETIME NULL,
    KEY idx_course_status (course_id, status),
    KEY idx_tutor_status (tutor_id, status),
    KEY idx_student (student_id),
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE SET NULL,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (tutor_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (answered_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Le password sbagliate degli ultimi tentativi di accesso (2026_10_13): il
-- limite ai tentativi, in App\Core\TentativiAccesso.
CREATE TABLE login_failures (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email           VARCHAR(255) NOT NULL,
    ip              VARCHAR(45) NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_email_created (email, created_at),
    KEY idx_ip_created (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- La Bacheca (2026_10_17): le risorse condivise di un corso, divise in
-- categorie. Le regole in App\Core\Bacheca e App\Auth\BachecaScope.
CREATE TABLE board_categories (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id       INT UNSIGNED NOT NULL,
    name            VARCHAR(80) NOT NULL,
    -- Uno dei 64 colori della tavolozza di App\Core\Bacheca, #RRGGBB.
    color           VARCHAR(20) NOT NULL DEFAULT '#4F7256',
    description     VARCHAR(200) NULL,
    position        INT NOT NULL DEFAULT 0,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_course_position (course_id, position),
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Una categoria con risorse pubblicate o in attesa non si elimina (lo rifiuta
-- il pannello): la cascata toglie quelle scartate, o tutte con il corso.
CREATE TABLE board_resources (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id       INT UNSIGNED NOT NULL,
    category_id     INT UNSIGNED NOT NULL,
    -- Il modulo a cui serve (25/10): obbligatorio; lo studente vede la
    -- risorsa solo quando quel modulo e' aperto per lui.
    module_id       INT UNSIGNED NOT NULL,
    author_id       INT UNSIGNED NULL,
    title           VARCHAR(150) NOT NULL,
    kind            ENUM('scheda','checklist','video','podcast','articolo','altro') NOT NULL DEFAULT 'altro',
    url             VARCHAR(500) NULL,
    description     TEXT NOT NULL,
    file_path       VARCHAR(255) NULL,
    file_name       VARCHAR(255) NULL,
    file_size       INT UNSIGNED NULL,
    status          ENUM('pending','published','discarded') NOT NULL DEFAULT 'pending',
    featured        TINYINT(1) NOT NULL DEFAULT 0,
    decided_by      INT UNSIGNED NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    published_at    DATETIME NULL,
    KEY idx_course_status (course_id, status),
    KEY idx_category_status (category_id, status),
    KEY idx_author (author_id),
    KEY idx_module_status (module_id, status),
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES board_categories(id) ON DELETE CASCADE,
    CONSTRAINT fk_board_resources_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE,
    FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- «Questa me la tengo»: privato, nessuno vede chi o quanti.
CREATE TABLE board_saves (
    user_id         INT UNSIGNED NOT NULL,
    resource_id     INT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, resource_id),
    KEY idx_resource (resource_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (resource_id) REFERENCES board_resources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- «Come l'ho utilizzata»: uno per persona e risorsa, modificabile.
CREATE TABLE board_uses (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    resource_id     INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    body            VARCHAR(500) NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NULL DEFAULT NULL,
    hidden_at       DATETIME NULL DEFAULT NULL,
    hidden_by       INT UNSIGNED NULL,
    UNIQUE KEY uq_resource_user (resource_id, user_id),
    FOREIGN KEY (resource_id) REFERENCES board_resources(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (hidden_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- «Tre parole» alla fine di un modulo (2026_10_21): una riga per studente e
-- modulo, non modificabile; il gruppo decide quale tutor le legge. Le regole
-- in App\Core\TreParole.
CREATE TABLE module_words (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    module_id       INT UNSIGNED NOT NULL,
    course_id       INT UNSIGNED NOT NULL,
    group_id        INT UNSIGNED NULL,
    word1           VARCHAR(30) NOT NULL,
    word2           VARCHAR(30) NOT NULL,
    word3           VARCHAR(30) NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_module (user_id, module_id),
    KEY idx_module_group (module_id, group_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------
-- La coda delle email (30/10): vedi 2026_10_30_coda_email.sql.
-- Una riga si cancella appena l'email parte; dopo `retry_until` resta
-- «non partita» e si vede nel pannello.
-- ---------------------------------------------------
CREATE TABLE email_queue (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    to_email        VARCHAR(255) NOT NULL,
    to_name         VARCHAR(255) NOT NULL DEFAULT '',
    subject         VARCHAR(500) NOT NULL,
    body            MEDIUMTEXT NOT NULL,
    reply_to        VARCHAR(255) NULL DEFAULT NULL,
    attachments     MEDIUMTEXT NULL DEFAULT NULL,
    dedupe_key      VARCHAR(190) NULL DEFAULT NULL,
    attempts        INT UNSIGNED NOT NULL DEFAULT 0,
    last_error      VARCHAR(500) NULL DEFAULT NULL,
    last_attempt_at DATETIME NULL DEFAULT NULL,
    retry_until     DATETIME NOT NULL,
    locked_until    DATETIME NULL DEFAULT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_email_queue_retry (retry_until),
    KEY idx_email_queue_dedupe (dedupe_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------
-- I pagamenti ricevuti da Stripe (2026_11_06_pagamenti_stripe.sql): una riga
-- per pagamento, con l'esito («iscritto» o «non_riuscito» con il motivo).
-- ---------------------------------------------------
CREATE TABLE payments (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    stripe_event_id   VARCHAR(255) NOT NULL,
    stripe_session_id VARCHAR(255) NOT NULL,
    livemode          TINYINT(1) NOT NULL DEFAULT 0,
    course_id         INT UNSIGNED NULL DEFAULT NULL,
    user_id           INT UNSIGNED NULL DEFAULT NULL,
    email             VARCHAR(255) NULL DEFAULT NULL,
    amount_total      INT NOT NULL DEFAULT 0,
    amount_subtotal   INT NOT NULL DEFAULT 0,
    currency          VARCHAR(10) NOT NULL DEFAULT '',
    esito             ENUM('iscritto','non_riuscito') NOT NULL,
    motivo            VARCHAR(255) NULL DEFAULT NULL,
    received_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payments_event (stripe_event_id),
    UNIQUE KEY uq_payments_session (stripe_session_id),
    KEY idx_payments_course (course_id, received_at),
    CONSTRAINT fk_payments_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL,
    CONSTRAINT fk_payments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
