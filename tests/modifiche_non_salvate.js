/**
 * «Hai modifiche non salvate. Uscire comunque?» (14/12, Alessandro):
 * public/assets/js/modifiche-non-salvate.js.
 *
 * Con l'Amministratore, sul Profilo («Annulla» che rimette i valori), in Impostazioni › Attestati e nella modifica di una lezione
 * (l'editor TinyMCE):
 *   - senza modifiche si esce senza domande;
 *   - con una modifica, un collegamento del menu chiede, con la frase giusta;
 *     «Annulla» resta sulla pagina con la modifica, «OK» esce;
 *   - scrivere e poi rimettere il valore di prima non conta;
 *   - «Annulla» (reset) rimette i valori, e poi non si chiede;
 *   - salvare il modulo modificato non chiede (e salva);
 *   - un altro modulo inviato, «Esci», con un modulo modificato chiede;
 *   - «Annulla» che esce (collegamento dentro il modulo) non chiede;
 *   - ricaricare la pagina: la domanda del browser (beforeunload);
 *   - nell'editor della lezione, scrivere conta;
 *   - i moduli che non salvano (method="get", la selezione degli utenti)
 *     non contano.
 *
 * Rimette com'erano il Profilo e gli Attestati.
 *
 * Esecuzione:  node tests/modifiche_non_salvate.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const FRASE = 'Hai modifiche non salvate. Uscire comunque?';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.forEach((d) => console.log('         · ' + d));
    }
}

function php(codice, ...argomenti) {
    return execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
        + ' $pdo = App\\Core\\Database::connection();' + codice, '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' });
}

const citta = () => php('echo (string) $pdo->query("SELECT city FROM users WHERE email = \'admin@test.it\'")->fetchColumn();');
const scriviCitta = (v) => php('$pdo->prepare("UPDATE users SET city = ? WHERE email = \'admin@test.it\'")->execute([$argv[1] === "" ? null : $argv[1]]);', v);

/**
 * Esegue `azione` e dice quale domanda e' comparsa: il testo, 'browser' per
 * quella del browser, o null. `risposta` decide se accettarla.
 */
async function domanda(page, azione, risposta) {
    let vista = null;
    const gestore = async (d) => {
        vista = d.type() === 'beforeunload' ? 'browser' : d.message();
        risposta ? await d.accept() : await d.dismiss();
    };
    page.on('dialog', gestore);
    try {
        await azione();
        await page.waitForTimeout(600);
    } finally {
        page.off('dialog', gestore);
    }
    return vista;
}

const percorso = (page) => new URL(page.url()).pathname;

(async () => {
    const cittaPrima = citta();
    const browser = await chromium.launch();

    try {
        const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
        await page.goto(BASE + '/login');
        await page.fill('input[name=email]', 'admin@test.it');
        await page.fill('input[name=password]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type=submit]')]);

        const vaiProfilo = async () => {
            await page.goto(BASE + '/profilo');
            await page.waitForLoadState('load');
        };
        const menu = () => page.click('.sidebar a[href="/reports"]');

        console.log('\nSenza modifiche');
        await vaiProfilo();
        let d = await domanda(page, menu, true);
        check('il menu esce senza domande', d === null && percorso(page) === '/reports', [String(d), page.url()]);

        console.log('\nCon una modifica');
        await vaiProfilo();
        await page.fill('#city', 'Prova di uscita');
        d = await domanda(page, menu, false);
        check('il menu chiede, con la frase giusta', d === FRASE, [String(d)]);
        check('«Annulla»: si resta, con la modifica', percorso(page) === '/profilo' && (await page.inputValue('#city')) === 'Prova di uscita');
        d = await domanda(page, () => Promise.all([page.waitForNavigation(), menu()]), true);
        check('«OK»: si esce', d === FRASE && percorso(page) === '/reports', [String(d), page.url()]);

        console.log('\nScritto e poi rimesso com\'era');
        await vaiProfilo();
        const originale = await page.inputValue('#city');
        await page.fill('#city', 'altro');
        await page.fill('#city', originale);
        d = await domanda(page, menu, true);
        check('non chiede', d === null && percorso(page) === '/reports', [String(d)]);

        console.log('\n«Annulla» che rimette i valori');
        await vaiProfilo();
        await page.fill('#city', 'Da annullare');
        await page.click('form[action="/profilo"] button[type=reset]');
        d = await domanda(page, menu, true);
        check('dopo il reset non chiede', d === null && percorso(page) === '/reports', [String(d)]);

        console.log('\nSalvare');
        await vaiProfilo();
        await page.fill('#city', 'Salvata');
        d = await domanda(page, () => Promise.all([page.waitForNavigation(), page.click('form[action="/profilo"] button[type=submit]')]), false);
        check('«Salva» non chiede, e salva', d === null && citta() === 'Salvata', [String(d), citta()]);

        console.log('\nUn altro modulo');
        await vaiProfilo();
        await page.fill('#city', 'Non salvata');
        d = await domanda(page, () => page.click('.sidebar-footer button[type=submit]'), false);
        check('«Esci» chiede', d === FRASE, [String(d)]);
        check('«Annulla»: si resta, ancora dentro', percorso(page) === '/profilo');

        console.log('\nRicaricare');
        d = await domanda(page, () => page.reload({ waitUntil: 'commit' }).catch(() => {}), false);
        check('la domanda del browser', d === 'browser', [String(d)]);

        console.log('\nImpostazioni › Attestati: «Annulla» che esce');
        await page.goto(BASE + '/admin/settings/attestati');
        await page.waitForLoadState('load');
        await page.fill('#attestato-ente', 'Non salvato');
        d = await domanda(page, () => Promise.all([page.waitForNavigation(), page.click('.form-actions a.btn-secondary')]), true);
        check('non chiede: e\' una scelta', d === null && percorso(page) === '/admin/settings', [String(d), page.url()]);

        console.log('\nL\'editor della lezione');
        await page.goto(BASE + '/lessons/1/edit');
        await page.waitForLoadState('load');
        await page.waitForFunction(() => window.tinymce && window.tinymce.get().length > 0 && window.tinymce.get()[0].initialized);
        await page.waitForTimeout(300);
        d = await domanda(page, menu, true);
        check('appena aperto, senza modifiche: non chiede', d === null && percorso(page) === '/reports', [String(d)]);
        await page.goto(BASE + '/lessons/1/edit');
        await page.waitForLoadState('load');
        await page.waitForFunction(() => window.tinymce && window.tinymce.get().length > 0 && window.tinymce.get()[0].initialized);
        await page.frameLocator('iframe.tox-edit-area__iframe').locator('body').click();
        await page.keyboard.type(' parola nuova');
        d = await domanda(page, menu, false);
        check('scritto nell\'editor: chiede', d === FRASE, [String(d)]);

        console.log('\nI moduli che non salvano non contano');
        await page.goto(BASE + '/admin/users');
        await page.waitForLoadState('load');
        // La selezione degli utenti e' un modulo con method="get".
        const casella = await page.$('form[method="get"][data-selezione] input[type="checkbox"]');
        if (casella) {
            await casella.check();
        }
        d = await domanda(page, menu, true);
        check('una casella della selezione (get) spuntata non chiede', casella !== null && d === null && percorso(page) === '/reports',
            [String(d), String(casella)]);
    } finally {
        await browser.close();
        scriviCitta(cittaPrima);
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail === 0 ? 0 : 1);
})();
