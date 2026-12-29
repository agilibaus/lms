/**
 * La nota piccola (`.card-meta`, 0,8 rem) solo per i dati brevi accanto a un
 * titolo; le frasi che spiegano qualcosa a 0,92 rem (30/11, Alessandro):
 *
 *   1. Configurazione corso, Benvenuto del tutor: «Tutor di: …»;
 *   2. stesso riquadro: «La foto è quella del profilo…»;
 *   3. Configurazione corso, Bacheca: «Ha N risorse pubblicate: …, poi potrai eliminarla.»;
 *   4. Gruppi: «Tocca un gruppo per i dettagli…»;
 *   5. Agenda sul telefono: «Tocca un altro giorno con i puntini…»;
 *   6. Report dello studente: «Completato il …, prima che il corso cambiasse.»
 *      (controllo sul file: servirebbe un corso cambiato dopo il completamento).
 *
 * Restano a 0,8 rem i dati: per esempio «Tutor: … · 8 membri» nei Gruppi.
 *
 * Esecuzione:  node tests/testo_piccolo.js   (server di sviluppo acceso; nel
 * database il corso 1 con un benvenuto del tutor e una categoria della
 * bacheca con risorse, e un gruppo; il test non crea niente)
 */
'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
}

/** Misura in rem dell'elemento piu' interno che comincia con quel testo, anche
 *  nascosto: «Tocca un gruppo» c'e' solo nella pagina stretta, la categoria
 *  della bacheca sta in un riquadro chiuso. */
function misura(page, inizio, selettore = 'p, span') {
    return page.evaluate(([t, sel]) => {
        const pulito = (x) => (x || '').replace(/\s+/g, ' ').trim();
        const el = [...document.querySelectorAll(sel)].reverse()
            .find((e) => pulito(e.textContent).startsWith(t));
        if (!el) return null;
        return parseFloat(getComputedStyle(el).fontSize)
            / parseFloat(getComputedStyle(document.documentElement).fontSize);
    }, [inizio, selettore]);
}

async function entra(browser, email, viewport) {
    const page = await (await browser.newContext({ viewport })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
    return page;
}

const a092 = (rem) => rem !== null && Math.abs(rem - 0.92) < 0.005;

(async () => {
    const browser = await chromium.launch();
    try {
        const admin = await entra(browser, 'admin@test.it', { width: 1280, height: 900 });

        await admin.goto(BASE + '/admin/courses/1/edit');
        for (const [nome, inizio] of [
            ['Benvenuto del tutor, «Tutor di: …»', 'Tutor di:'],
            ['Benvenuto del tutor, «La foto è quella del profilo…»', 'La foto è quella del profilo'],
        ]) {
            const rem = await misura(admin, inizio);
            check(nome + ' a 0,92 rem', a092(rem), [String(rem)]);
        }

        // Una bacheca con risorse pubblicate: nella semina, il mondo A.
        await admin.goto(BASE + '/admin/courses');
        await admin.click('a[href^="/admin/courses/"][href*="/edit"]:has-text("[prova-permessi] mondo A")').catch(() => {});
        await admin.waitForLoadState('load');
        const blocco = await misura(admin, 'Ha ', '.bacheca-cat-admin-azioni .form-hint');
        check('Bacheca, «Ha N risorse pubblicate…» a 0,92 rem', a092(blocco), [String(blocco), admin.url()]);

        await admin.goto(BASE + '/admin/groups');
        const aiuto = await misura(admin, 'Tocca un gruppo per i dettagli');
        check('Gruppi, «Tocca un gruppo per i dettagli…» a 0,92 rem', a092(aiuto), [String(aiuto)]);
        const dati = await misura(admin, 'Tutor:', '.gruppi-riga-dati');
        check('Gruppi, «Tutor: … · N membri» resta a 0,8 rem', dati !== null && Math.abs(dati - 0.8) < 0.005, [String(dati)]);

        const telefono = await entra(browser, 'admin@test.it', { width: 390, height: 844 });
        await telefono.goto(BASE + '/agenda?vista=mese');
        const giorni = await misura(telefono, 'Tocca un altro giorno');
        check('Agenda sul telefono, «Tocca un altro giorno…» a 0,92 rem', a092(giorni), [String(giorni)]);

        const report = fs.readFileSync(path.join(RADICE, 'app/Views/reports/student.php'), 'utf8');
        check('Report dello studente, «Completato il …, prima che il corso cambiasse.» con riquadro-intro',
            /<p class="riquadro-intro">\s*Completato il (?:(?!<\/p>)[\s\S])*prima che il corso cambiasse\./.test(report));
    } finally {
        await browser.close();
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
