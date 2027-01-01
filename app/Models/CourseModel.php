<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\CorsiAPagamento;
use App\Core\Database;
use App\Core\TestoBreve;

/**
 * Accesso dati per la tabella `courses` (e relative iscrizioni).
 */
class CourseModel
{
    /**
     * Tutti i corsi, pubblicati e in bozza — per lo staff (admin/tutor/assistente).
     */
    public static function allForStaff(): array
    {
        return Database::connection()->query(
            'SELECT id, title, slug, description, cover_image, cover_alt, is_published, presso, enrollment_mode, position, incontri_contano
             FROM courses ORDER BY position, id'
        )->fetchAll();
    }

    /**
     * Corsi a cui uno studente è iscritto, con percentuale di progresso.
     */
    public static function enrolledForUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.id, c.title, c.slug, c.description, c.cover_image, c.cover_alt, e.progress_pct
             FROM courses c
             INNER JOIN enrollments e ON e.course_id = c.id
             WHERE e.user_id = :user_id
             ORDER BY e.enrolled_at DESC'
        );
        $stmt->execute(['user_id' => $userId]);

        return $stmt->fetchAll();
    }

    /**
     * Gli id dei corsi in bozza: quelli su cui lavora il supervisore (30/10).
     *
     * @return int[]
     */
    public static function idsInBozza(): array
    {
        return array_map('intval', Database::connection()
            ->query('SELECT id FROM courses WHERE is_published = 0 ORDER BY id')
            ->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Ogni corso si legge una volta per richiesta: la stessa pagina lo
     * chiede da più punti (permessi, intestazione, ritorni). Le scritture
     * qui sotto, e quella di TreParoleModel, svuotano la memoria.
     *
     * @var array<int, ?array>
     */
    private static array $letti = [];

    public static function find(int $id): ?array
    {
        if (!array_key_exists($id, self::$letti)) {
            $stmt = Database::connection()->prepare('SELECT * FROM courses WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $id]);
            self::$letti[$id] = $stmt->fetch() ?: null;
        }

        return self::$letti[$id];
    }

    /** Dopo una scrittura su `courses`: find() torna a leggere dal database. */
    public static function dimentica(): void
    {
        self::$letti = [];
    }

    // -----------------------------------------------------------------
    // Scrittura (pannello di amministrazione)
    // -----------------------------------------------------------------

    public static function create(
        string $title,
        string $slug,
        ?string $description,
        bool $isPublished,
        int $createdBy,
        string $enrollmentMode = 'closed',
        ?string $objective = null,
        string $presso = 'amministratore'
    ): int {
        $db = Database::connection();

        $stmt = $db->prepare(
            'INSERT INTO courses (title, slug, objective, description, is_published, presso, enrollment_mode, created_by)
             VALUES (:title, :slug, :objective, :description, :is_published, :presso, :enrollment_mode, :created_by)'
        );
        $stmt->execute([
            'title' => $title,
            'slug' => $slug,
            'objective' => $objective,
            'description' => $description,
            'is_published' => $isPublished ? 1 : 0,
            // Presso chi nasce la bozza (14/11): presso il supervisore quella
            // che crea lui, presso l'Amministratore tutte le altre.
            'presso' => $presso === 'supervisore' ? 'supervisore' : 'amministratore',
            'enrollment_mode' => $enrollmentMode,
            'created_by' => $createdBy,
        ]);

        return (int) $db->lastInsertId();
    }

    /**
     * Il passaggio della bozza all'Amministratore (14/11): 'invio' del
     * supervisore o 'ripresa' dell'Amministratore. Uno solo, e solo da una
     * bozza presso il supervisore: la condizione sta nella query, cosi' due
     * richieste insieme non lo fanno due volte. Torna se e' avvenuto.
     */
    public static function passaAllAmministratore(int $id, string $come): bool
    {
        self::dimentica();
        $stmt = Database::connection()->prepare(
            "UPDATE courses SET presso = 'amministratore', passato_il = NOW(), passaggio = :come
             WHERE id = :id AND is_published = 0 AND presso = 'supervisore'"
        );
        $stmt->execute(['id' => $id, 'come' => $come === 'ripresa' ? 'ripresa' : 'invio']);

        return $stmt->rowCount() === 1;
    }

    /**
     * Prezzo, link di pagamento e suo identificativo di un corso a pagamento
     * (06/11, `CorsiAPagamento`). Si scrivono solo con «A pagamento» scelto:
     * cambiando modalita' restano dove sono, e tornano se il corso torna a
     * pagamento.
     */
    public static function impostaPagamento(int $id, int $prezzoCentesimi, string $link, string $identificativo): void
    {
        self::dimentica();
        Database::connection()->prepare(
            'UPDATE courses
             SET price_cents = :prezzo, payment_link_url = :link, payment_link_id = :plink
             WHERE id = :id'
        )->execute([
            'prezzo' => $prezzoCentesimi,
            'link' => $link,
            'plink' => $identificativo,
            'id' => $id,
        ]);
    }

    /**
     * Il titolo dell'altro corso a pagamento che usa gia' questo
     * identificativo di link, o null: dall'identificativo l'avviso di Stripe
     * riconosce il corso, e due corsi con lo stesso sarebbero indistinguibili.
     */
    public static function altroConIdentificativo(string $identificativo, int $tranne): ?string
    {
        $stmt = Database::connection()->prepare(
            "SELECT title FROM courses
             WHERE payment_link_id = :plink AND enrollment_mode = 'paid' AND id <> :id
             ORDER BY id LIMIT 1"
        );
        $stmt->execute(['plink' => $identificativo, 'id' => $tranne]);
        $titolo = $stmt->fetchColumn();

        return $titolo === false ? null : (string) $titolo;
    }

    /**
     * Il corso a pagamento con questo identificativo di link (06/11): da qui
     * l'avviso di Stripe riconosce il corso pagato.
     *
     * @return array<string, mixed>|null
     */
    public static function perIdentificativo(string $identificativo): ?array
    {
        if ($identificativo === '') {
            return null;
        }

        $stmt = Database::connection()->prepare(
            "SELECT * FROM courses WHERE payment_link_id = :plink AND enrollment_mode = 'paid' ORDER BY id LIMIT 1"
        );
        $stmt->execute(['plink' => $identificativo]);
        $corso = $stmt->fetch();

        return $corso ?: null;
    }

    /** Se c'e' almeno un corso a pagamento (la riga sotto «Assegna corso»). */
    public static function esisteUnoAPagamento(): bool
    {
        return (bool) Database::connection()->query(
            "SELECT EXISTS (SELECT 1 FROM courses WHERE enrollment_mode = 'paid')"
        )->fetchColumn();
    }

    public static function update(
        int $id,
        string $title,
        string $slug,
        ?string $description,
        bool $isPublished,
        string $enrollmentMode = 'closed',
        ?string $objective = null
    ): void {
        self::dimentica();
        $stmt = Database::connection()->prepare(
            'UPDATE courses
             SET title = :title, slug = :slug, objective = :objective, description = :description,
                 is_published = :is_published, enrollment_mode = :enrollment_mode
             WHERE id = :id'
        );
        $stmt->execute([
            'title' => $title,
            'slug' => $slug,
            'objective' => $objective,
            'description' => $description,
            'is_published' => $isPublished ? 1 : 0,
            'enrollment_mode' => $enrollmentMode,
            'id' => $id,
        ]);
    }

    /**
     * Quando il corso e' completato (25/12, Alessandro): 'lezioni' o
     * 'questionari' (`EnrollmentModel::requisiti`). Si sceglie finche' il
     * corso non ha iscritti: la condizione sta nella query, cosi' uno
     * studente che si iscrive nello stesso momento non si vede cambiare la
     * regola.
     */
    public static function impostaCompletatoCon(int $id, string $regola): void
    {
        self::dimentica();
        Database::connection()->prepare(
            'UPDATE courses SET completato_con = :regola
             WHERE id = :id AND NOT EXISTS (SELECT 1 FROM enrollments e WHERE e.course_id = :corso)'
        )->execute(['regola' => $regola === 'lezioni' ? 'lezioni' : 'questionari', 'id' => $id, 'corso' => $id]);
    }

    /**
     * Se per completare il corso serve la presenza agli incontri dal vivo
     * (27/12, Alessandro): `IncontriCorsoModel`. Come sopra, finche' non ha
     * iscritti.
     */
    public static function impostaIncontriContano(int $id, bool $contano): void
    {
        self::dimentica();
        Database::connection()->prepare(
            'UPDATE courses SET incontri_contano = :contano
             WHERE id = :id AND NOT EXISTS (SELECT 1 FROM enrollments e WHERE e.course_id = :corso)'
        )->execute(['contano' => (int) $contano, 'id' => $id, 'corso' => $id]);
    }

    /**
     * Se alla fine del corso si rilascia l'attestato (31/12, Alessandro). Si
     * cambia sempre, anche con gli iscritti: gli attestati gia' rilasciati
     * restano, e chi ha finito quando non c'era lo riceve se si riattiva.
     */
    public static function impostaRilasciaAttestato(int $id, bool $rilascia): void
    {
        self::dimentica();
        Database::connection()->prepare('UPDATE courses SET rilascia_attestato = :rilascia WHERE id = :id')
            ->execute(['rilascia' => (int) $rilascia, 'id' => $id]);
    }

    /** Vero se il corso rilascia l'attestato. */
    public static function rilasciaAttestato(int $id): bool
    {
        return (int) (self::find($id)['rilascia_attestato'] ?? 1) === 1;
    }

    /**
     * Registra una visita dello studente alla pagina di un corso con un
     * obiettivo e restituisce quante sono, compresa questa (11/10). Una
     * scrittura e una lettura; il conto lo fa il database.
     */
    public static function registraVisitaObiettivo(int $userId, int $courseId): int
    {
        $db = Database::connection();
        $db->prepare(
            'INSERT INTO course_objective_views (user_id, course_id, visits) VALUES (:u, :c, 1)
             ON DUPLICATE KEY UPDATE visits = visits + 1'
        )->execute(['u' => $userId, 'c' => $courseId]);

        $stmt = $db->prepare('SELECT visits FROM course_objective_views WHERE user_id = :u AND course_id = :c');
        $stmt->execute(['u' => $userId, 'c' => $courseId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Copertina e testo alternativo. Separati da update() perche' il form dei
     * dati del corso non porta l'immagine: se passassero di li', salvare il
     * titolo cancellerebbe la copertina.
     */
    public static function updateCover(int $id, ?string $coverImage, ?string $coverAlt): void
    {
        self::dimentica();
        $stmt = Database::connection()->prepare(
            'UPDATE courses SET cover_image = :cover_image, cover_alt = :cover_alt WHERE id = :id'
        );
        $stmt->execute([
            'cover_image' => $coverImage,
            'cover_alt' => $coverAlt,
            'id' => $id,
        ]);
    }

    /**
     * Catalogo: corsi pubblicati ad iscrizione aperta o su richiesta, esclusi
     * quelli a cui l'utente e' gia' iscritto, con lo stato dell'eventuale
     * richiesta gia' inviata.
     */
    public static function catalogForUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT c.id, c.title, c.description, c.cover_image, c.cover_alt, c.enrollment_mode,
                    c.price_cents, c.payment_link_url,
                    r.status AS request_status,
                    (SELECT COUNT(*) FROM lessons l
                       INNER JOIN modules m ON m.id = l.module_id
                      WHERE m.course_id = c.id) AS lesson_count
             FROM courses c
             LEFT JOIN enrollment_requests r ON r.course_id = c.id AND r.user_id = :user_id_request
             WHERE c.is_published = 1
               AND (c.enrollment_mode IN ('open','request')"
            // I corsi a pagamento (06/11) solo a pagamenti accesi, e con il
            // link: senza, non c'e' niente da comprare.
            . (CorsiAPagamento::attivi() ? " OR (c.enrollment_mode = 'paid' AND c.payment_link_url IS NOT NULL AND c.price_cents IS NOT NULL)" : '') . ")
               AND NOT EXISTS (
                   SELECT 1 FROM enrollments e
                   WHERE e.course_id = c.id AND e.user_id = :user_id_enrolled
               )
             ORDER BY c.position, c.id"
        );
        $stmt->execute(['user_id_request' => $userId, 'user_id_enrolled' => $userId]);

        return $stmt->fetchAll();
    }

    public static function delete(int $id): void
    {
        self::dimentica();
        // Moduli, lezioni e iscrizioni seguono via FK ON DELETE CASCADE. Gli
        // attestati restano, con il loro titolo (ON DELETE SET NULL, 01/01/2027).
        $stmt = Database::connection()->prepare('DELETE FROM courses WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * Genera uno slug univoco a partire dal titolo (o da uno slug proposto).
     */
    public static function uniqueSlug(string $source, ?int $exceptId = null): string
    {
        $base = strtolower(trim($source));
        $base = preg_replace('/[^a-z0-9]+/u', '-', $base) ?? '';
        $base = trim($base, '-') ?: 'corso';

        $slug = $base;
        $suffix = 2;

        while (self::slugTaken($slug, $exceptId)) {
            $slug = $base . '-' . $suffix++;
        }

        return $slug;
    }

    private static function slugTaken(string $slug, ?int $exceptId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM courses WHERE slug = :slug AND (:except_id IS NULL OR id <> :except_id2) LIMIT 1'
        );
        $stmt->execute(['slug' => $slug, 'except_id' => $exceptId, 'except_id2' => $exceptId ?? 0]);

        return (bool) $stmt->fetchColumn();
    }
    /**
     * Sposta il corso di un posto nell'ordine, scambiando la posizione con il
     * vicino. Stesso meccanismo di moduli, lezioni e materiali.
     */
    public static function move(int $id, string $direction): void
    {
        self::dimentica();
        $course = self::find($id);

        if ($course === null) {
            return;
        }

        $db = Database::connection();
        $comparison = $direction === 'up' ? '<' : '>';
        $order = $direction === 'up' ? 'DESC' : 'ASC';

        $stmt = $db->prepare(
            'SELECT id, position FROM courses
             WHERE (position, id) ' . $comparison . ' (:position, :id)
             ORDER BY position ' . $order . ', id ' . $order . ' LIMIT 1'
        );
        $stmt->execute(['position' => (int) $course['position'], 'id' => $id]);
        $neighbour = $stmt->fetch();

        if (!$neighbour) {
            return; // gia' in cima o in fondo
        }

        if ((int) $neighbour['position'] === (int) $course['position']) {
            self::renumber();
            $course = self::find($id);
            $neighbour = self::find((int) $neighbour['id']);
        }

        // Le righe si rileggono dopo la rinumerazione: se nel frattempo una e'

        // stata eliminata, non c'e' piu' niente da scambiare.

        if ($course === null || $neighbour === null) {

            return;

        }


        $update = $db->prepare('UPDATE courses SET position = :position WHERE id = :id');
        $update->execute(['position' => (int) $neighbour['position'], 'id' => $id]);
        $update->execute(['position' => (int) $course['position'], 'id' => (int) $neighbour['id']]);
        self::dimentica();
    }

    /**
     * Ordine completo, come arriva dal trascinamento.
     *
     * Gli id sconosciuti vengono ignorati e i corsi non nominati restano in
     * coda nell'ordine di prima: la pagina di chi trascina potrebbe essere
     * vecchia di qualche minuto, e un corso creato nel frattempo non deve
     * sparire in fondo per caso ne' bloccare il salvataggio.
     *
     * @param int[] $ids
     */
    public static function reorder(array $ids): void
    {
        self::dimentica();
        $db = Database::connection();
        $existing = [];

        foreach ($db->query('SELECT id FROM courses ORDER BY position, id')->fetchAll() as $row) {
            $existing[(int) $row['id']] = true;
        }

        $ordered = [];

        foreach ($ids as $id) {
            $id = (int) $id;

            if (isset($existing[$id]) && !in_array($id, $ordered, true)) {
                $ordered[] = $id;
                unset($existing[$id]);
            }
        }

        foreach (array_keys($existing) as $id) {
            $ordered[] = $id;
        }

        $update = $db->prepare('UPDATE courses SET position = :position WHERE id = :id');
        $position = 0;

        foreach ($ordered as $id) {
            $update->execute(['position' => $position++, 'id' => $id]);
        }
    }

    /**
     * Riassegna posizioni consecutive a partire da 0, mantenendo l'ordine attuale.
     */
    private static function renumber(): void
    {
        self::dimentica();
        $db = Database::connection();
        $update = $db->prepare('UPDATE courses SET position = :position WHERE id = :id');
        $position = 0;

        foreach ($db->query('SELECT id FROM courses ORDER BY position, id')->fetchAll() as $row) {
            $update->execute(['position' => $position++, 'id' => (int) $row['id']]);
        }
    }

    /**
     * Come si legge la modalita' di iscrizione.
     *
     * Sta qui e non nelle viste perche' due pagine la scrivevano ognuna a
     * modo suo, e una terza modalita' non comparirebbe da nessuna parte per
     * dimenticanza.
     */
    /**
     * L'inizio della descrizione nelle schede dei corsi, con i tre puntini:
     * lo stesso in «I miei corsi» e in «Esplora corsi» (10/10). Prima il
     * taglio stava scritto nella sola pagina dei propri corsi, e il catalogo
     * mostrava la descrizione intera. La larghezza e' quella di
     * `mb_strimwidth()`, come e' sempre stata.
     */
    public const ESTRATTO_LARGHEZZA = 90;

    public static function estratto(string $descrizione): string
    {
        // Sul testo, non sull'HTML (11/10): un taglio a meta' di un tag lo
        // romperebbe, e i tag non si vedono.
        return mb_strimwidth(TestoBreve::testo($descrizione), 0, self::ESTRATTO_LARGHEZZA, '…');
    }

    /** Se l'estratto lascia fuori qualcosa: solo allora serve «Leggi tutto». */
    public static function estrattoTaglia(string $descrizione): bool
    {
        return mb_strwidth(TestoBreve::testo($descrizione)) > self::ESTRATTO_LARGHEZZA;
    }

    public static function enrollmentLabel(?string $mode): string
    {
        return match ($mode) {
            // «gratuita» e non piu' «libera» (06/11, Alessandro): accanto ai corsi
            // a pagamento, la differenza che conta e' il prezzo.
            // Con la maiuscola: si mostra solo nelle etichette (23/11).
            'open' => 'Iscrizione gratuita',
            'request' => 'Iscrizione su richiesta',
            'paid' => 'A pagamento',
            default => 'Iscrizione chiusa',
        };
    }

    /**
     * La stessa modalita' senza «Iscrizione», per la colonna «Iscrizione» di
     * «Gestione corsi» (24/11, Alessandro): li' la parola sta gia'
     * nell'intestazione. Altrove, dove l'etichetta e' da sola, resta quella
     * intera di `enrollmentLabel()`.
     */
    public static function enrollmentLabelBreve(?string $mode): string
    {
        return match ($mode) {
            'open' => 'Gratuita',
            'request' => 'Su richiesta',
            'paid' => 'A pagamento',
            default => 'Chiusa',
        };
    }

}
