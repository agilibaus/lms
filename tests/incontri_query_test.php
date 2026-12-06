<?php

declare(strict_types=1);

/**
 * Le query dell'elenco degli incontri non crescono con gli incontri.
 *
 * Esecuzione:  php tests/incontri_query_test.php
 *
 * Per lo studente l'elenco (Agenda, Sessioni live, la pagina di un
 * incontro) chiedeva per ogni incontro se il suo modulo era chiuso: due
 * query per incontro. La lezione rifaceva l'elenco intero per ogni incontro
 * del modulo. Ora i moduli chiusi si calcolano una volta per corso e
 * l'elenco una volta per pagina.
 *
 * COSA VERIFICA:
 *
 *   1. **Stesse query con 2 e con 4 incontri**, nell'elenco e nella scelta
 *      degli incontri da mostrare nella lezione.
 *   2. **Stesso risultato:** l'incontro di un modulo aperto c'e', quello di
 *      un modulo non ancora aperto no.
 *
 * Usa il database: un corso marcato `[prova-query-incontri]` con uno
 * studente creato qui, tolto alla fine.
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';
require __DIR__ . '/aiuti/query_contate.php';

use App\Core\Database;
use App\Core\LiveScope;
use App\Models\LiveSessionModel;

const MARCHIO = '[prova-query-incontri]';
const EMAIL = 'prova-query-incontri@esempio.invalid';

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

$pdo = Database::connection();

function pulisci(PDO $pdo): void
{
    $pdo->prepare('DELETE FROM courses WHERE title = :m')->execute(['m' => MARCHIO]);
    $pdo->prepare('DELETE FROM users WHERE email = :e')->execute(['e' => EMAIL]);
}

/** Un modulo con un incontro di tutto il corso fra due giorni; id dell'incontro. */
function moduloConIncontro(PDO $pdo, int $corso, int $posizione, ?string $apertura, int $autore): int
{
    $pdo->prepare('INSERT INTO modules (course_id, title, position, available_from) VALUES (:c, :t, :p, :a)')
        ->execute(['c' => $corso, 't' => 'Modulo ' . $posizione, 'p' => $posizione, 'a' => $apertura]);
    $modulo = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO live_sessions (module_id, title, starts_at, ends_at, created_by)
                   VALUES (:m, :t, NOW() + INTERVAL 2 DAY, NOW() + INTERVAL 2 DAY + INTERVAL 1 HOUR, :a)')
        ->execute(['m' => $modulo, 't' => 'Incontro ' . $posizione, 'a' => $autore]);

    return (int) $pdo->lastInsertId();
}

pulisci($pdo);
try {
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $pdo->prepare('INSERT INTO courses (title, slug, is_published, enrollment_mode, created_by) VALUES (:t, :s, 1, "open", :a)')
        ->execute(['t' => MARCHIO, 's' => 'prova-query-incontri-' . time(), 'a' => $admin]);
    $corso = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at, name_display) VALUES (:e, 'x', 'Prova', 'Incontri', 'studente', 1, NOW(), NOW(), 'full')")
        ->execute(['e' => EMAIL]);
    $studente = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO enrollments (user_id, course_id) VALUES (:u, :c)')->execute(['u' => $studente, 'c' => $corso]);
    $_SESSION = ['user_id' => $studente, 'user_role' => 'studente', 'user_name' => 'Prova', 'user_email' => EMAIL];

    $aperto = moduloConIncontro($pdo, $corso, 1, null, $admin);
    $chiuso = moduloConIncontro($pdo, $corso, 2, date('Y-m-d H:i:s', strtotime('+30 days')), $admin);
    $suoi = static fn (): array => array_values(array_filter(
        LiveSessionModel::forUser($studente),
        static fn (array $s): bool => (int) $s['course_id'] === $corso
    ));

    echo PHP_EOL . 'Query' . PHP_EOL;

    $elenco2 = contaQuery(static fn () => LiveScope::elencoDiUtente($studente));
    moduloConIncontro($pdo, $corso, 3, null, $admin);
    moduloConIncontro($pdo, $corso, 4, null, $admin);
    $elenco4 = contaQuery(static fn () => LiveScope::elencoDiUtente($studente));
    check('elenco: stesse query con 2 e 4 incontri', $elenco2 === $elenco4, "$elenco2 con 2 incontri, $elenco4 con 4");

    $lezione2 = contaQuery(static fn () => LiveScope::soloVisibili(array_slice($suoi(), 0, 2)));
    $lezione4 = contaQuery(static fn () => LiveScope::soloVisibili($suoi()));
    check('lezione: stesse query con 2 e 4 incontri', $lezione2 === $lezione4, "$lezione2 con 2 incontri, $lezione4 con 4");

    echo PHP_EOL . 'Risultato' . PHP_EOL;

    // Dal 06/12 l'incontro del modulo chiuso e' nell'elenco, segnato: si
    // vede in Agenda e in «Sessioni live», ma non si apre.
    $elenco = array_column(LiveScope::elencoDiUtente($studente), null, 'id');
    check('l incontro del modulo aperto c e, non segnato', isset($elenco[$aperto]) && !$elenco[$aperto]['modulo_chiuso']);
    check('quello del modulo non ancora aperto c e, segnato con la data', isset($elenco[$chiuso]) && $elenco[$chiuso]['modulo_chiuso']
        && $elenco[$chiuso]['modulo_apertura'] !== null);
    $visibili = array_map('intval', array_column(LiveScope::soloVisibili($suoi()), 'id'));
    check('nella lezione, lo stesso', in_array($aperto, $visibili, true) && !in_array($chiuso, $visibili, true));
} finally {
    pulisci($pdo);
}

echo PHP_EOL . "$ok OK, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
