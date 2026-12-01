/**
 * Frasi riviste il 01/12 (Alessandro), dopo la lettura delle pagine del
 * tutor:
 *
 *   1. Sessioni live senza Google: al tutor «Lo configura l’Amministratore.»
 *      (le Impostazioni sono dell'admin, che legge «Si configura in
 *      Impostazioni › Google Meet.»).
 *   2. Modifica corso › Iscritti: al tutor, che non iscrive, niente «Tutti
 *      gli studenti registrati sono già iscritti.».
 *   3. Certificati: a tutor e assistente «I certificati degli studenti che
 *      segui.»; all'admin «Tutti i certificati emessi.».
 *   4. Modifica corso › Benvenuto: al tutor «Quello che dici nell'audio.»;
 *      all'admin «Quello che il tutor dice nell'audio.».
 *   5. Esito di un tentativo: «su 1 tentativo».
 *
 * Esecuzione:  node tests/frasi_tutor.js   (server di sviluppo acceso, con la
 * semina di permessi.js)
 */
'use strict';

const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
}

const php = (codice, ...argomenti) => execFileSync('php', ['-r',
    'require "vendor/autoload.php"; require "config/config.php"; $db = App\\Core\\Database::connection();' + codice,
    '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' }).trim();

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

    return page.evaluate(() => document.querySelector('.main-content').innerText.replace(/\s+/g, ' ').trim());
}

(async () => {
    // Un corso di un gruppo di tutor1, con il riquadro del benvenuto.
    const corso = php('echo $db->query("SELECT gca.course_id FROM group_course_access gca JOIN `groups` g ON g.id = gca.group_id JOIN users u ON u.id = g.tutor_id WHERE u.email = \'tutor1@test.it\' ORDER BY gca.course_id LIMIT 1")->fetchColumn();');
    // Un tentativo non superato, unico di quello studente su quel questionario.
    const tentativo = php('echo $db->query("SELECT MIN(a.id) FROM quiz_attempts a WHERE a.passed = 0 AND (SELECT COUNT(*) FROM quiz_attempts b WHERE b.user_id = a.user_id AND b.quiz_id = a.quiz_id) = 1 AND NOT EXISTS (SELECT 1 FROM quiz_attempts c WHERE c.user_id = a.user_id AND c.quiz_id = a.quiz_id AND c.passed = 1)")->fetchColumn();');
    const browser = await chromium.launch();
    try {
        const tutor = await entra(browser, 'tutor1@test.it');
        const admin = await entra(browser, 'admin@test.it');
        const assistente = await entra(browser, 'assist@test.it');

        console.log('\n--- 1. Sessioni live senza Google');
        const liveT = await testo(tutor.page, '/live');
        check('tutor: «Lo configura l’Amministratore.»', liveT.includes('il link Meet va inserito a mano. Lo configura l’Amministratore.') && !liveT.includes('Impostazioni'), [liveT.slice(0, 250)]);
        check('admin: «Si configura in Impostazioni › Google Meet.»', (await testo(admin.page, '/live')).includes('il link Meet va inserito a mano. Si configura in Impostazioni › Google Meet.'));

        console.log('\n--- 2 e 4. Modifica corso');
        if (corso === '') {
            check('un corso di un gruppo di tutor1 (la semina di permessi.js)', false);
        } else {
            const corsoT = await testo(tutor.page, `/admin/courses/${corso}/edit`);
            check('tutor: niente «Tutti gli studenti registrati sono già iscritti.»', !corsoT.includes('Tutti gli studenti registrati'));
            check('tutor: «Quello che dici nell’audio.»', corsoT.includes("Quello che dici nell'audio. Obbligatorio"), [corsoT.slice(corsoT.indexOf('Testo del benvenuto'), corsoT.indexOf('Testo del benvenuto') + 120)]);
            check('admin: «Quello che il tutor dice nell’audio.»', (await testo(admin.page, `/admin/courses/${corso}/edit`)).includes("Quello che il tutor dice nell'audio. Obbligatorio"));
        }

        console.log('\n--- 3. Certificati');
        const COMUNE = ' L\'emissione è automatica quando lo studente completa lezioni e questionari del corso.';
        for (const [chi, ruolo, atteso] of [[tutor, 'tutor', 'I certificati degli studenti che segui.'], [assistente, 'assistente', 'I certificati degli studenti che segui.'], [admin, 'admin', 'Tutti i certificati emessi.']]) {
            await chi.page.goto(BASE + '/certificates');
            const s = await chi.page.evaluate(() => (document.querySelector('.page-subtitle')?.textContent || '').replace(/\s+/g, ' ').trim());
            check(`${ruolo}: «${atteso}…»`, s === atteso + COMUNE, [s]);
        }

        console.log('\n--- 5. Esito di un tentativo');
        if (tentativo === '') {
            check('un tentativo non superato, unico per quello studente', false);
        } else {
            const esito = await testo(admin.page, '/attempts/' + tentativo);
            check('«su 1 tentativo»', /su 1 tentativo\. I tentativi sono illimitati\./.test(esito), [(esito.match(/Miglior risultato finora[^.]*\./) || [''])[0]]);
        }
        for (const c of [tutor, admin, assistente]) await c.ctx.close();
    } finally {
        await browser.close();
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
