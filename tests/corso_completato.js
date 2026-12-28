/**
 * Quando un corso e' completato (25/12, Alessandro), nelle pagine.
 *
 * - «Nuovo corso»: nessuna delle due voci e' gia' scelta, e senza scegliere
 *   il corso non si crea, nemmeno mandando il modulo a mano;
 * - «Modifica corso»: si cambia finche' non ci sono iscritti; dal primo le
 *   voci sono spente, con la frase che dice perche', e il server rifiuta;
 * - le due voci sono allineate al resto, senza scorrere di lato sul telefono;
 * - lo studente: finite le lezioni, con la verifica finale da fare, il corso
 *   non e' completato e «Ti è stato utile questo corso?» non c'e'; superata
 *   la verifica compaiono completamento, attestato e riquadro.
 *
 * Le regole sono in `corso_completato_test.php`. Crea i suoi corsi e il suo
 * studente, e alla fine li toglie e rimette le impostazioni di «Dona».
 *
 * Esecuzione:  node tests/corso_completato.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[prova-completato-pagine]';
const EMAIL = 'prova-completato-pagine@esempio.invalid';
const LIBERA = 'Vale anche per l’attestato. Dal primo iscritto la scelta non si può più cambiare.';
const SPENTA = 'Il corso ha già degli iscritti: la scelta non si può più cambiare.';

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
const corso = (titolo) => JSON.parse(php('$s = $pdo->prepare("SELECT id, completato_con FROM courses WHERE title = ?"); $s->execute([$argv[1]]);'
    + ' echo json_encode($s->fetch(PDO::FETCH_ASSOC) ?: null);', titolo));
const dona = () => JSON.parse(php('echo json_encode($pdo->query("SELECT setting_key, setting_value FROM settings'
    + ' WHERE setting_key IN (\'DONAZIONI_ATTIVE\', \'DONAZIONI_LINK\')")->fetchAll(PDO::FETCH_KEY_PAIR) ?: new stdClass());'));
const scriviDona = (v) => php('$pdo->exec("DELETE FROM settings WHERE setting_key IN (\'DONAZIONI_ATTIVE\', \'DONAZIONI_LINK\')");'
    + ' foreach (json_decode($argv[1], true) as $k => $x) { $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)")->execute([$k, $x]); }',
    JSON.stringify(v));

/** Lo studente iscritto a un corso con una lezione e la verifica finale di una domanda. */
const semina = () => JSON.parse(php(`
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $corso = App\\Models\\CourseModel::create($argv[1] . ' studente', 'prova-completato-pagine-' . time(), null, true, $admin);
    App\\Models\\CourseModel::impostaCompletatoCon($corso, 'questionari');
    $lezione = App\\Models\\LessonModel::create(App\\Models\\ModuleModel::create($corso, 'Primi passi'), 'Il respiro', '<p>Testo</p>', 'none', null);
    $quiz = App\\Models\\QuizModel::create(App\\Models\\ModuleModel::create($corso, 'Verifica finale', false, null, null, true), 'Verifica', 70);
    $domanda = App\\Models\\QuizQuestionModel::create($quiz, 'Respirare aiuta?', 'single_choice');
    $pdo->prepare('INSERT INTO quiz_options (question_id, option_text, is_correct) VALUES (?, ?, 1), (?, ?, 0)')->execute([$domanda, 'Sì', $domanda, 'No']);
    $pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at, name_display)
                   VALUES (?, ?, 'Prova', 'Completato', 'studente', 1, NOW(), NOW(), 'full')")->execute([$argv[2], password_hash($argv[3], PASSWORD_DEFAULT)]);
    $chi = (int) $pdo->lastInsertId();
    App\\Models\\EnrollmentModel::enroll($chi, $corso, true);
    echo json_encode(['corso' => $corso, 'lezione' => $lezione, 'quiz' => $quiz, 'chi' => $chi]);
`, MARCHIO, EMAIL, PASSWORD));

async function entra(browser, email, viewport = { width: 1280, height: 900 }) {
    const page = await (await browser.newContext({ viewport })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
    return page;
}

/** La scelta com'e' nella pagina. */
const scelta = (page) => page.evaluate(() => {
    const f = document.querySelector('#corso-completato');
    if (!f) {
        return null;
    }
    const sinistra = (e) => Math.round(e.getBoundingClientRect().left + parseFloat(getComputedStyle(e).paddingLeft));
    return {
        voci: [...f.querySelectorAll('.quiz-tipo-scelta > span')].map((e) => e.firstChild.textContent.trim()),
        scelta: f.querySelector('input:checked')?.value ?? null,
        spenta: f.disabled,
        frase: f.querySelector('#completato-hint').textContent.trim(),
        allineata: sinistra(f.querySelector('legend h3')) === sinistra(document.querySelector('label[for="title"]')),
        larga: document.documentElement.scrollWidth <= innerWidth,
    };
});

/** Manda il modulo della pagina senza i controlli del browser; restituisce l'avviso. */
async function manda(page, modifica) {
    await page.evaluate((m) => {
        const f = document.querySelector('#title').closest('form');
        f.noValidate = true;
        if (m) {
            f.insertAdjacentHTML('beforeend', '<input type="hidden" name="completato_con" value="' + m + '">');
        }
    }, modifica);
    await Promise.all([page.waitForNavigation(), page.click('#title >> xpath=ancestor::form >> css=.form-actions .btn-primary')]);
    return (await page.locator('.alert').allTextContents()).join(' ').replace(/\s+/g, ' ').trim();
}

(async () => {
    togli();
    const primaDona = dona();
    const browser = await chromium.launch();

    try {
        const admin = await entra(browser, 'admin@test.it');

        console.log('Nuovo corso');
        const nuovo = MARCHIO + ' nuovo';
        await admin.goto(BASE + '/admin/courses/create');
        let s = await scelta(admin);
        check('due voci, nessuna gia\' scelta, e la casella degli incontri, con la frase', s !== null && s.scelta === null && !s.spenta && s.frase === LIBERA
            && JSON.stringify(s.voci) === JSON.stringify(['Completato tutte le lezioni', 'Completato tutte le lezioni e superato tutti i questionari', 'E partecipato a tutti gli incontri dal vivo']), [JSON.stringify(s)]);
        check('il titolo in linea con gli altri campi', s !== null && s.allineata);
        await admin.fill('#title', nuovo);
        await admin.click('.form-actions .btn-primary');
        check('il browser non manda il modulo senza la scelta', admin.url().endsWith('/admin/courses/create') && corso(nuovo) === null);
        const avviso = await manda(admin);
        check('nemmeno il server crea il corso, e il titolo scritto resta', avviso === 'Scegli quando il corso è completato.' && corso(nuovo) === null
            && await admin.inputValue('#title') === nuovo, [avviso]);
        await admin.check('#corso-completato input[value="lezioni"]');
        await Promise.all([admin.waitForNavigation(), admin.click('.form-actions .btn-primary')]);
        const id = corso(nuovo)?.id;
        check('scelta la prima: il corso si crea, e la tiene', corso(nuovo)?.completato_con === 'lezioni' && (await scelta(admin)).scelta === 'lezioni');

        console.log('Modifica corso');
        await admin.check('#corso-completato input[value="questionari"]');
        await manda(admin);
        check('senza iscritti si cambia', corso(nuovo)?.completato_con === 'questionari' && (await scelta(admin)).scelta === 'questionari');
        const telefono = await entra(browser, 'admin@test.it', { width: 390, height: 844 });
        await telefono.goto(BASE + '/admin/courses/' + id + '/edit');
        s = await scelta(telefono);
        check('sul telefono niente scorre di lato, e il titolo e\' in linea', s.larga && s.allineata, [JSON.stringify(s)]);

        const C = semina();
        await admin.goto(BASE + '/admin/courses/' + C.corso + '/edit');
        s = await scelta(admin);
        check('con un iscritto: spenta, sulla sua voce, con il motivo', s.spenta && s.scelta === 'questionari' && s.frase === SPENTA, [JSON.stringify(s)]);
        const salvato = await manda(admin);
        check('il resto del corso si salva come prima', salvato === 'Corso aggiornato.' && corso(MARCHIO + ' studente').completato_con === 'questionari', [salvato]);
        const rifiuto = await manda(admin, 'lezioni');
        s = await scelta(admin);
        check('mandata a mano si rifiuta, e la voce resta quella del corso',
            rifiuto === 'Il corso ha già degli iscritti: non si può più cambiare quando è completato.'
            && corso(MARCHIO + ' studente').completato_con === 'questionari' && s.scelta === 'questionari', [rifiuto, JSON.stringify(s)]);

        console.log('Lo studente');
        scriviDona({ DONAZIONI_ATTIVE: '1', DONAZIONI_LINK: 'https://buy.stripe.com/test_dona' });
        const stato = () => JSON.parse(php('$e = App\\Models\\EnrollmentModel::find((int) $argv[1], (int) $argv[2]); $k = App\\Models\\CertificateModel::findForUserAndCourse((int) $argv[1], (int) $argv[2]);'
            + ' echo json_encode(["pct" => (float) $e["progress_pct"], "completato" => $e["completed_at"] !== null, "attestato" => $k !== null]);', C.chi, C.corso));
        const stud = await entra(browser, EMAIL);
        await stud.goto(BASE + '/lessons/' + C.lezione);
        await Promise.all([stud.waitForNavigation(), stud.click('form[action$="/complete"] button')]);
        await stud.goto(BASE + '/courses/' + C.corso);
        let st = stato();
        check('lezioni al 100%, verifica finale da fare: non completato, niente attestato, niente «Ti è stato utile questo corso?»',
            st.pct === 100 && !st.completato && !st.attestato && await stud.locator('.dona-corso').count() === 0, [JSON.stringify(st)]);
        await stud.goto(BASE + '/quizzes/' + C.quiz);
        await stud.locator('label', { hasText: 'Sì' }).first().click();
        await Promise.all([stud.waitForNavigation(), stud.click('form[action$="/attempts"] button[type="submit"]')]);
        await stud.goto(BASE + '/courses/' + C.corso);
        st = stato();
        check('superata la verifica: completato, con l\'attestato e il riquadro', st.completato && st.attestato && await stud.locator('.dona-corso').count() === 1, [JSON.stringify(st)]);
    } finally {
        await browser.close();
        scriviDona(primaDona);
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
