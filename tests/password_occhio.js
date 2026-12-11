/**
 * L'occhio nei campi della propria password (11/12, Alessandro): dentro il
 * campo, a destra, un pulsante con l'icona dell'occhio mostra la password in
 * chiaro e la rinasconde (variante A del mockup: l'icona sola, l'unica della
 * piattaforma, con il nome per i lettori di schermo).
 *
 * Le sei pagine dove si scrive la propria password: accesso, Registrati,
 * nuova password (dal link dell'email), primo accesso con la password
 * temporanea, Profilo › Password, e la creazione dell'Amministratore
 * nell'installazione (composta con PHP dalla riga di comando, come in
 * installer_spazi.js: sul server di sviluppo l'installazione e' chiusa).
 *
 * Su ogni campo, al computer e al telefono:
 * - c'e' un pulsante, uno solo, visibile, dentro il campo e a destra;
 * - ha il nome «Mostra la password» e aria-pressed «false»; si vede l'occhio;
 * - un clic mostra la password (type «text», aria-pressed «true», l'occhio
 *   barrato), un altro la rinasconde;
 * - da tastiera: Tab dal campo arriva al pulsante, la barra spaziatrice lo
 *   preme;
 * - il campo resta largo quanto il campo prima di lui o dopo di lui nello
 *   stesso modulo, e a 4 px dalla sua etichetta;
 * - inviando il modulo, il campo torna «password».
 * Senza JavaScript il pulsante non c'e' e il campo e' com'era.
 *
 * Crea uno studente con la password temporanea e un link di nuova password,
 * e li toglie alla fine.
 *
 * Esecuzione:  node tests/password_occhio.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const PRIMO = 'pw-occhio-primo@esempio.invalid';
const STUDENTE = 'stud@test.it';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
    }
}

const php = (codice, ...argomenti) => execFileSync('php', ['-r',
    'require "vendor/autoload.php"; require "config/config.php"; $db = App\\Core\\Database::connection();' + codice,
    '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' });

const togli = () => php('$db->prepare("DELETE FROM users WHERE email = ?")->execute([$argv[1]]);'
    + '$db->prepare("DELETE FROM user_tokens WHERE purpose = \'password_reset\' AND used_at IS NULL AND user_id = (SELECT id FROM users WHERE email = ?)")->execute([$argv[2]]);', PRIMO, STUDENTE);

const paginaInstallazione = () => execFileSync('php', ['-r', `define('LMS_INSTALLER', true);
$data = []; $error = null; $token = 'x';
ob_start(); include $argv[1] . '/admin.php'; $content = ob_get_clean();
$view = 'admin'; include $argv[1] . '/layout.php';`, path.join(RADICE, 'public', 'install', 'views')], { encoding: 'utf8' })
    .replace('<head>', `<head><base href="${BASE}/">`);

async function entra(page, email, password) {
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', password);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
}

/** I controlli su tutti i campi password della pagina aperta. */
async function provaPagina(page, nome) {
    const campi = await page.locator('input[type="password"]').count();
    check(`${nome}: ci sono campi password (${campi})`, campi > 0);

    for (let n = 0; n < campi; n++) {
        const campo = page.locator('input[type="password"], .campo-password > input').nth(n);
        const id = await campo.getAttribute('id');
        const qui = `${nome}, «${id}»`;
        const m = await page.evaluate((id) => {
            const i = document.getElementById(id);
            const R = (e) => e.getBoundingClientRect();
            const contenitore = i.closest('.campo-password');
            const pulsanti = contenitore ? [...contenitore.querySelectorAll('.campo-password-occhio')] : [];
            const b = pulsanti[0];
            const visibile = (e) => e && e.checkVisibility() && R(e).width > 0;
            const etichetta = document.querySelector(`label[for="${id}"]`);
            // Un altro campo a tutta riga dello stesso modulo, per la larghezza:
            // l'email se c'e' (nome e cognome di Registrati stanno affiancati),
            // altrimenti un altro campo password.
            const altro = [...i.form.querySelectorAll('input[type="email"]'), ...i.form.querySelectorAll('input[type="password"]')]
                .find((x) => x !== i && R(x).width > 0);
            return {
                pulsanti: pulsanti.length,
                visibile: visibile(b),
                dentro: b ? R(b).left >= R(i).left && R(b).right <= R(i).right && R(b).top >= R(i).top && R(b).bottom <= R(i).bottom : false,
                aDestra: b ? R(i).right - R(b).right : -1,
                nome: b ? b.getAttribute('aria-label') : null,
                premuto: b ? b.getAttribute('aria-pressed') : null,
                occhio: b ? visibile(b.querySelector('.icona-eye')) && !visibile(b.querySelector('.icona-eye-slash')) : false,
                etichettaCampo: etichetta ? R(i).top - R(etichetta).bottom : null,
                larghezza: R(i).width,
                larghezzaAltro: altro ? R(altro).width : null,
                testoSottoIcona: b ? R(i).right - R(b).left : 0,
                riempimentoDestro: parseFloat(getComputedStyle(i).paddingRight),
            };
        }, id);

        check(`${qui}: un pulsante, visibile, dentro il campo a destra`, m.pulsanti === 1 && m.visibile && m.dentro && m.aDestra >= 0 && m.aDestra <= 8,
            [JSON.stringify({ pulsanti: m.pulsanti, visibile: m.visibile, dentro: m.dentro, aDestra: m.aDestra })]);
        check(`${qui}: il testo non finisce sotto l'occhio`, m.riempimentoDestro >= m.testoSottoIcona, [`riempimento ${m.riempimentoDestro}, occhio ${m.testoSottoIcona.toFixed(1)}`]);
        check(`${qui}: «Mostra la password», non premuto, si vede l'occhio`, m.nome === 'Mostra la password' && m.premuto === 'false' && m.occhio,
            [JSON.stringify({ nome: m.nome, premuto: m.premuto, occhio: m.occhio })]);
        check(`${qui}: a 4 px dall'etichetta (${m.etichettaCampo})`, m.etichettaCampo !== null && Math.abs(m.etichettaCampo - 4) < 0.5);
        if (m.larghezzaAltro !== null) {
            check(`${qui}: largo quanto gli altri campi del modulo (${m.larghezza.toFixed(0)} e ${m.larghezzaAltro.toFixed(0)})`, Math.abs(m.larghezza - m.larghezzaAltro) < 0.5);
        }
        if (m.pulsanti !== 1 || !m.visibile) {
            continue;
        }

        const pulsante = page.locator(`#${id} ~ .campo-password-occhio`);
        await campo.fill('Segreta123');
        await pulsante.click();
        const aperto = await page.evaluate((id) => {
            const i = document.getElementById(id); const b = i.parentNode.querySelector('.campo-password-occhio');
            return { tipo: i.type, premuto: b.getAttribute('aria-pressed'), barrato: b.querySelector('.icona-eye-slash').checkVisibility() && !b.querySelector('.icona-eye').checkVisibility(), valore: i.value };
        }, id);
        check(`${qui}: un clic mostra la password, con l'occhio barrato`, aperto.tipo === 'text' && aperto.premuto === 'true' && aperto.barrato && aperto.valore === 'Segreta123', [JSON.stringify(aperto)]);
        await pulsante.click();
        check(`${qui}: un altro clic la rinasconde`, await campo.getAttribute('type') === 'password' && await pulsante.getAttribute('aria-pressed') === 'false');

        await campo.focus();
        await page.keyboard.press('Tab');
        const fuoco = await page.evaluate((id) => document.activeElement === document.getElementById(id).parentNode.querySelector('.campo-password-occhio'), id);
        await page.keyboard.press('Space');
        check(`${qui}: da tastiera, Tab arriva al pulsante e la barra lo preme`, fuoco && await campo.getAttribute('type') === 'text');

        // Inviando il modulo il campo torna «password» (l'invio vero si ferma qui).
        const tipoAllInvio = await page.evaluate((id) => {
            const i = document.getElementById(id);
            let tipo = null;
            i.form.addEventListener('submit', (e) => { e.preventDefault(); tipo = i.type; }, { once: true });
            i.form.requestSubmit ? i.form.dispatchEvent(new Event('submit', { cancelable: true })) : null;
            return tipo;
        }, id);
        check(`${qui}: inviando il modulo torna «password»`, tipoAllInvio === 'password', [String(tipoAllInvio)]);
        await campo.fill('');
    }
}

(async () => {
    togli();
    php('$db->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, must_change_password) VALUES (?, ?, \'Prova\', \'Occhio\', \'studente\', 1, NOW(), 1)")->execute([$argv[1], password_hash($argv[2], PASSWORD_DEFAULT)]);', PRIMO, PASSWORD);
    const token = php('$t = bin2hex(random_bytes(16)); $s = $db->prepare("SELECT id FROM users WHERE email = ?"); $s->execute([$argv[1]]);'
        + ' $db->prepare("INSERT INTO user_tokens (user_id, purpose, token_hash, expires_at) VALUES (?, \'password_reset\', ?, NOW() + INTERVAL 1 HOUR)")->execute([(int) $s->fetchColumn(), hash(\'sha256\', $t)]); echo $t;', STUDENTE);
    const installazione = paginaInstallazione();
    const browser = await chromium.launch();

    try {
        for (const larghezza of [1280, 375]) {
            console.log(`\n${larghezza} px`);
            const ctx = await browser.newContext({ viewport: { width: larghezza, height: 900 } });
            const page = await ctx.newPage();

            await page.goto(BASE + '/login');
            await provaPagina(page, 'Accesso');
            await page.goto(BASE + '/register');
            await provaPagina(page, 'Registrati');
            await page.goto(BASE + '/password/reimposta/' + token);
            await provaPagina(page, 'Nuova password');
            await entra(page, PRIMO, PASSWORD);
            await provaPagina(page, 'Primo accesso');
            await ctx.clearCookies();
            await entra(page, STUDENTE, PASSWORD);
            await page.goto(BASE + '/profilo/password');
            await provaPagina(page, 'Profilo › Password');
            await page.setContent(installazione, { waitUntil: 'load' });
            await provaPagina(page, 'Installazione, Amministratore');
            await ctx.close();
        }

        console.log('\nSenza JavaScript');
        const senza = await browser.newContext({ javaScriptEnabled: false });
        const pagina = await senza.newPage();
        await pagina.goto(BASE + '/login');
        const s = await pagina.evaluate(() => {
            const i = document.getElementById('password'); const b = i.parentNode.querySelector('.campo-password-occhio');
            return { tipo: i.type, pulsante: !!b, visibile: !!b && b.checkVisibility() };
        });
        check('il pulsante c\'è nella pagina ma non si vede, e il campo è «password»', s.pulsante && !s.visibile && s.tipo === 'password', [JSON.stringify(s)]);
        await senza.close();
    } finally {
        await browser.close();
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail === 0 ? 0 : 1);
})();
