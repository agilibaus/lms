/**
 * «Tre parole» a corso completato (31/12, Alessandro), nella pagina del corso.
 *
 * - con la verifica finale: finiti i moduli si chiedono ancora; superata la
 *   verifica, con il riquadro dell'attestato, non si chiedono piu';
 * - senza: a corso completato restano solo quelle del modulo che l'ha
 *   chiuso, e una volta scritte non si passa a quelle rimaste indietro;
 * - le parole gia' scritte restano.
 *
 * Crea due corsi e uno studente, e alla fine li toglie.
 *
 * Esecuzione:  node tests/tre_parole_fine_corso.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const MARCHIO = '[prova-parole-fine]';
const EMAIL = 'prova-parole-fine@esempio.invalid';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.forEach((d) => console.log('         · ' + d));
    }
}

function php(codice, ...argomenti) {
    return execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
        + ' $pdo = App\\Core\\Database::connection();' + codice, '--', ...argomenti.map(String)], { cwd: path.join(__dirname, '..'), encoding: 'utf8' });
}

const togli = () => php('$s = $pdo->prepare("SELECT k.file_path FROM certificates k JOIN courses c ON c.id = k.course_id WHERE c.title LIKE ?");'
    + ' $s->execute([$argv[1] . "%"]); foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $f) { @unlink("storage/" . $f); }'
    + ' $pdo->prepare("DELETE FROM courses WHERE title LIKE ?")->execute([$argv[1] . "%"]);'
    + ' $pdo->prepare("DELETE FROM users WHERE email = ?")->execute([$argv[2]]);', MARCHIO, EMAIL);

/** Due corsi che chiedono le tre parole, due moduli da una lezione ciascuno: il primo anche con la verifica finale. */
const semina = () => JSON.parse(php(`
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at, name_display)
                   VALUES (?, ?, 'Prova', 'Parole', 'studente', 1, NOW(), NOW(), 'full')")->execute([$argv[2], password_hash($argv[3], PASSWORD_DEFAULT)]);
    $chi = (int) $pdo->lastInsertId();
    $corsi = [];
    foreach (['con', 'senza'] as $n) {
        $c = App\\Models\\CourseModel::create($argv[1] . ' ' . $n, 'prova-parole-fine-' . $n . '-' . time(), null, true, $admin);
        App\\Models\\CourseModel::impostaCompletatoCon($c, 'questionari');
        App\\Models\\TreParoleModel::imposta($c, true);
        $pdo->exec("UPDATE courses SET three_words_since = NOW() - INTERVAL 1 DAY WHERE id = $c");
        $l = [];
        foreach (['Primo', 'Secondo'] as $m) {
            $l[] = App\\Models\\LessonModel::create(App\\Models\\ModuleModel::create($c, $m), 'Lezione', '<p>Testo</p>', 'none', null);
        }
        $q = null;
        if ($n === 'con') {
            $q = App\\Models\\QuizModel::create(App\\Models\\ModuleModel::create($c, 'Verifica finale', false, null, null, true), 'Verifica', 70);
        }
        App\\Models\\EnrollmentModel::enroll($chi, $c);
        $corsi[$n] = ['id' => $c, 'lezioni' => $l, 'quiz' => $q];
    }
    echo json_encode(['chi' => $chi] + $corsi);
`, MARCHIO, EMAIL, PASSWORD));

// Il primo modulo un'ora fa, il secondo adesso: come le pagine.
const finisci = (chi, c) => php(`
    [$chi, $corso] = [(int) $argv[1], (int) $argv[2]];
    App\\Models\\LessonProgressModel::markCompleted($chi, (int) $argv[3]);
    $pdo->exec("UPDATE lesson_progress SET completed_at = NOW() - INTERVAL 1 HOUR WHERE user_id = $chi AND lesson_id = " . (int) $argv[3]);
    App\\Models\\LessonProgressModel::markCompleted($chi, (int) $argv[4]);
    App\\Models\\EnrollmentModel::ricalcolaAvanzamentoCorso($corso, $chi);
`, chi, c.id, ...c.lezioni);
const supera = (chi, c) => php(`
    App\\Models\\QuizAttemptModel::create((int) $argv[1], (int) $argv[3], 100.0, true, []);
    App\\Models\\EnrollmentModel::segnaCompletato((int) $argv[2], (int) $argv[1]);
`, chi, c.id, c.quiz);

(async () => {
    togli();
    const browser = await chromium.launch();

    try {
        const d = semina();
        const p = await (await browser.newContext()).newPage();
        await p.goto(BASE + '/login');
        await p.fill('input[name=email]', EMAIL);
        await p.fill('input[name=password]', PASSWORD);
        await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
        const chiesto = async (c) => {
            await p.goto(`${BASE}/courses/${c.id}`);
            return (await p.locator('#tre-parole-titolo').allInnerTexts()).join('|');
        };
        const completato = async () => (await p.evaluate(() => document.querySelector('main').innerText)).includes('Hai completato il corso');
        const scrivi = async () => {
            for (const i of [0, 1, 2]) {
                await p.fill('#tre-parole-' + i, 'parola ' + i);
            }
            await Promise.all([p.waitForNavigation(), p.click('.tre-parole-campi button')]);
        };

        console.log('Con la verifica finale');
        finisci(d.chi, d.con);
        let t = await chiesto(d.con);
        check('finiti i moduli, da fare la verifica: si chiedono', t === 'Tre parole per «Secondo»' && !(await completato()), [t]);
        supera(d.chi, d.con);
        t = await chiesto(d.con);
        check('superata: il corso è completato e non si chiedono più', t === '' && await completato(), [t]);

        php('$pdo->exec("UPDATE lesson_progress SET completed_at = NOW() + INTERVAL 1 HOUR WHERE user_id = " . (int) $argv[1] . " AND lesson_id = " . (int) $argv[2]);',
            d.chi, d.con.lezioni[0]);
        t = await chiesto(d.con);
        check('nemmeno se una lezione è stata completata dopo la verifica', t === '', [t]);

        console.log('\nSenza la verifica finale');
        finisci(d.chi, d.senza);
        t = await chiesto(d.senza);
        check('a corso completato restano quelle dell\'ultimo modulo', t === 'Tre parole per «Secondo»' && await completato(), [t]);
        await scrivi();
        t = await chiesto(d.senza);
        check('scritte: non si passa al modulo rimasto indietro', t === '', [t]);
        const n = php('echo $pdo->query("SELECT COUNT(*) FROM module_words WHERE course_id = " . (int) $argv[1])->fetchColumn();', d.senza.id);
        check('le parole scritte ci sono', n === '1', [n]);
    } finally {
        await browser.close();
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
