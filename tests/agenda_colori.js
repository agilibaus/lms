/**
 * I colori dell'Agenda (vista «Mese») in ogni tavolozza (10/12, Alessandro,
 * variante C).
 *
 * Incontro e apertura di un modulo si distinguono solo dal colore: l'incontro
 * nel colore della tavolozza, abbastanza pieno, l'apertura nel beige chiaro.
 * Prima i due fondi avevano la stessa chiarezza (da 1,00:1 a 1,04:1) e con
 * «Terracotta» e «Ocra» erano lo stesso beige. Per ogni tavolozza controlla:
 *
 *   - i fondi di incontro e apertura differiscono almeno di 1,3:1;
 *   - il testo di ogni pillola (incontro, apertura, in bozza, modulo chiuso,
 *     su tutte e due le righe) e' almeno a 4,5:1;
 *   - il bordo dell'incontro di un modulo chiuso e' il colore principale
 *     della tavolozza e stacca dalla cella almeno di 3:1, e il suo
 *     quadratino nella legenda e' a righe come la pillola;
 *   - sul telefono il puntino dell'apertura stacca dal fondo (3:1) e dal
 *     colore principale (1,5:1), e quello dell'incontro dal fondo (3:1).
 *
 * Le pillole in bozza e del modulo chiuso si misurano su copie di una pillola
 * vera con la classe in piu': nel database possono non esserci.
 *
 * Esecuzione:  node tests/agenda_colori.js   (server di sviluppo acceso,
 * semina gia' fatta). Cambia la tavolozza e alla fine rimette quella di prima.
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const TAVOLOZZE = ['verde', 'petrolio', 'ardesia', 'indaco', 'prugna', 'bordeaux', 'terracotta', 'ocra'];

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.forEach((d) => console.log('         · ' + d));
    }
}

function php(codice, ...argomenti) {
    return execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
        + ' $pdo = App\\Core\\Database::connection();' + codice, '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' });
}

const NESSUNO = '\x00';
const leggi = (k) => php('$s = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?"); $s->execute([$argv[1]]); $v = $s->fetchColumn(); echo $v === false || $v === null ? "\\x00" : $v;', k);
function scrivi(k, v) {
    if (v === NESSUNO) {
        php('$pdo->prepare("DELETE FROM settings WHERE setting_key = ?")->execute([$argv[1]]);', k);
        return;
    }
    php('$pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([$argv[1], $argv[2]]);', k, v);
}

/** Nel browser: i contrasti di una pagina dell'Agenda. */
function misura() {
    const sonda = document.createElement('div');
    document.body.appendChild(sonda);
    // Un colore qualunque (anche color-mix) in [r, g, b] 0-255.
    const rgb = (colore) => {
        sonda.style.backgroundColor = '';
        sonda.style.backgroundColor = colore;
        const c = getComputedStyle(sonda).backgroundColor;
        const n = c.match(/[\d.]+/g).map(Number);
        return c.startsWith('color(') ? n.slice(0, 3).map((v) => v * 255) : n.slice(0, 3);
    };
    const lum = (c) => {
        const [r, g, b] = c.map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const cr = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((m, n) => n - m); return Math.round((x + 0.05) / (y + 0.05) * 100) / 100; };
    // Il fondo di una pillola: il colore, o i colori delle righe se e' a righe.
    const fondi = (el) => {
        const cs = getComputedStyle(el);
        if (cs.backgroundImage && cs.backgroundImage !== 'none') {
            return (cs.backgroundImage.match(/color\([^)]*\)|rgba?\([^)]*\)/g) || []).map(rgb);
        }
        return [rgb(cs.backgroundColor)];
    };
    const incontro = document.querySelector('.agenda-griglia .agenda-pillola.agenda-incontro:not(.agenda-bozza):not(.agenda-chiuso)');
    const apertura = document.querySelector('.agenda-griglia .agenda-pillola.agenda-apertura:not(.agenda-bozza)');
    if (!incontro || !apertura) {
        sonda.remove();
        return null;
    }
    const copia = (el, ...classi) => {
        const c = el.cloneNode(true);
        c.classList.remove('agenda-bozza', 'agenda-chiuso');
        c.classList.add(...classi);
        el.parentElement.appendChild(c);
        return c;
    };
    const pillole = {
        incontro,
        apertura,
        'incontro in bozza': copia(incontro, 'agenda-bozza'),
        'apertura in bozza': copia(apertura, 'agenda-bozza'),
        'modulo chiuso': copia(incontro, 'agenda-chiuso'),
    };
    const testo = {};
    for (const [nome, el] of Object.entries(pillole)) {
        const t = rgb(getComputedStyle(el).color);
        testo[nome] = Math.min(...fondi(el).map((f) => cr(t, f)));
    }
    const chiuso = pillole['modulo chiuso'];
    const bordo = rgb(getComputedStyle(chiuso).borderTopColor);
    let cella = chiuso.parentElement;
    while (cella && getComputedStyle(cella).backgroundColor.startsWith('rgba(0, 0, 0, 0)')) cella = cella.parentElement;
    const r = {
        tipi: cr(fondi(incontro)[0], fondi(apertura)[0]),
        testo,
        bordoChiuso: cr(bordo, cella ? rgb(getComputedStyle(cella).backgroundColor) : [255, 255, 255]),
        bordoPrincipale: bordo.map(Math.round).join(',') === rgb('var(--color-primary)').map(Math.round).join(','),
    };
    const legenda = document.querySelector('.agenda-legenda');
    if (legenda) {
        const segno = document.createElement('span');
        segno.className = 'agenda-segno agenda-incontro agenda-chiuso';
        legenda.appendChild(segno);
        r.segnoARighe = getComputedStyle(segno).backgroundImage.startsWith('repeating-linear-gradient');
        segno.remove();
    }
    Object.values(pillole).slice(2).forEach((c) => c.remove());
    sonda.remove();
    return r;
}

function punti() {
    const rgb = (c) => c.match(/[\d.]+/g).map(Number).slice(0, 3);
    const lum = (c) => {
        const [r, g, b] = c.map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const cr = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((m, n) => n - m); return Math.round((x + 0.05) / (y + 0.05) * 100) / 100; };
    const fondo = (el) => { while (el) { const c = getComputedStyle(el).backgroundColor; if (!c.startsWith('rgba(0, 0, 0, 0)')) return rgb(c); el = el.parentElement; } return [255, 255, 255]; };
    const sonda = document.createElement('div');
    sonda.style.backgroundColor = 'var(--color-primary)';
    document.body.appendChild(sonda);
    const primario = rgb(getComputedStyle(sonda).backgroundColor);
    sonda.remove();
    // Su una copia di un puntino vero, con le classi del tipo: nel mese
    // possono esserci solo puntini in bozza.
    const vero = [...document.querySelectorAll('.agenda-mini .agenda-punto')].find((d) => d.offsetParent !== null);
    const di = (tipo) => {
        if (!vero) return null;
        const d = vero.cloneNode(false);
        d.className = 'agenda-punto agenda-' + tipo;
        vero.parentElement.appendChild(d);
        const c = rgb(getComputedStyle(d).backgroundColor);
        const r = { fondo: cr(c, fondo(d.parentElement)), primario: cr(c, primario) };
        d.remove();
        return r;
    };
    return { incontro: di('incontro'), apertura: di('apertura') };
}

(async () => {
    const prima = { palette: leggi('THEME_PALETTE'), primario: leggi('THEME_PRIMARY') };
    const browser = await chromium.launch();

    try {
        const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
        const page = await ctx.newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name=email]', 'admin@test.it');
        await page.fill('input[name=password]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type=submit]')]);

        // Il primo mese, da quello corrente in poi, con un incontro e
        // un'apertura nella griglia.
        let mese = null;
        const ora = new Date();
        for (let i = -2; i <= 3 && mese === null; i++) {
            const d = new Date(ora.getFullYear(), ora.getMonth() + i, 1);
            const m = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
            await page.goto(BASE + '/agenda?vista=mese&mese=' + m);
            const ci = await page.evaluate(() => document.querySelector('.agenda-griglia .agenda-pillola.agenda-incontro') !== null
                && document.querySelector('.agenda-griglia .agenda-pillola.agenda-apertura') !== null);
            if (ci) mese = m;
        }
        check('c\'è un mese con un incontro e un\'apertura nella griglia', mese !== null);

        if (mese !== null) {
            const tel = await browser.newContext({ viewport: { width: 390, height: 844 }, storageState: await ctx.storageState() });
            const pt = await tel.newPage();

            for (const t of TAVOLOZZE) {
                scrivi('THEME_PALETTE', t);
                scrivi('THEME_PRIMARY', NESSUNO);
                console.log('\n--- ' + t);

                await page.goto(BASE + '/agenda?vista=mese&mese=' + mese);
                const m = await page.evaluate(misura);
                check(t + ': incontro e apertura differiscono almeno di 1,3:1', m.tipi >= 1.3, [m.tipi + ':1']);
                const bassi = Object.entries(m.testo).filter(([, v]) => v < 4.5).map(([k, v]) => k + ' ' + v + ':1');
                check(t + ': il testo di ogni pillola almeno a 4,5:1', bassi.length === 0, bassi);
                check(t + ': il bordo del modulo chiuso è il colore principale, e stacca dalla cella almeno di 3:1',
                    m.bordoPrincipale && m.bordoChiuso >= 3, [JSON.stringify({ principale: m.bordoPrincipale, contrasto: m.bordoChiuso })]);
                check(t + ': nella legenda il quadratino del modulo chiuso è a righe', m.segnoARighe === true, [String(m.segnoARighe)]);

                await pt.goto(BASE + '/agenda?vista=mese&mese=' + mese);
                const p = await pt.evaluate(punti);
                check(t + ': i puntini del telefono ci sono', p.incontro !== null && p.apertura !== null, [JSON.stringify(p)]);
                if (p.incontro !== null && p.apertura !== null) {
                    check(t + ': il puntino dell\'apertura stacca dal fondo (3:1) e dal colore principale (1,5:1)',
                        p.apertura.fondo >= 3 && p.apertura.primario >= 1.5, [JSON.stringify(p.apertura)]);
                    check(t + ': il puntino dell\'incontro stacca dal fondo (3:1)', p.incontro.fondo >= 3, [JSON.stringify(p.incontro)]);
                }
            }
            await tel.close();
        }
        await ctx.close();
    } finally {
        scrivi('THEME_PALETTE', prima.palette);
        scrivi('THEME_PRIMARY', prima.primario);
        await browser.close();
    }

    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail > 0 ? 1 : 0);
})().catch((e) => {
    console.error(e);
    process.exit(2);
});
