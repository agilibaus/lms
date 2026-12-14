/**
 * Il pulsante premuto aspetta (14/12, Alessandro): public/assets/js/
 * invio-in-corso.js e «Il pulsante che aspetta» in style.css.
 *
 * Le risposte del server sono trattenute (page.route) per vedere il
 * pulsante mentre aspetta. Il modulo si invia in una cornice nascosta
 * (target): la pagina resta, e la si puo' guardare (Playwright non legge
 * una pagina che sta cambiando). Dove l'invio cambierebbe dati (elimina un
 * gruppo, la privacy) la richiesta non arriva al server: risponde il test.
 *
 *   - «Salva» del Profilo (senza icona): il cerchio prima della scritta, la
 *     scritta resta, il pulsante non si stringe, «Attendi» per i lettori di
 *     schermo; un secondo clic e Invio non mandano una seconda richiesta;
 *   - «Elimina gruppo» (con icona): il cerchio al posto dell'icona, della
 *     stessa misura, la scritta non si sposta; con «Annulla» alla conferma
 *     niente cerchio e niente richiesta;
 *   - «Accedi» (pagina di accesso): aspetta, una richiesta sola; con la
 *     password vuota il browser non invia e il pulsante non aspetta;
 *   - la privacy: il pulsante premuto manda ancora il suo name e value
 *     (azione=correggi);
 *   - «Hai modifiche non salvate» con «Annulla»: «Esci» non aspetta;
 *   - i moduli con method="get" (il filtro degli utenti) non aspettano;
 *   - con meno animazioni il cerchio resta fermo.
 *
 * Esecuzione:  node tests/invio_in_corso.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.forEach((d) => console.log('         · ' + d));
    }
}

function php(codice) {
    return execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
        + ' $pdo = App\\Core\\Database::connection();' + codice], { cwd: RADICE, encoding: 'utf8' });
}

/** Un gruppo che si puo' eliminare (nessun incontro in programma). */
const gruppoEliminabile = () => php('foreach ($pdo->query("SELECT id FROM `groups` ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $g) {'
    + ' if (!$pdo->query("SELECT COUNT(*) FROM live_sessions WHERE group_id = $g AND starts_at > NOW()")->fetchColumn()) { echo $g; break; } }').trim();

/**
 * Trattiene le richieste POST verso `indirizzo`: le conta e le lascia
 * andare (o risponde con un rimando, se `finta`) solo quando si chiama
 * `lascia()`.
 */
async function trattieni(page, indirizzo, finta = false) {
    const stato = { richieste: [], attese: [] };
    await page.route((url) => url.pathname === indirizzo, async (route) => {
        if (route.request().method() !== 'POST') {
            return route.continue();
        }
        stato.richieste.push(route.request().postData() || '');
        await new Promise((r) => stato.attese.push(r));
        if (finta) {
            await route.fulfill({ status: 200, contentType: 'text/html', body: '<p>finta</p>' });
        } else {
            await route.continue();
        }
    });
    stato.lascia = async () => {
        stato.attese.forEach((r) => r());
        await page.waitForTimeout(500);
        await page.unroute((url) => url.pathname === indirizzo);
    };
    return stato;
}

/** Il modulo si invia in una cornice nascosta: la pagina resta. */
const inCornice = (page, selettore) => page.$eval(selettore, (f) => {
    if (!document.querySelector('iframe[name="prova-invio"]')) {
        const c = document.createElement('iframe');
        c.name = 'prova-invio';
        c.hidden = true;
        document.body.appendChild(c);
    }
    f.target = 'prova-invio';
});

/** Com'e' il pulsante adesso. */
const pulsante = (page, selettore) => page.$eval(selettore, (b) => {
    const r = b.getBoundingClientRect();
    const ruota = b.querySelector('.ruota-attesa');
    const icona = b.querySelector('svg');
    const testo = document.createRange();
    testo.selectNodeContents(b);
    const nodi = [...b.childNodes].filter((n) => n.nodeType === 3 && n.textContent.trim() !== '');
    const t = nodi.length ? (() => { const g = document.createRange(); g.selectNodeContents(nodi[0]); return g.getBoundingClientRect(); })() : null;
    return {
        attesa: b.classList.contains('in-attesa'),
        ariaDisabled: b.getAttribute('aria-disabled'),
        primo: b.firstElementChild === ruota && ruota !== null,
        // offsetWidth: il cerchio che gira ha un rettangolo esterno piu' grande.
        ruota: ruota ? { l: ruota.offsetWidth, a: ruota.offsetHeight, anim: getComputedStyle(ruota).animationName } : null,
        iconaVisibile: icona ? getComputedStyle(icona).display !== 'none' : null,
        icona: icona ? { l: icona.getBoundingClientRect().width, a: icona.getBoundingClientRect().height } : null,
        larghezza: r.width,
        scritta: b.textContent.trim(),
        xScritta: t ? t.left : null,
        annuncio: [...document.querySelectorAll('[role="status"].sr-only')].map((e) => e.textContent).join('|'),
    };
});

(async () => {
    const browser = await chromium.launch();

    try {
        console.log('\nAccedi');
        let page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
        await page.goto(BASE + '/login');
        await page.fill('input[name=email]', 'admin@test.it');
        await page.click('form.auth-form button[type=submit]');
        await page.waitForTimeout(300);
        let p = await pulsante(page, 'form.auth-form button[type=submit]');
        check('password vuota: il browser non invia, il pulsante non aspetta', !p.attesa && p.ruota === null, [JSON.stringify(p)]);

        await page.fill('input[name=password]', PASSWORD);
        await inCornice(page, 'form.auth-form');
        let t = await trattieni(page, '/login');
        await page.click('form.auth-form button[type=submit]', { noWaitAfter: true });
        await page.waitForTimeout(300);
        p = await pulsante(page, 'form.auth-form button[type=submit]');
        check('«Accedi» aspetta, con la scritta', p.attesa && p.primo && p.scritta === 'Accedi', [JSON.stringify(p)]);
        await page.click('form.auth-form button[type=submit]', { force: true, noWaitAfter: true });
        await page.press('input[name=password]', 'Enter', { noWaitAfter: true });
        await page.waitForTimeout(300);
        check('secondo clic e Invio: una richiesta sola', t.richieste.length === 1, ['richieste: ' + t.richieste.length]);
        await t.lascia();
        await page.goto(BASE + '/');
        check('e si entra', new URL(page.url()).pathname !== '/login', [page.url()]);

        console.log('\n«Salva» del Profilo (senza icona)');
        await page.goto(BASE + '/profilo');
        const sel = 'form[action="/profilo"] button[type=submit]';
        const prima = await pulsante(page, sel);
        await inCornice(page, 'form[action="/profilo"]');
        t = await trattieni(page, '/profilo');
        await page.click(sel, { noWaitAfter: true });
        await page.waitForTimeout(300);
        p = await pulsante(page, sel);
        check('aspetta: il cerchio prima della scritta, la scritta resta', p.attesa && p.primo && p.scritta === 'Salva', [JSON.stringify(p)]);
        check('aria-disabled e «Attendi» per i lettori di schermo', p.ariaDisabled === 'true' && p.annuncio === 'Attendi', [JSON.stringify(p)]);
        check('il pulsante non si stringe', p.larghezza >= prima.larghezza - 0.5, [prima.larghezza + ' → ' + p.larghezza]);
        check('il cerchio gira', p.ruota && p.ruota.anim === 'ruota-attesa', [JSON.stringify(p.ruota)]);
        await page.click(sel, { force: true, noWaitAfter: true });
        await page.press('#city', 'Enter', { noWaitAfter: true });
        await page.waitForTimeout(300);
        check('secondo clic e Invio: una richiesta sola', t.richieste.length === 1, ['richieste: ' + t.richieste.length]);
        await t.lascia();
        await page.goto(BASE + '/profilo');
        p = await pulsante(page, sel);
        check('a pagina nuova il pulsante e\' normale', !p.attesa && p.ruota === null, [JSON.stringify(p)]);

        console.log('\nCon meno animazioni');
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await inCornice(page, 'form[action="/profilo"]');
        t = await trattieni(page, '/profilo');
        await page.click(sel, { noWaitAfter: true });
        await page.waitForTimeout(300);
        p = await pulsante(page, sel);
        check('il cerchio resta fermo', p.attesa && p.ruota && p.ruota.anim === 'none', [JSON.stringify(p.ruota)]);
        await t.lascia();
        await page.emulateMedia({ reducedMotion: 'no-preference' });

        console.log('\n«Hai modifiche non salvate» con «Annulla»');
        await page.goto(BASE + '/profilo');
        await page.waitForLoadState('load');
        await page.fill('#city', 'Non salvata');
        page.once('dialog', (d) => d.dismiss());
        await page.click('.sidebar-footer button[type=submit]');
        await page.waitForTimeout(400);
        p = await pulsante(page, '.sidebar-footer button[type=submit]');
        check('«Esci» non aspetta, si resta', !p.attesa && new URL(page.url()).pathname === '/profilo', [JSON.stringify(p)]);
        await page.fill('#city', await page.$eval('#city', (c) => c.defaultValue));

        console.log('\n«Elimina gruppo» (con icona)');
        const g = gruppoEliminabile();
        await page.goto(BASE + '/admin/groups/' + g + '/edit');
        const selE = 'form.elimina-gruppo button[type=submit]';
        const primaE = await pulsante(page, selE);
        await inCornice(page, 'form.elimina-gruppo');
        t = await trattieni(page, '/admin/groups/' + g + '/delete', true);
        page.once('dialog', (d) => d.dismiss());
        await page.click(selE, { noWaitAfter: true });
        await page.waitForTimeout(400);
        p = await pulsante(page, selE);
        check('«Annulla» alla conferma: niente cerchio, niente richiesta', !p.attesa && t.richieste.length === 0, [JSON.stringify(p), 'richieste: ' + t.richieste.length]);
        page.once('dialog', (d) => d.accept());
        await page.click(selE, { noWaitAfter: true });
        await page.waitForTimeout(400);
        p = await pulsante(page, selE);
        check('«OK»: aspetta, il cerchio al posto dell\'icona', p.attesa && p.iconaVisibile === false && p.ruota !== null, [JSON.stringify(p)]);
        check('il cerchio ha la misura dell\'icona', p.ruota && Math.abs(p.ruota.l - primaE.icona.l) < 0.5 && Math.abs(p.ruota.a - primaE.icona.a) < 0.5,
            [JSON.stringify(p.ruota), JSON.stringify(primaE.icona)]);
        check('la scritta non si sposta', Math.abs(p.xScritta - primaE.xScritta) < 0.5, [primaE.xScritta + ' → ' + p.xScritta]);
        await t.lascia();

        console.log('\nIl name e value del pulsante premuto');
        await page.goto(BASE + '/admin/settings/privacy');
        const correggi = await page.$('button[name="azione"][value="correggi"]');
        if (correggi) {
            await page.$eval('button[name="azione"][value="correggi"]', (b) => b.form.setAttribute('data-prova', ''));
            await inCornice(page, 'form[data-prova]');
            t = await trattieni(page, '/admin/settings/privacy', true);
            page.on('dialog', (d) => d.accept());
            await correggi.click({ noWaitAfter: true });
            await page.waitForTimeout(400);
            check('arriva azione=correggi', t.richieste.length === 1 && t.richieste[0].includes('azione=correggi'), [JSON.stringify(t.richieste)]);
            await t.lascia();
        } else {
            check('c\'e\' «Salva la correzione» nella privacy', false);
        }

        console.log('\nI moduli che non salvano');
        // Il filtro degli utenti (method="get"), inviato in una cornice con
        // la risposta trattenuta un momento.
        await page.goto(BASE + '/admin/users');
        const filtro = await page.$('form.filtro-utenti[method="get"]');
        if (filtro) {
            await inCornice(page, 'form.filtro-utenti');
            await page.route((url) => url.pathname === '/admin/users', async (route) => {
                await new Promise((r) => setTimeout(r, 1000));
                await route.continue();
            });
            await page.$eval('form.filtro-utenti', (f) => f.requestSubmit(f.querySelector('button[type=submit]')));
            await page.waitForTimeout(300);
            const occupato = await page.$$('.in-attesa');
            check('il filtro degli utenti (get) non aspetta', occupato.length === 0);
            await page.waitForTimeout(900);
        } else {
            check('c\'e\' il filtro degli utenti', false);
        }
    } finally {
        await browser.close();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail === 0 ? 0 : 1);
})();
