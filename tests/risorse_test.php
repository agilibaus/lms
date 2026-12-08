<?php

declare(strict_types=1);

/**
 * La data negli indirizzi degli script (08/12, Alessandro): le viste
 * chiedono a Risorsa::url() l'indirizzo di ogni script di `public/assets`,
 * cosi' dopo un aggiornamento il browser scarica i file cambiati senza
 * Ctrl+F5. Per il foglio di stile vedi tests/foglio_compatto_test.php.
 *
 * Esecuzione:  php tests/risorse_test.php
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Core\Risorsa;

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

$pubblica = __DIR__ . '/../public';

if (!class_exists(Risorsa::class)) {
    check('Risorsa::url() esiste', false);
} else {
    $url = Risorsa::url('/assets/js/annulla.js');
    check('un file che c\'e\': l\'indirizzo con la sua data di modifica',
        $url === '/assets/js/annulla.js?v=' . filemtime($pubblica . '/assets/js/annulla.js'), $url);
    check('un file che non c\'e\': l\'indirizzo cosi\' com\'e\'', Risorsa::url('/assets/js/non-esiste.js') === '/assets/js/non-esiste.js');
}

// Nessuna vista scrive a mano l'indirizzo di uno script di /assets.
$scritte = [];
$viste = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../app/Views', FilesystemIterator::SKIP_DOTS));
$contate = 0;

foreach ($viste as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }

    $testo = (string) file_get_contents($file->getPathname());
    $contate += preg_match_all('#<script src="<\?= App\\\\Core\\\\Risorsa::url\(\'/assets/#', $testo);

    if (preg_match_all('#<script[^>]*\ssrc="/assets/[^"]+"#', $testo, $m)) {
        $scritte[] = basename(dirname($file->getPathname())) . '/' . $file->getFilename() . ': ' . implode(', ', $m[0]);
    }
}

check('nessuna vista scrive a mano <script src="/assets/…">', $scritte === [], implode('; ', $scritte));
check('le viste chiedono a Risorsa::url() tutti i ' . $contate . ' script', $contate >= 60, (string) $contate);

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
