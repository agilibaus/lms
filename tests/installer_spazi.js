/**
 * Il passo «Impostazioni» dell'installazione (03/12, Alessandro):
 * - lo spazio sopra i titoli dei gruppi: «Video», «Invio email» e «Sessioni
 *   live su Google Meet» restavano attaccati al campo sopra, perché il
 *   foglio dà ai titoli solo il margine sotto;
 * - la frase in cima: diceva che quelle lasciate vuote «si compilano in
 *   seguito modificando il file .env», ma Bunny Stream, la posta e Google
 *   Meet si configurano dal pannello.
 *
 * La pagina si compone con PHP dalla riga di comando (l'installer sul server
 * di sviluppo è chiuso: c'è il .env) e si apre con il foglio di stile vero.
 *
 * Esecuzione:  node tests/installer_spazi.js   (server di sviluppo acceso)
 */
'use strict';

const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const VISTE = path.join(__dirname, '..', 'public', 'install', 'views');

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
    }
}

const php = `define('LMS_INSTALLER', true);
$data = []; $error = null; $token = 'x'; $guessedUrl = 'https://esempio.invalid';
ob_start(); include $argv[1] . '/settings.php'; $content = ob_get_clean();
$view = 'settings'; include $argv[1] . '/layout.php';`;

(async () => {
    const html = execFileSync('php', ['-r', php, VISTE], { encoding: 'utf8' })
        .replace('<head>', `<head><base href="${BASE}/">`);

    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ viewport: { width: 1100, height: 900 } });
        await page.setContent(html, { waitUntil: 'load' });

        const foglio = await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--spazio-ampio').trim());
        check('il foglio di stile è caricato', foglio === '2rem', [`--spazio-ampio: «${foglio}» (server di sviluppo acceso?)`]);

        const frase = await page.$eval('.install-page > p:not(.install-brand)', (p) => p.textContent.replace(/\s+/g, ' ').trim());
        check('la frase in cima rimanda a Impostazioni', frase === 'Ultimo passo. Sono tutte impostazioni facoltative: Bunny Stream, la posta e Google Meet possono essere configurati anche dopo, dalla sezione Impostazioni; le altre nel file .env.', [frase]);

        const titoli = await page.$$eval('.install-page .form h2', (hh) => hh.map((h) => {
            const sopra = h.previousElementSibling;
            return {
                titolo: h.textContent.trim(),
                spazio: Math.round(h.getBoundingClientRect().top - sopra.getBoundingClientRect().bottom),
            };
        }));

        check('il passo «Impostazioni» ha tre titoli di gruppo', titoli.length === 3, [JSON.stringify(titoli)]);
        const stretti = titoli.filter((t) => t.spazio < 24);
        check('almeno 24 px sopra ogni titolo di gruppo', titoli.length > 0 && stretti.length === 0,
            stretti.map((t) => `${t.titolo}: ${t.spazio} px`));
    } finally {
        await browser.close();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
