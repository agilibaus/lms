/**
 * L'attestato resta quando il suo corso si elimina (01/01/2027,
 * Alessandro): uno studente puo' chiederne una copia anche dopo, e chi
 * controlla il codice deve trovarlo.
 *
 * Crea un corso con un iscritto, emette l'attestato a stud@test.it, cambia
 * il titolo del corso (il PDF ha quello di prima) e lo elimina dalla sua
 * pagina, come l'Amministratore. Poi guarda lo studente, la verifica
 * pubblica, l'Amministratore, «Scarica i tuoi dati» e chi non deve vederlo.
 * Alla fine cancellando un account se ne vanno la riga e il PDF.
 *
 * Esecuzione:  node tests/attestato_senza_corso.js   (server di sviluppo
 * acceso, semina dei permessi fatta)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const TITOLO = '[attestato-resta] Corso da eliminare';
const ALTRO = 'attestato-resta@test.invalid';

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
const esegui = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2));', sql, ...a);
/** Emette senza email: la riga e il PDF, come `CertificateService`. */
const emetti = (utente, corso) => php('$code = App\\Models\\CertificateModel::generateUniqueCode(); $f = "certificates/attestato-resta-" . $code . ".pdf";'
    + ' file_put_contents(App\\Core\\Upload::absolutePath($f), "%PDF-prova"); App\\Models\\CertificateModel::create((int) $argv[1], (int) $argv[2], $code, $f, null); echo $code;', utente, corso).trim();
const pdf = (codice) => path.join(RADICE, 'storage', 'certificates', 'attestato-resta-' + codice + '.pdf');

function togli() {
    esegui("DELETE FROM certificates WHERE file_path LIKE 'certificates/attestato-resta-%'");
    esegui('DELETE FROM courses WHERE title LIKE ?', '[attestato-resta]%');
    esegui('DELETE FROM users WHERE email = ?', ALTRO);
    fs.readdirSync(path.join(RADICE, 'storage', 'certificates')).filter((f) => f.startsWith('attestato-resta-'))
        .forEach((f) => fs.unlinkSync(path.join(RADICE, 'storage', 'certificates', f)));
}

async function entra(browser, email) {
    const page = await (await browser.newContext()).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    return page;
}

const riga = (page, codice) => page.evaluate((c) => {
    const r = [...document.querySelectorAll('tbody tr')].find((x) => x.textContent.includes(c));
    return r ? r.textContent.replace(/\s+/g, ' ').trim() : 'non trovato';
}, codice);

(async () => {
    togli();
    const studente = uno("SELECT id FROM users WHERE email = 'stud@test.it'");
    const admin = uno("SELECT id FROM users WHERE email = 'admin@test.it'");
    esegui("INSERT INTO courses (title, slug, is_published, created_by) VALUES (?, 'attestato-resta', 1, ?)", TITOLO, admin);
    const corso = uno('SELECT id FROM courses WHERE title = ?', TITOLO);
    esegui('INSERT INTO enrollments (user_id, course_id, completed_at) VALUES (?, ?, NOW())', studente, corso);
    esegui("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active) VALUES (?, 'x', 'Altra', 'Persona', 'studente', 1)", ALTRO);
    const altro = uno('SELECT id FROM users WHERE email = ?', ALTRO);
    const codice = emetti(studente, corso);
    const suo = emetti(altro, corso);
    const id = uno('SELECT id FROM certificates WHERE certificate_code = ?', codice);
    esegui("UPDATE courses SET title = '[attestato-resta] Titolo nuovo' WHERE id = ?", corso);
    const browser = await chromium.launch();

    try {
        const capo = await entra(browser, 'admin@test.it');
        await capo.goto(BASE + '/admin/courses/' + corso + '/edit');
        let domanda = '';
        capo.once('dialog', (d) => { domanda = d.message(); d.accept(); });
        await capo.click('form[action$="/' + corso + '/delete"] button');
        await capo.waitForLoadState('networkidle');
        check('il corso si elimina, e la conferma dice che gli attestati restano',
            uno('SELECT COUNT(*) FROM courses WHERE id = ?', corso) === '0' && domanda.includes('Gli attestati già rilasciati restano.'), [domanda]);

        const page = await entra(browser, 'stud@test.it');
        await page.goto(BASE + '/certificates');
        let t = await riga(page, codice);
        check('lo studente lo trova ancora, con il titolo scritto sul PDF', t.startsWith(TITOLO) && t.includes('Valido'), [t]);
        let r = await page.request.get(BASE + '/certificates/' + id + '/download');
        check('e lo scarica', r.status() === 200 && r.headers()['content-type'] === 'application/pdf', [String(r.status())]);

        const fuori = await (await browser.newContext()).newPage();
        await fuori.goto(BASE + '/verify/' + codice);
        t = await fuori.evaluate(() => document.body.innerText.replace(/\s+/g, ' '));
        check('la verifica pubblica: valido, con il corso', t.includes('Attestato valido.') && t.includes(TITOLO), [t]);

        await capo.goto(BASE + '/certificates');
        t = await riga(capo, codice);
        check('l\'Amministratore lo vede nell\'elenco', t.includes(TITOLO), [t]);
        r = await capo.request.get(BASE + '/certificates/' + id + '/download');
        check('e ne scarica una copia', r.status() === 200, [String(r.status())]);

        const tutor = await entra(browser, 'tutor2@test.it');
        r = await tutor.request.get(BASE + '/certificates/' + id + '/download', { maxRedirects: 0 });
        check('un tutor che non segue lo studente no', r.status() === 403, [String(r.status())]);

        const dati = php('$f = App\\Models\\DatiPersonaliModel::fogli((int) $argv[1]); foreach ($f as $x) { if ($x["nome"] === "Corsi") { foreach ($x["righe"] as $r) { echo implode(" | ", array_map("strval", $r)), "\\n"; } } }', studente);
        check('«Scarica i tuoi dati»: una riga sua, «(corso eliminato)», con il codice',
            dati.split('\n').some((x) => x.startsWith(TITOLO + ' (corso eliminato)') && x.includes(codice)), [dati]);

        check('prima di cancellare l\'altro account il suo PDF c\'e\'', fs.existsSync(pdf(suo)));
        php('App\\Core\\CancellazioneAccount::esegui((array) App\\Models\\UserModel::find((int) $argv[1]));', altro);
        check('cancellato l\'account se ne vanno l\'attestato e il PDF, anche senza il corso',
            uno('SELECT COUNT(*) FROM certificates WHERE certificate_code = ?', suo) === '0' && !fs.existsSync(pdf(suo)));
        check('e quello dell\'altro studente resta', fs.existsSync(pdf(codice)));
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
