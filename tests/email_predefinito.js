/**
 * «Messaggi email»: il testo predefinito nei campi (05/12, Alessandro).
 *
 * Prima il predefinito era il testo grigio del campo vuoto (`placeholder`):
 * spariva scrivendo, e per cambiarlo bisognava riscriverlo da zero. Ora:
 *   - oggetto e testo arrivano con il predefinito scritto, in grigio chiaro;
 *     cliccandoci diventano scuri e si modificano;
 *   - salvato un testo cambiato, resta scuro, parte lui e compare «Torna al
 *     testo predefinito»;
 *   - salvato senza cambiare niente, o svuotato, vale il predefinito: non se
 *     ne salva una copia;
 *   - le frasi della pagina sono quelle decise.
 *
 * Prova su «Password temporanea», e alla fine rimette i testi che c'erano.
 *
 * Esecuzione:  node tests/email_predefinito.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const VOCE = 'password_temporanea';
const PAGINA = BASE + '/admin/settings/email/voce/' + VOCE;
const SOTTOTITOLO = 'Ogni email parte dal testo predefinito: se vuoi modificalo e salva. L’invio delle email si imposta in Server di posta elettronica.';
const SOTTO_IL_TESTO = 'Svuotando il campo torna il testo predefinito. La chiusura viene aggiunta automaticamente.';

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

const voce = JSON.parse(php('echo json_encode(App\\Core\\Mail\\Modelli::elenco()[$argv[1]]);', VOCE));
const [OGGETTO, TESTO] = voce.predefinito;
// Vuoto o assente: vale il predefinito.
const vuoto = (v) => v === '' || v === false || v === null;
const salvato = (chiave) => JSON.parse(php('$s = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?"); $s->execute([$argv[1]]); echo json_encode($s->fetchColumn());', chiave));

function rimetti(chiave, valore) {
    if (valore === false || valore === null) {
        php('$pdo->prepare("DELETE FROM settings WHERE setting_key = ?")->execute([$argv[1]]);', chiave);
    } else {
        php('$pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?")->execute([$argv[2], $argv[1]]);', chiave, valore);
    }
}

// Valore, classe e colore di un campo; il colore del testo della pagina per confronto.
const leggi = (page) => page.evaluate(() => {
    const campo = (sel) => {
        const c = document.querySelector(sel);
        return { valore: c.value, predefinito: c.classList.contains('campo-predefinito'), colore: getComputedStyle(c).color, placeholder: c.getAttribute('placeholder') };
    };
    const resta = document.querySelector('.campo-contato .quiz-open-count');
    return {
        oggetto: campo('input[name="oggetto"]'),
        testo: campo('textarea[name="testo"]'),
        resta: resta ? resta.textContent.trim() : null,
        torna: [...document.querySelectorAll('button')].some((b) => b.textContent.trim() === 'Torna al testo predefinito'),
        grigio: getComputedStyle(document.querySelector('.page-subtitle')).color,
        scuro: getComputedStyle(document.querySelector('h1')).color,
        sottotitolo: document.querySelector('.email-testa .page-subtitle').textContent.replace(/\s+/g, ' ').trim(),
        sotto: [...document.querySelectorAll('.form-hint')].map((p) => p.textContent.replace(/\s+/g, ' ').trim()),
    };
});

(async () => {
    const prima = { oggetto: salvato(voce.oggetto), testo: salvato(voce.testo) };
    rimetti(voce.oggetto, null);
    rimetti(voce.testo, null);
    const browser = await chromium.launch();

    try {
        const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
        page.on('dialog', (d) => d.accept());
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await page.click('form.auth-form button[type="submit"]');
        await page.waitForLoadState('networkidle');

        await page.goto(PAGINA);
        let a = await leggi(page);
        check('le frasi della pagina sono quelle decise', a.sottotitolo === SOTTOTITOLO && a.sotto.includes(SOTTO_IL_TESTO), [a.sottotitolo, ...a.sotto]);
        check('oggetto e testo arrivano con il predefinito scritto, senza placeholder',
            a.oggetto.valore === OGGETTO && a.testo.valore === TESTO && a.oggetto.placeholder === null && a.testo.placeholder === null,
            [JSON.stringify(a.oggetto).slice(0, 160), JSON.stringify(a.testo).slice(0, 160)]);
        check('il predefinito è grigio chiaro (il grigio della pagina)', a.oggetto.predefinito && a.testo.predefinito
            && a.oggetto.colore === a.grigio && a.testo.colore === a.grigio && a.grigio !== a.scuro, [a.oggetto.colore, a.testo.colore, a.grigio]);
        check('il contatore conta il predefinito', a.resta === (1000 - TESTO.length) + ' caratteri rimasti', [String(a.resta)]);
        check('senza testo salvato non c\'è «Torna al testo predefinito»', !a.torna);

        await page.click('textarea[name="testo"]');
        const colore = await page.$eval('textarea[name="testo"]', (t) => getComputedStyle(t).color);
        check('cliccandoci il testo diventa scuro', colore === a.scuro, [colore, a.scuro]);

        await page.click('form.form button.btn-primary');
        await page.waitForLoadState('networkidle');
        check('salvato senza cambiare niente: nessuna copia del predefinito', vuoto(salvato(voce.oggetto)) && vuoto(salvato(voce.testo)),
            [JSON.stringify(salvato(voce.oggetto)), JSON.stringify(salvato(voce.testo)).slice(0, 80)]);

        await page.goto(PAGINA);
        const mio = TESTO + '\n\nUna riga scritta dalla prova.';
        await page.fill('textarea[name="testo"]', mio);
        await page.click('input[name="oggetto"]');
        a = await leggi(page);
        check('cambiato, il testo resta scuro anche uscendo dal campo', !a.testo.predefinito && a.testo.colore === a.scuro, [a.testo.colore]);
        await page.click('form.form button.btn-primary');
        await page.waitForLoadState('networkidle');
        check('salvato il testo cambiato: parte lui, l\'oggetto resta il predefinito', salvato(voce.testo) === mio && vuoto(salvato(voce.oggetto)),
            [JSON.stringify(salvato(voce.testo)).slice(-60), JSON.stringify(salvato(voce.oggetto))]);

        await page.goto(PAGINA);
        a = await leggi(page);
        check('riaperta: il testo salvato, scuro; l\'oggetto predefinito, grigio chiaro',
            a.testo.valore === mio && !a.testo.predefinito && a.testo.colore === a.scuro && a.oggetto.predefinito && a.oggetto.colore === a.grigio,
            [JSON.stringify(a.testo).slice(0, 120), JSON.stringify(a.oggetto).slice(0, 120)]);
        check('con un testo salvato c\'è «Torna al testo predefinito»', a.torna);

        // Senza il pulsante (il codice di prima) la prova dice FAIL e va avanti.
        if (a.torna) {
            await page.click('button[name="azione"][value="predefinito"]');
            await page.waitForLoadState('networkidle');
        }
        check('«Torna al testo predefinito»: oggetto e testo tornano al predefinito', a.torna && vuoto(salvato(voce.testo)) && vuoto(salvato(voce.oggetto)));
        await page.goto(PAGINA);
        a = await leggi(page);
        check('e la pagina lo mostra: predefinito in grigio chiaro, niente «Torna…»', a.testo.valore === TESTO && a.testo.predefinito && !a.torna);

        await page.fill('textarea[name="testo"]', 'Un altro testo con {password} e {link}.');
        await page.click('form.form button.btn-primary');
        await page.waitForLoadState('networkidle');
        await page.goto(PAGINA);
        await page.fill('textarea[name="testo"]', '');
        await page.click('form.form button.btn-primary');
        await page.waitForLoadState('networkidle');
        check('svuotato e salvato: torna il predefinito', vuoto(salvato(voce.testo)));
    } finally {
        rimetti(voce.oggetto, prima.oggetto);
        rimetti(voce.testo, prima.testo);
        await browser.close();
    }

    console.log(`\n${ok} superati, ${fail} falliti`);
    process.exit(fail === 0 ? 0 : 1);
})();
