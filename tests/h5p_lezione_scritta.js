/**
 * Sotto un esercizio H5P della lezione non c'e' piu' nessuna scritta
 * (02/01/2027, Alessandro); se l'esercizio non si carica, lo si dice ancora.
 * Sul telefono non c'e' nemmeno la cornice, nelle lezioni e nei questionari;
 * su tablet e computer resta.
 *
 * Crea un corso con una lezione, un contenuto H5P e un questionario H5P; alla
 * fine toglie tutto.
 *
 * Esecuzione:  node tests/h5p_lezione_scritta.js   (server di sviluppo
 * acceso, semina dei permessi fatta: entra come stud@test.it)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[h5p-scritta]';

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

const nuovo = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2)); echo $pdo->lastInsertId();', sql, ...a).trim();
let cartella = '';

function togli() {
    nuovo('DELETE FROM courses WHERE title = ?', MARCHIO);
    if (cartella !== '') {
        php('App\\Core\\H5PArchivio::elimina($argv[1]);', cartella);
    }
}

(async () => {
    togli();
    const corso = nuovo("INSERT INTO courses (title, slug, is_published, created_by) SELECT ?, 'h5p-scritta', 1, id FROM users WHERE email = 'admin@test.it'", MARCHIO);
    const modulo = nuovo("INSERT INTO modules (course_id, title, position) VALUES (?, 'Modulo', 0)", corso);
    const lezione = nuovo("INSERT INTO lessons (module_id, title, video_provider, position) VALUES (?, 'Lezione', 'none', 0)", modulo);
    nuovo("INSERT INTO enrollments (user_id, course_id) SELECT id, ? FROM users WHERE email = 'stud@test.it'", corso);
    cartella = php(`
        $f = tempnam(sys_get_temp_dir(), "h5p");
        $z = new ZipArchive(); $z->open($f, ZipArchive::OVERWRITE);
        $z->addFromString("h5p.json", json_encode(["title" => "Fisarmonica", "mainLibrary" => "H5P.Accordion", "preloadedDependencies" => [["machineName" => "H5P.Accordion", "majorVersion" => 1, "minorVersion" => 0]]]));
        $z->addFromString("content/content.json", "{}");
        $z->addFromString("H5P.Accordion-1.0/library.json", "{}");
        $z->close();
        $a = App\\Core\\H5PArchivio::apriPerLezione($f, (int) $argv[1]); unlink($f);
        App\\Models\\LessonH5PModel::create((int) $argv[1], $a, "prova.h5p"); echo $a["dir"];`, lezione).trim();
    const quiz = nuovo("INSERT INTO quizzes (module_id, title, kind, h5p_dir, h5p_library, h5p_file) VALUES (?, 'Questionario', 'h5p', ?, 'H5P.MultiChoice 1.16', 'prova.h5p')", modulo, cartella);
    const browser = await chromium.launch();

    try {
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'stud@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await page.click('form.auth-form button[type="submit"]');
        await page.waitForLoadState('networkidle');

        // In caricamento: le richieste dell'esercizio non rispondono.
        const esercizio = '**/lessons/' + lezione + '/h5p/**';
        await page.route(esercizio, () => {});
        await page.goto(BASE + '/lessons/' + lezione, { waitUntil: 'domcontentloaded' });
        await page.waitForSelector('[data-avviso-completa]:not([hidden])');
        const sotto = await page.evaluate(() => {
            const f = document.querySelector('.lezione-h5p');
            return { testo: f.innerText.trim(), sotto: f.getBoundingClientRect().bottom - f.querySelector('.h5p-contenitore').getBoundingClientRect().bottom };
        });
        check('sotto l\'esercizio nessuna scritta e nessuno spazio vuoto', sotto.testo === '' && sotto.sotto < 1, [JSON.stringify(sotto)]);

        // Il questionario si apre a lezioni fatte.
        nuovo("INSERT INTO lesson_progress (user_id, lesson_id, completed_at) SELECT id, ?, NOW() FROM users WHERE email = 'stud@test.it'", lezione);
        await page.route('**/quizzes/' + quiz + '/h5p/**', () => {});
        const cornice = async (indirizzo) => {
            await page.goto(BASE + indirizzo, { waitUntil: 'domcontentloaded' });
            return page.evaluate(() => {
                const c = document.querySelector('.h5p-contenitore');
                if (c === null) { return 'manca: ' + location.pathname; }
                const s = getComputedStyle(c);
                return [s.paddingLeft, s.borderTopWidth, s.borderTopLeftRadius, s.backgroundColor].join(' ');
            });
        };
        const senza = '0px 0px 0px rgba(0, 0, 0, 0)';
        for (const [nome, indirizzo] of [['lezione', '/lessons/' + lezione], ['questionario', '/quizzes/' + quiz]]) {
            await page.setViewportSize({ width: 393, height: 760 });
            const telefono = await cornice(indirizzo);
            check(nome + ', telefono: niente cornice', telefono === senza, [telefono]);
            await page.setViewportSize({ width: 768, height: 1000 });
            const tablet = await cornice(indirizzo);
            await page.setViewportSize({ width: 1100, height: 760 });
            const computer = await cornice(indirizzo);
            check(nome + ', tablet e computer: la cornice resta', tablet === computer && computer.startsWith('16px 1px ') && computer.endsWith('rgb(255, 255, 255)'), [tablet, computer]);
        }
        const tema = await (await page.request.get(BASE + '/h5p/tema.css')).text();
        check('il fondo bianco di H5P si toglie', /\.h5p-content > \.h5p-question \{\s*background-color: transparent;/.test(tema));

        await page.unroute(esercizio);
        await page.route(esercizio, (r) => r.abort());
        await page.goto(BASE + '/lessons/' + lezione);
        const nota = page.locator('.lezione-h5p-nota');
        await nota.waitFor({ state: 'visible', timeout: 5000 }).catch(() => {});
        check('se non si carica, lo si dice', await nota.isVisible() && (await nota.innerText()).startsWith('L’esercizio non si è potuto caricare.'), [await nota.textContent()]);
    } finally {
        await browser.close();
        togli();
    }

    console.log('\nTotale: ' + ok + ' superati, ' + fail + ' falliti');
    process.exit(fail === 0 ? 0 : 1);
})().catch((e) => {
    console.error(e);
    togli();
    process.exit(1);
});
