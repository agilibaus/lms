/**
 * Il tutor del gruppo deve essere un tutor (18/12, Alessandro). Un tutor
 * diventato supervisore restava registrato come tutor del suo gruppo, e da
 * supervisore ha posto una domanda del giro del cerchio; gli studenti
 * vedevano la sua foto come un'immagine rotta.
 *
 * COSA VERIFICA:
 *
 *   1. **Il tutor** pone la domanda al suo gruppo (la controprova).
 *   2. **Il cambio di ruolo**: un tutor che diventa supervisore non e' piu'
 *      il tutor dei suoi gruppi, e il messaggio in Utenti lo dice, al
 *      singolare e al plurale.
 *   3. **Il ruolo si guarda sempre**: un supervisore registrato come tutor
 *      del gruppo (dato scritto a mano) non vede il campo della domanda, e
 *      il server rifiuta la domanda mandata a mano.
 *   4. **Il salvataggio del gruppo** rifiuta come tutor chi non e' tutor,
 *      anche con un modulo mandato a mano; un tutor vero si salva.
 *   6. **Il tutor disattivato** resta tutor dei suoi gruppi: il messaggio
 *      avvisa che i gruppi non hanno un tutor attivo, e nel menu «Tutor
 *      responsabile» ha «(disattivato)» accanto al nome.
 *   5. **La foto**: allo studente, la domanda di chi non fa piu' parte del
 *      gruppo mostra la sagoma, non un'immagine che il server rifiuta;
 *      all'Amministratore, che la puo' vedere, la foto.
 *
 * Esecuzione:  node tests/tutor_del_gruppo.js   (server di sviluppo acceso,
 * dopo `php tests/semina_permessi.php`)
 *
 * Utenti e gruppi di prova si creano e si tolgono.
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const TUTOR = 'tutor-del-gruppo@test.it';
const TUTOR_DUE = 'tutor-del-gruppo-due@test.it';
const STUDENTE = 'tutor-del-gruppo-studente@test.it';
const TUTOR_TRE = 'tutor-del-gruppo-tre@test.it';
const GRUPPI = ['[prova] tutor del gruppo', '[prova] tutor del gruppo 2', '[prova] tutor del gruppo 3'];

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

const valore = (sql, ...a) => php('$s = $pdo->prepare($argv[1]); $s->execute(array_slice($argv, 2)); echo $s->fetchColumn();', sql, ...a).trim();
const esegui = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2));', sql, ...a);

function pulisci() {
    for (const g of GRUPPI) {
        esegui('DELETE FROM `groups` WHERE name = ?', g);
    }
    for (const e of [TUTOR, TUTOR_DUE, TUTOR_TRE, STUDENTE]) {
        esegui('DELETE FROM users WHERE email = ?', e);
    }
}

function creaUtente(email, ruolo, nome) {
    php('App\\Models\\UserModel::create($argv[1], $argv[2], $argv[3], "Prova");', email, PASSWORD, nome);
    esegui("UPDATE users SET role = ?, name_display = 'full', welcome_seen_at = NOW() WHERE email = ?", ruolo, email);
    return Number(valore('SELECT id FROM users WHERE email = ?', email));
}

function creaGruppo(nome, tutorId) {
    esegui('INSERT INTO `groups` (name, tutor_id) VALUES (?, ?)', nome, tutorId);
    return Number(valore('SELECT id FROM `groups` WHERE name = ?', nome));
}

async function entra(browser, email) {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    if (page.url().includes('/login')) {
        throw new Error('accesso non riuscito per ' + email);
    }
    return { ctx, page };
}

const domande = (gruppo) => Number(valore('SELECT COUNT(*) FROM group_questions WHERE group_id = ?', gruppo));
const tutorDi = (gruppo) => valore('SELECT COALESCE(tutor_id, 0) FROM `groups` WHERE id = ?', gruppo);

async function cambiaRuolo(admin, utente, ruolo) {
    await admin.goto(BASE + '/admin/users/' + utente + '/edit');
    await admin.selectOption('select#role', ruolo);
    await Promise.all([admin.waitForNavigation(), admin.locator('form.form button.btn-primary').first().click()]);
    return (await admin.locator('.alert').first().innerText().catch(() => '')).trim();
}

(async () => {
    const browser = await chromium.launch();

    try {
        pulisci();
        const tutorUno = Number(valore("SELECT id FROM users WHERE email = 'tutor1@test.it'"));
        const fotoTutorUno = valore('SELECT avatar_path FROM users WHERE id = ?', tutorUno);
        const tutor = creaUtente(TUTOR, 'tutor', 'Tiziana');
        esegui('UPDATE users SET avatar_path = ? WHERE id = ?', fotoTutorUno, tutor);
        const tutorDue = creaUtente(TUTOR_DUE, 'tutor', 'Teodoro');
        esegui('UPDATE users SET avatar_path = ? WHERE id = ?', fotoTutorUno, tutorDue);
        const studente = creaUtente(STUDENTE, 'studente', 'Sara');
        const gruppo = creaGruppo(GRUPPI[0], tutor);
        creaGruppo(GRUPPI[1], tutorDue);
        creaGruppo(GRUPPI[2], tutorDue);
        esegui('INSERT INTO group_members (group_id, user_id) VALUES (?, ?)', gruppo, studente);

        console.log('1. Il tutor pone la domanda al suo gruppo');
        const t = await entra(browser, TUTOR);
        await t.page.goto(BASE + '/gruppi/' + gruppo);
        const campo = t.page.locator('textarea[name="question"]');
        if (await campo.count()) {
            await t.page.evaluate(() => { const d = document.querySelector('textarea[name="question"]').closest('details'); if (d) { d.open = true; } });
            await campo.fill('Domanda del tutor');
            await Promise.all([t.page.waitForNavigation(), campo.locator('xpath=ancestor::form').locator('button[type=submit]').first().click()]);
        }
        check('la domanda del tutor c\'e\'', domande(gruppo) === 1, [String(domande(gruppo))]);
        await t.ctx.close();

        console.log('\n2. Il cambio di ruolo');
        const a = await entra(browser, 'admin@test.it');
        let messaggio = await cambiaRuolo(a.page, tutor, 'supervisore');
        check('un gruppo: «Era tutor di 1 gruppo: ora è senza tutor.», con la domanda aperta del giro', messaggio === 'Utente aggiornato. Era tutor di 1 gruppo: ora è senza tutor. Assegnane uno nuovo in Gruppi: la domanda aperta del giro resta finché il nuovo tutor non ne propone una nuova.', [messaggio]);
        check('…e il gruppo e\' senza tutor', tutorDi(gruppo) === '0', [tutorDi(gruppo)]);
        messaggio = await cambiaRuolo(a.page, tutorDue, 'supervisore');
        check('due gruppi: «Era tutor di 2 gruppi: ora sono senza tutor.», con la domanda aperta del giro', messaggio === 'Utente aggiornato. Era tutor di 2 gruppi: ora sono senza tutor. Assegnane uno nuovo in Gruppi: la domanda aperta del giro resta finché il nuovo tutor non ne propone una nuova.', [messaggio]);
        messaggio = await cambiaRuolo(a.page, studente, 'studente');
        check('chi non era tutor: solo «Utente aggiornato.»', messaggio === 'Utente aggiornato.', [messaggio]);

        console.log('\n3. Il ruolo si guarda sempre');
        esegui('UPDATE `groups` SET tutor_id = ? WHERE id = ?', tutor, gruppo);
        const s = await entra(browser, TUTOR);
        await s.page.goto(BASE + '/gruppi/' + gruppo);
        check('il supervisore registrato come tutor non ha il campo della domanda', await s.page.locator('textarea[name="question"]').count() === 0);
        const token = await s.page.locator('input[name="_token"]').first().getAttribute('value');
        const prima = domande(gruppo);
        const risposta = await s.page.request.post(BASE + '/gruppi/' + gruppo + '/domanda', { form: { _token: token || '', question: 'Domanda del supervisore' }, maxRedirects: 0 });
        check('…e il server rifiuta la domanda mandata a mano (403)', risposta.status() === 403 && domande(gruppo) === prima,
            [String(risposta.status()), String(domande(gruppo))]);
        await s.ctx.close();

        console.log('\n4. Il salvataggio del gruppo');
        esegui('UPDATE `groups` SET tutor_id = NULL WHERE id = ?', gruppo);
        const salva = async (tutorId) => {
            await a.page.goto(BASE + '/admin/groups/' + gruppo + '/edit');
            await a.page.evaluate((id) => {
                const sel = document.querySelector('select#tutor_id');
                if (![...sel.options].some((o) => o.value === String(id))) {
                    sel.add(new Option('mandato a mano', String(id)));
                }
                sel.value = String(id);
            }, tutorId);
            await Promise.all([a.page.waitForNavigation(), a.page.locator('select#tutor_id').locator('xpath=ancestor::form').locator('button.btn-primary').first().click()]);
            return (await a.page.locator('.alert').first().innerText().catch(() => '')).trim();
        };
        messaggio = await salva(tutor);
        check('un supervisore come tutor: «Il tutor del gruppo deve avere il ruolo di tutor.»', messaggio === 'Il tutor del gruppo deve avere il ruolo di tutor.' && tutorDi(gruppo) === '0',
            [messaggio, tutorDi(gruppo)]);
        messaggio = await salva(studente);
        check('uno studente come tutor: rifiutato', tutorDi(gruppo) === '0', [messaggio, tutorDi(gruppo)]);
        await salva(tutorUno);
        check('un tutor vero si salva', tutorDi(gruppo) === String(tutorUno), [tutorDi(gruppo)]);

        console.log('\n5. La foto di chi ha posto la domanda');
        const foto = async (page) => {
            await page.goto(BASE + '/gruppi/' + gruppo);
            return page.evaluate(async () => {
                const el = document.querySelector('#giro .giro-foto');
                const img = el?.tagName === 'IMG' ? el : null;
                return { tipo: el?.tagName ?? null, stato: img ? (await fetch(img.src)).status : null, chi: document.querySelector('.giro-chi')?.textContent.trim() };
            });
        };
        const st = await entra(browser, STUDENTE);
        const vista = await foto(st.page);
        check('allo studente: la sagoma, non un\'immagine rifiutata', vista.tipo === 'SPAN' && vista.chi === 'Tiziana chiede al gruppo', [JSON.stringify(vista)]);
        await st.ctx.close();
        const vistaAdmin = await foto(a.page);
        check('all\'Amministratore, che la puo\' vedere: la foto', vistaAdmin.tipo === 'IMG' && vistaAdmin.stato === 200, [JSON.stringify(vistaAdmin)]);

        console.log('\n6. Il tutor disattivato');
        const tutorTre = creaUtente(TUTOR_TRE, 'tutor', 'Ugo');
        esegui('UPDATE users SET avatar_path = ? WHERE id = ?', fotoTutorUno, tutorTre);
        const [g2, g3] = [GRUPPI[1], GRUPPI[2]].map((n) => Number(valore('SELECT id FROM `groups` WHERE name = ?', n)));
        esegui('UPDATE `groups` SET tutor_id = ? WHERE id IN (?, ?)', tutorTre, g2, g3);
        const disattiva = async () => {
            await a.page.goto(BASE + '/admin/users/' + tutorTre + '/edit');
            await a.page.locator('input[name="is_active"]').uncheck();
            await Promise.all([a.page.waitForNavigation(), a.page.locator('form.form button.btn-primary').first().click()]);
            return (await a.page.locator('.alert').first().innerText().catch(() => '')).trim();
        };
        messaggio = await disattiva();
        check('due gruppi: «È tutor di 2 gruppi: finché è disattivato, i gruppi non hanno un tutor attivo.»',
            messaggio === 'Utente aggiornato. È tutor di 2 gruppi: finché è disattivato, i gruppi non hanno un tutor attivo.', [messaggio]);
        check('…e resta il tutor dei suoi gruppi', tutorDi(g2) === String(tutorTre) && tutorDi(g3) === String(tutorTre), [tutorDi(g2), tutorDi(g3)]);
        esegui('UPDATE `groups` SET tutor_id = NULL WHERE id = ?', g3);
        messaggio = await disattiva();
        check('un gruppo: «È tutor di 1 gruppo: finché è disattivato, il gruppo non ha un tutor attivo.»',
            messaggio === 'Utente aggiornato. È tutor di 1 gruppo: finché è disattivato, il gruppo non ha un tutor attivo.', [messaggio]);
        await a.page.goto(BASE + '/admin/groups/' + gruppo + '/edit');
        const voci = await a.page.$$eval('select#tutor_id option', (os, ids) => os.filter((o) => ids.includes(o.value)).map((o) => [o.value, o.textContent.trim()]),
            [String(tutorTre), String(tutorUno)]);
        const voce = (id) => (voci.find(([v]) => v === String(id)) || [null, ''])[1];
        check('nel menu «Tutor responsabile»: «(disattivato)» accanto al nome del disattivato, non degli altri',
            voce(tutorTre).endsWith(' (disattivato)') && voce(tutorUno) !== '' && !voce(tutorUno).includes('(disattivato)'), [JSON.stringify(voci)]);
        await a.ctx.close();
    } finally {
        pulisci();
        await browser.close();
    }

    console.log(`\nTotale: ${ok} superati, ${fail} falliti`);
    process.exit(fail === 0 ? 0 : 1);
})().catch((e) => {
    console.error(e);
    try { pulisci(); } catch (_) { /* gia' tolto */ }
    process.exit(1);
});
