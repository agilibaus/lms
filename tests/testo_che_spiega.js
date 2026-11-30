/**
 * Il testo che spiega (30/11, Alessandro): una regola sola per l'aspetto
 * (grigio, 0,92 rem) e quattro classi che differiscono solo nei margini:
 * .page-subtitle sotto il titolo della pagina, .riquadro-intro in apertura
 * di un riquadro, .form-hint sotto un campo, .nota dentro una riga o una
 * frase. Le classi di pagina che ripetevano lo stesso aspetto non esistono
 * piu', ne' nelle viste ne' nel foglio di stile.
 *
 * Esecuzione:  node tests/testo_che_spiega.js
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

const VECCHIE = ['hint', 'sorveglianza-stato', 'gruppo-nota', 'tutor-benvenuto-sotto', 'qa-intro', 'course-card-excerpt',
    'gruppo-incontro-quando', 'settings-card-text', 'live-session-when', 'live-session-note', 'griglia-filtri-etichetta',
    'agenda-attesa', 'gruppo-ci-saranno', 'giro-conto', 'bacheca-cat'];

const viste = (d) => fs.readdirSync(d, { withFileTypes: true }).flatMap((v) => {
    const p = path.join(d, v.name);
    return v.isDirectory() ? viste(p) : (p.endsWith('.php') ? [p] : []);
});
const usi = [];
for (const f of viste(path.join(RADICE, 'app', 'Views'))) {
    const testo = fs.readFileSync(f, 'utf8');
    for (const m of testo.matchAll(/class="([^"\n]*)"/g)) {
        for (const c of m[1].split(/\s+/)) if (VECCHIE.includes(c)) usi.push(path.relative(RADICE, f) + ': ' + c);
    }
}
check('nelle viste nessuna delle classi sostituite', usi.length === 0, usi);

const css = fs.readFileSync(path.join(RADICE, 'public', 'assets', 'css', 'style.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
const nelFoglio = VECCHIE.filter((c) => new RegExp('\\.' + c + '(?![\\w-])').test(css));
check('nel foglio di stile nessuna delle classi sostituite', nelFoglio.length === 0, nelFoglio);

const comune = /\.page-subtitle,\s*\.riquadro-intro,\s*\.form-hint,\s*\.nota\s*\{([^}]*)\}/.exec(css);
check('una regola sola per l’aspetto delle quattro classi',
    !!comune && /color:\s*var\(--color-text-muted\)/.test(comune[1]) && /font-size:\s*var\(--fs-secondario\)/.test(comune[1]));

const blocchi = [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)];
const ripetono = blocchi.filter(([, sel, corpo]) => /^\.(page-subtitle|riquadro-intro|form-hint|nota)$/.test(sel.trim())
    && /(^|;)\s*(color|font-size)\s*:/.test(corpo)).map(([, sel]) => sel.trim());
check('le quattro classi non ridichiarano colore e misura da sole', ripetono.length === 0, ripetono);

const nota = /(^|\})\s*\.nota\s*\{([^}]*)\}/.exec(css);
check('.nota senza margini', !!nota && /margin:\s*0;/.test(nota[2]));

console.log(`\n${ok} OK, ${fail} FAIL`);
process.exit(fail ? 1 : 0);
