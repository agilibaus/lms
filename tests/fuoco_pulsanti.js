/**
 * Il fuoco della tastiera sui pulsanti (17/12, Alessandro): un contorno di 2
 * pixel nel colore principale, staccato dal pulsante, su tutti i pulsanti
 * della piattaforma. Prima era quello del browser (su Chrome per Mac un
 * anello blu).
 *   - con la tastiera: pulsante principale, secondario, un pulsante a forma
 *     di link («Copia») e il pulsante della pagina di accesso;
 *   - al clic del mouse: nessun contorno.
 *
 * Non scrive niente nel database.
 *
 * Esecuzione:  node tests/fuoco_pulsanti.js   (server di sviluppo acceso)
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

async function entra(browser, email) {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type=submit]')]);
    return page;
}

/** Il contorno dell'elemento, e il colore principale della pagina. */
const contorno = (page, selettore) => page.evaluate((sel) => {
    const e = document.querySelector(sel);
    const prova = document.createElement('span');
    prova.style.color = 'var(--color-primary)';
    document.body.append(prova);
    const primario = getComputedStyle(prova).color;
    prova.remove();
    const s = getComputedStyle(e);
    return { visibile: e.matches(':focus-visible'), stile: s.outlineStyle, larghezza: s.outlineWidth, colore: s.outlineColor, stacco: s.outlineOffset, primario };
}, selettore);

const giusto = (c) => c.visibile && c.stile === 'solid' && c.larghezza === '2px' && c.colore === c.primario && c.stacco === '2px';

/** Il fuoco come da tastiera: un tasto, poi il fuoco sull'elemento. */
async function fuocoDaTastiera(page, selettore) {
    await page.keyboard.press('Shift');
    await page.locator(selettore).first().evaluate((e) => e.focus());
}

(async () => {
    const browser = await chromium.launch();

    try {
        console.log('\nPagina di accesso');
        const ospite = await browser.newPage();
        await ospite.goto(BASE + '/login');
        await fuocoDaTastiera(ospite, 'form.auth-form button[type=submit]');
        let c = await contorno(ospite, 'form.auth-form button[type=submit]');
        check('il pulsante «Accedi», con la tastiera: contorno di 2 px nel colore principale, staccato di 2 px', giusto(c), [JSON.stringify(c)]);
        await ospite.close();

        console.log('\nProfilo dello studente');
        const stud = await entra(browser, 'stud@test.it');
        await stud.goto(BASE + '/profilo');
        for (const [nome, sel] of [['principale', 'main .btn-primary'], ['secondario', 'main .btn-secondary']]) {
            await fuocoDaTastiera(stud, sel);
            c = await contorno(stud, sel);
            check('pulsante ' + nome + ', con la tastiera: il contorno della piattaforma', giusto(c), [JSON.stringify(c)]);
        }
        await stud.context().close();

        console.log('\nPagamenti, il pulsante «Copia» (a forma di link)');
        const admin = await entra(browser, 'admin@test.it');
        await admin.goto(BASE + '/admin/settings/pagamenti');
        const copia = '.copia-comando';
        await fuocoDaTastiera(admin, copia);
        c = await contorno(admin, copia);
        check('«Copia», con la tastiera: lo stesso contorno', giusto(c), [JSON.stringify(c)]);

        // Pagina nuova: un clic su un pulsante che ha gia' il fuoco della
        // tastiera non lo cambia.
        await admin.reload();
        await admin.locator(copia).first().click();
        c = await contorno(admin, copia);
        check('«Copia», al clic del mouse: nessun contorno', !c.visibile && c.stile === 'none', [JSON.stringify(c)]);
        await admin.context().close();
    } finally {
        await browser.close();
    }

    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
