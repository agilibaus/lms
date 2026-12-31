/**
 * Le caselle e i pallini all'altezza del testo (31/12, Alessandro).
 *
 * In ogni modulo con `.checkbox-label` o `.quiz-tipo-scelta`, con le quattro
 * dimensioni del testo di Aspetto e con tre caratteri, che stanno nella riga
 * ad altezze diverse (il 31/12, provato con uno solo, su Windows era storto):
 * - il centro della casella sta sul centro delle maiuscole della prima riga;
 * - sul telefono la seconda riga parte sotto la prima, non sotto la casella,
 *   e niente scorre di lato;
 * - un'etichetta nascosta resta nascosta (gli interruttori non si nascondono mai).
 *
 * Il browser sposta le caselle a pixel interi, da qui la tolleranza: di piu'
 * in basso, dove l'occhio perdona, che in alto.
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
const IN_ALTO = -0.8;
const IN_BASSO = 1.6;
// Il carattere delle pagine pubbliche con le altezze di altri: conta quanto sta sopra e sotto la linea.
const carattere = (sopra, sotto) => `@font-face{font-family:Prova;font-weight:300 700;src:url(/assets/fonts/albert-sans-latin.woff2);`
    + `ascent-override:${sopra}%;descent-override:${sotto}%;line-gap-override:0%} :root{--font-sans:Prova !important}`;
const CARATTERI = { 'quello di qui': '', 'altezze di Segoe UI': carattere(107.9, 25.1), 'altezze di Arial': carattere(90.5, 21.2) };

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
    return [...document.querySelectorAll('.checkbox-label input, .quiz-tipo-scelta input, .ripeti-scelta input')].flatMap((casella) => {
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
        const tutto = document.createRange();
        tutto.setStart(nodo, prima);
        tutto.setEnd(nodo, nodo.data.trimEnd().length);
        const righe = [...new Set([...tutto.getClientRects()].map((r) => Math.round(r.left)))];
        // La linea delle lettere: il fondo di un elemento alto zero messo nella riga.
        const riga = document.createElement('span');
        const linea = document.createElement('i');
        linea.style.cssText = 'display:inline-block;width:0;height:0';
        nodo.replaceWith(riga);
        riga.append(linea, nodo);
        const base = linea.getBoundingClientRect().bottom;
        const scarto = c.top + c.height / 2 - (base - m.actualBoundingBoxAscent / 2);
        riga.replaceWith(nodo);
        return [{
            nome: nodo.data.trim().slice(0, 30),
            scarto: +scarto.toFixed(1),
            righe,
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

                    await p.evaluate(() => document.querySelector('#ripeti:not(:checked)')?.click());

                    for (const [nome, css] of Object.entries(CARATTERI)) {
                        const stile = await p.addStyleTag({ content: css || ':root{}' });
                        await p.evaluate(() => document.fonts.ready);

                        for (const px of [15, 16, 17, 18]) {
                            await p.evaluate((x) => { document.documentElement.style.fontSize = x + 'px'; }, px);
                            await p.evaluate(() => document.fonts.ready);
                            const m = await p.evaluate(misura);
                            const dove = `${nome}, ${larghezza}, ${px}px`;
                            quante = Math.max(quante, m.length);
                            storte.push(...m.filter((x) => x.scarto < IN_ALTO || x.scarto > IN_BASSO).map((x) => `${dove}: ${x.nome} ${x.scarto}`));
                            sotto.push(...m.filter((x) => x.righe.length > 1 || x.righe[0] < x.destra).map((x) => `${dove}: ${x.nome} ${x.righe}`));
                            diLato = Math.max(diLato, await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth));
                        }
                        await stile.evaluate((e) => e.remove());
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
