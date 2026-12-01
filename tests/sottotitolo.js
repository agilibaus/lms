/**
 * Il sottotitolo (01/12, Alessandro): la misura dei sottotitoli e' scritta
 * una volta sola, per h3 e per la classe .sottotitolo (un h2 che ne ha la
 * misura), al posto delle regole per contesto.
 *
 * Esecuzione:  node tests/sottotitolo.js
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
const blocchi = [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].map(([, s, c]) => [s.replace(/\s+/g, ' ').trim(), c]);

const comune = blocchi.find(([s]) => s === 'h3, .sottotitolo, .card .sottotitolo');
check('una regola sola: h3 e .sottotitolo', !!comune && /font-size:\s*var\(--fs-sottotitolo\)/.test(comune[1]));

const VECCHI = ['.course-card-body h2', '.module-card-header h2', '.materials-section h2', '.video-actions h2', '.agenda-calendario h2'];
const restano = blocchi.filter(([s, c]) => s.split(', ').some((x) => VECCHI.includes(x)) && /font-size/.test(c)).map(([s]) => s);
check('nessuna regola per contesto con la misura del sottotitolo', restano.length === 0, restano);

const VISTE = [['app/Views/courses/index.php', 1], ['app/Views/courses/show.php', 1], ['app/Views/lessons/form.php', 2],
    ['app/Views/lessons/show.php', 1], ['app/Views/agenda/index.php', 1]];
const mancano = VISTE.filter(([f, n]) => (fs.readFileSync(path.join(RADICE, f), 'utf8').match(/<h2 class="sottotitolo">/g) || []).length < n).map(([f]) => f);
check('nelle viste quei titoli hanno la classe .sottotitolo', mancano.length === 0, mancano);

console.log(`\n${ok} OK, ${fail} FAIL`);
process.exit(fail ? 1 : 0);
