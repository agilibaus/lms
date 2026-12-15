/**
 * Il passo dopo una lezione completata, nella pagina (15/12, Alessandro):
 *   - prima di «Segna come completata» non c'e';
 *   - dopo, la pagina torna in fondo e il pulsante si vede sullo schermo,
 *     al posto di «Segna come completata», e porta alla lezione dopo;
 *   - con il modulo dopo chiuso per data: la frase e «Torna al corso»;
 *   - lo staff non lo vede.
 * Le regole, caso per caso, sono in passo_dopo_test.php.
 *
 * Crea un corso e uno studente suoi, e alla fine li toglie.
 *
 * Esecuzione:  node tests/passo_dopo.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[passo-dopo]';
const EMAIL = 'studente@passo-dopo.invalid';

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

// Due moduli: il primo con due lezioni lunghe (la pagina scorre), il
// secondo che si apre fra tre giorni.
function semina() {
    togli();
    return JSON.parse(php(`
        $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
        $pdo->prepare('INSERT INTO courses (title, slug, is_published, enrollment_mode, created_by) VALUES (?, ?, 1, "open", ?)')
            ->execute([$argv[1], 'passo-dopo-' . time(), $admin]);
        $corso = (int) $pdo->lastInsertId();
        $apertura = $pdo->query("SELECT DATE(NOW() + INTERVAL 3 DAY)")->fetchColumn();
        $modulo = static function (string $titolo, int $pos, ?string $da) use ($pdo, $corso): int {
            $pdo->prepare('INSERT INTO modules (course_id, title, position, available_from) VALUES (?, ?, ?, ?)')
                ->execute([$corso, $titolo, $pos, $da]);
            return (int) $pdo->lastInsertId();
        };
        $testo = str_repeat('<p>Un paragrafo della lezione, abbastanza lungo da far scorrere la pagina.</p>', 40);
        $lezione = static function (int $m, string $titolo, int $pos) use ($pdo, $testo): int {
            $pdo->prepare('INSERT INTO lessons (module_id, title, content_html, position) VALUES (?, ?, ?, ?)')
                ->execute([$m, $titolo, $testo, $pos]);
            return (int) $pdo->lastInsertId();
        };
        $primo = $modulo('Primi passi', 1, null);
        $l1 = $lezione($primo, 'Il respiro', 1);
        $l2 = $lezione($primo, 'La postura', 2);
        $lezione($modulo('Ascolto', 2, $apertura), 'Ascoltare', 1);
        $pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at, name_display)
                       VALUES (?, ?, 'Prova', 'Passo', 'studente', 1, NOW(), NOW(), 'full')")
            ->execute([$argv[2], password_hash($argv[3], PASSWORD_DEFAULT)]);
        $pdo->prepare('INSERT INTO enrollments (user_id, course_id) VALUES (?, ?)')->execute([(int) $pdo->lastInsertId(), $corso]);
        echo json_encode(['corso' => $corso, 'l1' => $l1, 'l2' => $l2,
            'data' => (new DateTimeImmutable($apertura))->format('d/m/Y')]);
    `, MARCHIO, EMAIL, PASSWORD));
}

async function entra(browser, viewport, email) {
    const ctx = await browser.newContext({ viewport });
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type=submit]')]);
    return page;
}

const passo = (page) => page.evaluate(() => {
    const p = document.getElementById('passo-dopo');
    if (!p) {
        return null;
    }
    const a = p.querySelector('a.btn');
    const r = a.getBoundingClientRect();
    const f = p.querySelector('.form-hint');
    return {
        comando: a.textContent.trim(),
        indirizzo: a.getAttribute('href'),
        frase: f ? f.textContent.trim() : null,
        sulloSchermo: r.top >= 0 && r.bottom <= innerHeight,
        scorsa: scrollY > 0,
        segna: !!document.querySelector('form[action$="/complete"]'),
    };
});

(async () => {
    const C = semina();
    const browser = await chromium.launch();

    try {
        for (const [schermo, viewport] of [['computer', { width: 1280, height: 800 }], ['telefono', { width: 390, height: 844 }]]) {
            console.log('\n' + schermo);
            php('$pdo->prepare("DELETE lp FROM lesson_progress lp JOIN users u ON u.id = lp.user_id WHERE u.email = ?")->execute([$argv[1]]);', EMAIL);
            const page = await entra(browser, viewport, EMAIL);

            await page.goto(BASE + '/lessons/' + C.l1);
            check('prima di completarla: niente passo dopo, c\'e\' «Segna come completata»',
                (await passo(page)) === null && !!(await page.$('form[action$="/complete"]')));

            await Promise.all([page.waitForNavigation(), page.click('form[action$="/complete"] button[type=submit]')]);
            await page.waitForTimeout(200);
            const p1 = await passo(page);
            check('completata: la pagina torna in fondo, con «Vai alla lezione successiva» sullo schermo',
                page.url().endsWith('/lessons/' + C.l1 + '#passo-dopo') && p1 !== null
                    && p1.comando === 'Vai alla lezione successiva' && p1.indirizzo === '/lessons/' + C.l2
                    && p1.frase === null && p1.sulloSchermo && p1.scorsa && !p1.segna,
                [page.url(), JSON.stringify(p1)]);

            await Promise.all([page.waitForNavigation(), page.click('#passo-dopo a.btn')]);
            check('il pulsante porta alla lezione dopo', page.url() === BASE + '/lessons/' + C.l2, [page.url()]);

            await Promise.all([page.waitForNavigation(), page.click('form[action$="/complete"] button[type=submit]')]);
            await page.waitForTimeout(200);
            const p2 = await passo(page);
            check('ultima del modulo, il modulo dopo si apre fra tre giorni: la frase e «Torna al corso»',
                p2 !== null && p2.comando === 'Torna al corso' && p2.indirizzo === '/courses/' + C.corso
                    && p2.frase === 'Il prossimo modulo si apre il ' + C.data + '.' && p2.sulloSchermo,
                [JSON.stringify(p2)]);
            await page.context().close();
        }

        for (const email of ['admin@test.it', 'tutor1@test.it']) {
            const page = await entra(browser, { width: 1280, height: 800 }, email);
            await page.goto(BASE + '/lessons/' + C.l1);
            check(email + ': nessun passo dopo', (await passo(page)) === null);
            await page.context().close();
        }
    } finally {
        await browser.close();
        togli();
    }

    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); togli(); process.exit(1); });
