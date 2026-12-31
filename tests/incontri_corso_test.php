<?php

declare(strict_types=1);

/**
 * Gli incontri dal vivo che servono per completare un corso (27/12,
 * Alessandro): `IncontriCorsoModel`, la percentuale, il completato,
 * l'attestato e «Studenti fermi».
 *
 * Usa il database: corsi, gruppi e studenti marcati `[prova-incontri]`,
 * creati qui e tolti alla fine.
 *
 * Esecuzione:  php tests/incontri_corso_test.php
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';

use App\Core\Avvisi;
use App\Core\AvvisoIncontri;
use App\Core\CalendarioIncontri;
use App\Core\Database;
use App\Models\CertificateModel;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\GroupModel;
use App\Models\IncontriCorsoModel;
use App\Models\LessonModel;
use App\Models\LessonProgressModel;
use App\Models\LiveSessionAttendanceModel;
use App\Models\LiveSessionModel;
use App\Models\ModuleModel;
use App\Models\ReportModel;
use App\Models\StudentiFermiModel;

const MARCHIO = '[prova-incontri]';

$ok = 0;
$fail = 0;

function check(string $label, bool $condition, mixed $dettaglio = ''): void
{
    global $ok, $fail;
    $condition ? $ok++ : $fail++;
    echo ($condition ? '  OK   ' : '  FAIL ') . $label . PHP_EOL;

    if (!$condition && $dettaglio !== '') {
        echo '         · ' . json_encode($dettaglio, JSON_UNESCAPED_UNICODE) . PHP_EOL;
    }
}

$pdo = Database::connection();
$pulisci = static function () use ($pdo): void {
    $pdo->prepare('DELETE FROM courses WHERE title LIKE ?')->execute([MARCHIO . '%']);
    $pdo->prepare('DELETE FROM live_sessions WHERE title LIKE ?')->execute([MARCHIO . '%']);
    $pdo->prepare('DELETE FROM `groups` WHERE name LIKE ?')->execute([MARCHIO . '%']);
    $pdo->prepare('DELETE FROM users WHERE email LIKE ?')->execute(['prova-incontri-%@esempio.invalid']);
};
$pulisci();

try {
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $studente = static function (string $chi) use ($pdo): int {
        $pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active) VALUES (?, 'x', 'Prova', ?, 'studente', 1)")
            ->execute(['prova-incontri-' . $chi . '@esempio.invalid', $chi]);

        return (int) $pdo->lastInsertId();
    };
    $corso = static function (bool $contano) use ($admin): array {
        $id = CourseModel::create(MARCHIO . ' corso', 'prova-incontri-' . bin2hex(random_bytes(4)), null, true, $admin);
        CourseModel::impostaCompletatoCon($id, 'lezioni');
        CourseModel::impostaIncontriContano($id, $contano);
        $m = ModuleModel::create($id, 'Modulo');

        return [$id, $m, LessonModel::create($m, 'Uno', '<p>x</p>', 'none', null), LessonModel::create($m, 'Due', '<p>x</p>', 'none', null)];
    };
    // Un incontro di un'ora, che finisce fra `$ore` ore (negative: gia' finito).
    $incontro = static function (?int $modulo, ?int $gruppo, string $titolo, int $ore) use ($admin): int {
        $fine = time() + $ore * 3600;

        return LiveSessionModel::create($modulo, $gruppo, MARCHIO . ' ' . $titolo, null, date('Y-m-d H:i:s', $fine - 3600), date('Y-m-d H:i:s', $fine), null, null, $admin);
    };
    $finisce = static fn (int $id) => $pdo->exec("UPDATE live_sessions SET starts_at = NOW() - INTERVAL 1 HOUR, ends_at = NOW() - INTERVAL 1 MINUTE WHERE id = $id");
    $iscrivi = static function (int $chi, int $corso, ?int $gruppo, int $giorniFa) use ($pdo): void {
        EnrollmentModel::enroll($chi, $corso, true);
        $pdo->exec("UPDATE enrollments SET enrolled_at = NOW() - INTERVAL $giorniFa DAY WHERE user_id = $chi AND course_id = $corso");

        if ($gruppo !== null) {
            GroupModel::addMember($gruppo, $chi);
            $pdo->exec("UPDATE group_members SET joined_at = NOW() - INTERVAL $giorniFa DAY WHERE user_id = $chi AND group_id = $gruppo");
        }
    };
    $lezioni = static function (int $chi, int $corso, int ...$quali): void {
        foreach ($quali as $l) {
            LessonProgressModel::markCompleted($chi, $l);
        }

        EnrollmentModel::ricalcolaAvanzamentoCorso($corso, $chi);
    };
    $pct = static fn (int $chi, int $corso): float => (float) (EnrollmentModel::find($chi, $corso)['progress_pct'] ?? -1);
    $completato = static fn (int $chi, int $corso): bool => (EnrollmentModel::find($chi, $corso)['completed_at'] ?? null) !== null;
    $attestato = static fn (int $chi, int $corso): bool => CertificateModel::findForUserAndCourse($chi, $corso) !== null;
    $conto = static function (int $chi, int $corso): string {
        foreach (ReportModel::courseDetail($corso) as $r) {
            if ((int) $r['user_id'] === $chi) {
                return $r['incontri_fatti'] . '/' . $r['incontri_totale'];
            }
        }

        return '?';
    };
    $fermo = static fn (int $chi): bool => in_array($chi, array_map(static fn (array $r): int => (int) $r['user_id'], StudentiFermiModel::elenco(7, [$chi])), true);

    $giallo = GroupModel::create(MARCHIO . ' giallo', null, null);
    $verde = GroupModel::create(MARCHIO . ' verde', null, null);
    [$c, $m, $l1, $l2] = $corso(true);
    GroupModel::addCourse($giallo, $c);
    GroupModel::addCourse($verde, $c);
    $anna = $studente('anna');
    $bruno = $studente('bruno');
    $carla = $studente('carla');
    $verdi = $studente('verdi');
    $iscrivi($anna, $c, $giallo, 30);
    $iscrivi($bruno, $c, $giallo, 30);
    $iscrivi($carla, $c, $giallo, 1);
    $iscrivi($verdi, $c, $verde, 30);

    CourseModel::impostaIncontriContano($c, false);
    check('con gli iscritti la scelta non si cambia', (int) $pdo->query("SELECT incontri_contano FROM courses WHERE id = $c")->fetchColumn() === 1);

    echo PHP_EOL . 'Il calendario ancora vuoto' . PHP_EOL;
    $primaDiTutti = $studente('prima');
    $iscrivi($primaDiTutti, $c, $giallo, 30);
    $lezioni($primaDiTutti, $c, $l1, $l2);
    check('lezioni finite: 66,67%, non completato, nessun attestato', $pct($primaDiTutti, $c) === 66.67 && !$completato($primaDiTutti, $c) && Avvisi::attestati()['emessi'] === 0, $pct($primaDiTutti, $c));
    $a = AvvisoIncontri::avvisi(IncontriCorsoModel::mancanti($primaDiTutti, $c) ?? [], true);
    check('l\'avviso dice che gli incontri non sono ancora in calendario', count($a) === 1 && $a[0]['tipo'] === 'info' && str_ends_with($a[0]['testo'], 'che non sono ancora in calendario.'), $a);
    check('il gruppo non ne ha nessuno', IncontriCorsoModel::delGruppo($giallo)[$c] === ['quanti' => 0, 'ultimo' => null, 'questionari' => false, 'attestato' => true]);

    echo PHP_EOL . 'Quali contano e la percentuale' . PHP_EOL;
    $primo = $incontro($m, $giallo, 'primo', -240);
    $incontro(null, $giallo, 'solo gruppo', -240);
    $tutti = $incontro($m, null, 'tutto il corso', -100);
    $ultimo = $incontro($m, $giallo, 'conclusivo', 2);
    LiveSessionAttendanceModel::markManually($primo, $anna);
    LiveSessionAttendanceModel::markManually($tutti, $anna);
    LiveSessionAttendanceModel::markManually($tutti, $verdi);
    $lezioni($anna, $c, $l1);
    check('quello del suo gruppo e quello di tutto il corso, non quello del solo gruppo: 2/3', $conto($anna, $c) === '2/3', $conto($anna, $c));
    check('una lezione su due e due incontri su tre: 60%', $pct($anna, $c) === 60.0, $pct($anna, $c));
    check('chi e\' di un altro gruppo non ha quelli del Giallo: 1/1', $conto($verdi, $c) === '1/1', $conto($verdi, $c));
    $g = IncontriCorsoModel::delGruppo($giallo)[$c];
    check('il gruppo ne ha 3 in calendario, l\'ultimo e\' il conclusivo', $g['quanti'] === 3 && $g['ultimo'] === $pdo->query("SELECT ends_at FROM live_sessions WHERE id = $ultimo")->fetchColumn(), $g);

    echo PHP_EOL . 'Le lezioni finite, l\'ultimo incontro ancora da fare' . PHP_EOL;
    $lezioni($anna, $c, $l2);
    check('80%, non completato, nessun attestato', $pct($anna, $c) === 80.0 && !$completato($anna, $c) && Avvisi::attestati()['emessi'] === 0 && !$attestato($anna, $c), $pct($anna, $c));
    $pdo->exec("UPDATE enrollments SET last_visit_at = NOW() - INTERVAL 20 DAY WHERE course_id = $c");
    $pdo->exec("UPDATE lesson_progress SET completed_at = NOW() - INTERVAL 20 DAY WHERE user_id = $anna");
    $pdo->exec("UPDATE live_session_attendance SET joined_at = NOW() - INTERVAL 20 DAY WHERE user_id = $anna");
    check('non e\' fra gli studenti fermi: aspetta', !$fermo($anna));
    $a = AvvisoIncontri::avvisi(IncontriCorsoModel::mancanti($anna, $c) ?? [], true);
    check('l\'avviso dice quando', count($a) === 1 && preg_match('#dal vivo: «.*conclusivo», \d\d/\d\d/\d{4}, \d\d:\d\d–\x{2060}\d\d:\d\d\. L’attestato arriva alla fine dell’incontro\.$#u', $a[0]['testo']) === 1, $a);

    echo PHP_EOL . 'L\'incontro conclusivo' . PHP_EOL;
    LiveSessionAttendanceModel::markJoined($ultimo, $anna);
    EnrollmentModel::ricalcolaAvanzamentoCorso($c, $anna);
    check('ha premuto «Entra», ma non e\' finito: niente attestato', !$completato($anna, $c) && Avvisi::attestati()['emessi'] === 0);
    $finisce($ultimo);
    check('--prova lo elenca e non emette', count(Avvisi::attestati(true)['prova']) === 1 && !$attestato($anna, $c));
    $giro = Avvisi::attestati();
    check('finito: al giro dopo 100%, completato e attestato', $giro['emessi'] === 1 && $pct($anna, $c) === 100.0 && $completato($anna, $c) && $attestato($anna, $c), $giro);
    check('un secondo giro non ne emette altri', Avvisi::attestati()['emessi'] === 0);

    echo PHP_EOL . 'Chi manca' . PHP_EOL;
    LiveSessionAttendanceModel::markManually($primo, $bruno);
    LiveSessionAttendanceModel::markManually($ultimo, $bruno);
    $lezioni($bruno, $c, $l1, $l2);
    check('assente a uno: 2/3, 80%, non completato', $conto($bruno, $c) === '2/3' && $pct($bruno, $c) === 80.0 && !$completato($bruno, $c), [$conto($bruno, $c), $pct($bruno, $c)]);
    $a = AvvisoIncontri::avvisi(IncontriCorsoModel::mancanti($bruno, $c) ?? [], true);
    check('l\'avviso giallo dice quale', count($a) === 1 && $a[0]['tipo'] === 'warning' && str_contains($a[0]['testo'], 'tutto il corso»') && str_contains($a[0]['testo'], 'parlane con il tuo tutor'), $a);
    $pdo->exec("UPDATE lesson_progress SET completed_at = NOW() - INTERVAL 20 DAY WHERE user_id = $bruno");
    $pdo->exec("UPDATE live_session_attendance SET joined_at = NOW() - INTERVAL 20 DAY WHERE user_id = $bruno");
    check('resta fra gli studenti fermi: va sentito', $fermo($bruno));
    LiveSessionAttendanceModel::markManually($tutti, $bruno);
    check('il tutor lo segna presente: attestato', Avvisi::attestati()['emessi'] === 1 && $attestato($bruno, $c));
    LiveSessionAttendanceModel::remove($tutti, $bruno);
    EnrollmentModel::ricalcolaAvanzamentoCorso($c);
    check('gli toglie la presenza dopo: completato e attestato restano', $completato($bruno, $c) && $attestato($bruno, $c) && $pct($bruno, $c) === 80.0);

    echo PHP_EOL . 'Chi arriva a corso iniziato' . PHP_EOL;
    $lezioni($carla, $c, $l1, $l2);
    check('i due di prima valgono come fatti, quello dopo no: 2/3', $conto($carla, $c) === '2/3' && !$completato($carla, $c), $conto($carla, $c));
    LiveSessionAttendanceModel::markManually($ultimo, $carla);
    EnrollmentModel::ricalcolaAvanzamentoCorso($c, $carla);
    check('con la presenza all\'ultimo e\' completato', $completato($carla, $c));

    echo PHP_EOL . 'Un incontro aggiunto dopo, e i corsi in cui non contano' . PHP_EOL;
    LessonProgressModel::markCompleted($verdi, $l1);
    $incontro($m, $verde, 'aggiunto', 24);
    EnrollmentModel::ricalcolaConIncontri([$c]);
    check('conta anche quello: 1/2, 50%', $conto($verdi, $c) === '1/2' && $pct($verdi, $c) === 50.0, [$conto($verdi, $c), $pct($verdi, $c)]);
    check('chi aveva gia\' completato resta completato', $completato($anna, $c));
    [$s, $ms, $s1, $s2] = $corso(false);
    $iscrivi($verdi, $s, null, 10);
    $incontro($ms, null, 'non conta', -24);
    $lezioni($verdi, $s, $s1, $s2);
    check('non contano: 100% e completato con le lezioni, nessun avviso', $pct($verdi, $s) === 100.0 && $completato($verdi, $s) && IncontriCorsoModel::mancanti($verdi, $s) === null);
    echo PHP_EOL . 'La frase per il tutor' . PHP_EOL;
    $ora = strtotime('2027-01-10 12:00');
    foreach ([
        [3, '2027-02-15 19:30:00', false, '3 incontri in calendario, l’ultimo il 15/02/2027. Dopo l’ultimo, chi ha finito le lezioni riceve l’attestato: se ne manca qualcuno, programmalo prima di quella data.'],
        [1, '2027-02-15 19:30:00', true, '1 incontro in calendario, il 15/02/2027. Dopo l’incontro, chi ha finito le lezioni e i questionari riceve l’attestato: se ne manca qualcuno, programmalo prima di quella data.'],
        [2, '2027-01-05 19:30:00', false, '2 incontri in calendario, l’ultimo il 05/01/2027, già concluso: chi finisce le lezioni riceve subito l’attestato.'],
    ] as [$n, $quando, $quiz, $atteso]) {
        $detto = CalendarioIncontri::riga($n, $quando, $quiz, $ora);
        check($n . ' in calendario, ultimo il ' . $quando, $detto === $atteso, $detto);
    }
} finally {
    foreach (glob(__DIR__ . '/../storage/certificates/' . (int) ($c ?? 0) . '/*') ?: [] as $f) {
        unlink($f);
    }

    $pdo->exec("DELETE FROM email_queue WHERE to_email LIKE 'prova-incontri-%'");
    $pulisci();
}

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
