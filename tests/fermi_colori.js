/**
 * «Studenti fermi»: i colori dei pallini (29/11, Alessandro, su un mockup).
 *
 * Nero per «non ha mai iniziato», blu per «entra ma non avanza», rosso per
 * «non entra più». Prima grigio e ocra, che avevano la stessa luminosità e si
 * confondevano. Si controlla, nella legenda sotto la tabella:
 *  - i tre colori decisi;
 *  - ciascuno sopra 3:1 sul bianco (WCAG 1.4.11, elementi grafici);
 *  - nessuna coppia con quasi la stessa luminosità (rapporto almeno 1,2),
 *    che è il difetto di prima.
 *
 * Esecuzione:  node tests/fermi_colori.js   (server di sviluppo acceso)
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
    if (!condizione) {
        dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
    }
}

const luminanza = (rgb) => {
    const [r, g, b] = rgb.match(/\d+/g).slice(0, 3).map((v) => {
        const c = Number(v) / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
const rapporto = (a, b) => (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
        await page.goto(BASE + '/reports/fermi');

        // La legenda c'e' sempre, anche senza righe: i tre pallini sono li'.
        const colori = await page.evaluate(() => Object.fromEntries(['mai', 'entra', 'esce'].map((s) => {
            const p = document.querySelector('main dl .pallino-' + s);
            return [s, p ? getComputedStyle(p).backgroundColor : null];
        })));
        check('i colori decisi: nero, blu, rosso',
            colori.mai === 'rgb(31, 31, 31)' && colori.entra === 'rgb(47, 109, 181)' && colori.esce === 'rgb(185, 28, 28)',
            [JSON.stringify(colori)]);

        if (colori.mai && colori.entra && colori.esce) {
            const l = Object.fromEntries(Object.entries(colori).map(([k, v]) => [k, luminanza(v)]));
            const sulBianco = Object.entries(l).map(([k, v]) => [k, rapporto(v, 1)]);
            check('ciascuno sopra 3:1 sul bianco', sulBianco.every(([, r]) => r >= 3),
                sulBianco.map(([k, r]) => k + ' ' + r.toFixed(2)));
            const coppie = [['mai', 'entra'], ['mai', 'esce'], ['entra', 'esce']].map(([a, b]) => [a + '/' + b, rapporto(l[a], l[b])]);
            check('nessuna coppia con quasi la stessa luminosità (rapporto almeno 1,2)', coppie.every(([, r]) => r >= 1.2),
                coppie.map(([k, r]) => k + ' ' + r.toFixed(2)));
        }
    } finally {
        await browser.close();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
