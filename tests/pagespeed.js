/**
 * I suggerimenti di PageSpeed Insights sulla pagina di accesso (12/12,
 * Alessandro).
 *
 * - logo, favicon e sfondo (indirizzi con `?v=`) restano nella cache del
 *   browser un anno, senza che il browser chieda se sono cambiati;
 * - lo stesso per fogli di stile e script: le regole stanno in
 *   `public/assets/css/.htaccess` e `public/assets/js/.htaccess` (il server
 *   di sviluppo non legge i `.htaccess`, quindi qui si controlla il file);
 * - la pagina di accesso ha un solo `<main>`, con dentro il modulo, in tutti
 *   e due gli aspetti (affiancato e guscio);
 * - la descrizione per i motori di ricerca (Aspetto, «Motori di ricerca»):
 *   si salva dal pannello, il contatore scala mentre si scrive, arriva nel `<meta name="description">` delle
 *   pagine di accesso (con gli a capo tolti e le virgolette al sicuro);
 *   vuota, il tag non c'e'; il riquadro ha le misure, l'interlinea e gli
 *   spazi di «Testi della presentazione», sul computer e sul telefono.
 *
 * Rimette com'erano il logo, l'aspetto e la descrizione.
 *
 * Esecuzione:  node tests/pagespeed.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const RADICE = path.join(__dirname, '..');
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const FRASE = 'Corsi online di benessere per ogni età. Ritrova equilibrio tra corpo e mente con Ente di prova. Scopri i percorsi e inizia oggi!';
const UN_ANNO = 'public, max-age=31536000, immutable';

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

/** Il contenuto del <meta name="description"> di /login, o null. */
async function descrizioneDiLogin() {
    const html = await (await fetch(BASE + '/login')).text();
    const testa = html.slice(0, html.indexOf('</head>'));
    const trovati = [...testa.matchAll(/<meta name="description" content="([^"]*)">/g)];

    return { quanti: trovati.length, testo: trovati.length ? trovati[0][1] : null };
}

/** Le misure di un riquadro di Aspetto, trovato dal titolo. */
const stiliRiquadro = (page, titolo) => page.evaluate((t) => {
    const d = [...document.querySelectorAll('details.aspetto-sezione')].find((x) => x.querySelector('h3')?.textContent.trim() === t);
    if (!d) {
        return null;
    }
    const st = (el) => {
        if (!el) {
            return null;
        }
        const c = getComputedStyle(el);
        return [c.fontSize, c.lineHeight, c.fontWeight, c.color, c.marginTop, c.marginBottom, c.paddingTop, c.paddingLeft, c.fontFamily].join(' | ');
    };
    const dc = getComputedStyle(d);
    return {
        riquadro: [dc.paddingTop, dc.paddingLeft, dc.borderTopWidth, dc.borderRadius, dc.backgroundColor, dc.marginBottom].join(' | '),
        titolo: st(d.querySelector('h3')),
        aiuto: st(d.querySelector(':scope > p.form-hint')),
        etichetta: st(d.querySelector('.campo-contato label')),
        contatore: st(d.querySelector('.quiz-open-count')),
        campo: st(d.querySelector('textarea')),
    };
}, titolo);

/** Dove sta il modulo rispetto ai <main> della pagina. */
function mainDellaPagina(html) {
    const aperti = (html.match(/<main[\s>]/g) || []).length;
    const inizio = html.search(/<main[\s>]/);
    const fine = html.indexOf('</main>');
    const modulo = html.indexOf('<form');

    return { aperti, moduloDentro: inizio >= 0 && modulo > inizio && modulo < fine };
}

(async () => {
    const logoPrima = leggi('BRAND_LOGO');
    const aspettoPrima = leggi('AUTH_LAYOUT');
    const descrizionePrima = leggi('AUTH_DESCRIPTION');
    const browser = await chromium.launch();
    let nostro = '';

    try {
        console.log('\nLogo: cache di un anno');
        nostro = php('$img = imagecreatetruecolor(64, 64);'
            + ' $tmp = tempnam(sys_get_temp_dir(), "logo"); imagepng($img, $tmp);'
            + ' echo App\\Core\\Marchio::disegna($tmp, filesize($tmp)); unlink($tmp);').trim();
        scrivi('BRAND_LOGO', nostro);
        const risposta = await fetch(BASE + '/marchio/logo?v=1');
        check('/marchio/logo risponde', risposta.status === 200, [String(risposta.status)]);
        check('Cache-Control: un anno, immutable', risposta.headers.get('cache-control') === UN_ANNO,
            [String(risposta.headers.get('cache-control'))]);

        console.log('\nFogli di stile e script: le regole del server');
        for (const cartella of ['css', 'js']) {
            const file = path.join(RADICE, 'public/assets', cartella, '.htaccess');
            const testo = fs.existsSync(file) ? fs.readFileSync(file, 'utf8') : '';
            check('public/assets/' + cartella + '/.htaccess: un anno, immutable',
                testo.includes('Header set Cache-Control "' + UN_ANNO + '"'));
        }

        for (const valore of ['affiancato', 'guscio']) {
            console.log('\nAccesso, aspetto ' + valore);
            scrivi('AUTH_LAYOUT', valore);
            const html = await (await fetch(BASE + '/login')).text();
            const m = mainDellaPagina(html);
            check('un solo <main>', m.aperti === 1, ['trovati: ' + m.aperti]);
            check('il modulo sta dentro <main>', m.moduloDentro);
        }

        console.log('\nDescrizione per i motori di ricerca');
        const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
        await page.goto(BASE + '/login');
        await page.fill('input[name=email]', 'admin@test.it');
        await page.fill('input[name=password]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);

        const salva = async (testo) => {
            await page.goto(BASE + '/admin/settings/aspetto');
            await page.fill('#AUTH_DESCRIPTION', testo);
            await Promise.all([page.waitForNavigation(), page.click('button.btn-primary:has-text("Salva")')]);
        };

        await salva(FRASE);
        check('salvata dal pannello', leggi('AUTH_DESCRIPTION') === FRASE, [leggi('AUTH_DESCRIPTION')]);
        let d = await descrizioneDiLogin();
        check('/login: un tag description con la frase', d.quanti === 1 && d.testo === FRASE, [JSON.stringify(d)]);
        await page.goto(BASE + '/admin/settings/aspetto');
        check('il campo la mostra', (await page.inputValue('#AUTH_DESCRIPTION')) === FRASE);
        check('il campo accetta al massimo 160 caratteri', (await page.getAttribute('#AUTH_DESCRIPTION', 'maxlength')) === '160');
        check('contatore: 32 caratteri rimasti', (await page.textContent('#AUTH_DESCRIPTION-resta')).trim() === '32 caratteri rimasti',
            [await page.textContent('#AUTH_DESCRIPTION-resta')]);
        check('contatore: sotto i 100 in evidenza, come gli altri', await page.$eval('#AUTH_DESCRIPTION-resta', (c) => c.classList.contains('quiz-open-count-basso')));
        await page.fill('#AUTH_DESCRIPTION', '');
        await page.type('#AUTH_DESCRIPTION', 'Corsi');
        check('contatore: scala mentre si scrive (155)', (await page.textContent('#AUTH_DESCRIPTION-resta')).trim() === '155 caratteri rimasti',
            [await page.textContent('#AUTH_DESCRIPTION-resta')]);

        for (const [nome, vp] of [['computer', { width: 1280, height: 900 }], ['telefono', { width: 390, height: 844 }]]) {
            await page.setViewportSize(vp);
            await page.goto(BASE + '/admin/settings/aspetto');
            // Con la frase restano 32 caratteri e il contatore e' «quasi
            // pieno» (in evidenza, come ovunque sotto i 100): a confronto
            // con l'altro va messo nello stato normale, a campo vuoto.
            await page.$eval('#AUTH_DESCRIPTION', (c) => { c.value = ''; c.dispatchEvent(new Event('input')); });
            const nuovo = await stiliRiquadro(page, 'Motori di ricerca');
            const accanto = await stiliRiquadro(page, 'Testi della presentazione');
            check(nome + ': c\'e\' il riquadro «Motori di ricerca»', nuovo !== null);
            for (const parte of ['riquadro', 'titolo', 'aiuto', 'etichetta', 'contatore', 'campo']) {
                check(nome + ': ' + parte + ' come in «Testi della presentazione»',
                    nuovo !== null && nuovo[parte] !== null && nuovo[parte] === accanto[parte],
                    ['nuovo:   ' + (nuovo && nuovo[parte]), 'accanto: ' + accanto[parte]]);
            }
        }
        await page.setViewportSize({ width: 1280, height: 900 });

        scrivi('AUTH_DESCRIPTION', 'Riga "una"\nriga <due>');
        d = await descrizioneDiLogin();
        check('a capo tolti, virgolette e < > al sicuro',
            d.testo === 'Riga &quot;una&quot; riga &lt;due&gt;', [JSON.stringify(d)]);

        await salva('');
        d = await descrizioneDiLogin();
        check('vuota: nessun tag description', d.quanti === 0, [JSON.stringify(d)]);
    } finally {
        await browser.close();
        scrivi('AUTH_DESCRIPTION', descrizionePrima);
        scrivi('BRAND_LOGO', logoPrima);
        scrivi('AUTH_LAYOUT', aspettoPrima);
        if (nostro !== '') {
            php('@unlink(App\\Core\\Upload::absolutePath($argv[1]));', nostro);
        }
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail === 0 ? 0 : 1);
})();
