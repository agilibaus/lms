<?php

declare(strict_types=1);

/**
 * Quando un corso e' completato (25/12, Alessandro).
 *
 * Ogni corso sceglie: bastano le lezioni (piu' i questionari obbligatori), o
 * servono anche tutti i questionari, verifica finale compresa. Dalla stessa
 * regola dipendono il «completato» e l'attestato
 * (`EnrollmentModel::requisiti`); la scelta si blocca al primo iscritto.
 *
 * Usa il database: due corsi marcati `[prova-completato]` con studenti creati
 * qui, tolti alla fine.
 *
 * Esecuzione:  php tests/corso_completato_test.php
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';

use App\Core\CertificateService;
use App\Core\Database;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\LessonModel;
use App\Models\LessonProgressModel;
use App\Models\ModuleModel;
use App\Models\QuizAttemptModel;
use App\Models\QuizModel;
use App\Models\ReportModel;

const MARCHIO = '[prova-completato]';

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
    $pdo->prepare('DELETE FROM courses WHERE title LIKE :m')->execute(['m' => MARCHIO . '%']);
    $pdo->prepare('DELETE FROM users WHERE email LIKE :m')->execute(['m' => 'prova-completato-%@esempio.invalid']);
};

$pulisci();

try {
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $studente = static function (string $chi) use ($pdo): int {
        $pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active) VALUES (:e, 'x', 'Prova', :n, 'studente', 1)")
            ->execute(['e' => 'prova-completato-' . $chi . '@esempio.invalid', 'n' => $chi]);

        return (int) $pdo->lastInsertId();
    };
    $anna = $studente('anna');
    $bruno = $studente('bruno');

    // Tre moduli con una lezione e un questionario ciascuno (obbligatorio nel
    // primo e nel terzo, l'ultimo) e la verifica finale.
    $crea = static function (string $regola) use ($admin): array {
        $corso = CourseModel::create(MARCHIO . ' ' . $regola, 'prova-completato-' . bin2hex(random_bytes(4)), null, true, $admin);
        CourseModel::impostaCompletatoCon($corso, $regola);
        $lezioni = [];
        $quiz = [];
        $moduli = [];

        foreach ([1 => true, 2 => false, 3 => true] as $n => $obbligatorio) {
            $moduli[$n] = ModuleModel::create($corso, MARCHIO . " modulo $n", $obbligatorio);
            $lezioni[$n] = LessonModel::create($moduli[$n], "Lezione $n", '<p>Testo</p>', 'none', null);
            $quiz[$n] = QuizModel::create($moduli[$n], "Questionario $n", 70);
        }

        $finale = ModuleModel::create($corso, MARCHIO . ' verifica', false, null, null, true);
        $quiz['finale'] = QuizModel::create($finale, 'Verifica finale', 70);

        return ['corso' => $corso, 'lezioni' => $lezioni, 'quiz' => $quiz, 'moduli' => $moduli];
    };
    $regola = static fn (int $corso): string => (string) $pdo->query('SELECT completato_con FROM courses WHERE id = ' . $corso)->fetchColumn();
    $completato = static fn (int $chi, int $corso): bool => (EnrollmentModel::find($chi, $corso)['completed_at'] ?? null) !== null;
    // Come fanno i controller dopo una lezione e dopo un questionario.
    $fai = static function (int $chi, int $corso, int $lezione): void {
        LessonProgressModel::markCompleted($chi, $lezione);
        $fatte = LessonProgressModel::countCompletedForCourse($chi, $corso);
        EnrollmentModel::updateProgress($chi, $corso, round($fatte / LessonModel::countForCourse($corso) * 100, 2));
    };
    $supera = static function (int $chi, int $corso, int $quiz): void {
        QuizAttemptModel::create($chi, $quiz, 100.0, true, []);
        EnrollmentModel::segnaCompletato($corso, $chi);
    };
    // «Completato» e attestato dicono sempre la stessa cosa.
    $stato = static fn (int $chi, int $corso): string => ($completato($chi, $corso) ? 'completato' : 'no')
        . '/' . (CertificateService::isEligible($chi, $corso) ? 'attestato' : 'no');

    echo PHP_EOL . 'La scelta' . PHP_EOL;
    $f = $crea('lezioni');
    $q = $crea('questionari');
    check('ogni corso tiene la sua', $regola($f['corso']) === 'lezioni' && $regola($q['corso']) === 'questionari');
    $senza = CourseModel::create(MARCHIO . ' senza scelta', 'prova-completato-senza-' . time(), null, false, $admin);
    check('un corso che esisteva gia\' (nessuna scelta): i questionari, la regola che l\'attestato seguiva', $regola($senza) === 'questionari');
    CourseModel::impostaCompletatoCon($senza, 'lezioni');
    check('senza iscritti si cambia', $regola($senza) === 'lezioni');

    foreach ([$f, $q] as $c) {
        EnrollmentModel::enroll($anna, $c['corso'], true);
        EnrollmentModel::enroll($bruno, $c['corso'], true);
    }

    CourseModel::impostaCompletatoCon($f['corso'], 'questionari');
    check('con gli iscritti non si cambia piu\'', $regola($f['corso']) === 'lezioni');

    echo PHP_EOL . 'Bastano le lezioni' . PHP_EOL;
    $supera($anna, $f['corso'], $f['quiz'][1]);
    $fai($anna, $f['corso'], $f['lezioni'][1]);
    $fai($anna, $f['corso'], $f['lezioni'][2]);
    check('due lezioni su tre: no', $stato($anna, $f['corso']) === 'no/no', $stato($anna, $f['corso']));
    $fai($anna, $f['corso'], $f['lezioni'][3]);
    check('tutte le lezioni, ma manca il questionario obbligatorio dell\'ultimo modulo: no', $stato($anna, $f['corso']) === 'no/no', $stato($anna, $f['corso']));
    $supera($anna, $f['corso'], $f['quiz'][3]);
    check('superato anche quello: completato, senza il questionario 2 e senza la verifica finale', $stato($anna, $f['corso']) === 'completato/attestato', $stato($anna, $f['corso']));

    echo PHP_EOL . 'Lezioni e questionari' . PHP_EOL;

    foreach ([1, 2, 3] as $n) {
        $fai($anna, $q['corso'], $q['lezioni'][$n]);
        $supera($anna, $q['corso'], $q['quiz'][$n]);
    }

    check('lezioni al 100% e questionari dei moduli superati, manca la verifica finale: no', $stato($anna, $q['corso']) === 'no/no', $stato($anna, $q['corso']));
    $supera($anna, $q['corso'], $q['quiz']['finale']);
    check('superata la verifica finale: completato', $stato($anna, $q['corso']) === 'completato/attestato', $stato($anna, $q['corso']));

    echo PHP_EOL . 'Quando il corso cambia' . PHP_EOL;

    foreach ([1, 2, 3] as $n) {
        $fai($bruno, $f['corso'], $f['lezioni'][$n]);
        $fai($bruno, $q['corso'], $q['lezioni'][$n]);
        $supera($bruno, $q['corso'], $q['quiz'][$n]);
    }

    $supera($bruno, $f['corso'], $f['quiz'][1]);
    check('la partenza: a Bruno manca un questionario in tutti e due i corsi', $stato($bruno, $f['corso']) === 'no/no' && $stato($bruno, $q['corso']) === 'no/no');
    ModuleModel::update($f['moduli'][3], MARCHIO . ' modulo 3', false);
    check('il questionario che gli mancava non e\' piu\' obbligatorio: completato', $stato($bruno, $f['corso']) === 'completato/attestato', $stato($bruno, $f['corso']));
    QuizModel::delete($q['quiz']['finale']);
    check('eliminata la verifica finale che gli mancava: completato', $stato($bruno, $q['corso']) === 'completato/attestato', $stato($bruno, $q['corso']));

    $prima = EnrollmentModel::find($anna, $q['corso'])['completed_at'] ?? null;
    LessonModel::create($q['moduli'][1], 'Lezione nuova', '<p>Testo</p>', 'none', null);
    check('una lezione in piu\': chi aveva completato resta completato, con la sua data', $prima !== null && (EnrollmentModel::find($anna, $q['corso'])['completed_at'] ?? null) === $prima);

    echo PHP_EOL . 'Il report dello studente' . PHP_EOL;
    $righe = array_column(ReportModel::studentDetail($anna), 'ha_i_requisiti', 'course_id');
    check('completato con le sole lezioni: niente «prima che il corso cambiasse»; con la lezione nuova si\'',
        (int) $righe[$f['corso']] === 1 && (int) $righe[$q['corso']] === 0, (string) json_encode($righe));
} finally {
    $pulisci();
}

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;

exit($fail > 0 ? 1 : 0);
