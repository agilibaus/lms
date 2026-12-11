/**
 * La password temporanea per lo staff (11/12, Alessandro): nella scheda di
 * un utente (Utenti > Modifica utente) il riquadro «Password temporanea» c'e'
 * per ogni ruolo, non solo per gli studenti; con la 0362 era sparito dalle
 * schede dello staff insieme al riquadro dei gruppi. Non c'e' nella scheda
 * dell'Amministratore: la sua password si cambia dal profilo.
 *
 * - l'Amministratore vede il riquadro nella scheda di tutor, assistente,
 *   supervisore e studente, e non nella scheda dell'Amministratore;
 * - il pulsante, dalla scheda di un assistente, manda davvero la password:
 *   l'avviso lo dice, la password cambia e al primo accesso va cambiata;
 * - la richiesta mandata a mano per l'Amministratore riceve 403, e la sua
 *   password non cambia (se cambiasse, alla fine si rimette com'era).
 *
 * Crea un tutor, un assistente e un supervisore di prova e li toglie alla
 * fine.
 *
 * Esecuzione:  node tests/password_temporanea_staff.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const PROVE = {
    tutor: 'pwtemp-tutor@esempio.invalid',
    assistente: 'pwtemp-assistente@esempio.invalid',
    supervisore: 'pwtemp-supervisore@esempio.invalid',
};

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

const togli = () => php('$db->prepare("DELETE FROM users WHERE email IN (?, ?, ?)")->execute([$argv[1], $argv[2], $argv[3]]);', ...Object.values(PROVE));
const crea = (email, ruolo) => php('$db->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at) VALUES (?, ?, \'Prova\', \'Password\', ?, 1, NOW(), NOW())")->execute([$argv[1], password_hash($argv[3], PASSWORD_DEFAULT), $argv[2]]);', email, ruolo, PASSWORD);
const riga = (email) => JSON.parse(php('$s = $db->prepare("SELECT id, password_hash, must_change_password, password_changed_at FROM users WHERE email = ?"); $s->execute([$argv[1]]); echo json_encode($s->fetch(PDO::FETCH_ASSOC) ?: null);', email));

(async () => {
    togli();
    for (const [ruolo, email] of Object.entries(PROVE)) {
        crea(email, ruolo);
    }
    const admin = riga('admin@test.it');
    const browser = await chromium.launch();

    try {
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);

        const riquadro = async (email) => {
            await page.goto(BASE + '/admin/users/' + riga(email).id + '/edit');
            return page.locator('section.card', { has: page.locator('h2', { hasText: 'Password temporanea' }) }).count();
        };

        console.log('Il riquadro «Password temporanea» nella scheda');
        for (const [ruolo, email] of Object.entries(PROVE)) {
            check(`c'è nella scheda di un ${ruolo}`, await riquadro(email) === 1);
        }
        check('c\'è nella scheda di uno studente', await riquadro('stud@test.it') === 1);
        check('non c\'è nella scheda dell\'Amministratore', await riquadro('admin@test.it') === 0);

        console.log('Il pulsante, dalla scheda di un assistente');
        const prima = riga(PROVE.assistente);
        await page.goto(BASE + '/admin/users/' + prima.id + '/edit');
        const pulsante = page.locator('form[action$="/password"] button[type="submit"]');
        if (await pulsante.count() === 0) {
            check('il pulsante «Genera e invia password temporanea» c\'è', false);
        } else {
            await Promise.all([page.waitForNavigation(), pulsante.click()]);
            const avviso = (await page.locator('.alert').allTextContents()).join(' ').replace(/\s+/g, ' ').trim();
            const dopo = riga(PROVE.assistente);
            check('l\'avviso dice che la password è stata inviata', avviso.includes('Password temporanea inviata a ' + PROVE.assistente), [avviso]);
            check('la password è cambiata', dopo.password_hash !== prima.password_hash);
            check('al primo accesso va cambiata', Number(dopo.must_change_password) === 1);
        }

        console.log('La richiesta mandata a mano per l\'Amministratore');
        await page.goto(BASE + '/admin/users/' + prima.id + '/edit');
        const token = await page.locator('input[name="_token"]').first().getAttribute('value');
        const risposta = await page.request.post(BASE + '/admin/users/' + admin.id + '/password', { form: { _token: token }, maxRedirects: 0 });
        const adminDopo = riga('admin@test.it');
        check(`il server risponde 403 (${risposta.status()})`, risposta.status() === 403);
        check('la password dell\'Amministratore non cambia', adminDopo.password_hash === admin.password_hash
            && Number(adminDopo.must_change_password) === Number(admin.must_change_password));
    } finally {
        await browser.close();
        togli();
        // Se il blocco mancasse, la richiesta avrebbe cambiato la password
        // dell'Amministratore di prova: si rimette com'era.
        php('$db->prepare("UPDATE users SET password_hash = ?, must_change_password = ?, password_changed_at = ? WHERE id = ?")->execute([$argv[1], $argv[2], $argv[3] === "" ? null : $argv[3], $argv[4]]);',
            admin.password_hash, admin.must_change_password, admin.password_changed_at ?? '', admin.id);
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail === 0 ? 0 : 1);
})();
