/**
 * Un video al posto di un altro (01/01/2027, Alessandro): la visione degli
 * studenti resta com'e', e chi salva la lezione lo legge. Senza cambiare
 * video, o se nessuno l'aveva aperto, nessun messaggio.
 *
 * Crea un corso in bozza con una lezione e due studenti che hanno visto il
 * video, salva dalla pagina della lezione e toglie tutto. Gli ID di Bunny
 * sono finti: il video non si apre.
 *
 * Esecuzione:  node tests/video_cambiato.js   (server di sviluppo acceso,
 * semina dei permessi fatta: entra come admin@test.it)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const TITOLO = '[video-cambiato] corso';
const PRIMO = '11111111-1111-4111-8111-111111111111';
const SECONDO = '22222222-2222-4222-8222-222222222222';
const TERZO = '33333333-3333-4333-8333-333333333333';
const UNO = 'Il video della lezione è cambiato. 1 studente aveva già visto quello di prima, in tutto o in parte:'
    + ' nei report la sua visione resta, e vale anche per quello nuovo.';
const DUE = 'Il video della lezione è cambiato. 2 studenti avevano già visto quello di prima, in tutto o in parte:'
    + ' nei report la loro visione resta, e vale anche per quello nuovo.';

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
const nuovo = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2)); echo $pdo->lastInsertId();', sql, ...a).trim();
const togli = () => nuovo('DELETE FROM courses WHERE title = ?', TITOLO);

(async () => {
    togli();
    const utente = (email) => uno('SELECT id FROM users WHERE email = ?', email);
    const corso = nuovo("INSERT INTO courses (title, slug, is_published, created_by) VALUES (?, 'video-cambiato', 0, ?)", TITOLO, utente('admin@test.it'));
    const modulo = nuovo("INSERT INTO modules (course_id, title) VALUES (?, 'Modulo')", corso);
    const lezione = nuovo("INSERT INTO lessons (module_id, title, video_provider, video_ref) VALUES (?, 'Lezione', 'bunny', ?)", modulo, PRIMO);
    const vede = (email) => {
        nuovo('INSERT INTO lesson_video_progress (user_id, lesson_id, position_seconds, duration_seconds, first_seen_at, updated_at)'
            + ' VALUES (?, ?, 600, 600, NOW(), NOW())', utente(email), lezione);
        nuovo('INSERT INTO lesson_video_intervals (user_id, lesson_id, start_seconds, end_seconds, recorded_at) VALUES (?, ?, 0, 600, NOW())', utente(email), lezione);
    };
    const browser = await chromium.launch();

    try {
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await page.click('form.auth-form button[type="submit"]');
        await page.waitForLoadState('networkidle');

        const salva = async (provider, id) => {
            await page.goto(BASE + '/lessons/' + lezione + '/edit');
            await page.selectOption('#video_provider', provider);
            if (provider === 'bunny') {
                await page.fill('#video_ref_bunny', id);
            }
            await Promise.all([page.waitForNavigation(), page.click('form.stacked-form.lesson-form button[type="submit"]')]);
            const info = page.locator('.alert-info');
            return await info.count() ? (await info.first().textContent()).replace(/\s+/g, ' ').trim() : '';
        };

        let t = await salva('bunny', SECONDO);
        check('nessuno l\'ha visto: cambia senza messaggio', t === '' && uno('SELECT video_ref FROM lessons WHERE id = ?', lezione) === SECONDO, [t]);

        vede('admin@test.it');
        t = await salva('bunny', PRIMO);
        check('l\'ha aperto solo lo staff: nessun messaggio', t === '', [t]);

        vede('stud@test.it');
        t = await salva('bunny', PRIMO);
        check('salvando senza cambiare video: nessun messaggio', t === '', [t]);
        t = await salva('bunny', SECONDO);
        check('un altro video, visto da uno studente: lo dice', t === UNO, [t]);

        vede('strano@test.it');
        t = await salva('none', '');
        check('tolto il video e basta: nessun messaggio', t === '', [t]);
        t = await salva('bunny', TERZO);
        check('e messo quello nuovo in un secondo salvataggio: lo dice, con due studenti', t === DUE, [t]);

        check('la visione non si tocca', uno('SELECT COUNT(*) FROM lesson_video_intervals WHERE lesson_id = ? AND end_seconds = 600', lezione) === '3');
    } finally {
        await browser.close();
        togli();
    }

    console.log('\nTotale: ' + ok + ' superati, ' + fail + ' falliti');
    process.exit(fail === 0 ? 0 : 1);
})().catch((e) => {
    console.error(e);
    togli();
    process.exit(1);
});
