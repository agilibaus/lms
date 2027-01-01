/**
 * «Entra» apre Meet in una seconda scheda, da ogni pagina (01/01/2027,
 * Alessandro): chiudendo la riunione Pistacchio e' ancora li'. Nell'elenco
 * dell'Agenda si apriva nella stessa.
 *
 * Crea un incontro «[entra] …» che comincia fra cinque minuti, per il
 * gruppo e il modulo dello studente, e alla fine lo cancella. Guarda
 * Agenda, Sessioni live (computer e telefono, studente e tutor), la pagina
 * dell'incontro e la lezione; nell'Agenda preme davvero. Meet non si
 * contatta: il link dell'incontro di prova porta a `/salute`.
 *
 * Esecuzione:  node tests/entra_scheda.js   (server di sviluppo acceso,
 * semina dei permessi fatta: entra come stud@test.it e tutor1@test.it)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const FINTO = BASE + '/salute';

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
const esegui = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2));', sql, ...a);
const togli = () => esegui("DELETE FROM live_sessions WHERE title LIKE '[entra] %'");

async function entra(browser, email, larghezza) {
    const contesto = await browser.newContext({ viewport: { width: larghezza, height: 900 } });
    const page = await contesto.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    return page;
}

/** Ogni collegamento d'ingresso all'incontro nella pagina. */
async function prova(page, nome, indirizzo, id) {
    await page.goto(BASE + indirizzo);
    const link = await page.evaluate((href) => [...document.querySelectorAll('a[href="' + href + '"]')].map((a) => ({
        target: a.target, rel: a.rel, visibile: a.getClientRects().length > 0,
    })), '/live/' + id + '/join');
    check(nome + ': «Entra» c\'e\', e si apre in una seconda scheda',
        link.some((l) => l.visibile) && link.every((l) => l.target === '_blank' && l.rel.includes('noopener')), [JSON.stringify(link)]);
}

(async () => {
    togli();
    const studente = uno("SELECT id FROM users WHERE email = 'stud@test.it'");
    const corso = uno("SELECT id FROM courses WHERE title = '[prova-permessi] mondo A'");
    const gruppo = uno('SELECT gm.group_id FROM group_members gm JOIN group_course_access g ON g.group_id = gm.group_id'
        + ' WHERE gm.user_id = ? AND g.course_id = ? LIMIT 1', studente, corso);
    const lezione = uno('SELECT l.id FROM lessons l JOIN modules m ON m.id = l.module_id WHERE m.course_id = ?'
        + ' ORDER BY m.position, m.id, l.position, l.id LIMIT 1', corso);
    const modulo = uno('SELECT module_id FROM lessons WHERE id = ?', lezione);
    const admin = uno("SELECT id FROM users WHERE email = 'admin@test.it'");
    esegui('INSERT INTO live_sessions (module_id, group_id, title, starts_at, ends_at, meet_link, created_by, created_at)'
        + " VALUES (?, ?, '[entra] incontro', NOW() + INTERVAL 5 MINUTE, NOW() + INTERVAL 65 MINUTE, ?, ?, NOW())",
        modulo, gruppo, FINTO, admin);
    const id = uno("SELECT id FROM live_sessions WHERE title = '[entra] incontro'");
    const browser = await chromium.launch();

    try {
        for (const [dove, larghezza] of [['computer', 1280], ['telefono', 390]]) {
            const page = await entra(browser, 'stud@test.it', larghezza);
            await prova(page, 'Studente, ' + dove + ', Agenda', '/agenda?vista=elenco', id);
            await prova(page, 'Studente, ' + dove + ', Sessioni live', '/live', id);
            await prova(page, 'Studente, ' + dove + ', pagina dell\'incontro', '/live/' + id, id);
            await prova(page, 'Studente, ' + dove + ', lezione', '/lessons/' + lezione, id);

            await page.goto(BASE + '/agenda?vista=elenco');
            const comando = page.locator('.agenda-azioni a[href="/live/' + id + '/join"]').first();
            const nome = (await comando.textContent()).replace(/\s+/g, ' ').trim();
            check('Agenda, ' + dove + ': un lettore di schermo sente che si apre una scheda nuova',
                nome === 'Entra (si apre in una nuova scheda)', [nome]);
            const nuova = page.waitForEvent('popup', { timeout: 5000 }).catch(() => null);
            await comando.click();
            const scheda = await nuova;
            await scheda?.waitForLoadState();
            check('Agenda, ' + dove + ': premendolo Meet sta nella scheda nuova e l\'Agenda resta aperta',
                scheda !== null && scheda.url() === FINTO && page.url().includes('/agenda'),
                [scheda === null ? 'nessuna scheda nuova' : scheda.url(), page.url()]);
            await page.context().close();
        }

        for (const [dove, larghezza] of [['computer', 1280], ['telefono', 390]]) {
            const page = await entra(browser, 'tutor1@test.it', larghezza);
            await prova(page, 'Tutor, ' + dove + ', Agenda', '/agenda?vista=elenco', id);
            await prova(page, 'Tutor, ' + dove + ', Sessioni live', '/live', id);
            await page.context().close();
        }

        check('la presenza dello studente si registra come prima',
            uno('SELECT COUNT(*) FROM live_session_attendance WHERE session_id = ? AND user_id = ?', id, studente) === '1');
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
