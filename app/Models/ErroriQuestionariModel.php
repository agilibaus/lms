<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * «Questionari del corso» (26/12, Alessandro): per ogni questionario quanti
 * studenti l'hanno svolto e superato, e per ogni domanda quanti l'hanno
 * sbagliata e con quale errore piu' spesso.
 *
 * Conta solo il **primo tentativo** di ogni studente: i tentativi sono
 * illimitati, e dal secondo in poi il questionario si conosce gia'. Contandoli
 * tutti, le domande difficili sembrerebbero facili.
 *
 * I conti li fa il database, con poche query per corso qualunque sia il
 * numero degli studenti.
 */
final class ErroriQuestionariModel
{
    /** L'errore di chi, in una risposta multipla, ha scelto solo una parte delle giuste. */
    public const INCOMPLETA = 'Risposta incompleta';

    /**
     * I questionari del corso nell'ordine dei moduli, ciascuno con le sue
     * domande dalla piu' sbagliata. Le domande aperte non fanno punteggio:
     * se ne dice solo il numero.
     *
     * @param int[]|null $studenti gli studenti che chi guarda segue in questo corso (null = tutti)
     * @return array<int, array{titolo: string, h5p: bool, svolti: int, superati: int, aperte: int,
     *     domande: array<int, array{numero: int, testo: string, corrette: array<int, string>, risposte: int, errori: int, frequente: ?string, quanti: int}>}>
     */
    public static function delCorso(int $courseId, ?array $studenti): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT q.id, q.title, q.kind FROM quizzes q
             INNER JOIN modules m ON m.id = q.module_id
             WHERE m.course_id = :corso ORDER BY m.position, m.id, q.id'
        );
        $stmt->execute(['corso' => $courseId]);
        $questionari = $stmt->fetchAll();

        if ($questionari === []) {
            return [];
        }

        $in = implode(',', array_map(static fn (array $q): int => (int) $q['id'], $questionari));
        $primi = self::primiTentativi($courseId, $in, $studenti);

        $esiti = [];

        foreach ($pdo->query(
            "SELECT a.quiz_id, COUNT(*) AS svolti, SUM(a.passed) AS superati
               FROM ($primi) p INNER JOIN quiz_attempts a ON a.id = p.id
              GROUP BY a.quiz_id"
        ) as $r) {
            $esiti[(int) $r['quiz_id']] = ['svolti' => (int) $r['svolti'], 'superati' => (int) $r['superati']];
        }

        // Una riga per opzione scelta: si contano i tentativi, non le righe.
        // `con_sbagliata` e' chi ha scelto almeno un'opzione sbagliata; gli
        // altri errori sono risposte multiple incomplete.
        $conti = [];

        foreach ($pdo->query(
            "SELECT r.question_id, COUNT(DISTINCT r.attempt_id) AS risposte,
                    COUNT(DISTINCT CASE WHEN r.is_correct = 0 THEN r.attempt_id END) AS errori,
                    COUNT(DISTINCT CASE WHEN r.is_correct = 0 AND o.is_correct = 0 THEN r.attempt_id END) AS con_sbagliata
               FROM ($primi) p INNER JOIN quiz_attempt_answers r ON r.attempt_id = p.id
               LEFT JOIN quiz_options o ON o.id = r.selected_option_id
              GROUP BY r.question_id"
        ) as $r) {
            $conti[(int) $r['question_id']] = $r;
        }

        $scelte = [];

        foreach ($pdo->query(
            "SELECT o.id, COUNT(*) AS quanti
               FROM ($primi) p INNER JOIN quiz_attempt_answers r ON r.attempt_id = p.id
              INNER JOIN quiz_options o ON o.id = r.selected_option_id
              WHERE o.is_correct = 0
              GROUP BY o.id"
        ) as $r) {
            $scelte[(int) $r['id']] = (int) $r['quanti'];
        }

        $domande = $pdo->query(
            "SELECT id, quiz_id, question_text, question_type FROM quiz_questions
              WHERE quiz_id IN ($in) ORDER BY quiz_id, position, id"
        )->fetchAll();
        $opzioni = QuizOptionModel::forQuestions(array_map(static fn (array $d): int => (int) $d['id'], $domande), true);
        $numero = [];
        $aperte = [];
        $perQuestionario = [];

        foreach ($domande as $d) {
            $id = (int) $d['id'];
            $quiz = (int) $d['quiz_id'];
            $numero[$quiz] = ($numero[$quiz] ?? 0) + 1;

            if ($d['question_type'] === 'open') {
                $aperte[$quiz] = ($aperte[$quiz] ?? 0) + 1;
                continue;
            }

            $errori = (int) ($conti[$id]['errori'] ?? 0);
            $frequente = null;
            $quanti = 0;
            $corrette = [];

            foreach ($opzioni[$id] as $o) {
                if ((int) $o['is_correct'] === 1) {
                    $corrette[] = (string) $o['option_text'];
                } elseif (($scelte[(int) $o['id']] ?? 0) > $quanti) {
                    $quanti = $scelte[(int) $o['id']];
                    $frequente = (string) $o['option_text'];
                }
            }

            $incomplete = $errori - (int) ($conti[$id]['con_sbagliata'] ?? 0);

            if ($incomplete > $quanti) {
                $quanti = $incomplete;
                $frequente = self::INCOMPLETA;
            }

            $perQuestionario[$quiz][] = [
                'numero' => $numero[$quiz],
                'testo' => (string) $d['question_text'],
                'corrette' => $corrette,
                'risposte' => (int) ($conti[$id]['risposte'] ?? 0),
                'errori' => $errori,
                'frequente' => $frequente,
                'quanti' => $quanti,
            ];
        }

        $elenco = [];

        foreach ($questionari as $q) {
            $id = (int) $q['id'];
            $sue = $perQuestionario[$id] ?? [];
            // A parita' di errori resta l'ordine del questionario.
            usort($sue, static fn (array $a, array $b): int
                => $b['errori'] * max(1, $a['risposte']) <=> $a['errori'] * max(1, $b['risposte']));
            $elenco[] = [
                'titolo' => (string) $q['title'],
                'h5p' => $q['kind'] === 'h5p',
                'svolti' => $esiti[$id]['svolti'] ?? 0,
                'superati' => $esiti[$id]['superati'] ?? 0,
                'aperte' => $aperte[$id] ?? 0,
                'domande' => $sue,
            ];
        }

        return $elenco;
    }

    /**
     * La query dei primi tentativi degli iscritti: l'id cresce con il tempo,
     * quindi il primo e' il piu' piccolo.
     *
     * @param string $questionari gli id dei questionari, separati da virgola
     * @param int[]|null $studenti
     */
    private static function primiTentativi(int $courseId, string $questionari, ?array $studenti): string
    {
        $filtro = $studenti === null
            ? ''
            : ' AND a.user_id IN (' . implode(',', $studenti === [] ? [0] : array_map('intval', $studenti)) . ')';

        return "SELECT MIN(a.id) AS id FROM quiz_attempts a
                 INNER JOIN enrollments e ON e.user_id = a.user_id AND e.course_id = {$courseId}
                 WHERE a.quiz_id IN ({$questionari}){$filtro}
                 GROUP BY a.quiz_id, a.user_id";
    }
}
