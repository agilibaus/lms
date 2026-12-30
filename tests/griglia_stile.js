/**
 * La «Griglia del corso» ha lo stile delle altre tabelle (30/12, Alessandro:
 * «coerenza visiva»). Dal 20/10 aveva regole tutte sue: intestazioni di tre
 * aspetti, righe verticali, fondo grigio, percentuali in grassetto.
 *
 * Si confronta con «Studenti fermi», con ogni dimensione del testo di
 * Aspetto; la scelta si rimette com'era alla fine.
 *   - ogni intestazione: carattere, misura, peso, maiuscole, colore;
 *   - ogni cella: misura, peso normale, nessuna riga verticale ne' fondo;
 *   - «Gruppo» piu' larga di «Progresso», e «Progresso» sopra le sue cifre;
 *   - sul telefono, scorrendo, «Modulo completato» non copre i conteggi;
 *   - in «Utenti» i tutor di un assistente stanno uno per riga.
 *
 * Esecuzione:  node tests/griglia_stile.js   (server di sviluppo acceso,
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
const scrivi = (v) => (v === null
    ? php('$pdo->prepare("DELETE FROM settings WHERE setting_key = ?")->execute([$k]);')
    : php('$pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES (?, ?)")->execute([$k, $argv[1]]);', v));

const stili = (page) => page.evaluate(() => {
    const s = (e, voci) => { const c = getComputedStyle(e); return voci.map((v) => c[v]).join(' | '); };
    const unici = (a) => [...new Set(a)];
    const t = document.querySelector('table.griglia, .data-table');
    return {
        // Anche cio' che sta dentro l'intestazione: era li' il terzo aspetto.
        testa: unici([...t.querySelectorAll('thead th, thead th *')].filter((e) => !e.closest('.sr-only, .ordina-freccia'))
            .map((e) => s(e, ['fontFamily', 'fontSize', 'fontWeight', 'textTransform', 'letterSpacing', 'color']))),
        celle: unici([...t.querySelectorAll('tbody tr > *')].map((e) => s(e, ['fontFamily', 'fontSize', 'fontWeight', 'textTransform', 'paddingTop', 'paddingLeft', 'borderLeftWidth']))),
        fondo: unici([...t.querySelectorAll('tfoot td')].map((e) => s(e, ['backgroundColor', 'fontWeight', 'borderLeftWidth']))),
    };
});

(async () => {
    const prima = leggi();
    const browser = await chromium.launch();
    try {
        const page = await (await browser.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
        await page.goto(BASE + '/reports/elenco/courses');
        const griglie = await page.evaluate(() => [...document.querySelectorAll('a[href*="/griglia"]')].map((a) => a.getAttribute('href')));
        let griglia = null;
        for (const g of griglie) {
            await page.goto(BASE + g);
            if (await page.$$eval('.griglia tbody tr', (r) => r.length > 1).catch(() => false)) {
                griglia = g;
                break;
            }
        }
        for (const misura of JSON.parse(php('echo json_encode(array_keys(App\\Core\\Theme::MISURE_TESTO));'))) {
            scrivi(misura);
            await page.goto(BASE + '/reports/fermi');
            const altra = await stili(page);
            for (const [nome, coda] of [['tutti i moduli', ''], ['un modulo', '&modulo=1']]) {
                await page.goto(BASE + griglia + coda);
                const x = await stili(page);
                check(`«${misura}», ${nome}: le intestazioni sono quelle delle altre tabelle`, JSON.stringify(x.testa) === JSON.stringify(altra.testa), [JSON.stringify(altra.testa), ...x.testa]);
                check(`«${misura}», ${nome}: e anche le celle`, JSON.stringify(x.celle) === JSON.stringify(altra.celle), [JSON.stringify(altra.celle), ...x.celle]);
                check(`«${misura}», ${nome}: l'ultima riga senza fondo ne' grassetto`, JSON.stringify(x.fondo) === '["rgba(0, 0, 0, 0) | 400 | 0px"]', x.fondo);
                const c = await page.evaluate(() => {
                    const fine = (n) => { const r = document.createRange(); r.selectNodeContents(n); return r.getBoundingClientRect().right; };
                    const th = document.querySelector('.griglia thead th:last-child');
                    return { gruppo: document.querySelector('.griglia tbody .griglia-testo').offsetWidth, progresso: th.offsetWidth, nome: th.innerText.trim(),
                        scarto: Math.abs(fine(th.querySelector('.ordina-nome') || th) - fine(document.querySelector('.griglia tbody tr td:last-child').firstChild)) };
                });
                check(`«${misura}», ${nome}: «Gruppo» piu' larga di «Progresso», che finisce sopra le cifre`, c.gruppo > c.progresso && /^progresso/i.test(c.nome) && c.scarto < 8, [JSON.stringify(c)]);
            }
        }
        // Sul telefono, scorrendo: la parte ferma dell'ultima riga e' larga
        // quanto i nomi, e nessun conteggio resta coperto a colonna visibile.
        await page.setViewportSize({ width: 375, height: 800 });
        for (const coda of ['', '&modulo=1']) {
            await page.goto(BASE + griglia + coda);
            const x = await page.evaluate(() => {
                const s = document.querySelector('.griglia-scorre');
                s.scrollLeft = 90;
                const r = (q) => document.querySelector(q).getBoundingClientRect();
                return { scorre: s.scrollLeft, nome: r('.griglia tbody .griglia-nome').width, piede: r('.griglia tfoot .griglia-nome').width,
                    celle: [document.querySelectorAll('.griglia tfoot tr > *').length, document.querySelectorAll('.griglia thead tr:last-child > *').length] };
            });
            check(`sul telefono${coda === '' ? '' : ', un modulo'}: l'ultima riga non copre i conteggi`, x.scorre > 0 && x.nome === x.piede && x.celle[0] === x.celle[1], [JSON.stringify(x)]);
        }
        await page.goto(BASE + '/admin/users');
        const tutor = await page.$$eval('td[data-label="Tutor"]', (c) => c.filter((x) => x.innerText.includes(', ')).length);
        check('in «Utenti» nessun elenco di tutor separato da virgole', tutor === 0, [tutor]);
    } finally {
        scrivi(prima);
        await browser.close();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
