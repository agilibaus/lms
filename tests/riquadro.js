/**
 * Il riquadro (01/12, Alessandro): fondo bianco, bordo, angoli e
 * riempimento scritti una volta sola, per .card (che stacca anche dal
 * successivo) e .riquadro (che non stacca); due varianti, .riquadro-stretto
 * e .riquadro-filo (filo verde di 4 px a sinistra). Le righe ripiegate
 * (benvenuto del tutor e obiettivo ridotti) sono una classe sola,
 * .riga-ridotta. I riquadri che
 * ripetevano queste dichiarazioni usano le classi comuni.
 *
 * Esecuzione:  node tests/riquadro.js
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
const trova = (sel) => blocchi.find(([s]) => s === sel);

const comune = trova('.card, .riquadro');
check('una regola sola per fondo, bordo, angoli e riempimento', !!comune
    && /background:\s*var\(--color-surface\)/.test(comune[1]) && /border:\s*1px solid var\(--color-border\)/.test(comune[1])
    && /border-radius:\s*var\(--radius-md\)/.test(comune[1]) && /padding:\s*var\(--spazio-normale\) var\(--spazio-largo\)/.test(comune[1]));
check('.riquadro-stretto: 0,75/1 rem', /padding:\s*var\(--spazio-medio\) var\(--spazio-normale\)/.test((trova('.riquadro-stretto') || ['', ''])[1]));
check('.riquadro-filo: 4 px nel colore principale', /border-left:\s*4px solid var\(--color-primary\)/.test((trova('.riquadro-filo') || ['', ''])[1]));

const RIQUADRI = ['.caratteri-campo', '.settings-card', '.module-card', '.live-sessions-box', '.riepilogo-fruizione > div', '.nota-metodo',
    '.report-taglio', '.tre-parole', '.presentazione', '.tutor-benvenuto', '.obiettivo-corso'];
const ripetono = blocchi.filter(([s, c]) => RIQUADRI.includes(s) && /(^|;)\s*(background|border|border-radius|padding|border-left)\s*:/.test(c)).map(([s]) => s);
check('i riquadri non ridichiarano fondo, bordo, angoli e riempimento', ripetono.length === 0, ripetono);

const viste = (d) => fs.readdirSync(d, { withFileTypes: true }).flatMap((v) => {
    const p = path.join(d, v.name);
    return v.isDirectory() ? viste(p) : (p.endsWith('.php') ? [p] : []);
});
const senza = [];
for (const f of viste(path.join(RADICE, 'app', 'Views'))) {
    for (const m of fs.readFileSync(f, 'utf8').matchAll(/class="([^"\n]*)"/g)) {
        const c = m[1].split(/\s+/);
        if (RIQUADRI.some((r) => /^\.[\w-]+$/.test(r) && c.includes(r.slice(1))) && !c.includes('riquadro')) senza.push(path.relative(RADICE, f) + ': ' + m[1]);
    }
}
check('nelle viste quei riquadri hanno la classe .riquadro', senza.length === 0, senza);

// Le righe ripiegate (01/12): una classe sola per il benvenuto del tutor e
// l'obiettivo del corso ridotti.
const ridotta = trova('.riga-ridotta > summary');
check('le righe ripiegate: una regola sola, .riga-ridotta', !!ridotta && /display:\s*flex/.test(ridotta[1])
    && !blocchi.some(([s]) => ['.tutor-benvenuto-ridotto > summary', '.obiettivo-ridotto > summary'].includes(s) || /ridotto-nome/.test(s)));

const vuote = blocchi.filter(([, c]) => !c.trim()).map(([s]) => s);
check('nessuna regola vuota nel foglio', vuote.length === 0, vuote);

console.log(`\n${ok} OK, ${fail} FAIL`);
process.exit(fail ? 1 : 0);
