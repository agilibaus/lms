<?php

declare(strict_types=1);

/**
 * «Attestato», non «certificato» (11/12, Alessandro): in tutto quello che si
 * legge in Pistacchio «Certificato» diventa «Attestato» e «Certificati»
 * diventa «Attestati».
 *
 * Il test legge i file PHP di app/ e dell'installazione con il tokenizzatore
 * di PHP e guarda solo il testo che arriva a chi usa Pistacchio: le stringhe
 * e l'HTML delle viste, non i commenti. Cerca anche negli script, nel README
 * e nel manuale.
 *
 * Restano, perche' non sono la stessa parola o non si leggono:
 * - «Si certifica che» nel PDF e «presenza certificata» nella fruizione dei
 *   video (altri significati);
 * - i nomi interni in inglese (classi, tabelle, colonne, l'indirizzo
 *   /certificates e /verify), i commenti, la riga «[Certificati]» del log;
 * - le chiavi interne scritte in italiano minuscolo che non si mostrano
 *   (per esempio la colonna 'certificato' di un ordinamento), elencate qui
 *   sotto in AMMESSE, e le query SQL.
 *
 * Esecuzione:  php tests/attestato_test.php
 */

$radice = dirname(__DIR__);
$ok = 0;
$fail = 0;

function check(string $label, bool $condition, array $dettagli = []): void
{
    global $ok, $fail;
    $condition ? $ok++ : $fail++;
    echo ($condition ? '  OK   ' : '  FAIL ') . $label . PHP_EOL;

    if (!$condition) {
        foreach (array_slice($dettagli, 0, 40) as $d) {
            echo '         · ' . $d . PHP_EOL;
        }
    }
}

// La parola da non trovare: certificato, certificati, certificazione.
const PAROLA = '/certificat[oi]\b|certificazion[ei]\b/iu';

// Stringhe che contengono la parola ma non si leggono: chiavi interne.
const AMMESSE = [
    "'[Certificati] '",   // l'etichetta delle righe del log
    "'certificato'",      // chiavi di array e di ordinamento
    "'certificati'",
];

/** Le righe di testo letto (stringhe e HTML) che contengono la parola. */
function trovaInPhp(string $file): array
{
    $trovate = [];
    $codice = (string) file_get_contents($file);

    foreach (token_get_all($codice) as $token) {
        if (!is_array($token)) {
            continue;
        }

        [$tipo, $testo, $riga] = $token;

        if (!in_array($tipo, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)) {
            continue;
        }

        if (!preg_match(PAROLA, $testo)) {
            continue;
        }

        $pulito = trim($testo);

        // Le chiavi interne e le query SQL (per esempio «AS certificato»).
        if (in_array($pulito, AMMESSE, true) || preg_match('/^["\']\s*(SELECT|UPDATE|INSERT|DELETE|WITH)\b/i', $pulito)) {
            continue;
        }

        $trovate[] = $riga . ': ' . mb_substr(preg_replace('/\s+/', ' ', $pulito), 0, 120);
    }

    return $trovate;
}

echo 'Il testo letto nei file PHP (app/ e installazione)' . PHP_EOL;
$file = [];
foreach (['app', 'public/install'] as $cartella) {
    $giro = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($radice . '/' . $cartella, FilesystemIterator::SKIP_DOTS));
    foreach ($giro as $f) {
        if ($f->isFile() && $f->getExtension() === 'php') {
            $file[] = $f->getPathname();
        }
    }
}
sort($file);

$trovate = [];
foreach ($file as $f) {
    foreach (trovaInPhp($f) as $t) {
        $trovate[] = substr($f, strlen($radice) + 1) . ':' . $t;
    }
}
check('nessun «certificato» o «certificati» nel testo letto (' . count($file) . ' file)', $trovate === [], $trovate);

echo 'Le parole nuove ci sono' . PHP_EOL;
$menu = (string) file_get_contents($radice . '/app/Views/partials/shell.php');
check('il menu dice «Attestati»', str_contains($menu, '>Attestati</a>'));
$elenco = (string) file_get_contents($radice . '/app/Views/certificates/index.php');
check('la pagina si intitola «Attestati»', str_contains($elenco, '<h1>Attestati</h1>'));
$verifica = (string) file_get_contents($radice . '/app/Views/certificates/verify.php');
check('la verifica si chiama «Verifica attestato»', str_contains($verifica, "'Verifica attestato'"));
$controller = (string) file_get_contents($radice . '/app/Controllers/CertificateController.php');
check('il PDF scaricato si chiama «attestato-CODICE.pdf»', str_contains($controller, 'filename="attestato-'));
$modelli = (string) file_get_contents($radice . '/app/Core/Mail/Modelli.php');
check('l\'email «Corso completato» dice «Il tuo attestato è pronto»', str_contains($modelli, 'Il tuo attestato è pronto'));

echo 'Gli script, il README e il manuale' . PHP_EOL;
foreach (['public/assets/js', 'README.md', 'manuale.md'] as $dove) {
    $percorsi = is_dir($radice . '/' . $dove) ? (glob($radice . '/' . $dove . '/*.js') ?: []) : [$radice . '/' . $dove];
    $righe = [];
    foreach ($percorsi as $p) {
        foreach (file($p) ?: [] as $n => $riga) {
            // Nei documenti, i nomi interni fra apici inversi (`certificates`) non contano.
            $senzaCodice = preg_replace('/`[^`]*`/', '', $riga);
            if (preg_match(PAROLA, (string) $senzaCodice)) {
                $righe[] = basename($p) . ':' . ($n + 1) . ': ' . mb_substr(trim($riga), 0, 120);
            }
        }
    }
    check("nessun «certificato» in {$dove}", $righe === [], $righe);
}

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
