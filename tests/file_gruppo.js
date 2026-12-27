/**
 * Gruppo e codice identificativo nei file scaricati dallo staff (27/12,
 * Alessandro): due colonne vicine in tutti e nove, con gli stessi valori nel
 * CSV e nell'XLSX.
 *
 * Tre studenti: in un gruppo con il codice, in due gruppi di cui uno senza
 * codice, in nessuno. Un incontro del gruppo e uno di tutto il corso. In ogni
 * file le righe sono larghe quanto la loro intestazione: una colonna in piu'
 * nell'intestazione e non nelle righe sposterebbe tutto il resto.
 *
 * Crea i suoi dati e alla fine li toglie.
 *
 * Esecuzione:  node tests/file_gruppo.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const RADICE = path.join(__dirname, '..');
const TITOLO = 'Prova file gruppo';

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
    + ' $db = App\\Core\\Database::connection();' + codice, '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8', maxBuffer: 5e7 });

const togli = () => php(`
    $db->prepare("DELETE FROM live_sessions WHERE title LIKE CONCAT(?, '%')")->execute([$argv[1]]);
    $db->prepare("DELETE FROM courses WHERE title = ?")->execute([$argv[1]]);
    $db->prepare("DELETE FROM \`groups\` WHERE description = ?")->execute([$argv[1]]);
    $db->exec("DELETE FROM users WHERE email LIKE 'file-gruppo-%@esempio.invalid'");
`, TITOLO);

const semina = () => JSON.parse(php(`
    $titolo = $argv[1];
    $admin = (int) $db->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $corso = App\\Models\\CourseModel::create($titolo, 'prova-file-gruppo-' . time(), null, true, $admin);
    $m = App\\Models\\ModuleModel::create($corso, 'Primo');
    $lezione = App\\Models\\LessonModel::create($m, 'Lezione', '<p>Testo</p>', 'bunny', 'prova');
    $db->prepare("INSERT INTO lesson_materials (lesson_id, file_name, file_path) VALUES (?, 'scheda.pdf', 'prova/niente')")->execute([$lezione]);
    $mat = (int) $db->lastInsertId();
    $g = [];
    foreach (['a' => ['Giallo', 'Ente-2027'], 'b' => ['Rosso', null]] as $k => [$nome, $codice]) {
        $g[$k] = App\\Models\\GroupModel::create($nome, $titolo, null, $codice);
        App\\Models\\GroupModel::addCourse($g[$k], $corso);
    }
    $u = [];
    foreach (['Uno' => ['a'], 'Due' => ['a', 'b'], 'Zero' => []] as $chi => $dove) {
        $db->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active) VALUES (?, 'x', ?, 'File', 'studente', 1)")->execute(["file-gruppo-$chi@esempio.invalid", $chi]);
        $u[$chi] = (int) $db->lastInsertId();
        foreach ($dove as $k) { App\\Models\\GroupModel::addMember($g[$k], $u[$chi]); }
        App\\Models\\EnrollmentModel::enroll($u[$chi], $corso, true);
        $db->prepare('INSERT INTO material_downloads (material_id, user_id, first_at) VALUES (?, ?, NOW())')->execute([$mat, $u[$chi]]);
    }
    $db->prepare('UPDATE enrollments SET enrolled_at = NOW() - INTERVAL 40 DAY WHERE course_id = ?')->execute([$corso]);
    $live = [];
    foreach (['gruppo' => [$g['a'], null], 'corso' => [null, $m]] as $k => [$gruppo, $modulo]) {
        $db->prepare("INSERT INTO live_sessions (group_id, module_id, title, starts_at, ends_at, created_by, created_at) VALUES (?, ?, ?, NOW() - INTERVAL 50 HOUR, NOW() - INTERVAL 2 DAY, ?, NOW() - INTERVAL 5 DAY)")->execute([$gruppo, $modulo, $titolo . ' ' . $k, $admin]);
        $live[$k] = (int) $db->lastInsertId();
    }
    echo json_encode(['corso' => $corso, 'lezione' => $lezione, 'g' => $g, 'u' => $u, 'live' => $live]);
`, TITOLO));

function csv(testo) {
    return testo.replace(/^\uFEFF/, '').split(/\r?\n/).map((r) => [...r.matchAll(/(?:^|;)(?:"((?:[^"]|"")*)"|([^;]*))/g)].map((m) => (m[1] ?? m[2]).replace(/""/g, '"')));
}

const xlsx = (file) => JSON.parse(php(`
    $z = new ZipArchive(); $z->open($argv[1]); $x = simplexml_load_string($z->getFromName('xl/worksheets/sheet1.xml'));
    $out = [];
    foreach ($x->sheetData->row as $r) {
        $riga = [];
        foreach ($r->c as $c) {
            $col = 0; foreach (str_split(preg_replace('/\\d/', '', (string) $c['r'])) as $l) { $col = $col * 26 + ord($l) - 64; }
            $riga[$col - 1] = isset($c->is) ? (string) $c->is->t : (string) $c->v;
        }
        $out[] = $riga === [] ? [] : array_map(static fn ($i) => $riga[$i] ?? '', range(0, max(array_keys($riga))));
    }
    echo json_encode($out);
`, file));

const UNO = ['Giallo', 'Ente-2027'];
const DUE = ['Giallo; Rosso', 'Ente-2027; —'];
const ZERO = ['', ''];
const TRE = { 'Uno File': UNO, 'Due File': DUE, 'Zero File': ZERO };

(async () => {
    togli();
    const D = semina();
    const browser = await chromium.launch();
    const tmp = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'file-gruppo-')), 'f.xlsx');

    try {
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', process.env.LMS_PASS || 'Password1!');
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);

        // Nome, indirizzo, chi ci si aspetta con quali celle, intestazione del blocco (la prima, se manca).
        for (const [nome, url, attesi, blocco] of [
            ['Utenti', '/admin/users/', TRE],
            ['Studenti fermi', '/reports/fermi/', TRE],
            ['Report del corso', `/reports/courses/${D.corso}/`, TRE],
            ['Report del corso, materiali', `/reports/courses/${D.corso}/`, TRE, 'Studente;Materiale'],
            ['Griglia', `/reports/courses/${D.corso}/griglia/`, TRE],
            ['Fruizione del corso', `/reports/fruizione/${D.corso}/`, TRE],
            ['Fruizione della lezione', `/lessons/${D.lezione}/fruizione/`, TRE],
            ['Report del gruppo', `/reports/groups/${D.g.a}/`, { 'Uno File': UNO, 'Due File': UNO }],
            ['Incontro del gruppo', `/reports/live/${D.live.gruppo}/`, { 'Uno File': UNO, 'Due File': UNO }],
            ['Incontro di tutto il corso', `/reports/live/${D.live.corso}/`, TRE],
            ['Dettaglio studente, incontri', `/reports/students/${D.u.Uno}/`, { [TITOLO + ' gruppo']: UNO, [TITOLO + ' corso']: ZERO }, 'Incontro dal vivo;Quando'],
        ]) {
            for (const formato of ['csv', 'xlsx']) {
                const r = await page.context().request.get(BASE + url + formato);
                fs.writeFileSync(tmp, await r.body());
                const tutte = formato === 'csv' ? csv(await r.text()) : xlsx(tmp);
                const inizio = blocco ? tutte.findIndex((x) => x.join(';').startsWith(blocco)) : 0;
                const testa = tutte[inizio] || [];
                const i = testa.findIndex((h) => h === 'Gruppo' || h === 'Gruppi');
                const righe = [];
                for (const x of tutte.slice(inizio + 1)) {
                    if (x.length === 0 || x.every((c) => c === '')) break;
                    righe.push(x);
                }
                const trovati = Object.fromEntries(Object.keys(attesi).map((chi) => {
                    const x = righe.find((y) => y.slice(0, 2).includes(chi)) || [];
                    return [chi, [x[i] ?? '', x[i + 1] ?? '']];
                }));
                const larghe = formato === 'csv' ? righe.filter((x) => x.length !== testa.length).length : 0;
                check(`${nome}, ${formato}`, i > 0 && testa[i + 1] === 'Codice identificativo' && JSON.stringify(trovati) === JSON.stringify(attesi)
                    && larghe === 0 && Object.keys(attesi).every((chi) => righe.some((y) => y.slice(0, 2).includes(chi))), [testa.join(';'), trovati, `${larghe} righe di un'altra larghezza`]);
            }
        }
    } finally {
        await browser.close();
        fs.rmSync(path.dirname(tmp), { recursive: true, force: true });
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
