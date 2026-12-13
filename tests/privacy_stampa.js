/**
 * La privacy in stampa (13/12, Alessandro): si stampa solo l'informativa.
 * Via la riga «Powered by…» e il pulsante per tornare; restano logo e nome
 * dell'organizzazione e il testo. A schermo non cambia niente.
 *
 * Esecuzione:  node tests/privacy_stampa.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.forEach((d) => console.log('         · ' + d));
    }
}

/** Che cosa si vede: true se l'elemento occupa spazio. */
const visibili = (page) => page.evaluate(() => {
    const si = (sel) => {
        const e = document.querySelector(sel);
        return e !== null && e.getClientRects().length > 0;
    };
    return {
        riga: si('.privacy-body > .piede-piattaforma'),
        pulsante: si('.privacy-torna'),
        marchio: si('.privacy-marchio'),
        testo: si('.privacy-testo h1'),
    };
});

(async () => {
    const browser = await chromium.launch();

    try {
        const page = await browser.newPage();
        await page.goto(BASE + '/privacy');

        console.log('\nA schermo');
        let v = await visibili(page);
        check('riga, pulsante, marchio e testo si vedono', v.riga && v.pulsante && v.marchio && v.testo, [JSON.stringify(v)]);

        console.log('\nIn stampa');
        await page.emulateMedia({ media: 'print' });
        v = await visibili(page);
        check('niente riga «Powered by…»', !v.riga, [JSON.stringify(v)]);
        check('niente pulsante per tornare', !v.pulsante, [JSON.stringify(v)]);
        check('restano logo e nome dell\'organizzazione', v.marchio, [JSON.stringify(v)]);
        check('resta l\'informativa', v.testo, [JSON.stringify(v)]);
    } finally {
        await browser.close();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail === 0 ? 0 : 1);
})();
