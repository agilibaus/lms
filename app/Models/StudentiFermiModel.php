<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\StudentiFermi;

/**
 * I dati di «Studenti fermi» (20/10): le iscrizioni non completate degli
 * studenti e, per ciascuna, l'ultima attivita' nel corso. Le regole stanno
 * in `App\Core\StudentiFermi`.
 */
final class StudentiFermiModel
{
    /**
     * Gli studenti fermi da almeno `$soglia` giorni, dal piu' fermo.
     *
     * @param int[]|null $studentIds il perimetro di chi guarda (null = tutti)
     * @return list<array<string, mixed>>
     */
    public static function elenco(int $soglia, ?array $studentIds, ?\DateTimeImmutable $adesso = null): array
    {
        $adesso ??= new \DateTimeImmutable('now');

        if ($studentIds === []) {
            return [];
        }

        $pdo = Database::connection();
        $filtro = $studentIds === null ? '' : ' AND u.id IN (' . implode(',', array_map('intval', $studentIds)) . ')';

        $iscrizioni = $pdo->query(
            "SELECT e.user_id, e.course_id, e.enrolled_at, e.progress_pct, e.last_visit_at,
                    u.full_name, u.email, u.last_seen_at, c.title AS course_title
               FROM enrollments e
               JOIN users u ON u.id = e.user_id
               JOIN courses c ON c.id = e.course_id
              WHERE e.completed_at IS NULL AND u.role = 'studente' AND u.is_active = 1" . $filtro
            // Chi ha finito tutto e aspetta solo un incontro ancora da fare
            // non e' fermo (27/12). Chi ne ha perso uno si': va sentito.
            . ' AND NOT (' . IncontriPrevistiModel::previsti() . ' IS NOT NULL AND ' . IncontriPrevistiModel::persi() . ' = 0 AND '
            . EnrollmentModel::senzaIncontri() . ')'
        )->fetchAll();

        if ($iscrizioni === []) {
            return [];
        }

        $ultime = self::ultimeAttivita($studentIds === null ? null : array_map('intval', $studentIds));
        $gruppi = self::gruppi($filtro);
        $righe = [];

        foreach ($iscrizioni as $i) {
            $chiave = (int) $i['user_id'] . '-' . (int) $i['course_id'];
            $ultima = $ultime[$chiave] ?? null;
            $v = StudentiFermi::valuta(
                $ultima['at'] ?? null,
                (string) $i['enrolled_at'],
                $i['last_visit_at'] !== null ? (string) $i['last_visit_at'] : null,
                $soglia,
                $adesso
            );

            if (!$v['fermo']) {
                continue;
            }

            $celle = $gruppi[$chiave] ?? [];
            $suoiGruppi = array_column($celle, 'intero');

            // Oltre a quello che si mostra, i campi su cui si ordina
            // (`Ordinamento`): il nome del gruppo come testo, lo stato come
            // numero nell'ordine mai → entra → esce.
            $righe[] = $i + [
                'giorni' => $v['giorni'],
                'stato' => $v['stato'],
                'stato_ordine' => StudentiFermi::ordineStato($v['stato']),
                'iscritto_giorni' => StudentiFermi::giorni((string) $i['enrolled_at'], $adesso),
                'ultima_at' => $ultima['at'] ?? null,
                'ultima_cosa' => $ultima === null ? null : StudentiFermi::descrivi($ultima['tipo'], (string) $ultima['titolo']),
                'gruppi' => $suoiGruppi,
                // Nome e codice divisi, per il file scaricato (27/12).
                'gruppi_celle' => $celle,
                'gruppo_nome' => implode(', ', $suoiGruppi),
                'visita_giorni' => $i['last_visit_at'] === null ? null : StudentiFermi::giorni((string) $i['last_visit_at'], $adesso),
            ];
        }

        usort($righe, static fn (array $a, array $b): int
            => [$b['giorni'], $a['full_name']] <=> [$a['giorni'], $b['full_name']]);

        return $righe;
    }

    /**
     * L'ultima attivita' di ogni studente in ogni corso: chiave
     * «utente-corso». Tutte le attivita' che lasciano una data, in una
     * query sola: ogni ramo tiene solo gli studenti dati e la piu' recente
     * per studente e corso, scritta come «data|priorita'|tipo|titolo» cosi'
     * che MAX la scelga; a parita' di data vince il ramo che viene prima.
     *
     * @param int[]|null $studenti null: tutti
     * @return array<string, array{at: string, tipo: string, titolo: string}>
     */
    private static function ultimeAttivita(?array $studenti): array
    {
        $di = static fn (string $colonna): string => $studenti === null ? '' : " AND {$colonna} IN (" . implode(',', array_map('intval', $studenti)) . ')';
        // Tipo e titolo in una collazione sola: le tabelle non l'hanno tutte
        // uguale, e una UNION fra collazioni diverse non si fa.
        $voce = static fn (string $at, int $priorita, string $tipo, string $titolo): string
            => "MAX(CONCAT(CONVERT(DATE_FORMAT({$at}, '%Y-%m-%d %H:%i:%s') USING utf8mb4) COLLATE utf8mb4_unicode_ci, '|{$priorita}|{$tipo}|', CONVERT({$titolo} USING utf8mb4) COLLATE utf8mb4_unicode_ci))";

        $sql = 'SELECT user_id, course_id, MAX(ultima) AS ultima FROM (
                    SELECT lp.user_id, m.course_id, ' . $voce('lp.completed_at', 7, 'lezione', 'l.title') . ' AS ultima
                      FROM lesson_progress lp JOIN lessons l ON l.id = lp.lesson_id JOIN modules m ON m.id = l.module_id
                     WHERE lp.completed_at IS NOT NULL' . $di('lp.user_id') . ' GROUP BY lp.user_id, m.course_id
                    UNION ALL
                    SELECT v.user_id, m.course_id, ' . $voce('v.updated_at', 6, 'video', 'l.title') . '
                      FROM lesson_video_progress v JOIN lessons l ON l.id = v.lesson_id JOIN modules m ON m.id = l.module_id
                     WHERE v.updated_at IS NOT NULL' . $di('v.user_id') . ' GROUP BY v.user_id, m.course_id
                    UNION ALL
                    SELECT a.user_id, m.course_id, ' . $voce('a.attempted_at', 5, 'questionario', 'q.title') . '
                      FROM quiz_attempts a JOIN quizzes q ON q.id = a.quiz_id JOIN modules m ON m.id = q.module_id
                     WHERE a.attempted_at IS NOT NULL' . $di('a.user_id') . ' GROUP BY a.user_id, m.course_id
                    UNION ALL
                    SELECT la.user_id, m.course_id, ' . $voce('la.joined_at', 4, 'incontro', 's.title') . '
                      FROM live_session_attendance la JOIN live_sessions s ON s.id = la.session_id JOIN modules m ON m.id = s.module_id
                     WHERE la.joined_at IS NOT NULL' . $di('la.user_id') . ' GROUP BY la.user_id, m.course_id
                    UNION ALL
                    SELECT cq.student_id, cq.course_id, ' . $voce('cq.created_at', 3, 'domanda', "''") . '
                      FROM course_questions cq
                     WHERE cq.created_at IS NOT NULL' . $di('cq.student_id') . ' GROUP BY cq.student_id, cq.course_id
                    UNION ALL
                    SELECT r.author_id, r.course_id, ' . $voce('r.created_at', 2, 'risorsa', 'r.title') . '
                      FROM board_resources r
                     WHERE r.created_at IS NOT NULL' . $di('r.author_id') . ' GROUP BY r.author_id, r.course_id
                    UNION ALL
                    SELECT bu.user_id, r.course_id, ' . $voce('bu.created_at', 1, 'racconto', 'r.title') . '
                      FROM board_uses bu JOIN board_resources r ON r.id = bu.resource_id
                     WHERE bu.created_at IS NOT NULL' . $di('bu.user_id') . ' GROUP BY bu.user_id, r.course_id
                ) x GROUP BY user_id, course_id';

        $ultime = [];

        foreach (Database::connection()->query($sql) as $r) {
            [$at, , $tipo, $titolo] = explode('|', (string) $r['ultima'], 4);
            $ultime[(int) $r['user_id'] . '-' . (int) $r['course_id']] = ['at' => $at, 'tipo' => $tipo, 'titolo' => $titolo];
        }

        return $ultime;
    }

    /**
     * I gruppi di ogni studente a cui il corso e' assegnato: chiave
     * «utente-corso».
     *
     * @return array<string, list<array{nome: string, codice: string, intero: string}>>
     */
    private static function gruppi(string $filtro): array
    {
        $sql = 'SELECT gm.user_id, gca.course_id, g.name, g.code, ' . GroupModel::NOME_STAFF . ' AS nome_staff
                  FROM group_members gm
                  JOIN group_course_access gca ON gca.group_id = gm.group_id
                  JOIN `groups` g ON g.id = gm.group_id
                  JOIN users u ON u.id = gm.user_id
                 WHERE 1' . $filtro . ' ORDER BY g.name, g.code, g.id';
        $gruppi = [];

        foreach (Database::connection()->query($sql) as $r) {
            $gruppi[(int) $r['user_id'] . '-' . (int) $r['course_id']][] = ['nome' => (string) $r['name'], 'codice' => (string) $r['code'], 'intero' => (string) $r['nome_staff']];
        }

        return $gruppi;
    }
}
