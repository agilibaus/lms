/**
 * Le date sbagliate di una sessione live (15/12, Alessandro: una fine nel
 * 2206 lasciava la sessione «In corso» per 180 anni), per Amministratore e
 * Tutor:
 *   - nel browser: un inizio oltre due anni o una durata oltre le 24 ore,
 *     errore subito sotto il campo, l'invio si ferma e quanto scritto resta;
 *     un incontro che finisce dopo mezzanotte passa;
 *   - nel server, senza lo script: la stessa frase, e niente salvato;
 *   - nell'elenco, la fine in un altro giorno mostra la sua data.
 *
 * Le sessioni di prova si tolgono alla fine.
 *
 * Esecuzione:  node tests/sessione_date.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const TITOLO = '[sessione-date]';
const LONTANO = 'L’inizio è oltre due anni da oggi: controlla la data di inizio.';
const LUNGA = 'La sessione dura più di 24 ore: controlla la data di fine.';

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

const togli = () => php('$pdo->prepare("DELETE FROM live_sessions WHERE title = ?")->execute([$argv[1]]);', TITOLO);
const quante = () => Number(php('$q = $pdo->prepare("SELECT COUNT(*) FROM live_sessions WHERE title = ?");'
    + ' $q->execute([$argv[1]]); echo $q->fetchColumn();', TITOLO));

// 'YYYY-MM-DDTHH:MM' fra n giorni, all'ora data.
function giorno(n, ora) {
    const d = new Date();
    d.setDate(d.getDate() + n);
    const p = (x) => String(x).padStart(2, '0');
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + ora;
}

async function entra(browser, email) {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type=submit]')]);
    return page;
}

const errori = (page) => page.evaluate(() => ({
    inizio: (document.getElementById('starts_at-errore') || {}).textContent || '',
    fine: (document.getElementById('ends_at-errore') || {}).textContent || '',
    sottoFine: document.getElementById('ends_at').nextElementSibling?.id === 'ends_at-errore',
    sottoInizio: document.getElementById('starts_at').nextElementSibling?.id === 'starts_at-errore',
    titolo: document.getElementById('title').value,
}));

(async () => {
    togli();
    const browser = await chromium.launch();

    try {
        for (const email of ['admin@test.it', 'tutor1@test.it']) {
            console.log('\n' + email);
            const page = await entra(browser, email);
            await page.goto(BASE + '/live/create');
            await page.fill('#title', TITOLO);

            // La fine con l'anno sbagliato, come il 14/12.
            await page.fill('#starts_at', giorno(3, '15:12'));
            await page.fill('#ends_at', giorno(3, '15:45').replace(/^\d{4}/, (a) => String(Number(a) + 180)));
            await page.dispatchEvent('#ends_at', 'change');
            let e = await errori(page);
            check('fine fra 180 anni: l\'errore subito sotto «Fine»', e.fine === LUNGA && e.sottoFine && e.inizio === '', [JSON.stringify(e)]);

            await page.click('form.form button[type=submit]');
            await page.waitForTimeout(300);
            e = await errori(page);
            check('l\'invio si ferma, e quanto scritto resta', page.url().endsWith('/live/create') && e.titolo === TITOLO
                && e.fine === LUNGA && quante() === 0, [page.url(), JSON.stringify(e)]);

            // Dopo mezzanotte va bene.
            await page.fill('#starts_at', giorno(3, '22:00'));
            await page.fill('#ends_at', giorno(4, '00:30'));
            await page.dispatchEvent('#ends_at', 'change');
            e = await errori(page);
            check('fino a dopo mezzanotte: nessun errore', e.fine === '' && e.inizio === '', [JSON.stringify(e)]);

            // L'inizio con l'anno sbagliato.
            await page.fill('#starts_at', giorno(3, '18:00').replace(/^\d{4}/, (a) => String(Number(a) + 3)));
            await page.fill('#ends_at', giorno(3, '19:00').replace(/^\d{4}/, (a) => String(Number(a) + 3)));
            await page.dispatchEvent('#starts_at', 'change');
            e = await errori(page);
            check('inizio fra tre anni: l\'errore subito sotto «Inizio»', e.inizio === LONTANO && e.sottoInizio && e.fine === '', [JSON.stringify(e)]);

            // Il server, senza lo script: il modulo copiato non ha i suoi ascoltatori.
            for (const [nome, inizio, fine, frase] of [
                ['fine fra 180 anni', giorno(3, '15:12'), giorno(3, '15:45').replace(/^\d{4}/, (a) => String(Number(a) + 180)), LUNGA],
                ['inizio fra tre anni', giorno(3, '18:00').replace(/^\d{4}/, (a) => String(Number(a) + 3)),
                    giorno(3, '19:00').replace(/^\d{4}/, (a) => String(Number(a) + 3)), LONTANO],
            ]) {
                await page.goto(BASE + '/live/create');
                await page.evaluate(([titolo, inizio, fine]) => {
                    const f = document.querySelector('form.form');
                    const copia = f.cloneNode(true);
                    f.replaceWith(copia);
                    copia.querySelector('#title').value = titolo;
                    copia.querySelector('#starts_at').value = inizio;
                    copia.querySelector('#ends_at').value = fine;
                }, [TITOLO, inizio, fine]);
                await Promise.all([page.waitForNavigation(), page.evaluate(() => HTMLFormElement.prototype.submit.call(document.querySelector('form.form')))]);
                const avviso = (await page.textContent('.alert-error').catch(() => '')) || '';
                check('server, ' + nome + ': rifiutata con la stessa frase', avviso.includes(frase) && quante() === 0, [avviso.trim(), String(quante())]);
            }
            await page.context().close();
        }

        // L'elenco: una sessione che finisce il giorno dopo.
        php(`$admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
            $g = (int) $pdo->query("SELECT id FROM groups ORDER BY id LIMIT 1")->fetchColumn();
            $pdo->prepare("INSERT INTO live_sessions (group_id, title, starts_at, ends_at, created_by)
                           VALUES (?, ?, DATE(NOW() + INTERVAL 3 DAY) + INTERVAL 22 HOUR, DATE(NOW() + INTERVAL 4 DAY) + INTERVAL 30 MINUTE, ?)")
                ->execute([$g, $argv[1], $admin]);`, TITOLO);
        const atteso = 'fine il ' + giorno(4, '00:00').slice(0, 10).split('-').reverse().join('/');
        for (const [schermo, viewport] of [['computer', { width: 1280, height: 800 }], ['telefono', { width: 390, height: 844 }]]) {
            const ctx = await browser.newContext({ viewport });
            const page = await ctx.newPage();
            await page.goto(BASE + '/login');
            await page.fill('input[name=email]', 'admin@test.it');
            await page.fill('input[name=password]', PASSWORD);
            await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type=submit]')]);
            await page.goto(BASE + '/live');
            const righe = await page.evaluate((titolo) => [...document.querySelectorAll('tr')]
                .filter((r) => r.textContent.includes(titolo) && r.getClientRects().length > 0)
                .map((r) => r.querySelector('.live-quando').innerText.replace(/\s+/g, ' ').trim()), TITOLO);
            check(schermo + ': l\'elenco mostra la data della fine', righe.length === 1 && righe[0].endsWith('22:00–00:30 ' + atteso), [JSON.stringify(righe)]);
            await ctx.close();
        }
    } finally {
        await browser.close();
        togli();
    }

    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); togli(); process.exit(1); });
