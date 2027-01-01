<?php

declare(strict_types=1);

/**
 * Gli account inattivi (01/01/2027, `App\Core\AccountInattivi`): chi e' in
 * scadenza, i due avvisi, che cosa ferma la cancellazione, e che cosa resta
 * dopo. Si guarda soprattutto chi NON si cancella: indietro non si torna.
 *
 * Il tempo si fa passare spostando indietro le date nel database.
 *
 * Esecuzione:  php tests/account_inattivi_test.php
 *
 * ATTENZIONE: scrive davvero nel database del .env (quello di sviluppo), e
 * si ferma se ci fossero studenti veri in scadenza. Quello che crea ha il
 * marchio qui sotto e si cancella alla fine. Le email le raccoglie un
 * trasporto finto.
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';

use App\Core\AccountInattivi;
use App\Core\CancellazioneAccount;
use App\Core\Database;
use App\Core\Mail\MailException;
use App\Core\Mail\Mailer;
use App\Core\Mail\Message;
use App\Core\Mail\Transport;
use App\Core\Settings;
use App\Core\Upload;
use App\Models\AccountInattiviModel;
use App\Models\CertificateModel;
use App\Models\UserModel;

const MARCHIO = '[prova-inattivi]';
const DOMINIO = '@prova-inattivi.invalid';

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

$pdo = Database::connection();

$pulisci = static function () use ($pdo): void {
    $pdo->prepare('DELETE FROM live_sessions WHERE title LIKE ?')->execute([MARCHIO . '%']);
    $pdo->prepare('DELETE FROM courses WHERE title LIKE ?')->execute([MARCHIO . '%']);
    $pdo->prepare('DELETE FROM `groups` WHERE name LIKE ?')->execute([MARCHIO . '%']);
    $pdo->prepare('DELETE FROM users WHERE email LIKE ?')->execute(['%' . DOMINIO]);
};
$pulisci();

if (AccountInattiviModel::inScadenza() !== []) {
    echo 'Ci sono studenti veri in scadenza in questo database: la prova non parte.' . PHP_EOL;
    exit(1);
}

$raccolta = new class implements Transport {
    /** @var list<Message> */
    public array $messaggi = [];
    /** @var list<string> */
    public array $rifiuta = [];

    public function send(Message $message): void
    {
        if (in_array($message->toEmail, $this->rifiuta, true)) {
            throw new MailException('indirizzo rifiutato');
        }

        $this->messaggi[] = $message;
    }
};

$prima = [AccountInattivi::KEY => Settings::stored(AccountInattivi::KEY), 'MAIL_TRANSPORT' => Settings::stored('MAIL_TRANSPORT')];

/** Uno studente registrato 40 mesi fa, con l'ultimo accesso `$visto` fa (null: mai entrato). */
$crea = static function (string $nome, ?string $visto, string $ruolo = 'studente', int $attivo = 1) use ($pdo): int {
    $pdo->prepare(
        "INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, created_at, last_seen_at)
         VALUES (?, 'x', ?, 'Prova', ?, ?, NOW(), NOW() - INTERVAL 40 MONTH, " . ($visto === null ? 'NULL' : "NOW() - INTERVAL {$visto}") . ')'
    )->execute([$nome . DOMINIO, ucfirst($nome), $ruolo, $attivo]);

    return (int) $pdo->lastInsertId();
};
$corso = static function (string $titolo) use ($pdo): int {
    $pdo->prepare('INSERT INTO courses (title, slug, is_published, created_by) VALUES (?, ?, 1, (SELECT id FROM (SELECT MIN(id) id FROM users WHERE role = \'admin\') a))')
        ->execute([MARCHIO . ' ' . $titolo, 'prova-inattivi-' . bin2hex(random_bytes(4))]);

    return (int) $pdo->lastInsertId();
};
$modulo = static function (int $corsoId, ?string $apre) use ($pdo): int {
    $pdo->prepare('INSERT INTO modules (course_id, title, available_from) VALUES (?, ?, ' . ($apre === null ? 'NULL' : "NOW() + INTERVAL {$apre}") . ')')
        ->execute([$corsoId, 'Modulo']);

    return (int) $pdo->lastInsertId();
};
$iscrivi = static fn (int $u, int $c, string $quando = '40 MONTH', bool $finito = false) => $pdo->prepare(
    "INSERT INTO enrollments (user_id, course_id, enrolled_at, completed_at) VALUES (?, ?, NOW() - INTERVAL {$quando}, " . ($finito ? 'NOW() - INTERVAL 30 MONTH' : 'NULL') . ')'
)->execute([$u, $c]);
$attestato = static function (int $u, int $c, string $quando) use ($pdo): string {
    $percorso = 'certificates/prova-inattivi-' . bin2hex(random_bytes(6)) . '.pdf';
    file_put_contents(Upload::absolutePath($percorso), 'prova');
    CertificateModel::create($u, $c, 'PROVA-' . strtoupper(bin2hex(random_bytes(6))), $percorso, null);
    $pdo->prepare("UPDATE certificates SET issued_at = NOW() - INTERVAL {$quando} WHERE user_id = ? AND course_id = ?")->execute([$u, $c]);

    return $percorso;
};
$riga = static function (int $id) use ($pdo): ?array {
    $s = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $s->execute([$id]);

    return $s->fetch() ?: null;
};
$senzaAvviso = static function (int $id) use ($riga): bool {
    $r = $riga($id);

    return $r !== null && $r['inactivity_notice_at'] === null;
};
$inScadenza = static fn (): array => array_map(
    static fn (array $r): string => explode('@', $r['email'])[0],
    AccountInattiviModel::inScadenza()
);
$a = static fn (string $nome): array => array_values(array_filter($raccolta->messaggi, static fn (Message $m): bool => $m->toEmail === $nome . DOMINIO));
/** Passano `$giorni` per gli avvisi di uno studente, e per il suo ultimo accesso. */
$passano = static fn (int $id, int $giorni) => $pdo->exec(
    "UPDATE users SET created_at = created_at - INTERVAL {$giorni} DAY, last_seen_at = last_seen_at - INTERVAL {$giorni} DAY,
            inactivity_notice_at = inactivity_notice_at - INTERVAL {$giorni} DAY,
            inactivity_reminder_at = inactivity_reminder_at - INTERVAL {$giorni} DAY,
            inactivity_delete_on = inactivity_delete_on - INTERVAL {$giorni} DAY,
            inactivity_failed_at = inactivity_failed_at - INTERVAL {$giorni} DAY WHERE id = {$id}"
);
$file = [];

try {
    Settings::set('MAIL_TRANSPORT', 'smtp');
    Mailer::setTransport($raccolta);

    echo "1. Chi e' in scadenza\n";
    $inattivo = $crea('inattivo', '24 MONTH');
    $crea('quasi', '23 MONTH - INTERVAL 5 DAY');
    $crea('recente', '22 MONTH');
    $crea('mai', null);
    $crea('disattivato', '30 MONTH', 'studente', 0);
    $crea('tutor', '30 MONTH', 'tutor');
    $chiesta = $crea('chiesta', '30 MONTH');
    $pdo->exec("UPDATE users SET deletion_requested_at = NOW() WHERE id = {$chiesta}");

    $futuro = $corso('incontro futuro');
    $pdo->prepare('INSERT INTO live_sessions (module_id, title, starts_at, ends_at, created_by) VALUES (?, ?, NOW() + INTERVAL 10 DAY, NOW() + INTERVAL 11 DAY, (SELECT MIN(id) FROM users WHERE role = \'admin\'))')
        ->execute([$modulo($futuro, null), MARCHIO . ' incontro']);
    $iscrivi($crea('conincontro', '30 MONTH'), $futuro);
    $apre = $corso('modulo che apre');
    $modulo($apre, '20 DAY');
    $iscrivi($crea('conmodulo', '30 MONTH'), $apre);
    $iscrivi($crea('finito', '30 MONTH'), $apre, '40 MONTH', true);
    $vecchio = $corso('senza date');
    $modulo($vecchio, null);
    $iscrivi($crea('ametà', '30 MONTH'), $vecchio);
    $iscrivi($crea('iscrittoora', '30 MONTH'), $vecchio, '1 MONTH');
    $conAttestato = $crea('attestatonuovo', '30 MONTH');
    $iscrivi($conAttestato, $vecchio);
    $file[] = $attestato($conAttestato, $vecchio, '10 MONTH');

    $trovati = $inScadenza();
    foreach (['inattivo' => 'chi non accede da 24 mesi', 'quasi' => 'chi ci arriva entro 30 giorni', 'mai' => 'chi non e\' mai entrato, dalla registrazione',
        'finito' => 'chi ha finito il corso, anche se un suo modulo riapre', 'ametà' => 'chi ha lasciato un corso a meta\''] as $n => $chi) {
        check("si': {$chi}", in_array($n, $trovati, true), implode(', ', $trovati));
    }
    foreach (['recente' => 'chi e\' entrato 22 mesi fa', 'disattivato' => 'un account disattivato', 'tutor' => 'un tutor',
        'chiesta' => 'chi ha gia\' chiesto la cancellazione', 'conincontro' => 'chi ha un incontro in calendario',
        'conmodulo' => 'chi ha un modulo che deve ancora aprirsi', 'iscrittoora' => 'chi e\' stato iscritto un mese fa',
        'attestatonuovo' => 'chi ha un attestato di 10 mesi fa'] as $n => $chi) {
        check("no: {$chi}", !in_array($n, $trovati, true), implode(', ', $trovati));
    }

    $pdo->exec("DELETE FROM users WHERE email LIKE '%" . DOMINIO . "' AND id <> {$inattivo}");

    echo "\n2. Spenta, o con la posta su «Registro», non succede niente\n";
    AccountInattivi::imposta(false, null);
    AccountInattivi::giro();
    check('spenta: nessuna email e nessuna data', $raccolta->messaggi === [] && $senzaAvviso($inattivo));
    AccountInattivi::imposta(true, null);
    Settings::set('MAIL_TRANSPORT', 'log');
    AccountInattivi::giro();
    check('posta su «Registro»: nessuno risulta avvisato', $raccolta->messaggi === [] && $senzaAvviso($inattivo));
    Settings::set('MAIL_TRANSPORT', 'smtp');
    $elenco = AccountInattivi::giro(true);
    check('--prova elenca e non manda', $elenco['prova'] === ['primo avviso: inattivo' . DOMINIO] && $raccolta->messaggi === [], json_encode($elenco) ?: '');

    echo "\n3. Le due email, e la cancellazione\n";
    $percorso = $attestato($inattivo, $vecchio, '30 MONTH');
    $file[] = $percorso;
    AccountInattivi::giro();
    $data = date('d/m/Y', strtotime('+30 days'));
    $m = $a('inattivo');
    check('parte il primo avviso, con la data fra 30 giorni nell\'oggetto e nel testo', count($m) === 1
        && $m[0]->subject === "Il tuo account verrà cancellato il {$data}" && str_contains($m[0]->body, "Il {$data} verrà cancellato"), $m[0]->subject ?? '');
    check('con la pagina di accesso e senza segnaposto rimasti', isset($m[0]) && str_contains($m[0]->body, '/login')
        && preg_match('/\{(nome|data|link|organizzazione|contatto)\}/', $m[0]->body) === 0, $m[0]->body ?? '');
    AccountInattivi::giro();
    check('al giro dopo non riparte', count($a('inattivo')) === 1);
    $passano($inattivo, 22);
    AccountInattivi::giro();
    check('8 giorni prima: ancora niente', count($a('inattivo')) === 1);
    $passano($inattivo, 1);
    AccountInattivi::giro();
    $m = $a('inattivo');
    $ultima = date('d/m/Y', strtotime('+7 days'));
    check('7 giorni prima parte l\'ultimo avviso, con la stessa data', count($m) === 2
        && $m[1]->subject === "Ultimo avviso: il tuo account verrà cancellato il {$ultima}", $m[1]->subject ?? '');
    $passano($inattivo, 6);
    AccountInattivi::giro();
    check('il giorno prima l\'account c\'e\' ancora', $riga($inattivo) !== null);
    $passano($inattivo, 1);
    $esito = AccountInattivi::giro();
    check('il giorno scritto nell\'email l\'account viene cancellato', $riga($inattivo) === null && $esito['cancellati'] === 1, json_encode($esito) ?: '');
    check('con il suo attestato, anche il PDF sul server', !is_file(Upload::absolutePath($percorso)));

    echo "\n4. Che cosa ferma la cancellazione\n";
    $torna = $crea('torna', '25 MONTH');
    AccountInattivi::giro();
    $passano($torna, 23);
    AccountInattivi::giro();
    $passano($torna, 7);
    $pdo->exec("UPDATE users SET last_seen_at = NOW() WHERE id = {$torna}");
    AccountInattivi::giro();
    $r = $riga($torna);
    check('chi accede prima della data resta, e gli avvisi si azzerano', $r !== null && $r['inactivity_notice_at'] === null
        && $r['inactivity_reminder_at'] === null && $r['inactivity_delete_on'] === null);

    $fermo = $crea('fermo', '25 MONTH');
    AccountInattivi::giro();
    $passano($fermo, 60);
    AccountInattivi::giro();
    $m = $a('fermo');
    check('comando rimasto fermo 60 giorni: prima l\'ultimo avviso, con una settimana da oggi', $riga($fermo) !== null && count($m) === 2
        && str_contains($m[1]->subject, $ultima), $m[1]->subject ?? 'nessuna email');
    $passano($fermo, 7);
    AccountInattivi::giro();
    check('e si cancella solo dopo quella settimana', $riga($fermo) === null);

    $rifiutato = $crea('rifiutato', '25 MONTH');
    $raccolta->rifiuta = ['rifiutato' . DOMINIO];
    $esito = AccountInattivi::giro();
    $r = $riga($rifiutato);
    check('email non partita: nessuna data, e il comando lo dice', $r !== null && $r['inactivity_notice_at'] === null
        && $r['inactivity_failed_at'] !== null && $esito['fallite'] === ['rifiutato' . DOMINIO]);
    check('nello stesso giorno non si riprova', AccountInattivi::giro()['fallite'] === []);
    $passano($rifiutato, 90);
    check('dopo 90 giorni senza avviso l\'account c\'e\' ancora, e si riprova', AccountInattivi::giro()['fallite'] !== [] && $riga($rifiutato) !== null);
    $raccolta->rifiuta = [];
    $passano($rifiutato, 1);
    AccountInattivi::giro();
    $r = $riga($rifiutato);
    check('partita il giorno dopo: 30 giorni da oggi, non da prima', $r !== null && $r['inactivity_failed_at'] === null
        && $r['inactivity_delete_on'] === date('Y-m-d', strtotime('+30 days')), json_encode($r['inactivity_delete_on'] ?? null) ?: '');

    $raccolta->rifiuta = ['rifiutato' . DOMINIO];
    $passano($rifiutato, 40);
    AccountInattivi::giro();
    check('senza il secondo avviso non si cancella, anche a data passata', $riga($rifiutato) !== null && $riga($rifiutato)['inactivity_reminder_at'] === null);
    $raccolta->rifiuta = [];

    AccountInattivi::imposta(false, null);
    check('spegnendola gli avvisi non valgono piu\'', $senzaAvviso($rifiutato));

    echo "\n5. La cancellazione a mano toglie anche i file\n";
    $mano = $crea('amano', '1 MONTH');
    $percorso = $attestato($mano, $vecchio, '1 MONTH');
    $file[] = $percorso;
    CancellazioneAccount::esegui((array) UserModel::find($mano));
    check('via l\'account e il PDF del suo attestato', $riga($mano) === null && !is_file(Upload::absolutePath($percorso)));
} finally {
    Mailer::setTransport(null);
    foreach ($prima as $chiave => $valore) {
        Settings::set($chiave, $valore);
    }
    foreach ($file as $f) {
        @unlink(Upload::absolutePath($f));
    }
    $pulisci();
}

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;

exit($fail > 0 ? 1 : 0);
