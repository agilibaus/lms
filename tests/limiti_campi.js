/**
 * I limiti dei campi (01/12): con la modalita' rigorosa del database un
 * valore troppo lungo per la sua colonna e' un errore, quindi il codice lo
 * ferma prima, con un messaggio. Titolo della lezione e del modulo: 200
 * caratteri (maxlength e controllo lato server); l'email nelle pagine di
 * accesso: 190; un accesso con un'email lunghissima non da' errore 500.
 * Il testo della lezione e' MEDIUMTEXT.
 *
 * Esecuzione:  node tests/limiti_campi.js   (server di sviluppo acceso; nel
 * database la lezione 1 e il modulo 1, che il test non modifica)
 */
'use strict';

const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
let ok = 0;
let fail = 0;
function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 6).forEach((d) => console.log('         · ' + d));
}
const php = (c) => execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php"; $pdo = App\\Core\\Database::connection();' + c], { cwd: path.join(__dirname, '..') }).toString();

(async () => {
    const tipo = php("echo $pdo->query(\"SELECT data_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'lessons' AND column_name = 'content_html'\")->fetchColumn();");
    check('il testo della lezione e\' MEDIUMTEXT', tipo.trim() === 'mediumtext', [tipo]);

    const browser = await chromium.launch();
    try {
        const anon = await (await browser.newContext()).newPage();
        await anon.goto(BASE + '/login');
        check('accesso: l\'email ha maxlength 190', (await anon.getAttribute('#email', 'maxlength')) === '190');
        await anon.evaluate(() => document.querySelector('#email').removeAttribute('maxlength'));
        await anon.fill('#email', 'x'.repeat(300) + '@esempio.it');
        await anon.fill('input[name="password"]', 'sbagliata');
        const [r] = await Promise.all([anon.waitForNavigation(), anon.click('form.auth-form button[type="submit"]')]);
        check('accesso con un\'email di 300 caratteri: nessun errore 500', r.status() < 500, [String(r.status())]);
        for (const u of ['/password/dimenticata', '/register/rinvia']) {
            await anon.goto(BASE + u);
            check(u + ': l\'email ha maxlength 190', (await anon.getAttribute('#email', 'maxlength')) === '190');
        }

        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
        for (const [nome, url, tabella, id] of [['lezione', '/lessons/1/edit', 'lessons', 1], ['modulo', '/modules/1/edit', 'modules', 1]]) {
            const prima = php(`echo $pdo->query("SELECT title FROM ${tabella} WHERE id = ${id}")->fetchColumn();`);
            await page.goto(BASE + url);
            check(nome + ': il titolo ha maxlength 200', (await page.getAttribute('#title', 'maxlength')) === '200');
            await page.evaluate(() => { const t = document.querySelector('#title'); t.removeAttribute('maxlength'); t.value = 'x'.repeat(201); });
            const [risp] = await Promise.all([page.waitForNavigation(), page.evaluate(() => document.querySelector('#title').form.submit())]);
            const testo = await page.evaluate(() => document.body.innerText);
            const dopo = php(`echo $pdo->query("SELECT title FROM ${tabella} WHERE id = ${id}")->fetchColumn();`);
            check(nome + ': un titolo di 201 caratteri si ferma con un messaggio, niente salvato',
                risp.status() < 500 && testo.includes('al massimo 200 caratteri') && dopo === prima, [String(risp.status()), dopo.slice(0, 40)]);
        }
    } finally {
        await browser.close();
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
