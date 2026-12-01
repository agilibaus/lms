<?php

declare(strict_types=1);

/**
 * Le query dei Report non leggono i dati di chi non c'entra.
 *
 * Esecuzione:  php tests/report_volume_test.php
 *
 * Con un volume da produzione (3.000 studenti, 3.600 incontri) il Report
 * del tutor impiegava 17 secondi, per due query:
 *
 *   - **l'ultima attivita' di ogni studente** (Report, Studenti fermi)
 *     metteva insieme le attivita' di tutti gli studenti e teneva solo
 *     dopo quelle del perimetro;
 *   - **gli attesi di ogni incontro** (Report › Incontri dal vivo) si
 *     contavano chiedendo, per ogni incontro, a ogni utente se era atteso.
 *
 * E due minori: gli incontri del tutor e gli studenti del Report si
 * leggevano tutti e si filtravano in PHP.
 *
 * COSA VERIFICA:
 *
 *   1. **Quanto si legge:** a PHP arriva una riga per studente e corso, non
 *      una per attivita'; un incontro in piu' non fa leggere tutti gli utenti
 *      (`Handler_read_*`).
 *   2. **Lo stesso risultato** della regola di prima: l'ultima attivita'
 *      come la sceglieva la query vecchia, gli attesi di `atteso()` utente
 *      per utente, incontri e studenti come filtrati in PHP.
 *
 * Usa il database: corsi e gruppi marcati `[prova-report-volume]` e alcuni
 * utenti creati qui, tolti alla fine.
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';

use App\Core\Database;
use App\Models\CourseModel;
use App\Models\LiveSessionModel;
use App\Models\ReportModel;
use App\Models\StudentiFermiModel;
use App\Models\UserModel;

const MARCHIO = '[prova-report-volume]';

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
    $pdo->prepare('DELETE FROM users WHERE email LIKE :e')->execute(['e' => 'prova-report-volume-%@esempio.invalid']);
}

/** Le righe lette dal database da $codice. */
function letture(PDO $pdo, callable $codice): int
{
    $conta = static fn (): int => (int) $pdo->query("SELECT SUM(VARIABLE_VALUE) FROM information_schema.SESSION_STATUS WHERE VARIABLE_NAME LIKE 'HANDLER_READ%'")->fetchColumn();
    $prima = $conta();
    $codice();

    return $conta() - $prima - 1;
}

function utente(string $nome, string $ruolo, bool $attivo = true): int
{
    $id = UserModel::create("prova-report-volume-$nome@esempio.invalid", 'Password1!', 'Prova', $nome, $ruolo, $attivo);

    return $id;
}

/** Un modulo con una lezione e un questionario; [modulo, lezione, questionario]. */
function modulo(PDO $pdo, int $corso, int $n): array
{
    $pdo->prepare('INSERT INTO modules (course_id, title, position) VALUES (:c, :t, :p)')->execute(['c' => $corso, 't' => "Modulo $n", 'p' => $n]);
    $modulo = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO lessons (module_id, title, position) VALUES (:m, :t, 0)')->execute(['m' => $modulo, 't' => "Lezione $n"]);
    $lezione = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO quizzes (module_id, title) VALUES (:m, :t)')->execute(['m' => $modulo, 't' => "Questionario $n"]);

    return [$modulo, $lezione, (int) $pdo->lastInsertId()];
}

/** La query di prima per l'ultima attivita': tutte le righe, la piu' recente scelta in PHP. */
function ultimeDiPrima(PDO $pdo, array $studenti): array
{
    $sql = "SELECT x.user_id, x.course_id, x.at, x.tipo, x.titolo FROM (
                SELECT lp.user_id, m.course_id, lp.completed_at AS at, CONVERT('lezione' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS tipo, CONVERT(l.title USING utf8mb4) COLLATE utf8mb4_unicode_ci AS titolo
                  FROM lesson_progress lp JOIN lessons l ON l.id = lp.lesson_id JOIN modules m ON m.id = l.module_id
                UNION ALL
                SELECT v.user_id, m.course_id, v.updated_at, CONVERT('video' USING utf8mb4) COLLATE utf8mb4_unicode_ci, CONVERT(l.title USING utf8mb4) COLLATE utf8mb4_unicode_ci
                  FROM lesson_video_progress v JOIN lessons l ON l.id = v.lesson_id JOIN modules m ON m.id = l.module_id
                UNION ALL
                SELECT a.user_id, m.course_id, a.attempted_at, CONVERT('questionario' USING utf8mb4) COLLATE utf8mb4_unicode_ci, CONVERT(q.title USING utf8mb4) COLLATE utf8mb4_unicode_ci
                  FROM quiz_attempts a JOIN quizzes q ON q.id = a.quiz_id JOIN modules m ON m.id = q.module_id
                UNION ALL
                SELECT la.user_id, m.course_id, la.joined_at, CONVERT('incontro' USING utf8mb4) COLLATE utf8mb4_unicode_ci, CONVERT(s.title USING utf8mb4) COLLATE utf8mb4_unicode_ci
                  FROM live_session_attendance la JOIN live_sessions s ON s.id = la.session_id JOIN modules m ON m.id = s.module_id
                UNION ALL
                SELECT cq.student_id, cq.course_id, cq.created_at, CONVERT('domanda' USING utf8mb4) COLLATE utf8mb4_unicode_ci, CONVERT('' USING utf8mb4) COLLATE utf8mb4_unicode_ci
                  FROM course_questions cq
                UNION ALL
                SELECT r.author_id, r.course_id, r.created_at, CONVERT('risorsa' USING utf8mb4) COLLATE utf8mb4_unicode_ci, CONVERT(r.title USING utf8mb4) COLLATE utf8mb4_unicode_ci
                  FROM board_resources r
                UNION ALL
                SELECT bu.user_id, r.course_id, bu.created_at, CONVERT('racconto' USING utf8mb4) COLLATE utf8mb4_unicode_ci, CONVERT(r.title USING utf8mb4) COLLATE utf8mb4_unicode_ci
                  FROM board_uses bu JOIN board_resources r ON r.id = bu.resource_id
            ) x WHERE x.at IS NOT NULL AND x.user_id IN (" . implode(',', $studenti) . ')';
    $ultime = [];
    foreach ($pdo->query($sql) as $r) {
        $chiave = (int) $r['user_id'] . '-' . (int) $r['course_id'];
        if (!isset($ultime[$chiave]) || (string) $r['at'] > $ultime[$chiave]['at']) {
            $ultime[$chiave] = ['at' => (string) $r['at'], 'tipo' => (string) $r['tipo'], 'titolo' => (string) $r['titolo']];
        }
    }
    ksort($ultime);

    return $ultime;
}

function ultimeDiOra(array $studenti): array
{
    $metodo = new ReflectionMethod(StudentiFermiModel::class, 'ultimeAttivita');
    // Il codice di prima voleva il filtro come testo SQL.
    $comeTesto = (string) $metodo->getParameters()[0]->getType() === 'string';
    $r = $metodo->invoke(null, $comeTesto ? ' AND u.id IN (' . implode(',', $studenti) . ')' : $studenti);
    ksort($r);

    return $r;
}

/** Gli attesi di ogni incontro con atteso(), utente per utente, come prima. */
function attesiDiPrima(PDO $pdo, array $incontri, ?string $perimetro): array
{
    $u = $perimetro === null ? '' : ' AND (ls.group_id IS NOT NULL OR ' . str_replace('%u', 'u.id', $perimetro) . ')';
    $per = [];
    foreach ($incontri as $id) {
        $per[$id] = (int) $pdo->query('SELECT COUNT(*) FROM live_sessions ls LEFT JOIN modules m ON m.id = ls.module_id JOIN users u
                                        WHERE ls.id = ' . (int) $id . ' AND u.is_active = 1 AND ' . LiveSessionModel::atteso('u.id') . $u)->fetchColumn();
    }

    return $per;
}

pulisci($pdo);
try {
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $tutor = utente('tutor', 'tutor');
    $altroTutor = utente('altro-tutor', 'tutor');
    $a = utente('a', 'studente');
    $b = utente('b', 'studente');
    $c = utente('c', 'studente');
    $spento = utente('spento', 'studente', false);
    $corso = CourseModel::create(MARCHIO . ' corso', 'prova-report-volume-' . time(), null, true, $admin);
    $bozza = CourseModel::create(MARCHIO . ' bozza', 'prova-report-volume-bozza-' . time(), null, false, $admin);
    $gruppi = [];
    foreach ([[$tutor, 'uno', [$a, $b, $spento]], [$altroTutor, 'due', [$c]]] as [$t, $nome, $membri]) {
        $pdo->prepare('INSERT INTO `groups` (name, tutor_id) VALUES (:n, :t)')->execute(['n' => MARCHIO . " $nome", 't' => $t]);
        $gruppi[$nome] = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO group_course_access (group_id, course_id) VALUES (:g, :c)')->execute(['g' => $gruppi[$nome], 'c' => $corso]);
        foreach ($membri as $m) {
            $pdo->prepare('INSERT INTO group_members (group_id, user_id) VALUES (:g, :u)')->execute(['g' => $gruppi[$nome], 'u' => $m]);
        }
    }
    $iscrivi = $pdo->prepare('INSERT INTO enrollments (user_id, course_id, enrolled_at, completed_at) VALUES (:u, :c, :e, :f)');
    $iscrivi->execute(['u' => $a, 'c' => $corso, 'e' => '2026-01-01 00:00:00', 'f' => null]);
    $iscrivi->execute(['u' => $b, 'c' => $corso, 'e' => '2026-06-01 00:00:00', 'f' => null]);
    $iscrivi->execute(['u' => $c, 'c' => $corso, 'e' => '2026-01-01 00:00:00', 'f' => '2026-02-01 00:00:00']);
    $iscrivi->execute(['u' => $spento, 'c' => $corso, 'e' => '2026-01-01 00:00:00', 'f' => null]);
    $iscrivi->execute(['u' => $a, 'c' => $bozza, 'e' => '2026-01-01 00:00:00', 'f' => null]);
    [$m1, $l1, $q1] = modulo($pdo, $corso, 1);
    [$m2, $l2, $q2] = modulo($pdo, $corso, 2);
    [$mb] = modulo($pdo, $bozza, 1);

    // Gli incontri: di gruppo, di tutto il corso prima e dopo l'iscrizione di b, del corso in bozza.
    $incontro = static function (?int $modulo, ?int $gruppo, string $inizio, string $creato) use ($pdo, $admin): int {
        $pdo->prepare('INSERT INTO live_sessions (module_id, group_id, title, starts_at, ends_at, created_by, created_at)
                       VALUES (:m, :g, :t, :i, :i2 + INTERVAL 1 HOUR, :a, :c)')
            ->execute(['m' => $modulo, 'g' => $gruppo, 't' => MARCHIO, 'i' => $inizio, 'i2' => $inizio, 'a' => $admin, 'c' => $creato]);

        return (int) $pdo->lastInsertId();
    };
    $incontri = [
        $incontro($m1, $gruppi['uno'], '2026-03-01 10:00:00', '2026-01-15 00:00:00'),
        $incontro($m1, null, '2026-03-01 10:00:00', '2026-01-15 00:00:00'),
        $incontro($m2, null, '2026-07-01 10:00:00', '2026-06-15 00:00:00'),
        $incontro($m2, $gruppi['due'], '2026-07-01 10:00:00', '2026-06-15 00:00:00'),
        $incontro($mb, null, '2026-03-01 10:00:00', '2026-01-15 00:00:00'),
    ];
    $pdo->prepare('INSERT INTO live_session_attendance (session_id, user_id, joined_at) VALUES (:s, :u, :j)')
        ->execute(['s' => $incontri[0], 'u' => $a, 'j' => '2026-03-01 10:05:00']);

    // Le attivita' di a: una per tipo, l'ultima e' il questionario; una lezione e un video alla stessa ora.
    $pdo->prepare('INSERT INTO lesson_progress (user_id, lesson_id, completed_at) VALUES (:u, :l, :t)')->execute(['u' => $a, 'l' => $l1, 't' => '2026-04-01 09:00:00']);
    $pdo->prepare('INSERT INTO lesson_video_progress (user_id, lesson_id, position_seconds, duration_seconds, updated_at) VALUES (:u, :l, 10, 10, :t)')->execute(['u' => $a, 'l' => $l1, 't' => '2026-04-01 09:00:00']);
    $pdo->prepare('INSERT INTO quiz_attempts (user_id, quiz_id, score_pct, passed, attempted_at) VALUES (:u, :q, 50, 0, :t)')->execute(['u' => $a, 'q' => $q2, 't' => '2026-05-01 09:00:00']);
    $pdo->prepare("INSERT INTO course_questions (course_id, student_id, question, created_at) VALUES (:c, :u, 'Domanda?', :t)")->execute(['c' => $corso, 'u' => $b, 't' => '2026-08-01 09:00:00']);

    echo PHP_EOL . 'L ultima attivita di ogni studente' . PHP_EOL;

    $prima = ultimeDiPrima($pdo, [$a, $b, $c]);
    $ora = ultimeDiOra([$a, $b, $c]);
    check('la stessa di prima, per data, tipo e titolo', $ora === $prima, json_encode([$ora, $prima]));
    check('per a il questionario, per b la domanda', ($ora["$a-$corso"]['tipo'] ?? '') === 'questionario' && ($ora["$b-$corso"]['tipo'] ?? '') === 'domanda');
    check('lezione e video alla stessa ora: la lezione, come prima', ultimeDiOra([$a]) !== [] && (function () use ($pdo, $a, $l1, $corso): bool {
        $pdo->prepare('DELETE FROM quiz_attempts WHERE user_id = :u')->execute(['u' => $a]);
        $pdo->prepare('DELETE FROM live_session_attendance WHERE user_id = :u')->execute(['u' => $a]);
        return (ultimeDiOra([$a])["$a-$corso"]['tipo'] ?? '') === 'lezione' && ultimeDiPrima($pdo, [$a]) === ultimeDiOra([$a]);
    })());
    check('solo gli studenti chiesti', array_keys(ultimeDiOra([$b])) === ["$b-$corso"]);

    // Dieci lezioni completate da a: prima arrivavano a PHP una per una.
    $progresso = $pdo->prepare('INSERT INTO lesson_progress (user_id, lesson_id, completed_at) VALUES (:u, :l, NOW() - INTERVAL :n DAY)');
    for ($i = 1; $i <= 10; $i++) {
        $pdo->prepare('INSERT INTO lessons (module_id, title, position) VALUES (:m, :t, :p)')->execute(['m' => $m1, 't' => "Altra $i", 'p' => $i]);
        $progresso->execute(['u' => $a, 'l' => (int) $pdo->lastInsertId(), 'n' => $i]);
    }
    $inviate = static function () use ($pdo, $a): int {
        $righe = static fn (): int => (int) $pdo->query("SELECT VARIABLE_VALUE FROM information_schema.SESSION_STATUS WHERE VARIABLE_NAME = 'ROWS_SENT'")->fetchColumn();
        $prima = $righe();
        ultimeDiOra([$a]);

        return $righe() - $prima - 1;
    };
    $n = $inviate();
    check('a PHP una riga per studente e corso, non una per attivita', $n === 1, "$n righe per uno studente in un corso");
    check('e la piu recente resta quella di prima', ultimeDiPrima($pdo, [$a]) === ultimeDiOra([$a]));

    echo PHP_EOL . 'Gli attesi di ogni incontro' . PHP_EOL;

    $perimetroTutor = "EXISTS (SELECT 1 FROM `groups` g_p INNER JOIN group_members gm_p ON gm_p.group_id = g_p.id
                        INNER JOIN group_course_access gca_p ON gca_p.group_id = g_p.id
                        WHERE g_p.tutor_id IN ($tutor) AND gm_p.user_id = %u AND gca_p.course_id = m.course_id)";
    foreach (['senza perimetro' => null, 'con il perimetro del tutor' => $perimetroTutor] as $come => $perimetro) {
        $ora = [];
        foreach (LiveSessionModel::overview($perimetro) as $r) {
            if (in_array((int) $r['id'], $incontri, true)) {
                $ora[(int) $r['id']] = (int) $r['expected'];
            }
        }
        ksort($ora);
        $diPrima = attesiDiPrima($pdo, $incontri, $perimetro);
        check("$come: gli stessi di atteso(), utente per utente", $ora === $diPrima, json_encode([$ora, $diPrima]));
    }
    $numeri = array_values(attesiDiPrima($pdo, $incontri, null));
    check('gli attesi: 2 nel gruppo (lo spento no), a e c a marzo, a e b a luglio, 1 nell altro gruppo, 0 in bozza', $numeri === [2, 2, 2, 1, 0], json_encode($numeri));

    $utenti = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $dieci = letture($pdo, static fn () => LiveSessionModel::overview(null, [$gruppi['uno']]));
    for ($i = 0; $i < 5; $i++) {
        $incontro($m1, $gruppi['uno'], '2026-03-0' . ($i + 2) . ' 10:00:00', '2026-01-15 00:00:00');
    }
    $quindici = letture($pdo, static fn () => LiveSessionModel::overview(null, [$gruppi['uno']]));
    check('cinque incontri in piu non leggono tutti gli utenti ognuno', $quindici - $dieci < $utenti, "$dieci righe, $quindici con cinque incontri in piu; utenti: $utenti");

    echo PHP_EOL . 'Solo quello che serve' . PHP_EOL;

    $delGruppo = static fn (array $righe): array => array_values(array_map(static fn (array $s): int => (int) $s['id'], array_filter($righe, static fn (array $s): bool => (int) ($s['group_id'] ?? 0) === $gruppi['uno'])));
    $tutti = LiveSessionModel::all();
    $diUnGruppo = method_exists(LiveSessionModel::class, 'forGroups') ? LiveSessionModel::forGroups([$gruppi['uno']]) : [];
    check('gli incontri di un gruppo: quelli di tutti filtrati, nello stesso ordine', array_map(static fn (array $s): int => (int) $s['id'], $diUnGruppo) === $delGruppo($tutti));
    $panoramica = array_map(static fn (array $s): int => (int) $s['id'], LiveSessionModel::overview(null, [$gruppi['uno']]));
    $tuttaFiltrata = array_values(array_intersect(array_map(static fn (array $s): int => (int) $s['id'], LiveSessionModel::overview(null)), $delGruppo($tutti)));
    check('la panoramica di un gruppo: quella di tutti filtrata', $panoramica === $tuttaFiltrata);
    $studenti = ReportModel::studentsOverview(null, [$a, $c]);
    $filtrati = array_values(array_filter(ReportModel::studentsOverview(null), static fn (array $s): bool => in_array((int) $s['id'], [$a, $c], true)));
    check('gli studenti del Report: quelli di tutti filtrati', $studenti === $filtrati && count($studenti) === 2);
} finally {
    pulisci($pdo);
}

echo PHP_EOL . "$ok OK, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
