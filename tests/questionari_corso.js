/**
 * «Questionari del corso» (26/12, Alessandro), nella pagina.
 *
 * - si apre dal report del corso, e di li' si torna;
 * - una riga per questionario, chiusa; dentro, le domande dalla piu'
 *   sbagliata, con la risposta corretta e l'errore piu' frequente;
 * - la frase sulle domande aperte, quella sui contenuti H5P, quella di un
 *   questionario mai svolto;
 * - sul telefono niente scorre di lato.
 *
 * I conti li prova `errori_questionari_test.php`, chi la vede `rotte.js` e
 * `permessi.js`. Crea il suo corso e il suo studente, e alla fine li toglie.
 *
 * Esecuzione:  node tests/questionari_corso.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[prova-questionari]';
const EMAIL = 'prova-questionari@esempio.invalid';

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
    $corso = App\\Models\\CourseModel::create($argv[1], 'prova-questionari-' . time(), null, true, $admin);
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
                   VALUES (?, ?, 'Prova', 'Questionari', 'studente', 1, NOW(), NOW(), 'full')")->execute([$argv[2], password_hash($argv[3], PASSWORD_DEFAULT)]);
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
    App\\Models\\QuizModel::create(App\\Models\\ModuleModel::create($corso, 'Fine'), 'Mai svolto', 70);
    echo json_encode(['corso' => $corso, 'chi' => $chi, 'primo' => $primo, 'secondo' => $secondo, 'h5p' => $h5p]);
`, MARCHIO, EMAIL, PASSWORD));

async function entra(browser, email, viewport = { width: 1280, height: 900 }) {
    const page = await (await browser.newContext({ viewport })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
    return page;
}

(async () => {
    togli();
    const D = semina();
    const browser = await chromium.launch();

    try {
        const page = await entra(browser, 'admin@test.it');
        await page.goto(BASE + '/reports/courses/' + D.corso);
        await Promise.all([page.waitForNavigation(), page.click('.report-comandi a:text-is("Questionari del corso")')]);
        const t = (s) => s.replace(/\s+/g, ' ').trim();
        const righe = page.locator('.modulo-riga');
        check('sotto il titolo si dice che conta il primo tentativo', t(await page.locator('.page-subtitle').first().innerText()) === MARCHIO + ' · 3 questionari · primo tentativo di ogni studente');
        const testate = (await righe.locator('summary').evaluateAll((e) => e.map((s) => s.querySelector('h2').textContent + ' | ' + s.querySelector('.modulo-riga-stato').textContent)));
        check('una riga per questionario, nell\'ordine del corso', JSON.stringify(testate) === JSON.stringify([
            'Che cosa ricordi | 1 studente · 0 superati (0%)', 'Esercizio | 1 studente · 1 superato (100%)', 'Mai svolto | Non ancora svolto']), testate);
        check('tutte chiuse', await page.locator('.modulo-riga[open]').count() === 0);
        for (let i = 0; i < 3; i++) {
            await righe.nth(i).locator('summary').click();
        }
        const celle = await righe.nth(0).locator('tbody tr').evaluateAll((e) => e.map((r) => [...r.cells].map((c) => c.textContent.replace(/\s+/g, ' ').trim()).join(' | ')));
        check('le domande con risposta corretta, quanti l\'hanno sbagliata ed errore piu\' frequente', JSON.stringify(celle) === JSON.stringify([
            '1. Ascoltare è tacere? Risposta corretta: Falso | 100% 1 su 1 | Vero 1 studente',
            '2. Che cosa aiuta <chi> parla? Risposta corretta: Guardarlo; Ripetere le sue parole | 100% 1 su 1 | Interromperlo 1 studente']), celle);
        const frasi = await page.locator('.modulo-riga .form-hint').evaluateAll((e) => e.map((p) => p.textContent.replace(/\s+/g, ' ').trim()));
        check('le tre frasi: aperta, H5P, mai svolto', JSON.stringify(frasi) === JSON.stringify(['La domanda aperta non fa punteggio e non è in elenco.',
            'Di un contenuto H5P si conserva il punteggio, non le singole risposte.', 'Nessuno studente l’ha ancora svolto.']), frasi);
        await page.setViewportSize({ width: 390, height: 844 });
        check('sul telefono niente scorre di lato', await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await Promise.all([page.waitForNavigation(), page.click('.back-link')]);
        check('si torna al report del corso', new URL(page.url()).pathname === '/reports/courses/' + D.corso, [page.url()]);
    } finally {
        await browser.close();
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
