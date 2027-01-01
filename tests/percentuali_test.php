<?php

declare(strict_types=1);

/**
 * Le percentuali di voti e progresso si leggono intere e per difetto, in
 * tutta la piattaforma (01/01/2027, Alessandro). La regola sta solo in
 * `App\Core\Percentuale`: qui si prova il conto, e si guarda che nessuna
 * pagina arrotondi per conto suo. Le pagine vere le apre
 * `tests/percentuali.js`.
 *
 * Nessun database e nessun browser.
 *
 * Esecuzione:  php tests/percentuali_test.php
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Core\Percentuale;
use App\Core\QuizScoring;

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

echo "1. Nessuna pagina arrotonda per conto suo\n";
$trovate = [];
foreach (['Views', 'Controllers', 'Core'] as $cartella) {
    $file = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../app/' . $cartella, FilesystemIterator::SKIP_DOTS));
    foreach ($file as $f) {
        foreach (file((string) $f) ?: [] as $n => $riga) {
            // Un voto o un progresso arrotondato, o stampato com'e' nel database.
            if (preg_match('/(number_format|round|ceil)\([^;]*(score_pct|scorePct|progress_pct|\$pct|\[\'pct\'\])[^;]*%/', $riga) === 1
                || preg_match('/<\?= \(float\) \$\w+\[\'(score_pct|progress_pct)\'\] \?>% /', $riga) === 1) {
                $trovate[] = basename((string) $f) . ':' . ($n + 1);
            }
        }
    }
}
check('voti e progresso passano tutti da «Percentuale»', $trovate === [], implode(', ', $trovate));

if (!class_exists(Percentuale::class)) {
    check('la regola c\'e\'', false);
    echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;
    exit(1);
}

echo "\n2. Intere e per difetto\n";
check('31,25 → 31%', Percentuale::intera('31.25') === '31%');
check('12,5 → 12%', Percentuale::intera(12.5) === '12%');
check('66,67 → 66%', Percentuale::intera('66.67') === '66%');
check('99,9 → 99%: il 100% solo quando c\'e\' tutto', Percentuale::intera(99.9) === '99%');
check('100 → 100%', Percentuale::intera('100.00') === '100%');
check('vuoto → 0%', Percentuale::intera(null) === '0%');

echo "\n3. Il voto che si legge va d'accordo con l'esito\n";
$contrari = [];
for ($soglia = 1; $soglia <= 100; $soglia++) {
    for ($domande = 1; $domande <= 50; $domande++) {
        for ($giuste = 0; $giuste <= $domande; $giuste++) {
            $pct = QuizScoring::percentuale($giuste, $domande);
            if (((int) Percentuale::intera($pct) >= $soglia) !== QuizScoring::superato($pct, $soglia, $domande)) {
                $contrari[] = "{$giuste}/{$domande} con {$soglia}%";
            }
        }
    }
}
check('ogni soglia, fino a 50 domande: si legge almeno la soglia solo se e\' superato', $contrari === [], implode(', ', array_slice($contrari, 0, 5)));

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;

exit($fail > 0 ? 1 : 0);
