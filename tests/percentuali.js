/**
 * Voti e progresso si leggono interi e per difetto, uguali in ogni pagina
 * (01/01/2027, Alessandro): un questionario non superato con il 66,67% e la
 * soglia al 67% si leggeva «67%», e il 12,5% di un corso era «12.5%» per lo
 * studente, «13%» nei report e «12%» nel PDF.
 *
 * Nel mondo A della semina mette la soglia al 67%, un tentativo dello studente
 * al 66,67%, il suo progresso al 12,5% e le lezioni del modulo fatte; alla fine rimette tutto e
 * controlla l'impronta delle tabelle. Il conto e le pagine che qui non si
 * aprono (H5P, Studenti fermi) li guarda `tests/percentuali_test.php`, il
 * ricalcolo `tests/ricalcolo.js`.
 *
 * Esecuzione:  node tests/percentuali.js   (server di sviluppo acceso,
 * semina dei permessi fatta: entra come stud@test.it e admin@test.it)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');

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
        + ' $pdo = App\\Core\\Database::connection();' + codice, '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' });
}

const uno = (sql, ...a) => php('$s = $pdo->prepare($argv[1]); $s->execute(array_slice($argv, 2)); echo (string) $s->fetchColumn();', sql, ...a).trim();
const esegui = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2));', sql, ...a);
const impronta = () => php('echo md5(json_encode([$pdo->query("SELECT * FROM quiz_attempts ORDER BY id")->fetchAll(),'
    + ' $pdo->query("SELECT * FROM quizzes ORDER BY id")->fetchAll(), $pdo->query("SELECT user_id, course_id, progress_pct, completed_at FROM enrollments ORDER BY user_id, course_id")->fetchAll(),'
    + ' $pdo->query("SELECT user_id, lesson_id FROM lesson_progress ORDER BY user_id, lesson_id")->fetchAll()]));');

async function entra(browser, email) {
    const contesto = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await contesto.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    return page;
}

/** Il testo del primo elemento `dove` che contiene `filtro`, in una riga. */
async function leggi(page, indirizzo, dove, filtro = '') {
    await page.goto(BASE + indirizzo);
    return page.evaluate(([dove, filtro]) => {
        const e = [...document.querySelectorAll(dove)].find((x) => x.textContent.includes(filtro));
        return e ? e.textContent.replace(/\s+/g, ' ').trim() : 'non trovato';
    }, [dove, filtro]);
}

/** Le percentuali lette nel testo, nell'ordine. */
const percentuali = (testo) => (testo.match(/\d+([.,]\d+)?%/g) || []).join(' ');

(async () => {
    const studente = uno("SELECT id FROM users WHERE email = 'stud@test.it'");
    const corso = uno("SELECT id FROM courses WHERE title = '[prova-permessi] mondo A'");
    const gruppo = uno('SELECT gm.group_id FROM group_members gm JOIN group_course_access g ON g.group_id = gm.group_id'
        + ' WHERE gm.user_id = ? AND g.course_id = ? LIMIT 1', studente, corso);
    const quiz = uno('SELECT q.id FROM quizzes q JOIN modules m ON m.id = q.module_id WHERE m.course_id = ? ORDER BY m.position, q.id LIMIT 1', corso);
    // Il questionario si apre a lezioni del modulo fatte: quelle che mancano.
    const lezioni = JSON.parse(php('$s = $pdo->prepare("SELECT l.id FROM lessons l JOIN quizzes q ON q.module_id = l.module_id WHERE q.id = ?'
        + ' AND l.id NOT IN (SELECT lesson_id FROM lesson_progress WHERE user_id = ?)"); $s->execute([$argv[1], $argv[2]]);'
        + ' echo json_encode($s->fetchAll(PDO::FETCH_COLUMN));', quiz, studente));
    const prima = impronta();
    const soglia = uno('SELECT passing_score_pct FROM quizzes WHERE id = ?', quiz);
    const progresso = uno('SELECT progress_pct FROM enrollments WHERE user_id = ? AND course_id = ?', studente, corso);
    const tentativi = JSON.parse(php('$s = $pdo->prepare("SELECT id, score_pct, passed FROM quiz_attempts WHERE user_id = ? AND quiz_id = ?");'
        + ' $s->execute([$argv[1], $argv[2]]); echo json_encode($s->fetchAll());', studente, quiz));
    const browser = await chromium.launch();
    let nuovo = '';

    try {
        esegui('UPDATE quizzes SET passing_score_pct = 67 WHERE id = ?', quiz);
        esegui('UPDATE enrollments SET progress_pct = 12.5 WHERE user_id = ? AND course_id = ?', studente, corso);
        esegui('UPDATE quiz_attempts SET score_pct = 10, passed = 0 WHERE user_id = ? AND quiz_id = ?', studente, quiz);
        lezioni.forEach((l) => esegui('INSERT INTO lesson_progress (user_id, lesson_id) VALUES (?, ?)', studente, l));
        nuovo = php('$pdo->prepare("INSERT INTO quiz_attempts (user_id, quiz_id, score_pct, passed) VALUES (?, ?, 66.67, 0)")'
            + '->execute([$argv[1], $argv[2]]); echo $pdo->lastInsertId();', studente, quiz).trim();

        let page = await entra(browser, 'stud@test.it');
        let t = await leggi(page, '/attempts/' + nuovo, '.result-panel');
        check('Studente, esito: «66%», non superato, soglia richiesta 67%',
            percentuali(t) === '66% 67%' && t.includes('non superato'), [t]);
        t = await leggi(page, '/attempts/' + nuovo, '.form-hint', 'Miglior risultato');
        check('Studente, esito: «Miglior risultato finora: 66%»', percentuali(t) === '66%', [t]);
        t = await leggi(page, '/quizzes/' + quiz, '.alert', 'Miglior risultato');
        check('Studente, questionario: «Miglior risultato: 66%»', percentuali(t) === '66%', [t]);
        t = await leggi(page, '/quizzes/' + quiz, 'tbody', 'Non superato');
        check('Studente, questionario: nei tentativi «66%»', percentuali(t).split(' ').includes('66%') && !t.includes('67%'), [t]);
        t = await leggi(page, '/', '.progress-label', '12');
        check('Studente, «I miei corsi»: «12% completato»', t === '12% completato', [t]);
        await page.context().close();

        page = await entra(browser, 'admin@test.it');
        t = await leggi(page, '/attempts/' + nuovo, 'tr[aria-current="true"]');
        check('Staff, tentativi dello studente: «66%»', percentuali(t) === '66%', [t]);
        t = await leggi(page, '/reports/students/' + studente, 'tbody tr', 'Non superato');
        check('Report dello studente, miglior punteggio: «66%»', percentuali(t) === '66%', [t]);
        t = await leggi(page, '/reports/students/' + studente, '.report-studente-corso .card-head', 'mondo A');
        check('Report dello studente, progresso: «12%»', percentuali(t) === '12%', [t]);
        t = await leggi(page, '/reports/courses/' + corso, 'tbody tr', 'stud@test.it');
        check('Report del corso: «12%»', percentuali(t) === '12%', [t]);
        t = await leggi(page, '/reports/groups/' + gruppo, 'tbody tr', 'stud@test.it');
        check('Report del gruppo: «12%»', percentuali(t) === '12%', [t]);
        t = await leggi(page, '/admin/courses/' + corso + '/edit', 'tbody tr', 'stud@test.it');
        check('Modifica corso, iscritti: «12%»', percentuali(t) === '12%', [t]);
        t = await leggi(page, '/reports/courses/' + corso + '/griglia?modulo=1', 'tbody tr', 'Studente Prova');
        check('Griglia, un modulo: il punteggio «66%» e il progresso «12%»', percentuali(t) === '66% 12%', [t]);
        await page.context().close();
    } finally {
        await browser.close();
        if (nuovo !== '') {
            esegui('DELETE FROM quiz_attempts WHERE id = ?', nuovo);
        }
        lezioni.forEach((l) => esegui('DELETE FROM lesson_progress WHERE user_id = ? AND lesson_id = ?', studente, l));
        esegui('UPDATE quizzes SET passing_score_pct = ? WHERE id = ?', soglia, quiz);
        esegui('UPDATE enrollments SET progress_pct = ? WHERE user_id = ? AND course_id = ?', progresso, studente, corso);
        tentativi.forEach((r) => esegui('UPDATE quiz_attempts SET score_pct = ?, passed = ? WHERE id = ?', r.score_pct, r.passed, r.id));
    }

    check('i dati di prova sono tornati com\'erano', impronta() === prima);

    console.log('\nTotale: ' + ok + ' superati, ' + fail + ' falliti');
    process.exit(fail === 0 ? 0 : 1);
})().catch((e) => {
    console.error(e);
    process.exit(1);
});
