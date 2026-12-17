/**
 * Come si vede lo studente nella pagina del gruppo, e la sagoma al posto
 * delle iniziali (17/12, Alessandro).
 *   - Nel cerchio, fra chi ha detto «Ci sarò» e nel giro del cerchio lo
 *     studente si vede come lo vedono gli altri, con «(tu)»: con «Solo il
 *     nome» «Studente (tu)», con «Solo le iniziali» «S. P. (tu)». La riga
 *     «Gli altri ti vedono come…» non c'e' piu'.
 *   - Senza foto, al posto delle lettere una sagoma: nel cerchio, nei volti
 *     di «Ci sarò», nel giro e nel menu. Il nome resta scritto una volta.
 *   - Nel menu lo studente si vede per intero; il tutor del gruppo vede
 *     tutti per intero, e nessun «(tu)».
 *
 * Usa il gruppo «cerchio» della semina dei permessi (semina_permessi.php).
 * Toglie per la prova la foto dello studente, aggiunge un incontro e una
 * risposta, e alla fine rimette tutto com'era.
 *
 * Esecuzione:  node tests/nome_nel_gruppo.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[nome-nel-gruppo]';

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

const prima = JSON.parse(php(`
    $g = $pdo->query("SELECT id, tutor_id FROM \`groups\` WHERE name = '[prova-permessi] cerchio'")->fetch(PDO::FETCH_ASSOC);
    $s = $pdo->query("SELECT id, avatar_path, name_display FROM users WHERE email = 'stud@test.it'")->fetch(PDO::FETCH_ASSOC);
    $t = $g ? $pdo->query('SELECT email FROM users WHERE id = ' . (int) $g['tutor_id'])->fetchColumn() : null;
    $q = $g ? $pdo->query('SELECT MAX(id) FROM group_questions WHERE group_id = ' . (int) $g['id'])->fetchColumn() : null;
    echo json_encode(['gruppo' => $g ? (int) $g['id'] : null, 'tutor' => $t, 'domanda' => $q ? (int) $q : null] + $s);
`));

if (!prima.gruppo || !prima.domanda) {
    console.error('Manca il gruppo «cerchio» della semina dei permessi: esegui prima node tests/permessi.js.');
    process.exit(1);
}

function semina() {
    php(`$pdo->prepare('UPDATE users SET avatar_path = NULL WHERE id = ?')->execute([(int) $argv[1]]);
        $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
        $pdo->prepare('INSERT INTO live_sessions (group_id, title, starts_at, ends_at, created_by) VALUES (?, ?, NOW() + INTERVAL 2 DAY, NOW() + INTERVAL 2 DAY + INTERVAL 1 HOUR, ?)')
            ->execute([(int) $argv[2], $argv[3], $admin]);
        $pdo->prepare('INSERT INTO live_session_rsvps (session_id, user_id) VALUES (?, ?)')->execute([(int) $pdo->lastInsertId(), (int) $argv[1]]);
        $pdo->prepare('INSERT INTO group_answers (question_id, user_id, answer) VALUES (?, ?, ?)')->execute([(int) $argv[4], (int) $argv[1], $argv[3]]);`,
    prima.id, prima.gruppo, MARCHIO, prima.domanda);
}

function rimetti() {
    php(`$pdo->prepare('DELETE FROM live_sessions WHERE title = ?')->execute([$argv[1]]);
        $pdo->prepare('DELETE FROM group_answers WHERE answer = ?')->execute([$argv[1]]);
        $pdo->prepare('UPDATE users SET avatar_path = ?, name_display = ? WHERE id = ?')->execute([$argv[2] === '' ? null : $argv[2], $argv[3] === '' ? null : $argv[3], (int) $argv[4]]);`,
    MARCHIO, prima.avatar_path || '', prima.name_display || '', prima.id);
}

async function entra(browser, email) {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type=submit]')]);
    return page;
}

/** I tre punti della pagina del gruppo, e il menu. */
const leggi = (page, marchio) => page.evaluate((marchio) => {
    const sagoma = (e) => !!e && !!e.querySelector('svg.sagoma') && e.textContent.trim() === '';
    const nomi = [...document.querySelectorAll('.gruppo-cerchio .persona-nome')].map((n) => n.childNodes[0].textContent.trim());
    const mio = [...document.querySelectorAll('.gruppo-cerchio .persona')].find((p) => p.querySelector('.persona-nome').childNodes[0].textContent.trim().endsWith('(tu)'));
    const risposta = [...document.querySelectorAll('.giro-risposta')].find((r) => r.textContent.includes(marchio));
    return {
        nomi,
        riga: /ti vedono come/.test(document.querySelector('.gruppo-persone')?.textContent || ''),
        sagomaCerchio: mio ? sagoma(mio.querySelector('.persona-foto')) : null,
        lettereNelCerchio: [...document.querySelectorAll('.gruppo-cerchio .avatar-placeholder')].some((e) => e.textContent.trim() !== ''),
        volti: [...document.querySelectorAll('.gruppo-volti .gruppo-volto')].map((v) => v.tagName === 'IMG' ? 'foto' : (sagoma(v) ? 'sagoma' : v.textContent.trim())),
        ciSaranno: document.querySelector('.gruppo-incontro-chi .sr-only')?.textContent || '',
        giroNome: risposta?.querySelector('.giro-risposta-testa strong')?.textContent.trim() ?? null,
        giroSagoma: risposta ? sagoma(risposta.querySelector('.avatar-placeholder')) : null,
        menuNome: document.querySelector('.user-name')?.textContent.trim() ?? null,
        menuSagoma: sagoma(document.querySelector('.sidebar .avatar-placeholder, .avatar-sm.avatar-placeholder')),
    };
}, marchio);

(async () => {
    semina();
    const browser = await chromium.launch();
    const pagina = BASE + '/gruppi/' + prima.gruppo;

    try {
        const stud = await entra(browser, 'stud@test.it');
        for (const [scelta, nome] of [['full', 'Studente Prova'], ['first', 'Studente'], ['initials', 'S. P.']]) {
            console.log('\nStudente, con «' + scelta + '»');
            php('$pdo->prepare("UPDATE users SET name_display = ? WHERE id = ?")->execute([$argv[1], (int) $argv[2]]);', scelta, prima.id);
            await stud.goto(pagina);
            const l = await leggi(stud, MARCHIO);
            const tu = nome + ' (tu)';
            check('nel cerchio si vede come lo vedono gli altri, con «(tu)», una volta sola, e senza la riga di prima',
                l.nomi.filter((n) => n.endsWith('(tu)')).length === 1 && l.nomi.includes(tu) && !l.riga, [JSON.stringify(l.nomi), String(l.riga)]);
            check('fra chi ha detto «Ci sarò», per il lettore di schermo: ' + tu, l.ciSaranno.includes(tu), [l.ciSaranno]);
            check('nel giro del cerchio: ' + tu, l.giroNome === tu, [String(l.giroNome)]);
            check('senza foto, la sagoma: nel cerchio, nei volti di «Ci sarò», nel giro e nel menu; nessuna lettera',
                l.sagomaCerchio && !l.lettereNelCerchio && l.volti.length > 0 && l.volti.every((v) => v === 'sagoma' || v === 'foto')
                    && l.volti.includes('sagoma') && l.giroSagoma && l.menuSagoma,
                [JSON.stringify({ cerchio: l.sagomaCerchio, lettere: l.lettereNelCerchio, volti: l.volti, giro: l.giroSagoma, menu: l.menuSagoma })]);
            check('nel menu si vede per intero', l.menuNome === 'Studente Prova', [String(l.menuNome)]);
        }
        await stud.context().close();

        console.log('\nIl tutor del gruppo, con lo studente su «Solo il nome»');
        php('$pdo->prepare("UPDATE users SET name_display = ? WHERE id = ?")->execute([$argv[1], (int) $argv[2]]);', 'first', prima.id);
        const tutor = await entra(browser, prima.tutor);
        await tutor.goto(pagina);
        const t = await leggi(tutor, MARCHIO);
        check('vede lo studente per intero, e nessun «(tu)»',
            t.nomi.includes('Studente Prova') && !t.nomi.some((n) => n.endsWith('(tu)')) && t.giroNome === 'Studente Prova',
            [JSON.stringify(t.nomi), String(t.giroNome)]);
        await tutor.context().close();
    } finally {
        await browser.close();
        rimetti();
    }

    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); rimetti(); process.exit(1); });
