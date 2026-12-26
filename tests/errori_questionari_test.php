<?php

declare(strict_types=1);

/**
 * «Questionari del corso» (26/12, Alessandro): i conti sulle domande.
 *
 * Solo il primo tentativo di ogni iscritto; le domande dalla piu' sbagliata,
 * con il numero che hanno nel questionario; l'errore piu' frequente, che in
 * una risposta multipla puo' essere una risposta incompleta; le aperte fuori;
 * solo gli studenti di chi guarda.
 *
 * Usa il database: un corso marcato `[prova-errori]` con quattro studenti
 * creati qui, tolti alla fine.
 *
 * Esecuzione:  php tests/errori_questionari_test.php
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';

use App\Core\Database;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\ErroriQuestionariModel;
use App\Models\ModuleModel;
use App\Models\QuizAttemptModel;
use App\Models\QuizModel;
use App\Models\QuizQuestionModel;

const MARCHIO = '[prova-errori]';

$ok = 0;
$fail = 0;

function check(string $label, bool $condition, string $dettaglio = ''): void
{
    global $ok, $fail;
    $condition ? $ok++ : $fail++;
    echo ($condition ? '  OK   ' : '  FAIL ') . $label . PHP_EOL;

    if (!$condition && $dettaglio !== '') {
        echo '         · ' . $dettaglio . PHP_EOL;
    }
}

try {
    $pdo = Database::connection();
} catch (Throwable $e) {
    echo 'Database non raggiungibile: ' . $e->getMessage() . PHP_EOL;
    exit(1);
}

$pulisci = static function () use ($pdo): void {
    $pdo->prepare('DELETE FROM courses WHERE title = :m')->execute(['m' => MARCHIO]);
    $pdo->prepare('DELETE FROM users WHERE email LIKE :m')->execute(['m' => 'prova-errori-%@esempio.invalid']);
};

$pulisci();

try {
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $corso = CourseModel::create(MARCHIO, 'prova-errori-' . bin2hex(random_bytes(4)), null, true, $admin);
    $quiz = QuizModel::create(ModuleModel::create($corso, 'Primo'), 'Domande', 70);
    $vuoto = QuizModel::create(ModuleModel::create($corso, 'Secondo'), 'Mai svolto', 70);

    $domanda = static function (int $quiz, string $testo, string $tipo, array $opzioni) use ($pdo): array {
        $id = QuizQuestionModel::create($quiz, $testo, $tipo);
        $ids = [];

        foreach ($opzioni as $i => [$t, $giusta]) {
            $pdo->prepare('INSERT INTO quiz_options (question_id, option_text, is_correct, position) VALUES (?, ?, ?, ?)')->execute([$id, $t, $giusta, $i + 1]);
            $ids[] = (int) $pdo->lastInsertId();
        }

        return [$id, $ids];
    };
    [$d1, $o1] = $domanda($quiz, 'Facile', 'true_false', [['Vero', 1], ['Falso', 0]]);
    [$d2] = $domanda($quiz, 'Aperta', 'open', []);
    [$d3, $o3] = $domanda($quiz, 'Scelta', 'single_choice', [['A', 1], ['B', 0], ['C', 0]]);
    [$d4, $o4] = $domanda($quiz, 'Multipla', 'multiple_choice', [['X', 1], ['Y', 1], ['Z', 0]]);
    $domanda($vuoto, 'Mai letta', 'true_false', [['Vero', 1], ['Falso', 0]]);

    $studenti = [];

    foreach (['uno', 'due', 'tre', 'fuori'] as $chi) {
        $pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active) VALUES (:e, 'x', 'Prova', :n, 'studente', 1)")
            ->execute(['e' => 'prova-errori-' . $chi . '@esempio.invalid', 'n' => $chi]);
        $studenti[$chi] = (int) $pdo->lastInsertId();
    }

    foreach (['uno', 'due', 'tre'] as $chi) {
        EnrollmentModel::enroll($studenti[$chi], $corso, true);
    }

    // Un tentativo: le opzioni scelte (per posizione) nelle tre domande a scelta.
    $prova = static function (string $chi, int $a, int $b, array $c, bool $superato) use ($studenti, $quiz, $d1, $d2, $d3, $d4, $o1, $o3, $o4): void {
        $riga = static fn (int $d, ?int $o, bool $g, ?string $t = null): array => ['question_id' => $d, 'selected_option_id' => $o, 'answer_text' => $t, 'is_correct' => $g];
        $righe = [$riga($d1, $o1[$a], $a === 0), $riga($d2, null, false, 'Testo'), $riga($d3, $o3[$b], $b === 0)];

        foreach ($c as $o) {
            $righe[] = $riga($d4, $o4[$o], $c === [0, 1]);
        }

        QuizAttemptModel::create($studenti[$chi], $quiz, $superato ? 100.0 : 0.0, $superato, $righe);
    };
    $prova('uno', 0, 1, [0], false);
    $prova('due', 0, 1, [1], false);
    $prova('tre', 0, 2, [0, 2], false);
    // Il secondo tentativo e chi non e' iscritto non contano.
    $prova('uno', 1, 0, [0, 1], true);
    $prova('fuori', 1, 2, [2], false);

    $q = ErroriQuestionariModel::delCorso($corso, null);
    check('i questionari nell\'ordine del corso', array_column($q, 'titolo') === ['Domande', 'Mai svolto'], (string) json_encode($q));
    check('tre studenti, nessuno superato al primo tentativo', $q[0]['svolti'] === 3 && $q[0]['superati'] === 0, (string) json_encode([$q[0]['svolti'], $q[0]['superati']]));
    check('una domanda aperta, fuori dall\'elenco', $q[0]['aperte'] === 1 && count($q[0]['domande']) === 3);
    check('dalla piu\' sbagliata, a parita\' nell\'ordine del questionario, con il loro numero', array_column($q[0]['domande'], 'numero') === [3, 4, 1], (string) json_encode(array_column($q[0]['domande'], 'numero')));
    $per = array_column($q[0]['domande'], null, 'numero');
    check('scelta singola: 3 su 3, l\'errore piu\' frequente e\' B, di due', [$per[3]['errori'], $per[3]['risposte'], $per[3]['frequente'], $per[3]['quanti'], $per[3]['corrette']] === [3, 3, 'B', 2, ['A']], (string) json_encode($per[3]));
    check('multipla: due incomplete contro una sbagliata', [$per[4]['errori'], $per[4]['frequente'], $per[4]['quanti'], $per[4]['corrette']] === [3, ErroriQuestionariModel::INCOMPLETA, 2, ['X', 'Y']], (string) json_encode($per[4]));
    check('nessun errore: niente errore frequente', [$per[1]['errori'], $per[1]['risposte'], $per[1]['frequente']] === [0, 3, null], (string) json_encode($per[1]));
    check('mai svolto: le domande senza conti', $q[1]['svolti'] === 0 && ($q[1]['domande'][0]['risposte'] ?? -1) === 0);

    $q = ErroriQuestionariModel::delCorso($corso, [$studenti['tre'], $studenti['fuori']]);
    $per = array_column($q[0]['domande'], null, 'numero');
    check('con i soli studenti di chi guarda: uno, e il suo errore', $q[0]['svolti'] === 1 && $per[3]['frequente'] === 'C' && $per[4]['frequente'] === 'Z', (string) json_encode($q[0]));
    check('senza studenti suoi: nessun dato', ErroriQuestionariModel::delCorso($corso, [])[0]['svolti'] === 0);
} finally {
    $pulisci();
}

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;

exit($fail > 0 ? 1 : 0);
