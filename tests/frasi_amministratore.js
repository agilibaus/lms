/**
 * Le frasi delle pagine dell'amministratore riviste il 01/12 (Alessandro):
 *
 *   1. Profilo › Presentazione: la legge solo chi sta nella pagina del
 *      gruppo, membri e tutor. Admin, assistente e supervisore non hanno
 *      il campo (e salvando il profilo non perdono quella che c'era); il
 *      tutor ha «Due righe su di te. Facoltativa: se la scrivi, gli studenti
 *      dei tuoi gruppi la leggono nella pagina del gruppo.»
 *   2. Sessioni live senza Google: «Si configura in Impostazioni › Google
 *      Meet.» invece del manuale.
 *   3. Pagina del gruppo: «Nascosta: la vede solo chi l'ha scritta e chi
 *      modera.»
 *   4. Lezione, H5P: «si carica con «Crea lezione»» / «con «Salva»».
 *   5. Ruoli: «che decidi tu», «le decidi tu».
 *   6. Video di benvenuto: «Gli stessi delle lezioni, tranne il video
 *      caricato sul server.»
 *   7. Aspetto: tolte tre frasi che spiegavano il perché delle scelte.
 *
 * Esecuzione:  node tests/frasi_amministratore.js   (server di sviluppo acceso)
 */
'use strict';

const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const SUP = 'frasi-amministratore-sup@esempio.invalid';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
}

const php = (codice, ...argomenti) => execFileSync('php', ['-r',
    'require "vendor/autoload.php"; require "config/config.php"; $db = App\\Core\\Database::connection();' + codice,
    '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' });

const pulito = (t) => (t || '').replace(/\s+/g, ' ').trim();

async function entra(browser, email) {
    const ctx = await browser.newContext();
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);

    return { ctx, page };
}

async function testo(page, url) {
    await page.goto(BASE + url);

    return pulito(await page.evaluate(() => document.querySelector('.main-content').innerText));
}

(async () => {
    php('$db->prepare("DELETE FROM users WHERE email = ?")->execute([$argv[1]]);'
        + '$db->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at) VALUES (?, ?, \'Prova\', \'Supervisore\', \'supervisore\', 1, NOW(), NOW())")->execute([$argv[1], password_hash($argv[2], PASSWORD_DEFAULT)]);',
    SUP, PASSWORD);
    const browser = await chromium.launch();
    try {
        console.log('\n--- 1. Profilo › Presentazione');
        const TUTOR = 'Due righe su di te. Facoltativa: se la scrivi, gli studenti dei tuoi gruppi la leggono nella pagina del gruppo.';
        const STUDENTE = 'Due righe su di te: da dove arrivi, perché segui questi corsi. Facoltativa: se la scrivi, i compagni dei tuoi gruppi la leggono nella pagina del gruppo.';
        for (const [email, ruolo, atteso] of [['admin@test.it', 'admin', null], ['assist@test.it', 'assistente', null], [SUP, 'supervisore', null],
            ['tutor1@test.it', 'tutor', TUTOR], ['stud@test.it', 'studente', STUDENTE]]) {
            const { ctx, page } = await entra(browser, email);
            await page.goto(BASE + '/profilo');
            const r = await page.evaluate(() => ({ campo: !!document.querySelector('#bio'), aiuto: document.querySelector('#bio-aiuto')?.textContent || null }));
            if (atteso === null) {
                check(`${ruolo}: nessun campo Presentazione`, !r.campo && r.aiuto === null, [JSON.stringify(r)]);
            } else {
                check(`${ruolo}: il campo, con «${atteso}»`, r.campo && pulito(r.aiuto) === atteso, [JSON.stringify(r)]);
            }
            await ctx.close();
        }
        // Chi non ha il campo, salvando il profilo, tiene la presentazione che aveva.
        php('$db->prepare("UPDATE users SET bio = ? WHERE email = ?")->execute(["Presentazione di prova.", "admin@test.it"]);');
        {
            const { ctx, page } = await entra(browser, 'admin@test.it');
            await page.goto(BASE + '/profilo');
            await Promise.all([page.waitForNavigation(), page.click('form[action="/profilo"] button[type=submit]')]);
            const bio = php('echo $db->query("SELECT bio FROM users WHERE email = \'admin@test.it\'")->fetchColumn();');
            check('admin: salvando il profilo la presentazione di prima resta', bio === 'Presentazione di prova.', [bio]);
            await ctx.close();
        }
        php('$db->prepare("UPDATE users SET bio = NULL WHERE email = ?")->execute(["admin@test.it"]);');

        const { ctx, page } = await entra(browser, 'admin@test.it');

        console.log('\n--- 2. Sessioni live senza Google');
        const live = await testo(page, '/live');
        check('il link Meet a mano: «Si configura in Impostazioni › Google Meet.»',
            live.includes('il link Meet va inserito a mano. Si configura in Impostazioni › Google Meet.') && !live.includes('manuale'), [live.slice(0, 300)]);

        console.log('\n--- 3. Pagina del gruppo');
        const gruppo = php('echo $db->query("SELECT q.group_id FROM group_answers a JOIN group_questions q ON q.id = a.question_id WHERE a.hidden_at IS NOT NULL LIMIT 1")->fetchColumn();').trim();
        if (gruppo === '') {
            check('una risposta nascosta da guardare (la semina di permessi.js)', false, ['nessuna risposta nascosta nel database']);
        } else {
            const g = await testo(page, '/gruppi/' + gruppo);
            check('«Nascosta: la vede solo chi l’ha scritta e chi modera.»', g.includes('Nascosta: la vede solo chi l’ha scritta e chi modera.'), [g.slice(0, 200)]);
        }

        console.log('\n--- 4. Lezione, H5P');
        const lezione = php('echo $db->query("SELECT id FROM lessons ORDER BY id LIMIT 1")->fetchColumn();').trim();
        const modulo = php('echo $db->query("SELECT module_id FROM lessons ORDER BY id LIMIT 1")->fetchColumn();').trim();
        check('nuova lezione: «si carica con «Crea lezione»»', (await testo(page, `/modules/${modulo}/lessons/create`)).includes("anche più d'uno: si carica con «Crea lezione»."));
        check('modifica lezione: «si carica con «Salva»»', (await testo(page, `/lessons/${lezione}/edit`)).includes("anche più d'uno: si carica con «Salva»."));

        console.log('\n--- 5. Ruoli');
        check('Impostazioni: «e i cinque interruttori che decidi tu.»', (await testo(page, '/admin/settings')).includes('Che cosa fa ogni ruolo, e i cinque interruttori che decidi tu.'));
        check('Ruoli: «Le opzioni con la casella le decidi tu»', (await testo(page, '/admin/permissions')).includes('Le opzioni con la casella le decidi tu e valgono in tutte le pagine.'));

        console.log('\n--- 6. Video di benvenuto');
        const benvenuto = await testo(page, '/admin/settings/benvenuto');
        check('«Gli stessi delle lezioni, tranne il video caricato sul server.»',
            benvenuto.includes('Gli stessi delle lezioni, tranne il video caricato sul server.') && !benvenuto.includes('identificativo di una lezione'));

        console.log('\n--- 7. Aspetto');
        const aspetto = await testo(page, '/admin/settings/aspetto');
        check('tolte le tre frasi sul perché',
            !/assemblata|tre clic|elemento grafico/.test(aspetto), [(aspetto.match(/.{40}(assemblata|tre clic|elemento grafico).{40}/) || [''])[0]]);
        check('restano le frasi su cosa fa ogni impostazione',
            aspetto.includes('Due valori per ogni livello: il primo veste campi e pulsanti, il secondo i riquadri.')
            && aspetto.includes('Accesso, registrazione, recupero password, nuova password e cambio password obbligato.')
            && aspetto.includes('Riguarda solo queste due righe, non il resto della piattaforma.'));
        await ctx.close();
    } finally {
        await browser.close();
        php('$db->prepare("DELETE FROM users WHERE email = ?")->execute([$argv[1]]);', SUP);
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
