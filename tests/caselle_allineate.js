/**
 * Le caselle e i pallini all'altezza del testo (31/12, Alessandro).
 *
 * In ogni modulo con `.checkbox-label` o `.quiz-tipo-scelta`, con le quattro
 * dimensioni del testo di Aspetto:
 * - il centro della casella sta sul centro delle maiuscole della prima riga;
 * - sul telefono la seconda riga parte sotto la prima, non sotto la casella,
 *   e niente scorre di lato;
 * - un'etichetta nascosta resta nascosta (gli interruttori non si nascondono mai).
 *
 * Il centro delle maiuscole si calcola dal carattere: gli arrotondamenti del
 * browser spostano la misura fino a un pixel, da qui la tolleranza.
 *
 * Esecuzione:  node tests/caselle_allineate.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const CORSO = execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
    + ' echo App\\Core\\Database::connection()->query("SELECT id FROM courses WHERE title LIKE \'[prova-permessi] mondo A%\' LIMIT 1")->fetchColumn();'],
{ cwd: path.join(__dirname, '..'), encoding: 'utf8' });
const PAGINE = {
    'admin@test.it': [`/admin/courses/${CORSO}/edit`, `/courses/${CORSO}/modules/create`, '/admin/users/create', '/admin/settings/pagamenti',
        '/admin/settings/aspetto', '/admin/permissions', '/live/create', '/bacheca/nuova'],
    'stud@test.it': ['/profilo'],
};
const TOLLERANZA = 1.5;

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.forEach((d) => console.log('         · ' + d));
    }
}

/** Per ogni casella visibile: lo scarto dal centro delle maiuscole e l'inizio di ogni riga del testo. */
const misura = () => {
    const tela = document.createElement('canvas').getContext('2d');
    return [...document.querySelectorAll('.checkbox-label input, .quiz-tipo-scelta input')].flatMap((casella) => {
        const c = casella.getBoundingClientRect();
        const testi = document.createTreeWalker(casella.closest('label'), NodeFilter.SHOW_TEXT);
        let nodo = testi.nextNode();
        while (nodo && !nodo.data.trim()) {
            nodo = testi.nextNode();
        }
        if (!c.width || !nodo) {
            return [];
        }
        const stile = getComputedStyle(nodo.parentElement);
        tela.font = `${stile.fontWeight} ${stile.fontSize} ${stile.fontFamily}`;
        const m = tela.measureText('H');
        const prima = nodo.data.search(/\S/);
        const lettera = document.createRange();
        lettera.setStart(nodo, prima);
        lettera.setEnd(nodo, prima + 1);
        const l = lettera.getBoundingClientRect();
        const base = l.top + l.height * m.fontBoundingBoxAscent / (m.fontBoundingBoxAscent + m.fontBoundingBoxDescent);
        const tutto = document.createRange();
        tutto.setStart(nodo, prima);
        tutto.setEnd(nodo, nodo.data.trimEnd().length);
        return [{
            nome: nodo.data.trim().slice(0, 30),
            scarto: +(c.top + c.height / 2 - (base - m.actualBoundingBoxAscent / 2)).toFixed(1),
            righe: [...new Set([...tutto.getClientRects()].map((r) => Math.round(r.left)))],
            destra: Math.round(c.right),
        }];
    });
};

(async () => {
    const browser = await chromium.launch();

    try {
        for (const [chi, pagine] of Object.entries(PAGINE)) {
            const p = await (await browser.newContext()).newPage();
            await p.goto(BASE + '/login');
            await p.fill('input[name=email]', chi);
            await p.fill('input[name=password]', PASSWORD);
            await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);

            for (const pagina of pagine) {
                const storte = [];
                const sotto = [];
                let quante = 0;
                let nascoste = true;
                let diLato = 0;

                for (const larghezza of [1280, 375]) {
                    await p.setViewportSize({ width: larghezza, height: 800 });
                    await p.goto(BASE + pagina);
                    await p.evaluate(() => document.querySelectorAll('details').forEach((d) => { d.open = true; }));

                    for (const px of [15, 16, 17, 18]) {
                        await p.evaluate((x) => { document.documentElement.style.fontSize = x + 'px'; }, px);
                        const m = await p.evaluate(misura);
                        quante = Math.max(quante, m.length);
                        storte.push(...m.filter((x) => Math.abs(x.scarto) > TOLLERANZA || (px === 16 && Math.abs(x.scarto) > 0.6))
                            .map((x) => `${larghezza}, ${px}px: ${x.nome} ${x.scarto}`));
                        sotto.push(...m.filter((x) => x.righe.length > 1 || x.righe[0] < x.destra).map((x) => `${larghezza}, ${px}px: ${x.nome} ${x.righe}`));
                        diLato = Math.max(diLato, await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth));
                    }
                    nascoste = nascoste && await p.evaluate(() => [...document.querySelectorAll('.checkbox-label:not(.ruoli-interruttore)')]
                        .every((l) => { l.hidden = true; return getComputedStyle(l).display === 'none'; }));
                }
                const nome = pagina.replace(/\d+/, 'N');
                check(`${nome}: ${quante} caselle all'altezza del testo`, quante > 0 && storte.length === 0, storte.slice(0, 6));
                check(`${nome}: le righe del testo sono incolonnate, niente di lato`, sotto.length === 0 && diLato === 0, [...sotto.slice(0, 4), 'di lato: ' + diLato]);
                check(`${nome}: nascosta resta nascosta`, nascoste);
            }
        }
    } finally {
        await browser.close();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
