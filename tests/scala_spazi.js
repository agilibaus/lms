/**
 * La scala degli spazi (01/12, Alessandro): gap, margini e riempimenti
 * usano solo le sette variabili --spazio-* (0,25, 0,5, 0,75, 1, 1,25, 1,5 e
 * 2 rem), come le misure dei testi usano --fs-*. Fuori scala solo i
 * ritocchi sotto i 4 px, le misure oltre i 2 rem, auto, i calcoli, gli em, i
 * negativi e il riempimento dell'area principale (1,75 rem sul computer,
 * 1,1 rem ai lati sul telefono: misura di impaginazione).
 *
 * Esecuzione:  node tests/scala_spazi.js
 */
'use strict';

const fs = require('node:fs');
const path = require('node:path');

let ok = 0;
let fail = 0;
function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 10).forEach((d) => console.log('         · ' + d));
}

const css = fs.readFileSync(path.join(__dirname, '..', 'public', 'assets', 'css', 'style.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');

const SCALA = { minimo: '0.25rem', piccolo: '0.5rem', medio: '0.75rem', normale: '1rem', largo: '1.25rem', grande: '1.5rem', ampio: '2rem' };
const definite = Object.entries(SCALA).filter(([n, v]) => new RegExp('--spazio-' + n + ':\\s*' + v.replace('.', '\\.') + ';').test(css));
check('le sette variabili della scala', definite.length === 7, Object.keys(SCALA));

const fuori = [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].flatMap(([, sel, corpo]) =>
    [...corpo.matchAll(/(?:^|;)\s*((?:row-|column-)?gap)\s*:\s*([^;]+)/g)].flatMap(([, prop, val]) => val.trim().split(/\s+/)
        .filter((v) => v !== '0' && !/^var\(--spazio-(minimo|piccolo|medio|normale|largo|grande|ampio)\)$/.test(v))
        .map((v) => sel.replace(/\s+/g, ' ').trim().slice(0, 60) + ' { ' + prop + ': ' + v + ' }')));
check('ogni gap usa la scala (o 0)', fuori.length === 0, fuori);

// Margini e riempimenti: fuori scala solo quello che la scala esclude.
const rem = (v) => (/^[\d.]+rem$/.test(v) ? parseFloat(v) : /^[\d.]+px$/.test(v) ? parseFloat(v) / 16 : NaN);
const liberi = [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].flatMap(([, sel, corpo]) =>
    [...corpo.matchAll(/(?:^|;)\s*((?:margin|padding)(?:-[a-z-]+)?)\s*:\s*([^;]+)/g)].flatMap(([, prop, val]) => val.trim().split(/\s+/)
        .filter((v) => { const x = rem(v); return !Number.isNaN(x) && x >= 0.25 && x <= 2.25; })
        .filter((v) => !(sel.trim() === '.main-content' && prop === 'padding' && ['1.75rem', '1.1rem'].includes(v)))
        .map((v) => sel.replace(/\s+/g, ' ').trim().slice(0, 60) + ' { ' + prop + ': ' + v + ' }')));
check('margini e riempimenti fra 4 px e 2 rem usano la scala', liberi.length === 0, liberi);

console.log(`\n${ok} OK, ${fail} FAIL`);
process.exit(fail ? 1 : 0);
