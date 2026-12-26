/**
 * Due edizioni dello stesso corso, due gruppi (26/12, Alessandro).
 *
 * La Bacheca: con la seconda edizione e' piena dal primo giorno, e in cima
 * c'erano le risorse degli ultimi moduli. Ora sono divise per modulo,
 * nell'ordine del corso, e un modulo chiuso per chi guarda non compare.
 *
 * La scheda del gruppo: un corso con le date dell'edizione precedente avvisa
 * che i suoi moduli sono gia' aperti. Non avvisa il gruppo che segue le date
 * del corso mentre arrivano, ne' quello che ha le sue.
 *
 * Crea il corso, i gruppi e gli studenti, e alla fine li toglie.
 *
 * Esecuzione:  node tests/bacheca_edizioni.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[prova-edizioni]';
const VECCHIA = 'edizioni-vecchia@esempio.invalid';
const NUOVA = 'edizioni-nuova@esempio.invalid';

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
    $db->prepare("DELETE FROM courses WHERE title LIKE CONCAT(?, '%')")->execute([$argv[1]]);
    $db->prepare("DELETE FROM \`groups\` WHERE name LIKE CONCAT(?, '%')")->execute([$argv[1]]);
    $db->prepare("DELETE FROM users WHERE email IN (?, ?)")->execute([$argv[2], $argv[3]]);
`, MARCHIO, VECCHIA, NUOVA);

const semina = () => JSON.parse(php(`
    $admin = (int) $db->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $corso = App\\Models\\CourseModel::create($argv[1] . ' corso', 'prova-edizioni-' . time(), null, true, $admin);
    $m = [];
    foreach (['Le emozioni', 'I conflitti', 'Le regole'] as $i => $titolo) {
        $m[] = $id = App\\Models\\ModuleModel::create($corso, $titolo);
        $db->prepare('UPDATE modules SET available_from = NOW() - INTERVAL ? DAY WHERE id = ?')->execute([90 - 30 * $i, $id]);
    }
    $g = [];
    foreach (['vecchia' => [$argv[2], 200], 'nuova' => [$argv[3], 0]] as $nome => [$email, $giorni]) {
        $db->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at, name_display)
                      VALUES (?, ?, 'Prova', 'Edizioni', 'studente', 1, NOW(), NOW(), 'full')")->execute([$email, password_hash($argv[4], PASSWORD_DEFAULT)]);
        $chi = (int) $db->lastInsertId();
        $g[$nome] = $gruppo = App\\Models\\GroupModel::create($argv[1] . ' ' . $nome, null, null);
        App\\Models\\GroupModel::addMember($gruppo, $chi);
        App\\Models\\GroupModel::addCourse($gruppo, $corso);
        $db->prepare('UPDATE group_course_access SET granted_at = NOW() - INTERVAL ? DAY WHERE group_id = ?')->execute([$giorni, $gruppo]);
        App\\Models\\EnrollmentModel::enroll($chi, $corso, true);
        $autore ??= $chi;
    }
    $cat = App\\Models\\BoardModel::creaCategoria($corso, 'Strumenti', '#4F7256', null);
    // Titolo, modulo, in evidenza, pubblicata da quanti giorni: gli ultimi moduli per ultimi.
    foreach ([['Uno vecchia', 0, 0, 80], ['Uno in evidenza', 0, 1, 85], ['Uno recente', 0, 0, 70], ['Due', 1, 0, 50], ['Tre in evidenza', 2, 1, 20], ['Tre recente', 2, 0, 5]] as [$t, $i, $ev, $gg]) {
        $r = App\\Models\\BoardModel::crea($corso, $autore, ['category_id' => $cat, 'module_id' => $m[$i], 'title' => $t, 'kind' => 'altro', 'url' => null, 'description' => 'Testo'], 'published');
        $db->prepare('UPDATE board_resources SET featured = ?, published_at = NOW() - INTERVAL ? DAY WHERE id = ?')->execute([$ev, $gg, $r]);
    }
    echo json_encode(['corso' => $corso, 'm' => $m, 'g' => $g, 'cat' => $cat]);
`, MARCHIO, VECCHIA, NUOVA, PASSWORD));

// Le date del gruppo nuovo: null = nessuna, altrimenti giorni da oggi per modulo.
const date = (D, giorni) => php(`
    $db->prepare('DELETE FROM group_module_dates WHERE group_id = ?')->execute([$argv[1]]);
    foreach (json_decode($argv[2], true) as $modulo => $giorni) {
        $db->prepare('INSERT INTO group_module_dates (group_id, module_id, available_from) VALUES (?, ?, NOW() + INTERVAL ? DAY)')->execute([$argv[1], $modulo, $giorni]);
    }
`, D.g.nuova, JSON.stringify(giorni));

async function entra(browser, email, larghezza = 1280) {
    const page = await (await browser.newContext({ viewport: { width: larghezza, height: 900 } })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
    return page;
}

// I titoli della pagina, nell'ordine: «# modulo» e le sue risorse.
const pagina = (page) => page.locator('.bacheca-sezione :is(.bacheca-modulo, .bacheca-titolo)').evaluateAll((e) =>
    e.map((x) => (x.classList.contains('bacheca-modulo') ? '# ' : '') + x.textContent.trim()));
const stesso = (a, b) => JSON.stringify(a) === JSON.stringify(b);
const UNO = ['# Modulo 1 · Le emozioni', 'Uno in evidenza', 'Uno recente', 'Uno vecchia'];
const DUE = ['# Modulo 2 · I conflitti', 'Due'];
const TRE = ['# Modulo 3 · Le regole', 'Tre in evidenza', 'Tre recente'];

(async () => {
    togli();
    const D = semina();
    const browser = await chromium.launch();

    try {
        const s = await entra(browser, NUOVA);
        const cat = BASE + '/bacheca/categorie/' + D.cat;
        await s.goto(cat);
        let v = await pagina(s);
        check('la Bacheca per modulo, nell\'ordine del corso', stesso(v, [...UNO, ...DUE, ...TRE]), v);
        const livelli = await s.locator('.bacheca-sezione :is(h1, h2, h3)').evaluateAll((e) => e.map((x) => x.tagName + (x.classList.contains('bacheca-modulo') ? 'm' : 'r')));
        check('i titoli delle risorse stanno sotto quello del modulo', livelli.length === 9 && livelli.every((l) => l === 'H2m' || l === 'H3r'), livelli);

        await s.locator('.bacheca-risorsa', { hasText: 'Tre recente' }).locator('.bacheca-tengo').click();
        await s.waitForLoadState('networkidle');
        await s.goto(cat);
        await s.locator('.bacheca-risorsa', { hasText: 'Uno vecchia' }).locator('.bacheca-tengo').click();
        await s.waitForLoadState('networkidle');
        await s.goto(BASE + '/bacheca/mie?corso=' + D.corso);
        v = await pagina(s);
        check('«Le mie risorse» allo stesso modo', stesso(v, [UNO[0], 'Uno vecchia', TRE[0], 'Tre recente']), v);

        date(D, { [D.m[1]]: 10, [D.m[2]]: 20 });
        await s.goto(cat);
        v = await pagina(s);
        check('un modulo chiuso per questo gruppo non compare, nemmeno il suo titolo', stesso(v, UNO), v);

        const a = await entra(browser, 'admin@test.it');
        const avviso = async (gruppo) => {
            await a.goto(BASE + `/admin/groups/${gruppo}/edit`);
            return (await a.locator('.assign-avviso').allTextContents()).map((t) => t.replace(/\s+/g, ' ').trim());
        };
        const FRASE = (n) => n === 1
            ? '1 modulo ha una data del corso già passata: per questo gruppo risulta già aperto. Imposta le date del gruppo.'
            : `${n} moduli hanno una data del corso già passata: per questo gruppo risultano già aperti. Imposta le date del gruppo.`;

        v = await avviso(D.g.nuova);
        check('con le date del gruppo per due moduli su tre, avvisa per uno', stesso(v, [FRASE(1)]), v);
        date(D, {});
        v = await avviso(D.g.nuova);
        check('un gruppo nuovo con le date dell\'edizione precedente avvisa', stesso(v, [FRASE(3)]), v);
        await a.locator('.assign-avviso a').click();
        await a.waitForLoadState('networkidle');
        check('il collegamento apre «Date dei moduli»', a.url().endsWith(`/admin/groups/${D.g.nuova}/courses/${D.corso}/date`), [a.url()]);
        date(D, { [D.m[0]]: -1, [D.m[1]]: 10, [D.m[2]]: 20 });
        v = await avviso(D.g.nuova);
        check('con tutte le sue date non avvisa', v.length === 0, v);
        v = await avviso(D.g.vecchia);
        check('il gruppo che ha seguito le date del corso non avvisa', v.length === 0, v);

        date(D, {});
        const t = await entra(browser, 'admin@test.it', 375);
        await t.goto(BASE + `/admin/groups/${D.g.nuova}/edit`);
        const misure = await t.evaluate(() => {
            const r = document.querySelector('.assign-avviso .alert').getBoundingClientRect();
            const voce = document.querySelector('.assign-list li').getBoundingClientRect();
            return { stessa: Math.abs(r.left - voce.left) < 1 && Math.abs(r.right - voce.right) < 1, scorre: document.documentElement.scrollWidth > innerWidth };
        });
        check('sul telefono l\'avviso e\' largo quanto il corso e niente scorre di lato', misure.stessa && !misure.scorre, [misure]);
    } finally {
        await browser.close();
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
