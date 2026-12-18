/**
 * La barra in cima all'informativa allineata al testo (18/12, Alessandro):
 * il pulsante «Torna …» comincia dove comincia il titolo, e logo e nome
 * finiscono dove finisce il testo. Dal 07/12 la colonna del testo era piu'
 * larga della barra, e il pulsante stava 20 pixel piu' a destra.
 *
 * Esecuzione:  node tests/privacy_allineamento.js   (server di sviluppo acceso)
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

(async () => {
    const browser = await chromium.launch();
    try {
        for (const larghezza of [1280, 800, 390]) {
            const page = await browser.newPage({ viewport: { width: larghezza, height: 800 } });
            for (const da of ['accesso', 'registrazione']) {
                await page.goto(BASE + '/privacy?da=' + da);
                const m = await page.evaluate(() => {
                    const r = (s) => document.querySelector(s).getBoundingClientRect();
                    return {
                        pulsante: r('.privacy-torna').left,
                        titolo: r('.privacy-testo h1').left,
                        marchio: r('.privacy-marchio').right,
                        testo: r('.privacy-testo h1').right,
                    };
                });
                check(`${larghezza} px, da ${da}: il pulsante comincia dove comincia il titolo`,
                    Math.abs(m.pulsante - m.titolo) < 1, [JSON.stringify(m)]);
                check(`${larghezza} px, da ${da}: logo e nome finiscono dove finisce il testo`,
                    Math.abs(m.marchio - m.testo) < 1, [JSON.stringify(m)]);
            }
            await page.close();
        }
    } catch (e) {
        fail++;
        console.log('  FAIL ' + e.message);
    } finally {
        await browser.close();
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
