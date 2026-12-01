/**
 * Profilo, la frase sotto «Email» (01/12, Alessandro): all'amministratore,
 * che la propria email la cambia da «Utenti», non dice «scrivi a chi
 * amministra la piattaforma».
 *   - admin: «L'email è la credenziale di accesso: si cambia da Utenti,
 *     nella tua scheda.»
 *   - gli altri: «L'email è la credenziale di accesso e non si cambia da
 *     qui: scrivi a chi amministra la piattaforma.»
 *
 * Esecuzione:  node tests/profilo_email.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
}

const ADMIN = "L'email è la credenziale di accesso: si cambia da Utenti, nella tua scheda.";
const ALTRI = "L'email è la credenziale di accesso e non si cambia da qui: scrivi a chi amministra la piattaforma.";

(async () => {
    const browser = await chromium.launch();
    try {
        for (const [email, ruolo, atteso] of [['admin@test.it', 'admin', ADMIN], ['tutor1@test.it', 'tutor', ALTRI], ['stud@test.it', 'studente', ALTRI]]) {
            const page = await (await browser.newContext()).newPage();
            await page.goto(BASE + '/login');
            await page.fill('input[name="email"]', email);
            await page.fill('input[name="password"]', PASSWORD);
            await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
            await page.goto(BASE + '/profilo');
            const frase = await page.evaluate(() => {
                const campo = document.querySelector('#email');
                const p = campo && campo.nextElementSibling;
                return p ? p.textContent.replace(/\s+/g, ' ').trim() : null;
            });
            check(`${ruolo}: «${atteso}»`, frase === atteso, [String(frase)]);
            await page.context().close();
        }
    } finally {
        await browser.close();
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
