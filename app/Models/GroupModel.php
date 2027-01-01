<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\FiltroGruppo;

/**
 * Accesso dati per `groups`, `group_members` e `group_course_access`.
 */
class GroupModel
{
    /**
     * Il codice identificativo (27/12, Alessandro; il 26/12 era un testo
     * libero di 60): lettere senza accento, numeri e trattini, senza spazi. La colonna resta piu' larga: i codici scritti prima si
     * leggono come sono, e si correggono salvando il gruppo.
     */
    public const MAX_CODICE = 40;
    public const FORMATO_CODICE = '[A-Za-z0-9\-]{1,40}';


    /**
     * Il nome come lo legge lo staff, «Giallo · 2027» (26/12, Alessandro):
     * il codice identificativo distingue i gruppi con lo stesso nome. In SQL,
     * con `g` come alias del gruppo; senza codice e' il nome e basta.
     *
     * Allo studente il codice non si mostra mai: per questo il nome da solo
     * resta `name` (o `group_name`), e chi scrive per lo staff chiede questo.
     */
    public const NOME_STAFF = "CONCAT_WS(' · ', g.name, NULLIF(g.code, ''))";

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT g.*, ' . self::NOME_STAFF . ' AS nome_staff, u.full_name AS tutor_name
             FROM `groups` g
             LEFT JOIN users u ON u.id = g.tutor_id
             WHERE g.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $group = $stmt->fetch();

        return $group ?: null;
    }

    public static function all(): array
    {
        return Database::connection()->query(
            'SELECT g.id, g.name, g.code, ' . self::NOME_STAFF . ' AS nome_staff, g.logo_path, g.tutor_id, u.full_name AS tutor_name,
                    (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.id) AS member_count
             FROM `groups` g
             LEFT JOIN users u ON u.id = g.tutor_id
             ORDER BY g.name, g.code, g.id'
        )->fetchAll();
    }

    /**
     * Gruppi di cui un tutor e' responsabile.
     */
    public static function forTutor(int $tutorId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT g.id, g.name, g.code, ' . self::NOME_STAFF . ' AS nome_staff, g.logo_path, g.tutor_id, u.full_name AS tutor_name,
                    (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.id) AS member_count
             FROM `groups` g
             LEFT JOIN users u ON u.id = g.tutor_id
             WHERE g.tutor_id = :tutor_id
             ORDER BY g.name, g.code, g.id'
        );
        $stmt->execute(['tutor_id' => $tutorId]);

        return $stmt->fetchAll();
    }

    /**
     * I gruppi di più tutor in una query, nell'ordine dei tutor dati e per
     * nome dentro ciascuno: lo stesso elenco di forTutor() chiamato per
     * ognuno.
     *
     * @param int[] $tutorIds
     */
    public static function forTutors(array $tutorIds): array
    {
        $tutorIds = array_values(array_unique(array_map('intval', $tutorIds)));
        if ($tutorIds === []) {
            return [];
        }
        $segnaposti = implode(',', array_fill(0, count($tutorIds), '?'));
        $stmt = Database::connection()->prepare(
            "SELECT g.id, g.name, g.code, " . self::NOME_STAFF . " AS nome_staff, g.logo_path, g.tutor_id, u.full_name AS tutor_name,
                    (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.id) AS member_count
             FROM `groups` g
             LEFT JOIN users u ON u.id = g.tutor_id
             WHERE g.tutor_id IN ($segnaposti)
             ORDER BY g.name, g.code, g.id"
        );
        $stmt->execute($tutorIds);
        $perTutor = array_fill_keys($tutorIds, []);
        foreach ($stmt->fetchAll() as $gruppo) {
            $perTutor[(int) $gruppo['tutor_id']][] = $gruppo;
        }

        return array_merge(...array_values($perTutor));
    }

    /**
     * Gli id dei corsi assegnati ad almeno uno dei gruppi dati, in una query.
     *
     * @param int[] $groupIds
     * @return int[]
     */
    public static function courseIdsForGroups(array $groupIds): array
    {
        $groupIds = array_values(array_unique(array_map('intval', $groupIds)));
        if ($groupIds === []) {
            return [];
        }
        $segnaposti = implode(',', array_fill(0, count($groupIds), '?'));
        $stmt = Database::connection()->prepare(
            "SELECT DISTINCT gca.course_id FROM group_course_access gca WHERE gca.group_id IN ($segnaposti)"
        );
        $stmt->execute($groupIds);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function members(int $groupId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id, u.full_name, u.email, u.role, gm.joined_at
             FROM group_members gm
             INNER JOIN users u ON u.id = gm.user_id
             WHERE gm.group_id = :group_id
             ORDER BY u.full_name, u.email'
        );
        $stmt->execute(['group_id' => $groupId]);

        return $stmt->fetchAll();
    }

    /**
     * I partecipanti come li vede la pagina del gruppo: nome, foto e
     * presentazione, niente altro. **Senza email**, per decisione di Elena:
     * la pagina e' aperta ai compagni, e qui si sceglie che cosa esce dal
     * database invece di fidarsi che la vista non lo stampi.
     *
     * @return array<int, array{id: int, full_name: string, avatar_path: ?string, bio: ?string}>
     */
    public static function peopleForPage(int $groupId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id, u.full_name, u.first_name, u.last_name, u.name_display, u.avatar_path, u.bio
             FROM group_members gm
             INNER JOIN users u ON u.id = gm.user_id
             WHERE gm.group_id = :group_id
             ORDER BY u.full_name, u.email'
        );
        $stmt->execute(['group_id' => $groupId]);

        return $stmt->fetchAll();
    }

    /**
     * Il tutor del gruppo, con gli stessi campi dei partecipanti.
     *
     * @return array{id: int, full_name: string, avatar_path: ?string, bio: ?string}|null
     */
    public static function tutorForPage(int $groupId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id, u.full_name, u.avatar_path, u.bio
             FROM `groups` g
             INNER JOIN users u ON u.id = g.tutor_id
             WHERE g.id = :group_id LIMIT 1'
        );
        $stmt->execute(['group_id' => $groupId]);
        $tutor = $stmt->fetch();

        return $tutor ?: null;
    }

    /**
     * Corsi assegnati a un gruppo.
     */
    public static function courses(int $groupId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.id, c.title
             FROM group_course_access gca
             INNER JOIN courses c ON c.id = gca.course_id
             WHERE gca.group_id = :group_id
             ORDER BY c.title'
        );
        $stmt->execute(['group_id' => $groupId]);

        return $stmt->fetchAll();
    }

    /**
     * Gruppi di cui un utente e' membro, con il tutor e quanti corsi porta con se'.
     */
    public static function forUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT g.id, g.name, ' . self::NOME_STAFF . ' AS nome_staff, g.logo_path, g.tutor_id, u.full_name AS tutor_name, gm.joined_at,
                    (SELECT COUNT(*) FROM group_course_access gca WHERE gca.group_id = g.id) AS course_count
             FROM group_members gm
             INNER JOIN `groups` g ON g.id = gm.group_id
             LEFT JOIN users u ON u.id = g.tutor_id
             WHERE gm.user_id = :user_id
             ORDER BY g.name, g.code, g.id'
        );
        $stmt->execute(['user_id' => $userId]);

        return $stmt->fetchAll();
    }

    /**
     * Il gruppo di uno studente in un corso: uno dei suoi gruppi che ha
     * accesso a quel corso, o null (14/10, «Vai al tuo gruppo» nella pagina
     * del corso). Con piu' gruppi nello stesso corso, il primo per nome.
     */
    public static function delloStudenteNelCorso(int $userId, int $courseId): ?int
    {
        $stmt = Database::connection()->prepare(
            'SELECT g.id
             FROM group_members gm
             INNER JOIN `groups` g ON g.id = gm.group_id
             INNER JOIN group_course_access gca ON gca.group_id = g.id AND gca.course_id = :course
             WHERE gm.user_id = :user
             ORDER BY g.name, g.id
             LIMIT 1'
        );
        $stmt->execute(['user' => $userId, 'course' => $courseId]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /**
     * Id degli utenti che appartengono ad almeno un gruppo dei tutor indicati —
     * definisce il perimetro visibile all'assistente assegnato a quei tutor.
     *
     * @param int[] $tutorIds
     * @return int[]
     */
    public static function memberIdsForTutors(array $tutorIds): array
    {
        $tutorIds = array_values(array_unique(array_map('intval', $tutorIds)));
        if ($tutorIds === []) {
            return [];
        }
        $segnaposti = implode(',', array_fill(0, count($tutorIds), '?'));
        $stmt = Database::connection()->prepare(
            "SELECT DISTINCT gm.user_id
             FROM group_members gm
             INNER JOIN `groups` g ON g.id = gm.group_id
             WHERE g.tutor_id IN ($segnaposti)"
        );
        $stmt->execute($tutorIds);

        return array_map('intval', array_column($stmt->fetchAll(), 'user_id'));
    }

    // -----------------------------------------------------------------
    // Scrittura (pannello di amministrazione)
    // -----------------------------------------------------------------

    /**
     * Il nome per lo staff di un altro gruppo uguale a questo, o null. Unica
     * e' la coppia nome e codice (26/12, Alessandro): due «Giallo» convivono
     * con codici diversi. Dal 30/10 era unico il nome. Il confronto ignora
     * maiuscole e spazi ai lati (la collation ignora gia' le maiuscole).
     */
    public static function nomeUsato(string $name, ?string $code, ?int $exceptId = null): ?string
    {
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::NOME_STAFF . " FROM `groups` g
              WHERE TRIM(g.name) = TRIM(:nome) AND COALESCE(TRIM(g.code), '') = TRIM(:codice) AND g.id <> :escluso
              LIMIT 1"
        );
        $stmt->execute(['nome' => $name, 'codice' => $code ?? '', 'escluso' => $exceptId ?? 0]);
        $nome = $stmt->fetchColumn();

        return $nome === false ? null : (string) $nome;
    }

    /**
     * I codici identificativi gia' usati, per suggerirli mentre si scrive
     * (26/12, Alessandro): scritti allo stesso modo riuniscono i gruppi nei
     * report. Per il tutor solo quelli dei suoi gruppi. Maiuscole a parte,
     * ognuno una volta; non quelli nel formato di prima, che si rifiutano.
     *
     * @return array<int, string>
     */
    public static function codiciUsati(?int $tutorId = null): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT MIN(code) FROM `groups`
              WHERE COALESCE(code, '') <> ''" . ($tutorId === null ? '' : ' AND tutor_id = :tutor') . '
              GROUP BY code ORDER BY code'
        );
        $stmt->execute($tutorId === null ? [] : ['tutor' => $tutorId]);

        return array_values(array_filter(
            array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN)),
            self::codiceValido(...)
        ));
    }

    public static function codiceValido(string $codice): bool
    {
        return preg_match('/^' . self::FORMATO_CODICE . '$/D', $codice) === 1;
    }

    public static function create(string $name, ?string $description, ?int $tutorId, ?string $code = null): int
    {
        $db = Database::connection();

        $stmt = $db->prepare(
            'INSERT INTO `groups` (name, code, description, tutor_id) VALUES (:name, :code, :description, :tutor_id)'
        );
        $stmt->execute(['name' => $name, 'code' => $code, 'description' => $description, 'tutor_id' => $tutorId]);

        return (int) $db->lastInsertId();
    }

    public static function update(int $id, string $name, ?string $description, ?int $tutorId, ?string $code): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE `groups` SET name = :name, code = :code, description = :description, tutor_id = :tutor_id WHERE id = :id'
        );
        $stmt->execute(['name' => $name, 'code' => $code, 'description' => $description, 'tutor_id' => $tutorId, 'id' => $id]);
    }

    /**
     * Il link di invito al gruppo WhatsApp (07/10), gia' controllato da
     * `TutorWelcome::whatsappUrl()`. Null: nessun link.
     */
    public static function updateWhatsapp(int $id, ?string $url): void
    {
        Database::connection()->prepare('UPDATE `groups` SET whatsapp_url = :u WHERE id = :id')
            ->execute(['u' => $url, 'id' => $id]);
    }

    /**
     * Logo: aggiornato a parte perche' il modulo dei dati non porta il file,
     * e salvare il nome del gruppo non deve cancellarne l'immagine.
     */
    public static function updateLogo(int $id, ?string $logoPath): void
    {
        $stmt = Database::connection()->prepare('UPDATE `groups` SET logo_path = :logo WHERE id = :id');
        $stmt->execute(['logo' => $logoPath, 'id' => $id]);
    }

    /**
     * Che cosa vuol dire eliminare il gruppo (20/11, Alessandro). Una regola
     * sola, letta dalla pagina del gruppo e da chi elimina:
     *
     *   - `in_programma`: gli incontri del gruppo non ancora conclusi (anche
     *     uno in corso). Finche' ce n'e' uno il gruppo non si elimina: con il
     *     gruppo l'incontro sparirebbe senza l'avviso di annullamento agli
     *     invitati e restando su Google Calendar. Si annullano prima, dalla
     *     loro pagina («Elimina sessione»), che fa l'una e l'altra cosa;
     *   - `conclusi` e `domande`: quello che sparisce con il gruppo, per
     *     dirlo prima (gli incontri conclusi con le presenze, le domande del
     *     giro del cerchio con le risposte). Gli studenti restano iscritti ai
     *     corsi; le Tre parole restano, senza gruppo.
     *
     * Le date si confrontano nel database, come ovunque.
     *
     * @return array{in_programma: array<int, array{id: int, title: string, starts_at: string}>, conclusi: int, domande: int}
     */
    public static function eliminazione(int $id): array
    {
        $db = Database::connection();

        $stmt = $db->prepare(
            'SELECT id, title, starts_at FROM live_sessions
             WHERE group_id = :g AND ends_at > NOW()
             ORDER BY starts_at, id'
        );
        $stmt->execute(['g' => $id]);
        $inProgramma = array_map(
            static fn (array $r): array => ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'starts_at' => (string) $r['starts_at']],
            $stmt->fetchAll()
        );

        $stmt = $db->prepare(
            'SELECT
                (SELECT COUNT(*) FROM live_sessions WHERE group_id = :g1 AND ends_at <= NOW()) AS conclusi,
                (SELECT COUNT(*) FROM group_questions WHERE group_id = :g2) AS domande'
        );
        $stmt->execute(['g1' => $id, 'g2' => $id]);
        $conti = $stmt->fetch() ?: ['conclusi' => 0, 'domande' => 0];

        return [
            'in_programma' => $inProgramma,
            'conclusi' => (int) $conti['conclusi'],
            'domande' => (int) $conti['domande'],
        ];
    }

    /**
     * La frase di che cosa sparisce con il gruppo, per la pagina e per la
     * conferma: le voci a zero non si nominano.
     *
     * @param array{conclusi: int, domande: int} $eliminazione
     */
    public static function cosaSparisce(array $eliminazione): string
    {
        $voci = [];

        if ($eliminazione['conclusi'] > 0) {
            $voci[] = $eliminazione['conclusi'] === 1
                ? '1 sessione live conclusa, con relative presenze'
                : $eliminazione['conclusi'] . ' sessioni live concluse, con relative presenze';
        }

        if ($eliminazione['domande'] > 0) {
            $voci[] = $eliminazione['domande'] === 1
                ? '1 domanda del giro del cerchio'
                : $eliminazione['domande'] . ' domande del giro del cerchio';
        }

        // «Rimuove …» (27/11, Alessandro): il soggetto e' il comando accanto,
        // «Elimina gruppo», e il verbo non cambia con il numero delle voci.
        $frase = $voci === [] ? '' : 'Rimuove ' . implode(', e ', $voci) . '. ';

        return $frase . 'Gli studenti restano iscritti ai corsi.';
    }

    public static function delete(int $id): void
    {
        // Membri e assegnazioni corso seguono via FK ON DELETE CASCADE;
        // le iscrizioni gia' create restano (il progresso non va perso).
        $stmt = Database::connection()->prepare('DELETE FROM `groups` WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * Solo gli studenti sono membri di un gruppo (13/11, Alessandro): il
     * tutor guida il gruppo come tutor responsabile, e nessuno dello staff
     * vi entra come membro. Chi chiama controlla il ruolo per dire perche';
     * qui la regola vale comunque, qualunque sia la strada.
     */
    public static function addMember(int $groupId, int $userId): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT IGNORE INTO group_members (group_id, user_id)
             SELECT :group_id, u.id FROM users u WHERE u.id = :user_id AND u.role = \'studente\''
        );
        $stmt->execute(['group_id' => $groupId, 'user_id' => $userId]);
    }

    /**
     * Toglie un utente da tutti i suoi gruppi (13/11): succede quando uno
     * studente diventa staff. Le iscrizioni restano, come in `removeMember()`.
     * Torna da quanti gruppi e' uscito.
     */
    public static function removeFromAllGroups(int $userId): int
    {
        $stmt = Database::connection()->prepare('DELETE FROM group_members WHERE user_id = :user_id');
        $stmt->execute(['user_id' => $userId]);

        return $stmt->rowCount();
    }

    public static function removeMember(int $groupId, int $userId): void
    {
        // Le iscrizioni ai corsi restano: toglierle cancellerebbe progresso e
        // tentativi quiz gia' registrati.
        $stmt = Database::connection()->prepare(
            'DELETE FROM group_members WHERE group_id = :group_id AND user_id = :user_id'
        );
        $stmt->execute(['group_id' => $groupId, 'user_id' => $userId]);
    }

    /**
     * I gruppi a cui un corso e' assegnato, per il menu «Gruppo» dei suoi
     * report (26/12, `FiltroGruppo`).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function delCorso(int $courseId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT g.id, g.code, ' . self::NOME_STAFF . ' AS nome_staff
             FROM group_course_access gca
             INNER JOIN `groups` g ON g.id = gca.group_id
             WHERE gca.course_id = :c
             ORDER BY g.name, g.code, g.id'
        );
        $stmt->execute(['c' => $courseId]);

        return $stmt->fetchAll();
    }

    /**
     * I corsi assegnati a ciascuno dei gruppi dati (27/12, per la frase
     * sotto modulo e gruppo di un incontro).
     *
     * @param array<int, int> $groupIds
     * @return array<int, list<int>> chiave: id del gruppo
     */
    public static function corsiDi(array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }

        $corsi = [];

        foreach (Database::connection()->query(
            'SELECT group_id, course_id FROM group_course_access WHERE group_id IN (' . implode(',', array_map('intval', $groupIds)) . ')'
        )->fetchAll() as $r) {
            $corsi[(int) $r['group_id']][] = (int) $r['course_id'];
        }

        return $corsi;
    }

    /**
     * I gruppi di un corso in cui sta ciascuno studente, per i file scaricati
     * (27/12, `ColonneGruppo`). Chi non e' in nessuno non compare.
     *
     * @return array<int, list<array{nome: string, codice: string}>> chiave: id dello studente
     */
    public static function degliStudenti(int $courseId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT gm.user_id, g.name, g.code
             FROM group_course_access gca
             INNER JOIN `groups` g ON g.id = gca.group_id
             INNER JOIN group_members gm ON gm.group_id = g.id
             WHERE gca.course_id = :c
             ORDER BY g.name, g.code, g.id'
        );
        $stmt->execute(['c' => $courseId]);
        $gruppi = [];

        foreach ($stmt->fetchAll() as $r) {
            $gruppi[(int) $r['user_id']][] = ['nome' => (string) $r['name'], 'codice' => (string) $r['code']];
        }

        return $gruppi;
    }

    /**
     * Gli studenti iscritti a un corso che non sono in nessuno dei suoi
     * gruppi: chi si e' iscritto da solo, o e' stato iscritto a mano.
     *
     * @return array<int, int>
     */
    public static function iscrittiSenzaGruppo(int $courseId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT e.user_id
             FROM enrollments e
             INNER JOIN users u ON u.id = e.user_id AND u.role = 'studente'
             WHERE e.course_id = :c AND NOT EXISTS (
                   SELECT 1 FROM group_members gm
                   INNER JOIN group_course_access gca ON gca.group_id = gm.group_id AND gca.course_id = e.course_id
                   WHERE gm.user_id = e.user_id)"
        );
        $stmt->execute(['c' => $courseId]);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Gli studenti della scelta fatta nel menu «Gruppo»; null = tutti.
     *
     * @return int[]|null
     */
    public static function studentiDelFiltro(FiltroGruppo $filtro, int $courseId): ?array
    {
        if ($filtro->scelta() === null) {
            return null;
        }

        if ($filtro->senzaGruppo()) {
            return self::iscrittiSenzaGruppo($courseId);
        }

        $gruppi = $filtro->gruppiScelti();
        $stmt = Database::connection()->prepare(
            'SELECT DISTINCT user_id FROM group_members WHERE group_id IN (' . implode(',', array_fill(0, count($gruppi), '?')) . ')'
        );
        $stmt->execute($gruppi);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * I nomi dei gruppi a cui un corso e' assegnato, in ordine alfabetico
     * (06/11: un corso assegnato a un gruppo non diventa a pagamento).
     *
     * @return array<int, string>
     */
    public static function nomiPerCorso(int $courseId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::NOME_STAFF . '
             FROM group_course_access gca
             INNER JOIN `groups` g ON g.id = gca.group_id
             WHERE gca.course_id = :c
             ORDER BY g.name, g.code, g.id'
        );
        $stmt->execute(['c' => $courseId]);

        return array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function addCourse(int $groupId, int $courseId): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT IGNORE INTO group_course_access (group_id, course_id) VALUES (:group_id, :course_id)'
        );
        $stmt->execute(['group_id' => $groupId, 'course_id' => $courseId]);
    }

    public static function removeCourse(int $groupId, int $courseId): void
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM group_course_access WHERE group_id = :group_id AND course_id = :course_id'
        );
        $stmt->execute(['group_id' => $groupId, 'course_id' => $courseId]);
    }

    /**
     * @return int[] id degli utenti membri del gruppo
     */
    public static function memberIds(int $groupId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT user_id FROM group_members WHERE group_id = :group_id'
        );
        $stmt->execute(['group_id' => $groupId]);

        return array_map('intval', array_column($stmt->fetchAll(), 'user_id'));
    }

    /**
     * Gli studenti che il tutor puo' aggiungere al gruppo (26/10, interruttore
     * «Membri dei gruppi»): iscritti ad almeno un corso del gruppo, e in
     * nessun gruppo — questo compreso — che abbia uno dei corsi del gruppo.
     *
     * Fino al 29/10 bastava non avere un gruppo nel corso dell'iscrizione: uno
     * studente iscritto al corso A senza gruppo e al corso B nel gruppo di un
     * altro tutor entrava, e il perimetro (membri × corsi del gruppo) dava al
     * tutor anche i suoi dati del corso B (revisione del codice).
     *
     * @return array<int, array<string, mixed>> id, full_name, email
     */
    public static function candidati(int $groupId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT DISTINCT u.id, u.full_name, u.email
             FROM users u
             INNER JOIN enrollments e ON e.user_id = u.id
             INNER JOIN group_course_access gca ON gca.course_id = e.course_id AND gca.group_id = :g
             WHERE u.role = 'studente'
               AND NOT EXISTS (
                   SELECT 1 FROM group_members gm2
                   INNER JOIN group_course_access gca2 ON gca2.group_id = gm2.group_id
                   INNER JOIN group_course_access gca3 ON gca3.course_id = gca2.course_id AND gca3.group_id = :g2
                   WHERE gm2.user_id = u.id)
             ORDER BY u.full_name, u.email"
        );
        $stmt->execute(['g' => $groupId, 'g2' => $groupId]);

        return array_map(static fn (array $r): array => ['id' => (int) $r['id']] + $r, $stmt->fetchAll());
    }

    /**
     * @return int[] id dei corsi assegnati al gruppo
     */
    public static function courseIds(int $groupId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT course_id FROM group_course_access WHERE group_id = :group_id'
        );
        $stmt->execute(['group_id' => $groupId]);

        return array_map('intval', array_column($stmt->fetchAll(), 'course_id'));
    }

    /**
     * Gli id dei gruppi a cui un corso e' assegnato (il contrario di
     * `courseIds`).
     *
     * @return int[]
     */
    /** Di quanti gruppi una persona e' il tutor (18/12, l'avviso quando un tutor si disattiva). */
    public static function quantiComeTutor(int $userId): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM `groups` WHERE tutor_id = :id');
        $stmt->execute(['id' => $userId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * I nomi dei gruppi di un tutor, con il codice (01/01/2027, la conferma
     * prima di eliminarlo).
     *
     * @return list<string>
     */
    public static function nomiComeTutor(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::NOME_STAFF . ' AS nome FROM `groups` g WHERE g.tutor_id = :id ORDER BY g.name, g.code'
        );
        $stmt->execute(['id' => $userId]);

        return array_map('strval', array_column($stmt->fetchAll(), 'nome'));
    }

    /**
     * Un tutor che cambia ruolo non e' piu' il tutor dei suoi gruppi (18/12):
     * restano senza tutor, e l'Amministratore ne assegna uno nuovo. Torna
     * quanti erano.
     */
    public static function togliTutor(int $userId): int
    {
        $stmt = Database::connection()->prepare('UPDATE `groups` SET tutor_id = NULL WHERE tutor_id = :id');
        $stmt->execute(['id' => $userId]);

        return $stmt->rowCount();
    }

    public static function courseGroupIds(int $courseId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT group_id FROM group_course_access WHERE course_id = :course_id'
        );
        $stmt->execute(['course_id' => $courseId]);

        return array_map('intval', array_column($stmt->fetchAll(), 'group_id'));
    }
}
