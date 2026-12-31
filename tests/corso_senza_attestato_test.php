<?php

declare(strict_types=1);

/**
 * I corsi che non rilasciano l'attestato (31/12, Alessandro):
 * `courses.rilascia_attestato`. Niente attestato, nemmeno a mano; l'email
 * «Corso completato» arriva una volta sola e senza link; riattivando la
 * casella, chi ha gia' finito riceve l'attestato.
 *
 * Usa il database: corsi e studenti marcati `[prova-senza]`, creati qui e
 * tolti alla fine. Le email si fermano in un trasporto finto.
 *
 * Esecuzione:  php tests/corso_senza_attestato_test.php
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';

use App\Core\Avvisi;
use App\Core\AvvisoIncontri;
use App\Core\CalendarioIncontri;
use App\Core\CertificateService;
use App\Core\Database;
use App\Core\Mail\Mailer;
use App\Core\Mail\Message;
use App\Core\Mail\Transport;
use App\Core\RiepilogoPercorso;
use App\Models\CertificateModel;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\LessonModel;
use App\Models\LessonProgressModel;
use App\Models\ModuleModel;
use App\Models\ReportModel;

const MARCHIO = '[prova-senza]';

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

$posta = new class implements Transport {
    /** @var list<Message> */
    public array $messaggi = [];

    public function send(Message $message): void
    {
        $this->messaggi[] = $message;
    }
};
Mailer::setTransport($posta);

$pdo = Database::connection();
$corsi = [];
$pulisci = static function () use ($pdo): void {
    $pdo->prepare('DELETE FROM courses WHERE title LIKE ?')->execute([MARCHIO . '%']);
    $pdo->prepare('DELETE FROM users WHERE email LIKE ?')->execute(['prova-senza-%@esempio.invalid']);
};
$pulisci();

try {
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $studente = static function (string $chi, int $corso) use ($pdo): int {
        $pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active) VALUES (?, 'x', 'Prova', ?, 'studente', 1)")
            ->execute(['prova-senza-' . $chi . '@esempio.invalid', $chi]);
        $id = (int) $pdo->lastInsertId();
        EnrollmentModel::enroll($id, $corso);

        return $id;
    };
    $corso = static function (string $nome) use ($admin, &$corsi): array {
        $id = CourseModel::create(MARCHIO . ' ' . $nome, 'prova-senza-' . bin2hex(random_bytes(4)), null, true, $admin);
        CourseModel::impostaCompletatoCon($id, 'lezioni');
        $corsi[] = $id;

        return [$id, LessonModel::create(ModuleModel::create($id, 'Modulo'), 'Uno', '<p>x</p>', 'none', null)];
    };
    // Come `LessonController::complete`.
    $finisce = static function (int $chi, int $corso, int $lezione): void {
        LessonProgressModel::markCompleted($chi, $lezione);
        EnrollmentModel::ricalcolaAvanzamentoCorso($corso, $chi);
        CertificateService::issueIfEligible($chi, $corso);
    };
    // Le email arrivate a uno, da quando si e' guardato l'ultima volta.
    $arrivate = static function (string $chi) use ($posta): array {
        $sue = array_values(array_filter($posta->messaggi, static fn (Message $m): bool => $m->toEmail === 'prova-senza-' . $chi . '@esempio.invalid'));
        $posta->messaggi = [];

        return $sue;
    };
    $attestato = static fn (int $chi, int $corso): bool => CertificateModel::findForUserAndCourse($chi, $corso) !== null;

    echo 'Un corso nuovo' . PHP_EOL;
    [$c, $l] = $corso('corso');
    check('lo rilascia, senza dire niente', CourseModel::rilasciaAttestato($c));
    $anna = $studente('anna', $c);
    $finisce($anna, $c, $l);
    $m = $arrivate('anna');
    check('attestato, e l\'email con il link', $attestato($anna, $c) && count($m) === 1 && str_contains($m[0]->body, '/certificates/'), count($m));

    echo PHP_EOL . 'La casella tolta, con gli iscritti' . PHP_EOL;
    CourseModel::impostaRilasciaAttestato($c, false);
    check('si cambia anche con gli iscritti', !CourseModel::rilasciaAttestato($c));
    CertificateService::issueIfEligible($anna, $c);
    Avvisi::completati();
    check('chi l\'aveva lo tiene, e non riceve un\'altra email', $attestato($anna, $c) && $arrivate('anna') === []);

    $bruno = $studente('bruno', $c);
    CertificateService::issueIfEligible($bruno, $c);
    check('a chi non ha finito niente', $arrivate('bruno') === []);
    $finisce($bruno, $c, $l);
    $m = $arrivate('bruno');
    check('chi finisce adesso: nessun attestato', !$attestato($bruno, $c));
    check('una email, «Corso completato», senza link', count($m) === 1 && $m[0]->subject === 'Corso completato: ' . MARCHIO . ' corso'
        && str_contains($m[0]->body, 'Complimenti per il percorso fatto!') && !str_contains($m[0]->body, 'attestato')
        && !str_contains($m[0]->body, '/certificates/'), $m === [] ? '' : $m[0]->body);
    CertificateService::issueIfEligible($bruno, $c);
    Avvisi::completati();
    check('una volta sola', $arrivate('bruno') === []);

    try {
        CertificateService::issueManually($bruno, $c, $admin);
        $rifiuto = '';
    } catch (\RuntimeException $e) {
        $rifiuto = $e->getMessage();
    }
    check('a mano si rifiuta', $rifiuto === 'Questo corso non rilascia l’attestato.' && !$attestato($bruno, $c), $rifiuto);

    echo PHP_EOL . 'Chi finisce senza premere niente' . PHP_EOL;
    $carla = $studente('carla', $c);
    LessonProgressModel::markCompleted($carla, $l);
    EnrollmentModel::ricalcolaAvanzamentoCorso($c);
    check('--prova lo elenca e non manda', count(array_filter(Avvisi::completati(true)['prova'], static fn (string $r): bool => str_contains($r, 'prova-senza-carla'))) === 1
        && $arrivate('carla') === []);
    Avvisi::completati();
    check('il giro automatico gli manda l\'email', count($arrivate('carla')) === 1);

    echo PHP_EOL . 'La casella rimessa' . PHP_EOL;
    CourseModel::impostaRilasciaAttestato($c, true);
    Avvisi::attestati();
    $m = $arrivate('bruno');
    check('chi aveva finito riceve l\'attestato, con il link', $attestato($bruno, $c) && $attestato($carla, $c)
        && count($m) === 1 && str_contains($m[0]->body, '/certificates/'), count($m));
    Avvisi::attestati();
    CourseModel::impostaRilasciaAttestato($c, false);
    CertificateService::issueIfEligible($bruno, $c);
    Avvisi::completati();
    check('tolta di nuovo: nessun\'altra email', $arrivate('bruno') === []);

    echo PHP_EOL . 'Report e PDF del percorso' . PHP_EOL;
    check('con attestati gia\' rilasciati la colonna resta', ReportModel::courseTotals($c)['attestato']);
    [$s, $ls] = $corso('senza');
    CourseModel::impostaRilasciaAttestato($s, false);
    check('senza nessuno la colonna non c\'e\'', !ReportModel::courseTotals($s)['attestato']);
    $dario = $studente('dario', $s);
    $riga = ReportModel::studentDetail($dario)[0];
    $html = RiepilogoPercorso::html($dario, ['first_name' => 'Prova', 'last_name' => 'dario', 'email' => 'x@esempio.invalid', 'created_at' => '2026-12-31 08:00:00'], $riga);
    check('il PDF non dice «non ancora ottenuto»', str_contains($html, 'Questo corso non rilascia un attestato.') && !str_contains($html, 'non ancora ottenuto'));

    echo PHP_EOL . 'Le frasi sugli incontri' . PHP_EOL;
    $ora = strtotime('2027-01-10 12:00');
    $detto = CalendarioIncontri::riga(3, '2027-02-15 19:30:00', false, $ora, false);
    check('al tutor, prima dell\'ultimo', $detto === '3 incontri in calendario, l’ultimo il 15/02/2027. Dopo l’ultimo, chi ha finito le lezioni completa il corso: se ne manca qualcuno, programmalo prima di quella data.', $detto);
    $detto = CalendarioIncontri::riga(1, '2027-01-05 19:30:00', true, $ora, false);
    check('al tutor, dopo', $detto === '1 incontro in calendario, il 05/01/2027, già concluso: chi finisce le lezioni e i questionari completa subito il corso.', $detto);
    $a = AvvisoIncontri::avvisi(['persi' => [], 'futuri' => [['title' => 'X', 'starts_at' => '2027-02-15 18:30:00', 'ends_at' => '2027-02-15 19:30:00']], 'nessuno' => false], true, false);
    check('allo studente non si promette', count($a) === 1 && !str_contains($a[0]['testo'], 'attestato'), $a);
} finally {
    foreach ($corsi as $id) {
        foreach (glob(__DIR__ . '/../storage/certificates/' . $id . '/*') ?: [] as $f) {
            unlink($f);
        }
    }

    $pulisci();
}

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
