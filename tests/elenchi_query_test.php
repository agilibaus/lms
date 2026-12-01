<?php

declare(strict_types=1);

/**
 * Tre elenchi che facevano una query per riga.
 *
 * Esecuzione:  php tests/elenchi_query_test.php
 *
 *   - **Sessioni live** chiedeva per ogni incontro se il gruppo era del tutor
 *     (`LiveScope::gestibile`). Ora i gruppi del tutor si leggono una volta.
 *   - **Gruppi** chiedeva per ogni gruppo se chi guarda ne apre la pagina
 *     (`GroupPeers::canViewGroup`). Ora `viewableGroups` lo dice per tutti.
 *   - **Tre parole** cercava modulo per modulo l'ultimo con delle parole.
 *     Ora `TreParoleModel::moduliConParole` li trova in una query.
 *
 * COSA VERIFICA, per ognuno: **stesse query con 2 e con 4 righe**, e **lo
 * stesso risultato** della regola chiesta riga per riga.
 *
 * Usa il database: gruppi e corso marcati `[prova-query-elenchi]` e tre
 * utenti creati qui, tolti alla fine.
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';
require __DIR__ . '/aiuti/query_contate.php';

use App\Auth\GroupPeers;
use App\Controllers\TreParoleController;
use App\Core\Database;
use App\Core\LiveScope;
use App\Models\CourseModel;
use App\Models\TreParoleModel;
use App\Models\UserModel;

const MARCHIO = '[prova-query-elenchi]';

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
    $pdo->prepare('DELETE FROM users WHERE email LIKE :e')->execute(['e' => 'prova-query-elenchi-%@esempio.invalid']);
}

function gruppo(PDO $pdo, int $tutor, string $nome): int
{
    $pdo->prepare('INSERT INTO `groups` (name, tutor_id) VALUES (:n, :t)')->execute(['n' => MARCHIO . ' ' . $nome, 't' => $tutor]);

    return (int) $pdo->lastInsertId();
}

function come(int $utente, string $ruolo): void
{
    $_SESSION = ['user_id' => $utente, 'user_role' => $ruolo, 'user_name' => 'Prova', 'user_email' => 'prova-query-elenchi@esempio.invalid'];
}

pulisci($pdo);
try {
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $tutor = UserModel::create('prova-query-elenchi-t@esempio.invalid', 'Password1!', 'Prova', 'Tutor', 'tutor');
    $altro = UserModel::create('prova-query-elenchi-a@esempio.invalid', 'Password1!', 'Prova', 'Altro', 'tutor');
    $studente = UserModel::create('prova-query-elenchi-s@esempio.invalid', 'Password1!', 'Prova', 'Studente', 'studente');
    $suoi = [gruppo($pdo, $tutor, 'uno'), gruppo($pdo, $tutor, 'due')];
    $diAltri = [gruppo($pdo, $altro, 'tre'), gruppo($pdo, $altro, 'quattro')];
    $pdo->prepare('INSERT INTO group_members (group_id, user_id) VALUES (:g, :u)')->execute(['g' => $diAltri[0], 'u' => $studente]);
    $tutti = array_merge($suoi, $diAltri);
    $incontri = static fn (array $gruppi): array => array_map(static fn (int $g): array => ['group_id' => $g], $gruppi);

    echo PHP_EOL . 'Sessioni live: il gruppo e del tutor?' . PHP_EOL;

    come($tutor, 'tutor');
    $gestibili = static fn (array $gruppi): callable => static function () use ($incontri, $gruppi): void {
        // Una richiesta nuova: senza i gruppi del tutor gia' letti.
        $memoria = new ReflectionClass(LiveScope::class);
        if ($memoria->hasProperty('gruppiDelTutor')) {
            $memoria->setStaticPropertyValue('gruppiDelTutor', []);
        }
        foreach ($incontri($gruppi) as $s) {
            LiveScope::gestibile($s);
        }
    };
    $due = contaQuery($gestibili($suoi));
    $quattro = contaQuery($gestibili($tutti));
    check('stesse query con 2 e 4 incontri', $due === $quattro, "$due con 2 incontri, $quattro con 4");
    check('i suoi si, quelli di un altro tutor no', array_map(static fn (array $s): bool => LiveScope::gestibile($s), $incontri($tutti)) === [true, true, false, false]);

    echo PHP_EOL . 'Gruppi: chi apre la pagina del gruppo?' . PHP_EOL;

    $due = contaQuery(static fn () => GroupPeers::viewableGroups($tutor, $suoi));
    $quattro = contaQuery(static fn () => GroupPeers::viewableGroups($tutor, $tutti));
    check('stesse query con 2 e 4 gruppi', $due === $quattro, "$due con 2 gruppi, $quattro con 4");
    foreach ([[$tutor, 'tutor'], [$studente, 'studente'], [$admin, 'admin']] as [$chi, $ruolo]) {
        come($chi, $ruolo);
        $unoPerUno = array_values(array_filter($tutti, static fn (int $g): bool => GroupPeers::canViewGroup($chi, $g)));
        check("per $ruolo, gli stessi di canViewGroup", GroupPeers::viewableGroups($chi, $tutti) === $unoPerUno);
    }

    echo PHP_EOL . 'Tre parole: l ultimo modulo con delle parole' . PHP_EOL;

    $corso = CourseModel::create(MARCHIO, 'prova-query-elenchi-' . time(), null, true, $admin);
    $moduli = [];
    for ($i = 1; $i <= 4; $i++) {
        $pdo->prepare('INSERT INTO modules (course_id, title, position) VALUES (:c, :t, :p)')->execute(['c' => $corso, 't' => "Modulo $i", 'p' => $i]);
        $moduli[] = ['id' => (int) $pdo->lastInsertId()];
    }
    $parole = $pdo->prepare("INSERT INTO module_words (user_id, module_id, course_id, group_id, word1, word2, word3) VALUES (:u, :m, :c, :g, 'a', 'b', 'c')");
    $parole->execute(['u' => $studente, 'm' => $moduli[1]['id'], 'c' => $corso, 'g' => $diAltri[0]]);
    $parole->execute(['u' => $tutor, 'm' => $moduli[3]['id'], 'c' => $corso, 'g' => $diAltri[1]]);
    $partenza = new ReflectionMethod(TreParoleController::class, 'moduloDiPartenza');

    $due = contaQuery(static fn () => $partenza->invoke(null, array_slice($moduli, 0, 2), [$diAltri[0]]));
    $quattro = contaQuery(static fn () => $partenza->invoke(null, $moduli, [$diAltri[0]]));
    check('stesse query con 2 e 4 moduli', $due === $quattro, "$due con 2 moduli, $quattro con 4");
    check('il modulo con le parole del gruppo', $partenza->invoke(null, $moduli, [$diAltri[0]]) === 2);
    check('per tutti i gruppi, l ultimo con delle parole', $partenza->invoke(null, $moduli, null) === 4);
    check('senza parole, il primo', $partenza->invoke(null, $moduli, [$suoi[0]]) === 1);
} finally {
    pulisci($pdo);
}

echo PHP_EOL . "$ok OK, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
