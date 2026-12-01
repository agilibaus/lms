<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Accesso dati per la tabella `quiz_options`.
 */
class QuizOptionModel
{
    /**
     * Opzioni complete (incluso is_correct) — solo per admin/tutor in fase di modifica
     * o per la correzione lato server. Da non passare mai alle view dello studente.
     */
    public static function forQuestion(int $questionId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, question_id, option_text, is_correct, position
             FROM quiz_options WHERE question_id = :question_id ORDER BY position, id'
        );
        $stmt->execute(['question_id' => $questionId]);

        return $stmt->fetchAll();
    }

    /**
     * Opzioni senza il flag della risposta corretta — usate nella view di svolgimento
     * del quiz, cosi' la soluzione non finisce mai nell'HTML servito allo studente.
     */
    public static function forQuestionWithoutAnswers(int $questionId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, question_id, option_text, position
             FROM quiz_options WHERE question_id = :question_id ORDER BY position, id'
        );
        $stmt->execute(['question_id' => $questionId]);

        return $stmt->fetchAll();
    }

    /**
     * Le opzioni di più domande in una query, per domanda: come
     * forQuestion() (con is_correct) o forQuestionWithoutAnswers() (senza).
     * Ogni domanda c'e', anche senza opzioni.
     *
     * @param int[] $questionIds
     * @return array<int, list<array<string, mixed>>>
     */
    public static function forQuestions(array $questionIds, bool $conRisposte): array
    {
        $per = array_fill_keys(array_map('intval', $questionIds), []);
        if ($per === []) {
            return [];
        }

        $segnaposti = implode(',', array_fill(0, count($per), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT id, question_id, option_text, ' . ($conRisposte ? 'is_correct, ' : '') . "position
             FROM quiz_options WHERE question_id IN ($segnaposti) ORDER BY position, id"
        );
        $stmt->execute(array_keys($per));
        foreach ($stmt->fetchAll() as $opzione) {
            $per[(int) $opzione['question_id']][] = $opzione;
        }

        return $per;
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM quiz_options WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $option = $stmt->fetch();

        return $option ?: null;
    }

    /**
     * Gli id di **tutte** le opzioni corrette di una domanda.
     *
     * Tutte, non la prima: la scelta multipla ne ha piu' d'una, e prendendo
     * solo la prima il confronto «tutto o niente» direbbe sbagliato a chi ha
     * risposto bene.
     *
     * @return list<int>
     */
    public static function correctIdsForQuestion(int $questionId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM quiz_options
             WHERE question_id = :question_id AND is_correct = 1
             ORDER BY position, id'
        );
        $stmt->execute(['question_id' => $questionId]);

        return array_values(array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN)));
    }

    /**
     * Le opzioni corrette di tutte le domande di un questionario, per
     * domanda (16/11, il ricalcolo dei voti).
     *
     * @return array<int, list<int>>
     */
    public static function correctIdsForQuiz(int $quizId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT o.question_id, o.id
             FROM quiz_options o
             INNER JOIN quiz_questions q ON q.id = o.question_id
             WHERE q.quiz_id = :quiz_id AND o.is_correct = 1
             ORDER BY o.question_id, o.position, o.id'
        );
        $stmt->execute(['quiz_id' => $quizId]);

        $corrette = [];

        foreach ($stmt->fetchAll() as $riga) {
            $corrette[(int) $riga['question_id']][] = (int) $riga['id'];
        }

        return $corrette;
    }

    /**
     * Allinea le opzioni di una domanda a quelle inviate dal form.
     *
     * Le righe esistenti vengono aggiornate in posizione invece di essere
     * ricreate: `quiz_attempt_answers` punta a `quiz_options`, e cancellare
     * e reinserire farebbe perdere il collegamento fra le risposte gia' date
     * dagli studenti e il testo che avevano scelto. Dal 01/10 quella chiave
     * e' ON DELETE SET NULL invece di CASCADE, quindi la riga della risposta
     * sopravvive comunque, ma resterebbe senza testo: aggiornare in
     * posizione continua a essere la cosa giusta. Vengono eliminate solo le
     * opzioni eccedenti quando il numero di risposte diminuisce.
     *
     * @param array<int, array{text: string, is_correct: bool}> $options
     */
    public static function replaceForQuestion(int $questionId, array $options): void
    {
        $db = Database::connection();
        $existing = self::forQuestion($questionId);

        $update = $db->prepare(
            'UPDATE quiz_options
             SET option_text = :option_text, is_correct = :is_correct, position = :position
             WHERE id = :id'
        );
        $insert = $db->prepare(
            'INSERT INTO quiz_options (question_id, option_text, is_correct, position)
             VALUES (:question_id, :option_text, :is_correct, :position)'
        );

        foreach (array_values($options) as $position => $option) {
            if (isset($existing[$position])) {
                $update->execute([
                    'option_text' => $option['text'],
                    'is_correct' => $option['is_correct'] ? 1 : 0,
                    'position' => $position,
                    'id' => (int) $existing[$position]['id'],
                ]);

                continue;
            }

            $insert->execute([
                'question_id' => $questionId,
                'option_text' => $option['text'],
                'is_correct' => $option['is_correct'] ? 1 : 0,
                'position' => $position,
            ]);
        }

        $surplus = array_slice($existing, count($options));

        if ($surplus !== []) {
            $delete = $db->prepare('DELETE FROM quiz_options WHERE id = :id');

            foreach ($surplus as $option) {
                $delete->execute(['id' => (int) $option['id']]);
            }
        }
    }

    /**
     * Numero di domande di un quiz prive di risposta corretta: un quiz in questo
     * stato non e' somministrabile.
     */
    public static function countQuestionsWithoutCorrectOption(int $quizId): int
    {
        /*
         * Le domande aperte sono escluse: non hanno opzioni per costruzione,
         * e senza questa esclusione ognuna verrebbe contata come «senza
         * risposta corretta». La pagina del quiz avviserebbe di un difetto
         * che non c'e', e un avviso che grida al lupo smette di essere
         * letto.
         */
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM quiz_questions qq
             WHERE qq.quiz_id = :quiz_id
               AND qq.question_type <> 'open'
               AND NOT EXISTS (
                   SELECT 1 FROM quiz_options qo
                   WHERE qo.question_id = qq.id AND qo.is_correct = 1
               )"
        );
        $stmt->execute(['quiz_id' => $quizId]);

        return (int) $stmt->fetchColumn();
    }
}
