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
 *   e due gli aspetti (affiancato e guscio).
 *
 * Rimette com'erano il logo e l'aspetto delle pagine di accesso.
 *
 * Esecuzione:  node tests/pagespeed.js   (server di sviluppo acceso)
 */
'use strict';

const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const RADICE = path.join(__dirname, '..');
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
    } finally {
        scrivi('BRAND_LOGO', logoPrima);
        scrivi('AUTH_LAYOUT', aspettoPrima);
        if (nostro !== '') {
            php('@unlink(App\\Core\\Upload::absolutePath($argv[1]));', nostro);
        }
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail === 0 ? 0 : 1);
})();
