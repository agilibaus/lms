/**
 * La riga sotto «Accedi» (08/12, Alessandro): «Inserisci le tue credenziali
 * per continuare», nella pagina di accesso e come esempio della voce «Riga
 * sotto al titolo» in Aspetto › Ritocchi ai singoli elementi.
 *
 * Password dimenticata (18/12, Alessandro): sotto il titolo una frase che
 * spiega, come in Accedi, e nessun altro paragrafo che ripeta la stessa cosa.
 *
 * Il punto alla fine (18/12, Alessandro): le righe sotto il titolo non lo
 * hanno, come i titoli. Il test lo controlla in tutte le pagine di accesso.
 *
 * Esecuzione:  node tests/accesso_sottotitolo.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const FRASE = 'Inserisci le tue credenziali per continuare';
const FRASE_PASSWORD = "Inserisci l'indirizzo del tuo account e ricevi un link per scegliere una nuova password";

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
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        const riga = (await page.locator('.auth-subtitle').allTextContents()).map((t) => t.trim());
        check('la pagina di accesso dice «' + FRASE + '»', JSON.stringify(riga) === JSON.stringify([FRASE]), riga);

        const descrizione = execFileSync('php', ['-r', 'require "vendor/autoload.php";'
            + ' echo App\\Core\\ElementStyle::ELEMENTI["sottotitolo_riquadro"]["descrizione"] ?? "";'],
            { cwd: path.join(__dirname, '..'), encoding: 'utf8' });
        check('in Ritocchi ai singoli elementi l’esempio è la stessa frase', descrizione === '«' + FRASE + '».', [descrizione]);

        await page.goto(BASE + '/password/dimenticata');
        const rigaPassword = (await page.locator('.auth-subtitle').allTextContents()).map((t) => t.trim());
        check('la pagina Password dimenticata dice «' + FRASE_PASSWORD + '»',
            JSON.stringify(rigaPassword) === JSON.stringify([FRASE_PASSWORD]), rigaPassword);
        const altri = await page.locator('p:not(.auth-subtitle)', { hasText: 'link per scegliere' }).allTextContents();
        check('e nessun altro paragrafo la ripete', altri.length === 0, altri);

        const conPunto = execFileSync('grep', ['-rn', 'auth-subtitle',
            path.join(__dirname, '..', 'app', 'Views')], { encoding: 'utf8' })
            .split('\n').filter((r) => /\.(['"]|<\/p>)/.test(r));
        check('nessuna riga sotto il titolo finisce con il punto', conPunto.length === 0, conPunto);
    } catch (e) {
        fail++;
        console.log('  FAIL ' + e.message);
    } finally {
        await browser.close();
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
