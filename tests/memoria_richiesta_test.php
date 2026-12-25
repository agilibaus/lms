<?php

declare(strict_types=1);

/**
 * Il corso e i tutor di un assistente si leggono una volta per richiesta.
 *
 * Esecuzione:  php tests/memoria_richiesta_test.php
 *
 * La stessa pagina chiedeva lo stesso corso da più punti (fino a 6 volte) e
 * i tutor dell'assistente per ogni riga controllata (fino a 53 volte). Ora
 * `CourseModel::find()` e `UserModel::tutorIdsForAssistant()` ricordano il
 * risultato per la durata della richiesta.
 *
 * COSA VERIFICA:
 *
 *   1. **Chiesti 5 volte, letti una**: stesse query di una richiesta sola.
 *   2. **Dopo una scrittura si rilegge**: il corso modificato, la copertina,
 *      «Tre parole»; i tutor cambiati, il tutor che cambia ruolo.
 *
 * Usa il database: un corso marcato `[prova-memoria]` e tre utenti creati
 * qui, tolti alla fine.
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';
require __DIR__ . '/aiuti/query_contate.php';

use App\Core\Database;
use App\Models\CourseModel;
use App\Models\TreParoleModel;
use App\Models\UserModel;

const MARCHIO = '[prova-memoria]';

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

/** Svuota le memorie statiche di una classe, come all'inizio di una richiesta. */
function azzeraMemoria(string $classe): void
{
    $r = new ReflectionClass($classe);
    foreach ($r->getProperties(ReflectionProperty::IS_STATIC) as $p) {
        $p->setValue(null, $r->getDefaultProperties()[$p->getName()] ?? null);
    }
}

$pdo = Database::connection();

function pulisci(PDO $pdo): void
{
    $pdo->prepare('DELETE FROM courses WHERE title LIKE :m')->execute(['m' => MARCHIO . '%']);
    $pdo->prepare('DELETE FROM users WHERE email LIKE :e')->execute(['e' => 'prova-memoria-%@esempio.invalid']);
}

pulisci($pdo);
try {
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $corso = CourseModel::create(MARCHIO, 'prova-memoria-' . time(), null, false, $admin);
    $assistente = UserModel::create('prova-memoria-a@esempio.invalid', 'Password1!', 'Prova', 'Assistente', 'assistente');
    $tutor1 = UserModel::create('prova-memoria-t1@esempio.invalid', 'Password1!', 'Prova', 'Tutor1', 'tutor');
    $tutor2 = UserModel::create('prova-memoria-t2@esempio.invalid', 'Password1!', 'Prova', 'Tutor2', 'tutor');
    UserModel::setAssistantTutors($assistente, 'assistente', [$tutor1]);

    echo PHP_EOL . 'Chiesti 5 volte, letti una' . PHP_EOL;

    $volte = static fn (int $n, callable $f): callable => static function () use ($n, $f): void {
        azzeraMemoria(CourseModel::class);
        azzeraMemoria(UserModel::class);
        for ($i = 0; $i < $n; $i++) {
            $f();
        }
    };
    $una = contaQuery($volte(1, fn () => CourseModel::find($corso)));
    $cinque = contaQuery($volte(5, fn () => CourseModel::find($corso)));
    check('il corso', $una === $cinque, "$una query per una lettura, $cinque per cinque");
    $una = contaQuery($volte(1, fn () => UserModel::tutorIdsForAssistant($assistente)));
    $cinque = contaQuery($volte(5, fn () => UserModel::tutorIdsForAssistant($assistente)));
    check('i tutor dell assistente', $una === $cinque, "$una query per una lettura, $cinque per cinque");

    echo PHP_EOL . 'Dopo una scrittura si rilegge' . PHP_EOL;

    azzeraMemoria(CourseModel::class);
    CourseModel::find($corso);
    CourseModel::update($corso, MARCHIO . ' nuovo', 'prova-memoria-nuovo-' . time(), null, false);
    check('il corso modificato', (CourseModel::find($corso)['title'] ?? '') === MARCHIO . ' nuovo');
    CourseModel::updateCover($corso, 'copertina.jpg', 'Prova');
    check('la copertina', (CourseModel::find($corso)['cover_image'] ?? '') === 'copertina.jpg');
    TreParoleModel::imposta($corso, true);
    check('Tre parole', (CourseModel::find($corso)['three_words_since'] ?? null) !== null);
    CourseModel::delete($corso);
    check('il corso eliminato', CourseModel::find($corso) === null);

    azzeraMemoria(UserModel::class);
    UserModel::tutorIdsForAssistant($assistente);
    UserModel::setAssistantTutors($assistente, 'assistente', [$tutor1, $tutor2]);
    check('i tutor cambiati', UserModel::tutorIdsForAssistant($assistente) === [$tutor1, $tutor2]);
    UserModel::update($tutor2, 'prova-memoria-t2@esempio.invalid', 'Prova', 'Tutor2', 'studente', true);
    check('il tutor diventato studente non c e piu', UserModel::tutorIdsForAssistant($assistente) === [$tutor1]);
    UserModel::delete($tutor1);
    check('il tutor eliminato nemmeno', UserModel::tutorIdsForAssistant($assistente) === []);
} finally {
    pulisci($pdo);
}

echo PHP_EOL . "$ok OK, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
