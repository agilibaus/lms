/**
 * Il testo piccolo (01/12, Alessandro): una regola sola per l'aspetto
 * (grigio, 0,8 rem) di .card-meta (dati accanto a un titolo), .cell-sub
 * (riga a se' sotto una principale), .nota-piccola (dentro una riga) ed
 * .etichetta-piccola (in maiuscolo); maiuscolo e spaziatura 0,04 em scritti
 * una volta sola per le etichette, le intestazioni delle tabelle e i dati
 * del certificato. Le classi che ripetevano lo stesso aspetto non esistono
 * piu'.
 *
 * Esecuzione:  node tests/nota_piccola.js
 */
'use strict';

const fs = require('node:fs');
const path = require('node:path');

const RADICE = path.join(__dirname, '..');
let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
}

const VECCHIE = ['riga-secondaria', 'material-meta', 'bacheca-colore-anteprima-etichetta'];
const viste = (d) => fs.readdirSync(d, { withFileTypes: true }).flatMap((v) => {
    const p = path.join(d, v.name);
    return v.isDirectory() ? viste(p) : (p.endsWith('.php') ? [p] : []);
});
const usi = [];
for (const f of viste(path.join(RADICE, 'app', 'Views'))) {
    for (const m of fs.readFileSync(f, 'utf8').matchAll(/class="([^"\n]*)"/g)) {
        for (const c of m[1].split(/\s+/)) if (VECCHIE.includes(c)) usi.push(path.relative(RADICE, f) + ': ' + c);
    }
}
check('nelle viste nessuna delle classi sostituite', usi.length === 0, usi);

const css = fs.readFileSync(path.join(RADICE, 'public', 'assets', 'css', 'style.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
const nelFoglio = VECCHIE.filter((c) => new RegExp('\\.' + c + '(?![\\w-])').test(css));
check('nel foglio di stile nessuna delle classi sostituite', nelFoglio.length === 0, nelFoglio);

const blocchi = [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].map(([, s, c]) => [s.replace(/\s+/g, ' ').trim(), c]);
const aspetto = blocchi.find(([s]) => s === '.card-meta, .cell-sub, .nota-piccola, .etichetta-piccola, .data-table th, .verify-details dt');
check('una regola sola per grigio e 0,8 rem', !!aspetto && /color:\s*var\(--color-text-muted\)/.test(aspetto[1]) && /font-size:\s*var\(--fs-piccolo\)/.test(aspetto[1]));
const maiuscolo = blocchi.find(([s]) => s === '.etichetta-piccola, .data-table th, .verify-details dt');
check('una regola sola per maiuscolo e spaziatura 0,04 em', !!maiuscolo && /text-transform:\s*uppercase/.test(maiuscolo[1]) && /letter-spacing:\s*0\.04em/.test(maiuscolo[1]));

const SOLE = ['.card-meta', '.cell-sub', '.nota-piccola', '.etichetta-piccola', '.persona-ruolo', '.gruppo-etichetta', '.griglia-numero', '.elenco-scaricati-quando'];
const ripetono = blocchi.filter(([s, c]) => SOLE.includes(s) && /(^|;)\s*(color|font-size|text-transform|letter-spacing)\s*:/.test(c)).map(([s]) => s);
check('nessuna classe ridichiara colore, misura, maiuscolo o spaziatura', ripetono.length === 0, ripetono);

console.log(`\n${ok} OK, ${fail} FAIL`);
process.exit(fail ? 1 : 0);
