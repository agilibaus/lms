/**
 * Logo, favicon e nome dell'organizzazione (06/12, Alessandro), da
 * Impostazioni › Aspetto, «Logo, favicon e nome».
 *
 * Prova:
 *   - senza niente impostato tutto resta com'era: il fiore, «LMS» in cima
 *     alla barra, «Pistacchio LMS» nel titolo della scheda, le icone di
 *     Pistacchio;
 *   - la sezione: la prima di «Tutta la piattaforma», nel modulo del
 *     «Salva» unico (07/12); i tre blocchi, le frasi decise, il nome
 *     predefinito scritto nel campo in grigio chiaro, nessun «Rimuovi»
 *     senza immagini;
 *   - i rifiuti: un'immagine non quadrata, un SVG, un file oltre 1 MB;
 *   - il logo caricato: nella barra, nelle pagine di accesso (anche senza
 *     accesso), come favicon finche' non c'e' una favicon;
 *   - la favicon caricata;
 *   - il nome: nella barra, nelle pagine di accesso, nel titolo della
 *     scheda, nel certificato e come {piattaforma} nelle email; salvato
 *     uguale al predefinito non si salva;
 *   - nessuna email predefinita usa {piattaforma};
 *   - «Rimuovi il logo» e «Rimuovi la favicon» tornano indietro e
 *     cancellano il file.
 * Alla fine rimette le impostazioni che c'erano e cancella le immagini.
 *
 * Esecuzione:  node tests/marchio.js   (server di sviluppo acceso)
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
const NOME = 'Accademia di Prova';
// Anche l'ente degli attestati (12/12): se c'e', sull'attestato prende il
// posto del nome. Si toglie durante la prova e si rimette alla fine.
const CHIAVI = ['BRAND_NAME', 'BRAND_LOGO', 'BRAND_FAVICON', 'CERT_ENTE'];

const AIUTO_LOGO = 'Quadrato: PNG, JPG o WebP, fino a 1 MB. Compare in alto nella barra laterale, nelle pagine di accesso e nell\'attestato. Se lo rimuovi senza caricarne un altro, torna il fiore di Pistacchio.';
const AIUTO_FAVICON = 'L’icona nella scheda del browser. Quadrata: PNG, JPG o WebP, fino a 1 MB; le misure più diffuse sono 32 × 32 e 48 × 48 pixel, e 180 × 180 per l’icona sul telefono. Se manca, o la rimuovi senza caricarne un’altra, si usa il logo; senza logo, il fiore di Pistacchio.';
const AIUTO_NOME = 'Accanto al logo, nelle pagine di accesso, nel titolo della scheda del browser e nell\'attestato. Svuotando il campo torna «Pistacchio LMS».';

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

const leggi = (k) => JSON.parse(php('$s = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?"); $s->execute([$argv[1]]); echo json_encode($s->fetchColumn());', k));
const vuoto = (v) => v === '' || v === false || v === null;

function rimetti(k, v) {
    if (vuoto(v)) {
        php('$pdo->prepare("DELETE FROM settings WHERE setting_key = ?")->execute([$argv[1]]);', k);
    } else {
        php('$pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([$argv[1], $argv[2]]);', k, v);
    }
}

// Le immagini di prova, disegnate qui.
const CARTELLA = fs.mkdtempSync(path.join(os.tmpdir(), 'marchio-'));
const img = (nome) => path.join(CARTELLA, nome);
php('function q($f,$w,$h,$c){$i=imagecreatetruecolor($w,$h);imagefill($i,0,0,imagecolorallocate($i,...$c));'
    + 'imagefilledellipse($i,intdiv($w,2),intdiv($h,2),intdiv($w*3,5),intdiv($h*3,5),imagecolorallocate($i,255,255,255));imagepng($i,$f);}'
    + 'q($argv[1]."/logo.png",256,256,[47,111,143]); q($argv[1]."/favicon.png",48,48,[150,60,40]); q($argv[1]."/rettangolo.png",300,150,[47,111,143]);'
    + '$i=imagecreatetruecolor(650,650); for($x=0;$x<650;$x++) for($y=0;$y<650;$y++) imagesetpixel($i,$x,$y,mt_rand(0,0xFFFFFF)); imagepng($i,$argv[1]."/grande.png",0);'
    + 'file_put_contents($argv[1]."/disegno.svg","<svg xmlns=\\"http://www.w3.org/2000/svg\\" width=\\"10\\" height=\\"10\\"/>");', CARTELLA);

const stato = (page) => page.evaluate(() => {
    const t = (s) => { const e = document.querySelector(s); return e ? e.textContent.replace(/\s+/g, ' ').trim() : null; };
    return {
        titolo: document.title,
        icone: [...document.querySelectorAll('link[rel="icon"], link[rel="apple-touch-icon"]')].map((l) => l.getAttribute('href')),
        barraImg: document.querySelector('.brand-icon')?.getAttribute('src') ?? null,
        barraNome: t('.sidebar-brand'),
        sceneImg: document.querySelector('.scene-mark')?.getAttribute('src') ?? null,
        sceneNome: t('.scene-brand'),
        // Tutti gli avvisi, uniti: il motivo di un rifiuto puo' stare in
        // uno qualsiasi.
        avviso: [...document.querySelectorAll('.alert')].map((x) => x.textContent.replace(/\s+/g, ' ').trim()).join(' ') || null,
    };
});

// Dal 07/12 logo, favicon e nome si salvano con il «Salva» della pagina,
// nel modulo grande. Senza i campi le prove dicono FAIL e vanno avanti.
async function carica(page, campo, file) {
    await page.goto(BASE + '/admin/settings/aspetto');
    const input = `form.aspetto-modulo input[type="file"][name="${campo}"]`;
    if (await page.$(input) === null) {
        return stato(page);
    }
    // Il controllo del server: il campo senza l'anteprima, che SVG e file
    // oltre 1 MB li fermerebbe gia' nel browser (14/12).
    await page.evaluate((s) => { const i = document.querySelector(s); i.replaceWith(i.cloneNode()); }, input);
    await page.setInputFiles(input, file);
    await page.click('form.aspetto-modulo .form-actions button.btn-primary');
    await page.waitForLoadState('networkidle');
    return stato(page);
}

(async () => {
    const prima = Object.fromEntries(CHIAVI.map((k) => [k, leggi(k)]));
    CHIAVI.forEach((k) => rimetti(k, null));
    const browser = await chromium.launch();

    try {
        const anonimo = await (await browser.newContext()).newPage();
        await anonimo.goto(BASE + '/login');
        let s = await stato(anonimo);
        check('senza niente impostato: «Pistacchio LMS» nel titolo della scheda e le icone di Pistacchio',
            s.titolo.endsWith(' · Pistacchio LMS') && s.icone.includes('/favicon.ico') && s.icone.includes('/assets/img/pistacchio-32.png'), [JSON.stringify(s)]);

        const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
        page.on('dialog', (d) => d.accept());
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await page.click('form.auth-form button[type="submit"]');
        await page.waitForLoadState('networkidle');

        await page.goto(BASE + '/admin/settings/aspetto');
        s = await stato(page);
        check('senza niente impostato: in cima alla barra il fiore e «LMS»', s.barraImg === '/assets/img/pistacchio.png' && s.barraNome === 'LMS', [JSON.stringify(s)]);
        const r = await page.evaluate(() => {
            const sez = document.querySelector('#marchio');
            if (!sez) {
                return null;
            }
            const nome = sez.querySelector('input[name="nome"]');
            const gruppo = sez.closest('.gruppo-impostazioni');
            return {
                titolo: sez.querySelector('summary h3')?.textContent.trim() ?? null,
                gruppo: gruppo?.querySelector('.gruppo-titolo')?.textContent.trim() ?? null,
                primaDeiColori: sez.nextElementSibling?.querySelector('summary h3')?.textContent.trim() === 'Colori',
                nelModulo: !!sez.closest('form.aspetto-modulo'),
                blocchi: [...sez.querySelectorAll('h4')].map((h) => h.textContent.trim()),
                aiuti: [...sez.querySelectorAll('.marchio-corpo .form-hint:not([hidden])')].map((p) => p.textContent.replace(/\s+/g, ' ').trim()),
                rimuovi: [...sez.querySelectorAll('button')].filter((b) => b.textContent.includes('Rimuovi')).length,
                nome: nome ? { valore: nome.value, grigio: nome.classList.contains('campo-predefinito') } : null,
            };
        });
        check('in Aspetto «Logo, favicon e nome» è la prima sezione di «Tutta la piattaforma», prima di «Colori», dentro il modulo del «Salva»',
            r !== null && r.titolo === 'Logo, favicon e nome' && r.gruppo === 'Tutta la piattaforma' && r.primaDeiColori && r.nelModulo, [JSON.stringify(r)]);
        if (r !== null) {
            check('tre blocchi: Logo, Favicon, Nome', JSON.stringify(r.blocchi) === '["Logo","Favicon","Nome"]', [r.blocchi.join(', ')]);
            check('le frasi decise sotto logo, favicon e nome', JSON.stringify(r.aiuti) === JSON.stringify([AIUTO_LOGO, AIUTO_FAVICON, AIUTO_NOME]), r.aiuti);
            check('senza immagini caricate non c\'è «Rimuovi»', r.rimuovi === 0, [String(r.rimuovi)]);
            check('il nome predefinito è scritto nel campo, in grigio chiaro', r.nome !== null && r.nome.valore === 'Pistacchio LMS' && r.nome.grigio, [JSON.stringify(r.nome)]);
        }

        for (const [file, cosa, parola] of [['rettangolo.png', 'un\'immagine non quadrata', 'quadrata'], ['disegno.svg', 'un SVG', 'PNG, JPG o WebP'], ['grande.png', 'un file oltre 1 MB', '1 MB']]) {
            s = await carica(page, 'logo', img(file));
            check(`rifiutato ${cosa}`, vuoto(leggi('BRAND_LOGO')) && (s.avviso || '').includes(parola), [String(s.avviso)]);
        }

        s = await carica(page, 'logo', img('logo.png'));
        const logo = leggi('BRAND_LOGO');
        check('logo caricato: salvato in storage/marchio', !vuoto(logo) && logo.startsWith('marchio/') && fs.existsSync(path.join(RADICE, 'storage', logo)), [String(logo)]);
        check('logo caricato: in cima alla barra', (s.barraImg || '').startsWith('/marchio/logo?v='), [String(s.barraImg)]);
        check('logo caricato: è la favicon, finché non ce n\'è una', s.icone.length > 0 && s.icone.every((h) => h === s.barraImg), [s.icone.join(', ')]);
        const risposta = await anonimo.request.get(BASE + '/marchio/logo');
        check('il logo si apre senza accesso, come PNG con nosniff',
            risposta.status() === 200 && risposta.headers()['content-type'] === 'image/png' && risposta.headers()['x-content-type-options'] === 'nosniff', [String(risposta.status())]);
        await anonimo.goto(BASE + '/login');
        const a = await stato(anonimo);
        check('logo caricato: nella pagina di accesso', a.sceneImg === s.barraImg || (await anonimo.$$eval('img', (i) => i.map((x) => x.getAttribute('src')))).includes(s.barraImg), [JSON.stringify(a)]);

        s = await carica(page, 'favicon', img('favicon.png'));
        check('favicon caricata: è l\'icona della scheda', s.icone.length > 0 && s.icone.every((h) => h.startsWith('/marchio/favicon?v=')), [s.icone.join(', ')]);

        const salvaNome = async (valore) => {
            await page.goto(BASE + '/admin/settings/aspetto');
            if (await page.$('form.aspetto-modulo input[name="nome"]') !== null) {
                await page.fill('form.aspetto-modulo input[name="nome"]', valore);
                await page.click('form.aspetto-modulo .form-actions button.btn-primary');
                await page.waitForLoadState('networkidle');
            }
        };
        await salvaNome(NOME);
        s = await stato(page);
        check('nome salvato: in cima alla barra e nel titolo della scheda', s.barraNome === NOME && s.titolo.endsWith(' · ' + NOME), [JSON.stringify(s)]);
        await anonimo.goto(BASE + '/login');
        const b = await stato(anonimo);
        // Tranne la riga in fondo (07/12): li' «Pistacchio LMS» e' il
        // programma, e resta.
        const testo = await anonimo.evaluate(() => {
            const copia = document.body.cloneNode(true);
            copia.querySelectorAll('.piede-piattaforma').forEach((p) => p.remove());
            return copia.textContent;
        });
        check('nome salvato: nella pagina di accesso e nel titolo della sua scheda', testo.includes(NOME) && !testo.includes('Pistacchio LMS') && b.titolo.endsWith(' · ' + NOME), [JSON.stringify(b)]);
        const certificato = php('error_reporting(0); $fullName = "Mario Rossi"; $courseTitle = "Corso"; $code = "PST-0000"; $issuedAt = new DateTimeImmutable("2026-12-06 10:00:00"); $verifyUrl = "x";'
            + ' ob_start(); require "app/Views/certificates/template.php"; echo ob_get_clean();');
        check('nome e logo nel certificato', certificato.includes(NOME) && certificato.includes('data:image/png;base64,') && !certificato.includes('Pistacchio LMS'));
        const email = JSON.parse(php('echo json_encode(App\\Core\\Mail\\Modelli::variabiliComuni("Mario")["{piattaforma}"]);'));
        check('{piattaforma} nelle email vale il nome', email === NOME, [email]);
        const conPiattaforma = php('$n = []; foreach (App\\Core\\Mail\\Modelli::elenco() as $k => $v) { if (str_contains(implode(" ", $v["predefinito"]), "{piattaforma}")) { $n[] = $k; } }'
            + ' if (str_contains(App\\Core\\Mail\\Modelli::CHIUSURA_PREDEFINITA, "{piattaforma}")) { $n[] = "chiusura"; } echo implode(",", $n);');
        check('nessuna email predefinita usa {piattaforma}', conPiattaforma === '', [conPiattaforma]);

        await salvaNome('Pistacchio LMS');
        check('nome salvato uguale al predefinito: non si salva', vuoto(leggi('BRAND_NAME')), [String(leggi('BRAND_NAME'))]);

        const fileLogo = path.join(RADICE, 'storage', String(leggi('BRAND_LOGO') || 'nessuno'));
        await page.goto(BASE + '/admin/settings/aspetto');
        const pulsanti = await page.$$eval('#marchio button', (bb) => bb.map((x) => x.textContent.trim()).filter((t) => t.includes('Rimuovi')));
        check('con le immagini caricate ci sono «Rimuovi il logo» e «Rimuovi la favicon»', JSON.stringify(pulsanti) === '["Rimuovi il logo","Rimuovi la favicon"]', [pulsanti.join(', ')]);
        if (pulsanti.includes('Rimuovi il logo')) {
            await page.click('button[form="marchio-logo-elimina"]');
            await page.waitForLoadState('networkidle');
        }
        s = await stato(page);
        check('«Rimuovi il logo»: torna il fiore, e il file è cancellato', s.barraImg === '/assets/img/pistacchio.png' && vuoto(leggi('BRAND_LOGO')) && !fs.existsSync(fileLogo), [JSON.stringify(s)]);
        if (pulsanti.includes('Rimuovi la favicon')) {
            await page.click('button[form="marchio-favicon-elimina"]');
            await page.waitForLoadState('networkidle');
        }
        s = await stato(page);
        check('«Rimuovi la favicon»: tornano le icone di Pistacchio', s.icone.includes('/favicon.ico') && vuoto(leggi('BRAND_FAVICON')), [s.icone.join(', ')]);
    } finally {
        for (const k of ['BRAND_LOGO', 'BRAND_FAVICON']) {
            const v = leggi(k);
            if (!vuoto(v) && v !== prima[k] && v.startsWith('marchio/')) {
                fs.rmSync(path.join(RADICE, 'storage', v), { force: true });
            }
        }
        CHIAVI.forEach((k) => rimetti(k, prima[k]));
        fs.rmSync(CARTELLA, { recursive: true, force: true });
        await browser.close();
    }

    console.log(`\n${ok} superati, ${fail} falliti`);
    process.exit(fail === 0 ? 0 : 1);
})();
