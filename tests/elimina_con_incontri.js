/**
 * Un modulo o un corso con incontri non ancora conclusi non si elimina
 * (01/01/2027, Alessandro): gli invitati non avrebbero la disdetta. E le
 * conferme dicono che cosa si perde davvero.
 *
 * Crea un corso pubblicato e una bozza presso il supervisore, con un
 * incontro futuro e uno concluso, e prova a eliminarli dalle pagine; poi
 * toglie gli incontri futuri e riprova. Gli incontri nascono nel database,
 * senza Google e senza email. Alla fine toglie tutto.
 *
 * Esecuzione:  node tests/elimina_con_incontri.js   (server di sviluppo
 * acceso, semina dei permessi fatta: entra come admin@test.it)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[elimina-incontri]';
const SUPERVISORE = 'supervisore@elimina-incontri.invalid';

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

const uno = (sql, ...a) => php('$s = $pdo->prepare($argv[1]); $s->execute(array_slice($argv, 2)); echo (string) $s->fetchColumn();', sql, ...a).trim();
const nuovo = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2)); echo $pdo->lastInsertId();', sql, ...a).trim();

function togli() {
    nuovo('DELETE FROM live_sessions WHERE title LIKE ?', MARCHIO + '%');
    nuovo('DELETE FROM courses WHERE title LIKE ?', MARCHIO + '%');
    nuovo('DELETE FROM users WHERE email = ?', SUPERVISORE);
}

async function entra(browser, email) {
    const page = await (await browser.newContext()).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    return page;
}

/** Preme «Elimina» e accetta la conferma: torna la domanda e il messaggio d'errore. */
async function elimina(page, pagina, azione) {
    await page.goto(BASE + pagina);
    let domanda = '';
    page.once('dialog', (d) => { domanda = d.message(); d.accept(); });
    await page.locator('form[action="' + azione + '"] button').evaluate((b) => b.click());
    await page.waitForLoadState('networkidle');
    const errore = page.locator('.alert-error');
    return { domanda, errore: await errore.count() ? (await errore.first().textContent()).replace(/\s+/g, ' ').trim() : '' };
}

(async () => {
    togli();
    const admin = uno("SELECT id FROM users WHERE email = 'admin@test.it'");
    const incontro = (modulo, quando) => nuovo('INSERT INTO live_sessions (module_id, title, starts_at, ends_at, created_by)'
        + ` VALUES (?, ?, NOW() + INTERVAL ${quando} HOUR, NOW() + INTERVAL ${quando + 1} HOUR, ?)`, modulo, MARCHIO + ' incontro', admin);
    const corso = nuovo("INSERT INTO courses (title, slug, is_published, created_by) VALUES (?, 'elimina-incontri', 1, ?)", MARCHIO + ' corso', admin);
    const primo = nuovo("INSERT INTO modules (course_id, title, position) VALUES (?, 'Uno', 1)", corso);
    const secondo = nuovo("INSERT INTO modules (course_id, title, position) VALUES (?, 'Due', 2)", corso);
    incontro(primo, -48);
    const futuro = incontro(primo, 48);
    const inCorso = nuovo('INSERT INTO live_sessions (module_id, title, starts_at, ends_at, created_by)'
        + ' VALUES (?, ?, NOW() - INTERVAL 10 MINUTE, NOW() + INTERVAL 50 MINUTE, ?)', secondo, MARCHIO + ' in corso', admin);
    nuovo("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at)"
        + " SELECT ?, password_hash, 'Prova', 'Supervisore', 'supervisore', 1, NOW(), NOW() FROM users WHERE email = 'admin@test.it'", SUPERVISORE);
    const bozza = nuovo("INSERT INTO courses (title, slug, is_published, presso, created_by) VALUES (?, 'elimina-incontri-bozza', 0, 'supervisore', ?)", MARCHIO + ' bozza', admin);
    const suo = nuovo("INSERT INTO modules (course_id, title, position) VALUES (?, 'Bozza', 1)", bozza);
    incontro(suo, 48);
    incontro(suo, 96);
    const ce = (tabella, id) => uno(`SELECT COUNT(*) FROM ${tabella} WHERE id = ?`, id) === '1';
    const browser = await chromium.launch();

    try {
        const page = await entra(browser, 'admin@test.it');
        let r = await elimina(page, '/courses/' + corso, '/modules/' + primo + '/delete');
        check('modulo con un incontro futuro: resta, e il messaggio dice che cosa fare', ce('modules', primo) && ce('live_sessions', futuro)
            && r.errore === 'Questo modulo ha 1 incontro in calendario. Eliminalo prima da Sessioni live: gli invitati riceveranno la disdetta.', [r.errore]);
        check('la conferma del modulo nomina tentativi, presenze e Tre parole', ['lezioni', 'questionario con i tentativi', 'incontri conclusi con le presenze', 'Tre parole', 'Bacheca']
            .every((x) => r.domanda.includes(x)), [r.domanda]);
        r = await elimina(page, '/courses/' + corso, '/modules/' + secondo + '/delete');
        check('anche con un incontro in corso adesso', ce('modules', secondo) && r.errore.includes('ha 1 incontro in calendario'), [r.errore]);

        r = await elimina(page, '/admin/courses', '/admin/courses/' + corso + '/delete');
        check('corso, dall\'elenco: resta, e li conta tutti e due', ce('courses', corso)
            && r.errore === 'Questo corso ha 2 incontri in calendario. Eliminali prima da Sessioni live: gli invitati riceveranno la disdetta.', [r.errore]);
        check('la conferma dell\'elenco non dice piu\' che si perdono gli attestati',
            r.domanda === 'Eliminare definitivamente questo corso e i suoi dati? Gli attestati già rilasciati restano.', [r.domanda]);
        r = await elimina(page, '/admin/courses/' + corso + '/edit', '/admin/courses/' + corso + '/delete');
        check('corso, dalla sua scheda: lo stesso', ce('courses', corso) && r.errore.includes('ha 2 incontri in calendario'), [r.errore]);

        const capo = await entra(browser, SUPERVISORE);
        r = await elimina(capo, '/courses/' + bozza, '/modules/' + suo + '/delete');
        check('il supervisore, che non gestisce le sessioni live, lo chiede all\'Amministratore', ce('modules', suo)
            && r.errore === 'Questo modulo ha 2 incontri in calendario. Chiedi all’Amministratore di eliminarli prima da Sessioni live.', [r.errore]);

        nuovo('DELETE FROM live_sessions WHERE id IN (?, ?)', futuro, inCorso);
        r = await elimina(page, '/courses/' + corso, '/modules/' + primo + '/delete');
        check('tolto l\'incontro futuro il modulo si elimina, anche con uno concluso', !ce('modules', primo) && r.errore === '', [r.errore]);
        r = await elimina(page, '/admin/courses', '/admin/courses/' + corso + '/delete');
        check('e anche il corso', !ce('courses', corso) && r.errore === '', [r.errore]);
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
