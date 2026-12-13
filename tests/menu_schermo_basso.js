/**
 * Il menu del telefono sugli schermi bassi (13/12, Alessandro): su un
 * iPhone SE, con le barre di Safari, la parte visibile e' alta circa 548
 * pixel e il menu dell'Amministratore e' piu' alto. Il cassetto deve
 * scorrere, e in fondo «Esci» deve stare dentro lo schermo e funzionare.
 *
 * Prova a 375 × 548 (iPhone SE) e 320 × 480 (il telefono piu' piccolo),
 * con l'Amministratore, che ha il menu piu' lungo; e che su uno schermo
 * alto (402 × 745) «Esci» stia gia' in vista senza scorrere.
 *
 * Esecuzione:  node tests/menu_schermo_basso.js   (server di sviluppo acceso)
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
        dettagli.forEach((d) => console.log('         · ' + d));
    }
}

async function apri(browser, viewport) {
    const page = await (await browser.newContext({ viewport, isMobile: true, hasTouch: true })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', 'admin@test.it');
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
    await page.goto(BASE + '/courses');
    await page.click('.nav-toggle-btn');
    await page.waitForTimeout(400);
    return page;
}

/** Dove sta «Esci» rispetto allo schermo. */
const esci = (page) => page.evaluate(() => {
    const r = document.querySelector('.sidebar-footer .link-btn').getBoundingClientRect();
    return { alto: Math.round(r.top), basso: Math.round(r.bottom), schermo: innerHeight };
});

(async () => {
    const browser = await chromium.launch();

    try {
        for (const [nome, viewport] of [['iPhone SE, 375 × 548', { width: 375, height: 548 }], ['telefono piccolo, 320 × 480', { width: 320, height: 480 }]]) {
            console.log('\n' + nome);
            const page = await apri(browser, viewport);
            const menu = await page.evaluate(() => {
                const s = document.querySelector('.sidebar');
                return { contenuto: s.scrollHeight, visibile: s.clientHeight, scorre: getComputedStyle(s).overflowY };
            });
            check('il menu e\' piu\' alto dello schermo (il caso da provare)', menu.contenuto > menu.visibile, [JSON.stringify(menu)]);
            check('il menu scorre', menu.scorre === 'auto', [JSON.stringify(menu)]);

            await page.evaluate(() => { const s = document.querySelector('.sidebar'); s.scrollTop = s.scrollHeight; });
            const e = await esci(page);
            check('in fondo, «Esci» sta dentro lo schermo', e.alto >= 0 && e.basso <= e.schermo, [JSON.stringify(e)]);

            await Promise.all([page.waitForNavigation(), page.tap('.sidebar-footer .link-btn')]);
            check('toccato, si esce', new URL(page.url()).pathname === '/login', [page.url()]);
            await page.context().close();
        }

        console.log('\nSchermo alto, 402 × 745');
        const page = await apri(browser, { width: 402, height: 745 });
        const e = await esci(page);
        check('«Esci» in vista senza scorrere', e.alto >= 0 && e.basso <= e.schermo, [JSON.stringify(e)]);
        await page.context().close();
    } finally {
        await browser.close();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail === 0 ? 0 : 1);
})();
