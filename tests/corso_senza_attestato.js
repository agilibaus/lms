/**
 * «Rilascia l'attestato alla fine del corso» (31/12, Alessandro), nelle pagine.
 *
 * - «Nuovo corso»: la casella c'e' ed e' gia' spuntata;
 * - «Modifica corso»: si toglie e si rimette anche con gli iscritti, e un
 *   modulo che non ha la casella la lascia com'era;
 * - lo studente che finisce legge «Hai completato il corso. Complimenti!»,
 *   senza attestato;
 * - nel Report per corso niente colonna «Attestato» ne' «Emetti attestato»,
 *   anche nel file; la richiesta a mano e' rifiutata;
 * - niente scorre di lato sul telefono.
 *
 * Le regole sono in `corso_senza_attestato_test.php`. Crea il suo corso e il
 * suo studente, e alla fine li toglie.
 *
 * Esecuzione:  node tests/corso_senza_attestato.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[prova-senza-pagine]';
const EMAIL = 'prova-senza-pagine@esempio.invalid';
const CASELLA = 'input[type=checkbox][name=rilascia_attestato]';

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

const togli = () => php('$s = $pdo->prepare("SELECT k.file_path FROM certificates k JOIN courses c ON c.id = k.course_id WHERE c.title LIKE ?");'
    + ' $s->execute([$argv[1] . "%"]); foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $f) { @unlink("storage/" . $f); }'
    + ' $pdo->prepare("DELETE FROM courses WHERE title LIKE ?")->execute([$argv[1] . "%"]);'
    + ' $pdo->prepare("DELETE FROM users WHERE email = ?")->execute([$argv[2]]);', MARCHIO, EMAIL);
const rilascia = (id) => php('echo $pdo->query("SELECT rilascia_attestato FROM courses WHERE id = " . (int) $argv[1])->fetchColumn();', id) === '1';
const semina = () => JSON.parse(php(`
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $corso = App\\Models\\CourseModel::create($argv[1] . ' corso', 'prova-senza-pagine-' . time(), null, true, $admin);
    App\\Models\\CourseModel::impostaCompletatoCon($corso, 'lezioni');
    $lezione = App\\Models\\LessonModel::create(App\\Models\\ModuleModel::create($corso, 'Primi passi'), 'Il respiro', '<p>Testo</p>', 'none', null);
    $pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at, name_display)
                   VALUES (?, ?, 'Prova', 'Senza', 'studente', 1, NOW(), NOW(), 'full')")->execute([$argv[2], password_hash($argv[3], PASSWORD_DEFAULT)]);
    $chi = (int) $pdo->lastInsertId();
    App\\Models\\EnrollmentModel::enroll($chi, $corso);
    echo json_encode(['corso' => $corso, 'lezione' => $lezione, 'chi' => $chi]);
`, MARCHIO, EMAIL, PASSWORD));

async function entra(browser, email, larghezza = 1280) {
    const pagina = await (await browser.newContext({ viewport: { width: larghezza, height: 900 } })).newPage();
    await pagina.goto(BASE + '/login');
    await pagina.fill('input[name=email]', email);
    await pagina.fill('input[name=password]', PASSWORD);
    await Promise.all([pagina.waitForNavigation(), pagina.press('input[name=password]', 'Enter')]);
    return pagina;
}

const salva = (p) => Promise.all([p.waitForNavigation(), p.locator('form:has(' + CASELLA + ') button[type=submit]').first().click()]);
const diLato = (p) => p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
const testo = (p) => p.evaluate(() => document.querySelector('main').innerText);

(async () => {
    togli();
    const browser = await chromium.launch();

    try {
        const d = semina();
        const admin = await entra(browser, 'admin@test.it');
        const scheda = `${BASE}/admin/courses/${d.corso}/edit`;
        const report = `${BASE}/reports/courses/${d.corso}`;

        console.log('La scheda del corso');
        await admin.goto(BASE + '/admin/courses/create');
        check('«Nuovo corso»: gia\' spuntata', await admin.locator(CASELLA).isChecked());
        await admin.goto(report);
        check('nel report, con l\'attestato, «Emetti attestato» c\'e\'', (await testo(admin)).includes('Emetti attestato'));
        await admin.goto(scheda);
        check('spuntata, e attiva anche con un iscritto', await admin.locator(CASELLA).isChecked() && await admin.locator(CASELLA).isEnabled());
        await admin.uncheck(CASELLA);
        await salva(admin);
        check('tolta: si salva', !rilascia(d.corso) && !(await admin.locator(CASELLA).isChecked()));
        await admin.evaluate(() => document.querySelectorAll('[name=rilascia_attestato]').forEach((e) => { e.disabled = true; }));
        await salva(admin);
        check('un modulo senza la casella la lascia com\'era', !rilascia(d.corso));

        console.log('\nLo studente');
        const studente = await entra(browser, EMAIL);
        await studente.goto(`${BASE}/courses/${d.corso}`);
        check('prima di finire: nessun riquadro', !(await testo(studente)).includes('Hai completato il corso'));
        await studente.goto(`${BASE}/lessons/${d.lezione}`);
        await Promise.all([studente.waitForNavigation(), studente.locator('form[action$="/complete"] button').first().click()]);
        await studente.goto(`${BASE}/courses/${d.corso}`);
        const verde = (await studente.locator('.alert-success').allInnerTexts()).map((t) => t.trim());
        check('finito: «Hai completato il corso. Complimenti!», e basta', JSON.stringify(verde) === JSON.stringify(['Hai completato il corso. Complimenti!']), verde);
        await studente.setViewportSize({ width: 375, height: 667 });
        check('sul telefono niente scorre di lato', await diLato(studente) === 0);

        console.log('\nIl report');
        for (const larghezza of [1280, 375]) {
            await admin.setViewportSize({ width: larghezza, height: 900 });
            await admin.goto(report);
            const t = await testo(admin);
            check(larghezza + ': niente «Attestato» né «Emetti attestato»', !/attestato/i.test(t.replace(MARCHIO, '')), [t.slice(0, 400)]);
            const righe = await admin.evaluate(() => [...document.querySelectorAll('.data-table tr')].map((r) => r.children.length));
            check(larghezza + ': tante celle quante intestazioni, niente di lato', new Set(righe).size === 1 && await diLato(admin) === 0, [JSON.stringify(righe)]);
        }
        const csv = await (await admin.request.get(report + '/csv')).text();
        check('nel file la colonna non c\'e\'', csv.includes('Completato il') && !csv.includes('Attestato'), [csv.slice(0, 300)]);
        await admin.goto(scheda);
        await admin.evaluate(([u, c]) => {
            const f = document.createElement('form');
            f.method = 'post';
            f.action = '/certificates/issue';
            f.id = 'a-mano';
            f.append(document.querySelector('input[name="_token"]').cloneNode());
            Object.entries({ user_id: u, course_id: c, redirect_to: '/reports/courses/' + c }).forEach(([n, v]) => {
                const i = document.createElement('input');
                i.name = n;
                i.value = v;
                f.append(i);
            });
            document.body.append(f);
        }, [d.chi, d.corso]);
        await Promise.all([admin.waitForNavigation(), admin.evaluate(() => document.getElementById('a-mano').submit())]);
        check('la richiesta a mano e\' rifiutata', (await testo(admin)).includes('Questo corso non rilascia l’attestato.'));

        console.log('\nLa casella rimessa');
        await admin.goto(scheda);
        await admin.check(CASELLA);
        await salva(admin);
        await studente.goto(`${BASE}/courses/${d.corso}`);
        check('chi aveva finito trova l\'attestato', rilascia(d.corso) && /attestato PST-.*scarica il PDF/s.test(await testo(studente)));
    } finally {
        await browser.close();
        togli();
    }

    console.log(`${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
