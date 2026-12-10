/**
 * Telefono e citta' nella scheda dell'utente (10/12, Alessandro): li scrive
 * anche lo staff, non solo la persona dal suo profilo.
 *
 * - l'Amministratore li salva nella scheda di uno studente, e lo studente li
 *   ritrova nel suo profilo; svuotati tornano vuoti;
 * - il Supervisore li salva nella scheda di uno studente;
 * - «Nuovo utente» li salva con l'utente;
 * - nel profilo e nella scheda le etichette dicono «(facoltativo)».
 *
 * Alla fine rimette i valori di prima e toglie gli utenti di prova.
 *
 * Esecuzione:  node tests/contatti_scheda.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const SUP = 'contatti-supervisore@esempio.invalid';
const NUOVO = 'contatti-nuovo@esempio.invalid';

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

const contatti = (email) => JSON.parse(php('$s = $db->prepare("SELECT id, phone, city FROM users WHERE email = ?"); $s->execute([$argv[1]]); echo json_encode($s->fetch(PDO::FETCH_ASSOC) ?: null);', email));
const scrivi = (email, phone, city) => php('$db->prepare("UPDATE users SET phone = ?, city = ? WHERE email = ?")->execute([$argv[2] === "" ? null : $argv[2], $argv[3] === "" ? null : $argv[3], $argv[1]]);', email, phone ?? '', city ?? '');
const togli = () => php('$db->prepare("DELETE FROM users WHERE email IN (?, ?)")->execute([$argv[1], $argv[2]]);', SUP, NUOVO);

async function entra(browser, email) {
    const page = await (await browser.newContext()).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
    return page;
}

async function salvaScheda(page, id, phone, city) {
    await page.goto(BASE + '/admin/users/' + id + '/edit');
    if (await page.locator('form.form #phone').count() === 0) {
        return '(campi assenti)';
    }
    await page.fill('form.form #phone', phone);
    await page.fill('form.form #city', city);
    await Promise.all([page.waitForNavigation(), page.click('form.form .form-actions button[type="submit"]')]);
    return (await page.locator('.alert').allTextContents()).join(' ').replace(/\s+/g, ' ').trim();
}

(async () => {
    const prima = contatti('stud@test.it');
    togli();
    php('$db->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at) VALUES (?, ?, \'Prova\', \'Supervisore\', \'supervisore\', 1, NOW(), NOW())")->execute([$argv[1], password_hash($argv[2], PASSWORD_DEFAULT)]);', SUP, PASSWORD);
    const browser = await chromium.launch();

    try {
        console.log("L'Amministratore");
        const admin = await entra(browser, 'admin@test.it');
        await admin.goto(BASE + '/admin/users/' + prima.id + '/edit');
        const etichette = await admin.evaluate(() => ['city', 'phone'].map((c) => document.querySelector(`form.form label[for="${c}"]`)?.textContent.trim() ?? null));
        check('nella scheda «Città (facoltativo)» e «Telefono (facoltativo)»',
            JSON.stringify(etichette) === JSON.stringify(['Città (facoltativo)', 'Telefono (facoltativo)']), [JSON.stringify(etichette)]);

        let avviso = await salvaScheda(admin, prima.id, '  333 1234567 ', 'Bergamo');
        let dopo = contatti('stud@test.it');
        check('salva telefono e città dello studente', dopo.phone === '333 1234567' && dopo.city === 'Bergamo', [avviso, JSON.stringify(dopo)]);

        const stud = await entra(browser, 'stud@test.it');
        await stud.goto(BASE + '/profilo');
        const profilo = await stud.evaluate(() => ({
            phone: document.querySelector('#phone')?.value, city: document.querySelector('#city')?.value,
            etichette: ['city', 'phone'].map((c) => document.querySelector(`label[for="${c}"]`)?.textContent.trim() ?? null),
        }));
        check('lo studente li ritrova nel profilo, con «(facoltativo)»', profilo.phone === '333 1234567' && profilo.city === 'Bergamo'
            && JSON.stringify(profilo.etichette) === JSON.stringify(['Città (facoltativo)', 'Telefono (facoltativo)']), [JSON.stringify(profilo)]);

        avviso = await salvaScheda(admin, prima.id, '', '');
        dopo = contatti('stud@test.it');
        check('svuotati tornano vuoti', dopo.phone === null && dopo.city === null, [avviso, JSON.stringify(dopo)]);

        console.log('Il Supervisore');
        const sup = await entra(browser, SUP);
        avviso = await salvaScheda(sup, prima.id, '035 123456', 'Brescia');
        dopo = contatti('stud@test.it');
        check('salva telefono e città dello studente', dopo.phone === '035 123456' && dopo.city === 'Brescia', [avviso, JSON.stringify(dopo)]);

        console.log('Nuovo utente');
        await admin.goto(BASE + '/admin/users/create');
        await admin.fill('form.form #first_name', 'Contatti');
        await admin.fill('form.form #last_name', 'Nuovo');
        await admin.fill('form.form #email', NUOVO);
        await admin.fill('form.form #phone', '340 0000000');
        await admin.fill('form.form #city', 'Milano');
        await Promise.all([admin.waitForNavigation(), admin.click('form.form .form-actions button[type="submit"]')]);
        const nuovo = contatti(NUOVO);
        check('«Nuovo utente» salva telefono e città', nuovo?.phone === '340 0000000' && nuovo?.city === 'Milano', [JSON.stringify(nuovo)]);
    } catch (e) {
        fail++;
        console.log('  FAIL ' + e.message);
    } finally {
        await browser.close();
        scrivi('stud@test.it', prima.phone, prima.city);
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
