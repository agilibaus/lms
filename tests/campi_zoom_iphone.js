/**
 * Lo zoom di Safari su iPhone (30/12, Alessandro): toccando un campo con il
 * testo sotto i 16 px Safari ingrandisce la pagina, e non torna indietro.
 *
 * La regola sta in `@supports (-webkit-touch-callout: none)`, che solo Safari
 * su iOS conosce. Qui si prende dal foglio servito, si applica a mano e si
 * guarda che tutti i campi arrivino a 16 px e che la pagina non diventi piu'
 * larga dello schermo; e che senza, cioe' su computer e Android, i campi
 * restino com'erano. Con tutte le «Dimensioni del testo» di Aspetto: con
 * «Compatto» (15 px) la 0676 non bastava, e la pagina di accesso si apriva
 * ingrandita di 16/15. La scelta si rimette com'era alla fine. Che lo zoom non ci sia piu' si vede solo sul telefono.
 *
 * Esecuzione:  node tests/campi_zoom_iphone.js   (server di sviluppo acceso,
 * semina dei permessi fatta)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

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

const php = (codice, ...argomenti) => execFileSync('php', ['-r',
    'require "vendor/autoload.php"; App\\Core\\Env::load(getcwd() . "/.env"); $pdo = App\\Core\\Database::connection(); $k = App\\Core\\Theme::KEY_TEXT_SIZE; ' + codice, ...argomenti.map(String)],
{ cwd: path.resolve(__dirname, '..'), encoding: 'utf8' }).trim();
const leggi = () => JSON.parse(php('$q = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?"); $q->execute([$k]); $s = $q->fetchColumn(); echo json_encode($s === false ? null : $s);'));
const scrivi = (valore) => (valore === null
    ? php('$pdo->prepare("DELETE FROM settings WHERE setting_key = ?")->execute([$k]);')
    : php('$pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES (?, ?)")->execute([$k, $argv[1]]);', valore));
const MISURE = JSON.parse(php('echo json_encode(array_map(static fn (array $m): float => (float) $m["px"], App\\Core\\Theme::MISURE_TESTO));'));

const PAGINE = {
    '': ['/login', '/register'],
    'stud@test.it': ['/profilo', '/profilo/password', '/bacheca/condividi'],
    'admin@test.it': ['/live/create', '/admin/users/create', '/admin/groups/create', '/admin/courses/create', '/admin/settings/aspetto'],
};

const misura = (page) => page.evaluate(() => [...document.querySelectorAll('input:not([type="hidden"], [type="checkbox"], [type="radio"]), select, textarea')]
    .filter((c) => c.offsetParent).map((c) => [c.id || c.name, parseFloat(getComputedStyle(c).fontSize)]));

(async () => {
    const primaScelta = leggi();
    const browser = await chromium.launch();
    try {
        for (const [misura1, px1] of Object.entries(MISURE)) {
        scrivi(misura1);
        for (const [email, pagine] of Object.entries(PAGINE)) {
            const page = await (await browser.newContext({ viewport: { width: 320, height: 700 }, isMobile: true, hasTouch: true })).newPage();
            await page.goto(BASE + '/login');
            if (email !== '') {
                await page.fill('input[name="email"]', email);
                await page.fill('input[name="password"]', PASSWORD);
                await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
            }
            for (const indirizzo of pagine) {
                await page.goto(BASE + indirizzo);
                const prima = await misura(page);
                const regole = await page.evaluate(() => {
                    const r = [...document.styleSheets].flatMap((f) => [...f.cssRules])
                        .filter((x) => x instanceof CSSSupportsRule && x.conditionText.includes('-webkit-touch-callout')).flatMap((x) => [...x.cssRules].map((y) => y.cssText));
                    const stile = document.createElement('style');
                    stile.textContent = r.join('\n');
                    document.head.append(stile);
                    return r.length;
                });
                const dopo = await misura(page);
                const piccoli = dopo.filter(([, px]) => px < 16);
                const largo = await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
                check(`«${misura1}», ${indirizzo}: su iPhone ogni campo e' almeno a 16 px, e la pagina sta nello schermo`, dopo.length > 0 && regole > 0 && piccoli.length === 0 && largo, [JSON.stringify(piccoli.slice(0, 6)), 'regole: ' + regole + ', sta nello schermo: ' + largo]);
                check(`«${misura1}», ${indirizzo}: altrove i campi restano com'erano`, prima.some(([, px]) => Math.abs(px - 0.92 * px1) < 0.01), [JSON.stringify(prima.slice(0, 6))]);
            }
        }
        }
    } finally {
        scrivi(primaScelta);
        await browser.close();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
