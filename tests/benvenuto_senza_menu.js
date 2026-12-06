/**
 * Il benvenuto al primo accesso senza menu, e titolo e sottotitolo
 * modificabili (06/12, Alessandro, A).
 *
 * Prima la pagina del video mostrava il menu, ma finche' non si premeva
 * «Vai ai miei corsi» ogni voce riportava al benvenuto: la pagina si
 * ricaricava e il video ripartiva. Ora:
 *
 * - al primo accesso niente menu, ne' sul computer ne' sul telefono: in
 *   alto logo e nome a sinistra, «Esci» a destra;
 * - dopo «Vai ai miei corsi» il menu c'e'; rivedendo il video dal profilo
 *   anche;
 * - in Impostazioni › Video di benvenuto «Titolo della pagina» e
 *   «Sottotitolo della pagina» hanno il predefinito scritto nel campo, in
 *   grigio chiaro; salvato com'e' non si salva, cambiato si vede nella
 *   pagina, svuotato torna il predefinito.
 *
 * Crea uno studente e il video di prova, e alla fine rimette le
 * impostazioni del video com'erano.
 *
 * Esecuzione:  node tests/benvenuto_senza_menu.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const EMAIL = 'studente@benvenuto-senza-menu.invalid';
const CHIAVI = ['WELCOME_VIDEO_PROVIDER', 'WELCOME_VIDEO_REF', 'WELCOME_TITOLO', 'WELCOME_SOTTOTITOLO'];
const TITOLO = 'Benvenuto in Pistacchio';
const SOTTOTITOLO = 'Due minuti per cominciare con il piede giusto.';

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

const leggi = () => JSON.parse(php('$s = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE \'WELCOME\\\\_%\'");'
    + ' echo json_encode($s->fetchAll(PDO::FETCH_KEY_PAIR) ?: new stdClass());'));
const scrivi = (valori) => php('$v = json_decode($argv[1], true); $pdo->exec("DELETE FROM settings WHERE setting_key LIKE \'WELCOME\\\\_%\'");'
    + ' foreach ($v as $k => $x) { $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)")->execute([$k, $x]); }',
    JSON.stringify(valori));
const togliStudente = () => php('$pdo->prepare("DELETE FROM users WHERE email = ?")->execute([$argv[1]]);', EMAIL);

async function entra(browser, email, viewport) {
    const page = await (await browser.newContext({ viewport })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    return page;
}

/** Che cosa c'e' in cima alla pagina: menu, testa senza menu, titoli. */
const guarda = (page) => page.evaluate(() => {
    const visibile = (el) => !!el && getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().width > 0;
    const testa = document.querySelector('.testa-senza-menu');
    return {
        percorso: location.pathname,
        menu: visibile(document.querySelector('.sidebar')),
        pulsanteMenu: visibile(document.querySelector('.nav-toggle-btn')),
        testa: visibile(testa),
        marchio: testa ? (testa.querySelector('.sidebar-brand')?.textContent.trim() ?? null) : null,
        esci: testa ? (testa.querySelector('form[action="/logout"] button')?.textContent.trim() ?? null) : null,
        titolo: document.querySelector('.benvenuto h1')?.textContent.trim() ?? null,
        centrato: !!document.querySelector('.benvenuto h1') && getComputedStyle(document.querySelector('.benvenuto h1')).textAlign === 'center',
        allineati: (() => {
            const t = testa?.getBoundingClientRect();
            const v = document.querySelector('.benvenuto-video')?.getBoundingClientRect();
            return !!t && !!v && Math.abs(t.left - v.left) < 2 && Math.abs(t.right - v.right) < 2;
        })(),
        sottotitolo: document.querySelector('.benvenuto .page-subtitle')?.textContent.trim() ?? null,
    };
});

(async () => {
    const prima = leggi();
    togliStudente();
    scrivi({ WELCOME_VIDEO_PROVIDER: 'bunny', WELCOME_VIDEO_REF: '12345/prova-benvenuto' });
    php('$pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, name_display)'
        + ' VALUES (?, ?, \'Prova\', \'Benvenuto\', \'studente\', 1, NOW(), \'full\')")->execute([$argv[1], password_hash($argv[2], PASSWORD_DEFAULT)]);',
        EMAIL, PASSWORD);
    const browser = await chromium.launch();

    try {
        console.log('Primo accesso');
        for (const [nome, viewport] of [['computer', { width: 1280, height: 900 }], ['telefono', { width: 390, height: 844 }]]) {
            const page = await entra(browser, EMAIL, viewport);
            const g = await guarda(page);
            check(nome + ': sul benvenuto, senza menu né pulsante del menu',
                g.percorso === '/benvenuto' && !g.menu && !g.pulsanteMenu, [JSON.stringify(g)]);
            check(nome + ': in alto il nome e «Esci», allineati al video', g.testa && g.marchio !== null && g.marchio !== '' && g.esci === 'Esci' && g.allineati, [JSON.stringify(g)]);
            check(nome + ': titolo e sottotitolo predefiniti, centrati', g.titolo === TITOLO && g.sottotitolo === SOTTOTITOLO && g.centrato, [JSON.stringify(g)]);
            await page.context().close();
        }

        console.log('Dopo «Vai ai miei corsi»');
        const page = await entra(browser, EMAIL, { width: 1280, height: 900 });
        const bottone = page.locator('form[action="/benvenuto/visto"] button');
        if (await bottone.count() === 1) {
            await Promise.all([page.waitForNavigation(), bottone.click()]);
        }
        let g = await guarda(page);
        check('si arriva ai corsi, con il menu', g.percorso === '/' && g.menu && !g.testa, [JSON.stringify(g)]);
        await page.goto(BASE + '/benvenuto');
        g = await guarda(page);
        check('rivedendo il video dal profilo il menu c\'è', g.percorso === '/benvenuto' && g.menu && !g.testa, [JSON.stringify(g)]);
        await page.context().close();

        console.log('Impostazioni › Video di benvenuto');
        const admin = await entra(browser, 'admin@test.it', { width: 1280, height: 900 });
        const campi = async () => {
            await admin.goto(BASE + '/admin/settings/benvenuto');
            return admin.evaluate(() => ['welcome-titolo', 'welcome-sottotitolo'].map((id) => {
                const c = document.getElementById(id);
                return c ? { valore: c.value, grigio: c.classList.contains('campo-predefinito'), etichetta: document.querySelector('label[for="' + id + '"]')?.textContent.trim() } : null;
            }));
        };
        let c = await campi();
        check('«Titolo della pagina» e «Sottotitolo della pagina», con il predefinito in grigio',
            c[0] !== null && c[1] !== null && c[0].etichetta === 'Titolo della pagina' && c[1].etichetta === 'Sottotitolo della pagina'
            && c[0].valore === TITOLO && c[1].valore === SOTTOTITOLO && c[0].grigio && c[1].grigio, [JSON.stringify(c)]);

        const salva = async (titolo, sottotitolo) => {
            await admin.goto(BASE + '/admin/settings/benvenuto');
            if (await admin.locator('#welcome-titolo').count() === 0) {
                return;
            }
            await admin.fill('#welcome-titolo', titolo);
            await admin.fill('#welcome-sottotitolo', sottotitolo);
            await Promise.all([admin.waitForNavigation(), admin.click('form.form button[type="submit"]')]);
        };
        await salva('Benvenuto in Core Family', SOTTOTITOLO);
        let v = leggi();
        check('salvato: il titolo nuovo sì, il sottotitolo rimasto predefinito no',
            v.WELCOME_TITOLO === 'Benvenuto in Core Family' && !v.WELCOME_SOTTOTITOLO, [JSON.stringify(v)]);
        c = await campi();
        check('il titolo cambiato non è più grigio, il sottotitolo sì', c[0] !== null && !c[0].grigio && c[1].grigio, [JSON.stringify(c)]);
        await admin.goto(BASE + '/benvenuto');
        g = await guarda(admin);
        check('nella pagina il titolo nuovo', g.titolo === 'Benvenuto in Core Family', [JSON.stringify(g)]);

        await salva('', '');
        v = leggi();
        c = await campi();
        check('svuotati, tornano i predefiniti', !v.WELCOME_TITOLO && !v.WELCOME_SOTTOTITOLO
            && c[0] !== null && c[0].valore === TITOLO && c[1].valore === SOTTOTITOLO, [JSON.stringify(v), JSON.stringify(c)]);
    } finally {
        await browser.close();
        togliStudente();
        scrivi(prima);
    }

    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail === 0 ? 0 : 1);
})();
