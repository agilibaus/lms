/**
 * I comandi in riga alti un bersaglio (01/12, Alessandro): lo schema
 * display: inline-flex; align-items: center; min-height: var(--tap-target)
 * e' scritto una volta sola, in una regola con tutti i comandi che lo usano.
 *
 * Esecuzione:  node tests/comando_bersaglio.js
 */
'use strict';

const fs = require('node:fs');
const path = require('node:path');

let ok = 0;
let fail = 0;
function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
}

const css = fs.readFileSync(path.join(__dirname, '..', 'public', 'assets', 'css', 'style.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
const conSchema = [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)]
    .filter(([, , c]) => /display:\s*inline-flex/.test(c) && /align-items:\s*center/.test(c) && /min-height:\s*var\(--tap-target\)/.test(c))
    .map(([, s]) => s.replace(/\s+/g, ' ').trim());
check('lo schema del bersaglio scritto in una regola sola', conSchema.length === 1, conSchema.map((s) => s.slice(0, 80)));
check('la regola comprende .link-btn e i comandi delle tabelle',
    conSchema.length === 1 && conSchema[0].split(', ').includes('.link-btn') && conSchema[0].split(', ').includes('.data-table td a'));

console.log(`\n${ok} OK, ${fail} FAIL`);
process.exit(fail ? 1 : 0);
