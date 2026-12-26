/**
 * Il tentativo di uno studente visto dallo staff (26/12, Alessandro).
 *
 * - sotto il titolo quale tentativo e' e quando; le risposte domanda per
 *   domanda, con quella giusta solo dove ha sbagliato; tutti i tentativi, e
 *   passando dall'uno all'altro si torna sempre al report;
 * - niente «Riprova il questionario» ne' «I tentativi sono illimitati»;
 * - un questionario H5P: il punteggio e i tentativi, e una frase sulle risposte;
 * - lo studente vede la pagina di sempre, e nell'HTML non c'e' nessuna
 *   risposta giusta.
 *
 * Chi puo' aprire il tentativo lo provano `permessi.js` e `ritorni.js`. Crea
 * il suo corso e il suo studente, e alla fine li toglie.
 *
 * Esecuzione:  node tests/tentativo_staff.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[prova-tentativo]';
const EMAIL = 'prova-tentativo@esempio.invalid';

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
    + ' $pdo->prepare("DELETE FROM users WHERE email = ?")->execute([$argv[2]]);', MARCHIO, EMAIL);

// Un questionario a domande con due tentativi (nel secondo una giusta, una
// multipla sbagliata e un'aperta) e uno H5P con un tentativo.
const semina = () => JSON.parse(php(`
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $corso = App\\Models\\CourseModel::create($argv[1], 'prova-tentativo-' . time(), null, true, $admin);
    $modulo = App\\Models\\ModuleModel::create($corso, 'Ascoltare');
    App\\Models\\LessonModel::create($modulo, 'Il silenzio', '<p>Testo</p>', 'none', null);
    $quiz = App\\Models\\QuizModel::create($modulo, 'Che cosa ricordi', 70);
    $domanda = static function (string $testo, string $tipo, array $opzioni) use ($pdo, $quiz): array {
        $id = App\\Models\\QuizQuestionModel::create($quiz, $testo, $tipo);
        $ids = [];
        foreach ($opzioni as $i => [$t, $giusta]) {
            $pdo->prepare('INSERT INTO quiz_options (question_id, option_text, is_correct, position) VALUES (?, ?, ?, ?)')->execute([$id, $t, $giusta, $i + 1]);
            $ids[] = (int) $pdo->lastInsertId();
        }
        return [$id, $ids];
    };
    [$d1, $o1] = $domanda('Ascoltare è tacere?', 'true_false', [['Vero', 0], ['Falso', 1]]);
    [$d2, $o2] = $domanda('Che cosa aiuta <chi> parla?', 'multiple_choice', [['Guardarlo', 1], ['Interromperlo', 0], ['Ripetere le sue parole', 1]]);
    [$d3] = $domanda('Racconta.', 'open', []);
    $pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at, name_display)
                   VALUES (?, ?, 'Prova', 'Tentativo', 'studente', 1, NOW(), NOW(), 'full')")->execute([$argv[2], password_hash($argv[3], PASSWORD_DEFAULT)]);
    $chi = (int) $pdo->lastInsertId();
    App\\Models\\EnrollmentModel::enroll($chi, $corso, true);
    $r = static fn (int $d, ?int $o, bool $g, ?string $t = null): array => ['question_id' => $d, 'selected_option_id' => $o, 'answer_text' => $t, 'is_correct' => $g];
    $fai = static function (int $q, float $pct, array $risposte, string $quando, ?array $h5p = null) use ($pdo, $chi): int {
        $id = App\\Models\\QuizAttemptModel::create($chi, $q, $pct, $pct >= 70, $risposte, $h5p);
        $pdo->prepare('UPDATE quiz_attempts SET attempted_at = ? WHERE id = ?')->execute([$quando, $id]);
        return $id;
    };
    $primo = $fai($quiz, 0, [$r($d1, $o1[0], false), $r($d2, $o2[1], false), $r($d3, null, false, 'Prima volta')], '2026-12-20 18:12:00');
    $secondo = $fai($quiz, 50, [$r($d1, $o1[1], true), $r($d2, $o2[0], false), $r($d2, $o2[1], false), $r($d3, null, false, "Riga uno\\nRiga due")], '2026-12-21 21:05:00');
    $esercizio = App\\Models\\QuizModel::create(App\\Models\\ModuleModel::create($corso, 'Esercizi'), 'Esercizio', 70);
    $pdo->prepare("UPDATE quizzes SET kind = 'h5p' WHERE id = ?")->execute([$esercizio]);
    $h5p = $fai($esercizio, 80, [], '2026-12-22 10:00:00', ['raw' => 4, 'max' => 5]);
    echo json_encode(['chi' => $chi, 'primo' => $primo, 'secondo' => $secondo, 'h5p' => $h5p]);
`, MARCHIO, EMAIL, PASSWORD));

async function entra(browser, email, viewport = { width: 1280, height: 900 }) {
    const page = await (await browser.newContext({ viewport })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
    return page;
}

/** Quello che dice la pagina di un tentativo. */
const leggi = (page) => page.evaluate(() => {
    const t = (e) => (e ? e.textContent.replace(/\s+/g, ' ').trim() : null);
    return {
        sotto: t(document.querySelector('.page-header .page-subtitle')),
        indietro: t(document.querySelector('.back-link')),
        risposte: [...document.querySelectorAll('#risposte dl > div')].map((d) => ({
            domanda: t(d.querySelector('dt > span')),
            esito: t(d.querySelector('.badge')),
            testo: [...d.querySelectorAll('dd p, dd li')].map(t).join(' | ') || d.querySelector('dd').innerText,
        })),
        tentativi: [...document.querySelectorAll('#tentativi tbody tr')].map((r) => [...r.cells].map(t).join(' | ')),
        comandi: [...document.querySelectorAll('main .form-actions a')].map(t),
        illimitati: document.querySelector('main').textContent.includes('illimitati'),
        h5p: document.querySelector('main').textContent.includes('Di un contenuto H5P si conserva il punteggio, non le singole risposte.'),
        aperte: [...document.querySelectorAll('main h2')].some((h) => t(h) === 'Le risposte aperte'),
        larga: document.documentElement.scrollWidth <= innerWidth,
    };
});

(async () => {
    togli();
    const D = semina();
    const browser = await chromium.launch();

    try {
        console.log('Lo staff');
        const admin = await entra(browser, 'admin@test.it');
        await admin.goto(BASE + '/reports/students/' + D.chi);
        await Promise.all([admin.waitForNavigation(), admin.click('main a[href^="/attempts/' + D.secondo + '"]')]);
        let v = await leggi(admin);
        check('sotto il titolo: quale tentativo e quando', v.sotto === 'Tentativo 2 di 2 · 21/12/2026 21:05', [String(v.sotto)]);
        check('le risposte: quella data, l\'esito, e quella giusta solo dove ha sbagliato', JSON.stringify(v.risposte) === JSON.stringify([
            { domanda: '1. Ascoltare è tacere?', esito: 'Corretta', testo: 'Ha risposto: Falso' },
            { domanda: '2. Che cosa aiuta <chi> parla?', esito: 'Sbagliata', testo: 'Ha risposto: | Guardarlo | Interromperlo | Risposta corretta: | Guardarlo | Ripetere le sue parole' },
            { domanda: '3. Racconta.', esito: 'Aperta', testo: 'Riga uno\nRiga due' },
        ]), v.risposte.map((r) => JSON.stringify(r)));
        check('tutti i tentativi, dal piu\' recente, questo segnato', JSON.stringify(v.tentativi) === JSON.stringify([
            '21/12/2026 21:05 | 50% | Non superato | In questa pagina', '20/12/2026 18:12 | 0% | Non superato | Dettaglio']), v.tentativi);
        check('niente comandi da studente, e le aperte non sono ripetute', v.comandi.length === 0 && !v.illimitati && !v.aperte, [JSON.stringify(v.comandi)]);
        await Promise.all([admin.waitForNavigation(), admin.click('#tentativi a')]);
        v = await leggi(admin);
        check('«Dettaglio» apre l\'altro, con le sue risposte', v.sotto === 'Tentativo 1 di 2 · 20/12/2026 18:12' && v.risposte[0].testo === 'Ha risposto: Vero | Risposta corretta: Falso', [JSON.stringify(v)]);
        await Promise.all([admin.waitForNavigation(), admin.click('.back-link')]);
        check('e da li\' si torna al report dello studente', new URL(admin.url()).pathname === '/reports/students/' + D.chi, [admin.url()]);
        await admin.goto(BASE + '/attempts/' + D.h5p);
        v = await leggi(admin);
        check('H5P con un tentativo solo: la frase, e nessun riquadro', v.sotto === 'Tentativo 1 di 1 · 22/12/2026 10:00' && v.h5p && v.risposte.length === 0 && v.tentativi.length === 0, [JSON.stringify(v)]);
        await admin.setViewportSize({ width: 390, height: 844 });
        await admin.goto(BASE + '/attempts/' + D.secondo);
        check('sul telefono niente scorre di lato', (await leggi(admin)).larga);

        console.log('Lo studente');
        const stud = await entra(browser, EMAIL);
        await stud.goto(BASE + '/attempts/' + D.secondo);
        v = await leggi(stud);
        const html = await stud.content();
        check('nessuna risposta alle domande a scelta, ne\' data ne\' giusta', v.risposte.length === 0 && !/Ripetere le sue parole|Guardarlo|Risposta corretta/.test(html));
        check('la pagina di sempre: aperte, miglior risultato, «Riprova il questionario» e «Torna al corso»', v.aperte && v.illimitati && v.sotto === null
            && v.tentativi.length === 0 && JSON.stringify(v.comandi) === JSON.stringify(['Riprova il questionario', 'Torna al corso']), [JSON.stringify(v)]);
        php('$pdo->prepare("DELETE FROM quiz_attempts WHERE id = ?")->execute([(int) $argv[1]]);', D.primo);
        await stud.reload();
        check('con un tentativo solo, «su 1 tentativo»', (await stud.locator('main').innerText()).includes('su 1 tentativo. I tentativi sono illimitati.'));
    } finally {
        await browser.close();
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
