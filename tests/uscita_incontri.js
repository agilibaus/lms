/**
 * Lo studente che esce dagli incontri ancora da venire (01/01/2027,
 * Alessandro): tolto dal gruppo, o dal corso se l'incontro e' di tutto il
 * corso, riceve un'email sola; se rientra riceve un invito nuovo. Non riceve
 * niente chi non aveva l'invito, chi resta atteso e chi ha l'account spento.
 *
 * Gli inviti si mettono in coda solo per gli incontri di prova. Alla fine
 * toglie tutto.
 *
 * Esecuzione:  node tests/uscita_incontri.js   (server di sviluppo acceso,
 * semina dei permessi fatta: entra come admin@test.it)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[uscita]';
const DOMINIO = '@uscita-incontri.invalid';
const IN_CODA = 'Avvisi in coda per 1 partecipante: partono al prossimo giro della posta, entro 15 minuti.';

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

const righe = (sql, ...a) => JSON.parse(php('$s = $pdo->prepare($argv[1]); $s->execute(array_slice($argv, 2)); echo json_encode($s->fetchAll());', sql, ...a));
const nuovo = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2)); echo $pdo->lastInsertId();', sql, ...a).trim();
const invita = (...incontri) => php('App\\Core\\Avvisi::inviti(false, array_map("intval", array_slice($argv, 1)));', ...incontri);

function togli() {
    nuovo('DELETE FROM email_queue WHERE to_email LIKE ?', '%' + DOMINIO);
    nuovo('DELETE FROM live_sessions WHERE title LIKE ?', MARCHIO + '%');
    nuovo('DELETE FROM `groups` WHERE name LIKE ?', MARCHIO + '%');
    nuovo('DELETE FROM courses WHERE title LIKE ?', MARCHIO + '%');
    nuovo('DELETE FROM users WHERE email LIKE ?', '%' + DOMINIO);
}

(async () => {
    togli();
    const corso = nuovo("INSERT INTO courses (title, slug, is_published, created_by) SELECT ?, 'uscita-incontri', 1, id FROM users WHERE email = 'admin@test.it'", MARCHIO + ' corso');
    const modulo = nuovo("INSERT INTO modules (course_id, title, position) VALUES (?, 'Modulo', 0)", corso);
    const gruppo = nuovo('INSERT INTO `groups` (name) VALUES (?)', MARCHIO + ' gruppo');
    const studente = (nome) => {
        const id = nuovo("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at) VALUES (?, 'x', ?, 'Prova', 'studente', 1, NOW())", nome + DOMINIO, nome);
        nuovo('INSERT INTO enrollments (user_id, course_id) VALUES (?, ?)', id, corso);
        return id;
    };
    const entraNel = (g, u) => nuovo('INSERT INTO group_members (group_id, user_id) VALUES (?, ?)', g, u);
    const incontro = (titolo, giorni, g, m) => nuovo("INSERT INTO live_sessions (title, starts_at, ends_at, group_id, module_id, created_by) SELECT ?, NOW() + INTERVAL ? DAY, NOW() + INTERVAL ? DAY + INTERVAL 1 HOUR, NULLIF(?, ''), NULLIF(?, ''), id FROM users WHERE email = 'admin@test.it'", MARCHIO + ' ' + titolo, giorni, giorni, g, m);
    const email = (nome) => righe('SELECT subject, body, attachments FROM email_queue WHERE to_email = ? ORDER BY id', nome + DOMINIO);
    const svuota = () => nuovo('DELETE FROM email_queue WHERE to_email LIKE ?', '%' + DOMINIO);
    const browser = await chromium.launch();

    try {
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await page.click('form.auth-form button[type="submit"]');
        await page.waitForLoadState('networkidle');

        const premi = async (pagina, azione) => {
            await page.goto(BASE + pagina);
            page.once('dialog', (d) => d.accept());
            await page.locator('form[action="' + azione + '"] button').first().evaluate((b) => b.click());
            await page.waitForLoadState('networkidle');
            return (await page.locator('.alert-success').first().textContent()).replace(/\s+/g, ' ').trim();
        };
        const dalGruppo = (u) => premi('/admin/groups/' + gruppo + '/edit', '/admin/groups/' + gruppo + '/members/' + u + '/delete');

        const [anna, bruno, carla, dario, elisa] = ['anna', 'bruno', 'carla', 'dario', 'elisa'].map(studente);
        [anna, bruno, carla, dario].forEach((u) => entraNel(gruppo, u));
        const primo = incontro('primo', 5, gruppo, '');
        const passato = incontro('passato', -5, gruppo, '');
        [anna, bruno, carla, dario].forEach((u) => nuovo('INSERT INTO live_session_invites (session_id, user_id) VALUES (?, ?)', passato, u));
        invita(primo);
        nuovo('INSERT INTO live_session_rsvps (session_id, user_id) VALUES (?, ?), (?, ?)', primo, anna, primo, bruno);
        svuota();

        // Un incontro solo
        let t = await dalGruppo(anna);
        let e = email('anna');
        check('tolta dal gruppo: il messaggio dice che l\'avviso e\' in coda', t.startsWith('Membro rimosso dal gruppo.') && t.includes(IN_CODA), [t]);
        check('un\'email sola, dell\'incontro da venire e non di quello passato', e.length === 1 && e[0].subject.startsWith('Non sei più fra i partecipanti: ' + MARCHIO + ' primo del '), e.map((x) => x.subject));
        check('il testo non parla di annullamento', e.length === 1 && e[0].body.includes('non sei più fra i partecipanti dell\'incontro "' + MARCHIO + ' primo"') && !e[0].body.includes('annullat'), e.map((x) => x.body));
        const ics = e.length === 1 ? Buffer.from(JSON.parse(e[0].attachments || '[]')[0]?.content || '', 'base64').toString() + e[0].attachments : '';
        check('l\'allegato toglie l\'incontro dal calendario', ics.includes('METHOD:CANCEL'), [ics.slice(0, 200)]);
        check('agli altri del gruppo niente', email('bruno').length === 0);
        check('il suo «Ci saro\'» non c\'e\' piu\', quello degli altri si\'', righe('SELECT user_id FROM live_session_rsvps WHERE session_id = ?', primo).map((r) => String(r.user_id)).join() === bruno);

        // Rientra
        svuota();
        entraNel(gruppo, anna);
        invita(primo);
        e = email('anna');
        check('se rientra riceve un invito nuovo', e.length === 1 && e[0].subject.includes(MARCHIO + ' primo') && !e[0].subject.startsWith('Non sei'), e.map((x) => x.subject));

        // Piu' incontri, dalla scheda dello studente
        const secondo = incontro('secondo', 9, gruppo, '');
        invita(secondo);
        svuota();
        t = await premi('/admin/users/' + bruno + '/edit', '/admin/users/' + bruno + '/groups/' + gruppo + '/delete');
        e = email('bruno');
        check('due incontri, dalla scheda dello studente: un\'email sola con tutte le date', t.startsWith('Utente rimosso dal gruppo.') && t.includes(IN_CODA)
            && e.length === 1 && e[0].subject.endsWith('— 2 incontri') && (e[0].body.match(/^- /gm) || []).length === 2, [t, ...e.map((x) => x.subject + '\n' + x.body)]);

        // Chi non riceve niente
        nuovo('DELETE FROM live_session_invites WHERE user_id = ? AND session_id IN (?, ?)', carla, primo, secondo);
        t = await dalGruppo(carla);
        check('chi non aveva ancora l\'invito: nessuna email, il messaggio di sempre', email('carla').length === 0 && !t.includes('Avvisi'), [t]);
        nuovo('UPDATE users SET is_active = 0 WHERE id = ?', dario);
        t = await dalGruppo(dario);
        check('chi ha l\'account disattivato: nessuna email, ma l\'invito non resta', email('dario').length === 0 && !t.includes('Avvisi')
            && righe('SELECT id FROM live_session_invites WHERE user_id = ? AND session_id IN (?, ?)', dario, primo, secondo).length === 0, [t]);

        // Tutto il corso
        const delCorso = incontro('del corso', 6, '', modulo);
        invita(delCorso);
        svuota();
        t = await dalGruppo(anna);
        e = email('anna');
        check('tolta dal gruppo, resta attesa all\'incontro di tutto il corso: l\'email non lo nomina', e.length === 1 && !e[0].body.includes('del corso') && e[0].subject.endsWith('— 2 incontri'), e.map((x) => x.body));
        svuota();
        t = await premi('/admin/courses/' + corso + '/edit', '/admin/courses/' + corso + '/enrollments/' + elisa + '/delete');
        e = email('elisa');
        check('tolta l\'iscrizione al corso: l\'email per l\'incontro di tutti gli iscritti', t.startsWith('Iscrizione rimossa.') && t.includes(IN_CODA)
            && e.length === 1 && e[0].subject.includes(MARCHIO + ' del corso del '), [t, ...e.map((x) => x.subject)]);

        // Il pannello
        await page.goto(BASE + '/admin/settings/email');
        check('i due testi si modificano in Messaggi email', await page.locator('a[href$="/voce/incontro_uscita"]').count() === 1 && await page.locator('a[href$="/voce/incontro_uscite"]').count() === 1, [page.url()]);
    } finally {
        await browser.close();
        togli();
    }

    console.log('\nTotale: ' + ok + ' superati, ' + fail + ' falliti');
    process.exit(fail === 0 ? 0 : 1);
})().catch((e) => {
    console.error(e);
    togli();
    process.exit(1);
});
