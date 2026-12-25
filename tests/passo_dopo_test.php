<?php

declare(strict_types=1);

/**
 * Test del passo dopo una lezione completata (15/12, `Percorso::passoDopo`),
 * senza database: il pulsante giusto in ogni punto del corso, e mai una
 * porta chiusa.
 *
 * Esecuzione:  php tests/passo_dopo_test.php
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Core\CourseAccess;
use App\Core\Percorso;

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

// Il corso 5: modulo 1 con due lezioni e il questionario 91, modulo 2 vuoto
// (in costruzione), modulo 3 con una lezione, modulo 4 con il solo
// questionario 94, la verifica finale 5 con il questionario 95.
$moduli = [['id' => 1], ['id' => 2], ['id' => 3], ['id' => 4], ['id' => 5, 'is_final' => 1]];
$lezioni = [1 => [['id' => 10], ['id' => 11]], 2 => [], 3 => [['id' => 30]], 4 => [], 5 => []];
$quiz = [1 => ['id' => 91], 2 => null, 3 => null, 4 => ['id' => 94], 5 => ['id' => 95]];

$passo = static fn (int $lezione, array $fatte, array $superati = [], array $chiusi = [], ?array $q = null, ?array $m = null): array
    => Percorso::passoDopo($lezione, 5, $m ?? $moduli, $lezioni, $fatte, $q ?? $quiz, $superati, $chiusi);
$e = static fn (array $p, string $comando, string $indirizzo, ?string $frase = null): bool
    => $p === ['comando' => $comando, 'indirizzo' => $indirizzo, 'frase' => $frase];
$mostra = static fn (array $p): string => (string) json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

// ---------------------------------------------------------------
echo 'Dentro il modulo' . PHP_EOL;

$p = $passo(10, [10]);
check('un\'altra lezione dopo: «Vai alla lezione successiva»', $e($p, 'Vai alla lezione successiva', '/lessons/11'), $mostra($p));

$p = $passo(10, [10, 11]);
check('anche se la successiva e\' gia\' completata', $e($p, 'Vai alla lezione successiva', '/lessons/11'), $mostra($p));

$p = $passo(11, [10, 11]);
check('ultima lezione, questionario da fare: «Vai al questionario»', $e($p, 'Vai al questionario', '/quizzes/91'), $mostra($p));

$p = $passo(11, [11]);
check('ultima lezione ma una prima saltata: il questionario e\' chiuso, la frase e «Torna al corso»',
    $e($p, 'Torna al corso', '/courses/5', 'Il questionario si apre quando hai completato tutte le lezioni del modulo.'), $mostra($p));

// ---------------------------------------------------------------
echo PHP_EOL . 'Il modulo dopo' . PHP_EOL;

$p = $passo(11, [10, 11], [1 => true]);
check('questionario superato: «Vai al modulo successivo», alla sua prima lezione, saltando quello vuoto',
    $e($p, 'Vai al modulo successivo', '/lessons/30'), $mostra($p));

$p = $passo(11, [10, 11], [], [], [1 => null] + $quiz);
check('modulo senza questionario: «Vai al modulo successivo»', $e($p, 'Vai al modulo successivo', '/lessons/30'), $mostra($p));

$p = $passo(30, [10, 11, 30], [1 => true]);
check('il modulo dopo ha solo il questionario: «Vai al modulo successivo», al questionario',
    $e($p, 'Vai al modulo successivo', '/quizzes/94'), $mostra($p));

$p = $passo(11, [10, 11], [1 => true], [3 => ['motivo' => CourseAccess::MOTIVO_DATA, 'available_from' => '2026-12-20 00:00:00']]);
check('il modulo dopo si apre piu\' avanti: la data e «Torna al corso»',
    $e($p, 'Torna al corso', '/courses/5', 'Il prossimo modulo si apre il 20/12/2026.'), $mostra($p));

$p = $passo(11, [10, 11], [1 => true], [3 => ['motivo' => CourseAccess::MOTIVO_DATA, 'available_from' => '2026-12-20 18:30:00']]);
check('con l\'ora, se non e\' la mezzanotte', $p['frase'] === 'Il prossimo modulo si apre il 20/12/2026 alle 18:30.', $mostra($p));

$p = $passo(11, [10, 11], [1 => true], [3 => ['motivo' => CourseAccess::MOTIVO_QUIZ, 'available_from' => null]]);
check('chiuso per un questionario (non dovrebbe capitare): «Torna al corso», senza frase',
    $e($p, 'Torna al corso', '/courses/5'), $mostra($p));

// ---------------------------------------------------------------
echo PHP_EOL . 'La fine del corso' . PHP_EOL;

// Il corso senza il modulo 4: dopo il 3 viene la verifica finale.
$moduliF = [['id' => 1], ['id' => 3], ['id' => 5, 'is_final' => 1]];
$tutto = [10, 11, 30];

$p = $passo(30, $tutto, [1 => true], [], null, $moduliF);
check('ultima lezione, resta la verifica finale: «Vai alla verifica finale»',
    $e($p, 'Vai alla verifica finale', '/quizzes/95'), $mostra($p));

$p = $passo(30, [11, 30], [1 => true], [], null, $moduliF);
check('la verifica aspetta ancora un modulo: la frase e «Torna al corso»',
    $e($p, 'Torna al corso', '/courses/5', 'La verifica finale si apre quando hai completato i moduli precedenti.'), $mostra($p));

$p = $passo(30, $tutto, [1 => true], [5 => ['motivo' => CourseAccess::MOTIVO_DATA, 'available_from' => '2027-01-10']], null, $moduliF);
check('la verifica si apre piu\' avanti: la data e «Torna al corso»',
    $e($p, 'Torna al corso', '/courses/5', 'La verifica finale si apre il 10/01/2027.'), $mostra($p));

$p = $passo(30, $tutto, [1 => true, 5 => true], [], null, $moduliF);
check('verifica gia\' superata: «Torna al corso»', $e($p, 'Torna al corso', '/courses/5'), $mostra($p));

$p = $passo(30, $tutto, [1 => true], [], null, [['id' => 1], ['id' => 3]]);
check('ultima lezione di un corso senza verifica: «Torna al corso»', $e($p, 'Torna al corso', '/courses/5'), $mostra($p));

$p = $passo(30, $tutto, [1 => true], [], null, [['id' => 1], ['id' => 3], ['id' => 2]]);
check('dopo ci sono solo moduli vuoti: «Torna al corso»', $e($p, 'Torna al corso', '/courses/5'), $mostra($p));

// ---------------------------------------------------------------
echo PHP_EOL . "Totale: $ok superati, $fail falliti" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
