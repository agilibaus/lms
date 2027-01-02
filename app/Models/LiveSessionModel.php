<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Accesso dati per la tabella `live_sessions`.
 *
 * Una sessione e' legata a un modulo di corso e/o a un gruppo. Chi e'
 * atteso lo dice `atteso()`, una regola sola (25/10).
 */
class LiveSessionModel
{
    /** Quante ore prima dell'inizio parte il promemoria. */
    public const ORE_PROMEMORIA = 7;

    /**
     * CHI E' ATTESO A UN INCONTRO (25/10, Alessandro): una regola sola, per
     * l'elenco, l'ingresso, la pagina della lezione, gli inviti, i
     * promemoria, gli avvisi, i report e la Griglia del corso.
     *
     *   - con un gruppo, con o senza modulo: i membri del gruppo. Il modulo
     *     e' il tema, e decide da quando lo studente vede l'incontro
     *     (`LiveScope`). Fino al 25/10 con modulo e gruppo si sommavano gli
     *     iscritti al corso e il gruppo, e l'incontro di una classe arrivava
     *     a tutte le altre, link Meet compreso; la Griglia invece lo
     *     trattava gia' come del solo gruppo.
     *   - con il solo modulo, cioe' tutto il corso: gli iscritti al corso che
     *     non l'avevano gia' finito quando l'incontro e' nato, e che si sono
     *     iscritti prima della sua fine. Chi ha finito mesi prima non riceve
     *     l'invito; chi arriva dopo non lo trova fra i suoi incontri passati
     *     e non risulta assente.
     *
     *   - nessuno, finche' il modulo dell'incontro e' di un corso in bozza
     *     (06/11): una bozza non ha iscritti, e i membri del gruppo
     *     dell'incontro non lo vedono, non lo ricevono e non sono attesi
     *     prima che il corso sia pubblicato. Il tutor lo prepara e lo vede
     *     lo stesso (`LiveScope`, che per lui non passa di qui).
     *
     * E' un'espressione SQL su `ls` (un incontro) e sull'utente dato, un id
     * numerico o una colonna.
     */
    public static function atteso(string $utente): string
    {
        return "(NOT EXISTS (
                      SELECT 1 FROM modules m_b
                      INNER JOIN courses c_b ON c_b.id = m_b.course_id
                      WHERE m_b.id = ls.module_id AND c_b.is_published = 0)
                 AND ((ls.group_id IS NOT NULL AND EXISTS (
                      SELECT 1 FROM group_members gm_a
                      WHERE gm_a.group_id = ls.group_id AND gm_a.user_id = {$utente}))
                 OR (ls.group_id IS NULL AND EXISTS (
                      SELECT 1 FROM modules m_a
                      INNER JOIN enrollments e_a ON e_a.course_id = m_a.course_id
                      WHERE m_a.id = ls.module_id AND e_a.user_id = {$utente}
                        AND e_a.enrolled_at <= ls.ends_at
                        AND (e_a.completed_at IS NULL OR e_a.completed_at > ls.created_at)))))";
    }

    /**
     * La finestra d'ingresso, scritta una volta sola.
     *
     * `joinable` dice se si puo' entrare: da un quarto d'ora prima
     * dell'inizio fino alla fine. `started` dice se l'incontro e' davvero
     * cominciato, che non e' la stessa cosa — si entra anche prima — ed e'
     * quello che regge l'etichetta «in corso».
     *
     * PERCHE' STA QUI E NON NELLE VISTE. La regola era scritta in SQL per
     * la pagina della lezione e ricalcolata in PHP nell'agenda, mentre
     * l'elenco e il dettaglio degli incontri non ce l'avevano affatto:
     * offrivano «Entra» per qualunque incontro non ancora concluso, anche
     * fra tre settimane. Quattro pagine, tre risposte diverse alla stessa
     * domanda. Adesso la definizione e' una e arriva dalla query.
     *
     * In SQL e non in PHP perche' server e database possono stare su fusi
     * diversi: e' la trappola di §5, gia' pagata una volta con i tempi di
     * fruizione.
     */
    /** Da quanti minuti prima dell'inizio si entra. */
    public const MINUTI_PRIMA = 15;

    private const FINESTRA_SELECT =
        '(NOW() >= DATE_SUB(ls.starts_at, INTERVAL ' . self::MINUTI_PRIMA . ' MINUTE) AND NOW() <= ls.ends_at) AS joinable,
         (NOW() >= ls.starts_at AND NOW() <= ls.ends_at) AS started';

    private const BASE_SELECT =
        'SELECT ls.*,
                m.title AS module_title, m.course_id,
                c.title AS course_title,
                c.is_published AS course_published,
                g.name AS group_name, g.code AS group_code,
                ' . GroupModel::NOME_STAFF . ' AS group_name_staff,
                u.full_name AS created_by_name,
                ' . self::FINESTRA_SELECT . '
         FROM live_sessions ls
         LEFT JOIN modules m ON m.id = ls.module_id
         LEFT JOIN courses c ON c.id = m.course_id
         LEFT JOIN `groups` g ON g.id = ls.group_id
         LEFT JOIN users u ON u.id = ls.created_by';

    /**
     * Se l'incontro e' su un modulo di un corso in bozza (06/11): non e'
     * ancora di nessuno studente, e gli inviti non si mandano. Senza modulo
     * non c'e' un corso, quindi no. Vuole una riga di `BASE_SELECT`.
     *
     * @param array<string, mixed> $session
     */
    public static function inBozza(array $session): bool
    {
        return isset($session['course_published']) && (int) $session['course_published'] === 0;
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(self::BASE_SELECT . ' WHERE ls.id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $session = $stmt->fetch();

        return $session ?: null;
    }

    /**
     * Tutte le sessioni (vista staff), dalla piu' recente.
     */
    public static function all(): array
    {
        return Database::connection()
            ->query(self::BASE_SELECT . ' ORDER BY ls.starts_at DESC, ls.id')
            ->fetchAll();
    }

    /**
     * Gli incontri dei gruppi dati, come all(): per lo staff che vede solo
     * i suoi gruppi, senza leggere tutti gli incontri.
     *
     * @param int[] $groupIds
     */
    public static function forGroups(array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }

        return Database::connection()
            ->query(self::BASE_SELECT . ' WHERE ls.group_id IN (' . implode(',', array_map('intval', $groupIds)) . ') ORDER BY ls.starts_at DESC, ls.id')
            ->fetchAll();
    }

    /**
     * Gli incontri a cui uno studente e' atteso (`atteso()`).
     */
    public static function forUser(int $userId): array
    {
        return Database::connection()->query(
            self::BASE_SELECT . ' WHERE ' . self::atteso((string) $userId) . ' ORDER BY ls.starts_at DESC'
        )->fetchAll();
    }

    /**
     * Sessioni di un modulo ancora da fare o in corso, per la pagina della
     * lezione. Le passate non compaiono: il link a una riunione finita e'
     * solo rumore in mezzo al contenuto.
     *
     * `joinable` e `started` vengono da `FINESTRA_SELECT`, come in tutte le
     * altre query: la finestra d'ingresso e' definita li' una volta sola.
     */
    public static function upcomingForModule(int $moduleId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ls.*,
                    m.title AS module_title, m.course_id,
                    c.title AS course_title,
                    ' . self::FINESTRA_SELECT . '
             FROM live_sessions ls
             LEFT JOIN modules m ON m.id = ls.module_id
             LEFT JOIN courses c ON c.id = m.course_id
             WHERE ls.module_id = :module_id
               AND ls.ends_at >= NOW()
             ORDER BY ls.starts_at'
        );
        $stmt->execute(['module_id' => $moduleId]);

        return $stmt->fetchAll();
    }

    /**
     * Sessioni di un corso (per la scheda corso), dalla piu' imminente.
     */
    public static function forCourse(int $courseId): array
    {
        $stmt = Database::connection()->prepare(
            self::BASE_SELECT . ' WHERE m.course_id = :course_id ORDER BY ls.starts_at'
        );
        $stmt->execute(['course_id' => $courseId]);

        return $stmt->fetchAll();
    }

    public static function create(
        ?int $moduleId,
        ?int $groupId,
        string $title,
        ?string $description,
        string $startsAt,
        string $endsAt,
        ?string $googleEventId,
        ?string $meetLink,
        int $createdBy
    ): int {
        $db = Database::connection();

        $stmt = $db->prepare(
            'INSERT INTO live_sessions
                (module_id, group_id, title, description, starts_at, ends_at, google_event_id, meet_link, created_by)
             VALUES
                (:module_id, :group_id, :title, :description, :starts_at, :ends_at, :google_event_id, :meet_link, :created_by)'
        );
        $stmt->execute([
            'module_id' => $moduleId,
            'group_id' => $groupId,
            'title' => $title,
            'description' => $description,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'google_event_id' => $googleEventId,
            'meet_link' => $meetLink,
            'created_by' => $createdBy,
        ]);

        return (int) $db->lastInsertId();
    }

    public static function update(
        int $id,
        ?int $moduleId,
        ?int $groupId,
        string $title,
        ?string $description,
        string $startsAt,
        string $endsAt
    ): void {
        $stmt = Database::connection()->prepare(
            'UPDATE live_sessions
             SET module_id = :module_id, group_id = :group_id, title = :title, description = :description,
                 starts_at = :starts_at, ends_at = :ends_at
             WHERE id = :id'
        );
        $stmt->execute([
            'module_id' => $moduleId,
            'group_id' => $groupId,
            'title' => $title,
            'description' => $description,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'id' => $id,
        ]);
    }

    /**
     * Aggiorna i riferimenti Google (dopo creazione o ri-sincronizzazione).
     */
    public static function updateGoogleReferences(int $id, ?string $googleEventId, ?string $meetLink): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE live_sessions SET google_event_id = :google_event_id, meet_link = :meet_link WHERE id = :id'
        );
        $stmt->execute(['google_event_id' => $googleEventId, 'meet_link' => $meetLink, 'id' => $id]);
    }

    /**
     * Quanti incontri non ancora conclusi ha un modulo, o tutti i moduli di
     * un corso: quelli che se ne andrebbero con lui (01/01/2027).
     */
    public static function inCalendario(?int $moduleId, ?int $courseId = null): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM live_sessions ls INNER JOIN modules m ON m.id = ls.module_id
              WHERE ls.ends_at > NOW() AND ' . ($moduleId !== null ? 'm.id' : 'm.course_id') . ' = :id'
        );
        $stmt->execute(['id' => $moduleId ?? $courseId]);

        return (int) $stmt->fetchColumn();
    }

    public static function delete(int $id): void
    {
        // Le presenze seguono via FK ON DELETE CASCADE.
        $stmt = Database::connection()->prepare('DELETE FROM live_sessions WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * Gli incontri di «Ripeti l'incontro» appena creati sono una serie
     * (29/12): il nome della serie e' l'id del primo.
     *
     * @param non-empty-list<int> $ids
     */
    public static function segnaSerie(array $ids): void
    {
        Database::connection()->prepare(
            'UPDATE live_sessions SET serie = :s WHERE id IN (' . implode(', ', array_map('intval', $ids)) . ')'
        )->execute(['s' => $ids[0]]);
    }

    /**
     * Gli incontri della stessa serie dopo questo, in ordine di data (29/12).
     * Nessuno se l'incontro e' da solo o e' gia' concluso: da li' non si
     * sposta e non si elimina niente insieme.
     *
     * @param array<string, mixed> $session
     * @return list<array<string, mixed>>
     */
    public static function successivi(array $session): array
    {
        if ($session['serie'] === null) {
            return [];
        }

        $stmt = Database::connection()->prepare(
            self::BASE_SELECT . '
             WHERE ls.serie = :s AND ls.id <> :id
               AND (ls.starts_at > :da OR (ls.starts_at = :da2 AND ls.id > :id2))
               AND EXISTS (SELECT 1 FROM live_sessions q WHERE q.id = :id3 AND q.ends_at > NOW())
             ORDER BY ls.starts_at, ls.id'
        );
        $stmt->execute([
            's' => $session['serie'], 'id' => $session['id'], 'id2' => $session['id'], 'id3' => $session['id'],
            'da' => $session['starts_at'], 'da2' => $session['starts_at'],
        ]);

        return array_values($stmt->fetchAll());
    }

    /** Solo gli orari, per i successivi di un incontro spostato (29/12). */
    public static function spostaA(int $id, string $startsAt, string $endsAt): void
    {
        Database::connection()->prepare('UPDATE live_sessions SET starts_at = :da, ends_at = :a WHERE id = :id')
            ->execute(['da' => $startsAt, 'a' => $endsAt, 'id' => $id]);
    }

    /** Gli inviti sono partiti: da qui il promemoria del giorno (12/10). */
    public static function segnaInvitiMandati(int $sessionId): void
    {
        Database::connection()->prepare('UPDATE live_sessions SET invites_sent_at = NOW() WHERE id = :id')
            ->execute(['id' => $sessionId]);
    }

    /**
     * Gli incontri di cui mandare il promemoria adesso (12/10, Alessandro):
     * con gli inviti gia' partiti e un collegamento Meet, che cominciano
     * **oggi** e **entro sette ore**, e non sono ancora cominciati. Il
     * confronto con l'ora si fa in SQL, come per i moduli.
     *
     * Un incontro alle 6 del mattino ha le sette ore prima nel giorno
     * prima: il promemoria parte dalla mezzanotte, perche' arrivi lo stesso
     * giorno.
     *
     * @return array<int, int>
     */
    public static function daRicordare(): array
    {
        return array_map('intval', Database::connection()->query(
            'SELECT id FROM live_sessions
             WHERE invites_sent_at IS NOT NULL
               AND meet_link IS NOT NULL AND meet_link <> \'\'
               AND DATE(starts_at) = CURDATE()
               AND starts_at > NOW()
               AND starts_at <= DATE_ADD(NOW(), INTERVAL ' . self::ORE_PROMEMORIA . ' HOUR)
             ORDER BY starts_at, id'
        )->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Chi deve ancora ricevere l'invito (06/12, Alessandro): per ogni
     * incontro non ancora concluso, gli attesi attivi senza la riga in
     * `live_session_invites`. Gli inviti partono da soli: quando l'incontro
     * viene creato, e a ogni giro di `bin/avvisi` per chi e' diventato
     * atteso dopo — entrato nel gruppo o nel corso, corso pubblicato.
     * Con `$solo` solo quell'incontro, o quegli incontri (25/12: una serie).
     *
     * Non chi aspetta ancora «Il tuo accesso» (29/12, Alessandro), come per
     * l'«Iscrizione confermata»: gli importati ricevono la password a
     * scaglioni, e l'invito arrivava prima, con un link che non potevano
     * aprire. Partito l'accesso, li prende il giro dopo.
     *
     * @param int|list<int>|null $solo
     * @return array<int, array<string, mixed>> session_id, id, full_name, email
     */
    public static function daInvitare(int|array|null $solo = null): array
    {
        $ids = $solo === null ? null : array_map('intval', (array) $solo);

        if ($ids === []) {
            return [];
        }

        $stmt = Database::connection()->prepare(
            'SELECT ls.id AS session_id, u.id, u.full_name, u.email
             FROM live_sessions ls
             INNER JOIN users u ON ' . self::atteso('u.id') . '
             WHERE ls.ends_at > NOW() AND u.is_active = 1 AND u.invite_pending = 0'
            // Gli id sono interi: si scrivono nella query, quanti sono.
            . ($ids === null ? '' : ' AND ls.id IN (' . implode(', ', $ids) . ')') . '
               AND NOT EXISTS (SELECT 1 FROM live_session_invites i WHERE i.session_id = ls.id AND i.user_id = u.id)
             ORDER BY ls.starts_at, ls.id, u.full_name, u.email'
        );
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Prende in carico l'invito di una persona, come il promemoria: prima la
     * riga, poi l'email; la chiave unica impedisce i doppioni anche con due
     * giri sovrapposti.
     */
    public static function prendiInvito(int $sessionId, int $userId): bool
    {
        try {
            Database::connection()->prepare(
                'INSERT INTO live_session_invites (session_id, user_id) VALUES (:s, :u)'
            )->execute(['s' => $sessionId, 'u' => $userId]);

            return true;
        } catch (\PDOException) {
            return false;
        }
    }

    /**
     * Gli attesi di un incontro che hanno gia' ricevuto l'invito: a loro
     * vanno il promemoria, il cambio di orario e l'annullamento (06/12). Chi
     * non l'ha ancora ricevuto ricevera' l'invito con l'orario giusto.
     *
     * @return array<int, array{id: int, full_name: string, email: string}>
     */
    public static function invitati(int $sessionId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id, u.full_name, u.email
             FROM live_sessions ls
             INNER JOIN users u ON ' . self::atteso('u.id') . '
             INNER JOIN live_session_invites i ON i.session_id = ls.id AND i.user_id = u.id
             WHERE ls.id = :session_id AND u.is_active = 1
             ORDER BY u.full_name, u.email'
        );
        $stmt->execute(['session_id' => $sessionId]);

        return $stmt->fetchAll();
    }

    /**
     * Gli incontri non conclusi a cui una persona e' attesa e ha gia'
     * ricevuto l'invito, in ordine di data (01/01/2027,
     * `App\Core\UscitaIncontri`).
     *
     * @return list<array<string, mixed>>
     */
    public static function inviti(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            self::BASE_SELECT . '
             INNER JOIN live_session_invites i ON i.session_id = ls.id AND i.user_id = :user_id
             WHERE ls.ends_at > NOW() AND ' . self::atteso('i.user_id') . '
             ORDER BY ls.starts_at, ls.id'
        );
        $stmt->execute(['user_id' => $userId]);

        return array_values($stmt->fetchAll());
    }

    /**
     * Toglie l'invito e il «Ci saro'» di chi non e' piu' atteso: se torna a
     * esserlo, `daInvitare()` lo ritrova.
     */
    public static function togliInvito(int $sessionId, int $userId): void
    {
        foreach (['live_session_invites', 'live_session_rsvps'] as $tabella) {
            Database::connection()->prepare(
                "DELETE FROM {$tabella} WHERE session_id = :s AND user_id = :u"
            )->execute(['s' => $sessionId, 'u' => $userId]);
        }
    }

    /**
     * Prende in carico il promemoria di una persona: scrive la riga e dice
     * se e' riuscito. Prima la riga, poi l'email; la chiave unica impedisce
     * i doppioni anche con due giri sovrapposti.
     */
    public static function prendiPromemoria(int $sessionId, int $userId): bool
    {
        try {
            Database::connection()->prepare(
                'INSERT INTO live_session_reminders (session_id, user_id) VALUES (:s, :u)'
            )->execute(['s' => $sessionId, 'u' => $userId]);

            return true;
        } catch (\PDOException) {
            return false;
        }
    }

    /**
     * Il prossimo incontro del gruppo, per la pagina del gruppo (12/10): il
     * primo non ancora concluso fra quelli legati al gruppo.
     */
    public static function prossimoDelGruppo(int $groupId, bool $ancheBozze = false): ?array
    {
        // Per i partecipanti, non un incontro su un modulo di un corso in bozza
        // (06/11): per loro non c'e' ancora. Il tutor e l'admin lo vedono.
        $stmt = Database::connection()->prepare(
            'SELECT ls.id, ls.title, ls.starts_at, ls.ends_at FROM live_sessions ls
             WHERE ls.group_id = :g AND ls.ends_at > NOW()'
            . ($ancheBozze ? '' : '
               AND NOT EXISTS (SELECT 1 FROM modules m INNER JOIN courses c ON c.id = m.course_id
                               WHERE m.id = ls.module_id AND c.is_published = 0)') . '
             ORDER BY ls.starts_at, ls.id LIMIT 1'
        );
        $stmt->execute(['g' => $groupId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Chi ha detto «Ci sarò», con i campi per il nome e la foto.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function ciSaranno(int $sessionId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id, u.full_name, u.first_name, u.last_name, u.name_display, u.avatar_path
             FROM live_session_rsvps r
             INNER JOIN users u ON u.id = r.user_id
             WHERE r.session_id = :s AND u.is_active = 1
             ORDER BY r.created_at, r.id'
        );
        $stmt->execute(['s' => $sessionId]);

        return $stmt->fetchAll();
    }

    /** «Ci sarò» (true) o «Non posso più» (false). */
    public static function segnaCiSaro(int $sessionId, int $userId, bool $ci): void
    {
        Database::connection()->prepare(
            $ci
                ? 'INSERT IGNORE INTO live_session_rsvps (session_id, user_id) VALUES (:s, :u)'
                : 'DELETE FROM live_session_rsvps WHERE session_id = :s AND user_id = :u'
        )->execute(['s' => $sessionId, 'u' => $userId]);
    }

    /** Il promemoria di questa persona e' gia' partito? (per `bin/avvisi --prova`) */
    public static function giaRicordato(int $sessionId, int $userId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM live_session_reminders WHERE session_id = :s AND user_id = :u'
        );
        $stmt->execute(['s' => $sessionId, 'u' => $userId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Partecipanti attesi (`atteso()`), attivi.
     */
    public static function participants(int $sessionId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id, u.full_name, u.email
             FROM live_sessions ls
             INNER JOIN users u ON ' . self::atteso('u.id') . '
             WHERE ls.id = :session_id AND u.is_active = 1
             ORDER BY u.full_name, u.email'
        );
        $stmt->execute(['session_id' => $sessionId]);

        return $stmt->fetchAll();
    }

    /**
     * Per ogni incontro dato, gli id degli attesi (anche non piu' attivi: la
     * Griglia mostra anche chi ha finito il corso).
     *
     * @param list<int> $sessionIds
     * @return array<int, list<int>>
     */
    public static function attesi(array $sessionIds): array
    {
        if ($sessionIds === []) {
            return [];
        }

        $per = [];

        foreach (Database::connection()->query(
            'SELECT ls.id AS session_id, u.id AS user_id
             FROM live_sessions ls
             INNER JOIN users u ON ' . self::atteso('u.id') . '
             WHERE ls.id IN (' . implode(',', array_map('intval', $sessionIds)) . ')'
        ) as $r) {
            $per[(int) $r['session_id']][] = (int) $r['user_id'];
        }

        return $per;
    }

    /**
     * Partecipanti attesi con la loro presenza, per il report di un incontro.
     *
     * Rispetto a participants() la riga c'e' anche per chi non si e' presentato
     * (`joined_at` a null): un report delle presenze che elenca solo i presenti
     * non direbbe chi mancava, che e' meta' dell'informazione.
     *
     * Il ritardo si calcola in SQL e non in PHP: server e database possono
     * stare su fusi diversi, e un confronto fra i due darebbe scarti finti.
     *
     * @return array<int, array{id: int, full_name: string, email: string, joined_at: string|null, source: string|null, delay_minutes: int|null}>
     */
    public static function participantsWithAttendance(int $sessionId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id, u.full_name, u.email,
                    a.joined_at, a.source,
                    TIMESTAMPDIFF(MINUTE, ls.starts_at, a.joined_at) AS delay_minutes
             FROM live_sessions ls
             INNER JOIN users u ON ' . self::atteso('u.id') . '
             LEFT JOIN live_session_attendance a ON a.session_id = ls.id AND a.user_id = u.id
             WHERE ls.id = :session_id AND u.is_active = 1
             ORDER BY u.full_name, u.email'
        );
        $stmt->execute(['session_id' => $sessionId]);

        return $stmt->fetchAll();
    }

    /**
     * Elenco degli incontri con presenti e attesi, per la pagina dei report.
     * Con `$gruppi` solo gli incontri di quei gruppi (null: tutti).
     *
     * Gli attesi sono quelli di atteso(), contati per insieme invece che
     * utente per utente: i membri attivi del gruppo, o gli iscritti attivi
     * al corso nel periodo dell'incontro; nessuno se il corso e' in bozza.
     *
     * @param int[]|null $gruppi
     * @return array<int, array<string, mixed>>
     */
    public static function overview(?string $perimetro = null, ?array $gruppi = null): array
    {
        if ($gruppi === []) {
            return [];
        }

        // Con il perimetro (26/10, `StudentScope::sqlNelPerimetro`, `%u` per
        // lo studente) gli incontri di tutto il corso contano solo gli
        // studenti che chi guarda segue; quelli di gruppo arrivano qui solo
        // se il gruppo e' suo, e contano tutti i suoi membri.
        $a = $perimetro === null ? '' : ' AND (ls.group_id IS NOT NULL OR ' . str_replace('%u', 'a.user_id', $perimetro) . ')';
        $u = $perimetro === null ? '' : ' AND (ls.group_id IS NOT NULL OR ' . str_replace('%u', 'u.id', $perimetro) . ')';

        return Database::connection()->query(
            'SELECT ls.id, ls.title, ls.starts_at, ls.ends_at,
                    m.title AS module_title,
                    c.title AS course_title,
                    ' . GroupModel::NOME_STAFF . ' AS group_name,
                    (SELECT COUNT(*) FROM live_session_attendance a
                      WHERE a.session_id = ls.id AND a.joined_at IS NOT NULL' . $a . ') AS attended,
                    CASE
                      WHEN c.is_published = 0 THEN 0
                      WHEN ls.group_id IS NOT NULL THEN (
                        SELECT COUNT(*) FROM group_members gm_a
                        INNER JOIN users u ON u.id = gm_a.user_id
                        WHERE gm_a.group_id = ls.group_id AND u.is_active = 1)
                      ELSE (
                        SELECT COUNT(*) FROM enrollments e_a
                        INNER JOIN users u ON u.id = e_a.user_id
                        WHERE e_a.course_id = m.course_id AND u.is_active = 1
                          AND e_a.enrolled_at <= ls.ends_at
                          AND (e_a.completed_at IS NULL OR e_a.completed_at > ls.created_at)' . $u . ')
                    END AS expected
             FROM live_sessions ls
             LEFT JOIN modules m ON m.id = ls.module_id
             LEFT JOIN courses c ON c.id = m.course_id
             LEFT JOIN `groups` g ON g.id = ls.group_id' .
            ($gruppi === null ? '' : ' WHERE ls.group_id IN (' . implode(',', array_map('intval', $gruppi)) . ')') . '
             ORDER BY ls.starts_at DESC, ls.id'
        )->fetchAll();
    }

    /**
     * Gli incontri a cui uno studente era atteso, con la sua presenza.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forUserWithAttendance(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ls.id, ls.title, ls.starts_at, ls.ends_at, ls.group_id, m.course_id,
                    c.title AS course_title, m.title AS module_title,
                    g.name AS group_name, g.code AS group_code, ' . GroupModel::NOME_STAFF . ' AS group_name_staff,
                    a.joined_at, a.source,
                    TIMESTAMPDIFF(MINUTE, ls.starts_at, a.joined_at) AS delay_minutes,
                    (ls.ends_at < NOW()) AS concluso
             FROM live_sessions ls
             LEFT JOIN modules m ON m.id = ls.module_id
             LEFT JOIN courses c ON c.id = m.course_id
             LEFT JOIN `groups` g ON g.id = ls.group_id
             LEFT JOIN live_session_attendance a ON a.session_id = ls.id AND a.user_id = :user_id_attendance
             WHERE ' . self::atteso((string) $userId) . '
             ORDER BY ls.starts_at DESC'
        );
        $stmt->execute(['user_id_attendance' => $userId]);

        return $stmt->fetchAll();
    }

    /**
     * Gli incontri di un corso, fra quelli dati (righe con `course_id` e
     * `group_id`): quelli di un suo modulo, e quelli di un gruppo senza
     * modulo a cui il corso e' assegnato. Una regola sola per il report
     * dello studente aperto da un corso (17/11) e per «Il tuo percorso»
     * (18/12).
     *
     * @param list<array<string, mixed>> $incontri
     * @return list<array<string, mixed>>
     */
    public static function delCorso(array $incontri, int $courseId): array
    {
        $gruppiDelCorso = GroupModel::courseGroupIds($courseId);

        return array_values(array_filter(
            $incontri,
            static fn (array $s): bool => $s['course_id'] !== null
                ? (int) $s['course_id'] === $courseId
                : ($s['group_id'] !== null && in_array((int) $s['group_id'], $gruppiDelCorso, true))
        ));
    }
}
