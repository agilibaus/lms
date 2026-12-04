/**
 * Lo stato degli account in Utenti (04/12, Alessandro): tre stati, con i
 * tre colori fissi delle etichette, e la legenda sotto la tabella.
 *
 * - «Attivo» (verde): puo' entrare con la sua password;
 * - «In attesa» (grigio): gli manca ancora un passo per entrare. Indirizzo
 *   non confermato, password ricevuta per email da cambiare, o invito in
 *   coda. Prima un utente appena creato dall'Amministratore era «Attivo»;
 * - «Disattivato» (rosso): non puo' entrare.
 *
 * La prova crea cinque utenti, uno per caso, e controlla:
 *   - l'etichetta di ciascuno nell'elenco, testo e colore;
 *   - la legenda: tre voci nell'ordine, le frasi decise, dentro il riquadro
 *     della tabella, sotto la tabella e allineata a sinistra con lei, al
 *     computer e sul telefono;
 *   - l'ordinamento per «Stato»: attivo, in attesa, disattivato, e al
 *     contrario con l'altro verso;
 *   - lo stato nel file CSV scaricato.
 * Alla fine li toglie.
 *
 * Esecuzione:  node tests/utenti_stato.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const DOMINIO = '@stato-utenti.invalid';

const VERDE = 'badge badge-success';
const GRIGIA = 'badge';
const ROSSA = 'badge badge-danger';

// email, nome, colonne: is_active, verificato, password da cambiare, invito in coda; atteso
const CASI = [
    ['attivo', 'Stato Attivo', 1, 1, 0, 0, ['Attivo', VERDE, 'attivo']],
    ['nuovo', 'Stato Nuovo', 1, 1, 1, 0, ['In attesa', GRIGIA, 'in attesa']],
    ['registrato', 'Stato Registrato', 1, 0, 0, 0, ['In attesa', GRIGIA, 'in attesa']],
    ['invitato', 'Stato Invitato', 1, 1, 1, 1, ['In attesa', GRIGIA, 'in attesa']],
    ['spento', 'Stato Spento', 0, 1, 0, 0, ['Disattivato', ROSSA, 'disattivato']],
];

const LEGENDA = [
    ['Attivo', VERDE, 'Può entrare con la sua password.'],
    ['In attesa', GRIGIA, 'Non ha ancora fatto il primo accesso: deve confermare l’indirizzo, o entrare con la password ricevuta per email e sceglierne una sua.'],
    ['Disattivato', ROSSA, 'Non può entrare, si riattiva dalla sua scheda.'],
];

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

const esegui = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2));', sql, ...a);
const togli = () => esegui('DELETE FROM users WHERE email LIKE ?', '%' + DOMINIO);

function crea() {
    togli();
    for (const [chi, nome, attivo, verificato, cambia, coda] of CASI) {
        const [first, last] = nome.split(' ');
        esegui(
            'INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, must_change_password, invite_pending)'
            + " VALUES (?, 'x', ?, ?, 'studente', ?, IF(? = 1, NOW(), NULL), ?, ?)",
            chi + DOMINIO, first, last, attivo, verificato, cambia, coda
        );
    }
}

async function entra(browser, larghezza) {
    const page = await (await browser.newContext({ viewport: { width: larghezza, height: 900 } })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', 'admin@test.it');
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    return page;
}

// Gli utenti della prova nell'ordine in cui compaiono, con la loro etichetta.
const leggiRighe = (page, dominio) => page.evaluate((d) => [...document.querySelectorAll('tbody tr')]
    .filter((tr) => tr.textContent.includes(d))
    .map((tr) => {
        const b = tr.querySelector('td[data-label="Stato"] .badge');
        return { email: tr.querySelector('td[data-label="Email"]').textContent.trim(), testo: b ? b.textContent.trim() : null, classe: b ? b.className : null };
    }), dominio);

(async () => {
    const browser = await chromium.launch();
    crea();

    try {
        const page = await entra(browser, 1280);

        await page.goto(BASE + '/admin/users');
        const righe = await leggiRighe(page, DOMINIO);
        for (const [chi, , , , , , [testo, classe]] of CASI) {
            const r = righe.find((x) => x.email === chi + DOMINIO);
            check(`${chi}: «${testo}» con l'etichetta ${classe === VERDE ? 'verde' : classe === ROSSA ? 'rossa' : 'grigia'}`,
                r !== undefined && r.testo === testo && r.classe === classe, [JSON.stringify(r)]);
        }

        for (const [larghezza, dove] of [[1280, 'computer'], [375, 'telefono']]) {
            const p = larghezza === 1280 ? page : await entra(browser, larghezza);
            await p.goto(BASE + '/admin/users');
            const l = await p.evaluate(() => {
                const dl = document.querySelector('dl.utenti-legenda');
                if (dl === null) {
                    return null;
                }
                const riquadro = document.querySelector('.tabella-schede.card');
                const tabella = riquadro ? riquadro.querySelector('table') : null;
                const tl = tabella.getBoundingClientRect();
                const ll = dl.getBoundingClientRect();
                return {
                    voci: [...dl.querySelectorAll(':scope > div')].map((d) => {
                        const b = d.querySelector('dt .badge');
                        return [b ? b.textContent.trim() : null, b ? b.className : null, d.querySelector('dd').textContent.trim()];
                    }),
                    dentro: riquadro !== null && riquadro.contains(dl),
                    sotto: ll.top >= tl.bottom,
                    sinistra: Math.round(ll.left - tl.left),
                    largo: document.documentElement.scrollWidth <= window.innerWidth,
                };
            });
            check(`${dove}: c'è la legenda`, l !== null);
            if (l === null) {
                continue;
            }
            check(`${dove}: la legenda ha le tre voci decise, nell'ordine`, JSON.stringify(l.voci) === JSON.stringify(LEGENDA), l.voci.map((v) => v.join(' | ')));
            check(`${dove}: la legenda sta nel riquadro della tabella, sotto la tabella`, l.dentro && l.sotto);
            check(`${dove}: la legenda è allineata a sinistra con la tabella`, Math.abs(l.sinistra) <= 1, [l.sinistra + ' px']);
            check(`${dove}: la pagina non si allarga`, l.largo);
        }

        for (const [verso, atteso] of [['asc', ['Attivo', 'In attesa', 'Disattivato']], ['desc', ['Disattivato', 'In attesa', 'Attivo']]]) {
            await page.goto(BASE + '/admin/users?ordina=stato&verso=' + verso);
            const ordine = (await leggiRighe(page, DOMINIO)).map((r) => r.testo);
            const gruppi = ordine.filter((t, i) => i === 0 || t !== ordine[i - 1]);
            check(`ordinando per «Stato» (${verso}): ${atteso.join(', ')}`, JSON.stringify(gruppi) === JSON.stringify(atteso), [ordine.join(', ')]);
        }

        const csv = await (await page.context().request.get(BASE + '/admin/users/csv')).text();
        for (const [chi, , , , , , [, , nelFile]] of CASI) {
            const riga = csv.split(/\r?\n/).find((r) => r.includes(chi + DOMINIO)) || '';
            check(`${chi}: «${nelFile}» nel file scaricato`, riga.split(';').map((c) => c.replace(/^"|"$/g, '')).includes(nelFile), [riga]);
        }
    } finally {
        togli();
        await browser.close();
    }

    console.log(`\n${ok} superati, ${fail} falliti`);
    process.exit(fail === 0 ? 0 : 1);
})();
