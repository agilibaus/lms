<?php

declare(strict_types=1);

/**
 * Le query della pagina del corso non crescono con i moduli.
 *
 * Esecuzione:  php tests/corso_query_test.php
 *
 * La pagina leggeva lezioni, questionario ed esito del questionario modulo
 * per modulo: tre query in più per ogni modulo. Ora le legge per tutto il
 * corso in una volta.
 *
 * COSA VERIFICA:
 *
 *   1. **Stesse query con 2 e con 4 moduli**, per lo studente e per lo staff.
 *   2. **Stessi dati di prima:** le lezioni e il questionario di ogni modulo,
 *      letti insieme, sono quelli letti modulo per modulo; con due
 *      questionari nello stesso modulo vale il primo.
 *
 * Usa il database: un corso marcato `[prova-query-corso]` con uno studente
 * creato qui, tolto alla fine.
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';

use App\Controllers\CourseController;
use App\Core\Database;
use App\Models\LessonModel;
use App\Models\QuizModel;

const MARCHIO = '[prova-query-corso]';
const EMAIL = 'prova-query-corso@esempio.invalid';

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

/** Connessione che conta le query. */
final class PdoContato extends PDO
{
    public int $query = 0;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->query++;

        return parent::prepare($query, $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        $this->query++;

        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args);
    }
}

$pdo = Database::connection();
$contata = new PdoContato(
    sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', App\Core\Env::get('DB_HOST', '127.0.0.1'), App\Core\Env::get('DB_NAME', 'lms')),
    App\Core\Env::get('DB_USER', 'root'),
    App\Core\Env::get('DB_PASS', ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
);
$contata->exec("SET time_zone = '" . date('P') . "'");
$contata->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
$istanza = new ReflectionProperty(Database::class, 'instance');

function pulisci(PDO $pdo): void
{
    $pdo->prepare('DELETE FROM courses WHERE title = :m')->execute(['m' => MARCHIO]);
    $pdo->prepare('DELETE FROM users WHERE email = :e')->execute(['e' => EMAIL]);
}

function aggiungiModulo(PDO $pdo, int $corso, int $posizione): int
{
    $pdo->prepare('INSERT INTO modules (course_id, title, position) VALUES (:c, :t, :p)')
        ->execute(['c' => $corso, 't' => 'Modulo ' . $posizione, 'p' => $posizione]);
    $modulo = (int) $pdo->lastInsertId();
    foreach ([2, 1] as $p) {
        $pdo->prepare('INSERT INTO lessons (module_id, title, position) VALUES (:m, :t, :p)')
            ->execute(['m' => $modulo, 't' => 'Lezione ' . $posizione . '.' . $p, 'p' => $p]);
    }
    $pdo->prepare('INSERT INTO quizzes (module_id, title) VALUES (:m, :t)')
        ->execute(['m' => $modulo, 't' => 'Questionario ' . $posizione]);

    return $modulo;
}

/**
 * Query fatte dalla pagina del corso per l'utente dato. Due richieste di
 * fila, contata la seconda: le memorie di classe (sessione, impostazioni)
 * sono piene in tutte le misure. Quelle di Auth riguardano l'utente e si
 * svuotano prima.
 */
function queryPagina(PdoContato $contata, ReflectionProperty $istanza, int $corso, int $utente, string $ruolo): int
{
    $auth = new ReflectionClass(App\Auth\Auth::class);
    foreach ($auth->getDefaultProperties() as $nome => $valore) {
        if ($auth->getProperty($nome)->isStatic()) {
            $auth->setStaticPropertyValue($nome, $valore);
        }
    }
    $_SESSION = ['user_id' => $utente, 'user_role' => $ruolo, 'user_name' => 'Prova', 'user_email' => EMAIL];
    $istanza->setValue(null, $contata);
    try {
        for ($volta = 0; $volta < 2; $volta++) {
            $contata->query = 0;
            ob_start();
            try {
                (new CourseController())->show(['id' => (string) $corso]);
            } finally {
                $GLOBALS['pagina'] = (string) ob_get_clean();
            }
        }
    } finally {
        $istanza->setValue(null, null);
    }

    return $contata->query;
}

pulisci($pdo);
try {
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $pdo->prepare('INSERT INTO courses (title, slug, is_published, enrollment_mode, created_by) VALUES (:t, :s, 1, "open", :a)')
        ->execute(['t' => MARCHIO, 's' => 'prova-query-corso-' . time(), 'a' => $admin]);
    $corso = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at, name_display) VALUES (:e, 'x', 'Prova', 'Query', 'studente', 1, NOW(), NOW(), 'full')")
        ->execute(['e' => EMAIL]);
    $studente = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO enrollments (user_id, course_id) VALUES (:u, :c)')->execute(['u' => $studente, 'c' => $corso]);

    $moduli = [aggiungiModulo($pdo, $corso, 1), aggiungiModulo($pdo, $corso, 2)];
    $quiz = (int) $pdo->query('SELECT id FROM quizzes WHERE module_id = ' . $moduli[0])->fetchColumn();
    $pdo->prepare('INSERT INTO quiz_attempts (user_id, quiz_id, score_pct, passed) VALUES (:u, :q, 100, 1)')
        ->execute(['u' => $studente, 'q' => $quiz]);

    echo PHP_EOL . 'Query della pagina' . PHP_EOL;

    $studente2 = queryPagina($contata, $istanza, $corso, $studente, 'studente');
    check('lo studente vede il corso', str_contains($GLOBALS['pagina'], 'Lezione 2.1'));
    $staff2 = queryPagina($contata, $istanza, $corso, $admin, 'admin');
    check('lo staff vede il corso', str_contains($GLOBALS['pagina'], 'Lezione 2.1'));
    $moduli[] = aggiungiModulo($pdo, $corso, 3);
    $moduli[] = aggiungiModulo($pdo, $corso, 4);
    $studente4 = queryPagina($contata, $istanza, $corso, $studente, 'studente');
    $staff4 = queryPagina($contata, $istanza, $corso, $admin, 'admin');

    check('studente: stesse query con 2 e 4 moduli', $studente2 === $studente4, "$studente2 con 2 moduli, $studente4 con 4");
    check('staff: stesse query con 2 e 4 moduli', $staff2 === $staff4, "$staff2 con 2 moduli, $staff4 con 4");

    echo PHP_EOL . 'Stessi dati di prima' . PHP_EOL;

    // Un secondo questionario nel modulo 2 e un modulo senza niente.
    $pdo->prepare('INSERT INTO quizzes (module_id, title) VALUES (:m, :t)')->execute(['m' => $moduli[1], 't' => 'Secondo']);
    $pdo->prepare('INSERT INTO modules (course_id, title, position) VALUES (:c, :t, 5)')->execute(['c' => $corso, 't' => 'Vuoto']);
    $moduli[] = (int) $pdo->lastInsertId();

    $lezioni = LessonModel::forModules($moduli);
    $questionari = QuizModel::forModules($moduli);
    $uguali = true;
    foreach ($moduli as $m) {
        $uguali = $uguali && $lezioni[$m] === LessonModel::forModule($m) && $questionari[$m] === QuizModel::forModule($m);
    }
    check('lezioni e questionario di ogni modulo come letti uno per uno', $uguali);
    check('con due questionari, il primo', $questionari[$moduli[1]]['title'] === 'Questionario 2');
    check('il modulo vuoto c e, senza lezioni e senza questionario', $lezioni[end($moduli)] === [] && $questionari[end($moduli)] === null);
} finally {
    $istanza->setValue(null, null);
    pulisci(Database::connection());
}

echo PHP_EOL . "$ok OK, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
