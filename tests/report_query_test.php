<?php

declare(strict_types=1);

/**
 * Le query dei Report non crescono con i gruppi e con gli incontri.
 *
 * Esecuzione:  php tests/report_query_test.php
 *
 * Per tutor e assistenti i Report ricalcolavano i gruppi e i corsi del
 * perimetro per ogni incontro dell'elenco, leggendo i gruppi tutor per
 * tutor e i corsi gruppo per gruppo. Ora si calcolano una volta per
 * richiesta, con una query ciascuno.
 *
 * COSA VERIFICA:
 *
 *   1. **Report › Incontri dal vivo, per l'assistente: stesse query** con un
 *      tutor (2 gruppi, 2 incontri) e con due (4 gruppi, 4 incontri).
 *   2. **Stessi dati di prima:** i gruppi di più tutor nell'ordine di
 *      sempre (tutor per tutor, per nome), i corsi dei gruppi gli stessi.
 *
 * Usa il database: gruppi e corsi marcati `[prova-query-report]` e tre
 * utenti creati qui, tolti alla fine.
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';
require __DIR__ . '/aiuti/query_contate.php';

use App\Controllers\ReportController;
use App\Core\Database;
use App\Models\CourseModel;
use App\Models\GroupModel;
use App\Models\UserModel;

const MARCHIO = '[prova-query-report]';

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
    $pdo->prepare('DELETE FROM `groups` WHERE name LIKE :m')->execute(['m' => MARCHIO . '%']);
    $pdo->prepare('DELETE FROM courses WHERE title LIKE :m')->execute(['m' => MARCHIO . '%']);
    $pdo->prepare('DELETE FROM users WHERE email LIKE :e')->execute(['e' => 'prova-query-report-%@esempio.invalid']);
}

/** Due gruppi del tutor, ciascuno con un corso e un incontro. */
function dueGruppi(PDO $pdo, int $tutor, string $nome, int $autore): void
{
    foreach (['B', 'A'] as $lettera) {
        $corso = CourseModel::create(MARCHIO . " $nome $lettera", 'prova-query-report-' . $nome . $lettera . '-' . time(), null, true, $autore);
        $pdo->prepare('INSERT INTO `groups` (name, tutor_id) VALUES (:n, :t)')->execute(['n' => MARCHIO . " $nome $lettera", 't' => $tutor]);
        $gruppo = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO group_course_access (group_id, course_id) VALUES (:g, :c)')->execute(['g' => $gruppo, 'c' => $corso]);
        $pdo->prepare('INSERT INTO live_sessions (group_id, title, starts_at, ends_at, created_by)
                       VALUES (:g, :t, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 2 DAY + INTERVAL 1 HOUR, :a)')
            ->execute(['g' => $gruppo, 't' => MARCHIO, 'a' => $autore]);
    }
}

pulisci($pdo);
try {
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $assistente = UserModel::create('prova-query-report-a@esempio.invalid', 'Password1!', 'Prova', 'Assistente', 'assistente');
    $tutor1 = UserModel::create('prova-query-report-t1@esempio.invalid', 'Password1!', 'Prova', 'Tutor1', 'tutor');
    $tutor2 = UserModel::create('prova-query-report-t2@esempio.invalid', 'Password1!', 'Prova', 'Tutor2', 'tutor');
    dueGruppi($pdo, $tutor1, 'uno', $admin);
    dueGruppi($pdo, $tutor2, 'due', $admin);
    $_SESSION = ['user_id' => $assistente, 'user_role' => 'assistente', 'user_name' => 'Prova', 'user_email' => 'prova-query-report-a@esempio.invalid'];

    $incontri = static fn (): int => contaQuery(static function (): void {
        ob_start();
        try {
            (new ReportController())->lista(['sezione' => 'live']);
        } finally {
            $GLOBALS['pagina'] = (string) ob_get_clean();
        }
    });

    echo PHP_EOL . 'Query' . PHP_EOL;

    UserModel::setAssistantTutors($assistente, 'assistente', [$tutor1]);
    $uno = $incontri();
    $righeUno = substr_count($GLOBALS['pagina'], MARCHIO);
    UserModel::setAssistantTutors($assistente, 'assistente', [$tutor1, $tutor2]);
    $due = $incontri();
    $righeDue = substr_count($GLOBALS['pagina'], MARCHIO);

    check('l elenco mostra gli incontri dei gruppi seguiti', $righeUno > 0 && $righeDue > $righeUno, "$righeUno con un tutor, $righeDue con due");
    check('stesse query con uno e con due tutor', $uno === $due, "$uno con un tutor, $due con due");

    echo PHP_EOL . 'Stessi dati di prima' . PHP_EOL;

    foreach ([[$tutor1, $tutor2], [$tutor2, $tutor1]] as $tutor) {
        $unoPerUno = array_merge(...array_map(static fn (int $t): array => GroupModel::forTutor($t), $tutor));
        check('i gruppi di ' . ($tutor[0] === $tutor1 ? 'tutor1 e tutor2' : 'tutor2 e tutor1') . ', nello stesso ordine', GroupModel::forTutors($tutor) === $unoPerUno);
    }
    $gruppi = array_map(static fn (array $g): int => (int) $g['id'], GroupModel::forTutors([$tutor1, $tutor2]));
    $corsi = [];
    foreach ($gruppi as $g) {
        foreach (GroupModel::courses($g) as $c) {
            $corsi[] = (int) $c['id'];
        }
    }
    $insieme = GroupModel::courseIdsForGroups($gruppi);
    sort($corsi);
    sort($insieme);
    check('i corsi dei gruppi', $insieme === array_values(array_unique($corsi)) && count($insieme) === 4);
} finally {
    pulisci($pdo);
}

echo PHP_EOL . "$ok OK, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
