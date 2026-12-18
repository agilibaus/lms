<?php

declare(strict_types=1);

/**
 * «Il tuo percorso» (18/12, `RiepilogoPercorso`): i nomi dei file, le
 * percentuali senza decimali, gli incontri del corso e il contenuto del PDF
 * di un corso, prima di Dompdf. La pagina e lo scaricamento li prova
 * `tests/il_tuo_percorso.js`.
 *
 * Usa lo studente di prova della semina (`stud@test.it`, corso del mondo A):
 * prima `php tests/semina_permessi.php`.
 *
 * Esecuzione:  php tests/il_tuo_percorso_test.php
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';

use App\Core\Database;
use App\Core\RiepilogoPercorso;
use App\Models\LiveSessionModel;
use App\Models\ReportModel;
use App\Models\RiepilogoPercorsoModel;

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

if (!class_exists(RiepilogoPercorso::class) || !method_exists(LiveSessionModel::class, 'delCorso')) {
    check('ci sono RiepilogoPercorso e LiveSessionModel::delCorso', false);
    echo PHP_EOL . "Totale: $ok superati, $fail falliti" . PHP_EOL;
    exit(1);
}

echo "1. I nomi dei file\n";
$usati = [];
$nomi = [];
foreach (['Corso Core Family', 'Genitori: figli/adolescenti?', 'corso core family', '  ...  ', 'Mindfulness per Genitori.', 'Perché sì'] as $titolo) {
    $nomi[] = RiepilogoPercorso::nomeFile($titolo, $usati);
}
check('il titolo del corso, con .pdf', $nomi[0] === 'Corso Core Family.pdf', $nomi[0]);
check('senza i caratteri che Windows non accetta', $nomi[1] === 'Genitori figli adolescenti.pdf', $nomi[1]);
check('due titoli uguali (anche per maiuscole) non si sovrascrivono nello zip', $nomi[2] === 'corso core family (2).pdf', $nomi[2]);
check('un titolo senza lettere diventa «Corso»', $nomi[3] === 'Corso.pdf', $nomi[3]);
check('niente punto prima di .pdf', $nomi[4] === 'Mindfulness per Genitori.pdf', $nomi[4]);
check('le lettere accentate restano', $nomi[5] === 'Perché sì.pdf', $nomi[5]);

echo "\n2. Le percentuali, senza decimali e per difetto\n";
check('31,25 → 31%', RiepilogoPercorso::percento('31.25') === '31%');
check('99,9 → 99%: il 100% solo a corso finito', RiepilogoPercorso::percento(99.9) === '99%');
check('100 → 100%', RiepilogoPercorso::percento('100.00') === '100%');
check('vuoto → 0%', RiepilogoPercorso::percento(null) === '0%');

echo "\n3. Gli incontri di un corso\n";
$db = Database::connection();
$corsoA = (int) $db->query("SELECT id FROM courses WHERE title = '[prova-permessi] mondo A'")->fetchColumn();
$gruppiA = array_map('intval', $db->query("SELECT group_id FROM group_course_access WHERE course_id = {$corsoA}")->fetchAll(PDO::FETCH_COLUMN));
$righe = [
    ['id' => 1, 'course_id' => $corsoA, 'group_id' => null],
    ['id' => 2, 'course_id' => $corsoA + 1000, 'group_id' => $gruppiA[0] ?? 0],
    ['id' => 3, 'course_id' => null, 'group_id' => $gruppiA[0] ?? 0],
    ['id' => 4, 'course_id' => null, 'group_id' => -1],
];
$tenuti = array_column(LiveSessionModel::delCorso($righe, $corsoA), 'id');
check('quelli di un suo modulo e quelli di un suo gruppo senza modulo', $gruppiA !== [] && $tenuti === [1, 3], implode(',', $tenuti));

echo "\n4. Il PDF di un corso\n";
$uid = (int) $db->query("SELECT id FROM users WHERE email = 'stud@test.it'")->fetchColumn();
$corso = array_values(array_filter(ReportModel::studentDetail($uid), static fn (array $c): bool => (int) $c['course_id'] === $corsoA))[0] ?? null;
$scheda = RiepilogoPercorsoModel::scheda($uid);

if ($corso === null || $scheda === null) {
    check('lo studente di prova e il suo corso (prima la semina)', false);
} else {
    $html = RiepilogoPercorso::html($uid, $scheda, $corso);
    // Il testo come si legge: senza lo stile, e uno spazio al posto di ogni
    // marcatore (le celle di una riga non si attaccano).
    $senzaStile = (string) preg_replace('#<style.*?</style>#s', ' ', $html);
    $testo = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', $senzaStile), ENT_QUOTES, 'UTF-8')));
    $parti = ['Scheda anagrafica', 'Riepilogo del corso', 'Stato di completamento', 'Risultati e valutazioni', 'Attestati'];
    $posizioni = array_map(static fn (string $t): int => (int) mb_strpos($testo, $t), $parti);
    $ordinate = $posizioni;
    sort($ordinate);
    check('le cinque parti, nell\'ordine deciso', !in_array(0, $posizioni, true) && $posizioni === $ordinate, implode(',', $posizioni));
    check('dice in cima che non e\' un attestato', str_contains($testo, 'Il tuo percorso [prova-permessi] mondo A Questo documento riassume il tuo percorso nel corso. Non è un attestato.'), mb_substr($testo, 0, 200));
    check('nome, cognome, email e registrazione dello studente', str_contains($testo, 'Nome ' . $scheda['first_name'])
        && str_contains($testo, 'Cognome ' . $scheda['last_name']) && str_contains($testo, 'Email ' . $scheda['email'])
        && str_contains($testo, 'Registrazione ' . date('d/m/Y', (int) strtotime((string) $scheda['created_at']))), $testo);
    check('niente telefono, citta\' e presentazione', !str_contains($testo, 'Telefono') && !str_contains($testo, 'Città') && !str_contains($testo, 'Presentazione'));
    check('l\'avanzamento senza decimali', str_contains($testo, 'Avanzamento ' . (int) floor((float) $corso['progress_pct']) . '%'), $testo);
    $gruppi = RiepilogoPercorsoModel::gruppi($uid, $corsoA);
    check('il gruppo con il suo tutor', $gruppi !== [] && str_contains($testo, 'Gruppo ' . $gruppi[0]['name'] . ', con ' . $gruppi[0]['tutor']), $testo);
    $moduli = RiepilogoPercorsoModel::moduli($uid, $corsoA);
    check('ogni modulo con le lezioni completate', $moduli !== [] && array_filter($moduli, static fn (array $m): bool
        => !str_contains($testo, $m['title']) || ($m['lezioni'] > 0 && !str_contains($testo, $m['fatte'] . ' di ' . $m['lezioni']))) === [], $testo);
    $incontri = mb_strpos($testo, 'Incontro dal vivo');
    check('le presenze stanno nello stato di completamento', $incontri !== false && $incontri > $posizioni[2] && $incontri < $posizioni[3], $testo);
    check('nessun «certificato»: si dice «attestato»', !preg_match('/certificat/i', $testo));
    check('Dompdf: niente flexbox ne\' grid', !preg_match('/display:\s*(flex|grid)/', $html));
}

echo PHP_EOL . "Totale: $ok superati, $fail falliti" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
