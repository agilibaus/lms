/**
 * Agenda › Aggiungi al calendario (01/12, Alessandro): la frase sotto
 * «Ultima lettura» dice «Se l'ultima lettura non ti risulta, …» invece di
 * «Se la data di lettura non ti torna, …». La stessa pagina per tutti i
 * ruoli: si guarda con lo studente, che il calendario ce l'ha.
 *
 * Esecuzione:  node tests/agenda_ultima_lettura.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const ATTESA = "Chi ha questo indirizzo vede i tuoi impegni senza entrare in Pistacchio. Se l'ultima lettura non ti risulta, o se lo hai mandato a qualcuno per sbaglio, rigeneralo: quello vecchio smette di funzionare subito.";

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
}

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'stud@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
        await page.goto(BASE + '/agenda');
        // Senza calendario, lo si crea: la frase compare con l'indirizzo.
        if (!(await page.$('.agenda-dati'))) {
            await Promise.all([page.waitForNavigation(), page.click('form[action="/agenda/calendario"] button[type=submit]')]);
        }
        const frase = await page.evaluate(() => {
            const dati = document.querySelector('.agenda-dati');
            const p = dati && dati.nextElementSibling;
            return p ? p.textContent.replace(/\s+/g, ' ').trim() : null;
        });
        check('«Se l’ultima lettura non ti risulta, …»', frase === ATTESA, [String(frase)]);
    } finally {
        await browser.close();
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
