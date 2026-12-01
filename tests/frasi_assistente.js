/**
 * Frasi riviste il 01/12 (Alessandro), dopo la lettura delle pagine
 * dell'assistente:
 *
 *   1. Report di un incontro: «Le presenze si correggono dalla pagina
 *      dell’incontro.» solo a chi le puo' correggere (admin, tutor del
 *      gruppo), non all'assistente, che l'incontro lo apre e basta.
 *   2. Report: «Questi dati riguardano solo gli studenti dei gruppi dei tuoi
 *      tutor.» (un assistente puo' affiancarne piu' d'uno).
 *   3. Sessioni live: «Gli incontri dei gruppi dei tuoi tutor, in sola
 *      lettura.»
 *
 * Esecuzione:  node tests/frasi_assistente.js   (server di sviluppo acceso,
 * con la semina di permessi.js)
 */
'use strict';

const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
}

const php = (codice) => execFileSync('php', ['-r',
    'require "vendor/autoload.php"; require "config/config.php"; $db = App\\Core\\Database::connection();' + codice], { cwd: RADICE, encoding: 'utf8' }).trim();

async function entra(browser, email) {
    const ctx = await browser.newContext();
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);

    return { ctx, page };
}

async function testo(page, url) {
    await page.goto(BASE + url);

    return page.evaluate(() => document.querySelector('.main-content').innerText.replace(/\s+/g, ' ').trim());
}

(async () => {
    // Un incontro di un gruppo di tutor1, che l'assistente di prova affianca.
    const incontro = php('echo $db->query("SELECT ls.id FROM live_sessions ls JOIN `groups` g ON g.id = ls.group_id JOIN users u ON u.id = g.tutor_id WHERE u.email = \'tutor1@test.it\' ORDER BY ls.id LIMIT 1")->fetchColumn();');
    const browser = await chromium.launch();
    try {
        const assistente = await entra(browser, 'assist@test.it');
        const tutor = await entra(browser, 'tutor1@test.it');
        const admin = await entra(browser, 'admin@test.it');

        console.log('\n--- 1. Report di un incontro');
        if (incontro === '') {
            check('un incontro di un gruppo di tutor1 (la semina di permessi.js)', false);
        } else {
            for (const [chi, ruolo, atteso] of [[assistente, 'assistente', false], [tutor, 'tutor del gruppo', true], [admin, 'admin', true]]) {
                const t = await testo(chi.page, '/reports/live/' + incontro);
                check(`${ruolo}: ${atteso ? 'c’è' : 'niente'} «Le presenze si correggono dalla pagina dell’incontro.»`,
                    t.includes('Le presenze si correggono dalla pagina dell’incontro.') === atteso && t.includes('Presenze:'), [t.slice(0, 160)]);
            }
        }

        console.log('\n--- 2. Report');
        const report = await testo(assistente.page, '/reports');
        check('«Questi dati riguardano solo gli studenti dei gruppi dei tuoi tutor.»', report.includes('Questi dati riguardano solo gli studenti dei gruppi dei tuoi tutor.'));

        console.log('\n--- 3. Sessioni live');
        await assistente.page.goto(BASE + '/live');
        const sotto = await assistente.page.evaluate(() => (document.querySelector('.page-subtitle')?.textContent || '').replace(/\s+/g, ' ').trim());
        check('«Gli incontri dei gruppi dei tuoi tutor, in sola lettura.»', sotto === 'Gli incontri dei gruppi dei tuoi tutor, in sola lettura.', [sotto]);

        for (const c of [assistente, tutor, admin]) await c.ctx.close();
    } finally {
        await browser.close();
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
