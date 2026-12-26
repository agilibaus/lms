<?php

declare(strict_types=1);

/**
 * Il menu «Gruppo» dei report di un corso (26/12, `FiltroGruppo`): le voci,
 * la scelta letta dall'indirizzo, e quello che si ignora. Senza database.
 *
 * Esecuzione:  php tests/filtro_gruppo_test.php
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Core\FiltroGruppo;
use App\Core\Ritorno;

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

$g = static fn (int $id, string $nome, ?string $codice): array
    => ['id' => $id, 'code' => $codice, 'nome_staff' => $nome . ($codice === null ? '' : ' · ' . $codice)];
$lungo = str_repeat('è', 60);
$gruppi = [$g(5, 'Giallo', '2026'), $g(9, 'Giallo', 'Aurora'), $g(4, 'Rosso', null), $g(6, 'Verde', null), $g(7, 'Viola', 'AURORA'), $g(8, 'Viola', $lungo), $g(3, 'Zeta', $lungo)];
$con = static fn (mixed $v, bool $senza = true): FiltroGruppo => new FiltroGruppo($gruppi, $senza, ['gruppo' => $v]);

$f = new FiltroGruppo($gruppi, true, []);
check('senza scelta: tutti', $f->scelta() === null && $f->gruppiScelti() === [] && $f->etichetta() === null && $f->indirizzo('/x') === '/x');
check('per codice solo quelli con almeno due gruppi, maiuscole a parte; senza codice non fanno un\'edizione',
    $f->codici() === ['codice-7' => 'Aurora (2 gruppi)', 'codice-3' => $lungo . ' (2 gruppi)'], (string) json_encode($f->codici(), JSON_UNESCAPED_UNICODE));
check('per gruppo tutti, nell\'ordine in cui arrivano', array_keys($f->gruppi()) === [5, 9, 4, 6, 7, 8, 3]);

$f = $con('codice-9');
check('un codice prende tutti i suoi gruppi, da qualunque dei due si parta', $f->gruppiScelti() === [9, 7] && $f->scelta() === 'codice-7' && $con('codice-7')->scelta() === 'codice-7');
check('la scelta passa agli altri report', $f->indirizzo('/a') === '/a?gruppo=codice-7' && $f->indirizzo('/a?b=1') === '/a?b=1&gruppo=codice-7');
check('il nome del file dice il codice', $f->etichetta() === 'Aurora');
check('un codice lungo resta nell\'indirizzo di ritorno', Ritorno::pulisci(['gruppo' => (string) $con('codice-8')->scelta()]) === ['gruppo' => 'codice-3']);

$f = $con('5');
check('un gruppo solo, come nella Griglia di prima', $f->gruppiScelti() === [5] && $f->etichetta() === 'Giallo · 2026');
check('un codice che ha un gruppo solo vale come quel gruppo', $con('codice-5')->scelta() === '5');

$f = $con('nessuno');
check('senza gruppo', $f->senzaGruppo() && $f->gruppiScelti() === [] && $f->etichetta() === 'Senza gruppo');
check('senza gruppo, se non c\'e\' nessuno o chi guarda non lo vede: tutti', $con('nessuno', false)->scelta() === null);

$ignorati = array_filter(['99', 'codice-99', 'codice-', '5 OR 1=1', '-5', ['5'], '', 'codice-Aurora'], static fn (mixed $v): bool => $con($v)->scelta() !== null);
check('un gruppo non suo o un valore inventato: tutti', $ignorati === [], (string) json_encode($ignorati));

check('un gruppo solo: niente menu, e la scelta si ignora', !(new FiltroGruppo([$gruppi[0]], false, []))->disponibile()
    && (new FiltroGruppo([$gruppi[0]], false, ['gruppo' => '5']))->scelta() === null);
check('un gruppo e qualcuno senza: il menu serve', (new FiltroGruppo([$gruppi[0]], true, []))->disponibile());

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
