/**
 * Frasi riviste il 01/12 (Alessandro), dopo la lettura delle pagine del
 * supervisore:
 *
 *   1. Gestione corsi, sotto il titolo: il supervisore non pubblica. Per lui
 *      «Creazione dei corsi, che pubblica l’Amministratore. I contenuti
 *      (moduli, lezioni, questionari) si gestiscono dalla scheda del corso.»;
 *      per l'admin resta «Creazione, pubblicazione e iscrizioni. …».
 *   2. Modifica questionario, con una domanda sola: «1 domanda» e «1 domanda
 *      non ha una risposta corretta impostata.»; con due, il plurale.
 *
 * Esecuzione:  node tests/frasi_supervisore.js   (server di sviluppo acceso;
 * il test crea un supervisore e un corso marcati e li toglie)
 */
'use strict';

const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const SUP = 'frasi-supervisore@esempio.invalid';
const MARCHIO = '[prova-frasi-supervisore]';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
}

const php = (codice, ...argomenti) => execFileSync('php', ['-r',
    'require "vendor/autoload.php"; require "config/config.php"; $db = App\\Core\\Database::connection();' + codice,
    '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' });

const pulisci = () => php('$db->prepare("DELETE FROM courses WHERE title = ?")->execute([$argv[1]]); $db->prepare("DELETE FROM users WHERE email = ?")->execute([$argv[2]]);', MARCHIO, SUP);

async function entra(browser, email) {
    const ctx = await browser.newContext();
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);

    return { ctx, page };
}

const sottotitolo = (page) => page.evaluate(() => (document.querySelector('.page-subtitle')?.textContent || '').replace(/\s+/g, ' ').trim());

(async () => {
    pulisci();
    php('$db->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at) VALUES (?, ?, \'Prova\', \'Supervisore\', \'supervisore\', 1, NOW(), NOW())")->execute([$argv[1], password_hash($argv[2], PASSWORD_DEFAULT)]);', SUP, PASSWORD);
    const quiz = php('$admin = (int) $db->query("SELECT id FROM users WHERE role = \'admin\' ORDER BY id LIMIT 1")->fetchColumn();'
        + '$db->prepare("INSERT INTO courses (title, slug, is_published, enrollment_mode, created_by) VALUES (?, ?, 0, \'closed\', ?)")->execute([$argv[1], "prova-frasi-supervisore-" . time(), $admin]);'
        + '$c = (int) $db->lastInsertId(); $db->prepare("INSERT INTO modules (course_id, title, position) VALUES (?, \'Modulo\', 1)")->execute([$c]);'
        + '$m = (int) $db->lastInsertId(); $db->prepare("INSERT INTO quizzes (module_id, title) VALUES (?, \'Questionario\')")->execute([$m]);'
        + '$q = (int) $db->lastInsertId(); $db->prepare("INSERT INTO quiz_questions (quiz_id, question_text, question_type, position) VALUES (?, \'Prima?\', \'single_choice\', 1)")->execute([$q]);'
        + 'echo $q;', MARCHIO).trim();
    const browser = await chromium.launch();
    try {
        console.log('\n--- 1. Gestione corsi');
        for (const [email, ruolo, atteso] of [
            [SUP, 'supervisore', 'Creazione dei corsi, che pubblica l’Amministratore. I contenuti (moduli, lezioni, questionari) si gestiscono dalla scheda del corso.'],
            ['admin@test.it', 'admin', 'Creazione, pubblicazione e iscrizioni. I contenuti (moduli, lezioni, questionari) si gestiscono dalla scheda del corso.'],
        ]) {
            const { ctx, page } = await entra(browser, email);
            await page.goto(BASE + '/admin/courses');
            const s = await sottotitolo(page);
            check(`${ruolo}: «${atteso}»`, s === atteso, [s]);
            await ctx.close();
        }

        console.log('\n--- 2. Modifica questionario');
        const { ctx, page } = await entra(browser, 'admin@test.it');
        const leggi = async () => {
            await page.goto(BASE + '/quizzes/' + quiz + '/edit');
            return page.evaluate(() => ({
                sotto: (document.querySelector('.page-subtitle')?.textContent || '').replace(/\s+/g, ' ').trim(),
                avviso: [...document.querySelectorAll('.alert-warning')].map((a) => a.textContent.replace(/\s+/g, ' ').trim()).join(' | '),
            }));
        };
        let r = await leggi();
        check('una domanda: «1 domanda» sotto il titolo', r.sotto.endsWith('· 1 domanda'), [r.sotto]);
        check('e «1 domanda non ha una risposta corretta impostata.»', r.avviso.includes('1 domanda non ha una risposta corretta impostata.'), [r.avviso]);
        php('$db->prepare("INSERT INTO quiz_questions (quiz_id, question_text, question_type, position) VALUES (?, \'Seconda?\', \'single_choice\', 2)")->execute([(int) $argv[1]]);', quiz);
        r = await leggi();
        check('due domande: «2 domande»', r.sotto.endsWith('· 2 domande'), [r.sotto]);
        check('e «2 domande non hanno una risposta corretta impostata.»', r.avviso.includes('2 domande non hanno una risposta corretta impostata.'), [r.avviso]);
        await ctx.close();
    } finally {
        await browser.close();
        pulisci();
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
