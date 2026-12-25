<?php

declare(strict_types=1);

/**
 * Le altezze legate allo schermo seguono la parte visibile (13/12,
 * Alessandro): su Chrome per Android e sui tablet `100vh` conta anche la
 * barra dell'indirizzo, e in fondo alla pagina restavano fuori il nome
 * dell'utente, «Esci» e la riga del programma.
 *
 * Ogni `height`, `min-height` e `max-height` con `100vh` in style.css deve
 * avere subito sotto la stessa regola con `100dvh` (chi non conosce dvh
 * tiene vh). E style.min.css deve essere stato rifatto (bin/foglio-compatto).
 *
 * Il difetto non si vede con il browser dei test, che non ha la barra
 * dell'indirizzo: per questo il controllo legge il foglio.
 *
 * Esecuzione:  php tests/altezza_schermo_test.php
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
$righe = file($radice . '/public/assets/css/style.css', FILE_IGNORE_NEW_LINES) ?: [];
$trovate = 0;
$senza = [];

foreach ($righe as $i => $riga) {
    if (!preg_match('/^\s*((?:min-|max-)?height):\s*(.*100vh.*);\s*$/', $riga, $m)) {
        continue;
    }

    $trovate++;
    $attesa = $m[1] . ': ' . str_replace('100vh', '100dvh', $m[2]) . ';';

    if (trim($righe[$i + 1] ?? '') !== $attesa) {
        $senza[] = 'riga ' . ($i + 1) . ': ' . trim($riga);
    }
}

echo PHP_EOL . 'style.css' . PHP_EOL;
check('le regole con 100vh ci sono (' . $trovate . ')', $trovate >= 6);
check('ognuna ha sotto la stessa con 100dvh', $senza === [], implode(' | ', $senza));

$css = implode("\n", $righe);
check('la barra laterale del computer: height 100dvh',
    (bool) preg_match('/\.sidebar \{\s*position: sticky;\s*top: 0;\s*align-self: flex-start;\s*height: 100vh;\s*height: 100dvh;/', $css));
check('la pagina: min-height 100dvh', (bool) preg_match('/\.app-shell \{\s*display: flex;\s*min-height: 100vh;\s*min-height: 100dvh;/', $css));

echo PHP_EOL . 'style.min.css' . PHP_EOL;
$min = (string) file_get_contents($radice . '/public/assets/css/style.min.css');
// Solo le dichiarazioni, non i commenti.
$conta = static fn (string $testo, string $unita): int => (int) preg_match_all('/height:\s*(?:calc\()?100' . $unita . '\b/', $testo);
foreach (['dvh', 'vh'] as $unita) {
    check('rifatto: ha tutte le ' . $unita, $conta($min, $unita) === $conta($css, $unita),
        $conta($min, $unita) . ' contro ' . $conta($css, $unita));
}

echo PHP_EOL . "$ok OK, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
