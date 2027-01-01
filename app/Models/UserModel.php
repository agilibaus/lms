<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\PersonName;
use App\Core\StatoAccount;

/**
 * Accesso dati per la tabella `users`.
 */
class UserModel
{
    /**
     * Recupera un utente (anche non attivo) a partire dall'email,
     * includendo l'hash della password — usato solo dal layer Auth.
     */
    public static function findByEmail(string $email): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, email, password_hash, password_changed_at, full_name, role,
                    is_active, email_verified_at, deletion_requested_at
             FROM users WHERE email = :email LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        return $user ?: null;
    }

    /**
     * Recupera un utente per id, senza l'hash della password.
     */
    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, email, contact_email, first_name, last_name, name_display, full_name, role, is_active, email_verified_at,
                    bio, phone, city, avatar_path, created_at, last_seen_at, deletion_requested_at
             FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $user = $stmt->fetch();

        return $user ?: null;
    }

    /**
     * Dati del profilo compilati dall'utente stesso.
     */
    /**
     * `full_name` non si scrive: e' calcolato dal database da nome e cognome
     * (migrazione 2026_10_07_nome_cognome.sql).
     */
    public static function updateProfile(int $id, string $firstName, string $lastName, ?string $bio, ?string $phone, ?string $city): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET first_name = :first_name, last_name = :last_name,
                              bio = :bio, phone = :phone, city = :city WHERE id = :id'
        );
        $stmt->execute([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'bio' => $bio,
            'phone' => $phone,
            'city' => $city,
            'id' => $id,
        ]);
    }

    /**
     * Come lo studente compare agli altri studenti (07/10): `PersonName::FULL`,
     * `FIRST` o `INITIALS`.
     */
    public static function updateNameDisplay(int $id, string $scelta): void
    {
        Database::connection()->prepare('UPDATE users SET name_display = :d WHERE id = :id')
            ->execute(['d' => PersonName::display($scelta), 'id' => $id]);
    }

    /**
     * L'email che il tutor da' ai suoi studenti nel benvenuto dei corsi
     * (07/10), gia' controllata. Null: nessuna.
     */
    public static function updateContactEmail(int $id, ?string $email): void
    {
        Database::connection()->prepare('UPDATE users SET contact_email = :e WHERE id = :id')
            ->execute(['e' => $email, 'id' => $id]);
    }

    /**
     * @param string|null $path percorso relativo a /storage, null per togliere l'immagine
     */
    public static function updateAvatar(int $id, ?string $path): void
    {
        $stmt = Database::connection()->prepare('UPDATE users SET avatar_path = :path WHERE id = :id');
        $stmt->execute(['path' => $path, 'id' => $id]);
    }

    /**
     * Il «tutor di riferimento» di un utente, come lo mostra la colonna Tutor
     * dell'elenco utenti e lo scaricamento CSV/XLSX. Dipende dal ruolo
     * (deciso con Elena il 06/10):
     *
     *   - uno **studente** ha come riferimento i tutor dei gruppi di cui fa
     *     parte: e' il legame vero, dalla 0044 in poi;
     *   - un **assistente**, i tutor che affianca (`assistant_tutors`);
     *   - tutor e amministratori nessuno.
     *
     * Piu' tutor si elencano in ordine alfabetico, separati da virgola, e
     * ciascuno una volta sola: lo stesso tutor che segue due gruppi dello
     * studente non compare due volte.
     *
     * STORIA. Fino al 30/09 la colonna mostrava `users.supervising_tutor_id`,
     * il «tutor supervisore». La 0044 ha tolto il campo e la query era stata
     * riscritta sui soli assistenti, cosi' la colonna restava vuota proprio
     * sulle righe degli studenti, dove la si guarda.
     *
     * Frammento SQL, con `u` come alias dell'utente. Fra virgolette doppie
     * perche' contiene stringhe letterali (trappola di §5 del promemoria).
     */
    private const TUTOR_DI_RIFERIMENTO = "CASE u.role
            WHEN 'studente' THEN (
                SELECT GROUP_CONCAT(DISTINCT t.full_name ORDER BY t.full_name SEPARATOR ', ')
                FROM group_members gm
                INNER JOIN `groups` g ON g.id = gm.group_id
                INNER JOIN users t ON t.id = g.tutor_id
                WHERE gm.user_id = u.id
            )
            WHEN 'assistente' THEN (
                SELECT GROUP_CONCAT(DISTINCT t.full_name ORDER BY t.full_name SEPARATOR ', ')
                FROM assistant_tutors at
                INNER JOIN users t ON t.id = at.tutor_id
                WHERE at.assistant_id = u.id
            )
        END";

    /**
     * I gruppi di uno studente, per la colonna Gruppi dell'elenco utenti
     * (20/11, Alessandro): prima si vedevano solo entrando in «Modifica».
     *
     * Due frammenti, perche' la colonna si mostra in un modo e si ordina in
     * un altro:
     *   - `GRUPPI`, i nomi (con il codice, 26/12) in ordine alfabetico separati da virgola: il
     *     valore su cui si ordina la colonna Gruppi;
     *   - `GRUPPI_E_TUTOR`, le coppie gruppo e tutor di quel gruppo, nello
     *     stesso ordine: quello che si vede, una riga per gruppo con il suo
     *     tutor sulla stessa riga nella colonna Tutor (Alessandro, 20/11),
     *     e quello che esce nello scaricamento. Il tutor si ripete se segue
     *     due gruppi, e manca se il gruppo non ne ha. La colonna Tutor si
     *     ordina invece su `TUTOR_DI_RIFERIMENTO`, i tutor in ordine
     *     alfabetico e una volta sola: chi ha anche Anna Bruni sta sotto la
     *     «A», qualunque sia il gruppo di Anna Bruni.
     * Le coppie viaggiano in una stringa, con i separatori di unita' e di
     * record dell'ASCII (31 e 30, scritti `\x1F` e `\x1E` nella stringa PHP:
     * `SEPARATOR` vuole un testo, non `CHAR()`), che in un nome non ci sono:
     * `coppieGruppi()` le rimette in fila.
     *
     * Solo per gli studenti: lo staff non sta nei gruppi (0362), e per lui
     * la colonna dice «—» anche se ne restasse traccia.
     *
     * Frammenti SQL, con `u` come alias dell'utente, fra virgolette doppie
     * come quello sopra.
     */
    private const GRUPPI = "CASE u.role
            WHEN 'studente' THEN (
                SELECT GROUP_CONCAT(DISTINCT " . GroupModel::NOME_STAFF . " ORDER BY g.name, g.code SEPARATOR ', ')
                FROM group_members gm
                INNER JOIN `groups` g ON g.id = gm.group_id
                WHERE gm.user_id = u.id
            )
        END";

    private const GRUPPI_E_TUTOR = "CASE u.role
            WHEN 'studente' THEN (
                SELECT GROUP_CONCAT(
                           CONCAT(" . GroupModel::NOME_STAFF . ", '\x1F', COALESCE(t.full_name, ''), '\x1F', COALESCE(g.code, ''))
                           ORDER BY g.name, g.code, g.id SEPARATOR '\x1E'
                       )
                FROM group_members gm
                INNER JOIN `groups` g ON g.id = gm.group_id
                LEFT JOIN users t ON t.id = g.tutor_id
                WHERE gm.user_id = u.id
            )
        END";

    /**
     * Le coppie di `GRUPPI_E_TUTOR`, in ordine di gruppo. Un tutor vuoto e'
     * `null`: il gruppo non ne ha uno. `gruppo` e' il nome per lo staff;
     * `nome` e `codice` divisi per l'elenco, che li scrive uno sotto
     * l'altro (27/12).
     *
     * @return list<array{gruppo: string, tutor: ?string, nome: string, codice: string}>
     */
    public static function coppieGruppi(?string $valore): array
    {
        if ($valore === null || $valore === '') {
            return [];
        }

        $coppie = [];

        foreach (explode("\x1E", $valore) as $coppia) {
            [$gruppo, $tutor, $codice] = array_pad(explode("\x1F", $coppia, 3), 3, '');
            $coppie[] = [
                'gruppo' => $gruppo,
                'tutor' => $tutor === '' ? null : $tutor,
                'nome' => $codice === '' ? $gruppo : substr($gruppo, 0, -strlen(' · ' . $codice)),
                'codice' => $codice,
            ];
        }

        return $coppie;
    }

    /**
     * Elenco utenti, ordinato per nome (per pannello admin/gestione utenti),
     * con i gruppi e il tutor di riferimento di ciascuno, e lo stato
     * dell'account (`StatoAccount`, 04/12) con il suo posto per ordinare.
     */
    public static function all(): array
    {
        $righe = Database::connection()->query(
            'SELECT u.id, u.email, u.full_name, u.role, u.is_active, u.created_at,
                    u.email_verified_at, u.must_change_password, u.invite_pending,
                    ' . self::GRUPPI . ' AS gruppi,
                    ' . self::GRUPPI_E_TUTOR . ' AS gruppi_tutor,
                    ' . self::TUTOR_DI_RIFERIMENTO . ' AS tutor_riferimento
             FROM users u
             ORDER BY u.full_name, u.email'
        )->fetchAll();

        foreach ($righe as &$riga) {
            $riga['stato'] = StatoAccount::di($riga);
            $riga['stato_ordine'] = StatoAccount::ordine($riga['stato']);
        }
        unset($riga);

        return $righe;
    }

    /**
     * Elenco completo per l'export, ordinato per nome: i dati della
     * registrazione e quelli che l'utente ha aggiunto al profilo.
     *
     * La bio resta fuori di proposito (deciso il 30/09): e' testo libero
     * lungo e renderebbe il foglio scomodo da leggere. Dell'immagine si porta
     * solo se c'e', non il percorso, che fuori da Pistacchio non serve.
     */
    public static function allForExport(): array
    {
        return Database::connection()->query(
            'SELECT u.id, u.full_name, u.email, u.role, u.is_active, u.email_verified_at,
                    u.must_change_password, u.invite_pending, u.phone, u.city, u.avatar_path, u.created_at, u.updated_at,
                    ' . self::GRUPPI_E_TUTOR . ' AS gruppi_tutor,
                    ' . self::TUTOR_DI_RIFERIMENTO . ' AS tutor_riferimento
             FROM users u
             ORDER BY u.full_name, u.email'
        )->fetchAll();
    }

    /**
     * Utenti di uno o piu' ruoli (es. elenco tutor per la tendina, studenti da iscrivere).
     *
     * @param string[] $roles
     */
    public static function byRoles(array $roles): array
    {
        if ($roles === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($roles), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT id, email, full_name, role, is_active
             FROM users WHERE role IN (' . $placeholders . ') ORDER BY full_name, email'
        );
        $stmt->execute(array_values($roles));

        return $stmt->fetchAll();
    }

    /**
     * Tutor che un assistente affianca: possono essere piu' d'uno.
     *
     * @return int[]
     */
    public static function tutorIdsForAssistant(int $assistantId): array
    {
        // Una volta per richiesta: i permessi lo chiedono per ogni riga di
        // un elenco. setAssistantTutors(), update() e delete() svuotano.
        if (!isset(self::$tutorDiAssistente[$assistantId])) {
            $stmt = Database::connection()->prepare(
                'SELECT at.tutor_id
                 FROM assistant_tutors at
                 INNER JOIN users t ON t.id = at.tutor_id AND t.role = \'tutor\'
                 WHERE at.assistant_id = :id
                 ORDER BY at.tutor_id'
            );
            $stmt->execute(['id' => $assistantId]);
            self::$tutorDiAssistente[$assistantId] = array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
        }

        return self::$tutorDiAssistente[$assistantId];
    }

    /** @var array<int, int[]> */
    private static array $tutorDiAssistente = [];

    /**
     * Riscrive i tutor di un assistente. Chi non e' assistente non ne ha: se
     * l'utente cambia ruolo, i legami vecchi spariscono invece di restare
     * appesi a un utente che non affianca piu' nessuno.
     *
     * @param int[] $tutorIds
     */
    public static function setAssistantTutors(int $userId, string $role, array $tutorIds): void
    {
        self::$tutorDiAssistente = [];
        $db = Database::connection();
        $db->prepare('DELETE FROM assistant_tutors WHERE assistant_id = :id')->execute(['id' => $userId]);

        if ($role !== 'assistente') {
            return;
        }

        $insert = $db->prepare(
            'INSERT IGNORE INTO assistant_tutors (assistant_id, tutor_id)
             SELECT :assistant, id FROM users WHERE id = :tutor AND role = \'tutor\''
        );

        foreach (array_unique(array_map('intval', $tutorIds)) as $tutorId) {
            $insert->execute(['assistant' => $userId, 'tutor' => $tutorId]);
        }
    }

    public static function emailExists(string $email, ?int $exceptId = null): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM users WHERE email = :email AND (:except_id IS NULL OR id <> :except_id2) LIMIT 1'
        );
        $stmt->execute([
            'email' => $email,
            'except_id' => $exceptId,
            'except_id2' => $exceptId ?? 0,
        ]);

        return (bool) $stmt->fetchColumn();
    }

    public static function update(
        int $id,
        string $email,
        string $firstName,
        string $lastName,
        string $role,
        bool $isActive
    ): void {
        self::$tutorDiAssistente = [];
        // I tutor di un assistente non stanno piu' qui: vedi setAssistantTutors().
        $stmt = Database::connection()->prepare(
            'UPDATE users
             SET email = :email, first_name = :first_name, last_name = :last_name,
                 role = :role, is_active = :is_active
             WHERE id = :id'
        );
        $stmt->execute([
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'role' => $role,
            'is_active' => $isActive ? 1 : 0,
            'id' => $id,
        ]);
    }

    /**
     * Impronta della password, per confrontarla con quella digitata.
     *
     * Sta in un metodo suo e non fra i campi di `find()`: l'impronta serve in
     * un punto solo, e tenerla fuori dalla riga che gira per controller e
     * viste evita che finisca stampata da qualche parte per distrazione.
     */
    public static function passwordHash(int $id): ?string
    {
        $stmt = Database::connection()->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $hash = $stmt->fetchColumn();

        return is_string($hash) ? $hash : null;
    }

    /**
     * Cambia la password e segna l'istante del cambio.
     *
     * `password_changed_at` e' quello che fa cadere le altre sessioni: la
     * sessione ne tiene una copia presa all'accesso, e al primo confronto che
     * non torna viene chiusa. L'istante lo calcola MySQL con `NOW()` e non
     * PHP, perche' server e database possono stare su fusi diversi
     * (pistacchio-lms.md Sezione 5).
     *
     * @param bool $mustChange vero per una password generata da un admin:
     *                         l'utente dovra' sceglierne una sua al primo accesso.
     *
     * **Toglie l'utente dalla coda degli inviti** (07/10). Da qui passano il
     * cambio dal profilo, il cambio obbligato, il recupero via email e la
     * password temporanea dal pannello: in tutti i casi l'utente ha una
     * password che conosce, e il comando degli inviti, al giro dopo, la
     * sovrascriverebbe con una che non conosce nessuno.
     */
    public static function updatePassword(int $id, string $password, bool $mustChange = false): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users
                SET password_hash = :password_hash,
                    password_changed_at = NOW(),
                    must_change_password = :must_change,
                    invite_pending = 0
              WHERE id = :id'
        );
        $stmt->execute([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'must_change' => $mustChange ? 1 : 0,
            'id' => $id,
        ]);
    }

    /**
     * Le due sole colonne che servono a ogni richiesta per decidere se la
     * sessione e' ancora buona e se l'utente deve cambiare la password.
     *
     * Query minima di proposito: gira su ogni pagina di chi e' collegato.
     *
     * @return array{password_changed_at: ?string, must_change_password: int}|null
     */
    /**
     * Il segno dell'ultimo accesso dello studente (09/12): un nuovo accesso
     * chiude quello gia' aperto (`Auth::guardSession()`).
     */
    public static function nuovoSegnoSessione(int $id): string
    {
        $segno = bin2hex(random_bytes(16));
        Database::connection()
            ->prepare('UPDATE users SET session_token = :t WHERE id = :id')
            ->execute(['t' => $segno, 'id' => $id]);

        return $segno;
    }

    /**
     * Lo stato che la sessione controlla a ogni richiesta (`Auth::guardSession()`).
     *
     * @return array{password_changed_at: ?string, must_change_password: int, welcome_seen_at: ?string, name_display: ?string,
     *     is_active: int, role: string, deletion_requested_at: ?string, session_token: ?string}|null
     */
    public static function passwordState(int $id): ?array
    {
        // `welcome_seen_at` viaggia con le altre due: `guardSession()` le
        // chiede tutte nello stesso momento, e una colonna in piu' in una
        // query che c'e' gia' costa zero, mentre una seconda query sarebbe
        // una query per richiesta per ogni persona collegata (§7.2: il
        // vincolo vero sono i 20 processi PHP, non il database).
        // Anche `is_active` e `role` (13/10): `guardSession()` chiude la
        // sessione di chi e' stato disattivato e aggiorna il ruolo di chi e'
        // stato cambiato, senza aspettare che esca da solo.
        $stmt = Database::connection()->prepare(
            'SELECT password_changed_at, must_change_password, welcome_seen_at, name_display,
                    is_active, role, deletion_requested_at, session_token
               FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $stato = $stmt->fetch();

        return $stato ?: null;
    }

    /**
     * Segna il video di benvenuto come visto, adesso.
     *
     * `NOW()` del database e non `date()` di PHP: le due macchine possono
     * stare su fusi diversi, ed e' la trappola di §5 gia' pagata una volta
     * con i tempi di fruizione. Qui sbagliare costerebbe poco, ma la regola
     * vale per ogni data che finisce in tabella, non solo per quelle che si
     * confrontano.
     *
     * Scrive solo se la casella e' ancora vuota: chi riguarda il video non
     * sposta in avanti la data del proprio primo accesso.
     */
    public static function markWelcomeSeen(int $id): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET welcome_seen_at = NOW()
              WHERE id = :id AND welcome_seen_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
    }

    /**
     * Se con l'utente se ne vanno iscrizioni, progressi, tentativi o
     * attestati: di solito e' uno studente, ma li ha anche chi lo e' stato.
     */
    public static function haUnPercorso(int $id): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT EXISTS (SELECT 1 FROM enrollments WHERE user_id = :a)
                 OR EXISTS (SELECT 1 FROM certificates WHERE user_id = :b)
                 OR EXISTS (SELECT 1 FROM quiz_attempts WHERE user_id = :c)
                 OR EXISTS (SELECT 1 FROM lesson_progress WHERE user_id = :d)'
        );
        $stmt->execute(['a' => $id, 'b' => $id, 'c' => $id, 'd' => $id]);

        return (int) $stmt->fetchColumn() === 1;
    }

    /**
     * Gli assistenti che senza questo tutor non ne affiancano piu' nessuno
     * (01/01/2027), contando come gia' usciti tutti gli `$eliminati`.
     *
     * @param list<int> $eliminati
     * @return list<string> i nomi
     */
    public static function assistentiSoloDi(int $tutorId, array $eliminati): array
    {
        $fuori = implode(',', array_map('intval', [$tutorId, ...$eliminati]));
        $stmt = Database::connection()->prepare(
            "SELECT a.full_name
               FROM assistant_tutors x
              INNER JOIN users a ON a.id = x.assistant_id AND a.role = 'assistente'
              WHERE x.tutor_id = :id AND a.id NOT IN ({$fuori})
                AND NOT EXISTS (
                    SELECT 1 FROM assistant_tutors y
                     INNER JOIN users t ON t.id = y.tutor_id AND t.role = 'tutor'
                     WHERE y.assistant_id = a.id AND y.tutor_id NOT IN ({$fuori}))
              ORDER BY a.full_name"
        );
        $stmt->execute(['id' => $tutorId]);

        return array_map('strval', array_column($stmt->fetchAll(), 'full_name'));
    }

    public static function delete(int $id): void
    {
        self::$tutorDiAssistente = [];
        $stmt = Database::connection()->prepare('DELETE FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * L'amministratore attivo diverso da `$exceptId`, o null (30/10,
     * Alessandro: l'admin e' uno solo). Serve a rifiutare un secondo admin.
     *
     * @return array{id: int, full_name: string, email: string}|null
     */
    public static function altroAdminAttivo(?int $exceptId = null): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, full_name, email FROM users
             WHERE role = \'admin\' AND is_active = 1 AND (:except_id IS NULL OR id <> :except_id2)
             ORDER BY id LIMIT 1'
        );
        $stmt->execute(['except_id' => $exceptId, 'except_id2' => $exceptId ?? 0]);
        $riga = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $riga === false ? null : ['id' => (int) $riga['id'], 'full_name' => (string) $riga['full_name'], 'email' => (string) $riga['email']];
    }

    /**
     * Numero di amministratori attivi: serve a impedire di rimuovere l'ultimo admin.
     */
    public static function countActiveAdmins(?int $exceptId = null): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM users
             WHERE role = \'admin\' AND is_active = 1 AND (:except_id IS NULL OR id <> :except_id2)'
        );
        $stmt->execute(['except_id' => $exceptId, 'except_id2' => $exceptId ?? 0]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Numero di corsi creati dall'utente: `courses.created_by` e' ON DELETE RESTRICT,
     * quindi un autore di corsi non puo' essere eliminato.
     */
    /**
     * Gli incontri dal vivo creati da questo utente: come per i corsi, il
     * database non lascia eliminare chi ne ha creati (`created_by` RESTRICT).
     */
    public static function countLiveSessionsCreated(int $id): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM live_sessions WHERE created_by = :id');
        $stmt->execute(['id' => $id]);

        return (int) $stmt->fetchColumn();
    }

    public static function countCoursesCreated(int $id): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM courses WHERE created_by = :id');
        $stmt->execute(['id' => $id]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Crea un nuovo utente con password hashata (bcrypt via password_hash).
     */
    /**
     * @param bool $mustChangePassword vero per una password generata da un
     *                                 admin: l'utente dovra' sceglierne una
     *                                 sua al primo accesso.
     */
    /**
     * Una registrazione ripetuta per un indirizzo mai confermato (29/10,
     * revisione del codice): nome, cognome e password diventano quelli
     * dell'ultima registrazione. Prima restavano quelli della prima, e chi si
     * registrava per primo con l'indirizzo di un altro si teneva l'account
     * quando il vero titolare, registrandosi a sua volta, lo confermava.
     * Non tocca mai un account gia' confermato.
     */
    public static function riprendiRegistrazione(int $id, string $firstName, string $lastName, string $password): void
    {
        Database::connection()->prepare(
            'UPDATE users
                SET first_name = :first_name, last_name = :last_name,
                    password_hash = :password_hash, password_changed_at = NOW()
              WHERE id = :id AND email_verified_at IS NULL'
        )->execute([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'id' => $id,
        ]);
    }

    /**
     * Telefono e citta' dalla scheda dell'utente (10/12, Alessandro): li
     * scrive anche lo staff, non solo la persona dal suo profilo. Vuoti =
     * NULL, come dal profilo.
     */
    public static function setContatti(int $id, ?string $phone, ?string $city): void
    {
        Database::connection()
            ->prepare('UPDATE users SET phone = :phone, city = :city WHERE id = :id')
            ->execute(['phone' => $phone, 'city' => $city, 'id' => $id]);
    }

    public static function create(
        string $email,
        string $password,
        string $firstName,
        string $lastName,
        string $role = 'studente',
        bool $isActive = true,
        bool $emailVerified = true,
        bool $mustChangePassword = false
    ): int {
        $stmt = Database::connection()->prepare(
            'INSERT INTO users (email, password_hash, password_changed_at, must_change_password,
                                first_name, last_name, role, is_active, email_verified_at)
             VALUES (:email, :password_hash, NOW(), :must_change,
                     :first_name, :last_name, :role, :is_active,
                     CASE WHEN :email_verified = 1 THEN NOW() ELSE NULL END)'
        );
        $stmt->execute([
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'must_change' => $mustChangePassword ? 1 : 0,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'role' => $role,
            'is_active' => $isActive ? 1 : 0,
            // Un account creato dallo staff ha un indirizzo gia' noto: chiedere
            // una conferma avrebbe senso solo per chi si registra da solo.
            'email_verified' => $emailVerified ? 1 : 0,
        ]);

        return (int) Database::connection()->lastInsertId();
    }

    /**
     * Crea un account da una riga di importazione.
     *
     * NESSUNA PASSWORD VIENE SCELTA QUI, e non e' una dimenticanza. Gli
     * inviti partono a scaglioni, quindi fra la creazione e l'email possono
     * passare delle ore: una password generata adesso andrebbe conservata
     * in chiaro per poterla poi scrivere nel messaggio, ed e' esattamente
     * la cosa che non si fa. L'account nasce con un'impronta di byte
     * casuali — che non corrisponde a nessuna password scrivibile, quindi
     * nessuno ci entra — e la password vera la genera `bin/invita-utenti`
     * nel momento in cui compone l'email.
     *
     * `must_change_password` a 1 da subito: chiunque entri con quella
     * password dovra' sceglierne una sua, come per ogni account creato
     * dallo staff.
     */
    public static function createPendingInvite(string $email, string $firstName, string $lastName): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO users (email, password_hash, password_changed_at, must_change_password,
                                first_name, last_name, role, is_active, email_verified_at, invite_pending)
             VALUES (:email, :hash, NOW(), 1, :first_name, :last_name, "studente", 1, NOW(), 1)'
        );
        $stmt->execute([
            'email' => $email,
            'hash' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);

        return (int) Database::connection()->lastInsertId();
    }

    /**
     * Chi esiste gia', per l'importazione (10/12): ruolo, telefono, citta' e
     * richiesta di cancellazione, per email minuscola. Una query sola con un
     * `IN`, non una per riga.
     *
     * @param list<string> $emails
     * @return array<string, array{id: int, role: string, phone: ?string, city: ?string, deletion_requested_at: ?string}>
     */
    public static function perImportazione(array $emails): array
    {
        $emails = array_values(array_unique(array_filter($emails)));

        if ($emails === []) {
            return [];
        }

        $segnaposto = implode(',', array_fill(0, count($emails), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT id, email, role, phone, city, deletion_requested_at FROM users WHERE email IN (' . $segnaposto . ')'
        );
        $stmt->execute($emails);
        $esistenti = [];

        foreach ($stmt->fetchAll() as $r) {
            $esistenti[mb_strtolower((string) $r['email'])] = [
                'id' => (int) $r['id'],
                'role' => (string) $r['role'],
                'phone' => $r['phone'] === null ? null : (string) $r['phone'],
                'city' => $r['city'] === null ? null : (string) $r['city'],
                'deletion_requested_at' => $r['deletion_requested_at'] === null ? null : (string) $r['deletion_requested_at'],
            ];
        }

        return $esistenti;
    }

    /**
     * Aggiunge telefono e citta' **solo dove mancano** (10/12): un valore
     * gia' presente non si sovrascrive mai, nemmeno se nel frattempo e'
     * stato scritto da qualcuno. Solo studenti senza richiesta di
     * cancellazione. Restituisce se e' cambiato qualcosa.
     */
    public static function aggiungiContatti(int $id, ?string $phone, ?string $city): bool
    {
        $stmt = Database::connection()->prepare(
            "UPDATE users
                SET phone = CASE WHEN phone IS NULL OR TRIM(phone) = '' THEN COALESCE(:phone, phone) ELSE phone END,
                    city = CASE WHEN city IS NULL OR TRIM(city) = '' THEN COALESCE(:city, city) ELSE city END
              WHERE id = :id AND role = 'studente' AND deletion_requested_at IS NULL"
        );
        $stmt->execute(['phone' => $phone, 'city' => $city, 'id' => $id]);

        return $stmt->rowCount() > 0;
    }

    /** Quanti inviti devono ancora partire. */
    public static function countPendingInvites(): int
    {
        return (int) Database::connection()
            ->query('SELECT COUNT(*) FROM users WHERE invite_pending = 1')
            ->fetchColumn();
    }

    /**
     * Il prossimo scaglione di inviti, dai piu' vecchi.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function pendingInvites(int $quanti): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, email, full_name, role FROM users
              WHERE invite_pending = 1
              ORDER BY id
              LIMIT ' . max(1, $quanti)
        );
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Scrive la password appena generata per un invito, **solo se l'utente
     * e' ancora in coda**, e dice se l'ha scritta.
     *
     * Separata dalla riga che toglie l'utente dalla coda, e l'ordine conta:
     * prima si scrive l'impronta, poi si manda, e **solo se l'invio
     * riesce** si toglie dalla coda. Se la posta fallisce, quell'utente
     * resta in coda e al giro dopo riceve una password nuova: quella di
     * adesso non l'ha mai saputa nessuno, quindi riscriverla non toglie
     * niente a nessuno. Il verso opposto — togliere dalla coda e poi
     * mandare — lascerebbe l'account con una password che non conosce
     * nemmeno il suo proprietario, e nessuno se ne accorgerebbe.
     *
     * **Il ragionamento qui sopra valeva solo a una condizione**, che fino al
     * 07/10 nessuno garantiva: che chi e' in coda non conosca nessuna
     * password. Non era vero se la posta riporta un errore ma consegna lo
     * stesso, o se l'utente ottiene una password per un'altra strada mentre
     * e' in coda (password temporanea dal pannello, recupero via email). Il
     * giro dopo sovrascriveva la password che l'utente stava usando, e con
     * una posta instabile lo rifaceva ogni quarto d'ora. Ora la condizione la
     * garantiscono tre cose: chi fa accesso esce dalla coda
     * (`leaveInviteQueue()`), chi ottiene una password per un'altra strada
     * pure (`updatePassword()`), e questa scrittura non tocca chi non e' piu'
     * in coda.
     */
    public static function setInvitePassword(int $id, string $password): bool
    {
        // `AND invite_pending = 1`: se nel frattempo l'utente e' uscito dalla
        // coda — ha fatto accesso, o ha ottenuto una password per un'altra
        // strada mentre il comando girava — la sua password non si tocca, e
        // il chiamante non manda niente. La condizione sta nella scrittura e
        // non in una lettura fatta prima: e' la scrittura a decidere.
        $stmt = Database::connection()->prepare(
            'UPDATE users
                SET password_hash = :hash, password_changed_at = NOW(), must_change_password = 1
              WHERE id = :id AND invite_pending = 1'
        );
        $stmt->execute(['hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $id]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Fuori dalla coda degli inviti chi ha appena fatto accesso: ha una
     * password che funziona, e un invito gli manderebbe una password nuova
     * togliendogli quella che sta usando.
     */
    public static function leaveInviteQueue(int $id): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET invite_pending = 0 WHERE id = :id AND invite_pending = 1'
        );
        $stmt->execute(['id' => $id]);
    }

    /** L'invito e' partito: fuori dalla coda. */
    public static function markInviteSent(int $id): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET invite_pending = 0 WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
    }

    public static function markEmailVerified(int $id): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET email_verified_at = NOW() WHERE id = :id AND email_verified_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
    }

    /**
     * Chi avvisare di una richiesta di iscrizione a un corso: chi puo'
     * davvero approvarla o rifiutarla. Dal 26/10 sono solo gli admin attivi:
     * dalla 0281 le richieste le decide l'amministrazione, e un tutor che
     * riceveva l'avviso non poteva piu' fare niente. Fino al 26/10 la regola
     * leggeva anche la tabella `role_permissions`, che non si usa piu'.
     *
     * @return list<array{id: int, email: string, full_name: string, first_name: string}>
     */
    /**
     * Gli amministratori attivi (uno solo, dalla 0305): chi riceve l'avviso
     * di un corso inviato dal supervisore (14/11).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function amministratoriAttivi(): array
    {
        return Database::connection()->query(
            "SELECT id, email, full_name, first_name FROM users
             WHERE is_active = 1 AND role = 'admin' ORDER BY full_name, email"
        )->fetchAll();
    }

    public static function decisoriRichiesta(int $courseId): array
    {
        return Database::connection()->query(
            "SELECT u.id, u.email, u.full_name, u.first_name
             FROM users u
             WHERE u.is_active = 1 AND u.role = 'admin'
             ORDER BY u.full_name, u.email"
        )->fetchAll();
    }
}
