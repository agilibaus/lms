/**
 * «Ripeti l'incontro» in «Nuova sessione live» (25/12, Alessandro), per
 * Amministratore e tutor:
 *   - spenta, la pagina e' quella di sempre; in «Modifica sessione» non c'e';
 *   - i campi giusti per ogni ricorrenza, le date, l'esclusione, il pulsante;
 *   - un errore ferma l'invio e quanto scritto resta;
 *   - si creano tutte e sole le date scelte, ognuna indipendente;
 *   - ogni partecipante ha un invito solo con tutte le date, e chi entra
 *     nel gruppo dopo anche; il promemoria parte per ogni incontro;
 *   - senza JavaScript funziona lo stesso, e il server controlla;
 *   - misure uguali agli altri campi, niente scorrimento a 320 px.
 *
 * Gli incontri e le email di prova si tolgono alla fine.
 *
 * Esecuzione:  node tests/sessioni_ripetute.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const TITOLO = '[ripetute] giovedi';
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
const sessioni = () => righe('SELECT id, starts_at, ends_at, group_id, invites_sent_at FROM live_sessions WHERE title = ? ORDER BY starts_at', TITOLO);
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

const stato = (page) => page.evaluate(() => {
    const vede = (id) => { const e = document.getElementById(id); return !!e && e.checkVisibility(); };
    return {
        campi: vede('ripeti-campi'), giorni: vede('ripeti-giorni'), mese: vede('ripeti-mese'), elenco: vede('ripeti-date'),
        date: [...document.querySelectorAll('#ripeti-date li')].map((l) => l.textContent),
        frase: document.getElementById('ripeti-riassunto')?.textContent, rosso: document.getElementById('ripeti-riassunto')?.classList.contains('campo-errore'),
        unita: document.getElementById('ripeti-unita')?.textContent,
        pulsante: document.querySelector('.form-actions button').textContent.trim(),
    };
});
/** Fa una cosa e aspetta la risposta con le date. */
const dopo = async (page, cosa) => {
    const [r] = await Promise.all([page.waitForResponse((x) => x.url().includes('/live/ricorrenza')), cosa()]);
    await r.finished();
    await page.waitForTimeout(350);
    return stato(page);
};
const primi = async (page, gruppo) => {
    await page.fill('#title', TITOLO);
    await page.fill('#starts_at', giorno(0) + 'T20:30');
    await page.fill('#ends_at', giorno(0) + 'T22:00');
    await page.selectOption('#group_id', String(gruppo));
};

(async () => {
    togli();
    const [{ id: gruppo, membri }] = righe('SELECT g.id, COUNT(*) AS membri FROM `groups` g JOIN users t ON t.id = g.tutor_id AND t.email = ?'
        + ' JOIN group_members gm ON gm.group_id = g.id JOIN users u ON u.id = gm.user_id AND u.is_active = 1 GROUP BY g.id ORDER BY membri DESC LIMIT 1', 'tutor1@test.it');
    const browser = await chromium.launch();
    let aggiunto = null;

    try {
        console.log('\nLa pagina');
        const page = await entra(browser, 'admin@test.it');
        await page.goto(BASE + '/live/create');
        if (!(await page.$('#ripeti'))) {
            check('c\'e\' «Ripeti l\'incontro»', false);
            throw new Error('fermo qui');
        }
        let s = await stato(page);
        check('spenta: i campi non si vedono e il pulsante e\' quello di sempre', !s.campi && s.pulsante === 'Crea sessione', [JSON.stringify(s)]);
        await page.check('#ripeti');
        s = await stato(page);
        check('accesa senza date: lo dice', s.campi && s.giorni && !s.mese && !s.elenco && /Scegli l’inizio/.test(s.frase), [JSON.stringify(s)]);
        await primi(page, gruppo);
        s = await dopo(page, () => page.fill('#ripeti-quanti', '5'));
        check('settimanale: cinque giovedì, con la frase e il pulsante', s.date.length === 5 && s.date[1] === 'giovedì ' + it(giorno(7)) + ', 20:30–22:00'
            && s.frase.startsWith('Ogni settimana il giovedì, fino a') && s.frase.endsWith('(5 date)') && s.pulsante === 'Crea 5 sessioni', [JSON.stringify(s)]);
        const gio = page.locator('#ripeti-giorni input[value="4"]');
        check('il giorno dell\'inizio e\' spuntato e spento', await gio.isChecked() && await gio.isDisabled());
        s = await dopo(page, () => page.check('#ripeti-giorni input[value="2"]'));
        check('con il martedì in piu\'', s.date[1] === 'martedì ' + it(giorno(5)) + ', 20:30–22:00' && s.frase.startsWith('Ogni settimana il martedì e il giovedì'), [JSON.stringify(s)]);
        s = await dopo(page, () => page.selectOption('#ricorrenza', 'mensile'));
        const voci = await page.$$eval('#ripeti-mese label', (l) => l.filter((e) => e.checkVisibility()).map((e) => e.textContent.trim()));
        check('mensile: «Il giorno …» e «Il secondo giovedì del mese»', s.mese && !s.giorni && s.unita === 'mese'
            && JSON.stringify(voci) === JSON.stringify(['Il giorno ' + Number(giorno(0).slice(8)) + ' del mese', 'Il secondo giovedì del mese']), [JSON.stringify(voci)]);
        s = await dopo(page, () => page.check('input[name=fine_ripetizione][value=data]'));
        check('senza la data di fine: l\'errore, in rosso, e nessuna data', s.rosso && !s.elenco && s.frase.startsWith('Scegli la data') && s.pulsante === 'Crea sessione', [JSON.stringify(s)]);
        await page.click('.form-actions button');
        await page.waitForTimeout(400);
        check('l\'invio si ferma e quanto scritto resta', page.url().endsWith('/live/create') && await page.inputValue('#title') === TITOLO && sessioni().length === 0);

        console.log('\nLe misure');
        await dopo(page, () => page.selectOption('#ricorrenza', 'settimanale'));
        await dopo(page, () => page.uncheck('#ripeti-giorni input[value="2"]'));
        s = await dopo(page, () => page.fill('#ripeti-entro', giorno(28)));
        check('«entro il»: la data stessa vale', s.date.length === 5, [JSON.stringify(s)]);
        const m = await page.evaluate(() => {
            const box = (sel) => document.querySelector(sel).getBoundingClientRect();
            const stile = (sel) => { const c = getComputedStyle(document.querySelector(sel)); return [c.fontSize, c.fontWeight, c.color].join(' '); };
            const h = ['#ends_at', '#ricorrenza', '#ripeti-ogni', '#ripeti-quanti', '#ripeti-entro'].map((x) => box(x).height);
            return { h, destra: [box('#ends_at').right, box('.ripeti-date').right].map(Math.round), sinistra: ['#ends_at', '#ricorrenza', '.ripeti-date'].map((x) => Math.round(box(x).left)),
                etichette: [stile('label[for=ends_at]'), stile('label[for=ricorrenza]'), stile('#ripeti-fine legend'), stile('#ripeti-elenco legend')],
                sopra: Math.round(box('label[for=ricorrenza]').top - box('.ripeti-interruttore').bottom), fra: Math.round(box('label[for=ends_at]').top - box('#starts_at').bottom),
                prima: Math.round(box('.ripeti-interruttore').top - box('#ends_at').bottom) };
        });
        check('campi alti e allineati come gli altri, etichette uguali, stesso stacco', new Set(m.h).size === 1 && m.destra[0] === m.destra[1] && new Set(m.sinistra).size === 1
            && new Set(m.etichette).size === 1 && m.sopra === m.fra && m.prima === m.fra, [JSON.stringify(m)]);
        await page.setViewportSize({ width: 320, height: 700 });
        check('a 320 px niente scorrimento orizzontale', await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.setViewportSize({ width: 1280, height: 900 });

        console.log('\nLa creazione');
        await page.locator('#ripeti-date label').nth(2).click();
        s = await stato(page);
        check('una data esclusa: barrata, «esclusa», e il pulsante ne conta quattro', s.date[2] === 'giovedì ' + it(giorno(14)) + ' esclusa'
            && s.frase.endsWith('(5 date, 1 esclusa)') && s.pulsante === 'Crea 4 sessioni', [JSON.stringify(s)]);
        await page.fill('#meet_link', 'https://meet.google.com/abc-defg-hij');
        await Promise.all([page.waitForNavigation(), page.click('.form-actions button')]);
        let create = sessioni();
        const avviso = (await page.textContent('.alert-success')).replace(/\s+/g, ' ').trim();
        check('quattro sessioni, senza la data esclusa, con la stessa durata', create.map((x) => x.starts_at).join() === [0, 7, 21, 28].map((n) => giorno(n) + ' 20:30:00').join()
            && create.every((x) => x.ends_at === x.starts_at.slice(0, 11) + '22:00:00' && Number(x.group_id) === Number(gruppo)), [JSON.stringify(create)]);
        check('si torna a Sessioni live con il messaggio', page.url().endsWith('/live') && avviso.startsWith('4 sessioni create. Inviti in coda per ' + membri + ' partecipant')
            && avviso.includes('uno solo a testa con tutte le date'), [avviso]);
        let posta = email();
        check('un invito solo a testa, con le quattro date', posta.length === Number(membri) && new Set(posta.map((e) => e.to_email)).size === posta.length
            && posta.every((e) => e.subject === 'Invito: ' + TITOLO + ' — 4 incontri dal ' + it(giorno(0)) && [0, 7, 21, 28].every((n) => e.body.includes(it(giorno(n)))) && !e.body.includes(it(giorno(14)))),
        [JSON.stringify(posta.map((e) => [e.to_email, e.subject]))]);
        check('ogni incontro ha i suoi inviti: il promemoria parte per ciascuno', create.every((x) => x.invites_sent_at !== null));
        const oggi = JSON.parse(php('$pdo->prepare("UPDATE live_sessions SET starts_at = NOW() + INTERVAL 2 MINUTE, ends_at = NOW() + INTERVAL 1 HOUR WHERE id = ?")->execute([$argv[1]]);'
            + ' echo json_encode(App\\Models\\LiveSessionModel::daRicordare());', create[0].id));
        check('un incontro della serie che comincia fra poco si ricorda, gli altri no', oggi.includes(Number(create[0].id)) && !oggi.includes(Number(create[1].id)), ['(vicino a mezzanotte non vale)', JSON.stringify(oggi)]);
        php('$pdo->prepare("UPDATE live_sessions SET starts_at = ?, ends_at = ? WHERE id = ?")->execute(array_slice($argv, 1));', create[0].starts_at, create[0].ends_at, create[0].id);

        console.log('\nChi entra nel gruppo dopo');
        aggiunto = righe('SELECT id, email FROM users WHERE role = \'studente\' AND is_active = 1 AND email LIKE \'%@test.it\' AND id NOT IN (SELECT user_id FROM group_members WHERE group_id = ?) LIMIT 1', gruppo)[0];
        php('$pdo->prepare("INSERT INTO group_members (group_id, user_id) VALUES (?, ?)")->execute(array_slice($argv, 1));', gruppo, aggiunto.id);
        php('App\\Core\\Avvisi::inviti(false, array_map("intval", array_slice($argv, 1)));', ...create.map((x) => x.id));
        posta = email().filter((e) => e.to_email === aggiunto.email);
        check('riceve un invito solo con le quattro date', posta.length === 1 && posta[0].subject.includes('4 incontri'), [JSON.stringify(posta.map((e) => e.subject))]);

        console.log('\nDopo, ognuno per conto suo');
        await page.goto(BASE + '/live/' + create[1].id + '/edit');
        check('in «Modifica sessione» non c\'e\' «Ripeti l\'incontro»', (await page.$('#ripeti')) === null && (await page.$('#ripeti-campi')) === null);
        await page.fill('#starts_at', giorno(8) + 'T19:00');
        await page.fill('#ends_at', giorno(8) + 'T20:00');
        await Promise.all([page.waitForNavigation(), page.click('.form-actions button')]);
        create = sessioni();
        check('spostarne uno non sposta gli altri', create.map((x) => x.starts_at.slice(0, 16)).join() === [giorno(0) + ' 20:30', giorno(8) + ' 19:00', giorno(21) + ' 20:30', giorno(28) + ' 20:30'].join(), [JSON.stringify(create)]);

        console.log('\nIl tutor, senza JavaScript');
        togli();
        const tutor = await entra(browser, 'tutor1@test.it', { javaScriptEnabled: false });
        await tutor.goto(BASE + '/live/create');
        await primi(tutor, gruppo);
        await tutor.check('#ripeti');
        await tutor.fill('#ripeti-quanti', '3');
        await tutor.fill('#meet_link', 'https://meet.google.com/abc-defg-hij');
        await tutor.click('.form-actions button');
        await tutor.waitForLoadState();
        check('tre incontri', sessioni().length === 3, [tutor.url()]);
        await tutor.goto(BASE + '/live/create');
        await primi(tutor, gruppo);
        await tutor.check('#ripeti');
        await tutor.check('input[name=fine_ripetizione][value=data]');
        await tutor.fill('#ripeti-entro', giorno(-5));
        await tutor.click('.form-actions button');
        await tutor.waitForLoadState();
        check('la fine prima dell\'inizio: il server la rifiuta e non salva niente', sessioni().length === 3 && /prima dell’inizio/.test(await tutor.textContent('.alert')), [await tutor.textContent('body')].map((t) => t.slice(0, 200)));
        const altro = righe('SELECT id FROM `groups` WHERE tutor_id IS NULL OR tutor_id <> (SELECT id FROM users WHERE email = ?) LIMIT 1', 'tutor1@test.it')[0].id;
        await tutor.goto(BASE + '/live/create');
        const gettone = await tutor.getAttribute('form.form input[name=_token]', 'value');
        await tutor.request.post(BASE + '/live', { form: { _token: gettone, title: TITOLO, starts_at: giorno(0) + 'T20:30', ends_at: giorno(0) + 'T22:00', group_id: String(altro),
            meet_link: 'https://meet.google.com/abc-defg-hij', ripeti: '1', ricorrenza: 'settimanale', ogni: '1', fine_ripetizione: 'numero', quanti: '3' } });
        check('il tutor non crea una serie per il gruppo di un altro', sessioni().length === 3);
    } catch (e) {
        if (e.message !== 'fermo qui') throw e;
    } finally {
        if (aggiunto) php('$pdo->prepare("DELETE FROM group_members WHERE group_id = ? AND user_id = ?")->execute(array_slice($argv, 1));', gruppo, aggiunto.id);
        togli();
        await browser.close();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
