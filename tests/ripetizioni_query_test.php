<?php

declare(strict_types=1);

/**
 * Le ultime query ripetute: questionario, home dello staff, Bacheca, Report,
 * Certificati, Nuovo incontro, Domande.
 *
 * Esecuzione:  php tests/ripetizioni_query_test.php
 *
 *   - **Questionario:** le opzioni e le risposte giuste si leggevano domanda
 *     per domanda, nella pagina, nella modifica e nell'invio. Ora una volta
 *     per tutto il questionario.
 *   - **Home dello staff:** le proposte da valutare si contavano corso per
 *     corso. Ora una query per tutti i corsi (`BachecaScope::daValutare`).
 *   - **Bacheca:** l'iscrizione dello studente al corso si leggeva tre volte.
 *   - **Report e Certificati:** gli studenti del perimetro si leggevano tre
 *     volte.
 *   - **Nuovo incontro e Domande:** i moduli si leggevano corso per corso.
 *     Ora una query per tutti i corsi (`ModuleModel::contenutiDeiCorsi`).
 *
 * COSA VERIFICA: **stesse query con 2 e con 4** domande o corsi, una lettura
 * sola dove si ripeteva, e **lo stesso risultato**: punteggi, errori
 * dell'invio, proposte contate.
 *
 * Usa il database: corsi e gruppi marcati `[prova-query-ripetizioni]` e
 * quattro utenti creati qui, tolti alla fine.
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';
require __DIR__ . '/aiuti/query_contate.php';

use App\Auth\BachecaScope;
use App\Auth\StudentScope;
use App\Controllers\BoardController;
use App\Controllers\CertificateController;
use App\Controllers\LiveSessionController;
use App\Controllers\CourseController;
use App\Controllers\QuizController;
use App\Controllers\ReportController;
use App\Core\Database;
use App\Models\BoardModel;
use App\Models\CourseModel;
use App\Models\ModuleModel;
use App\Models\QuizOptionModel;
use App\Models\QuizQuestionModel;
use App\Models\UserModel;

const MARCHIO = '[prova-query-ripetizioni]';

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
    $pdo->prepare('DELETE FROM users WHERE email LIKE :e')->execute(['e' => 'prova-query-ripetizioni-%@esempio.invalid']);
}

function come(int $utente, string $ruolo): void
{
    $_SESSION = ['user_id' => $utente, 'user_role' => $ruolo, 'user_name' => 'Prova', 'user_email' => 'prova-query-ripetizioni@esempio.invalid'];
    nuovaRichiesta();
}

/** Svuota le memorie per la richiesta, come all'inizio di una richiesta. */
function nuovaRichiesta(): void
{
    foreach ([BachecaScope::class, StudentScope::class] as $classe) {
        $r = new ReflectionClass($classe);
        foreach ($r->getProperties(ReflectionProperty::IS_STATIC) as $p) {
            $p->setValue(null, $r->getDefaultProperties()[$p->getName()] ?? null);
        }
    }
}

/** Una pagina, come richiesta nuova; l'HTML resta in $GLOBALS['pagina']. */
function pagina(string $controller, string $metodo, array $parametri): callable
{
    return static function () use ($controller, $metodo, $parametri): void {
        nuovaRichiesta();
        ob_start();
        try {
            (new $controller())->$metodo($parametri);
        } finally {
            $GLOBALS['pagina'] = (string) ob_get_clean();
        }
    };
}

/** Quante delle query dell'ultima misura contengono $testo. */
function quante(string $testo): int
{
    return count(array_filter(installaContatore()->testi, static fn (string $q): bool => str_contains((string) preg_replace('/\s+/', ' ', $q), $testo)));
}

/** Un corso pubblicato con un gruppo del tutor, lo studente nel gruppo e iscritto. */
function corso(PDO $pdo, string $nome, int $admin, int $tutor, int $studente): int
{
    $corso = CourseModel::create(MARCHIO . ' ' . $nome, 'prova-query-ripetizioni-' . $nome . '-' . time(), null, true, $admin);
    $pdo->prepare('INSERT INTO `groups` (name, tutor_id) VALUES (:n, :t)')->execute(['n' => MARCHIO . ' ' . $nome, 't' => $tutor]);
    $gruppo = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO group_course_access (group_id, course_id) VALUES (:g, :c)')->execute(['g' => $gruppo, 'c' => $corso]);
    $pdo->prepare('INSERT INTO group_members (group_id, user_id) VALUES (:g, :u)')->execute(['g' => $gruppo, 'u' => $studente]);
    $pdo->prepare('INSERT INTO enrollments (user_id, course_id) VALUES (:u, :c)')->execute(['u' => $studente, 'c' => $corso]);

    return $corso;
}

/** Un questionario con $n domande: le prime a scelta singola, l'ultima multipla. */
function questionario(PDO $pdo, int $corso, int $n): array
{
    $pdo->prepare('INSERT INTO modules (course_id, title, position) VALUES (:c, :t, 0)')->execute(['c' => $corso, 't' => "Modulo $n"]);
    $modulo = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO quizzes (module_id, title, passing_score_pct) VALUES (:m, :t, 100)')->execute(['m' => $modulo, 't' => "Questionario $n"]);
    $quiz = (int) $pdo->lastInsertId();
    $domande = [];
    for ($i = 1; $i <= $n; $i++) {
        $multipla = $i === $n;
        $domanda = QuizQuestionModel::create($quiz, "Domanda $i", $multipla ? 'multiple_choice' : 'single_choice');
        QuizOptionModel::replaceForQuestion($domanda, [
            ['text' => 'Giusta', 'is_correct' => true],
            ['text' => 'Sbagliata', 'is_correct' => false],
            ['text' => 'Anche giusta', 'is_correct' => $multipla],
        ]);
        $opzioni = array_map(static fn (array $o): int => (int) $o['id'], QuizOptionModel::forQuestion($domanda));
        $domande[$domanda] = ['giusta' => $opzioni[0], 'sbagliata' => $opzioni[1], 'terza' => $opzioni[2], 'multipla' => $multipla];
    }

    return ['id' => $quiz, 'domande' => $domande];
}

/** Le risposte giuste, con le modifiche date (domanda => risposta). */
function risposte(array $q, array $modifiche = []): array
{
    $r = [];
    foreach ($q['domande'] as $id => $d) {
        $r[$id] = $d['multipla'] ? [$d['giusta'], $d['terza']] : $d['giusta'];
    }

    return array_replace($r, $modifiche);
}

/** L'invio, in un processo a parte: letture, errore, punteggio salvato. */
function invia(PDO $pdo, array $q, int $studente, array $risposte): array
{
    $pdo->prepare('DELETE FROM quiz_attempts WHERE quiz_id = :q')->execute(['q' => $q['id']]);
    $uscita = shell_exec(sprintf('php %s %d %d %s 2>&1', escapeshellarg(__DIR__ . '/aiuti/invia_questionario.php'), $q['id'], $studente, escapeshellarg(json_encode($risposte))));
    $esito = json_decode(substr((string) $uscita, (int) strrpos((string) $uscita, '{')), true) ?? ['letture' => -1, 'errore' => $uscita];
    $punteggio = $pdo->prepare('SELECT score_pct FROM quiz_attempts WHERE quiz_id = :q');
    $punteggio->execute(['q' => $q['id']]);
    $esito['punteggio'] = ($v = $punteggio->fetchColumn()) === false ? null : (float) $v;

    return $esito;
}

pulisci($pdo);
try {
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $tutor = UserModel::create('prova-query-ripetizioni-t@esempio.invalid', 'Password1!', 'Prova', 'Tutor', 'tutor');
    $assistente = UserModel::create('prova-query-ripetizioni-a@esempio.invalid', 'Password1!', 'Prova', 'Assistente', 'assistente');
    $studente = UserModel::create('prova-query-ripetizioni-s@esempio.invalid', 'Password1!', 'Prova', 'Studente', 'studente');
    $altro = UserModel::create('prova-query-ripetizioni-x@esempio.invalid', 'Password1!', 'Prova', 'Altro', 'studente');
    $pdo->prepare("UPDATE users SET name_display = 'full', welcome_seen_at = NOW() WHERE email LIKE 'prova-query-ripetizioni-%'")->execute();
    UserModel::setAssistantTutors($assistente, 'assistente', [$tutor]);
    $corsi = [corso($pdo, 'uno', $admin, $tutor, $studente), corso($pdo, 'due', $admin, $tutor, $studente)];

    echo PHP_EOL . 'Questionario' . PHP_EOL;

    $q2 = questionario($pdo, $corsi[0], 2);
    $q4 = questionario($pdo, $corsi[0], 4);
    $ids4 = array_keys($q4['domande']);
    $unaPerUna = array_map(static fn (int $d): array => QuizOptionModel::forQuestion($d), array_combine($ids4, $ids4));
    $senza = array_map(static fn (int $d): array => QuizOptionModel::forQuestionWithoutAnswers($d), array_combine($ids4, $ids4));
    $insieme = method_exists(QuizOptionModel::class, 'forQuestions');
    check('le opzioni lette insieme sono quelle lette domanda per domanda', $insieme && QuizOptionModel::forQuestions($ids4, true) === $unaPerUna);
    check('anche senza le risposte giuste', $insieme && QuizOptionModel::forQuestions($ids4, false) === $senza);

    come($studente, 'studente');
    $due = contaQuery(pagina(QuizController::class, 'show', ['id' => (string) $q2['id']]));
    $quattro = contaQuery(pagina(QuizController::class, 'show', ['id' => (string) $q4['id']]));
    check('la pagina: stesse query con 2 e 4 domande', $due === $quattro, "$due con 2 domande, $quattro con 4");
    check('e dice quante risposte scegliere nella multipla', str_contains($GLOBALS['pagina'], 'Seleziona 2 risposte'));
    come($admin, 'admin');
    $due = contaQuery(pagina(QuizController::class, 'editForm', ['id' => (string) $q2['id']]));
    $quattro = contaQuery(pagina(QuizController::class, 'editForm', ['id' => (string) $q4['id']]));
    check('la modifica: stesse query con 2 e 4 domande', $due === $quattro, "$due con 2 domande, $quattro con 4");

    $tutteGiuste2 = invia($pdo, $q2, $studente, risposte($q2));
    $tutteGiuste4 = invia($pdo, $q4, $studente, risposte($q4));
    check('l invio: stesse letture con 2 e 4 domande', $tutteGiuste2['letture'] === $tutteGiuste4['letture'], "{$tutteGiuste2['letture']} con 2 domande, {$tutteGiuste4['letture']} con 4");
    check('tutte giuste: 100', $tutteGiuste4['punteggio'] === 100.0, json_encode($tutteGiuste4));
    [$prima, $ultima] = [$ids4[0], $ids4[3]];
    check('una sbagliata: 75', invia($pdo, $q4, $studente, risposte($q4, [$prima => $q4['domande'][$prima]['sbagliata']]))['punteggio'] === 75.0);
    check('la multipla con una sola delle due giuste: sbagliata', invia($pdo, $q4, $studente, risposte($q4, [$ultima => [$q4['domande'][$ultima]['giusta']]]))['punteggio'] === 75.0);
    $furba = invia($pdo, $q4, $studente, risposte($q4, [$prima => $q4['domande'][$ids4[1]]['giusta']]));
    check('l opzione giusta di un altra domanda: fermato, niente tentativo', $furba['punteggio'] === null && $furba['errore'] === 'Rispondi a tutte le domande prima di inviare il questionario.', json_encode($furba));
    $estranea = invia($pdo, $q4, $studente, risposte($q4, [$prima => array_values($q2['domande'])[0]['giusta']]));
    check('l opzione di un altro questionario: fermato', $estranea['punteggio'] === null && $estranea['errore'] !== null, json_encode($estranea));

    echo PHP_EOL . 'Home dello staff: proposte da valutare' . PHP_EOL;

    $categoria = BoardModel::creaCategoria($corsi[0], 'Prova', '#4F7256', null);
    $categoria2 = BoardModel::creaCategoria($corsi[1], 'Prova', '#4F7256', null);
    $modulo = (int) $pdo->query("SELECT id FROM modules WHERE course_id = {$corsi[0]} LIMIT 1")->fetchColumn();
    $pdo->prepare('INSERT INTO modules (course_id, title, position) VALUES (:c, :t, 0)')->execute(['c' => $corsi[1], 't' => 'Modulo']);
    $modulo2 = (int) $pdo->lastInsertId();
    $proposta = $pdo->prepare("INSERT INTO board_resources (course_id, category_id, module_id, author_id, title, description, status) VALUES (:c, :k, :m, :a, 'Prova', 'Prova', :s)");
    $proposta->execute(['c' => $corsi[0], 'k' => $categoria, 'm' => $modulo, 'a' => $studente, 's' => 'pending']);
    $proposta->execute(['c' => $corsi[0], 'k' => $categoria, 'm' => $modulo, 'a' => $studente, 's' => 'pending']);
    $proposta->execute(['c' => $corsi[0], 'k' => $categoria, 'm' => $modulo, 'a' => $altro, 's' => 'pending']);
    $proposta->execute(['c' => $corsi[0], 'k' => $categoria, 'm' => $modulo, 'a' => $studente, 's' => 'published']);
    $proposta->execute(['c' => $corsi[1], 'k' => $categoria2, 'm' => $modulo2, 'a' => $studente, 's' => 'pending']);

    $contate = [];
    foreach ([[$tutor, 'tutor'], [$admin, 'admin']] as [$chi, $ruolo]) {
        come($chi, $ruolo);
        $corsoPerCorso = [];
        foreach ($corsi as $c) {
            $moderati = BachecaScope::moderati($c);
            $n = $moderati === [] ? 0 : count(BoardModel::inAttesa($c, $moderati));
            if ($n > 0) {
                $corsoPerCorso[$c] = $n;
            }
        }
        $contate[$ruolo] = method_exists(BachecaScope::class, 'daValutare') ? BachecaScope::daValutare($corsi) : null;
        check("per $ruolo, le stesse proposte contate corso per corso", $contate[$ruolo] === $corsoPerCorso, json_encode([$contate[$ruolo], $corsoPerCorso]));
    }
    check('il tutor conta solo le proposte dei suoi gruppi', ($contate['tutor'][$corsi[0]] ?? 0) === 2 && ($contate['admin'][$corsi[0]] ?? 0) === 3, json_encode($contate));

    come($tutor, 'tutor');
    $due = contaQuery(pagina(CourseController::class, 'index', []));
    $corsi[] = corso($pdo, 'tre', $admin, $tutor, $studente);
    $corsi[] = corso($pdo, 'quattro', $admin, $tutor, $studente);
    $quattro = contaQuery(pagina(CourseController::class, 'index', []));
    check('la home del tutor: stesse query con 2 e 4 corsi', $due === $quattro, "$due con 2 corsi, $quattro con 4");

    echo PHP_EOL . 'Nuovo incontro e Domande: i moduli dei corsi' . PHP_EOL;

    $ids = array_map('intval', $pdo->query('SELECT id FROM courses ORDER BY id DESC LIMIT 6')->fetchAll(PDO::FETCH_COLUMN));
    $corsoPerCorso = array_combine($ids, array_map(static fn (int $c): array => ModuleModel::contenuti($c), $ids));
    $insieme = method_exists(ModuleModel::class, 'contenutiDeiCorsi') ? ModuleModel::contenutiDeiCorsi($ids) : null;
    check('gli stessi moduli letti corso per corso, senza la verifica finale', $insieme === $corsoPerCorso);
    come($admin, 'admin');
    $prima = contaQuery(pagina(LiveSessionController::class, 'createForm', []));
    $corsi[] = corso($pdo, 'cinque', $admin, $tutor, $studente);
    $corsi[] = corso($pdo, 'sei', $admin, $tutor, $studente);
    $dopo = contaQuery(pagina(LiveSessionController::class, 'createForm', []));
    check('Nuovo incontro: stesse query con due corsi in piu', $prima === $dopo, "$prima prima, $dopo con due corsi in piu");

    echo PHP_EOL . 'Letti una volta' . PHP_EOL;

    come($studente, 'studente');
    $_GET = ['corso' => (string) $corsi[0]];
    contaQuery(pagina(BoardController::class, 'index', []));
    check('Bacheca: l iscrizione dello studente', quante('FROM enrollments WHERE user_id') === 1, quante('FROM enrollments WHERE user_id') . ' letture');
    $_GET = [];
    come($assistente, 'assistente');
    contaQuery(pagina(ReportController::class, 'index', []));
    check('Report: gli studenti del perimetro', quante('SELECT DISTINCT gm.user_id FROM group_members gm INNER JOIN `groups` g ON g.id = gm.group_id WHERE g.tutor_id IN (?') === 1, quante('SELECT DISTINCT gm.user_id FROM group_members gm INNER JOIN `groups` g ON g.id = gm.group_id WHERE g.tutor_id IN (?') . ' letture');
    foreach (array_slice($corsi, 0, 2) as $c) {
        $pdo->prepare("INSERT INTO certificates (user_id, course_id, certificate_code, file_path) VALUES (:u, :c, :k, 'prova.pdf')")
            ->execute(['u' => $studente, 'c' => $c, 'k' => 'PROVA-RIPETIZIONI-' . $c]);
    }
    contaQuery(pagina(CertificateController::class, 'index', []));
    check('Certificati: gli studenti del perimetro', quante('SELECT DISTINCT gm.user_id FROM group_members gm INNER JOIN `groups` g ON g.id = gm.group_id WHERE g.tutor_id IN (?') === 1, quante('SELECT DISTINCT gm.user_id FROM group_members gm INNER JOIN `groups` g ON g.id = gm.group_id WHERE g.tutor_id IN (?') . ' letture');
} finally {
    pulisci($pdo);
}

echo PHP_EOL . "$ok OK, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
