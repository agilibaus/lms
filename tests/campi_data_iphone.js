/**
 * I campi data su iPhone (30/12, Alessandro: «Visibile fino al» di «Avvisa il
 * gruppo» usciva a destra dal riquadro).
 *
 * Con l'aspetto di sistema Safari su iPhone impone ai campi data
 * `box-sizing: content-box`: il margine interno si somma alla larghezza. Qui
 * non c'e' un iPhone: si applica la stessa regola, solo ai campi che hanno
 * ancora l'aspetto di sistema e una larghezza non fissa, e si guarda se il
 * campo esce dal suo posto. La conferma vera si fa sul telefono.
 *
 * Esecuzione:  node tests/campi_data_iphone.js   (server di sviluppo acceso,
 * semina dei permessi fatta)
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

/** Il primo indirizzo della pagina che somiglia al modello. */
const primo = (page, modello) => page.evaluate((m) => [...document.querySelectorAll('a[href]')].map((a) => a.getAttribute('href')).find((h) => new RegExp(m).test(h)) || null, modello);

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);

        // Un gruppo con un corso che ha dei moduli: serve alla pagina delle date.
        await page.goto(BASE + '/admin/groups');
        const gruppi = await page.evaluate(() => [...new Set([...document.querySelectorAll('a[href]')].map((a) => a.getAttribute('href')).filter((h) => /^\/admin\/groups\/\d+\/edit$/.test(h)))]);
        let date = null;
        for (const g of gruppi) {
            await page.goto(BASE + g);
            const d = await primo(page, '^/admin/groups/\\d+/courses/\\d+/date$');
            if (d && (await page.goto(BASE + d)) && await page.$('input[type="datetime-local"]')) {
                date = d;
                break;
            }
        }
        await page.goto(BASE + '/live');
        const pagine = {
            'Avvisa il gruppo': null,
            'Nuova sessione': '/live/create',
            'Modifica sessione': await primo(page, '^/live/\\d+/edit$'),
            'Date dei moduli del gruppo': date,
        };
        for (const g of gruppi) {
            await page.goto(BASE + g.replace('/edit', '/avviso'));
            if (await page.$('#visible_until')) {
                pagine['Avvisa il gruppo'] = g.replace('/edit', '/avviso');
                break;
            }
        }

        for (const [nome, indirizzo] of Object.entries(pagine)) {
            if (indirizzo === null) {
                check(nome + ': la pagina c\'e\'', false);
                continue;
            }
            await page.goto(BASE + indirizzo);
            for (const width of [320, 375, 430]) {
                await page.setViewportSize({ width, height: 800 });
                const x = await page.evaluate(() => {
                    const campi = [...document.querySelectorAll('input[type="date"], input[type="datetime-local"]')]
                        .filter((c) => c.offsetParent && !c.closest('.ripeti-valore'));
                    const prima = campi.map((c) => c.getBoundingClientRect().right);
                    campi.filter((c) => getComputedStyle(c).appearance !== 'none').forEach((c) => { c.style.boxSizing = 'content-box'; });
                    const oltre = campi.map((c, i) => Math.round(c.getBoundingClientRect().right - prima[i]));
                    campi.forEach((c) => { c.style.boxSizing = ''; });
                    return { quanti: campi.length, oltre: Math.max(...oltre), scorre: document.documentElement.scrollWidth - innerWidth };
                });
                check(`${nome}, ${width} px: i campi data restano al loro posto`, x.quanti > 0 && x.oltre === 0 && x.scorre <= 0, [indirizzo + ' ' + JSON.stringify(x)]);
            }
        }
    } finally {
        await browser.close();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
