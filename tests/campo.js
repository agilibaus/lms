/**
 * I campi fuori da un modulo (01/12, Alessandro): prendono la classe .campo,
 * che sta nel blocco comune dei campi (misura del testo, riempimento,
 * bordo, altezza di 2,5 rem). Le regole dei singoli campi tengono solo la
 * loro disposizione.
 *
 * Esecuzione:  node tests/campo.js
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

const css = fs.readFileSync(path.join(RADICE, 'public', 'assets', 'css', 'style.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
const blocchi = [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].map(([, s, c]) => [s.split(',').map((x) => x.replace(/\s+/g, ' ').trim()), c]);

const comune = blocchi.find(([s, c]) => s.includes('.campo') && s.includes('.form select') && /min-height:\s*2\.5rem/.test(c));
check('.campo sta nel blocco comune dei campi', !!comune);

const PROPRI = ['.filtro-utenti select', '.tre-parole-campi input[type="text"]', '.tp-scelta select', '.bacheca-decidi select'];
const ripetono = blocchi.filter(([s, c]) => s.length === 1 && PROPRI.includes(s[0])
    && /(^|;)\s*(padding|border|border-radius|background|color|font|font-family|font-size|min-height)\s*:/.test(c)).map(([s]) => s[0]);
check('i campi fuori da un modulo non ricopiano l’aspetto', ripetono.length === 0, ripetono);

const CAMPI = [
    ['app/Views/admin/users/index.php', /<select id="filtro-<\?= \$campo \?>" name="<\?= \$campo \?>" class="campo">/],
    ['app/Views/courses/_tre_parole.php', /<input type="text" class="campo"/],
    ['app/Views/tre_parole/index.php', /<select id="tp-gruppo" name="gruppo" class="campo">[\s\S]*<select id="tp-modulo" name="modulo" class="campo">/],
    ['app/Views/bacheca/proposte.php', /-modulo" name="module_id" class="campo"[\s\S]*-categoria" name="category_id" class="campo"/],
];
const senza = CAMPI.filter(([f, re]) => !re.test(fs.readFileSync(path.join(RADICE, f), 'utf8'))).map(([f]) => f);
check('nelle viste quei campi hanno la classe .campo', senza.length === 0, senza);

console.log(`\n${ok} OK, ${fail} FAIL`);
process.exit(fail ? 1 : 0);
