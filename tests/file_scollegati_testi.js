/**
 * Gestione corsi, riquadro «File sul server non collegati…» (30/11,
 * Alessandro): la frase in cima diventa
 *   «Restano N file per X. Si creano togliendo dalla lezione un video (senza
 *   eliminarlo) o un contenuto H5P, sostituendone uno, o eliminando un corso,
 *   un modulo, una lezione o un questionario. Vanno cancellati a mano dal
 *   server.»
 * e sotto l'elenco dei file non c'e' piu' nessuna frase.
 *
 * Esecuzione:  node tests/file_scollegati_testi.js   (server di sviluppo
 * acceso; il test mette un file in storage/videos/<lezione che non esiste>
 * e lo toglie)
 */
'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const CARTELLA = path.join(__dirname, '..', 'storage', 'videos', '987654321');

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
}

(async () => {
    fs.mkdirSync(CARTELLA, { recursive: true });
    fs.writeFileSync(path.join(CARTELLA, 'prova.mp4'), Buffer.alloc(2048));
    const browser = await chromium.launch();
    try {
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
        await page.goto(BASE + '/admin/courses');

        const r = await page.evaluate(() => {
            const pulito = (t) => (t || '').replace(/\s+/g, ' ').trim();
            const s = document.querySelector('.orphan-summary');
            if (!s) return null;
            const tabella = s.querySelector('table');
            const dopo = [];
            for (let n = tabella?.nextElementSibling; n; n = n.nextElementSibling) dopo.push(pulito(n.textContent));
            return { intro: pulito(s.querySelector('.riquadro-intro')?.textContent), dopo };
        });
        check('il riquadro c’è', r !== null);
        if (r) {
            check('la frase in cima', /^Restano \d+ file per [\d,]+ (B|kB|MB|GB)\. Si creano togliendo dalla lezione un video \(senza eliminarlo\) o un contenuto H5P, sostituendone uno, o eliminando un corso, un modulo, una lezione o un questionario\. Vanno cancellati a mano dal server\.$/.test(r.intro), [r.intro]);
            check('sotto l’elenco dei file nessuna frase', r.dopo.length === 0, r.dopo);
        }
    } finally {
        await browser.close();
        fs.rmSync(CARTELLA, { recursive: true, force: true });
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
