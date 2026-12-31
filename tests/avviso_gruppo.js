/**
 * L'avviso al gruppo (28/12, Alessandro).
 *
 * Il tutor del gruppo e l'Amministratore lo scrivono da «avvisa il gruppo»,
 * nella scheda del gruppo; il supervisore, l'assistente, un altro tutor e lo
 * studente no. I partecipanti, e solo loro, lo vedono in cima a «I miei
 * corsi» finche' non premono «Ho letto» o non passa la data. Uno solo per
 * gruppo; «Modifica» (31/12) lo fa ricomparire a tutti se cambia il testo,
 * con la sola data le letture restano. Chi l'ha scritto vede i nomi di chi l'ha letto e
 * di chi no.
 *
 * Esecuzione:  node tests/avviso_gruppo.js   (server acceso, semina dei
 * permessi fatta: usa «[prova-permessi] cerchio»)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const TESTO = 'Portate il <b>diario</b> della settimana.\nPartiamo da lì.';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
}

const php = (codice, ...a) => execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
    + ' $pdo = App\\Core\\Database::connection();' + codice, '--', ...a.map(String)], { cwd: RADICE, encoding: 'utf8' });
const uno = (sql, ...a) => php('$s = $pdo->prepare($argv[1]); $s->execute(array_slice($argv, 2)); echo (string) $s->fetchColumn();', sql, ...a).trim();
const esegui = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2));', sql, ...a);
const gruppo = (nome) => uno('SELECT id FROM `groups` WHERE name = ?', '[prova-permessi] ' + nome);

const CERCHIO = gruppo('cerchio');
const SUPERVISORE = 'supervisore@avviso-gruppo.test';
const pulisci = () => {
    esegui('DELETE FROM group_notices WHERE group_id = ?', CERCHIO);
    esegui('DELETE FROM users WHERE email = ?', SUPERVISORE);
};

(async () => {
    pulisci();
    esegui("INSERT INTO users (first_name, last_name, email, password_hash, role, is_active, email_verified_at, welcome_seen_at) SELECT 'Prova', 'Supervisore', ?, password_hash, 'supervisore', 1, NOW(), NOW() FROM users WHERE email = 'tutor1@test.it'", SUPERVISORE);
    const browser = await chromium.launch();
    const entra = async (email) => {
        const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
        page.on('dialog', (d) => d.accept());
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', email);
        await page.fill('input[name="password"]', PASSWORD);
        await page.click('form.auth-form button[type="submit"]');
        await page.waitForLoadState('load');
        return page;
    };
    const banner = (page) => page.$$eval('.avviso-privacy:has(button.btn)', (b) => b.map((x) => ({
        titolo: x.querySelector('h2').textContent.trim(), testo: x.querySelector('div').innerText.trim(),
    })));
    const invia = (page, id, dati) => page.evaluate(async ([u, d]) => {
        const csrf = document.querySelector('input[name="_token"]');
        const r = await fetch(u, { method: 'POST', body: new URLSearchParams({ [csrf.name]: csrf.value, ...d }) });
        return r.status;
    }, ['/admin/groups/' + id + '/avviso', dati]);
    const quanti = (id) => Number(uno('SELECT COUNT(*) FROM group_notices WHERE group_id = ?', id));
    const domani = uno('SELECT CURDATE() + INTERVAL 1 DAY');
    const ieri = uno('SELECT CURDATE() - INTERVAL 1 DAY');

    try {
        console.log('\nChi lo scrive');
        const tutor = await entra('tutor1@test.it');
        await tutor.goto(BASE + '/admin/groups/' + CERCHIO + '/edit');
        const voci = await tutor.$$eval('.page-subtitle a', (a) => a.map((x) => x.textContent.trim()));
        check('nella scheda del gruppo: «vai al gruppo», «avvisa il gruppo», «vedi report»',
            voci.join('|') === 'vai al gruppo|avvisa il gruppo|vedi report', [voci.join('|')]);

        for (const [email, chi] of [[SUPERVISORE, 'il supervisore'], ['assist@test.it', 'l’assistente'], ['tutor2@test.it', 'un altro tutor'], ['stud@test.it', 'lo studente']]) {
            const p = await entra(email);
            const r = await p.goto(BASE + '/admin/groups/' + CERCHIO + '/avviso');
            await p.goto(BASE + '/profilo');
            const post = await invia(p, CERCHIO, { notice: 'no', visible_until: domani });
            check(chi + ' non lo scrive, nemmeno con un invio a mano', r.status() === 403 && post === 403 && quanti(CERCHIO) === 0, [r.status() + ' ' + post]);
            if (email === SUPERVISORE) {
                await p.goto(BASE + '/admin/groups/' + CERCHIO + '/edit');
                check('il supervisore non vede «avvisa il gruppo»', !(await p.content()).includes('avvisa il gruppo'));
            }
            await p.context().close();
        }

        console.log('\nCome si scrive');
        await tutor.goto(BASE + '/admin/groups/' + CERCHIO + '/avviso');
        const proposta = await tutor.inputValue('#visible_until');
        check('la data proposta è fra una settimana', proposta === uno('SELECT CURDATE() + INTERVAL 7 DAY'), [proposta]);
        check('il testo ha 300 caratteri', (await tutor.getAttribute('#notice', 'maxlength')) === '300');
        await tutor.evaluate(() => { document.querySelector('form.form').noValidate = true; });
        await tutor.fill('#notice', TESTO);
        await tutor.fill('#visible_until', ieri);
        await tutor.click('form.form button[type="submit"]');
        await tutor.waitForLoadState('load');
        check('una data passata si rifiuta, e il testo scritto resta', quanti(CERCHIO) === 0
            && (await tutor.inputValue('#notice')) === TESTO && await tutor.isVisible('.alert-error'));
        check('senza testo si rifiuta', await invia(tutor, CERCHIO, { notice: '  ', visible_until: domani }) === 422 && quanti(CERCHIO) === 0);
        check('una data impossibile o oltre due anni si rifiuta', await invia(tutor, CERCHIO, { notice: 'x', visible_until: '2027-02-31' }) === 422
            && await invia(tutor, CERCHIO, { notice: 'x', visible_until: '2206-01-01' }) === 422 && quanti(CERCHIO) === 0);
        await tutor.fill('#visible_until', domani);
        await tutor.click('form.form button[type="submit"]');
        await tutor.waitForLoadState('load');
        let pagina = await tutor.innerText('main');
        const membri = Number(uno('SELECT COUNT(*) FROM group_members WHERE group_id = ?', CERCHIO));
        check('inviato: l’avviso in corso, nessuno l’ha letto, e il modulo non c’è più', pagina.includes('Avviso inviato.')
            && pagina.includes('Letto da 0 partecipanti su ' + membri) && await tutor.$('#notice') === null, [pagina]);
        await invia(tutor, CERCHIO, { notice: 'un secondo', visible_until: domani });
        check('uno solo per gruppo: il secondo non prende il posto del primo', quanti(CERCHIO) === 1
            && uno('SELECT notice FROM group_notices WHERE group_id = ?', CERCHIO).includes('diario'));

        console.log('\nChi lo vede');
        const nomeTutor = uno("SELECT first_name FROM users WHERE email = 'tutor1@test.it'");
        let stud = await entra('stud@test.it');
        await stud.goto(BASE + '/');
        let b = await banner(stud);
        check('il partecipante: titolo con gruppo e nome di chi scrive, senza codice, e il testo com’è scritto', b.length === 1
            && b[0].titolo === 'Messaggio per gruppo [prova-permessi] cerchio da ' + nomeTutor && b[0].testo.includes('<b>diario</b>') && b[0].testo.includes('\nPartiamo'), [JSON.stringify(b)]);
        await stud.goto(BASE + '/profilo');
        check('solo in «I miei corsi»', (await banner(stud)).length === 0);
        const fuori = await entra('strano@test.it');
        await fuori.goto(BASE + '/');
        check('chi non è del gruppo non lo vede', (await banner(fuori)).length === 0);
        const id = uno('SELECT id FROM group_notices WHERE group_id = ?', CERCHIO);
        await fuori.goto(BASE + '/profilo');
        await fuori.evaluate(async (u) => { const c = document.querySelector('input[name="_token"]'); await fetch(u, { method: 'POST', body: new URLSearchParams({ [c.name]: c.value }) }); }, '/avvisi/' + id + '/letto');
        check('e non può segnarlo come letto', uno('SELECT COUNT(*) FROM group_notice_reads WHERE notice_id = ?', id) === '0');

        await stud.setViewportSize({ width: 320, height: 900 });
        await stud.goto(BASE + '/');
        const misure = await stud.evaluate(() => {
            const f = document.querySelector('.avviso-privacy');
            const p = f.querySelector('button').getBoundingClientRect();
            return { largo: document.documentElement.scrollWidth, alto: p.height, dentro: p.right <= f.getBoundingClientRect().right };
        });
        check('a 320 px sta nello schermo, con il pulsante dentro la fascia', misure.largo <= 320 && misure.dentro && misure.alto >= 24, [JSON.stringify(misure)]);

        console.log('\nCome si presenta (31/12)');
        const come = () => stud.evaluate(() => {
            const f = document.querySelector('.avviso-gruppo');
            const [t, p] = [f.querySelector('div'), f.querySelector('button')].map((e) => e.getBoundingClientRect());
            const s = getComputedStyle(f);
            return { fondo: s.backgroundColor, testo: getComputedStyle(f.querySelector('h2')).color + getComputedStyle(f.querySelector('div')).color,
                destra: p.left >= t.right, sotto: p.top >= t.bottom, largo: document.documentElement.scrollWidth - innerWidth };
        });
        esegui('UPDATE group_notices SET notice = ? WHERE id = ?', 'Parole di prova per una riga molto lunga. '.repeat(7).trim(), id);
        for (const [larghezza, dove] of [[1280, 'destra'], [768, 'destra'], [414, 'sotto'], [375, 'sotto'], [320, 'sotto']]) {
            await stud.setViewportSize({ width: larghezza, height: 900 });
            await stud.goto(BASE + '/');
            const esiti = [];
            for (const px of [15, 16, 17, 18]) {
                await stud.evaluate((x) => { document.documentElement.style.fontSize = x + 'px'; }, px);
                esiti.push(await come());
            }
            check(`a ${larghezza} px il pulsante sta ${dove === 'destra' ? 'a destra del' : 'sotto il'} testo, anche lungo`,
                esiti.every((e) => e[dove] && e.largo <= 0), [JSON.stringify(esiti)]);
        }
        const c = await come();
        check('giallo, con il testo scuro', c.fondo === 'rgb(253, 246, 227)' && c.testo === 'rgb(28, 28, 26)'.repeat(2), [JSON.stringify(c)]);
        esegui('UPDATE group_notices SET notice = ? WHERE id = ?', 'https://esempio.it/' + 'a'.repeat(200), id);
        await stud.goto(BASE + '/');
        check('un indirizzo lungo non esce dallo schermo', (await come()).largo <= 0);
        esegui('UPDATE group_notices SET notice = ? WHERE id = ?', TESTO, id);
        await stud.setViewportSize({ width: 1280, height: 900 });

        console.log('\n«Ho letto»');
        await stud.goto(BASE + '/');
        await stud.click('.avviso-privacy button.btn');
        await stud.waitForLoadState('load');
        check('sparisce, e si resta in «I miei corsi»', (await banner(stud)).length === 0 && new URL(stud.url()).pathname === '/');
        stud = await entra('stud@test.it');
        await stud.goto(BASE + '/');
        check('non torna entrando di nuovo da un altro dispositivo', (await banner(stud)).length === 0);
        await tutor.goto(BASE + '/admin/groups/' + CERCHIO + '/avviso');
        const righe = () => tutor.$$eval('.data-table tbody tr', (r) => r.map((x) => [...x.cells].map((c) => c.textContent.trim())));
        const titoli = await tutor.$$eval('section.card h2', (h) => h.map((x) => x.textContent.trim()));
        const nome = uno("SELECT full_name FROM users WHERE email = 'stud@test.it'");
        let elenco = await righe();
        check('chi scrive vede in tabella chi ha letto, e quando, prima di chi no', titoli.join('|') === 'Avviso in corso|Letto da 1 partecipante su ' + membri
            && elenco.length === membri && elenco[0][0] === nome && /^\d\d\/\d\d\/\d{4} \d\d:\d\d$/.test(elenco[0][1])
            && elenco.slice(1).every((r) => r[1] === 'Non ancora' && r[0] !== nome), [JSON.stringify([titoli, elenco])]);
        await tutor.click('.data-table th a');
        await tutor.waitForLoadState('load');
        elenco = await righe();
        const nomi = elenco.map((r) => r[0]);
        check('si ordina per nome', JSON.stringify(nomi) === JSON.stringify([...nomi].sort((x, y) => x.localeCompare(y, 'it', { numeric: true }))) && new URL(tutor.url()).search !== '', [nomi.join(', ')]);

        console.log('\n«Modifica» (31/12)');
        const scheda = BASE + '/admin/groups/' + CERCHIO + '/avviso';
        const letti = () => Number(uno('SELECT COUNT(*) FROM group_notice_reads r JOIN group_notices n ON n.id = r.notice_id WHERE n.group_id = ?', CERCHIO));
        const riga = () => uno('SELECT CONCAT_WS("|", id, author_id, visible_until) FROM group_notices WHERE group_id = ?', CERCHIO);
        const salva = async (p, testo, data) => {
            await p.goto(scheda + '/modifica');
            if (testo !== null) await p.fill('#notice', testo);
            if (data !== null) await p.fill('#visible_until', data);
            await p.click('form.form button[type="submit"]');
            await p.waitForLoadState('load');
            return (await p.innerText('main')).split('\n').map((x) => x.trim());
        };
        const prima = riga();
        for (const larghezza of [1280, 375]) {
            await tutor.setViewportSize({ width: larghezza, height: 900 });
            await tutor.goto(scheda);
            const comandi = await tutor.$$eval('.module-card-actions .link-btn', (l) => l.map((e) => {
                const r = e.getBoundingClientRect();
                return [e.textContent.trim(), r.top, r.height];
            }));
            check(larghezza + ': «Modifica» e «Togli l’avviso» sulla stessa riga', comandi.map((c) => c[0]).join('|') === 'Modifica|Togli l’avviso'
                && comandi[0][1] === comandi[1][1] && comandi[0][2] === comandi[1][2]
                && await tutor.evaluate(() => document.documentElement.scrollWidth <= innerWidth), [JSON.stringify(comandi)]);
        }
        await tutor.setViewportSize({ width: 1280, height: 900 });
        await tutor.click('.module-card-actions a');
        await tutor.waitForLoadState('load');
        const modulo = await tutor.evaluate(() => [document.querySelector('.card h2').textContent, document.querySelector('#notice').value,
            document.querySelector('#visible_until').value, [...document.querySelectorAll('.form-actions .btn')].map((x) => x.textContent.trim()).join('|')]);
        check('il modulo ha già il testo e la data', JSON.stringify(modulo) === JSON.stringify(['Modifica l’avviso', TESTO, domani, 'Salva|Annulla']), [JSON.stringify(modulo)]);
        check('e dice che cosa succede', (await tutor.innerText('form.form')).includes('Se cambi il testo, l’avviso ricompare a tutti, anche a chi lo ha già letto, e il conto delle letture riparte da zero.'));
        await tutor.click('.form-actions a');
        await tutor.waitForLoadState('load');
        check('«Annulla» torna all’avviso, com’era', tutor.url() === scheda && riga() === prima);
        let dopo = await salva(tutor, null, null);
        check('salvato senza cambiare niente: resta com’è, con le letture', riga() === prima && letti() === 1 && dopo.includes('Avviso salvato.'));
        const fraTre = uno('SELECT CURDATE() + INTERVAL 3 DAY');
        await salva(tutor, null, fraTre);
        await stud.goto(BASE + '/');
        check('cambiata solo la data: le letture restano, e a chi ha letto non ricompare', riga() === prima.replace(domani, fraTre)
            && letti() === 1 && (await banner(stud)).length === 0, [riga()]);
        const admin2 = await entra('admin@test.it');
        await admin2.goto(scheda + '/modifica');
        await admin2.evaluate(() => { document.querySelector('form.form').noValidate = true; });
        await admin2.fill('#notice', 'Alle 19:00.');
        await admin2.fill('#visible_until', ieri);
        await admin2.click('form.form button[type="submit"]');
        await admin2.waitForLoadState('load');
        check('una data passata si rifiuta: resta il modulo di modifica, con il testo scritto', await admin2.isVisible('.alert-error')
            && (await admin2.inputValue('#notice')) === 'Alle 19:00.' && (await admin2.innerText('.card h2')) === 'Modifica l’avviso' && letti() === 1);
        dopo = await salva(admin2, 'Alle 19:00.', null);
        await stud.goto(BASE + '/');
        b = await banner(stud);
        check('cambiato il testo: ricompare a chi aveva letto, e il conto riparte', dopo.includes('Avviso modificato: ora ricompare a tutti.')
            && dopo.includes('Letto da 0 partecipanti su ' + membri) && b.length === 1 && b[0].testo.includes('Alle 19:00.'), [JSON.stringify(b)]);
        check('corretto dall’Amministratore, resta «da» chi l’ha scritto', b[0].titolo.endsWith(' da ' + nomeTutor));
        await fuori.goto(BASE + '/profilo');
        const negato = await invia(fuori, CERCHIO + '/avviso/modifica?', { notice: 'no', visible_until: domani });
        check('chi non è del gruppo non lo modifica', negato === 403 && uno('SELECT notice FROM group_notices WHERE group_id = ?', CERCHIO) === 'Alle 19:00.', [negato]);
        const id2 = uno('SELECT id FROM group_notices WHERE group_id = ?', CERCHIO);
        await stud.evaluate(async (u) => { const c = document.querySelector('input[name="_token"]'); await fetch(u, { method: 'POST', body: new URLSearchParams({ [c.name]: c.value }) }); }, '/avvisi/' + id + '/letto');
        check('«Ho letto» da una pagina rimasta aperta non vale per il testo nuovo', letti() === 0);
        await admin2.goto(scheda + '/modifica');
        esegui('UPDATE group_notices SET visible_until = CURDATE() - INTERVAL 1 DAY WHERE id = ?', id2);
        await admin2.click('form.form button[type="submit"]');
        await admin2.waitForLoadState('load');
        check('scaduto mentre si modificava: lo dice', (await admin2.innerText('main')).includes('L’avviso non è più in corso: scrivine uno nuovo.'));
        await admin2.goto(scheda + '/modifica');
        check('senza avviso in corso «modifica» porta al modulo nuovo', admin2.url() === scheda && (await admin2.innerText('.card h2')) === 'Nuovo avviso'
            && !(await admin2.innerText('main')).includes('non si può modificare'));
        await admin2.context().close();

        console.log('\nLa fine');
        esegui('UPDATE group_notices SET visible_until = CURDATE() WHERE id = ?', id2);
        await stud.goto(BASE + '/');
        check('l’ultimo giorno si vede ancora', (await banner(stud)).length === 1);
        esegui('UPDATE group_notices SET visible_until = CURDATE() - INTERVAL 1 DAY WHERE id = ?', id2);
        await stud.goto(BASE + '/');
        await tutor.goto(BASE + '/admin/groups/' + CERCHIO + '/avviso');
        check('il giorno dopo no, e chi scrive ritrova il modulo', (await banner(stud)).length === 0 && await tutor.$('#notice') !== null);
        const admin = await entra('admin@test.it');
        await admin.goto(BASE + '/admin/groups/' + CERCHIO + '/avviso');
        await admin.fill('#notice', 'Dall’Amministratore.');
        await admin.click('form.form button[type="submit"]');
        await admin.waitForLoadState('load');
        check('l’Amministratore ne scrive uno al posto di quello scaduto', quanti(CERCHIO) === 1 && uno('SELECT notice FROM group_notices WHERE group_id = ?', CERCHIO) === 'Dall’Amministratore.');
        await admin.click('form[action$="/togli"] button');
        await admin.waitForLoadState('load');
        await stud.goto(BASE + '/');
        check('«Togli l’avviso»: non c’è più per nessuno', quanti(CERCHIO) === 0 && (await banner(stud)).length === 0 && await admin.$('#notice') !== null);
    } finally {
        pulisci();
        await browser.close();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
