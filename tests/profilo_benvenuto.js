/**
 * Il video di benvenuto nel profilo (18/12, Alessandro): un riquadro suo,
 * fatto come «Password», dopo «I miei gruppi»; solo per lo studente e solo
 * con un video configurato.
 *
 * COSA VERIFICA:
 *
 *   1. **Con il video**, lo studente ha il riquadro «Video di benvenuto»
 *      fra «I miei gruppi» e «Password», con la frase e il pulsante decisi,
 *      fatto come quello di «Password»; nessun collegamento al benvenuto
 *      fuori dai riquadri.
 *   2. **Lo staff** non ha il riquadro, nemmeno con il video.
 *   3. **Senza video** il riquadro non c'e'.
 *
 * Esecuzione:  node tests/profilo_benvenuto.js   (server di sviluppo acceso,
 * dopo `php tests/semina_permessi.php`)
 *
 * Il video si configura per la prova e alla fine le due impostazioni
 * tornano com'erano.
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const CHIAVI = ['WELCOME_VIDEO_PROVIDER', 'WELCOME_VIDEO_REF'];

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

// Le due impostazioni com'erano (null = assenti), e come rimetterle.
const leggi = () => JSON.parse(php('$s = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?"); $v = [];'
    + ' foreach (array_slice($argv, 1) as $k) { $s->execute([$k]); $x = $s->fetchColumn(); $v[$k] = $x === false ? null : $x; } echo json_encode($v);', ...CHIAVI));
function scrivi(valori) {
    for (const k of CHIAVI) {
        if (valori[k] === null) {
            php('$pdo->prepare("DELETE FROM settings WHERE setting_key = ?")->execute([$argv[1]]);', k);
        } else {
            php('$pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([$argv[1], $argv[2]]);', k, valori[k]);
        }
    }
}

async function profilo(browser, email) {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    await page.goto(BASE + '/profilo');
    const dati = await page.evaluate(() => {
        const riquadri = [...document.querySelectorAll('section.card')];
        const titolo = (c) => c.querySelector('h2')?.textContent.trim() ?? '';
        const video = riquadri.find((c) => titolo(c) === 'Video di benvenuto');
        const password = riquadri.find((c) => titolo(c) === 'Password');
        const forma = (c) => c ? [...c.children].map((e) => e.tagName + '.' + [...e.classList].join('.')
            + (e.querySelector('a') ? '>a.' + [...e.querySelector('a').classList].join('.') : '')) : null;
        const pulsante = video?.querySelector('a');
        return {
            titoli: riquadri.map(titolo),
            frase: video?.querySelector('p.riquadro-intro')?.textContent.trim() ?? null,
            pulsante: pulsante ? [pulsante.textContent.trim(), pulsante.getAttribute('href')] : null,
            formaVideo: forma(video),
            formaPassword: forma(password),
            fuori: [...document.querySelectorAll('a[href="/benvenuto"]')].filter((a) => !a.closest('section.card')).length,
        };
    });
    await ctx.close();
    return dati;
}

(async () => {
    const browser = await chromium.launch();
    const prima = leggi();

    try {
        scrivi({ WELCOME_VIDEO_PROVIDER: 'bunny', WELCOME_VIDEO_REF: 'prova-profilo-benvenuto' });

        console.log('1. Lo studente, con il video');
        const st = await profilo(browser, 'stud@test.it');
        const i = st.titoli.indexOf('Video di benvenuto');
        check('il riquadro «Video di benvenuto» c\'e\', fra «I miei gruppi» e «Password»', i > 0
            && st.titoli[i - 1] === 'I miei gruppi' && st.titoli[i + 1] === 'Password', [st.titoli.join(' | ')]);
        check('la frase decisa', st.frase === 'Il video che hai visto al primo accesso alla piattaforma.', [String(st.frase)]);
        check('il pulsante «Rivedi il video di benvenuto», verso il benvenuto', JSON.stringify(st.pulsante)
            === JSON.stringify(['Rivedi il video di benvenuto', '/benvenuto']), [JSON.stringify(st.pulsante)]);
        check('fatto come il riquadro «Password»', st.formaVideo !== null && JSON.stringify(st.formaVideo) === JSON.stringify(st.formaPassword),
            [JSON.stringify(st.formaVideo), JSON.stringify(st.formaPassword)]);
        check('nessun collegamento al benvenuto fuori dai riquadri', st.fuori === 0, [String(st.fuori)]);

        console.log('\n2. Lo staff, con il video');
        for (const email of ['admin@test.it', 'tutor1@test.it', 'assist@test.it']) {
            const s = await profilo(browser, email);
            check(email + ': nessun riquadro e nessun collegamento', !s.titoli.includes('Video di benvenuto') && s.fuori === 0, [s.titoli.join(' | ')]);
        }

        console.log('\n3. Senza video');
        scrivi({ WELCOME_VIDEO_PROVIDER: null, WELCOME_VIDEO_REF: null });
        const senza = await profilo(browser, 'stud@test.it');
        check('lo studente non ha il riquadro', !senza.titoli.includes('Video di benvenuto') && senza.fuori === 0, [senza.titoli.join(' | ')]);
    } finally {
        scrivi(prima);
        await browser.close();
    }

    console.log(`\nTotale: ${ok} superati, ${fail} falliti`);
    process.exit(fail === 0 ? 0 : 1);
})().catch((e) => {
    console.error(e);
    process.exit(1);
});
