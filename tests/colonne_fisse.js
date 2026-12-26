/**
 * Tabelle uguali una sotto l'altra: colonne nello stesso punto (26/12,
 * Alessandro). Le larghezze le decideva il contenuto, e da un corso
 * all'altro le colonne si spostavano.
 *
 * - report dello studente: i questionari di due corsi, uno con nomi corti e
 *   uno con nomi lunghi, e i loro materiali allineati ai questionari;
 * - «Questionari del corso»: due questionari aperti insieme;
 * - niente esce dalla sua cella, anche nella tabella piu' stretta;
 * - i nomi delle colonne di numeri finiscono sopra i numeri, con la freccia
 *   dell'ordine (a sinistra del nome) e senza;
 * - il nome di un file va a capo dopo un trattino basso;
 * - sul telefono restano le schede e niente scorre di lato.
 *
 * Crea i suoi corsi e il suo studente, e alla fine li toglie.
 *
 * Esecuzione:  node tests/colonne_fisse.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[prova-colonne]';
const EMAIL = 'prova-colonne@esempio.invalid';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.forEach((d) => console.log('         · ' + (typeof d === 'string' ? d : JSON.stringify(d))));
    }
}

function php(codice, ...argomenti) {
    return execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
        + ' $pdo = App\\Core\\Database::connection();' + codice, '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' });
}

const togli = () => php('$pdo->prepare("DELETE FROM courses WHERE title LIKE CONCAT(?, \'%\')")->execute([$argv[1]]);'
    + ' $pdo->prepare("DELETE FROM users WHERE email = ?")->execute([$argv[2]]);', MARCHIO, EMAIL);

const semina = () => JSON.parse(php(`
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at, name_display)
                   VALUES (?, 'x', 'Prova', 'Colonne', 'studente', 1, NOW(), NOW(), 'full')")->execute([$argv[2]]);
    $chi = (int) $pdo->lastInsertId();
    $corsi = [];
    $fai = static function (string $nome, array $quiz, string $file, string $lezione) use ($pdo, $admin, $chi, $argv, &$corsi): void {
        $corso = App\\Models\\CourseModel::create($argv[1] . ' ' . $nome, 'prova-colonne-' . count($corsi) . '-' . time(), null, true, $admin);
        App\\Models\\EnrollmentModel::enroll($chi, $corso, true);
        foreach ($quiz as [$titolo, $modulo, $pct, $domanda, $risposta]) {
            $m = App\\Models\\ModuleModel::create($corso, $modulo);
            $q = App\\Models\\QuizModel::create($m, $titolo, 70);
            $d = App\\Models\\QuizQuestionModel::create($q, $domanda, 'true_false');
            $pdo->prepare('INSERT INTO quiz_options (question_id, option_text, is_correct, position) VALUES (?, ?, 0, 1)')->execute([$d, $risposta]);
            $o = (int) $pdo->lastInsertId();
            App\\Models\\QuizAttemptModel::create($chi, $q, $pct, $pct >= 70, [['question_id' => $d, 'selected_option_id' => $o, 'answer_text' => null, 'is_correct' => false]]);
        }
        $l = App\\Models\\LessonModel::create($m, $lezione, '<p>Testo</p>', 'none', null);
        $pdo->prepare("INSERT INTO lesson_materials (lesson_id, file_name, file_path) VALUES (?, ?, 'prova/niente')")->execute([$l, $file]);
        $corsi[] = $corso;
    };
    $fai('Uno', [['Fine', 'Tappa', 100.0, 'Sì?', 'No']], 'Uva.mp3', 'Audio');
    $fai('Due', [
        ['Verifica: comunicare con i figli durante l’adolescenza', 'Le emozioni in famiglia, dalla nascita alla scuola', 40.0, 'Quando un bambino piange a lungo e non sappiamo perché, che cosa lo aiuta di più in quel momento?', 'Lasciarlo solo finché non smette da sé, così impara'],
        ['Breve', 'Fine', 100.0, 'Vero?', 'No'],
    ], 'Regole_della_nostra_famiglia_da_appendere_in_cucina.pdf', 'Ascoltare davvero: le basi dell’ascolto attivo in famiglia');
    echo json_encode(['chi' => $chi, 'corso' => $corsi[1]]);
`, MARCHIO, EMAIL));

// Dove comincia ogni colonna, tabella per tabella.
const colonne = (page, quali) => page.locator(quali).evaluateAll((e) => e.map((t) =>
    [...t.querySelectorAll('thead th')].map((h) => Math.round(h.getBoundingClientRect().left))));
const uguali = (righe) => righe.length === 2 && JSON.stringify(righe[0]) === JSON.stringify(righe[1]);

// Il testo che esce dalla sua cella: nomi, etichette, date.
const fuori = (page) => page.evaluate(() => {
    const esce = [];
    document.querySelectorAll('.tabella-schede .data-table :is(th, td)').forEach((c) => {
        const r = document.createRange();
        r.selectNodeContents(c);
        const s = getComputedStyle(c);
        const cella = c.getBoundingClientRect();
        [...c.querySelectorAll('.badge')].map((b) => b.getBoundingClientRect())
            .concat(c.querySelector('.ordina, .sr-only') ? [] : [...r.getClientRects()])
            .forEach((t) => {
                if (t.right > cella.right - parseFloat(s.paddingRight) + 1) {
                    esce.push(c.textContent.replace(/\s+/g, ' ').trim());
                }
            });
    });
    return esce;
});

// Fine del nome della colonna e fine del numero sotto, per ogni colonna di numeri.
const numeri = (page) => page.evaluate(() => {
    const inizio = (nodo) => {
        const r = document.createRange();
        r.selectNodeContents(nodo);
        return r.getClientRects()[0].left; // la prima riga: li' sta la freccia
    };
    const fine = (nodo) => {
        const r = document.createRange();
        r.selectNodeContents(nodo);
        return Math.max(...[...r.getClientRects()].map((x) => x.right));
    };
    return [...document.querySelectorAll('.data-table')].flatMap((t) => [...t.querySelectorAll('thead th.col-numero')].map((h) => {
        const a = h.querySelector('.ordina');
        const nome = [...(h.querySelector('.ordina-nome') || a || h).childNodes].find((n) => n.nodeType === 3 && n.textContent.trim() !== '');
        const f = h.querySelector('.ordina-freccia');
        return {
            nome: nome.textContent, titolo: fine(nome), numero: fine(t.querySelector('tbody tr').cells[h.cellIndex]),
            freccia: f && f.textContent !== '' ? [f.getBoundingClientRect().left, fine(f)] : null,
            inizio: inizio(nome),
            prima: h.previousElementSibling.getBoundingClientRect().right - parseFloat(getComputedStyle(h.previousElementSibling).paddingRight),
        };
    }));
});

(async () => {
    togli();
    const D = semina();
    const browser = await chromium.launch();

    try {
        const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);

        const studente = BASE + '/reports/students/' + D.chi;
        const corso = BASE + '/reports/courses/' + D.corso + '/questionari';
        const quiz = '.tabella-schede:not(.report-studente-materiali) > .data-table';
        const materiali = '.report-studente-materiali > .data-table';

        // La finestra in cui la tabella e' larga appena piu' di 50 rem.
        await page.goto(studente);
        const cornice = 1280 - await page.locator('.tabella-schede').first().evaluate((e) => e.clientWidth);

        for (const w of [1700, 1280, cornice + 802]) {
            await page.setViewportSize({ width: w, height: 900 });
            await page.goto(studente);
            const q = await colonne(page, quiz);
            const m = await colonne(page, materiali);
            check(`${w} px: i questionari dei due corsi hanno le colonne nello stesso punto`, uguali(q), q);
            check(`${w} px: i materiali anche, sotto «Modulo» e «Ultimo tentativo»`,
                uguali(m) && Math.abs(m[0][1] - q[0][1]) <= 1 && Math.abs(m[0][2] - q[0][5]) <= 1, [...q, ...m]);
            const e = await fuori(page);
            check(`${w} px: niente esce dalla sua cella`, e.length === 0, e);

            await page.goto(corso);
            await page.locator('.modulo-riga > summary').evaluateAll((s) => s.forEach((x) => x.click()));
            const d = await colonne(page, '.data-table');
            const e2 = await fuori(page);
            check(`${w} px: «Questionari del corso», colonne nello stesso punto e niente fuori`, uguali(d) && e2.length === 0, [...d, ...e2]);
        }

        for (const w of [1280, cornice + 802]) {
            await page.setViewportSize({ width: w, height: 900 });
            for (const [come, dove] of [['senza ordine', studente], ['con la freccia', studente + '?ordina=punteggio&verso=asc'],
                ['con la freccia su «Tentativi»', studente + '?ordina=tentativi&verso=asc'], ['«Questionari del corso»', corso]]) {
                await page.goto(dove);
                await page.locator('.modulo-riga > summary').evaluateAll((s) => s.forEach((x) => x.click()));
                const n = await numeri(page);
                check(`il nome della colonna finisce sopra il numero, a ${w} px: ${come}`, n.length > 0
                    && n.every((x) => Math.abs(x.titolo - x.numero) <= 1.5 && (x.freccia === null || (x.freccia[0] >= x.prima && x.freccia[1] <= x.inizio && x.inizio - x.freccia[1] < 8))), n);
            }
        }

        await page.setViewportSize({ width: 1280, height: 900 });
        await page.goto(studente);
        const righe = await page.locator(materiali + ' tbody td:first-child').evaluateAll((e) => e.map((c) => {
            const testi = [];
            const w = document.createTreeWalker(c, NodeFilter.SHOW_TEXT);
            let su = null;
            while (w.nextNode()) {
                [...w.currentNode.textContent].forEach((ch, i) => {
                    const r = document.createRange();
                    r.setStart(w.currentNode, i);
                    r.setEnd(w.currentNode, i + 1);
                    const y = Math.round(r.getBoundingClientRect().top);
                    if (su === null || y > su + 4) { testi.push(''); su = y; }
                    testi[testi.length - 1] += ch;
                });
            }
            return testi;
        }).find((t) => t.join('').startsWith('Regole')));
        check('il nome di un file va a capo dopo un trattino basso', righe.length > 1 && righe.slice(0, -1).every((r) => r.endsWith('_')), righe);

        await page.setViewportSize({ width: 390, height: 844 });
        for (const dove of [studente, corso]) {
            await page.goto(dove);
            await page.locator('.modulo-riga > summary').evaluateAll((s) => s.forEach((x) => x.click()));
            check('sul telefono schede, e niente scorre di lato: ' + new URL(dove).pathname.replace(/\d+/g, 'N'), await page.evaluate(() =>
                [...document.querySelectorAll('.data-table')].every((t) => getComputedStyle(t).display === 'block')
                && document.documentElement.scrollWidth <= innerWidth));
        }
    } finally {
        await browser.close();
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
