/**
 * Eliminare una categoria della Bacheca (29/12, Alessandro).
 *
 * Bastava aver tolto una risorsa, o non pubblicato una proposta, e la
 * categoria restava per sempre: diceva «Nessuna risorsa» ma non si poteva
 * eliminare, e quella risorsa non si vedeva da nessuna parte. Adesso si
 * elimina se non ha risorse pubblicate ne' proposte da valutare; la conferma
 * dice quante risorse tolte si cancellano con lei, con i loro file. Altrimenti
 * la frase dice che cosa fare. Lo stesso per l'Amministratore, nella scheda
 * del corso, e per il supervisore, in «Gestione categorie».
 *
 * Esecuzione:  node tests/bacheca_elimina_categoria.js   (server acceso,
 * semina dei permessi fatta: usa «[prova-permessi] mondo A»)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const NOME = '[elimina-categoria] prova';
const SUPERVISORE = 'supervisore@elimina-categoria.test';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 6).forEach((d) => console.log('         · ' + d));
}

const php = (codice, ...a) => execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
    + ' $pdo = App\\Core\\Database::connection();' + codice, '--', ...a.map(String)], { cwd: RADICE, encoding: 'utf8' });
const uno = (sql, ...a) => php('$s = $pdo->prepare($argv[1]); $s->execute(array_slice($argv, 2)); echo (string) $s->fetchColumn();', sql, ...a).trim();
const esegui = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2));', sql, ...a);
const file = (nome) => php('echo App\\Core\\Upload::absolutePath($argv[1]);', 'bacheca/' + nome).trim();

const CORSO = uno("SELECT id FROM courses WHERE title = '[prova-permessi] mondo A'");
const MODULO = uno('SELECT MIN(id) FROM modules WHERE course_id = ?', CORSO);
const AUTORE = uno("SELECT id FROM users WHERE email = 'stud@test.it'");
const FILE = file('elimina-categoria.txt');

function pulisci() {
    esegui('DELETE FROM board_categories WHERE name = ?', NOME);
    esegui('DELETE FROM users WHERE email = ?', SUPERVISORE);
    fs.rmSync(FILE, { force: true });
}

(async () => {
    pulisci();
    esegui("INSERT INTO users (first_name, last_name, email, password_hash, role, is_active, email_verified_at, welcome_seen_at) SELECT 'Prova', 'Supervisore', ?, password_hash, 'supervisore', 1, NOW(), NOW() FROM users WHERE email = 'tutor1@test.it'", SUPERVISORE);
    const browser = await chromium.launch();

    try {
        for (const [chi, email, pagina] of [
            ['Amministratore', 'admin@test.it', '/admin/courses/' + CORSO + '/edit'],
            ['Supervisore', SUPERVISORE, '/bacheca/corsi/' + CORSO + '/categorie'],
        ]) {
            console.log('\n' + chi);
            const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
            let detto = '';
            let accetta = false;
            page.on('dialog', (d) => { detto = d.message(); accetta ? d.accept() : d.dismiss(); });
            await page.goto(BASE + '/login');
            await page.fill('input[name="email"]', email);
            await page.fill('input[name="password"]', PASSWORD);
            await page.click('form.auth-form button[type="submit"]');
            await page.waitForLoadState('load');

            esegui("INSERT INTO board_categories (course_id, name, position) VALUES (?, ?, 99)", CORSO, NOME);
            const id = uno('SELECT MAX(id) FROM board_categories WHERE name = ?', NOME);
            const elimina = `form[action="/admin/bacheca/categorie/${id}/elimina"] button`;
            const risorsa = (stato, percorso = null) => esegui("INSERT INTO board_resources (course_id, category_id, module_id, author_id, title, kind, description, status, file_path)"
                + ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, \'\'))', CORSO, id, MODULO, AUTORE, 'Prova', 'altro', 'Prova', stato, percorso ?? '');
            const apri = async () => {
                await page.goto(BASE + pagina);
                await page.click(`li:has(form[action="/admin/bacheca/categorie/${id}"]) > details > summary`);
                return (await page.locator(`li:has(form[action="/admin/bacheca/categorie/${id}"]) .bacheca-cat-admin-azioni`).innerText()).trim();
            };
            const frase = async (attesa) => {
                const t = await apri();
                check('«' + attesa + '», senza «Elimina»', t.includes(attesa) && await page.locator(elimina).count() === 0, [t]);
            };
            const stato = (n, da, a) => esegui(`UPDATE board_resources SET status = ? WHERE category_id = ? AND status = ? LIMIT ${n}`, a, id, da);

            risorsa('published');
            await frase('Ha 1 risorsa pubblicata: spostala in un’altra categoria o toglila, poi potrai eliminarla.');
            risorsa('published', 'bacheca/elimina-categoria.txt');
            await frase('Ha 2 risorse pubblicate: spostale in un’altra categoria o toglile, poi potrai eliminarla.');
            stato(1, 'published', 'pending');
            await frase('Ha 1 risorsa pubblicata e 1 proposta da valutare: sposta o togli le risorse e valuta le proposte, poi potrai eliminarla.');
            stato(1, 'published', 'pending');
            await frase('Ha 2 proposte da valutare: valutale, poi potrai eliminarla.');

            fs.mkdirSync(path.dirname(FILE), { recursive: true });
            fs.writeFileSync(FILE, 'prova');
            const rifiutata = await page.evaluate(async (u) => {
                const t = document.querySelector('input[name="_token"]').value;
                return (await (await fetch(u, { method: 'POST', body: new URLSearchParams({ _token: t, torna: location.pathname.startsWith('/bacheca') ? 'bacheca' : '' }) })).text()).includes('ha risorse pubblicate o proposte da valutare');
            }, `/admin/bacheca/categorie/${id}/elimina`);
            check('un invio a mano è rifiutato: restano categoria, risorse e file', rifiutata
                && uno('SELECT COUNT(*) FROM board_resources WHERE category_id = ?', id) === '2' && fs.existsSync(FILE));

            stato(2, 'pending', 'discarded');
            await apri();
            await page.click(elimina);
            check('con sole risorse tolte «Elimina» c’è, e la conferma dice che cosa si perde',
                detto === 'Eliminando la categoria si cancellano anche 2 risorse tolte o non pubblicate e i rispettivi file.', [detto]);
            check('annullando non succede niente', uno('SELECT COUNT(*) FROM board_categories WHERE id = ?', id) === '1' && fs.existsSync(FILE));

            esegui('DELETE FROM board_resources WHERE category_id = ? AND file_path IS NULL', id);
            await apri();
            await page.click(elimina);
            check('una sola, al singolare', detto === 'Eliminando la categoria si cancella anche 1 risorsa tolta o non pubblicata e il suo file.', [detto]);

            accetta = true;
            await page.click(elimina);
            await page.waitForLoadState('load');
            check('confermando se ne vanno categoria, risorsa e file, e si torna nella stessa pagina',
                uno('SELECT COUNT(*) FROM board_categories WHERE id = ?', id) === '0' && uno('SELECT COUNT(*) FROM board_resources WHERE category_id = ?', id) === '0'
                && !fs.existsSync(FILE) && new URL(page.url()).pathname === pagina && (await page.innerText('main')).includes('eliminata.'));
            await page.context().close();
        }
    } finally {
        await browser.close();
        pulisci();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
