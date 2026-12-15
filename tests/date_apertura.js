/**
 * Le date di apertura dei moduli (15/12, Alessandro), come quelle delle
 * sessioni live: nella scheda del modulo e nelle «Date dei moduli» di un
 * gruppo.
 *   - oltre due anni da oggi: errore subito sotto il campo, l'invio si
 *     ferma; senza lo script, il server rifiuta con la stessa frase;
 *   - un'apertura fuori dall'ordine dei moduli: solo un avviso sotto il
 *     campo, e il salvataggio passa;
 *   - nell'ordine giusto: niente.
 *
 * Crea un corso con tre moduli e un gruppo del tutor 1, e alla fine li
 * toglie.
 *
 * Esecuzione:  node tests/date_apertura.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[date-apertura]';
const LONTANA = 'L’inizio è oltre due anni da oggi: controlla la data di inizio.';
const ORDINE = 'Le date di apertura non seguono l’ordine dei moduli: controlla, oppure salva così se è voluto.';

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

const togli = () => php('$pdo->prepare("DELETE FROM courses WHERE title = ?")->execute([$argv[1]]);'
    + ' $pdo->prepare("DELETE FROM `groups` WHERE name = ?")->execute([$argv[1]]);', MARCHIO);

// 'YYYY-MM-DDTHH:MM' fra n giorni, alle 09:00; con anni in piu'.
function giorno(n, anni = 0) {
    const d = new Date();
    d.setDate(d.getDate() + n);
    const p = (x) => String(x).padStart(2, '0');
    return (d.getFullYear() + anni) + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T09:00';
}
// Il pulsante principale della scheda del modulo (classe stacked-form).
const SALVA = 'form.stacked-form .form-actions button[type=submit]';
const db = (campo) => campo.replace('T', ' ') + ':00';

// Tre moduli che si aprono fra 10, 20 e 30 giorni; un gruppo del tutor 1
// con il corso assegnato.
function semina() {
    togli();
    return JSON.parse(php(`
        $admin = (int) $pdo->query("SELECT id FROM users WHERE email = 'admin@test.it'")->fetchColumn();
        $tutor = (int) $pdo->query("SELECT id FROM users WHERE email = 'tutor1@test.it'")->fetchColumn();
        $pdo->prepare('INSERT INTO courses (title, slug, is_published, created_by) VALUES (?, ?, 1, ?)')
            ->execute([$argv[1], 'date-apertura-' . time(), $admin]);
        $corso = (int) $pdo->lastInsertId();
        $m = [];
        foreach ([1 => $argv[2], 2 => $argv[3], 3 => $argv[4]] as $pos => $da) {
            $pdo->prepare('INSERT INTO modules (course_id, title, position, available_from) VALUES (?, ?, ?, ?)')
                ->execute([$corso, 'Modulo ' . $pos, $pos, $da]);
            $m[] = (int) $pdo->lastInsertId();
        }
        $pdo->prepare('INSERT INTO \`groups\` (name, tutor_id) VALUES (?, ?)')->execute([$argv[1], $tutor]);
        $gruppo = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO group_course_access (group_id, course_id) VALUES (?, ?)')->execute([$gruppo, $corso]);
        echo json_encode(['corso' => $corso, 'moduli' => $m, 'gruppo' => $gruppo]);
    `, MARCHIO, db(giorno(10)), db(giorno(20)), db(giorno(30))));
}

async function entra(browser, email) {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type=submit]')]);
    return page;
}

/** I messaggi sotto ogni campo data, nell'ordine della pagina. */
const messaggi = (page) => page.evaluate(() => [...document.querySelectorAll('input[type="datetime-local"]')].map((c) => {
    const sotto = [];
    let n = c.nextElementSibling;
    while (n && (n.classList.contains('campo-errore') || n.classList.contains('campo-avviso'))) {
        sotto.push((n.classList.contains('campo-errore') ? 'E: ' : 'A: ') + n.textContent);
        n = n.nextElementSibling;
    }
    return sotto.join(' | ');
}));

const apertura = (id) => php('$q = $pdo->prepare("SELECT available_from FROM modules WHERE id = ?"); $q->execute([(int) $argv[1]]); echo $q->fetchColumn();', id).trim();
const delGruppo = (g, m) => php('$q = $pdo->prepare("SELECT available_from FROM group_module_dates WHERE group_id = ? AND module_id = ?");'
    + ' $q->execute([(int) $argv[1], (int) $argv[2]]); echo (string) $q->fetchColumn();', g, m).trim();

/** Invia il modulo senza lo script: una copia non ha i suoi ascoltatori. */
async function senzaScript(page, valori) {
    await page.evaluate((valori) => {
        const f = document.querySelector('input[type="datetime-local"]').form;
        const copia = f.cloneNode(true);
        f.replaceWith(copia);
        Object.entries(valori).forEach(([nome, v]) => { copia.querySelector('[name="' + nome + '"]').value = v; });
    }, valori);
    await Promise.all([page.waitForNavigation(), page.evaluate(() =>
        HTMLFormElement.prototype.submit.call(document.querySelector('input[type="datetime-local"]').form))]);
    return ((await page.textContent('.alert-error').catch(() => '')) || '').trim();
}

(async () => {
    const C = semina();
    const browser = await chromium.launch();
    const [m1, m2, m3] = C.moduli;

    try {
        console.log('\nScheda del modulo (Modulo 2, fra il 1 e il 3)');
        const admin = await entra(browser, 'admin@test.it');
        await admin.goto(BASE + '/modules/' + m2 + '/edit');
        check('nell\'ordine giusto: nessun messaggio', (await messaggi(admin))[0] === '', [JSON.stringify(await messaggi(admin))]);

        await admin.fill('#available_from', giorno(20, 180));
        await admin.dispatchEvent('#available_from', 'change');
        let s = (await messaggi(admin))[0];
        check('fra 180 anni: solo l\'errore subito sotto il campo, non anche l\'avviso', s === 'E: ' + LONTANA, [s]);
        await admin.click(SALVA);
        await admin.waitForTimeout(300);
        check('l\'invio si ferma', admin.url().endsWith('/modules/' + m2 + '/edit') && apertura(m2) === db(giorno(20)), [admin.url(), apertura(m2)]);

        await admin.fill('#available_from', giorno(5));
        await admin.dispatchEvent('#available_from', 'change');
        s = (await messaggi(admin))[0];
        check('prima del Modulo 1: solo l\'avviso', s === 'A: ' + ORDINE, [s]);
        await Promise.all([admin.waitForNavigation(), admin.click(SALVA)]);
        check('l\'avviso non ferma: salvato', apertura(m2) === db(giorno(5)), [apertura(m2)]);

        await admin.goto(BASE + '/modules/' + m2 + '/edit');
        check('riaperta la scheda, l\'avviso c\'e\' gia\'', (await messaggi(admin))[0] === 'A: ' + ORDINE);

        await admin.fill('#available_from', giorno(35));
        await admin.dispatchEvent('#available_from', 'change');
        check('dopo il Modulo 3: l\'avviso', (await messaggi(admin))[0] === 'A: ' + ORDINE);

        let avviso = await senzaScript(admin, { available_from: giorno(20, 180) });
        check('server, modifica: rifiutata con la stessa frase, e la data resta nel campo',
            avviso === LONTANA && apertura(m2) === db(giorno(5)) && (await admin.inputValue('#available_from')) === giorno(20, 180),
            [avviso, apertura(m2)]);

        await admin.goto(BASE + '/courses/' + C.corso + '/modules/create');
        await admin.fill('#title', 'Modulo nuovo');
        await admin.fill('#available_from', giorno(15));
        await admin.dispatchEvent('#available_from', 'change');
        check('modulo nuovo, in fondo, prima del Modulo 3: l\'avviso', (await messaggi(admin))[0] === 'A: ' + ORDINE);
        avviso = await senzaScript(admin, { title: 'Modulo nuovo', available_from: giorno(15, 3) });
        const nuovi = Number(php('$q = $pdo->prepare("SELECT COUNT(*) FROM modules WHERE course_id = ?"); $q->execute([(int) $argv[1]]); echo $q->fetchColumn();', C.corso));
        check('server, modulo nuovo fra tre anni: rifiutato con la stessa frase', avviso === LONTANA && nuovi === 3, [avviso, String(nuovi)]);
        await admin.context().close();

        for (const email of ['admin@test.it', 'tutor1@test.it']) {
            console.log('\nDate dei moduli del gruppo, ' + email);
            php('$pdo->prepare("DELETE FROM group_module_dates WHERE group_id = ?")->execute([(int) $argv[1]]);'
                + ' $pdo->prepare("UPDATE modules SET available_from = ? WHERE id = ?")->execute([$argv[2], (int) $argv[3]]);', C.gruppo, db(giorno(20)), m2);
            const page = await entra(browser, email);
            const pagina = BASE + '/admin/groups/' + C.gruppo + '/courses/' + C.corso + '/date';
            await page.goto(pagina);
            check('con le date del corso: nessun messaggio', (await messaggi(page)).every((x) => x === ''), [JSON.stringify(await messaggi(page))]);

            const campo = (m) => 'input[name="date[' + m + ']"]';
            await page.fill(campo(m3), giorno(30, 180));
            await page.dispatchEvent(campo(m3), 'change');
            let tutti = await messaggi(page);
            check('fra 180 anni: l\'errore sotto quel campo', tutti[2] === 'E: ' + LONTANA && tutti[0] === '' && tutti[1] === '', [JSON.stringify(tutti)]);
            await page.fill(campo(m1), giorno(10, 180));
            await page.dispatchEvent(campo(m1), 'change');
            tutti = await messaggi(page);
            check('anche il primo fra 180 anni: solo gli errori, nessun avviso sull\'ordine agli altri',
                tutti[0] === 'E: ' + LONTANA && tutti[1] === '' && tutti[2] === 'E: ' + LONTANA, [JSON.stringify(tutti)]);
            await page.fill(campo(m1), '');
            await page.click('form.form button[type=submit]');
            await page.waitForTimeout(300);
            check('l\'invio si ferma', page.url() === pagina && delGruppo(C.gruppo, m3) === '', [page.url()]);

            // Il Modulo 3 del gruppo prima del Modulo 2 del corso.
            await page.fill(campo(m3), giorno(15));
            await page.dispatchEvent(campo(m3), 'change');
            tutti = await messaggi(page);
            check('il Modulo 3 prima del 2 (data del corso): l\'avviso sotto il 3', tutti[2] === 'A: ' + ORDINE && tutti[0] === '' && tutti[1] === '', [JSON.stringify(tutti)]);
            await Promise.all([page.waitForNavigation(), page.click('form.form button[type=submit]')]);
            check('l\'avviso non ferma: salvato', delGruppo(C.gruppo, m3) === db(giorno(15)), [delGruppo(C.gruppo, m3)]);

            await page.goto(pagina);
            avviso = await senzaScript(page, { ['date[' + m1 + ']']: giorno(10, 3) });
            check('server: rifiutata con la stessa frase, e niente salvato', avviso === LONTANA && delGruppo(C.gruppo, m1) === '', [avviso]);
            await page.context().close();
        }
    } finally {
        await browser.close();
        togli();
    }

    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); togli(); process.exit(1); });
