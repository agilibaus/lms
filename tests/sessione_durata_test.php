<?php

declare(strict_types=1);

/**
 * Quanto dura una sessione inattiva (09/12, Alessandro): 2 ore e mezza,
 * decise da Pistacchio e non dal PHP del server, con le sessioni nella
 * cartella `storage/sessions`.
 *
 * Esecuzione:  php tests/sessione_durata_test.php   (server di sviluppo acceso)
 */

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

$radice = dirname(__DIR__);
$cartella = $radice . '/storage/sessions';

// Le impostazioni dopo l'avvio, in un PHP a parte (l'avvio apre la sessione).
$codice = 'require "vendor/autoload.php"; App\Core\Sessione::avvia();'
    . ' echo json_encode([ini_get("session.gc_maxlifetime"), session_save_path(), ini_get("session.gc_probability")]);';
$uscita = (string) shell_exec('cd ' . escapeshellarg($radice) . ' && php -r ' . escapeshellarg($codice) . ' 2>&1');
$valori = json_decode($uscita, true);

check('una sessione inattiva dura 2 ore e mezza (9000 secondi)', is_array($valori) && $valori[0] === '9000', $uscita);
check('le sessioni stanno in storage/sessions', is_array($valori) && $valori[1] === realpath($cartella), $uscita);
check('la pulizia di PHP è accesa nella cartella', is_array($valori) && $valori[2] === '1', $uscita);

// Una pagina vera: il file della sessione nasce nella cartella.
$base = getenv('LMS_URL') ?: 'http://127.0.0.1:8123';
$intestazioni = @get_headers($base . '/login', true);
$cookie = implode(';', (array) ($intestazioni['Set-Cookie'] ?? []));
preg_match('/PHPSESSID=([A-Za-z0-9,-]+)/', $cookie, $m);
clearstatcache();
check('la pagina di accesso scrive la sessione in storage/sessions', isset($m[1]) && is_file($cartella . '/sess_' . $m[1]), $cookie);

// La cartella c'e' nel repository, il suo contenuto no.
$ignorato = trim((string) shell_exec('cd ' . escapeshellarg($radice) . ' && git check-ignore storage/sessions/sess_prova'));
check('le sessioni non vanno su GitHub', $ignorato === 'storage/sessions/sess_prova', $ignorato);

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
