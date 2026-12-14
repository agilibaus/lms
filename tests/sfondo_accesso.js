/**
 * Lo sfondo della pagina di accesso (07/12, Alessandro): Impostazioni ›
 * Aspetto, «Sfondo della pagina di accesso», sotto «Logo, favicon e nome».
 *
 * - l'immagine: PNG, JPG o WebP, fino a 2 MB, larga almeno 1600 pixel;
 *   salvata in JPG, larga al massimo 2400; si apre senza accesso; nella
 *   pagina di accesso copre lo sfondo (nel guscio tutta la pagina,
 *   nell'affiancato la parte di sinistra) e sotto i testi compare il velo;
 *   rimossa, torna il colore;
 * - il colore: prende il posto di quello della tavolozza; uno scuro, su cui
 *   i testi non si leggerebbero, si rifiuta; «Svuota campo» e salva: torna
 *   quello della tavolozza.
 *
 * Alla fine rimette le impostazioni com'erano e toglie i file creati.
 *
 * Esecuzione:  node tests/sfondo_accesso.js   (server di sviluppo acceso)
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
const CHIAVI = ['AUTH_BG_IMAGE', 'AUTH_BG_COLOR', 'AUTH_LAYOUT', 'AUTH_BG_VELO'];
const CARTELLA = fs.mkdtempSync(path.join(os.tmpdir(), 'sfondo-'));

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

const SEGNI = CHIAVI.map(() => '?').join(', ');
const leggi = () => JSON.parse(php(`$s = $pdo->prepare("SELECT setting_key, setting_value FROM settings WHERE setting_key IN (${SEGNI})");`
    + ' $s->execute(array_slice($argv, 1)); echo json_encode($s->fetchAll(PDO::FETCH_KEY_PAIR) ?: new stdClass());', ...CHIAVI));
const scrivi = (valori) => php('$v = json_decode($argv[1], true); $k = json_decode($argv[2], true);'
    + ` $pdo->prepare("DELETE FROM settings WHERE setting_key IN (${SEGNI})")->execute($k);`
    + ' foreach ($v as $c => $x) { $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)")->execute([$c, $x]); }',
    JSON.stringify(valori), JSON.stringify(CHIAVI));

/** Un'immagine di prova larga x alta, nel formato dato. */
function immagine(nome, larghezza, altezza, tipo = 'png') {
    const file = path.join(CARTELLA, nome);
    php('$i = imagecreatetruecolor((int) $argv[2], (int) $argv[3]); imagefill($i, 0, 0, imagecolorallocate($i, 120, 160, 110));'
        + ' $argv[4] === "jpg" ? imagejpeg($i, $argv[1]) : imagepng($i, $argv[1]);', file, larghezza, altezza, tipo);
    return file;
}

/** Il risultato di SfondoAccesso::disegna, o il motivo del rifiuto. */
const disegna = (file, byte) => JSON.parse(php('if (!class_exists(App\\Core\\SfondoAccesso::class)) { echo json_encode(["errore" => "manca SfondoAccesso"]); return; } try { $r = App\\Core\\SfondoAccesso::disegna($argv[1], (int) $argv[2]);'
    + ' $a = App\\Core\\Upload::absolutePath($r); $d = getimagesize($a); @unlink($a); echo json_encode(["ok" => $r, "tipo" => $d[2], "larghezza" => $d[0]]); }'
    + ' catch (\\RuntimeException $e) { echo json_encode(["errore" => $e->getMessage()]); }', file, byte ?? fs.statSync(file).size));

async function entra(browser, viewport) {
    const page = await (await browser.newContext({ viewport })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', 'admin@test.it');
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    return page;
}

/** La pagina di accesso vista da chi non e' entrato. */
async function accesso(browser, viewport) {
    const page = await (await browser.newContext({ viewport })).newPage();
    await page.goto(BASE + '/login');
    const m = await page.evaluate(() => {
        const sfondo = document.querySelector('.auth-scene') || document.body;
        const claim = document.querySelector('.scene-claim');
        const piede = document.querySelector('.auth-body > .piede-piattaforma > span');
        return {
            classe: document.body.classList.contains('auth-con-immagine'),
            immagine: getComputedStyle(sfondo).backgroundImage,
            colore: getComputedStyle(document.documentElement).getPropertyValue('--color-auth-bg').trim().toLowerCase(),
            veloTesto: claim ? getComputedStyle(claim).backgroundColor : null,
            veloPiede: piede ? getComputedStyle(piede).backgroundColor : null,
        };
    });
    await page.context().close();
    return m;
}

(async () => {
    const prima = leggi();
    const browser = await chromium.launch();

    try {
        console.log('L\'immagine, le regole');
        let r = disegna(immagine('stretta.png', 1200, 800));
        check('larga meno di 1600 pixel: rifiutata, con le misure', r.errore === 'L’immagine deve essere larga almeno 1600 pixel: questa è 1200 × 800.', [JSON.stringify(r)]);
        r = disegna(immagine('giusta.png', 1800, 1000));
        check('PNG 1800 × 1000: salvata in JPG, larga 1800', r.ok?.startsWith('marchio/sfondo-') && r.ok.endsWith('.jpg') && r.tipo === 2 && r.larghezza === 1800, [JSON.stringify(r)]);
        r = disegna(immagine('larga.jpg', 3000, 1500, 'jpg'));
        check('JPG 3000 × 1500: ridotta a 2400 di larghezza', r.larghezza === 2400, [JSON.stringify(r)]);
        r = disegna(immagine('pesante.png', 1800, 1000), 3 * 1024 * 1024);
        check('oltre 2 MB: rifiutata', r.errore === 'L’immagine supera 2 MB.', [JSON.stringify(r)]);
        fs.writeFileSync(path.join(CARTELLA, 'testo.png'), 'non sono un\'immagine');
        r = disegna(path.join(CARTELLA, 'testo.png'));
        check('un file che non è un\'immagine: rifiutato', r.errore === 'Il file deve essere un’immagine PNG, JPG o WebP.', [JSON.stringify(r)]);

        console.log('L\'immagine, dal pannello');
        scrivi({ AUTH_LAYOUT: 'affiancato' });
        const admin = await entra(browser, { width: 1280, height: 900 });
        await admin.goto(BASE + '/admin/settings/aspetto');
        const caricata = admin.locator('#sfondo input[type="file"][name="sfondo"]');
        if (await caricata.count() === 1) {
            await caricata.setInputFiles(immagine('pannello.png', 1700, 900));
            await Promise.all([admin.waitForNavigation(), admin.click('form.aspetto-modulo .form-actions button.btn-primary')]);
        }
        const salvata = (leggi().AUTH_BG_IMAGE || '');
        check('salvata con il «Salva» della pagina', salvata.startsWith('marchio/sfondo-')
            && (await admin.locator('.alert-success').allTextContents()).join(' ').includes('Aspetto salvato.'), [salvata]);
        const servita = await (await browser.newContext()).request.get(BASE + '/marchio/sfondo');
        check('si apre senza accesso, come JPG', servita.status() === 200 && servita.headers()['content-type'] === 'image/jpeg', [String(servita.status())]);

        let m = await accesso(browser, { width: 1280, height: 900 });
        check('affiancato: l\'immagine nella parte di sinistra, con il velo sotto il testo',
            m.classe && m.immagine.includes('/marchio/sfondo?v=') && m.veloTesto === 'rgba(255, 255, 255, 0.85)', [JSON.stringify(m)]);
        scrivi({ AUTH_LAYOUT: 'guscio', AUTH_BG_IMAGE: salvata });
        m = await accesso(browser, { width: 390, height: 844 });
        check('guscio, telefono: l\'immagine dietro tutta la pagina, con il velo sotto la riga in fondo',
            m.classe && m.immagine.includes('/marchio/sfondo?v=') && m.veloPiede === 'rgba(255, 255, 255, 0.85)', [JSON.stringify(m)]);

        // Il velo si spegne (08/12, Alessandro): tutti e tre insieme.
        console.log('Il velo spento');
        const velo = async (acceso) => {
            await admin.goto(BASE + '/admin/settings/aspetto');
            if (await admin.locator('#sfondo-velo').count() === 1) {
                await admin.setChecked('#sfondo-velo', acceso);
                await Promise.all([admin.waitForNavigation(), admin.click('form.aspetto-modulo .form-actions button.btn-primary')]);
            }
        };
        const interruttore = await admin.evaluate(() => {
            const c = document.querySelector('#sfondo-velo');
            const l = c?.closest('label');
            return l ? { acceso: c.checked, nome: l.querySelector('.ruoli-interruttore-nome').textContent.trim(),
                cosa: l.querySelector('.ruoli-interruttore-cosa').textContent.trim(),
                sottoImmagine: !!c.closest('.marchio-corpo')?.querySelector('input[name="sfondo"]'),
                dopoRimuovi: !!(c.closest('.marchio-corpo')?.querySelector('.marchio-comandi')?.compareDocumentPosition(l) & Node.DOCUMENT_POSITION_FOLLOWING) } : null;
        });
        check('«Velo dietro i testi» sotto «Rimuovi l’immagine», acceso finché non lo si spegne', JSON.stringify(interruttore) === JSON.stringify({
            acceso: true, nome: 'Velo dietro i testi',
            cosa: 'Acceso, mostra uno sfondo bianco semitrasparente sotto il marchio, il titolo e il testo della presentazione e la riga in fondo, perché si leggano su qualunque immagine.',
            sottoImmagine: true, dopoRimuovi: true }), [JSON.stringify(interruttore)]);
        await velo(false);
        m = await accesso(browser, { width: 390, height: 844 });
        const marchio = await (async () => {
            const p = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
            await p.goto(BASE + '/login');
            const c = await p.evaluate(() => { const b = document.querySelector('.scene-brand'); return b ? getComputedStyle(b).backgroundColor : null; });
            await p.context().close();
            return c;
        })();
        check('spento, guscio: l\'immagine resta, il velo sparisce dalla riga in fondo e dal marchio', leggi().AUTH_BG_VELO === '0'
            && !m.classe && m.immagine.includes('/marchio/sfondo?v=') && m.veloPiede === 'rgba(0, 0, 0, 0)'
            && (marchio === null || marchio === 'rgba(0, 0, 0, 0)'), [JSON.stringify(m), String(marchio)]);
        scrivi({ AUTH_LAYOUT: 'affiancato', AUTH_BG_IMAGE: salvata, AUTH_BG_VELO: '0' });
        m = await accesso(browser, { width: 1280, height: 900 });
        check('spento, affiancato: niente velo sotto titolo e testo', !m.classe && m.immagine.includes('/marchio/sfondo?v=')
            && m.veloTesto === 'rgba(0, 0, 0, 0)', [JSON.stringify(m)]);
        await velo(true);
        m = await accesso(browser, { width: 1280, height: 900 });
        check('riacceso: il velo torna', leggi().AUTH_BG_VELO === '1' && m.classe && m.veloTesto === 'rgba(255, 255, 255, 0.85)', [JSON.stringify(m)]);

        await admin.goto(BASE + '/admin/settings/aspetto');
        if (await admin.locator('#sfondo button[form="sfondo-immagine-elimina"]').count() === 1) {
            admin.once('dialog', (d) => d.accept());
            await Promise.all([admin.waitForNavigation(), admin.click('#sfondo button[form="sfondo-immagine-elimina"]')]);
        }
        m = await accesso(browser, { width: 1280, height: 900 });
        check('rimossa: niente immagine, e il file non c\'è più', !m.classe && !m.immagine.includes('/marchio/sfondo')
            && !fs.existsSync(path.join(RADICE, 'storage', salvata)), [JSON.stringify(m)]);

        // Senza immagine la casella del velo non c'e' (08/12), e salvare la
        // pagina non cambia il velo com'era.
        php('$pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES (\'AUTH_BG_VELO\', \'0\')")->execute();');
        await admin.goto(BASE + '/admin/settings/aspetto');
        const senza = await admin.locator('#sfondo-velo, #sfondo input[name="AUTH_BG_VELO"]').count();
        await Promise.all([admin.waitForNavigation(), admin.click('form.aspetto-modulo .form-actions button.btn-primary')]);
        check('senza immagine: niente casella del velo, e salvare non lo cambia', senza === 0 && leggi().AUTH_BG_VELO === '0',
            [String(senza), String(leggi().AUTH_BG_VELO)]);

        console.log('La pagina e il «Salva» unico');
        await admin.goto(BASE + '/admin/settings/aspetto');
        const struttura = await admin.evaluate(() => [...document.querySelectorAll('.gruppo-impostazioni')].map((g) =>
            g.querySelector('.gruppo-titolo').textContent.trim() + ': ' + [...g.querySelectorAll(':scope > details.aspetto-sezione > summary h3')].map((h) => h.textContent.trim()).join(', ')));
        check('le sezioni nei due gruppi, nell\'ordine deciso', JSON.stringify(struttura) === JSON.stringify([
            'Tutta la piattaforma: Logo, favicon e nome, Colori, Caratteri, Forma e misura',
            'Solo le pagine pubbliche: Struttura, Sfondo, Testi della presentazione, Motori di ricerca, Ritocchi ai singoli elementi',
        ]), struttura);
        const titoletti = await admin.evaluate(() => [...document.querySelectorAll('#marchio .marchio-corpo h4, #sfondo .marchio-corpo h4')]
            .map((h) => h.textContent.trim() + ' ' + getComputedStyle(h).fontWeight));
        check('Logo, Favicon, Nome, Immagine e Colore senza grassetto', JSON.stringify(titoletti)
            === JSON.stringify(['Logo 400', 'Favicon 400', 'Nome 400', 'Immagine 400', 'Colore 400']), titoletti);
        const salvaTutto = await admin.evaluate(() => ({
            salva: [...document.querySelectorAll('button')].filter((b) => /^Salva/.test(b.textContent.trim())).map((b) => b.textContent.trim()),
            nota: document.querySelector('.aspetto-nota-salva')?.textContent.replace(/\s+/g, ' ').trim() ?? null,
        }));
        check('un solo «Salva», e sotto la nota su cosa succede se qualcosa non va', JSON.stringify(salvaTutto.salva) === '["Salva"]'
            && salvaTutto.nota === '«Salva» salva tutta la pagina. Se qualcosa non va non si salva niente: compare il motivo, e le modifiche vanno rifatte.',
            [JSON.stringify(salvaTutto)]);
        // Un'immagine che non va bene: non si salva niente, né il colore né
        // il logo giusto scelto insieme, e il logo già ridisegnato non resta
        // nella cartella.
        const logoSalvato = () => php('echo (string) App\\Core\\Settings::stored("BRAND_LOGO");');
        const fileMarchio = () => fs.readdirSync(path.join(RADICE, 'storage', 'marchio')).sort().join(',');
        const primaColore = leggi().AUTH_BG_COLOR ?? '';
        const primaLogo = logoSalvato();
        const primaFile = fileMarchio();
        if (await admin.locator('#sfondo input[type="file"][name="sfondo"]').count() === 1) {
            await admin.setInputFiles('#sfondo input[type="file"][name="sfondo"]', immagine('piccola.png', 800, 600));
            if (await admin.locator('form.aspetto-modulo input[type="file"][name="logo"]').count() === 1) {
                await admin.setInputFiles('form.aspetto-modulo input[type="file"][name="logo"]', immagine('quadrato.png', 300, 300));
            }
            await admin.fill('#sfondo input[name="AUTH_BG_COLOR"]', '#E3ECF2');
            await Promise.all([admin.waitForNavigation(), admin.click('form.aspetto-modulo .form-actions button.btn-primary')]);
        }
        const avvisi = (await admin.locator('.alert').allTextContents()).join(' ').replace(/\s+/g, ' ');
        check('immagine di sfondo troppo piccola: non si salva niente, e si dice perché',
            (leggi().AUTH_BG_COLOR ?? '') === primaColore && !leggi().AUTH_BG_IMAGE && logoSalvato() === primaLogo
            && !avvisi.includes('Aspetto salvato') && avvisi.includes('L’immagine di sfondo non va bene. L’immagine deve essere larga almeno 1600 pixel'),
            [avvisi, String(leggi().AUTH_BG_COLOR), logoSalvato()]);
        check('il logo già ridisegnato non resta nella cartella', fileMarchio() === primaFile, [primaFile, fileMarchio()]);
        scrivi({ AUTH_LAYOUT: 'affiancato' });

        console.log('Il colore');
        const colore = async (valore, svuota = false) => {
            await admin.goto(BASE + '/admin/settings/aspetto');
            const campo = admin.locator('#sfondo input[name="AUTH_BG_COLOR"]');
            if (await campo.count() === 0) {
                return '';
            }
            await campo.fill(valore);
            if (svuota) {
                await admin.click('#sfondo .sfondo-colore-svuota');
            }
            await Promise.all([admin.waitForNavigation(), admin.click('form.aspetto-modulo .form-actions button.btn-primary')]);
            return (await admin.locator('.alert-success, .alert-error').allTextContents()).join(' ').replace(/\s+/g, ' ').trim();
        };
        let messaggio = await colore('#E3ECF2');
        m = await accesso(browser, { width: 1280, height: 900 });
        check('#E3ECF2: salvato, e la pagina di accesso lo usa', leggi().AUTH_BG_COLOR === '#e3ecf2' && m.colore === '#e3ecf2'
            && messaggio.includes('Aspetto salvato.'), [messaggio, JSON.stringify(m)]);
        messaggio = await colore('#333333');
        check('uno scuro: rifiutato, con il motivo, e resta quello di prima',
            messaggio.includes('non si legge') && messaggio.includes('4,5:1') && leggi().AUTH_BG_COLOR === '#e3ecf2', [messaggio]);
        messaggio = await colore('#E3ECF2', true);
        m = await accesso(browser, { width: 1280, height: 900 });
        check('«Svuota campo» e salva: torna quello della tavolozza', !leggi().AUTH_BG_COLOR && m.colore !== '#e3ecf2'
            && messaggio.includes('Aspetto salvato.'), [messaggio, JSON.stringify(m)]);
    } finally {
        await browser.close();
        const ora = leggi();
        if (ora.AUTH_BG_IMAGE && ora.AUTH_BG_IMAGE !== prima.AUTH_BG_IMAGE) {
            fs.rmSync(path.join(RADICE, 'storage', ora.AUTH_BG_IMAGE), { force: true });
        }
        scrivi(prima);
        fs.rmSync(CARTELLA, { recursive: true, force: true });
    }

    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail === 0 ? 0 : 1);
})();
