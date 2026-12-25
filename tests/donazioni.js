/**
 * «Dona» (07/12, Alessandro): Impostazioni › Pagamenti › «Donazioni».
 *
 * - l'interruttore acceso senza link, o un link che non comincia con
 *   «https://», si rifiuta e non si salva niente della pagina;
 * - acceso, con il link: lo studente vede «Dona» in fondo al menu, con
 *   il link che si apre in una nuova scheda; tutor e Amministratore no;
 * - in fondo al corso completato il riquadro, con titolo e testo, e
 *   `{organizzazione}` diventato il nome; nel corso non completato no;
 * - il cuore si vede sempre: rosso nel menu, bianco come la scritta in
 *   fondo al corso (25/12), con ogni tavolozza;
 * - titolo e testo rimasti il predefinito non si salvano; cambiati, si
 *   vedono nel riquadro;
 * - spento, lo studente non vede ne' l'uno ne' l'altro.
 *
 * Alla fine rimette le impostazioni e l'iscrizione com'erano.
 *
 * Esecuzione:  node tests/donazioni.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const CHIAVI = ['DONAZIONI_ATTIVE', 'DONAZIONI_LINK', 'DONAZIONI_TITOLO', 'DONAZIONI_TESTO', 'PAYMENTS_ENABLED'];
const LINK = 'https://buy.stripe.com/test_dona';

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
const organizzazione = () => php('echo App\\Core\\Mail\\Modelli::organizzazione();');

/** Lo studente di prova e due suoi corsi: uno da completare, uno no. */
const corsi = () => JSON.parse(php('$s = $pdo->query("SELECT e.course_id, e.completed_at FROM enrollments e JOIN users u ON u.id = e.user_id'
    + ' WHERE u.email = \'stud@test.it\' ORDER BY e.course_id LIMIT 2"); echo json_encode($s->fetchAll(PDO::FETCH_ASSOC));'));
const completa = (corso, quando) => php('$pdo->prepare("UPDATE enrollments e JOIN users u ON u.id = e.user_id SET e.completed_at = ?'
    + ' WHERE u.email = \'stud@test.it\' AND e.course_id = ?")->execute([$argv[2] === "" ? null : $argv[2], (int) $argv[1]]);', corso, quando ?? '');

async function entra(browser, email, viewport = { width: 1280, height: 900 }) {
    const page = await (await browser.newContext({ viewport })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    return page;
}

/** Compila la sezione «Donazioni» e salva la pagina; restituisce gli avvisi. */
async function salva(page, { accese, link, titolo, testo }) {
    await page.goto(BASE + '/admin/settings/pagamenti');
    if (await page.locator('#donazioni').count() === 0) {
        return '(sezione assente)';
    }
    await page.setChecked('#donazioni-attive', accese);
    await page.fill('#donazioni-link', link);
    if (titolo !== undefined) await page.fill('#donazioni-titolo', titolo);
    if (testo !== undefined) await page.fill('#donazioni-testo', testo);
    await Promise.all([page.waitForNavigation(), page.click('form .form-actions button.btn-primary')]);
    return (await page.locator('.alert').allTextContents()).join(' ').replace(/\s+/g, ' ').trim();
}

/** Che cosa vede lo studente: il pulsante nel menu e il riquadro nel corso. */
async function vede(page, corso) {
    await page.goto(BASE + '/');
    const menu = await page.evaluate(() => {
        const a = document.querySelector('.sidebar .dona-menu a');
        return a ? { href: a.getAttribute('href'), target: a.target, testo: a.textContent.replace(/\s+/g, ' ').trim(),
            cuore: a.firstChild?.textContent === 'Dona' && a.children[0]?.matches('svg.icona-heart-fill')
                && getComputedStyle(a.children[0]).color === getComputedStyle(document.documentElement).getPropertyValue('--color-danger').trim().replace(/^#(..)(..)(..)$/, (m, r, g, b) => `rgb(${parseInt(r, 16)}, ${parseInt(g, 16)}, ${parseInt(b, 16)})`) } : null;
    });
    await page.goto(BASE + '/courses/' + corso);
    const riquadro = await page.evaluate(() => {
        const s = document.querySelector('.dona-corso');
        return s ? {
            titolo: s.querySelector('h2').textContent.trim(),
            testo: s.querySelector('p').textContent.trim(),
            href: s.querySelector('a').getAttribute('href'),
            target: s.querySelector('a').target,
            pulsante: s.querySelector('a').firstChild?.textContent === 'Dona' && !!s.querySelector('a > svg.icona-heart-fill.icona-cuore'),
            dopoModuli: s.previousElementSibling?.classList.contains('module-list') ?? false,
        } : null;
    });
    return { menu, riquadro };
}

/** Il contrasto fra il cuore e il pulsante, nel menu e in fondo al corso, con il colore di ogni tavolozza. */
async function contrastiDelCuore(page) {
    const tavolozze = JSON.parse(php('echo json_encode(array_map(fn ($t) => [$t["primary"], $t["hover"]], App\\Core\\Theme::TAVOLOZZE));'));
    const esiti = [];
    await page.addStyleTag({ content: '.btn { transition: none !important; }' });
    for (const [nome, [colore, passaggio]] of Object.entries(tavolozze)) {
        await page.evaluate(([c, h]) => {
            document.documentElement.style.setProperty('--color-primary', c);
            document.documentElement.style.setProperty('--color-primary-hover', h);
        }, [colore, passaggio]);
        for (const dove of ['.dona-menu', '.dona-corso']) {
            for (const sopra of [false, true]) {
                await (sopra ? page.hover(dove + ' a') : page.mouse.move(0, 0));
                esiti.push({ nome, dove, sopra, ...await page.evaluate((d) => {
                    const a = document.querySelector(d + ' a');
                    const cuore = getComputedStyle(a.querySelector('.icona-cuore')).color;
                    const luce = (rgb) => rgb.match(/[\d.]+/g).slice(0, 3).map((v) => v / 255)
                        .map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4))
                        .reduce((t, v, i) => t + v * [0.2126, 0.7152, 0.0722][i], 0);
                    const [l1, l2] = [luce(cuore), luce(getComputedStyle(a).backgroundColor)].sort((x, y) => y - x);
                    return { contrasto: Math.round((l1 + 0.05) / (l2 + 0.05) * 100) / 100, comeLaScritta: cuore === getComputedStyle(a).color };
                }, dove) });
            }
        }
    }
    return esiti;
}

(async () => {
    const prima = leggi();
    const [fatto, nonFatto] = corsi();
    const browser = await chromium.launch();

    try {
        scrivi({ PAYMENTS_ENABLED: prima.PAYMENTS_ENABLED ?? '0' });
        completa(fatto.course_id, '2026-12-01 10:00:00');
        completa(nonFatto.course_id, null);
        const admin = await entra(browser, 'admin@test.it');

        console.log('Le impostazioni');
        await admin.goto(BASE + '/admin/settings/pagamenti');
        const struttura = await admin.evaluate(() => {
            const s = document.querySelector('#donazioni');
            return s ? {
                titolo: s.querySelector('h2').textContent.trim(),
                dopo: s.previousElementSibling?.querySelector('h2')?.textContent.trim(),
                campi: [...s.querySelectorAll('label[for]')].map((l) => l.textContent.trim()),
                nelModulo: !!s.closest('form'),
            } : null;
        });
        check('«Donazioni» in fondo a Pagamenti, dopo «Stripe», nel modulo con lo stesso «Salva»',
            JSON.stringify(struttura) === JSON.stringify({ titolo: 'Donazioni', dopo: 'Stripe', campi: ['Link di Stripe per le donazioni', 'Titolo del riquadro', 'Testo del riquadro'], nelModulo: true }),
            [JSON.stringify(struttura)]);

        let avviso = await salva(admin, { accese: true, link: '' });
        check('acceso senza link: si rifiuta e non si salva niente',
            avviso.includes('Per accendere «Dona» serve il link di Stripe per le donazioni.') && (leggi().DONAZIONI_ATTIVE ?? '0') !== '1',
            [avviso, JSON.stringify(leggi())]);

        avviso = await salva(admin, { accese: false, link: 'buy.stripe.com/test_dona' });
        check('un link senza «https://» si rifiuta', avviso.includes('comincia con «https://»') && !leggi().DONAZIONI_LINK, [avviso]);

        avviso = await salva(admin, { accese: true, link: LINK });
        const salvate = leggi();
        check('acceso, con il link: si salva; titolo e testo predefiniti restano vuoti',
            avviso.includes('Impostazioni dei pagamenti salvate.') && salvate.DONAZIONI_ATTIVE === '1' && salvate.DONAZIONI_LINK === LINK
            && (salvate.DONAZIONI_TITOLO ?? '') === '' && (salvate.DONAZIONI_TESTO ?? '') === '',
            [avviso, JSON.stringify(salvate)]);

        console.log('Lo studente');
        const stud = await entra(browser, 'stud@test.it');
        let visto = await vede(stud, fatto.course_id);
        check('«Dona» in fondo al menu, con il cuore rosso subito dopo, verso il link, in una nuova scheda',
            visto.menu?.href === LINK && visto.menu.target === '_blank' && visto.menu.testo === 'Dona (si apre in una nuova scheda)'
            && visto.menu.cuore === true, [JSON.stringify(visto.menu)]);
        const nome = organizzazione();
        check('corso completato: il riquadro dopo l’ultimo modulo, con il nome al posto di {organizzazione}',
            JSON.stringify(visto.riquadro) === JSON.stringify({ titolo: 'Ti è stato utile questo corso?',
                testo: nome + ' è un’associazione senza scopo di lucro: con una donazione puoi aiutarla a proporre altri corsi.',
                href: LINK, target: '_blank', pulsante: true, dopoModuli: true }), [JSON.stringify(visto.riquadro)]);
        const cuori = await contrastiDelCuore(stud);
        check('il cuore si vede in tutte e due le posizioni, con ogni tavolozza, anche al passaggio del mouse (almeno 3:1)',
            cuori.length === 32 && cuori.every((c) => c.contrasto >= 3), cuori.filter((c) => c.contrasto < 3).map((c) => JSON.stringify(c)));
        check('in fondo al corso il cuore ha il colore della scritta', cuori.filter((c) => c.dove === '.dona-corso').every((c) => c.comeLaScritta));
        visto = await vede(stud, nonFatto.course_id);
        check('corso non completato: niente riquadro', visto.riquadro === null, [JSON.stringify(visto.riquadro)]);

        console.log('Lo staff');
        const tutor = await entra(browser, 'tutor1@test.it');
        await tutor.goto(BASE + '/');
        check('il tutor non vede «Dona»', await tutor.locator('.dona-menu').count() === 0);
        await admin.goto(BASE + '/');
        check('l’Amministratore non vede «Dona»', await admin.locator('.dona-menu').count() === 0);

        console.log('Titolo e testo cambiati');
        await salva(admin, { accese: true, link: LINK, titolo: 'Ti è piaciuto?', testo: 'Sostieni {organizzazione}.' });
        visto = await vede(stud, fatto.course_id);
        check('il riquadro usa titolo e testo salvati',
            visto.riquadro?.titolo === 'Ti è piaciuto?' && visto.riquadro.testo === 'Sostieni ' + nome + '.', [JSON.stringify(visto.riquadro)]);

        console.log('Spento');
        await salva(admin, { accese: false, link: LINK });
        visto = await vede(stud, fatto.course_id);
        check('spento: niente menu né riquadro, e il link resta salvato',
            visto.menu === null && visto.riquadro === null && leggi().DONAZIONI_LINK === LINK, [JSON.stringify(visto)]);
    } catch (e) {
        fail++;
        console.log('  FAIL ' + e.message);
    } finally {
        await browser.close();
        const ripristino = {};
        for (const k of CHIAVI) if (prima[k] !== undefined) ripristino[k] = prima[k];
        scrivi(ripristino);
        completa(fatto.course_id, fatto.completed_at);
        completa(nonFatto.course_id, nonFatto.completed_at);
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
