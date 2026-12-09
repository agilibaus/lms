/**
 * Lo studente collegato da un solo dispositivo alla volta (09/12,
 * Alessandro, alla maniera di Moodle).
 *
 * - due accessi dello stesso studente: il primo, alla pagina dopo, esce e
 *   la pagina di accesso dice perche';
 * - rientrando dal primo, e' il secondo a uscire;
 * - le richieste degli script (la fruizione dei video) della sessione
 *   chiusa ricevono 401, non la pagina di accesso;
 * - lo staff (un tutor) resta collegato da due dispositivi insieme.
 *
 * Esecuzione:  node tests/sessione_unica.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const FRASE = 'Sei uscito perché il tuo account è entrato da un altro dispositivo. Se non sei stato tu, dopo l’accesso cambia la password.';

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
    const page = await (await browser.newContext()).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
    return page;
}

const dentro = async (page) => {
    await page.goto(BASE + '/profilo');
    return !new URL(page.url()).pathname.startsWith('/login');
};

(async () => {
    const browser = await chromium.launch();
    try {
        console.log('Lo studente');
        const primo = await entra(browser, 'stud@test.it');
        check('il primo accesso entra', await dentro(primo), [primo.url()]);
        const tokenPrimo = await primo.evaluate(() => document.querySelector('input[name="_token"]')?.value ?? '');
        const secondo = await entra(browser, 'stud@test.it');
        check('il secondo accesso entra', await dentro(secondo), [secondo.url()]);

        // Una richiesta di script della sessione chiusa: 401, non la pagina di accesso.
        const stato = await primo.evaluate(async (token) => {
            const corpo = new FormData();
            corpo.append('_token', token);
            return (await fetch('/lessons/1/fruizione', { method: 'POST', body: corpo, redirect: 'manual' })).status;
        }, tokenPrimo);
        check('dal primo, una richiesta di script riceve 401', stato === 401, [String(stato)]);

        await primo.goto(BASE + '/');
        const avviso = (await primo.locator('.alert').allTextContents()).map((t) => t.replace(/\s+/g, ' ').trim());
        check('il primo esce alla pagina dopo, e l’accesso dice perché',
            primo.url() === BASE + '/login?motivo=altrove' && avviso.includes(FRASE), [primo.url(), JSON.stringify(avviso)]);
        check('il secondo resta dentro', await dentro(secondo), [secondo.url()]);

        await primo.fill('input[name="email"]', 'stud@test.it');
        await primo.fill('input[name="password"]', PASSWORD);
        await Promise.all([primo.waitForNavigation(), primo.click('form.auth-form button[type="submit"]')]);
        check('rientrando dal primo, è il secondo a uscire', await dentro(primo) && !(await dentro(secondo)), [primo.url(), secondo.url()]);
        await primo.context().close();
        await secondo.context().close();

        console.log('Lo staff');
        const t1 = await entra(browser, 'tutor1@test.it');
        const t2 = await entra(browser, 'tutor1@test.it');
        check('il tutor resta collegato da due dispositivi', await dentro(t1) && await dentro(t2), [t1.url(), t2.url()]);
        await t1.context().close();
        await t2.context().close();
    } catch (e) {
        fail++;
        console.log('  FAIL ' + e.message);
    } finally {
        await browser.close();
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
