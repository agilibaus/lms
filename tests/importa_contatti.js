/**
 * Importa utenti con telefono e citta' (10/12, Alessandro), dal Supervisore.
 *
 * - un utente nuovo si crea con telefono e citta';
 * - uno studente che esiste riceve solo i dati che gli mancano, e
 *   l'anteprima lo dice; uno scritto fra l'anteprima e la conferma non si
 *   sovrascrive;
 * - una riga dello staff si salta, con il motivo.
 *
 * Alla fine rimette i dati dello studente di prova e toglie gli utenti creati.
 *
 * Esecuzione:  node tests/importa_contatti.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const SUP = 'importa-supervisore@esempio.invalid';
const NUOVO = 'importa-nuovo@esempio.invalid';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.forEach((d) => console.log('         · ' + d));
    }
}

const php = (codice, ...argomenti) => execFileSync('php', ['-r',
    'require "vendor/autoload.php"; require "config/config.php"; $db = App\\Core\\Database::connection();' + codice,
    '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' });

const contatti = (email) => JSON.parse(php('$s = $db->prepare("SELECT phone, city FROM users WHERE email = ?"); $s->execute([$argv[1]]); echo json_encode($s->fetch(PDO::FETCH_ASSOC) ?: null);', email));
const scrivi = (email, phone, city) => php('$db->prepare("UPDATE users SET phone = ?, city = ? WHERE email = ?")->execute([$argv[2] === "" ? null : $argv[2], $argv[3] === "" ? null : $argv[3], $argv[1]]);', email, phone ?? '', city ?? '');
const togli = () => php('$db->prepare("DELETE FROM users WHERE email IN (?, ?)")->execute([$argv[1], $argv[2]]);', SUP, NUOVO);

(async () => {
    const studPrima = contatti('stud@test.it');
    const tutorPrima = contatti('tutor1@test.it');
    togli();
    php('$db->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at) VALUES (?, ?, \'Prova\', \'Supervisore\', \'supervisore\', 1, NOW(), NOW())")->execute([$argv[1], password_hash($argv[2], PASSWORD_DEFAULT)]);', SUP, PASSWORD);
    scrivi('stud@test.it', '', 'Bergamo');
    scrivi('tutor1@test.it', '', '');

    const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'importa-')), 'elenco.csv');
    fs.writeFileSync(file, 'email;nome;cognome;telefono;città\n'
        + NUOVO + ';Nuovo;Importato;340 1111111;Lecco\n'
        + 'stud@test.it;Studente;Prova;333 2222222;Como\n'
        + 'tutor1@test.it;Tutor;Uno;333 3333333;Monza\n');

    const browser = await chromium.launch();
    try {
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', SUP);
        await page.fill('input[name="password"]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);

        await page.goto(BASE + '/admin/users/importa');
        await page.setInputFiles('#file', file);
        await Promise.all([page.waitForNavigation(), page.click('form .form-actions button.btn-primary')]);
        const anteprima = await page.evaluate(() => ({
            avviso: document.querySelector('.alert')?.textContent.replace(/\s+/g, ' ').trim(),
            esiti: Object.fromEntries([...document.querySelectorAll('tbody tr')].map((tr) => [
                tr.querySelector('[data-label="Email"]').textContent.trim(),
                tr.querySelector('[data-label="Esito"]').textContent.replace(/\s+/g, ' ').trim(),
            ])),
            pulsante: document.querySelector('form .form-actions button.btn-primary')?.textContent.replace(/\s+/g, ' ').trim(),
        }));
        check('l’anteprima dice chi si crea, chi si aggiorna e chi si salta',
            anteprima.avviso === 'Verrà creato 1 utente, verrà aggiornato 1 utente che esiste già e 1 riga verrà saltata.'
            && anteprima.esiti[NUOVO] === 'Da creare'
            && anteprima.esiti['stud@test.it'] === 'Da aggiornare Esiste già: aggiungo il telefono. La città c’è già e non la cambio.'.replace('c’è', 'c\'è')
            && anteprima.esiti['tutor1@test.it'] === 'Saltata esiste già ed è dello staff: la salto'
            && anteprima.pulsante === 'Importa 1 e aggiorna 1', [JSON.stringify(anteprima)]);

        // Fra l'anteprima e la conferma qualcuno scrive il telefono: non si sovrascrive.
        scrivi('stud@test.it', '035 000000', 'Bergamo');
        await Promise.all([page.waitForNavigation(), page.click('form .form-actions button.btn-primary')]);
        const nuovo = contatti(NUOVO);
        const stud = contatti('stud@test.it');
        const tutor = contatti('tutor1@test.it');
        check('l’utente nuovo ha telefono e città', nuovo?.phone === '340 1111111' && nuovo?.city === 'Lecco', [JSON.stringify(nuovo)]);
        check('lo studente esistente non perde niente: telefono scritto nel frattempo e città restano',
            stud.phone === '035 000000' && stud.city === 'Bergamo', [JSON.stringify(stud)]);
        check('lo staff non cambia', tutor.phone === null && tutor.city === null, [JSON.stringify(tutor)]);

        // Lo stesso file con lo studente senza telefono: lo riceve.
        scrivi('stud@test.it', '', 'Bergamo');
        await page.goto(BASE + '/admin/users/importa');
        await page.setInputFiles('#file', file);
        await Promise.all([page.waitForNavigation(), page.click('form .form-actions button.btn-primary')]);
        await Promise.all([page.waitForNavigation(), page.click('form .form-actions button.btn-primary')]);
        const avviso = (await page.locator('.alert').allTextContents()).join(' ').replace(/\s+/g, ' ').trim();
        const dopo = contatti('stud@test.it');
        check('lo studente senza telefono lo riceve, la città resta, e il messaggio lo conta',
            dopo.phone === '333 2222222' && dopo.city === 'Bergamo' && avviso.endsWith('1 utente aggiornato.'), [avviso, JSON.stringify(dopo)]);
    } catch (e) {
        fail++;
        console.log('  FAIL ' + e.message);
    } finally {
        await browser.close();
        scrivi('stud@test.it', studPrima.phone, studPrima.city);
        scrivi('tutor1@test.it', tutorPrima.phone, tutorPrima.city);
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
