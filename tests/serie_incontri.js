/**
 * Un incontro di una serie insieme ai successivi (29/12, Alessandro):
 *   - la scelta c'e' solo se dopo ce ne sono altri, e parte spenta;
 *   - spostare: gli stessi giorni e la stessa ora per tutti, quelli prima
 *     restano, una sola email a testa con tutte le date;
 *   - eliminare: questo e i successivi, una sola email a testa;
 *   - senza la scelta si tocca solo quell'incontro;
 *   - il tutor non tocca un incontro passato a un gruppo non suo;
 *   - senza link, l'avviso dice che il promemoria non parte.
 *
 * Gli incontri e le email di prova si tolgono alla fine.
 *
 * Esecuzione:  node tests/serie_incontri.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const TITOLO = '[serie] giovedi';
let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.forEach((d) => console.log('         · ' + d));
}

const php = (codice, ...argomenti) => execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
    + ' $pdo = App\\Core\\Database::connection();' + codice, '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' });
const righe = (sql, ...v) => JSON.parse(php('$q = $pdo->prepare($argv[1]); $q->execute(array_slice($argv, 2)); echo json_encode($q->fetchAll());', sql, ...v));
const togli = () => php('$pdo->prepare("DELETE FROM email_queue WHERE subject LIKE ?")->execute(["%" . $argv[1] . "%"]);'
    + ' $pdo->prepare("DELETE FROM live_sessions WHERE title LIKE ?")->execute([$argv[1] . "%"]);', TITOLO);
const sessioni = () => righe('SELECT id, serie, title, starts_at, ends_at, group_id, invites_sent_at FROM live_sessions WHERE title LIKE ? ORDER BY starts_at', TITOLO + '%');
const email = () => righe('SELECT to_email, subject, body FROM email_queue WHERE subject LIKE ? ORDER BY id', '%' + TITOLO + '%');

// Il secondo giovedi' di gennaio dell'anno prossimo: una data fissa invecchia.
const anno = new Date().getFullYear() + 1;
const g = new Date(Date.UTC(anno, 0, 8));
while (g.getUTCDay() !== 4) g.setUTCDate(g.getUTCDate() + 1);
const giorno = (n) => new Date(g.getTime() + n * 86400000).toISOString().slice(0, 10);
const it = (iso) => iso.split('-').reverse().join('/');

async function entra(browser, chi, opzioni = {}) {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 }, ...opzioni });
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name=email]', chi);
    await page.fill('input[name=password]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type=submit]')]);
    return page;
}

const invia = (page, sel) => Promise.all([page.waitForNavigation(), page.click(sel)]);
const avviso = async (page) => (await page.textContent('.alert-success')).replace(/\s+/g, ' ').trim();
const inizi = () => sessioni().map((x) => x.starts_at.slice(0, 16)).join();
const svuota = () => php('$pdo->prepare("DELETE FROM email_queue WHERE subject LIKE ?")->execute(["%" . $argv[1] . "%"]);', TITOLO);
/** Crea una serie settimanale dalla pagina, e torna gli incontri. */
async function crea(page, gruppo, quanti, link = 'https://meet.google.com/abc-defg-hij') {
    togli();
    await page.goto(BASE + '/live/create');
    await page.fill('#title', TITOLO);
    await page.fill('#starts_at', giorno(0) + 'T20:30');
    await page.fill('#ends_at', giorno(0) + 'T22:00');
    await page.selectOption('#group_id', String(gruppo));
    await page.fill('#meet_link', link);
    await page.check('#ripeti');
    await page.fill('#ripeti-quanti', String(quanti));
    await page.waitForTimeout(700);
    await invia(page, '.form-actions button');
    return sessioni();
}

(async () => {
    const [{ id: gruppo, membri }] = righe('SELECT g.id, COUNT(*) AS membri FROM `groups` g JOIN users t ON t.id = g.tutor_id AND t.email = ?'
        + ' JOIN group_members gm ON gm.group_id = g.id JOIN users u ON u.id = gm.user_id AND u.is_active = 1 GROUP BY g.id ORDER BY membri DESC LIMIT 1', 'tutor1@test.it');
    const altro = righe('SELECT id FROM `groups` WHERE tutor_id IS NULL OR tutor_id <> (SELECT id FROM users WHERE email = ?) LIMIT 1', 'tutor1@test.it')[0].id;
    const browser = await chromium.launch();

    try {
        const page = await entra(browser, 'admin@test.it');
        page.on('dialog', (d) => { page.domanda = d.message(); d.accept(); });

        console.log('\nLa serie');
        let s = await crea(page, gruppo, 5);
        check('i cinque incontri sono una serie, con l\'id del primo', s.length === 5 && s.every((x) => Number(x.serie) === Number(s[0].id)), [JSON.stringify(s)]);
        await page.goto(BASE + '/live/' + s[4].id + '/edit');
        const ultimo = await page.$('input[name=successivi]');
        await page.goto(BASE + '/live/' + s[4].id);
        check('dall\'ultimo la scelta non c\'e\', ne\' in modifica ne\' per eliminare', ultimo === null && await page.$('input[name=successivi]') === null);

        console.log('\nSpostare');
        await page.goto(BASE + '/live/' + s[1].id + '/edit');
        const casella = page.locator('input[name=successivi]');
        check('parte spenta e dice quanti', await casella.count() === 1 && !await casella.isChecked()
            && (await page.textContent('label:has(input[name=successivi])')).trim() === 'Sposta anche i 3 incontri successivi');
        const filo = await page.evaluate(() => ['input[name=successivi]', '#ends_at'].map((x) => document.querySelector(x).getBoundingClientRect().left));
        check('la casella e\' a filo con i campi', filo[0] === filo[1], [JSON.stringify(filo)]);
        await page.setViewportSize({ width: 320, height: 700 });
        check('a 320 px niente scorrimento orizzontale', await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.setViewportSize({ width: 1280, height: 900 });
        svuota();
        await casella.check();
        await page.fill('#title', TITOLO + ' nuovo');
        await page.fill('#starts_at', giorno(8) + 'T21:00');
        await page.fill('#ends_at', giorno(8) + 'T22:15');
        await invia(page, '.form-actions button');
        s = sessioni();
        check('lui e i tre dopo passano a venerdì alle 21:00; il primo resta', inizi() === [giorno(0) + ' 20:30', ...[8, 15, 22, 29].map((n) => giorno(n) + ' 21:00')].join()
            && s.slice(1).every((x) => x.ends_at.slice(11, 16) === '22:15'), [JSON.stringify(s)]);
        check('il titolo cambia solo in questo', s.filter((x) => x.title.endsWith('nuovo')).map((x) => x.starts_at.slice(0, 10)).join() === giorno(8));
        check('il messaggio lo dice', (await avviso(page)).includes('Spostati anche i 3 incontri dopo.'), [await avviso(page)]);
        let posta = email();
        check('una sola email a testa, con da quando a quando per i quattro', posta.length === Number(membri) && new Set(posta.map((e) => e.to_email)).size === posta.length
            && posta.every((e) => e.subject.startsWith('Cambio di orario: ') && e.subject.endsWith('4 incontri')
                && [7, 14, 21, 28].every((n) => e.body.includes('giovedì ' + it(giorno(n)) + ' alle 20:30 → venerdì ' + it(giorno(n + 1)) + ', dalle 21:00 alle 22:15'))),
        [JSON.stringify(posta.map((e) => [e.to_email, e.subject])), posta[0]?.body ?? '']);

        await page.goto(BASE + '/live/' + s[1].id + '/edit');
        await page.fill('#title', TITOLO);
        await page.fill('#starts_at', giorno(9) + 'T21:00');
        await page.fill('#ends_at', giorno(9) + 'T22:15');
        svuota();
        await invia(page, '.form-actions button');
        posta = email();
        check('senza la scelta si sposta solo lui, con l\'email di sempre', inizi() === [giorno(0) + ' 20:30', ...[9, 15, 22, 29].map((n) => giorno(n) + ' 21:00')].join()
            && posta.length === Number(membri) && posta.every((e) => !e.subject.includes('incontri')), [inizi()]);

        console.log('\nEliminare');
        svuota();
        await page.goto(BASE + '/live/' + s[2].id);
        const spenta = page.locator('input[name=successivi]');
        check('un comando solo, e la casella spenta', await page.locator('form[action$="/delete"]').count() === 1 && !await spenta.isChecked()
            && (await page.textContent('label:has(input[name=successivi])')).trim() === 'Elimina anche i 2 incontri successivi');
        for (const width of [1280, 390, 320]) {
            await page.setViewportSize({ width, height: 900 });
            const x = await page.evaluate(() => {
                const inizio = (n) => { const r = document.createRange(); r.selectNodeContents(n); return r.getBoundingClientRect().left; };
                const b = document.querySelector('form[action$="/delete"] button');
                const c = document.querySelector('input[name=successivi]');
                return { segni: [b.querySelector('svg').getBoundingClientRect().left, c.getBoundingClientRect().left],
                    scritte: [inizio(b.lastChild), inizio(c.closest('label').querySelector('span > span:last-child'))], largo: document.documentElement.scrollWidth <= innerWidth };
            });
            check(`a ${width} px cestino e casella, e le due scritte, sulla stessa verticale`, Math.abs(x.segni[0] - x.segni[1]) < 0.5
                && Math.abs(x.scritte[0] - x.scritte[1]) < 0.5 && x.largo, [JSON.stringify(x)]);
        }
        await page.setViewportSize({ width: 1280, height: 900 });
        await spenta.check();
        await invia(page, 'form[action$="/delete"] button');
        posta = email();
        check('la domanda conta gli altri', page.domanda.startsWith('Eliminare questa sessione e le 2 successive, fino al ' + it(giorno(29)) + ', con le presenze'), [page.domanda]);
        check('restano i primi due', inizi() === giorno(0) + ' 20:30,' + giorno(9) + ' 21:00' && (await avviso(page)).startsWith('3 sessioni eliminate.'), [inizi(), await avviso(page)]);
        check('una sola email a testa con le tre date annullate', posta.length === Number(membri) && new Set(posta.map((e) => e.to_email)).size === posta.length
            && posta.every((e) => e.subject.startsWith('Annullati: ') && [15, 22, 29].every((n) => e.body.includes(it(giorno(n)))) && !e.body.includes(it(giorno(9)))),
        [JSON.stringify(posta.map((e) => [e.to_email, e.subject]))]);
        svuota();
        await page.goto(BASE + '/live/' + s[0].id);
        await invia(page, 'form[action$="/delete"] button');
        check('con la casella spenta la domanda e\' quella di sempre e si toglie solo quella', page.domanda.startsWith('Eliminare questa sessione')
            && !page.domanda.includes('successiv') && inizi() === giorno(9) + ' 21:00' && email().every((e) => e.subject.startsWith('Annullato: ')), [inizi()]);

        console.log('\nSenza link');
        await crea(page, gruppo, 2, '');
        check('l\'avviso dice che il promemoria non parte', (await page.textContent('.alert-error')).includes('In assenza del link, il promemoria del giorno non parte.'));

        console.log('\nIl tutor');
        const tutor = await entra(browser, 'tutor1@test.it');
        tutor.on('dialog', (d) => d.accept());
        s = await crea(tutor, gruppo, 3);
        php('$pdo->prepare("UPDATE live_sessions SET group_id = ? WHERE id = ?")->execute(array_slice($argv, 1));', altro, s[1].id);
        await tutor.goto(BASE + '/live/' + s[0].id);
        check('uno solo dopo: «l’incontro successivo»', (await tutor.textContent('label:has(input[name=successivi])')).trim() === 'Elimina anche l’incontro successivo');
        await tutor.check('input[name=successivi]');
        await invia(tutor, 'form[action$="/delete"] button');
        check('elimina i suoi e non quello passato a un altro gruppo', sessioni().map((x) => x.id).join() === String(s[1].id), [JSON.stringify(sessioni())]);
    } finally {
        togli();
        await browser.close();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
