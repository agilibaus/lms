/**
 * Il menu «Gruppo» nei report di un corso (26/12, Alessandro): report del
 * corso, «Questionari del corso», Griglia, Fruizione dei video.
 *
 * Due edizioni («2026» e «Aurora 2027», due gruppi ciascuna), un gruppo senza
 * codice e uno studente senza gruppo. In ogni pagina e in ogni file scaricato
 * ci sono solo gli studenti scelti; la scelta passa da un report all'altro,
 * resta ordinando, aprendo uno studente e tornando indietro; il tutor sceglie
 * solo fra i suoi gruppi e non vede quelli degli altri nemmeno scrivendo
 * l'indirizzo. Sul telefono «Completato 100%» sta accanto a «Progresso», e un
 * codice lungo non allarga la Griglia.
 *
 * Crea il corso, i gruppi e gli utenti, e alla fine li toglie.
 *
 * Esecuzione:  node tests/filtro_gruppo.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const TITOLO = 'Prova filtro gruppo';
const LUNGO = 'Aurora 2027 con un nome molto lungo da ente che finanzia';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.forEach((d) => console.log('         · ' + (typeof d === 'string' ? d : JSON.stringify(d))));
    }
}

const php = (codice, ...argomenti) => execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
    + ' $db = App\\Core\\Database::connection();' + codice, '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' });

const togli = () => php(`
    $db->prepare("DELETE FROM courses WHERE title = ?")->execute([$argv[1]]);
    $db->prepare("DELETE FROM \`groups\` WHERE description = ?")->execute([$argv[1]]);
    $db->exec("DELETE FROM users WHERE email LIKE 'filtro-gruppo-%@esempio.invalid'");
`, TITOLO);

const semina = () => JSON.parse(php(`
    [, $titolo, $lungo, $password] = $argv;
    $admin = (int) $db->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $utente = static function (string $chi, string $ruolo) use ($db, $password): int {
        $db->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at)
                      VALUES (?, ?, ?, 'Filtro', ?, 1, NOW(), NOW())")->execute(["filtro-gruppo-$chi@esempio.invalid", $ruolo === 'tutor' ? password_hash($password, PASSWORD_DEFAULT) : 'x', $chi, $ruolo]);
        return (int) $db->lastInsertId();
    };
    $tutor = $utente('tutor', 'tutor');
    $corso = App\\Models\\CourseModel::create($titolo, 'prova-filtro-' . time(), null, true, $admin);
    $m = App\\Models\\ModuleModel::create($corso, 'Primo');
    $lezione = App\\Models\\LessonModel::create($m, 'Lezione', '<p>Testo</p>', 'bunny', 'prova');
    $quiz = App\\Models\\QuizModel::create($m, 'Verifica', 70);
    $d = App\\Models\\QuizQuestionModel::create($quiz, 'Vero?', 'true_false');
    foreach (['Vero' => 1, 'Falso' => 0] as $testo => $giusta) {
        $db->prepare('INSERT INTO quiz_options (question_id, option_text, is_correct, position) VALUES (?, ?, ?, 1)')->execute([$d, $testo, $giusta]);
        $o[$giusta] = (int) $db->lastInsertId();
    }
    $g = [];
    $gruppi = ['giallo26' => ['Giallo', '2026', null, ['Anna', 'Bruno']], 'viola26' => ['Viola', '2026', null, ['Carla']],
        'giallo27' => ['Giallo', $lungo, $tutor, ['Dario']], 'viola27' => ['Viola', $lungo, $tutor, ['Elisa']], 'verde' => ['Verde', null, null, ['Fabio']], '' => [null, null, null, ['Gina']]];
    foreach ($gruppi as $chiave => [$nome, $codice, $di, $membri]) {
        if ($nome !== null) {
            $g[$chiave] = App\\Models\\GroupModel::create($nome, $titolo, $di, $codice);
            App\\Models\\GroupModel::addCourse($g[$chiave], $corso);
        }
        foreach ($membri as $chi) {
            $u = $utente($chi, 'studente');
            if ($nome !== null) { App\\Models\\GroupModel::addMember($g[$chiave], $u); }
            App\\Models\\EnrollmentModel::enroll($u, $corso, true);
            // Sbaglia solo chi e' del 2027.
            $bene = $di === null;
            App\\Models\\QuizAttemptModel::create($u, $quiz, $bene ? 100.0 : 0.0, $bene, [['question_id' => $d, 'selected_option_id' => $o[(int) $bene], 'answer_text' => null, 'is_correct' => $bene]]);
            if ($chi === 'Elisa') { $db->prepare('UPDATE enrollments SET progress_pct = 100, completed_at = NOW() WHERE user_id = ?')->execute([$u]); }
        }
    }
    echo json_encode(['corso' => $corso, 'g' => $g]);
`, TITOLO, LUNGO, PASSWORD));

async function entra(browser, email) {
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
    return page;
}

const NOMI = ['Anna', 'Bruno', 'Carla', 'Dario', 'Elisa', 'Fabio', 'Gina'];
const presenti = (testo) => NOMI.filter((n) => testo.includes(n + ' Filtro')).join(' ');

(async () => {
    togli();
    const D = semina();
    const browser = await chromium.launch();
    const corso = '/reports/courses/' + D.corso;
    const video = '/reports/fruizione/' + D.corso;
    const c26 = 'codice-' + D.g.giallo26;
    const c27 = 'codice-' + D.g.giallo27;

    try {
        const a = await entra(browser, 'admin@test.it');
        await a.goto(BASE + corso);
        const menu = () => a.locator('#filtro-gruppo').evaluate((s) => [...s.children].map((x) => (x.tagName === 'OPTGROUP' ? x.label + ': ' + [...x.children].map((o) => o.text).join(' | ') : x.text)));
        const voci = await menu();
        check('il menu: tutti, per codice, per gruppo, senza gruppo', JSON.stringify(voci) === JSON.stringify(['Tutti gli iscritti',
            `Per codice: 2026 (2 gruppi) | ${LUNGO} (2 gruppi)`,
            `Per gruppo: Giallo · 2026 | Giallo · ${LUNGO} | Verde | Viola · 2026 | Viola · ${LUNGO}`, 'Senza gruppo']), voci);

        // Pagine e file, per ogni scelta.
        const attesi = { '': NOMI.join(' '), [c26]: 'Anna Bruno Carla', [c27]: 'Dario Elisa', [D.g.giallo26]: 'Anna Bruno', [D.g.verde]: 'Fabio', nessuno: 'Gina' };
        const sbagli = [];
        for (const [scelta, chi] of Object.entries(attesi)) {
            for (const url of [corso, corso + '/griglia', video, corso + '/csv', corso + '/griglia/csv', video + '/csv']) {
                const visti = presenti(await (await a.context().request.get(BASE + url + (scelta === '' ? '' : '?gruppo=' + scelta))).text());
                if (visti !== chi) sbagli.push(`${url} ${scelta}: ${visti}`);
            }
        }
        check('ogni pagina e ogni file hanno solo gli studenti scelti', sbagli.length === 0, sbagli);
        const nome = (await a.context().request.get(BASE + corso + '/csv?gruppo=' + c26)).headers()['content-disposition'] || '';
        check('il nome del file dice la scelta', nome.includes('report-corso-prova-filtro-gruppo-2026'), [nome]);

        const errori = {};
        for (const scelta of ['', c26, c27]) {
            await a.goto(BASE + corso + '/questionari' + (scelta === '' ? '' : '?gruppo=' + scelta));
            errori[scelta] = [(await a.locator('.modulo-riga-stato').innerText()), (await a.locator('td[data-label="Sbagliata da"] .cell-sub').textContent()).trim()];
        }
        check('«Questionari del corso» conta solo la scelta', JSON.stringify(errori) === JSON.stringify({ '': ['7 studenti · 5 superati (71%)', '2 su 7'],
            [c26]: ['3 studenti · 3 superati (100%)', '0 su 3'], [c27]: ['2 studenti · 0 superati (0%)', '2 su 2'] }), [errori]);

        // La scelta fatta dal menu passa da una pagina all'altra.
        await a.goto(BASE + corso + '?ordina=progresso&verso=desc');
        await a.selectOption('#filtro-gruppo', c27);
        await a.click('.report-filtro button');
        await a.waitForLoadState('networkidle');
        const scelto = () => a.locator('#filtro-gruppo').inputValue();
        check('filtrando resta l\'ordine', (await scelto()) === c27 && a.url().includes('ordina=progresso') && a.url().includes('verso=desc'), [a.url()]);
        const giro = [];
        const clic = async (selettore) => { await a.click(selettore); await a.waitForLoadState('networkidle'); };
        await clic('th a.ordina >> nth=0'); giro.push(['ordinando', await scelto()]);
        await clic('td[data-label="Studente"] a >> nth=0'); await clic('.back-link'); giro.push(['studente e ritorno', await scelto()]);
        await clic('.report-comandi a:text("Griglia del corso")'); giro.push(['Griglia', await scelto()]);
        await clic('.griglia-filtri a >> nth=1'); giro.push(['Griglia, un modulo', await scelto()]);
        await clic('.report-filtro button'); giro.push(['Griglia, il modulo resta filtrando', a.url().includes('modulo=1') ? c27 : a.url()]);
        await clic('.back-link'); await clic('.report-comandi a:text("Questionari del corso")'); giro.push(['Questionari', await scelto()]);
        await clic('.back-link'); giro.push(['di nuovo il report', await scelto()]);
        check('la scelta resta da una pagina all\'altra', giro.every((g) => g[1] === c27), giro);

        // Il tutor dei due gruppi del 2027.
        const t = await entra(browser, 'filtro-gruppo-tutor@esempio.invalid');
        await t.goto(BASE + corso);
        const sue = await t.locator('#filtro-gruppo option').allTextContents();
        check('il tutor sceglie solo fra i suoi gruppi, senza «Senza gruppo»', JSON.stringify(sue) === JSON.stringify(['Tutti gli iscritti', `${LUNGO} (2 gruppi)`, `Giallo · ${LUNGO}`, `Viola · ${LUNGO}`]), sue);
        const fuori = [];
        for (const scelta of [c26, D.g.giallo26, 'nessuno']) {
            for (const url of [corso, corso + '/griglia', video, corso + '/csv']) {
                const visti = presenti(await (await t.context().request.get(BASE + url + '?gruppo=' + scelta)).text());
                if (visti !== 'Dario Elisa') fuori.push(`${url} ${scelta}: ${visti}`);
            }
        }
        check('un gruppo non suo nell\'indirizzo non mostra nessun altro', fuori.length === 0, fuori);

        // Il telefono.
        await a.setViewportSize({ width: 375, height: 800 });
        const largo = [];
        for (const url of [corso, corso + '/questionari', corso + '/griglia', video]) {
            await a.goto(BASE + url + '?gruppo=' + c27);
            const m = await a.evaluate(() => [document.documentElement.scrollWidth - innerWidth, document.querySelector('.report-filtro select').getBoundingClientRect().right <= innerWidth]);
            if (m[0] > 0 || !m[1]) largo.push([url, m]);
        }
        check('sul telefono il menu ci sta, anche con un codice lungo', largo.length === 0, largo);
        await a.goto(BASE + corso + '?gruppo=' + c27);
        const cella = await a.locator('td[data-label="Progresso"]:has(.badge)').evaluate((c) => {
            const b = c.querySelector('.badge').getBoundingClientRect();
            const r = document.createRange();
            r.selectNodeContents(c.querySelector('span').lastChild);
            const n = [...r.getClientRects()].pop();
            return { stessaRiga: Math.abs((b.top + b.bottom) / 2 - (n.top + n.bottom) / 2) < 6, dopo: n.right > b.right };
        });
        check('«Completato 100%» su una riga, accanto a «Progresso»', cella.stessaRiga && cella.dopo, [cella]);
        await a.goto(BASE + corso + '/griglia?gruppo=' + c27);
        const colonna = await a.locator('.griglia tbody .griglia-testo').first().evaluate((c) => c.getBoundingClientRect().width);
        check('nella Griglia un codice lungo non allarga la colonna', colonna < 200, [colonna]);
    } finally {
        await browser.close();
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
