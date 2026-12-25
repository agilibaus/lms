<?php

declare(strict_types=1);

/**
 * Test della consegna dei file H5P (25/12), senza server e senza database: il
 * file arriva intero e la richiesta finisce li', senza errori.
 *
 * `H5PController::manda()` era dichiarata `never` («non ritorna mai»), ma
 * consegnato il file ritorna: PHP dava un errore fatale dopo ogni file. Lo
 * studente non se ne accorgeva, perche' il file era gia' partito; il registro
 * degli errori si riempiva, una voce per ogni file di ogni esercizio.
 *
 * Esecuzione:  php tests/h5p_consegna_test.php
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Controllers\H5PController;
use App\Core\H5PArchivio;

// Come in filestream_test.php: dopo il primo echo PHP non accetta piu' header().
ob_start();

$ok = 0;
$fail = 0;

function check(string $label, bool $condition): void
{
    global $ok, $fail;
    $condition ? $ok++ : $fail++;
    echo ($condition ? '  OK   ' : '  FAIL ') . $label . PHP_EOL;
}

/**
 * Una consegna: il corpo che esce e l'eventuale errore.
 *
 * @param array<string, string> $params
 * @return array{corpo: string, errore: string}
 */
function consegnaH5P(string $dir, array $params, ?string $range = null): array
{
    unset($_SERVER['HTTP_RANGE']);

    if ($range !== null) {
        $_SERVER['HTTP_RANGE'] = $range;
    }

    $manda = new ReflectionMethod(H5PController::class, 'manda');
    $errore = '';
    ob_start();

    try {
        $manda->invoke(new H5PController(), $dir, $params);
    } catch (Throwable $e) {
        $errore = ' — ' . get_class($e) . ': ' . $e->getMessage();
    }

    return ['corpo' => (string) ob_get_clean(), 'errore' => $errore];
}

$file = [
    'h5p.json' => '{"title":"Prova"}',
    'content/content.json' => '{"domanda":"Perché?"}',
    'content/images/segno.svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>',
    'H5P.Prova-1.0/prova.js' => 'var prova = 1;',
    'H5P.Prova-1.0/prova.css' => '.prova { margin: 0; }',
];
$cera = is_dir(H5PArchivio::RADICE);

// La cartella di un questionario (`q…`) e quella di una lezione (`l…`), con un
// numero che non esiste.
foreach (['q999997-0123456789ab' => 'questionario', 'l999997-0123456789ab' => 'lezione'] as $dir => $dove) {
    echo PHP_EOL . 'Un esercizio di: ' . $dove . PHP_EOL;

    foreach ($file as $nome => $contenuto) {
        $percorso = H5PArchivio::RADICE . '/' . $dir . '/' . $nome;

        if (!is_dir(dirname($percorso))) {
            mkdir(dirname($percorso), 0775, true);
        }

        file_put_contents($percorso, $contenuto);
    }

    foreach ($file as $nome => $contenuto) {
        $params = [];

        foreach (explode('/', $nome) as $i => $segmento) {
            $params['p' . ($i + 1)] = $segmento;
        }

        $esito = consegnaH5P($dir, $params);
        check($nome . ': arriva intero', $esito['corpo'] === $contenuto);
        check($nome . ': nessun errore dopo la consegna' . $esito['errore'], $esito['errore'] === '');
    }

    $esito = consegnaH5P($dir, ['p1' => 'h5p.json'], 'bytes=0-3');
    check('una parte del file (Range), senza errori', $esito === ['corpo' => '{"ti', 'errore' => '']);

    H5PArchivio::elimina($dir);
    check('la cartella di prova e\' stata tolta', !is_dir(H5PArchivio::RADICE . '/' . $dir));
}

if (!$cera) {
    @rmdir(H5PArchivio::RADICE);
}

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;
ob_end_flush();

exit(min(1, $fail));
