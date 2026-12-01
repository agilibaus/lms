/**
 * La scala degli spazi (01/12, Alessandro): gli spazi fra gli elementi
 * (gap, row-gap, column-gap) usano solo le cinque variabili --spazio-*
 * (0,25, 0,5, 0,75, 1 e 1,5 rem), come le misure dei testi usano --fs-*.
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

const SCALA = { minimo: '0.25rem', piccolo: '0.5rem', medio: '0.75rem', normale: '1rem', grande: '1.5rem' };
const definite = Object.entries(SCALA).filter(([n, v]) => new RegExp('--spazio-' + n + ':\\s*' + v.replace('.', '\\.') + ';').test(css));
check('le cinque variabili della scala', definite.length === 5, Object.keys(SCALA));

const fuori = [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].flatMap(([, sel, corpo]) =>
    [...corpo.matchAll(/(?:^|;)\s*((?:row-|column-)?gap)\s*:\s*([^;]+)/g)].flatMap(([, prop, val]) => val.trim().split(/\s+/)
        .filter((v) => v !== '0' && !/^var\(--spazio-(minimo|piccolo|medio|normale|grande)\)$/.test(v))
        .map((v) => sel.replace(/\s+/g, ' ').trim().slice(0, 60) + ' { ' + prop + ': ' + v + ' }')));
check('ogni gap usa la scala (o 0)', fuori.length === 0, fuori);

console.log(`\n${ok} OK, ${fail} FAIL`);
process.exit(fail ? 1 : 0);
