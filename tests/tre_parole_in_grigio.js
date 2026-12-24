/**
 * «Tre parole», vista «Nominative» (24/12, Alessandro): chi ha completato il
 * modulo e non ha ancora scritto le parole e' in grigio, con il trattino
 * nelle colonne Parole e Data, e sotto la tabella una nota lo spiega:
 * «In grigio chi ha completato il modulo e non ha ancora scritto le parole.»
 * Senza righe grigie la nota non c'e'.
 *
 * Per avere una riga grigia il test toglie per un momento le parole di uno
 * studente del gruppo 1 nel modulo 1 del corso 1 (che quindi ha completato
 * il modulo), e alla fine le rimette uguali, con lo stesso id.
 *
 * Esecuzione:  node tests/tre_parole_in_grigio.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const NOTA = 'In grigio chi ha completato il modulo e non ha ancora scritto le parole.';
const PAGINA = '/tre-parole?corso=1&modulo=1&gruppo=1&vista=nomi';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.slice(0, 6).forEach((d) => console.log('         · ' + d));
    }
}

function php(codice, ...argomenti) {
    return execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
        + ' $pdo = App\\Core\\Database::connection(); ' + codice, '--', ...argomenti],
        { cwd: path.join(__dirname, '..'), encoding: 'utf8' });
}

const leggiPagina = (page) => page.evaluate(() => ({
    grigie: [...document.querySelectorAll('.data-table tr.tp-manca')].map((tr) =>
        [...tr.querySelectorAll('td')].map((td) => td.textContent.trim())),
    nota: [...document.querySelectorAll('.tre-parole-lettura p.form-hint')].map((p) => p.textContent.trim()),
    vecchia: document.body.textContent.includes('non ha ancora risposto'),
}));

(async () => {
    // Le parole da togliere: la prima riga del gruppo 1 nel modulo 1.
    const riga = JSON.parse(php('echo json_encode($pdo->query("SELECT w.* FROM module_words w'
        + ' JOIN group_members gm ON gm.user_id = w.user_id AND gm.group_id = 1'
        + ' WHERE w.module_id = 1 AND w.course_id = 1 ORDER BY w.id LIMIT 1")->fetch(PDO::FETCH_ASSOC));'));
    const browser = await chromium.launch();
    try {
        if (!riga) {
            throw new Error('nel gruppo 1 nessuno ha scritto le parole del modulo 1');
        }
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);

        await page.goto(BASE + PAGINA);
        const prima = await leggiPagina(page);
        check('senza righe grigie la nota non c\'è', prima.grigie.length === 0 && prima.nota.length === 0, [JSON.stringify(prima)]);

        php('$pdo->prepare("DELETE FROM module_words WHERE id = ?")->execute([$argv[1]]);', String(riga.id));
        await page.goto(BASE + PAGINA);
        const dopo = await leggiPagina(page);
        check('chi ha completato il modulo senza scrivere le parole è in grigio', dopo.grigie.length === 1, [JSON.stringify(dopo)]);
        check('nella riga grigia Parole e Data hanno il trattino',
            dopo.grigie.length === 1 && dopo.grigie[0][1] === '—' && dopo.grigie[0][2] === '—', [JSON.stringify(dopo.grigie)]);
        check('non c\'è più «non ha ancora risposto»', !dopo.vecchia);
        check('sotto la tabella la nota «' + NOTA + '»', JSON.stringify(dopo.nota) === JSON.stringify([NOTA]), dopo.nota);
        const sottoLaTabella = await page.evaluate(() => {
            const nota = document.querySelector('.tre-parole-lettura p.form-hint');
            const tabella = document.querySelector('.tre-parole-lettura .tabella-schede');
            return !!(nota && tabella && nota.previousElementSibling === tabella);
        });
        check('la nota viene subito dopo la tabella', sottoLaTabella);
    } catch (e) {
        fail++;
        console.log('  FAIL ' + e.message);
    } finally {
        if (riga) {
            php('$pdo->prepare("INSERT IGNORE INTO module_words (id, user_id, module_id, course_id, group_id, word1, word2, word3, created_at)'
                + ' VALUES (?, ?, ?, ?, NULLIF(?, \'\'), ?, ?, ?, ?)")->execute(array_slice($argv, 1));',
                String(riga.id), String(riga.user_id), String(riga.module_id), String(riga.course_id),
                riga.group_id === null ? '' : String(riga.group_id), riga.word1, riga.word2, riga.word3, riga.created_at);
        }
        await browser.close();
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
