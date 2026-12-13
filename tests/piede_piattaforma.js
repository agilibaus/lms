/**
 * «Powered by Pistacchio LMS © anno» in fondo a ogni pagina (07/12,
 * Alessandro).
 *
 * - c'e' una volta sola nelle pagine interne, nelle pagine di accesso nei
 *   due aspetti (affiancato e guscio) e nella privacy;
 * - l'anno e' quello di oggi, «Pistacchio LMS» porta al repository;
 * - in fondo allo schermo quando la pagina e' corta, e alla stessa distanza
 *   dal bordo dappertutto: 1,35 rem sul computer (13/12, prima 1,75), 2 rem
 *   sul telefono;
 * - nelle pagine interne, sul computer, le lettere della riga poggiano
 *   sulla stessa linea dell'ultima riga del menu laterale (13/12): il nome,
 *   o «Esci» quando sta sotto il nome perche' il nome e' lungo;
 * - quando la pagina e' lunga sta dopo il contenuto, in fondo alla pagina;
 * - nelle pagine interne, sul computer, sta a destra, sul bordo destro del
 *   contenuto, a menu aperto e chiuso; sul telefono e nelle pagine di
 *   accesso e' centrata.
 *
 * Rimette l'aspetto delle pagine di accesso com'era.
 *
 * Esecuzione:  node tests/piede_piattaforma.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const ANNO = String(new Date().getFullYear());
const PC = { width: 1280, height: 800 };
const TEL = { width: 390, height: 844 };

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

const aspetto = () => php('echo (string) $pdo->query("SELECT setting_value FROM settings WHERE setting_key = \'AUTH_LAYOUT\'")->fetchColumn();').trim();
const scegli = (valore) => php('$pdo->prepare("DELETE FROM settings WHERE setting_key = \'AUTH_LAYOUT\'")->execute();'
    + ' if ($argv[1] !== "") { $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (\'AUTH_LAYOUT\', ?)")->execute([$argv[1]]); }', valore);

/** Dov'e' la riga, rispetto allo schermo e alla pagina. */
const misura = (page) => page.evaluate(() => {
    const righe = document.querySelectorAll('.piede-piattaforma');
    const p = righe[0];
    if (!p) {
        return { quante: 0 };
    }
    const r = p.getBoundingClientRect();
    const a = p.querySelector('a');
    const rem = parseFloat(getComputedStyle(document.documentElement).fontSize);
    return {
        quante: righe.length,
        testo: p.textContent.replace(/\s+/g, ' ').trim(),
        link: a ? a.getAttribute('href') + ' ' + a.textContent.trim() : null,
        // Dal fondo della riga al fondo del documento, in rem.
        dalFondo: (document.documentElement.scrollHeight - (r.bottom + scrollY)) / rem,
        lunga: document.documentElement.scrollHeight > innerHeight + 1,
    };
});

async function apri(browser, viewport, email, url) {
    const page = await (await browser.newContext({ viewport })).newPage();
    if (email) {
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', email);
        await page.fill('input[name="password"]', PASSWORD);
        await page.click('form.auth-form button[type="submit"]');
        await page.waitForLoadState('networkidle');
    }
    await page.goto(BASE + url);
    return page;
}

async function prova(browser, nome, viewport, email, url) {
    const page = await apri(browser, viewport, email, url);
    const m = await misura(page);
    const attesa = viewport === PC ? 1.35 : 2;
    check(nome + ': la riga c\'è una volta, con l\'anno di oggi e il collegamento',
        m.quante === 1 && m.testo === 'Powered by Pistacchio LMS © ' + ANNO
        && m.link === 'https://github.com/agilibaus/lms Pistacchio LMS', [JSON.stringify(m)]);
    check(nome + ': in fondo alla pagina, a ' + attesa + ' rem dal bordo',
        m.quante === 1 && Math.abs(m.dalFondo - attesa) < 0.1, [JSON.stringify(m)]);
    await page.context().close();
    return m;
}

(async () => {
    const prima = aspetto();
    const browser = await chromium.launch();

    try {
        console.log('Pagine interne');
        await prova(browser, 'I miei corsi, computer', PC, 'stud@test.it', '/');
        await prova(browser, 'I miei corsi, telefono', TEL, 'stud@test.it', '/');
        await prova(browser, 'Profilo, computer', PC, 'stud@test.it', '/profilo');
        // Nelle pagine interne, sul computer, a destra (07/12, Alessandro):
        // sul bordo destro del contenuto, anche sugli schermi larghi e a
        // menu chiuso.
        for (const [largo, chiuso] of [[{ width: 1920, height: 900 }, false], [{ width: 1280, height: 800 }, false], [{ width: 1920, height: 900 }, true]]) {
            const page = await apri(browser, largo, 'stud@test.it', '/');
            const c = await page.evaluate((chiuso) => {
                const casella = document.querySelector('.nav-collapse-checkbox');
                if (chiuso && casella) {
                    casella.checked = true;
                }
                const riga = document.querySelector('.piede-piattaforma span').getBoundingClientRect();
                const contenuto = document.querySelector('.contenuto-pagina').getBoundingClientRect();
                return { riga: Math.round(riga.right), contenuto: Math.round(contenuto.right) };
            }, chiuso);
            check('a ' + largo.width + ' px, menu ' + (chiuso ? 'chiuso' : 'aperto') + ': a destra, sul bordo destro del contenuto',
                c.riga === c.contenuto, [JSON.stringify(c)]);
            await page.context().close();
        }
        // La linea delle lettere della riga e quella dell'ultima riga del
        // menu (13/12, Alessandro, tablet Android in orizzontale): il nome
        // con «Esci» accanto (Admin Prova), o «Esci» sotto il nome
        // (Studente Prova, piu' lungo), a poco piu' di un pixel.
        // Pagine corte, dove la riga sta in fondo allo schermo.
        for (const [schermo, email, url] of [[PC, 'admin@test.it', '/courses'], [PC, 'stud@test.it', '/'], [{ width: 1920, height: 1080 }, 'admin@test.it', '/courses']]) {
            const page = await apri(browser, schermo, email, url);
            const linee = await page.evaluate(() => {
                const base = (el) => {
                    const s = document.createElement('span');
                    s.style.cssText = 'display:inline-block;width:0;height:0';
                    el.appendChild(s);
                    const y = s.getBoundingClientRect().top;
                    s.remove();
                    return y;
                };
                const unaRiga = document.querySelector('.sidebar-footer').classList.contains('una-riga');
                return {
                    unaRiga,
                    ultima: base(document.querySelector(unaRiga ? '.sidebar-user .user-name' : '.sidebar-footer .link-btn')),
                    riga: base(document.querySelector('.piede-piattaforma > span')),
                };
            });
            check(schermo.width + ' × ' + schermo.height + ', ' + email + ': la riga sulla stessa linea di '
                + (linee.unaRiga ? 'nome ed «Esci»' : '«Esci», sotto il nome'),
                Math.abs(linee.ultima - linee.riga) < (linee.unaRiga ? 0.5 : 1.5), [JSON.stringify(linee)]);
            await page.context().close();
        }

        // Sul telefono e nelle pagine di accesso centrata.
        const centro = async (viewport, email, url) => {
            const page = await apri(browser, viewport, email, url);
            const scarto = await page.evaluate(() => {
                const r = document.querySelector('.piede-piattaforma span').getBoundingClientRect();
                const box = document.querySelector('.piede-piattaforma').getBoundingClientRect();
                return Math.round((r.left + r.right) / 2 - (box.left + box.right) / 2);
            });
            await page.context().close();
            return scarto;
        };
        let scarto = await centro(TEL, 'stud@test.it', '/');
        check('sul telefono, nelle pagine interne, centrata', Math.abs(scarto) <= 1, [String(scarto)]);
        scarto = await centro(PC, null, '/login');
        check('nella pagina di accesso, sul computer, centrata', Math.abs(scarto) <= 1, [String(scarto)]);
        const lunga = await prova(browser, 'Aspetto (lunga), computer', PC, 'admin@test.it', '/admin/settings/aspetto');
        check('… e in una pagina lunga sta dopo il contenuto', lunga.lunga === true, [JSON.stringify(lunga)]);

        for (const [valore, nome] of [['affiancato', 'affiancato'], ['guscio', 'guscio']]) {
            scegli(valore);
            console.log('Pagine di accesso, ' + nome);
            await prova(browser, 'Accedi, computer', PC, null, '/login');
            await prova(browser, 'Accedi, telefono', TEL, null, '/login');
            await prova(browser, 'Password dimenticata, computer', PC, null, '/forgot-password');
        }

        console.log('Privacy');
        await prova(browser, 'Privacy, computer', PC, null, '/privacy');
        await prova(browser, 'Privacy, telefono', TEL, null, '/privacy');
    } finally {
        await browser.close();
        scegli(prima);
    }

    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail === 0 ? 0 : 1);
})();
