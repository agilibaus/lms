/**
 * Gli indirizzi che arrivano da un modulo (27/12, scansione con Semgrep).
 *
 * - Attestati: dopo l'emissione si torna solo all'elenco o al report di un
 *   corso. «/\sito» cominciava con una barra sola e portava fuori.
 * - Link Meet scritto a mano: solo https.
 *
 * Crea un gruppo vuoto e alla fine toglie tutto.
 *
 * Esecuzione:  node tests/indirizzi_sicuri.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const TITOLO = 'Prova indirizzi sicuri';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettaglio = '') {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta + (condizione ? '' : '\n         · ' + dettaglio));
}

const php = (codice, ...argomenti) => execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
    + ' $db = App\\Core\\Database::connection();' + codice, '--', ...argomenti.map(String)], { cwd: path.join(__dirname, '..'), encoding: 'utf8' });

const togli = () => php(`
    $db->prepare('DELETE FROM live_sessions WHERE title = ?')->execute([$argv[1]]);
    $db->prepare('DELETE FROM \`groups\` WHERE name = ?')->execute([$argv[1]]);
`, TITOLO);
const quanti = () => Number(php('$s = $db->prepare("SELECT COUNT(*) FROM live_sessions WHERE title = ?"); $s->execute([$argv[1]]); echo $s->fetchColumn();', TITOLO));

(async () => {
    togli();
    const gruppo = php('echo App\\Models\\GroupModel::create($argv[1], null, null, null);', TITOLO);
    const campo = php('echo App\\Core\\Csrf::FIELD;');
    const browser = await chromium.launch();

    try {
        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', process.env.LMS_PASS || 'Password1!');
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
        await page.goto(BASE + '/live/create');
        const token = await page.locator(`input[name="${campo}"]`).first().inputValue();
        const posta = async (url, form) => (await page.context().request.post(BASE + url, { form: { [campo]: token, ...form }, maxRedirects: 0 })).headers().location;

        console.log('Attestati: dove si torna');
        for (const [chiesto, atteso] of [
            ['/certificates', '/certificates'],
            ['/reports/courses/5', '/reports/courses/5'],
            ['/reports/courses/5?gruppo=codice-12', '/reports/courses/5?gruppo=codice-12'],
            ['/\\sito.invalid', '/certificates'],
            ['/\t/sito.invalid', '/certificates'],
            ['//sito.invalid', '/certificates'],
            ['https://sito.invalid', '/certificates'],
            ['/reports/courses/5\n', '/certificates'],
        ]) {
            const dove = await posta('/certificates/issue', { user_id: '0', course_id: '0', redirect_to: chiesto });
            check(`${JSON.stringify(chiesto)} → ${atteso}`, dove === atteso, String(dove));
        }

        console.log('Link Meet scritto a mano');
        const giorno = new Date(Date.now() + 30 * 864e5).toISOString().slice(0, 10);
        const base = { title: TITOLO, group_id: gruppo, starts_at: giorno + 'T18:00', ends_at: giorno + 'T19:00' };
        for (const link of ['javascript://%0aalert(1)', 'http://meet.google.com/abc', 'ftp://sito.invalid/a']) {
            const prima = quanti();
            await posta('/live', { ...base, meet_link: link });
            await page.goto(BASE + '/live/create');
            const testo = await page.textContent('body');
            check(`${link}: rifiutato, con il motivo`, quanti() === prima && testo.includes('deve cominciare con «https://»'), `${quanti()} incontri`);
        }
        const prima = quanti();
        await posta('/live', { ...base, meet_link: 'https://meet.google.com/abc-defg-hij' });
        check('https: accettato', quanti() === prima + 1, `${quanti()} incontri`);
    } finally {
        await browser.close();
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
