/**
 * Il gruppo di caselle in un modulo (11/12, Alessandro): «Tutor che affianca
 * (solo per gli assistenti)» nella scheda di un assistente si dispone come le
 * altre etichette della pagina, e le caselle stanno a 12 px l'una dall'altra
 * (--spazio-medio), anche le tre scelte di «Come ti vedono gli altri
 * studenti» nel profilo dello studente.
 *
 * Nella scheda di un assistente, al computer e al telefono:
 * - dal campo «Ruolo» al titolo del gruppo 16 px, come da un campo alla
 *   etichetta che segue;
 * - dal titolo alla prima casella 4 px, come da un'etichetta al suo campo;
 * - fra una casella e l'altra 12 px;
 * - dall'ultima casella alla frase 8 px, dalla frase a «Registrato il» 16 px;
 * - il titolo ha la misura e il peso delle altre etichette (500).
 * Nel profilo dello studente: fra le scelte 12 px; dal titolo del riquadro
 * alla prima scelta 16 px e dall'ultima alla frase 8 px, come prima.
 *
 * Crea due tutor di prova (servono almeno tre caselle) e li toglie alla fine.
 *
 * Esecuzione:  node tests/caselle_gruppo.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const TUTOR = ['caselle-tutor-a@esempio.invalid', 'caselle-tutor-b@esempio.invalid'];
const LARGHEZZE = [1280, 375];

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.forEach((d) => console.log('         · ' + d));
    }
}

const php = (codice, ...argomenti) => execFileSync('php', ['-r',
    'require "vendor/autoload.php"; require "config/config.php"; $db = App\\Core\\Database::connection();' + codice,
    '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' });

const togli = () => php('$db->prepare("DELETE FROM users WHERE email IN (?, ?)")->execute([$argv[1], $argv[2]]);', ...TUTOR);
const crea = () => php('foreach ([$argv[1], $argv[2]] as $e) { $db->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at) VALUES (?, ?, \'Caselle\', \'Tutor\', \'tutor\', 1, NOW(), NOW())")->execute([$e, password_hash($argv[3], PASSWORD_DEFAULT)]); }', ...TUTOR, PASSWORD);
const idDi = (email) => Number(php('$s = $db->prepare("SELECT id FROM users WHERE email = ?"); $s->execute([$argv[1]]); echo (int) $s->fetchColumn();', email));

// Le distanze si arrotondano al decimo: i bordi possono cadere a mezzo pixel.
const px = (n) => Math.round(n * 10) / 10;

async function entra(browser, email, larghezza) {
    const page = await (await browser.newContext({ viewport: { width: larghezza, height: 900 } })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
    return page;
}

(async () => {
    togli();
    crea();
    const assistente = idDi('assist@test.it');
    const browser = await chromium.launch();

    try {
        for (const larghezza of LARGHEZZE) {
            console.log(`Scheda di un assistente, ${larghezza} px`);
            const admin = await entra(browser, 'admin@test.it', larghezza);
            await admin.goto(BASE + '/admin/users/' + assistente + '/edit');
            const m = await admin.evaluate(() => {
                const R = (e) => e.getBoundingClientRect();
                const q = (s) => document.querySelector(s);
                const fs = q('[data-tutor-field] fieldset.checkbox-group');
                if (fs === null) {
                    return null;
                }
                const titolo = fs.querySelector('legend');
                const caselle = [...fs.querySelectorAll('.checkbox-label')];
                const frase = fs.querySelector('.form-hint');
                const stile = (e) => { const c = getComputedStyle(e); return c.fontSize + ' ' + c.fontWeight; };
                return {
                    ruoloTitolo: R(titolo).top - R(q('#role')).bottom,
                    titoloCasella: R(caselle[0]).top - R(titolo).bottom,
                    fraCaselle: caselle.slice(1).map((c, i) => R(c).top - R(caselle[i]).bottom),
                    casellaFrase: R(frase).top - R(caselle[caselle.length - 1]).bottom,
                    fraseRegistrato: R(q('label[for="registrato_il"]')).top - R(frase).bottom,
                    campoEtichetta: R(q('label[for="last_name"]')).top - R(q('#first_name')).bottom,
                    etichettaCampo: R(q('#first_name')).top - R(q('label[for="first_name"]')).bottom,
                    stileTitolo: stile(titolo),
                    stileEtichetta: stile(q('label[for="role"]')),
                };
            });
            if (m === null) {
                check('la scheda ha il gruppo «Tutor che affianca»', false);
                continue;
            }
            check(`dal campo «Ruolo» al titolo ${px(m.ruoloTitolo)} px, come da un campo all'etichetta che segue (${px(m.campoEtichetta)})`,
                px(m.ruoloTitolo) === 16 && px(m.ruoloTitolo) === px(m.campoEtichetta));
            check(`dal titolo alla prima casella ${px(m.titoloCasella)} px, come da un'etichetta al suo campo (${px(m.etichettaCampo)})`,
                px(m.titoloCasella) === 4 && px(m.titoloCasella) === px(m.etichettaCampo));
            check(`almeno tre caselle (${m.fraCaselle.length + 1})`, m.fraCaselle.length >= 2);
            check('fra una casella e l\'altra 12 px', m.fraCaselle.length > 0 && m.fraCaselle.every((d) => px(d) === 12),
                [m.fraCaselle.map(px).join(', ')]);
            check(`dall'ultima casella alla frase ${px(m.casellaFrase)} px (8)`, px(m.casellaFrase) === 8);
            check(`dalla frase a «Registrato il» ${px(m.fraseRegistrato)} px, come da un campo all'etichetta che segue`,
                px(m.fraseRegistrato) === px(m.campoEtichetta));
            check(`il titolo con la misura e il peso delle etichette (${m.stileTitolo})`,
                m.stileTitolo === m.stileEtichetta && m.stileTitolo.endsWith(' 500'), [m.stileEtichetta]);
            await admin.context().close();

            console.log(`Profilo dello studente, ${larghezza} px`);
            const stud = await entra(browser, 'stud@test.it', larghezza);
            await stud.goto(BASE + '/profilo');
            const p = await stud.evaluate(() => {
                const fs = document.querySelector('fieldset.scelta-nome');
                if (fs === null) {
                    return null;
                }
                const R = (e) => e.getBoundingClientRect();
                const scelte = [...fs.querySelectorAll('.checkbox-label')];
                return {
                    titoloScelta: R(scelte[0]).top - R(fs.closest('section').querySelector('h2')).bottom,
                    fraScelte: scelte.slice(1).map((s, i) => R(s).top - R(scelte[i]).bottom),
                    sceltaFrase: R(fs.nextElementSibling).top - R(scelte[scelte.length - 1]).bottom,
                };
            });
            if (p === null) {
                check('il profilo ha «Come ti vedono gli altri studenti»', false);
                continue;
            }
            check('fra una scelta e l\'altra 12 px', p.fraScelte.length === 2 && p.fraScelte.every((d) => px(d) === 12),
                [p.fraScelte.map(px).join(', ')]);
            check(`dal titolo del riquadro alla prima scelta ${px(p.titoloScelta)} px (16, come prima)`, px(p.titoloScelta) === 16);
            check(`dall'ultima scelta alla frase ${px(p.sceltaFrase)} px (8, come prima)`, px(p.sceltaFrase) === 8);
            await stud.context().close();
        }
    } finally {
        await browser.close();
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail === 0 ? 0 : 1);
})();
