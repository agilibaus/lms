/**
 * «Studenti fermi»: la colonna «Gruppo» (30/12, Alessandro).
 *   - solo i gruppi a cui e' assegnato il corso di quella riga;
 *   - uno per riga, con il codice intero;
 *   - «Progresso», come nella Griglia e nel report del corso, anche nel file.
 *
 * Crea corsi, gruppi e uno studente fermo da 40 giorni; alla fine li toglie.
 *
 * Esecuzione:  node tests/fermi_gruppi.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const NOME = 'Prova fermi gruppi';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.forEach((d) => console.log('         · ' + d));
    }
}

const php = (codice) => execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
    + ' $db = App\\Core\\Database::connection(); $nome = $argv[1];' + codice, '--', NOME], { cwd: path.join(__dirname, '..'), encoding: 'utf8' });

const togli = () => php(`
    $db->prepare("DELETE FROM courses WHERE title LIKE CONCAT(?, '%')")->execute([$nome]);
    $db->prepare("DELETE FROM \`groups\` WHERE description = ?")->execute([$nome]);
    $db->exec("DELETE FROM users WHERE email = 'fermi-gruppi@esempio.invalid'");
`);

const semina = () => php(`
    $admin = (int) $db->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $db->exec("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at)
               VALUES ('fermi-gruppi@esempio.invalid', 'x', 'Fermo', 'Neidue', 'studente', 1, NOW(), NOW())");
    $chi = (int) $db->lastInsertId();
    $corso = [];
    foreach (['uno', 'due'] as $k) {
        $corso[$k] = App\\Models\\CourseModel::create($nome . ' ' . $k, 'prova-fermi-' . $k . '-' . time(), null, true, $admin);
        $db->prepare('INSERT INTO enrollments (user_id, course_id, enrolled_at) VALUES (?, ?, NOW() - INTERVAL 40 DAY)')->execute([$chi, $corso[$k]]);
    }
    foreach ([['Zaffiro', 'FC-1-3', ['uno', 'due']], ['Zenzero', null, ['uno']], ['Zucca', null, []]] as [$g, $codice, $corsi]) {
        $id = App\\Models\\GroupModel::create($g, $nome, null, $codice);
        $db->prepare('INSERT INTO group_members (group_id, user_id) VALUES (?, ?)')->execute([$id, $chi]);
        foreach ($corsi as $k) {
            $db->prepare('INSERT INTO group_course_access (group_id, course_id) VALUES (?, ?)')->execute([$id, $corso[$k]]);
        }
    }
`);

(async () => {
    togli();
    const browser = await chromium.launch();
    try {
        semina();
        const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
        await page.goto(BASE + '/reports/fermi');
        const leggi = () => page.evaluate((nome) => {
            const o = {};
            document.querySelectorAll('.fermi tbody tr').forEach((t) => {
                const corso = t.querySelector('[data-label="Corso"]').innerText.trim();
                if (corso.startsWith(nome)) {
                    const c = t.querySelector('[data-label="Gruppo"]');
                    o[corso.slice(nome.length + 1)] = { testo: c.innerText.trim().split(/\s*\n\s*/).filter((v) => !/^gruppo$/i.test(v)),
                        alte: [...c.querySelectorAll('.cell-line')].map((r) => Math.round(r.offsetHeight / parseFloat(getComputedStyle(r).lineHeight))) };
                }
            });
            return o;
        }, NOME);
        let x = await leggi();
        check('per ogni corso solo i gruppi a cui e\' assegnato, uno per riga', JSON.stringify([x.uno?.testo, x.due?.testo]) === '[["Zaffiro · FC-1-3","Zenzero"],["Zaffiro · FC-1-3"]]', [JSON.stringify(x)]);
        check('il codice sta intero sulla riga del nome', JSON.stringify([x.uno?.alte, x.due?.alte]) === '[[1,1],[1]]', [JSON.stringify(x)]);
        const testa = await page.$$eval('.fermi thead th', (t) => t.map((e) => e.innerText.split('\n')[0].trim().toLowerCase()));
        check('la colonna si chiama «Progresso»', testa.some((t) => t.startsWith('progresso')) && !testa.some((t) => t.startsWith('avanzamento')), [testa.join(', ')]);
        const csv = await page.evaluate(async () => (await fetch(document.querySelector('a[href*="/csv"]').getAttribute('href'))).text());
        check('e anche nel file scaricato', csv.split('\n')[0].includes('Progresso %') && !csv.split('\n')[0].includes('Avanzamento'), [csv.split('\n')[0]]);
        await page.setViewportSize({ width: 375, height: 800 });
        x = await leggi();
        check('sul telefono lo stesso, senza uscire dallo schermo', x.uno?.testo.length === 2 && await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), [JSON.stringify(x)]);
    } finally {
        await browser.close();
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
