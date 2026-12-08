<?php

declare(strict_types=1);

/**
 * Il foglio di stile compatto (01/12, Alessandro): `style.min.css` e' la
 * copia di `style.css` senza commenti e senza spazi superflui, generata da
 * `bin/foglio-compatto`, e le pagine la servono quando e' aggiornata.
 *
 * Esecuzione:  php tests/foglio_compatto_test.php
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Core\FoglioDiStile;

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

$css = __DIR__ . '/../public/assets/css';
$sorgente = (string) file_get_contents($css . '/style.css');
$compatto = is_file($css . '/style.min.css') ? (string) file_get_contents($css . '/style.min.css') : '';

check('style.min.css c\'e\' ed e\' aggiornato (php bin/foglio-compatto)', $compatto !== '' && $compatto === FoglioDiStile::comprimi($sorgente));
check('style.min.css e\' piu\' piccolo di almeno un terzo', $compatto !== '' && strlen($compatto) < strlen($sorgente) * 2 / 3,
    strlen($compatto) . ' su ' . strlen($sorgente));

// La compressione: via i commenti, intatte le stringhe, i calcoli e lo
// spazio prima delle pseudo-classi.
$prova = "/* nota */\n.a  .b :hover ,\n.c > .d {\n    content: \"/* non e' un commento */  ;\";\n    width: calc(100% - 2rem);\n    font: 1rem/1.5 \"Segoe UI\", sans-serif;\n}\n";
$atteso = ".a .b :hover,.c > .d{content:\"/* non e' un commento */  ;\";width:calc(100% - 2rem);font:1rem/1.5 \"Segoe UI\",sans-serif}\n";
$fatto = FoglioDiStile::comprimi($prova);
// I due punti restano come sono: «content: …» con lo spazio.
$atteso = str_replace(['content:"', 'width:calc', 'font:1rem'], ['content: "', 'width: calc', 'font: 1rem'], $atteso);
check('comprimi(): commenti via, stringhe e calcoli intatti', $fatto === $atteso, $fatto);

// Le pagine e l'editor chiedono il foglio a FoglioDiStile::href().
$viste = ['partials/shell.php', 'auth/_card.php', 'privacy/show.php', 'lessons/form.php', 'admin/settings/privacy.php'];
$fisse = array_filter($viste, static fn (string $v): bool => str_contains((string) file_get_contents(__DIR__ . '/../app/Views/' . $v), '/assets/css/style.css'));
check('nessuna vista scrive /assets/css/style.css a mano', $fisse === [], implode(', ', $fisse));

// Con la data di modifica nell'indirizzo (08/12), come gli script.
$scelto = filemtime($css . '/style.min.css') >= filemtime($css . '/style.css') ? 'style.min.css' : 'style.css';
check('href(): la copia compatta se aggiornata, con la data nell\'indirizzo',
    FoglioDiStile::href() === '/assets/css/' . $scelto . '?v=' . filemtime($css . '/' . $scelto), FoglioDiStile::href());

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
