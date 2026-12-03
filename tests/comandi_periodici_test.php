<?php

declare(strict_types=1);

/**
 * I comandi periodici come li descrivono README, manuale e commenti (03/12).
 *
 * - `storage/logs` arriva con il clone: i tre comandi da cron scrivono lì il
 *   loro registro, e senza la cartella il cron fallisce prima di partire.
 *   Fino al 03/12 andava creata a mano, e il README non lo diceva.
 * - `bin/avvisi` gira ogni quarto d'ora, ovunque se ne parli: il manuale
 *   diceva ogni cinque minuti, il README e il codice ogni quarto d'ora, e
 *   Impostazioni › «Comandi pianificati» ogni 5 minuti (fino alla 0546).
 *   Decide Alessandro (03/12): quarto d'ora, venti conferme per giro.
 *
 * Esecuzione:  php tests/comandi_periodici_test.php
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

// 1. La cartella dei registri è nel repository (un clone la porta con sé).
$tracciati = (string) shell_exec('git -C ' . escapeshellarg($radice) . ' ls-files storage/logs');
check('storage/logs arriva con il clone', str_contains($tracciati, 'storage/logs/.gitkeep'), 'manca storage/logs/.gitkeep');

// 2. Ogni riga che parla di avvisi e di una frequenza dice un quarto d'ora.
$file = ['README.md', 'manuale.md', 'bin/avvisi', 'app/Core/Avvisi.php', 'app/Core/ComandiPianificati.php'];
$diverse = [];

foreach ($file as $nome) {
    foreach (file($radice . '/' . $nome) as $i => $riga) {
        if (!preg_match('~\\bavvisi\\b~', $riga)) {
            continue;
        }

        $frequenza = preg_match('~\*\\\\?/(\d+)~', $riga, $m) ? $m[1]
            : (preg_match('~/mo (\d+)~', $riga, $m) ? $m[1] : null);
        $parole = preg_match('~ogni (5|cinque) minuti~i', $riga) === 1;

        if (($frequenza !== null && $frequenza !== '15') || $parole) {
            $diverse[] = $nome . ':' . ($i + 1);
        }
    }
}

check('bin/avvisi: ogni quarto d\'ora in tutti i testi', $diverse === [], implode(', ', $diverse));

// 3. La tabella di Impostazioni › «Comandi pianificati» dice lo stesso.
require_once $radice . '/app/Core/ComandiPianificati.php';
$avvisi = array_values(array_filter(
    \App\Core\ComandiPianificati::COMANDI,
    static fn (array $c): bool => $c['file'] === 'bin/avvisi'
))[0] ?? [];
check('Comandi pianificati: Avvisi «ogni 15 minuti»', ($avvisi['frequenza'] ?? '') === 'ogni 15 minuti', 'dice: ' . ($avvisi['frequenza'] ?? 'niente'));

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
