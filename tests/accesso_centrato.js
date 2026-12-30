/**
 * Il modulo al centro nelle pagine pubbliche (30/12, Alessandro).
 *
 * Dalla 0558 la riga «Powered by…» si prendeva una parte dello spazio libero
 * e il modulo stava 50-70 px piu' in alto del centro. Qui si misura, nei due
 * aspetti: sul computer lo spazio sopra il modulo e quello fra il modulo e la
 * riga sono uguali; la riga resta in fondo; sul telefono, nell'affiancato, il
 * modulo sta subito sotto la presentazione.
 *
 * Cambia l'aspetto delle pagine pubbliche e alla fine lo rimette com'era.
 *
 * Esecuzione:  node tests/accesso_centrato.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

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

const php = (codice, ...argomenti) => execFileSync('php', ['-r',
    'require "vendor/autoload.php"; App\\Core\\Env::load(getcwd() . "/.env"); $pdo = App\\Core\\Database::connection(); ' + codice, ...argomenti.map(String)],
{ cwd: path.resolve(__dirname, '..'), encoding: 'utf8' }).trim();
const leggi = () => php('$s = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = \'AUTH_LAYOUT\'")->fetchColumn(); echo json_encode($s === false ? null : $s);');
const scrivi = (valore) => (valore === null
    ? php('$pdo->exec("DELETE FROM settings WHERE setting_key = \'AUTH_LAYOUT\'");')
    : php('$pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES (\'AUTH_LAYOUT\', ?)")->execute([$argv[1]]);', valore));

(async () => {
    const prima = JSON.parse(leggi());
    const browser = await chromium.launch();
    try {
        for (const aspetto of ['affiancato', 'guscio']) {
            scrivi(aspetto);
            for (const [width, height] of [[1440, 870], [1920, 950], [375, 667], [375, 1100]]) {
                const page = await browser.newPage({ viewport: { width, height } });
                for (const indirizzo of ['/login', '/register']) {
                    await page.goto(BASE + indirizzo);
                    const x = await page.evaluate(() => {
                        const modulo = document.querySelector('.auth-panel-inner, .auth-card');
                        const area = modulo.parentElement;
                        const piede = document.querySelector('.piede-piattaforma > span').getBoundingClientRect();
                        const a = area.getBoundingClientRect();
                        const m = modulo.getBoundingClientRect();
                        const s = getComputedStyle(area);
                        return {
                            sopra: Math.round(m.top - a.top - parseFloat(s.paddingTop)),
                            sotto: Math.round(document.querySelector('.piede-piattaforma').getBoundingClientRect().top - m.bottom),
                            // Quanto resta fra la riga e il fondo dell'area, tolto il suo spazio.
                            fondo: Math.round(a.bottom - parseFloat(s.paddingBottom) - piede.bottom),
                        };
                    });
                    const nome = `${aspetto}, ${indirizzo}, ${width}×${height}`;
                    if (aspetto === 'affiancato' && width < 860) {
                        check(nome + ': il modulo subito sotto la presentazione, la riga in fondo', x.sopra === 0 && Math.abs(x.fondo) <= 5, [JSON.stringify(x)]);
                    } else {
                        check(nome + ': il modulo al centro, la riga in fondo', Math.abs(x.sopra - x.sotto) <= 1 && Math.abs(x.fondo) <= 5, [JSON.stringify(x)]);
                    }
                }
                await page.close();
            }
        }
    } finally {
        scrivi(prima);
        await browser.close();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
