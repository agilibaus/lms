/**
 * Le date dei moduli di un gruppo che smettono di valere (01/01/2027,
 * Alessandro): tolto uno studente, tolto il corso o eliminato il gruppo, il
 * messaggio dice quali moduli si aprono, si chiudono o cambiano data. Aperto
 * e chiuso sono quelli della pagina dello studente, questionari obbligatori
 * compresi.
 *
 * Crea un corso con quattro moduli, un gruppo con le sue date, due studenti
 * che seguono il corso e uno che l'ha finito; alla fine toglie tutto.
 *
 * Esecuzione:  node tests/date_gruppo_perse.js   (server di sviluppo
 * acceso, semina dei permessi fatta: entra come admin@test.it)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[date-perse]';
const DOMINIO = '@date-perse.invalid';
const TUTTO = '1 modulo che era chiuso ora è aperto, 1 modulo che era aperto ora è chiuso, 1 modulo si apre in un’altra data.';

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

const uno = (sql, ...a) => php('$s = $pdo->prepare($argv[1]); $s->execute(array_slice($argv, 2)); echo (string) $s->fetchColumn();', sql, ...a).trim();
const nuovo = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2)); echo $pdo->lastInsertId();', sql, ...a).trim();

function togli() {
    nuovo('DELETE FROM `groups` WHERE name LIKE ?', MARCHIO + '%');
    nuovo('DELETE FROM courses WHERE title LIKE ?', MARCHIO + '%');
    nuovo('DELETE FROM users WHERE email LIKE ?', '%' + DOMINIO);
}

(async () => {
    togli();
    const corso = nuovo('INSERT INTO courses (title, slug, is_published, created_by) SELECT ?, \'date-perse\', 1, id FROM users WHERE email = \'admin@test.it\'', MARCHIO + ' corso');
    // Del corso: aperto, fra 30 giorni, fra 50, fra 60. Del gruppo: fra 20, aperto, fra 40, nessuna.
    const moduli = [['NULL', '+ INTERVAL 20 DAY'], ['NOW() + INTERVAL 30 DAY', '- INTERVAL 1 DAY'], ['NOW() + INTERVAL 50 DAY', '+ INTERVAL 40 DAY'], ['NOW() + INTERVAL 60 DAY', null]]
        .map(([delCorso, delGruppo], i) => ({ id: nuovo(`INSERT INTO modules (course_id, title, position, available_from) VALUES (?, ?, ?, ${delCorso})`, corso, 'Modulo ' + (i + 1), i), delGruppo }));
    const studente = (nome, finito) => {
        const id = nuovo("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at) VALUES (?, 'x', ?, 'Prova', 'studente', 1, NOW())", nome + DOMINIO, nome);
        nuovo('INSERT INTO enrollments (user_id, course_id, completed_at) VALUES (?, ?, ' + (finito ? 'NOW()' : 'NULL') + ')', id, corso);
        return id;
    };
    const anna = studente('anna', false);
    const bruno = studente('bruno', false);
    const carla = studente('carla', true);
    let gruppo = '';
    const monta = () => {
        nuovo('DELETE FROM `groups` WHERE name LIKE ?', MARCHIO + '%');
        gruppo = nuovo('INSERT INTO `groups` (name) VALUES (?)', MARCHIO + ' gruppo');
        nuovo('INSERT INTO group_course_access (group_id, course_id) VALUES (?, ?)', gruppo, corso);
        [anna, bruno, carla].forEach((u) => nuovo('INSERT INTO group_members (group_id, user_id) VALUES (?, ?)', gruppo, u));
        moduli.filter((m) => m.delGruppo).forEach((m) => nuovo(`INSERT INTO group_module_dates (group_id, module_id, available_from) VALUES (?, ?, NOW() ${m.delGruppo})`, gruppo, m.id));
    };
    const browser = await chromium.launch();

    try {
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await page.click('form.auth-form button[type="submit"]');
        await page.waitForLoadState('networkidle');

        const premi = async (pagina, azione) => {
            await page.goto(BASE + pagina);
            page.once('dialog', (d) => d.accept());
            await page.locator('form[action="' + azione + '"] button').first().evaluate((b) => b.click());
            await page.waitForLoadState('networkidle');
            return (await page.locator('.alert-success').first().textContent()).replace(/\s+/g, ' ').trim();
        };
        const scheda = () => '/admin/groups/' + gruppo;

        monta();
        let t = await premi(scheda() + '/edit', scheda() + '/members/' + anna + '/delete');
        check('tolto uno studente dalla scheda del gruppo: un modulo si apre, uno si chiude, uno cambia data',
            t.startsWith('Membro rimosso dal gruppo.') && t.endsWith('Le date di questo gruppo non valgono più per lo studente: ' + TUTTO), [t]);
        t = await premi(scheda() + '/edit', scheda() + '/members/' + carla + '/delete');
        check('chi ha gia\' finito il corso: il messaggio di sempre', t.startsWith('Membro rimosso dal gruppo.') && !t.includes('Le date di questo gruppo'), [t]);

        t = await premi('/admin/users/' + bruno + '/edit', '/admin/users/' + bruno + '/groups/' + gruppo + '/delete');
        check('tolto dalla scheda dello studente: lo stesso', t.startsWith('Utente rimosso dal gruppo.') && t.endsWith('per lo studente: ' + TUTTO), [t]);

        monta();
        t = await premi(scheda() + '/edit', scheda() + '/courses/' + corso + '/delete');
        check('tolto il corso dal gruppo: ogni modulo si conta una volta, anche con due studenti',
            t.startsWith('Corso rimosso dal gruppo.') && t.endsWith('per i suoi studenti: ' + TUTTO), [t]);

        monta();
        t = await premi(scheda() + '/edit', scheda() + '/delete');
        check('eliminato il gruppo', t.startsWith('Gruppo eliminato.') && t.endsWith('per i suoi studenti: ' + TUTTO), [t]);

        monta();
        const altro = nuovo('INSERT INTO `groups` (name) VALUES (?)', MARCHIO + ' altro');
        nuovo('INSERT INTO group_course_access (group_id, course_id) VALUES (?, ?)', altro, corso);
        nuovo('INSERT INTO group_members (group_id, user_id) VALUES (?, ?)', altro, anna);
        nuovo('INSERT INTO group_module_dates (group_id, module_id, available_from) SELECT ?, module_id, available_from FROM group_module_dates WHERE group_id = ?', altro, gruppo);
        t = await premi(scheda() + '/edit', scheda() + '/members/' + anna + '/delete');
        check('se e\' anche in un altro gruppo con le stesse date non cambia niente, e non si dice niente', !t.includes('Le date di questo gruppo'), [t]);

        // Il questionario obbligatorio del primo modulo, non superato, chiude
        // quelli dopo: prima lo stesso caso diceva «aperto» guardando la data.
        monta();
        nuovo('UPDATE modules SET available_from = NULL, quiz_required = 1 WHERE id = ?', moduli[0].id);
        const quiz = nuovo("INSERT INTO quizzes (module_id, title) VALUES (?, 'Questionario')", moduli[0].id);
        nuovo("INSERT INTO quiz_questions (quiz_id, question_text, question_type) VALUES (?, 'Domanda', 'open')", quiz);
        nuovo('DELETE FROM group_module_dates WHERE group_id = ?', gruppo);
        nuovo('UPDATE modules SET available_from = NULL WHERE course_id = ?', corso);
        nuovo('INSERT INTO group_module_dates (group_id, module_id, available_from) VALUES (?, ?, NOW() + INTERVAL 20 DAY)', gruppo, moduli[1].id);
        t = await premi(scheda() + '/edit', scheda() + '/members/' + anna + '/delete');
        check('la data non lo chiude piu\', ma il questionario obbligatorio si\': non si dice «aperto»', !t.includes('Le date di questo gruppo'), [t]);

        // Bruno l'ha superato: per lui si apre davvero.
        nuovo('INSERT INTO quiz_attempts (user_id, quiz_id, score_pct, passed) VALUES (?, ?, 100, 1)', bruno, quiz);
        t = await premi(scheda() + '/edit', scheda() + '/members/' + bruno + '/delete');
        check('chi l\'ha superato: il modulo e\' aperto', t.endsWith('per lo studente: 1 modulo che era chiuso ora è aperto.'), [t]);

        // Il modulo con il questionario ha la data del gruppo: chiudeva anche
        // i tre dopo, che una data non ce l'hanno.
        monta();
        nuovo('DELETE FROM group_module_dates WHERE group_id = ?', gruppo);
        nuovo('INSERT INTO group_module_dates (group_id, module_id, available_from) VALUES (?, ?, NOW() + INTERVAL 20 DAY)', gruppo, moduli[0].id);
        t = await premi(scheda() + '/edit', scheda() + '/members/' + bruno + '/delete');
        check('si contano anche i moduli che dipendevano da quello', t.endsWith('per lo studente: 4 moduli che erano chiusi ora sono aperti.'), [t]);
        const studentePage = uno('SELECT COUNT(*) FROM modules WHERE course_id = ?', corso);
        const ancora = php('echo count(App\\Core\\CourseAccess::locksDi((int) $argv[1], (int) $argv[2]));', bruno, corso).trim();
        check('e per lui sono davvero tutti aperti', studentePage === '4' && ancora === '0', [ancora]);

        monta();
        nuovo('DELETE FROM group_module_dates WHERE group_id = ?', gruppo);
        t = await premi(scheda() + '/edit', scheda() + '/members/' + anna + '/delete');
        check('un gruppo senza date sue: il messaggio di sempre', t.startsWith('Membro rimosso dal gruppo.') && !t.includes('Le date di questo gruppo'), [t]);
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
