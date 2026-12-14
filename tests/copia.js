/**
 * «Copia» (14/12, Alessandro): App\Core\Copia e public/assets/js/copia.js.
 *
 * In Impostazioni › Pagamenti (i due indirizzi per Stripe) e in Agenda ›
 * Calendario personale (l'indirizzo del calendario dello studente), sul
 * computer e sul telefono:
 *   - il comando c'e', acceso dallo script, con il nome che dice cosa copia;
 *   - sta accanto al campo, sulla stessa riga; nell'Agenda accanto
 *     all'indirizzo o sotto;
 *   - toccato, negli appunti c'e' il valore giusto, compare «Copiato», il
 *     lettore di schermo sente «Copiato»; dopo due secondi torna «Copia»;
 *   - il comando non cambia larghezza e il campo accanto non cambia misura;
 *   - senza JavaScript il comando non c'e' (nasce hidden).
 *
 * Lo studente senza indirizzo del calendario ne riceve uno per la prova,
 * che poi si toglie.
 *
 * Esecuzione:  node tests/copia.js   (server di sviluppo acceso)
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

async function entra(browser, viewport, email, js = true) {
    const ctx = await browser.newContext({ viewport, javaScriptEnabled: js });
    await ctx.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: BASE });
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type=submit]')]);
    return page;
}

/** Il comando e il suo valore, com'e' adesso. */
const stato = (page, id) => page.evaluate((id) => {
    const b = document.querySelector('[data-copia="' + id + '"]');
    const e = document.getElementById(id);
    const r = (x) => x.getBoundingClientRect();
    const visibile = (x) => x && getComputedStyle(x).visibility === 'visible' && !x.closest('[hidden]');
    const [copia, fatto] = b ? b.querySelectorAll('.copia-scritta') : [];
    return {
        visibile: b ? !b.hidden && r(b).width > 0 : false,
        nome: b ? b.getAttribute('aria-label') : null,
        valore: 'value' in e ? e.value : e.textContent.trim(),
        larghezza: b ? r(b).width : 0,
        campo: r(e).width,
        stessaRiga: b ? Math.abs((r(b).top + r(b).bottom) / 2 - (r(e).top + r(e).bottom) / 2) < 2 : false,
        sotto: b ? r(b).top >= r(e).bottom - 1 : false,
        scritta: visibile(fatto) ? 'Copiato' : (visibile(copia) ? 'Copia' : ''),
        annuncio: [...document.querySelectorAll('[role="status"].sr-only')].map((x) => x.textContent).join('|'),
    };
}, id);

async function prova(page, nome, id, cosa, posizione) {
    let s = await stato(page, id);
    check(nome + ': il comando c\'e\' e dice «Copia»', s.visibile && s.scritta === 'Copia', [JSON.stringify(s)]);
    check(nome + ': il nome per il lettore di schermo', s.nome === 'Copia ' + cosa, [String(s.nome)]);
    if (posizione === 'riga') {
        check(nome + ': accanto al campo, sulla stessa riga', s.stessaRiga, [JSON.stringify(s)]);
    } else {
        check(nome + ': accanto all\'indirizzo o sotto', s.stessaRiga || s.sotto, [JSON.stringify(s)]);
    }
    const prima = s;
    await page.evaluate(() => navigator.clipboard.writeText('vuoto'));
    await page.click('[data-copia="' + id + '"]');
    await page.waitForTimeout(300);
    s = await stato(page, id);
    const appunti = await page.evaluate(() => navigator.clipboard.readText());
    check(nome + ': negli appunti c\'e\' il valore', appunti === prima.valore && appunti !== '', [appunti, prima.valore]);
    check(nome + ': «Copiato», e il lettore di schermo lo sente', s.scritta === 'Copiato' && s.annuncio === 'Copiato', [JSON.stringify(s)]);
    check(nome + ': stessa larghezza, il campo non cambia', Math.abs(s.larghezza - prima.larghezza) < 0.5 && Math.abs(s.campo - prima.campo) < 0.5,
        [prima.larghezza + ' → ' + s.larghezza, prima.campo + ' → ' + s.campo]);
    await page.waitForTimeout(2000);
    s = await stato(page, id);
    check(nome + ': dopo due secondi torna «Copia»', s.scritta === 'Copia', [JSON.stringify(s)]);
}

(async () => {
    const browser = await chromium.launch();
    const stud = 'stud@test.it';
    const tokenPrima = php('echo (string) $pdo->query("SELECT calendar_token FROM users WHERE email = \'' + stud + '\'")->fetchColumn();').trim();

    try {
        if (tokenPrima === '') {
            php('$pdo->exec("UPDATE users SET calendar_token = \'provacopia' + 'a'.repeat(22) + '\', calendar_token_created_at = NOW() WHERE email = \'' + stud + '\'");');
        }

        for (const [nome, viewport] of [['computer', { width: 1280, height: 900 }], ['telefono', { width: 390, height: 844 }]]) {
            console.log('\nPagamenti, ' + nome);
            let page = await entra(browser, viewport, 'admin@test.it');
            await page.goto(BASE + '/admin/settings/pagamenti');
            await prova(page, 'Indirizzo degli avvisi', 'stripe-indirizzo', 'l’indirizzo degli avvisi', 'riga');
            await prova(page, 'Indirizzo dopo il pagamento', 'stripe-ritorno', 'l’indirizzo dopo il pagamento', 'riga');
            await page.context().close();

            console.log('\nAgenda, ' + nome);
            page = await entra(browser, viewport, stud);
            await page.goto(BASE + '/agenda');
            await prova(page, 'Indirizzo del calendario', 'agenda-indirizzo', 'l’indirizzo del calendario', 'accanto');
            await page.context().close();
        }

        console.log('\nSenza JavaScript');
        const page = await entra(browser, { width: 1280, height: 900 }, 'admin@test.it', false);
        await page.goto(BASE + '/admin/settings/pagamenti');
        const visibili = await page.$$eval('[data-copia]', (b) => b.filter((x) => x.getBoundingClientRect().width > 0).length);
        check('il comando non c\'e\'; il campo si',
            visibili === 0 && (await page.$$('#stripe-indirizzo')).length === 1, ['visibili: ' + visibili]);
        await page.context().close();
    } finally {
        await browser.close();
        if (tokenPrima === '') {
            php('$pdo->exec("UPDATE users SET calendar_token = NULL, calendar_token_created_at = NULL, calendar_token_used_at = NULL WHERE email = \'' + stud + '\'");');
        }
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail === 0 ? 0 : 1);
})();
