/**
 * Impostazioni › Privacy, «Account inattivi» e «Account in scadenza»
 * (01/01/2027, Alessandro, mockup). Le regole le prova
 * `tests/account_inattivi_test.php`; qui la pagina: l'interruttore nasce
 * spento, chiede conferma quando si accende e non quando si spegne; i tre
 * stati di uno studente in scadenza; niente esce dal riquadro sul telefono.
 *
 * Crea tre studenti fermi e li cancella; l'interruttore torna com'era. Le
 * email non partono: il giro di `bin/avvisi` qui non si lancia.
 *
 * Esecuzione:  node tests/account_inattivi.js   (server di sviluppo acceso,
 * semina dei permessi fatta: entra come admin@test.it)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const PAGINA = '/admin/settings/privacy';
const DOMINIO = '@inattivi-pagina.invalid';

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
const togli = () => esegui('DELETE FROM users WHERE email LIKE ?', '%' + DOMINIO);
const crea = (nome, visto) => esegui('INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, created_at, last_seen_at)'
    + " VALUES (?, 'x', ?, 'Prova', 'studente', 1, NOW(), '2024-03-05 10:00:00', " + (visto ? "'2024-06-07 10:00:00'" : 'NULL') + ')', nome.toLowerCase() + DOMINIO, nome);

const riga = (page, nome) => page.evaluate((nome) => {
    const tr = [...document.querySelectorAll('tbody tr')].find((r) => r.textContent.includes(nome));
    return tr ? [...tr.children].map((c) => c.textContent.replace(/\s+/g, ' ').trim()) : [];
}, nome);

(async () => {
    togli();
    const prima = uno("SELECT setting_value FROM settings WHERE setting_key = 'INACTIVE_ACCOUNTS_DELETE'");
    esegui("DELETE FROM settings WHERE setting_key = 'INACTIVE_ACCOUNTS_DELETE'");
    const browser = await chromium.launch();

    try {
        const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await page.click('form.auth-form button[type="submit"]');
        await page.waitForLoadState('networkidle');

        const scheda = page.locator('section.card', { has: page.locator('h2', { hasText: 'Account in scadenza' }) });
        const interruttore = page.locator('#inattivi-accesa');
        const salva = page.locator('form[action$="/inattivi"] button[type="submit"]');

        await page.goto(BASE + PAGINA);
        check('l\'interruttore nasce spento', !(await interruttore.isChecked()));
        check('senza nessuno il riquadro «Account in scadenza» non c\'e\'', await scheda.count() === 0);
        await page.goto(BASE + '/admin/settings');
        check('dalle Impostazioni si capisce dove sono gli account inattivi',
            (await page.locator('a[href="' + PAGINA + '"]').textContent()).includes('le richieste di cancellazione dei dati e gli account inattivi.'));

        crea('Anna', true);
        crea('Bruno', false);
        crea('Carla', true);
        await page.goto(BASE + PAGINA);
        check('spento, la tabella dice chi riceverebbe il primo avviso, senza date di scadenza',
            (await scheda.textContent()).includes('Se la accendi, questi studenti ricevono il primo avviso.')
            && (await scheda.locator('th').allTextContents()).join('|') === 'Studente|Ultimo accesso');
        let r = await riga(page, 'Anna');
        check('chi e\' entrato: la data dell\'ultimo accesso', r[1] === '07/06/2024', r);
        r = await riga(page, 'Bruno');
        check('chi non e\' mai entrato: «Nessun accesso», e quando si e\' registrato', r[1] === 'Nessun accesso Registrazione: 05/03/2024', r);

        let domanda = '';
        page.once('dialog', (d) => { domanda = d.message(); d.dismiss(); });
        await interruttore.check();
        await salva.click();
        await page.waitForTimeout(400);
        check('accendendolo chiede conferma, e «Annulla» non salva', domanda.startsWith('Accendere la cancellazione automatica?')
            && uno("SELECT COUNT(*) FROM settings WHERE setting_key = 'INACTIVE_ACCOUNTS_DELETE'") === '0', [domanda]);

        page.once('dialog', (d) => d.accept());
        await salva.click();
        await page.waitForLoadState('networkidle');
        check('confermato, resta acceso e lo dice', await interruttore.isChecked()
            && (await page.locator('.alert-success').textContent()).includes('Cancellazione automatica accesa.'));
        r = await riga(page, 'Anna');
        check('acceso, prima del giro: «In partenza», senza scadenza', r[2] === 'In partenza' && r[3] === '—', r);

        esegui('UPDATE users SET inactivity_notice_at = ?, inactivity_delete_on = ? WHERE email = ?', '2026-12-12 10:00:00', '2027-01-11', 'anna' + DOMINIO);
        esegui('UPDATE users SET inactivity_failed_at = NOW() WHERE email = ?', 'bruno' + DOMINIO);
        esegui('UPDATE users SET inactivity_notice_at = ?, inactivity_delete_on = ?, inactivity_failed_at = NOW() WHERE email = ?', '2026-12-14 10:00:00', '2027-01-13', 'carla' + DOMINIO);
        await page.goto(BASE + PAGINA);
        r = await riga(page, 'Anna');
        check('avvisata: le due date', r[2] === '12/12/2026' && r[3] === '11/01/2027', r);
        r = await riga(page, 'Bruno');
        check('email non partita: lo dice, e non c\'e\' scadenza', r[2] === 'Email non partita' && r[3] === '—', r);
        r = await riga(page, 'Carla');
        check('secondo avviso non partito: lo dice al posto della scadenza', r[2] === '14/12/2026' && r[3] === 'Secondo avviso non partito', r);

        for (const larghezza of [390, 320]) {
            await page.setViewportSize({ width: larghezza, height: 800 });
            const fuori = await scheda.evaluate((s) => {
                const bordo = s.getBoundingClientRect().right;
                return [...s.querySelectorAll('*')].filter((e) => e.getClientRects().length && e.getBoundingClientRect().right > bordo + 0.5).length;
            });
            check('telefono, ' + larghezza + ' px: niente esce dal riquadro', fuori === 0
                && await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), [String(fuori)]);
        }
        await page.setViewportSize({ width: 1280, height: 900 });

        let chiesto = false;
        page.once('dialog', (d) => { chiesto = true; d.accept(); });
        await interruttore.uncheck();
        await salva.click();
        await page.waitForLoadState('networkidle');
        check('spegnendolo non chiede niente, e gli avvisi si azzerano', !chiesto && !(await interruttore.isChecked())
            && uno('SELECT COUNT(*) FROM users WHERE inactivity_notice_at IS NOT NULL OR inactivity_failed_at IS NOT NULL') === '0');
    } finally {
        await browser.close();
        togli();
        esegui("DELETE FROM settings WHERE setting_key = 'INACTIVE_ACCOUNTS_DELETE'");
        if (prima !== '') {
            esegui("INSERT INTO settings (setting_key, setting_value) VALUES ('INACTIVE_ACCOUNTS_DELETE', ?)", prima);
        }
    }

    console.log('\nTotale: ' + ok + ' superati, ' + fail + ' falliti');
    process.exit(fail === 0 ? 0 : 1);
})().catch((e) => {
    console.error(e);
    togli();
    process.exit(1);
});
