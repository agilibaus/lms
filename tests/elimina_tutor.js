/**
 * Eliminare un tutor (01/01/2027, testi di Alessandro): la conferma dice che
 * cosa succede davvero, il messaggio ricorda i gruppi senza tutor, e l'audio
 * del benvenuto va via dal server. L'audio va via anche eliminando il corso.
 *
 * Crea due corsi, tre tutor, due assistenti e uno studente; alla fine toglie
 * tutto.
 *
 * Esecuzione:  node tests/elimina_tutor.js   (server di sviluppo acceso,
 * semina dei permessi fatta: entra come admin@test.it)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[elimina-tutor]';
const DOMINIO = '@elimina-tutor.invalid';
const PERCORSO = 'iscrizioni, progressi, tentativi dei questionari e attestati';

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
const file = (percorso) => php('$f = App\\Core\\Upload::absolutePath($argv[1]); @mkdir(dirname($f), 0775, true); file_put_contents($f, "x");', percorso);
const sulDisco = (percorso) => php('echo is_file(App\\Core\\Upload::absolutePath($argv[1])) ? "si" : "no";', percorso) === 'si';
const creati = [];

function togli() {
    nuovo('DELETE FROM courses WHERE title LIKE ?', MARCHIO + '%');
    nuovo('DELETE FROM `groups` WHERE name LIKE ?', MARCHIO + '%');
    nuovo('DELETE FROM users WHERE email LIKE ?', '%' + DOMINIO);
    creati.forEach((p) => php('$f = App\\Core\\Upload::absolutePath($argv[1]); @unlink($f); @rmdir(dirname($f));', p));
}

(async () => {
    togli();
    const corso = (n) => nuovo("INSERT INTO courses (title, slug, is_published, created_by) SELECT ?, ?, 1, id FROM users WHERE email = 'admin@test.it'", MARCHIO + ' ' + n, 'elimina-tutor-' + n);
    const utente = (nome, ruolo) => nuovo("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at) VALUES (?, 'x', ?, 'Prova', ?, 1, NOW())", nome.toLowerCase() + DOMINIO, nome, ruolo);
    const [uno, due] = [corso('uno'), corso('due')];
    const [carla, dora, elsa] = ['Carla', 'Dora', 'Elsa'].map((n) => utente(n, 'tutor'));
    const [marco, nina] = ['Marco', 'Nina'].map((n) => utente(n, 'assistente'));
    const sara = utente('Sara', 'studente');
    [['Giallo', 'FC-1'], ['Verde', null]].forEach(([n, c]) => nuovo("INSERT INTO `groups` (name, code, tutor_id) VALUES (?, NULLIF(?, ''), ?)", MARCHIO + ' ' + n, c || '', carla));
    // Marco affianca solo Carla; Nina affianca Carla e Dora.
    [[marco, carla], [nina, carla], [nina, dora]].forEach((c) => nuovo('INSERT INTO assistant_tutors (assistant_id, tutor_id) VALUES (?, ?)', ...c));
    nuovo("INSERT INTO course_questions (course_id, student_id, tutor_id, question) VALUES (?, ?, ?, 'Domanda')", uno, sara, carla);
    nuovo("INSERT INTO course_questions (course_id, student_id, tutor_id, question, status) VALUES (?, ?, ?, 'Domanda', 'published')", uno, sara, carla);
    const benvenuto = (c, t, nome) => {
        const p = 'welcomes/' + c + '/' + nome + '.mp3';
        file(p);
        creati.push(p);
        nuovo("INSERT INTO course_tutor_welcomes (course_id, tutor_id, audio_path, transcript) VALUES (?, ?, ?, 'Ciao')", c, t, p);
        return p;
    };
    const audioCarla = benvenuto(uno, carla, 'carla');
    const audioDora = benvenuto(due, dora, 'dora');
    const browser = await chromium.launch();

    try {
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await page.click('form.auth-form button[type="submit"]');
        await page.waitForLoadState('networkidle');

        const conferma = async (...ids) => {
            await page.goto(BASE + '/admin/users/selezione?azione=elimina&' + ids.map((i) => 'ids[]=' + i).join('&'));
            return page.evaluate(() => ({
                righe: [...document.querySelectorAll('.card .elenco-da-eliminare')][0]
                    ? [...document.querySelectorAll('.card')[0].querySelectorAll('li')].map((li) => [...li.querySelectorAll('.cell-sub')].slice(1).map((s) => s.textContent.trim())) : [],
                nota: document.querySelector('.card .form-hint').textContent.replace(/\s+/g, ' ').trim(),
            }));
        };

        let c = await conferma(carla);
        check('la conferma dice le conseguenze, con i testi approvati', JSON.stringify(c.righe) === JSON.stringify([[
            '2 gruppi restano senza tutor: ' + MARCHIO + ' Giallo · FC-1, ' + MARCHIO + ' Verde.',
            '1 domanda senza risposta passa all’Amministratore.',
            'Marco Prova, assistente, non affianca più nessun tutor.',
            'Viene eliminato il suo benvenuto in 1 corso.',
        ]]), [JSON.stringify(c.righe)]);
        check('e non parla di iscrizioni e attestati, che non ha', c.nota === 'Per conservare l’account, disattivalo da «Modifica».', [c.nota]);

        c = await conferma(elsa);
        check('un tutor senza niente: nessuna riga', JSON.stringify(c.righe) === '[[]]', [JSON.stringify(c.righe)]);
        c = await conferma(sara);
        check('uno studente: la frase di sempre', JSON.stringify(c.righe) === '[[]]' && c.nota.includes(PERCORSO), [c.nota]);
        c = await conferma(carla, dora);
        check('due tutor insieme: conta anche l\'assistente che li affianca tutti e due', c.righe.length === 2 && c.righe[0].includes('Marco Prova, Nina Prova, assistenti, non affiancano più nessun tutor.')
            && c.righe[1].includes('Nina Prova, assistente, non affianca più nessun tutor.'), [JSON.stringify(c.righe)]);
        nuovo('INSERT INTO enrollments (user_id, course_id) VALUES (?, ?)', elsa, due);
        c = await conferma(elsa);
        check('un tutor che e\' stato studente: la conferma dice che perde anche le iscrizioni', c.nota.includes(PERCORSO), [c.nota]);

        await conferma(carla);
        await Promise.all([page.waitForURL(BASE + '/admin/users'), page.click('form[action="/admin/users/elimina"] button[type="submit"]')]);
        let t = (await page.textContent('.alert-success')).replace(/\s+/g, ' ').trim();
        check('il messaggio ricorda i gruppi senza tutor', t === 'Utente eliminato: Carla Prova. 2 gruppi sono ora senza tutor: assegnane uno nuovo in Gruppi.', [t]);
        check('l\'audio del suo benvenuto non e\' piu\' sul server, quello degli altri si\'', !sulDisco(audioCarla) && sulDisco(audioDora));

        await conferma(elsa);
        await Promise.all([page.waitForURL(BASE + '/admin/users'), page.click('form[action="/admin/users/elimina"] button[type="submit"]')]);
        t = (await page.textContent('.alert-success')).replace(/\s+/g, ' ').trim();
        check('senza gruppi: il messaggio di sempre', t === 'Utente eliminato: Elsa Prova.', [t]);

        await page.goto(BASE + '/admin/courses');
        page.once('dialog', (d) => d.accept());
        await page.locator('form[action="/admin/courses/' + due + '/delete"] button').first().evaluate((b) => b.click());
        await page.waitForLoadState('networkidle');
        check('eliminato un corso, va via l\'audio dei suoi benvenuti', php('$s = $pdo->prepare("SELECT COUNT(*) FROM courses WHERE id = ?"); $s->execute([$argv[1]]); echo $s->fetchColumn();', due) === '0' && !sulDisco(audioDora));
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
