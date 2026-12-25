/**
 * Impostazioni › Attestati (12/12, Alessandro): ente, piede e firma
 * dell'attestato. Il modello del PDF lo prova tests/attestato_modello_test.php.
 *
 * Prova:
 *   - la scheda «Attestati» nell'elenco delle Impostazioni, dopo «Aspetto»;
 *   - la pagina: tre riquadri, «Intestazione», «Piede», «Firma», un solo
 *     «Salva», nessun «Rimuovi la firma» senza firma; l'aiuto dell'ente dice
 *     il nome di Aspetto;
 *   - il salvataggio dei sei testi (spazi in fila ridotti) e della firma, con
 *     l'anteprima e «Rimuovi la firma»;
 *   - una firma in WebP rifiutata, e con lei niente salvato;
 *   - «Rimuovi la firma» toglie l'immagine e il file;
 *   - le misure (caratteri, interlinea, colori, margini, spazi) di titolo,
 *     sottotitolo, ritorno a Impostazioni, riquadri, titoli dei riquadri,
 *     etichette, campi, aiuti, pulsanti e «Ultima modifica» uguali a quelle
 *     di Pagamenti (l'altezza no: dipende dal contenuto), sul computer e sul telefono.
 *
 * Rimette com'erano le impostazioni e cancella le immagini di prova.
 *
 * Esecuzione:  node tests/attestati_impostazioni.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const CHIAVI = ['CERT_ENTE', 'CERT_INDIRIZZO', 'CERT_PIVA', 'CERT_CF', 'CERT_FIRMA', 'CERT_FIRMA_RUOLO', 'CERT_FIRMA_NOME'];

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

const leggi = (chiave) => php('echo (string) $pdo->query("SELECT setting_value FROM settings WHERE setting_key = '
    + "'" + chiave + "'" + '")->fetchColumn();');
const scrivi = (chiave, valore) => php('$pdo->prepare("DELETE FROM settings WHERE setting_key = ?")->execute([$argv[1]]);'
    + ' if ($argv[2] !== "") { $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)")->execute([$argv[1], $argv[2]]); }',
    chiave, valore);
const esiste = (relativo) => php('echo is_file(App\\Core\\Upload::absolutePath($argv[1])) ? "si" : "no";', relativo) === 'si';

/** Un'immagine di prova, PNG o WebP, disegnata con GD. */
function immagine(tipo) {
    const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'firma-')), 'firma.' + tipo);
    php('$img = imagecreatetruecolor(600, 200); imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));'
        + ' imageline($img, 20, 100, 580, 120, imagecolorallocate($img, 20, 30, 90));'
        + ' $argv[2] === "webp" ? imagewebp($img, $argv[1]) : imagepng($img, $argv[1]);', file, tipo);
    return file;
}

/** Le misure delle parti di una pagina delle Impostazioni. */
const misure = (page) => page.evaluate(() => {
    const st = (el) => {
        if (!el) {
            return null;
        }
        const c = getComputedStyle(el);
        return [c.fontSize, c.lineHeight, c.fontWeight, c.fontFamily, c.color, c.backgroundColor, c.marginTop, c.marginBottom,
            c.paddingTop, c.paddingLeft, c.borderTopWidth, c.borderRadius].join(' | ');
    };
    const sezione = document.querySelector('form.form section.card');
    return {
        titolo: st(document.querySelector('.page-header h1')),
        sottotitolo: st(document.querySelector('.page-header .page-subtitle')),
        ritorno: st(document.querySelector('.page-header .back-link')),
        riquadro: st(sezione),
        'titolo del riquadro': st(sezione.querySelector('h2')),
        etichetta: st(document.querySelector('form.form section.card label[for]')),
        // Un campo normale: non quelli da copiare (sola lettura, grigi) e non
        // quelli con il predefinito scritto in grigio chiaro.
        campo: st(document.querySelector('form.form section.card input[type="text"]:not([readonly]):not(.campo-predefinito)')),
        aiuto: st(document.querySelector('form.form section.card p.form-hint')),
        salva: st(document.querySelector('.form-actions .btn-primary')),
        annulla: st(document.querySelector('.form-actions .btn-secondary')),
        // Dopo il modulo, anche se in mezzo c'e' uno script (Pagamenti, 0606).
        'ultima modifica': st(document.querySelector('form.form ~ p.form-hint')),
    };
});

(async () => {
    const prima = Object.fromEntries(CHIAVI.map((k) => [k, leggi(k)]));
    const nostri = [];
    const browser = await chromium.launch();

    try {
        CHIAVI.forEach((k) => scrivi(k, ''));
        const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
        page.on('dialog', (d) => d.accept());
        await page.goto(BASE + '/login');
        await page.fill('input[name=email]', 'admin@test.it');
        await page.fill('input[name=password]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);

        console.log('\nL\'elenco delle Impostazioni');
        await page.goto(BASE + '/admin/settings');
        const schede = await page.$$eval('.settings-card', (a) => a.map((x) => x.getAttribute('href')));
        const i = schede.indexOf('/admin/settings/attestati');
        check('c\'e\' «Attestati», dopo «Aspetto»', i > 0 && schede[i - 1] === '/admin/settings/aspetto', [schede.join(' ')]);

        console.log('\nLa pagina vuota');
        await page.goto(BASE + '/admin/settings/attestati');
        const riquadri = await page.$$eval('form.form > section.card > h2', (h) => h.map((x) => x.textContent.trim()));
        check('tre riquadri: Intestazione, Piede, Firma', riquadri.join(',') === 'Intestazione,Piede,Firma', [riquadri.join(',')]);
        check('un solo «Salva»', (await page.$$('button[type=submit].btn-primary')).length === 1);
        check('senza firma: nessuna anteprima e nessun «Rimuovi la firma»',
            (await page.$$('.firma-anteprima:not([hidden])')).length === 0 && !(await page.content()).includes('Rimuovi la firma'));
        const nomeAspetto = php('echo App\\Core\\Marchio::nome();');
        const aiutoEnte = (await page.textContent('#attestato-ente-aiuto')).replace(/\s+/g, ' ').trim();
        check('l\'aiuto dell\'ente dice il nome di Aspetto', aiutoEnte.includes('(«' + nomeAspetto + '»)'), [aiutoEnte]);

        console.log('\nSalvare testi e firma');
        const valori = {
            '#attestato-ente': ['CERT_ENTE', 'Ente   di prova APS', 'Ente di prova APS'],
            '#attestato-indirizzo': ['CERT_INDIRIZZO', 'Via Roma 12, 40121 Bologna (BO)', 'Via Roma 12, 40121 Bologna (BO)'],
            '#attestato-piva': ['CERT_PIVA', '01234567890', '01234567890'],
            '#attestato-cf': ['CERT_CF', '91234567890', '91234567890'],
            '#attestato-ruolo': ['CERT_FIRMA_RUOLO', 'La Presidente', 'La Presidente'],
            '#attestato-firmatario': ['CERT_FIRMA_NOME', 'Maria Rossi', 'Maria Rossi'],
        };
        for (const [sel, [, scritto]] of Object.entries(valori)) {
            await page.fill(sel, scritto);
        }
        const png = immagine('png');
        await page.setInputFiles('#attestato-firma', png);
        await Promise.all([page.waitForNavigation(), page.click('button.btn-primary')]);
        check('avviso «salvate»', ((await page.textContent('.alert-success')) || '').includes('Impostazioni degli attestati salvate.'));
        for (const [sel, [chiave, , atteso]] of Object.entries(valori)) {
            check(chiave + ' salvato', leggi(chiave) === atteso && (await page.inputValue(sel)) === atteso, [leggi(chiave)]);
        }
        const firma = leggi('CERT_FIRMA');
        nostri.push(firma);
        check('la firma salvata in storage/marchio, in PNG', /^marchio\/[0-9a-f]{32}\.png$/.test(firma) && esiste(firma), [firma]);
        check('l\'anteprima della firma', (await page.getAttribute('.firma-anteprima', 'src') || '').startsWith('data:image/png;base64,'));
        check('l\'etichetta diventa «Sostituisci l’immagine della firma»',
            (await page.textContent('label[for="attestato-firma"]')).trim() === 'Sostituisci l’immagine della firma');
        check('c\'e\' «Rimuovi la firma»', (await page.$$('button[form="attestato-firma-elimina"]')).length === 1);

        console.log('\nUna firma in WebP');
        await page.fill('#attestato-ente', 'Non salvato');
        // Il controllo del server: il campo senza l'anteprima (che il WebP
        // lo fermerebbe gia' nel browser, 14/12).
        await page.evaluate(() => { const i = document.getElementById('attestato-firma'); i.replaceWith(i.cloneNode()); });
        await page.setInputFiles('#attestato-firma', immagine('webp'));
        await Promise.all([page.waitForNavigation(), page.click('button.btn-primary')]);
        check('rifiutata, con il motivo', ((await page.textContent('.alert-error')) || '').includes('PNG, JPG o GIF'));
        check('e niente salvato', leggi('CERT_ENTE') === 'Ente di prova APS' && leggi('CERT_FIRMA') === firma);

        console.log('\nLe misure come in Pagamenti');
        for (const [nome, vp] of [['computer', { width: 1280, height: 900 }], ['telefono', { width: 390, height: 844 }]]) {
            await page.setViewportSize(vp);
            await page.goto(BASE + '/admin/settings/pagamenti');
            const modello = await misure(page);
            await page.goto(BASE + '/admin/settings/attestati');
            const nostre = await misure(page);
            for (const parte of Object.keys(modello)) {
                check(nome + ': ' + parte, nostre[parte] !== null && nostre[parte] === modello[parte],
                    ['Attestati: ' + nostre[parte], 'Pagamenti: ' + modello[parte]]);
            }
        }
        await page.setViewportSize({ width: 1280, height: 900 });

        console.log('\nRimuovi la firma');
        await page.goto(BASE + '/admin/settings/attestati');
        await Promise.all([page.waitForNavigation(), page.click('button[form="attestato-firma-elimina"]')]);
        check('avviso', ((await page.textContent('.alert-success')) || '').includes('Firma rimossa'));
        check('impostazione vuota e file cancellato', leggi('CERT_FIRMA') === '' && !esiste(firma));
        check('niente anteprima', (await page.$$('.firma-anteprima:not([hidden])')).length === 0);
        check('i testi restano', leggi('CERT_ENTE') === 'Ente di prova APS');
    } finally {
        await browser.close();
        const ora = leggi('CERT_FIRMA');
        CHIAVI.forEach((k) => scrivi(k, prima[k]));
        for (const r of [...nostri, ora]) {
            if (r !== '' && r !== prima.CERT_FIRMA) {
                php('App\\Core\\Marchio::cancella($argv[1]);', r);
            }
        }
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail === 0 ? 0 : 1);
})();
