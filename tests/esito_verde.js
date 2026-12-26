/**
 * I colori dell'esito non cambiano con Aspetto (04/12, Alessandro): verde
 * per l'esito positivo, rosso per il negativo, grigio per il neutro, in ogni
 * tavolozza e con qualunque colore principale. Vale per le etichette
 * (`.badge`) e per i messaggi di esito positivo (`.alert-success`, come
 * «Salvato» in cima alla pagina). Dal 26/12 anche per il riquadro
 * dell'esito di un questionario, la frase dopo un questionario H5P e le
 * spunte di «fatto»: con il rosso un 100% sembrava un esito negativo.
 *
 * Prima la verde era la tinta tenue e il colore scurito della tavolozza: con
 * «Bordeaux» «Attivo» diventava bordeaux, quasi il rosso di «Disattivato».
 *
 * Per ogni tavolozza, e poi con un colore principale scelto a mano:
 *   - in Utenti, da Amministratore, l'etichetta vera «Attivo» e tre
 *     etichette di prova (verde, rossa, grigia) e un messaggio di prova;
 *   - nella verifica pubblica di un certificato, il messaggio vero
 *     «certificato valido».
 * I colori attesi sono quelli decisi, scritti qui: il verde e' quello della
 * tavolozza «Verde».
 *
 * Esecuzione:  node tests/esito_verde.js   (server di sviluppo acceso)
 *
 * Cambia tavolozza e colore principale, e alla fine rimette quelli che
 * c'erano.
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');

const ATTESI = {
    verde: 'rgb(234, 241, 236) / rgb(71, 105, 79)',
    rosso: 'rgb(254, 242, 242) / rgb(185, 28, 28)',
    grigio: 'rgb(231, 229, 228) / rgb(90, 85, 79)',
};

const TAVOLOZZE = ['verde', 'petrolio', 'ardesia', 'indaco', 'prugna', 'bordeaux', 'terracotta', 'ocra'];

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

const NESSUNO = '\x00';
const uno = (sql, ...a) => php('$s = $pdo->prepare($argv[1]); $s->execute(array_slice($argv, 2)); $v = $s->fetchColumn(); echo $v === false || $v === null ? "\\x00" : $v;', sql, ...a);
const esegui = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2));', sql, ...a);
const leggi = (chiave) => uno('SELECT setting_value FROM settings WHERE setting_key = ?', chiave);

function scrivi(chiave, valore) {
    if (valore === NESSUNO) {
        esegui('DELETE FROM settings WHERE setting_key = ?', chiave);
        return;
    }
    esegui('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', chiave, valore);
}

// Colori di un elemento: fondo / testo.
const coloriDi = (el) => {
    const c = getComputedStyle(el);
    return c.backgroundColor + ' / ' + c.color;
};

async function misuraUtenti(page) {
    await page.goto(BASE + '/admin/users');
    return page.evaluate((fn) => {
        const colori = new Function('return ' + fn)();
        const prova = (classe, tag = 'span') => {
            const e = document.createElement(tag);
            e.className = classe;
            e.textContent = 'Prova';
            document.querySelector('.main-content').append(e);
            const c = colori(e);
            e.remove();
            return c;
        };
        const attivo = [...document.querySelectorAll('.badge.badge-success')].find((b) => b.textContent.trim() === 'Attivo');
        return {
            attivo: attivo ? colori(attivo) : null,
            verde: prova('badge badge-success'),
            rosso: prova('badge badge-danger'),
            grigio: prova('badge'),
            messaggio: prova('alert alert-success', 'div'),
            superato: prova('result-panel result-passed', 'div'),
            nonSuperato: prova('result-panel result-failed', 'div'),
            // Senza fondo: conta il solo colore del testo.
            spunte: ['h5p-esito h5p-esito-superato', 'griglia-fatto', 'icona-fatta'].map((c) => prova(c).split(' / ')[1]),
        };
    }, coloriDi.toString());
}

async function misuraVerifica(page, codice) {
    await page.goto(BASE + '/verify/' + encodeURIComponent(codice));
    return page.evaluate((fn) => {
        const colori = new Function('return ' + fn)();
        const m = document.querySelector('.alert.alert-success');
        return m ? colori(m) : null;
    }, coloriDi.toString());
}

(async () => {
    const prima = { palette: leggi('THEME_PALETTE'), primario: leggi('THEME_PRIMARY') };
    const codice = uno('SELECT certificate_code FROM certificates WHERE revoked_at IS NULL ORDER BY id LIMIT 1');
    const browser = await chromium.launch();

    try {
        check('c\'e\' un certificato valido da verificare', codice !== NESSUNO);

        const page = await (await browser.newContext()).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await page.click('form.auth-form button[type="submit"]');
        await page.waitForLoadState('networkidle');

        const prove = TAVOLOZZE.map((t) => ({ nome: 'tavolozza ' + t, palette: t, primario: NESSUNO }));
        prove.push({ nome: 'colore principale #8A2E45', palette: 'verde', primario: '#8A2E45' });

        for (const p of prove) {
            scrivi('THEME_PALETTE', p.palette);
            scrivi('THEME_PRIMARY', p.primario);

            const u = await misuraUtenti(page);
            const v = codice === NESSUNO ? null : await misuraVerifica(page, codice);

            check(`${p.nome}: «Attivo» in Utenti e' verde`, u.attivo === ATTESI.verde, [String(u.attivo)]);
            check(`${p.nome}: l'etichetta verde e' verde`, u.verde === ATTESI.verde, [u.verde]);
            check(`${p.nome}: l'etichetta rossa e' rossa`, u.rosso === ATTESI.rosso, [u.rosso]);
            check(`${p.nome}: l'etichetta grigia e' grigia`, u.grigio === ATTESI.grigio, [u.grigio]);
            check(`${p.nome}: il messaggio di esito positivo e' verde`, u.messaggio === ATTESI.verde, [u.messaggio]);
            check(`${p.nome}: il riquadro «superato» e' verde, «non superato» rosso`, u.superato === ATTESI.verde && u.nonSuperato === ATTESI.rosso, [u.superato, u.nonSuperato]);
            check(`${p.nome}: la frase H5P «superato» e le spunte di «fatto» sono verdi`, u.spunte.every((c) => c === ATTESI.verde.split(' / ')[1]), u.spunte);
            check(`${p.nome}: «certificato valido» nella verifica pubblica e' verde`, v === ATTESI.verde, [String(v)]);
        }
    } finally {
        scrivi('THEME_PALETTE', prima.palette);
        scrivi('THEME_PRIMARY', prima.primario);
        await browser.close();
    }

    console.log(`\n${ok} superati, ${fail} falliti`);
    process.exit(fail === 0 ? 0 : 1);
})();
