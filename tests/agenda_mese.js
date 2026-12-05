/**
 * L'Agenda si apre sul mese (05/12, Alessandro), per tutti i ruoli,
 * supervisore compreso: prima si apriva sull'elenco.
 *
 * - «Mese» e' il primo pulsante, «Elenco» il secondo; aprendo /agenda e'
 *   scelto «Mese» (`aria-current`) e c'e' la griglia del mese di oggi;
 * - chi non ha niente in agenda vede la griglia vuota, senza la frase
 *   «Non c'e' ancora niente in agenda» e senza legenda (variante A);
 *   in «Elenco» la frase resta.
 *
 * Entra con l'Amministratore, il tutor, l'assistente e lo studente della
 * semina, e con un supervisore e uno studente senza corsi creati qui (e
 * tolti alla fine).
 *
 * Esecuzione:  node tests/agenda_mese.js   (server di sviluppo acceso, semina fatta)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const DOMINIO = '@agenda-mese.invalid';
const VUOTA = 'Non c\'è ancora niente in agenda.';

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

const togli = () => php('$pdo->prepare("DELETE FROM users WHERE email LIKE ?")->execute([$argv[1]]);', '%' + DOMINIO);

function crea(chi, ruolo) {
    php('$pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at,'
        + ' welcome_seen_at, name_display) VALUES (?, ?, \'Prova\', \'Agenda\', ?, 1, NOW(), NOW(), \'full\')")'
        + '->execute([$argv[1], password_hash($argv[2], PASSWORD_DEFAULT), $argv[3]]);', chi + DOMINIO, PASSWORD, ruolo);
}

async function entra(browser, email) {
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    return page;
}

const leggi = (page) => page.evaluate((vuota) => {
    const viste = [...document.querySelectorAll('.agenda-viste a')];
    return {
        pulsanti: viste.map((a) => a.textContent.trim()),
        scelto: viste.filter((a) => a.getAttribute('aria-current') === 'page').map((a) => a.textContent.trim()),
        griglia: document.querySelector('table.agenda-griglia') !== null,
        frase: document.body.textContent.replace(/\s+/g, ' ').includes(vuota),
        legenda: document.querySelector('.agenda-legenda') !== null,
    };
}, VUOTA);

(async () => {
    togli();
    crea('supervisore', 'supervisore');
    crea('vuoto', 'studente');
    const browser = await chromium.launch();

    try {
        for (const [chi, email] of [
            ['Amministratore', 'admin@test.it'],
            ['supervisore', 'supervisore' + DOMINIO],
            ['tutor', 'tutor1@test.it'],
            ['assistente', 'assist@test.it'],
            ['studente', 'stud@test.it'],
        ]) {
            const page = await entra(browser, email);
            await page.goto(BASE + '/agenda');
            const a = await leggi(page);
            check(`${chi}: i pulsanti sono «Mese», «Elenco»`, JSON.stringify(a.pulsanti) === '["Mese","Elenco"]', [a.pulsanti.join(', ')]);
            check(`${chi}: /agenda si apre su «Mese», con la griglia`, JSON.stringify(a.scelto) === '["Mese"]' && a.griglia, [JSON.stringify(a)]);
            await page.goto(BASE + '/agenda?vista=elenco');
            const e = await leggi(page);
            check(`${chi}: «Elenco» resta a un clic`, JSON.stringify(e.scelto) === '["Elenco"]' && !e.griglia, [JSON.stringify(e)]);
            await page.context().close();
        }

        const page = await entra(browser, 'vuoto' + DOMINIO);
        await page.goto(BASE + '/agenda');
        const m = await leggi(page);
        check('senza niente in agenda: c\'è la griglia del mese', m.griglia, [JSON.stringify(m)]);
        check('senza niente in agenda: nel mese né la frase né la legenda', !m.frase && !m.legenda, [JSON.stringify(m)]);
        await page.goto(BASE + '/agenda?vista=elenco');
        const e = await leggi(page);
        check('senza niente in agenda: nell\'elenco la frase c\'è', e.frase, [JSON.stringify(e)]);
    } finally {
        togli();
        await browser.close();
    }

    console.log(`\n${ok} superati, ${fail} falliti`);
    process.exit(fail === 0 ? 0 : 1);
})();
