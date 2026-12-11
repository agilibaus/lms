/**
 * La foto del profilo scattata con il telefono (11/12, Alessandro): caricata
 * dal profilo, una foto salvata di lato con il dato EXIF «Orientation» si
 * salva dritta. Le altre immagini (gruppo, copertina, logo, sfondo) le prova
 * tests/orientamento_test.php; questa passa da is_uploaded_file() e si prova
 * caricandola dalla pagina.
 *
 * Un assistente di prova carica dal suo profilo la stessa foto girata a
 * destra, girata a sinistra e gia' dritta; dopo ogni caricamento la foto
 * salvata ha il rosso sopra e il blu sotto. Alla fine l'utente e le sue foto
 * si tolgono.
 *
 * Esecuzione:  node tests/orientamento_foto.js   (server di sviluppo acceso)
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
const EMAIL = 'orientamento-foto@esempio.invalid';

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
    'require "vendor/autoload.php"; require "config/config.php"; require "tests/aiuti/foto_telefono.php"; $db = App\\Core\\Database::connection();' + codice,
    '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' });

const togli = () => php('$s = $db->prepare("SELECT id FROM users WHERE email = ?"); $s->execute([$argv[1]]); $id = (int) $s->fetchColumn();'
    + ' if ($id > 0) { $d = App\\Core\\Upload::absolutePath("avatars/" . $id); foreach (glob($d . "/*") ?: [] as $f) { @unlink($f); } @rmdir($d); }'
    + ' $db->prepare("DELETE FROM users WHERE email = ?")->execute([$argv[1]]);', EMAIL);

(async () => {
    togli();
    php('$db->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at) VALUES (?, ?, \'Prova\', \'Orientamento\', \'assistente\', 1, NOW(), NOW())")->execute([$argv[1], password_hash($argv[2], PASSWORD_DEFAULT)]);', EMAIL, PASSWORD);
    const cartella = fs.mkdtempSync(path.join(os.tmpdir(), 'orientamento-'));
    const browser = await chromium.launch();

    try {
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', EMAIL);
        await page.fill('input[name="password"]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);

        console.log('La foto del profilo, caricata dal profilo');
        for (const [valore, come] of [[6, 'girata a destra'], [8, 'girata a sinistra'], [1, 'già dritta']]) {
            const file = path.join(cartella, `telefono-${valore}.jpg`);
            php('file_put_contents($argv[1], jpgConOrientamento(fotoDiLato(rossoSopraBluSotto(600, 800), (int) $argv[2]), (int) $argv[2]));', file, valore);

            await page.goto(BASE + '/profilo');
            const modulo = page.locator('form:has(input[type="file"][name="avatar"])');
            await modulo.locator('input[name="avatar"]').setInputFiles(file);
            await Promise.all([page.waitForNavigation(), modulo.locator('button[type="submit"]').first().click()]);

            const esito = php('$s = $db->prepare("SELECT avatar_path FROM users WHERE email = ?"); $s->execute([$argv[1]]); $p = (string) $s->fetchColumn();'
                + ' $f = $p === "" ? "" : App\\Core\\Upload::absolutePath($p); echo $f !== "" && is_file($f) ? (dritta($f) ? "dritta" : "storta") : "nessuna foto";', EMAIL);
            check(`una foto ${come} si salva dritta (${esito})`, esito === 'dritta');
        }
    } finally {
        await browser.close();
        togli();
        fs.rmSync(cartella, { recursive: true, force: true });
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail === 0 ? 0 : 1);
})();
