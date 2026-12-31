<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Accesso dati per la tabella `enrollments`.
 */
class EnrollmentModel
{
    public static function find(int $userId, int $courseId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM enrollments WHERE user_id = :user_id AND course_id = :course_id LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId, 'course_id' => $courseId]);
        $enrollment = $stmt->fetch();

        return $enrollment ?: null;
    }

    /**
     * Che cosa serve per aver completato un corso (25/12, Alessandro), come
     * condizione SQL sull'iscrizione `$e`. Una regola sola, per il
     * «completato» e per l'attestato:
     *
     *   - il corso ha delle lezioni, e lo studente le ha fatte tutte;
     *   - ha superato i questionari che contano: tutti, verifica finale
     *     compresa, se il corso e' completato con i 'questionari'; solo gli
     *     obbligatori se bastano le 'lezioni' (`courses.completato_con`);
     *   - e' stato presente a tutti gli incontri dal vivo, se nel corso
     *     contano (27/12, `IncontriCorsoModel`).
     */
    public static function requisiti(string $e = 'e'): string
    {
        return '(' . self::senzaIncontri($e) . ' AND (NOT ' . IncontriCorsoModel::contano($e) . ' OR '
            . IncontriCorsoModel::fatti($e) . ' >= ' . IncontriCorsoModel::totale($e) . '))';
    }

    /** I requisiti di lezioni e questionari: con questi, puo' mancare solo un incontro. */
    public static function senzaIncontri(string $e = 'e'): string
    {
        return "(EXISTS (SELECT 1 FROM lessons l_r INNER JOIN modules m_r ON m_r.id = l_r.module_id
                          WHERE m_r.course_id = {$e}.course_id)
                 AND NOT EXISTS (SELECT 1 FROM lessons l_r INNER JOIN modules m_r ON m_r.id = l_r.module_id
                                  WHERE m_r.course_id = {$e}.course_id
                                    AND NOT EXISTS (SELECT 1 FROM lesson_progress p_r
                                                     WHERE p_r.lesson_id = l_r.id AND p_r.user_id = {$e}.user_id))
                 AND NOT EXISTS (SELECT 1 FROM quizzes q_r INNER JOIN modules m_r ON m_r.id = q_r.module_id
                                  INNER JOIN courses c_r ON c_r.id = m_r.course_id
                                  WHERE m_r.course_id = {$e}.course_id
                                    AND (c_r.completato_con = 'questionari' OR m_r.quiz_required = 1)
                                    AND NOT EXISTS (SELECT 1 FROM quiz_attempts a_r
                                                     WHERE a_r.quiz_id = q_r.id AND a_r.user_id = {$e}.user_id
                                                       AND a_r.passed = 1)))";
    }

    /** Vero se l'iscritto ha adesso quello che serve per completare il corso; `$incontri` falso: senza guardare gli incontri. */
    public static function haIRequisiti(int $userId, int $courseId, bool $incontri = true): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM enrollments e WHERE e.user_id = :user_id AND e.course_id = :course_id AND '
            . ($incontri ? self::requisiti() : self::senzaIncontri())
        );
        $stmt->execute(['user_id' => $userId, 'course_id' => $courseId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Segna come completato il corso a chi adesso ha i requisiti: a uno
     * studente, dopo una lezione o un questionario, o a tutti gli iscritti
     * quando cambia il corso o cambiano i voti. Chi l'ha gia' completato
     * tiene la sua data.
     *
     * IL «COMPLETATO» RESTA (17/11, Alessandro, come nella maggior parte
     * degli LMS): chi ha finito il corso resta completato anche se dopo si
     * aggiunge una lezione e la percentuale scende. Fino al 17/11 completed_at
     * si azzerava appena la percentuale tornava sotto il 100%.
     */
    public static function segnaCompletato(int $courseId, ?int $userId = null): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE enrollments e SET e.completed_at = NOW()
             WHERE e.course_id = :course_id AND e.completed_at IS NULL'
            . ($userId === null ? '' : ' AND e.user_id = :user_id')
            . ' AND ' . self::requisiti()
        );
        $stmt->execute(['course_id' => $courseId] + ($userId === null ? [] : ['user_id' => $userId]));
    }

    /**
     * Ricalcola l'avanzamento degli iscritti di un corso, o di uno solo
     * (17/11, la seconda lista della revisione, voce 5). Lo chiamano la
     * lezione appena completata, i modelli quando il numero delle lezioni
     * del corso cambia (una lezione creata o eliminata, un modulo
     * eliminato), e dal 27/12 gli incontri e le presenze.
     *
     * Il conto: lezioni fatte su lezioni del corso, piu' gli incontri fatti
     * su quelli in calendario se nel corso contano (27/12, Alessandro). Due
     * decimali, 0 se il corso non ha lezioni. Il «completato» resta a chi
     * l'aveva (vedi `segnaCompletato`); chi ha tutto perche' si e' tolta la
     * lezione che gli mancava lo diventa adesso. I certificati non si
     * toccano: quelli emessi restano, e quello di chi diventa idoneo lo
     * emette la pagina del corso alla prossima visita, o `bin/avvisi` nei
     * corsi in cui gli incontri contano.
     */
    public static function ricalcolaAvanzamentoCorso(int $courseId, ?int $userId = null): void
    {
        $pdo = Database::connection();

        $totale = $pdo->prepare(
            'SELECT COUNT(*) FROM lessons l INNER JOIN modules m ON m.id = l.module_id WHERE m.course_id = :course_id'
        );
        $totale->execute(['course_id' => $courseId]);
        $lezioni = (int) $totale->fetchColumn();

        $stmt = $pdo->prepare(
            'UPDATE enrollments e
             LEFT JOIN (SELECT lp.user_id, COUNT(*) AS fatte
                          FROM lesson_progress lp
                          INNER JOIN lessons l ON l.id = lp.lesson_id
                          INNER JOIN modules m ON m.id = l.module_id
                         WHERE m.course_id = :corso_fatte
                         GROUP BY lp.user_id) f ON f.user_id = e.user_id
             SET e.progress_pct = IF(:lezioni > 0, ROUND(100 * (COALESCE(f.fatte, 0) + '
            . 'IF(' . IncontriCorsoModel::contano() . ', ' . IncontriCorsoModel::fatti() . ', 0))'
            . ' / (:lezioni_div + COALESCE(' . IncontriCorsoModel::totale() . ', 0)), 2), 0)
             WHERE e.course_id = :course_id' . ($userId === null ? '' : ' AND e.user_id = :user_id')
        );
        $stmt->execute([
            'corso_fatte' => $courseId,
            'lezioni' => $lezioni,
            'lezioni_div' => $lezioni,
            'course_id' => $courseId,
        ] + ($userId === null ? [] : ['user_id' => $userId]));

        self::segnaCompletato($courseId, $userId);
    }

    /**
     * Ricalcola i corsi in cui gli incontri contano (27/12): quelli dati, dopo un
     * incontro creato, spostato o eliminato, o tutti, a ogni giro di
     * `bin/avvisi`. Un incontro finisce da solo, senza che nessuno prema
     * niente: e' il giro che lo fa contare.
     *
     * @param list<int>|null $courseIds
     */
    public static function ricalcolaConIncontri(?array $courseIds = null): void
    {
        $corsi = Database::connection()->query('SELECT id FROM courses WHERE incontri_contano = 1')
            ->fetchAll(\PDO::FETCH_COLUMN);

        foreach (array_map('intval', $corsi) as $id) {
            if ($courseIds === null || in_array($id, $courseIds, true)) {
                self::ricalcolaAvanzamentoCorso($id);
            }
        }
    }

    /**
     * Gli attestati da emettere: nei corsi in cui gli incontri contano
     * (27/12), e a chi ha finito un corso quando l'attestato non c'era e ora
     * c'e' (31/12). Chi ha i requisiti e non ne ha mai avuto uno: uno revocato non torna
     * da solo (`CertificateService::issueIfEligible`).
     *
     * @return list<array{user_id: int, course_id: int, email: string, course_title: string}>
     */
    public static function attestatiDaEmettere(int $quanti): array
    {
        return array_values(Database::connection()->query(
            "SELECT e.user_id, e.course_id, u.email, c.title AS course_title
             FROM enrollments e
             INNER JOIN courses c ON c.id = e.course_id AND c.rilascia_attestato = 1
                    AND (c.incontri_contano = 1 OR e.avviso_completato = 'senza')
             INNER JOIN users u ON u.id = e.user_id AND u.role = 'studente'
             LEFT JOIN certificates ce ON ce.user_id = e.user_id AND ce.course_id = e.course_id
             WHERE ce.id IS NULL AND " . self::requisiti() . '
             ORDER BY e.id
             LIMIT ' . max(1, $quanti)
        )->fetchAll());
    }

    /**
     * Chi ha completato un corso senza attestato (31/12) e non ha ancora
     * avuto l'email «Corso completato»: la fine arriva anche da sola, con
     * l'ultimo incontro o con una lezione tolta.
     *
     * @return list<array{user_id: int, course_id: int, email: string, course_title: string}>
     */
    public static function completatiDaAvvisare(int $quanti): array
    {
        return array_values(Database::connection()->query(
            "SELECT e.user_id, e.course_id, u.email, c.title AS course_title
             FROM enrollments e
             INNER JOIN courses c ON c.id = e.course_id AND c.rilascia_attestato = 0
             INNER JOIN users u ON u.id = e.user_id AND u.role = 'studente'
             WHERE e.completed_at IS NOT NULL AND e.avviso_completato IS NULL
             ORDER BY e.id
             LIMIT " . max(1, $quanti)
        )->fetchAll());
    }

    /**
     * Prende in carico l'email «Corso completato» senza attestato: vero solo
     * la prima volta, e solo a corso completato. Prima la riga, poi
     * l'email, come `prendiConferma`.
     */
    public static function prendiAvvisoCompletato(int $userId, int $courseId): bool
    {
        $stmt = Database::connection()->prepare(
            "UPDATE enrollments SET avviso_completato = 'senza'
             WHERE user_id = :user_id AND course_id = :course_id
               AND completed_at IS NOT NULL AND avviso_completato IS NULL"
        );
        $stmt->execute(['user_id' => $userId, 'course_id' => $courseId]);

        return $stmt->rowCount() === 1;
    }

    /** L'attestato e' stato emesso, e la sua email con lui: quella senza non serve piu'. */
    public static function segnaAvvisoAttestato(int $userId, int $courseId): void
    {
        Database::connection()->prepare(
            "UPDATE enrollments SET avviso_completato = 'attestato' WHERE user_id = :user_id AND course_id = :course_id"
        )->execute(['user_id' => $userId, 'course_id' => $courseId]);
    }

    /**
     * Iscrive un utente a un corso (idempotente: una seconda chiamata non
     * azzera il progresso gia' registrato).
     *
     * `$conferma`: l'iscrizione la fa lo staff, e l'«Iscrizione confermata»
     * resta in coda per `bin/avvisi` (12/10). Non per chi e' ancora nella
     * coda degli inviti: a lui arriva «Il tuo accesso», e il corso lo trova
     * entrando.
     */
    public static function enroll(int $userId, int $courseId, bool $conferma = false): void
    {
        self::enrollMany([$userId], [$courseId], $conferma);
    }

    /**
     * Iscrive piu' utenti a piu' corsi (usata quando un corso viene assegnato
     * a un gruppo o quando un utente entra in un gruppo).
     *
     * Solo ai corsi pubblicati (06/11, Alessandro): una bozza e' un corso non
     * ancora finito, e nessuno vi e' iscritto. I corsi in bozza fra quelli
     * passati si saltano, qualunque sia la strada (a mano, gruppo, ingresso
     * in un gruppo, importazione): i membri dei gruppi a cui la bozza e'
     * assegnata li iscrive la pubblicazione (`iscriviAllaPubblicazione()`).
     *
     * Solo gli studenti (13/11, Alessandro): lo staff non e' mai iscritto a
     * un corso, qualunque sia la strada (catalogo, a mano, gruppo,
     * pubblicazione, Stripe). Le iscrizioni di uno studente diventato staff
     * restano: sono la sua storia di studente.
     *
     * @param int[] $userIds
     * @param int[] $courseIds
     * @param bool $conferma come in `enroll()`
     * @return int numero di iscrizioni effettivamente create
     */
    public static function enrollMany(array $userIds, array $courseIds, bool $conferma = false): int
    {
        if ($userIds === [] || $courseIds === []) {
            return 0;
        }

        // Una riga che c'e' gia' resta com'e' (INSERT IGNORE): chi era
        // iscritto non riceve una seconda conferma.
        $stmt = Database::connection()->prepare(
            'INSERT IGNORE INTO enrollments (user_id, course_id, confirmation_pending)
             SELECT u.id, c.id, IF(:conferma = 1 AND u.invite_pending = 0, 1, 0)
             FROM users u
             INNER JOIN courses c ON c.id = :course_id AND c.is_published = 1
             WHERE u.id = :user_id AND u.role = \'studente\''
        );

        $created = 0;

        foreach ($userIds as $userId) {
            foreach ($courseIds as $courseId) {
                $stmt->execute(['user_id' => (int) $userId, 'course_id' => (int) $courseId, 'conferma' => $conferma ? 1 : 0]);
                $created += $stmt->rowCount();
            }
        }

        return $created;
    }

    /**
     * Alla pubblicazione di un corso (06/11): iscrive i membri dei gruppi a
     * cui e' assegnato, con l'«Iscrizione confermata» in coda per
     * `bin/avvisi`. Torna quanti sono stati iscritti.
     */
    public static function iscriviAllaPubblicazione(int $courseId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT DISTINCT gm.user_id
             FROM group_course_access gca
             INNER JOIN group_members gm ON gm.group_id = gca.group_id
             WHERE gca.course_id = :c'
        );
        $stmt->execute(['c' => $courseId]);

        return self::enrollMany(array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN)), [$courseId], true);
    }

    /** Quanti iscritti ha un corso (06/11: un corso con iscritti non torna in bozza). */
    public static function quantiNelCorso(int $courseId): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM enrollments WHERE course_id = :c');
        $stmt->execute(['c' => $courseId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Le «Iscrizione confermata» da mandare: chi e' attivo, studente, non in
     * coda inviti, in un corso pubblicato. (Dal 06/11 una bozza non ha
     * iscritti: il filtro sul corso pubblicato resta come difesa.)
     *
     * @return array<int, array{id: int, email: string, full_name: string, first_name: ?string, course_id: int, course_title: string}>
     */
    public static function conferme(int $quante): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT e.id, u.email, u.full_name, u.first_name, c.id AS course_id, c.title AS course_title
             FROM enrollments e
             INNER JOIN users u ON u.id = e.user_id
             INNER JOIN courses c ON c.id = e.course_id
             WHERE e.confirmation_pending = 1
               AND u.is_active = 1 AND u.role = 'studente' AND u.invite_pending = 0
               AND c.is_published = 1
             ORDER BY e.id
             LIMIT " . max(1, $quante)
        );
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Prende in carico una conferma: la toglie dalla coda e dice se e'
     * riuscito. Prima la riga, poi l'email, come per i moduli: due giri
     * sovrapposti non mandano la stessa email due volte.
     */
    public static function prendiConferma(int $enrollmentId): bool
    {
        $stmt = Database::connection()->prepare(
            'UPDATE enrollments SET confirmation_pending = 0 WHERE id = :id AND confirmation_pending = 1'
        );
        $stmt->execute(['id' => $enrollmentId]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Rimuove un'iscrizione: cancella anche progresso e certificato del corso
     * (FK ON DELETE CASCADE), quindi va confermata esplicitamente nel pannello.
     */
    public static function remove(int $userId, int $courseId): void
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM enrollments WHERE user_id = :user_id AND course_id = :course_id'
        );
        $stmt->execute(['user_id' => $userId, 'course_id' => $courseId]);
    }

    /**
     * Iscritti a un corso, con dati utente (pannello di gestione corso).
     */
    public static function forCourse(int $courseId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.id AS user_id, u.full_name, u.email, u.role, u.is_active,
                    e.enrolled_at, e.progress_pct, e.completed_at
             FROM enrollments e
             INNER JOIN users u ON u.id = e.user_id
             WHERE e.course_id = :course_id
             ORDER BY u.full_name, u.email'
        );
        $stmt->execute(['course_id' => $courseId]);

        return $stmt->fetchAll();
    }
}
