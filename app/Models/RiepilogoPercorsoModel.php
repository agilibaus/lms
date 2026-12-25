<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * I dati di «Il tuo percorso» (18/12, Alessandro): il riepilogo da leggere
 * di un corso dello studente, in PDF. Le cinque parti: scheda anagrafica,
 * riepilogo del corso, stato di completamento (moduli, lezioni, incontri),
 * risultati e valutazioni, attestati.
 *
 * I numeri sono gli stessi del report dello studente: i corsi da
 * `ReportModel::studentDetail`, i questionari da
 * `QuizAttemptModel::summaryForUserAndCourse`, gli incontri da
 * `LiveSessionModel::forUserWithAttendance` con `delCorso`. Qui si
 * aggiungono solo la scheda, i moduli e i gruppi.
 */
class RiepilogoPercorsoModel
{
    /** Quanti corsi ha lo studente: senza, «Scarica il tuo percorso» non c'e'. */
    public static function quantiCorsi(int $userId): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM enrollments WHERE user_id = :u');
        $stmt->execute(['u' => $userId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * La scheda anagrafica: nome, cognome, email, registrazione. Telefono,
     * citta' e presentazione no: stanno in «Scarica i tuoi dati».
     *
     * @return array{first_name: string, last_name: string, email: string, created_at: string}|null
     */
    public static function scheda(int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT first_name, last_name, email, created_at FROM users WHERE id = :u'
        );
        $stmt->execute(['u' => $userId]);
        $riga = $stmt->fetch();

        return $riga === false ? null : $riga;
    }

    /**
     * I moduli del corso nell'ordine del corso, con le lezioni fatte dallo
     * studente su quelle del modulo.
     *
     * @return array<int, array{title: string, is_final: int, lezioni: int, fatte: int}>
     */
    public static function moduli(int $userId, int $courseId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.title, m.is_final,
                    COUNT(l.id) AS lezioni,
                    COUNT(lp.id) AS fatte
               FROM modules m
               LEFT JOIN lessons l ON l.module_id = m.id
               LEFT JOIN lesson_progress lp ON lp.lesson_id = l.id AND lp.user_id = :u
              WHERE m.course_id = :c
              GROUP BY m.id, m.title, m.is_final, m.position
              ORDER BY m.position, m.id'
        );
        $stmt->execute(['u' => $userId, 'c' => $courseId]);

        return array_map(static fn (array $r): array => [
            'title' => (string) $r['title'],
            'is_final' => (int) $r['is_final'],
            'lezioni' => (int) $r['lezioni'],
            'fatte' => (int) $r['fatte'],
        ], $stmt->fetchAll());
    }

    /**
     * I gruppi dello studente a cui il corso e' assegnato, con il tutor.
     *
     * @return array<int, array{name: string, tutor: string|null}>
     */
    public static function gruppi(int $userId, int $courseId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT g.name, t.full_name AS tutor
               FROM group_members gm
               INNER JOIN `groups` g ON g.id = gm.group_id
               INNER JOIN group_course_access a ON a.group_id = g.id AND a.course_id = :c
               LEFT JOIN users t ON t.id = g.tutor_id
              WHERE gm.user_id = :u
              ORDER BY g.name, g.id'
        );
        $stmt->execute(['u' => $userId, 'c' => $courseId]);

        return $stmt->fetchAll();
    }
}
