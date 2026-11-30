/**
 * «Elimina corso» ed «Elimina sessione» (30/11, Alessandro): la frase che dice
 * che cosa sparisce sta accanto al comando, a 0,92 rem come le altre frasi
 * esplicative (form-hint), come in «Elimina gruppo». Prima stava sopra, a
 * 0,8 rem (card-meta). Anche la variante spenta, bozza presso il supervisore.
 *
 * Frase e comando sulla stessa riga di testo (30/11, Alessandro): prima la
 * frase scendeva di 3,5 px, perche' la linea di base del comando era il
 * fondo dell'icona. Lo stesso in «Elimina gruppo» e «Elimina il questionario».
 *
 * Nella stessa pagina, «Benvenuto del tutor»: «MP3 o M4A, fino a 5 MB.»,
 * senza «: un minuto o due».
 *
 * Esecuzione:  node tests/elimina_testo.js   (server di sviluppo acceso; nel
 * database almeno un corso e una sessione live, che il test cerca e non
 * crea; la bozza presso il supervisore la crea e la toglie)
 */
'use strict';

const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) dettagli.slice(0, 8).forEach((d) => console.log('         · ' + d));
}

function php(corpo) {
    const codice = 'require "vendor/autoload.php"; require "config/config.php";'
        + '$pdo = \\App\\Core\\Database::connection();' + corpo;
    return execFileSync('php', ['-r', codice], { cwd: RADICE }).toString();
}

const pulisci = () => php("$pdo->exec(\"DELETE FROM courses WHERE title = '[elimina-testo] bozza'\");");

/** Il comando, la frase e la loro posizione nel riquadro dell'eliminazione. */
function riquadro(page, comando) {
    return page.evaluate((c) => {
        const pulito = (t) => (t || '').replace(/\s+/g, ' ').trim();
        const cmd = [...document.querySelectorAll('button, .comando-spento')]
            .find((b) => pulito(b.textContent) === c);
        if (!cmd) return null;
        const card = cmd.closest('.card');
        const frase = cmd.parentElement.querySelector('.form-hint');
        // Il primo carattere visibile: la sua cima, a parita' di carattere e
        // di misura, dice se le due righe di testo sono alla stessa altezza.
        const cima = (el) => {
            const w = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
            let t;
            while ((t = w.nextNode()) && !t.textContent.trim());
            const i = t.textContent.search(/\S/);
            const r = document.createRange();
            r.setStart(t, i); r.setEnd(t, i + 1);
            return r.getBoundingClientRect().top;
        };
        const a = cmd.getBoundingClientRect();
        const b = frase?.getBoundingClientRect();
        return {
            testo: pulito(frase?.textContent),
            px: frase ? parseFloat(getComputedStyle(frase).fontSize) : 0,
            pxComando: parseFloat(getComputedStyle(cmd).fontSize),
            radice: parseFloat(getComputedStyle(document.documentElement).fontSize),
            accanto: !!b && b.left >= a.right && b.top < a.bottom,
            cardMeta: card ? card.querySelectorAll('.card-meta').length : 0,
            scarto: frase ? Math.abs(cima(frase) - cima(cmd)) : 99,
        };
    }, comando);
}

(async () => {
    pulisci();
    const ids = JSON.parse(php('echo json_encode(['
        + '"corso" => (int) $pdo->query("SELECT id FROM courses ORDER BY id LIMIT 1")->fetchColumn(),'
        + '"live" => (int) $pdo->query("SELECT id FROM live_sessions ORDER BY id LIMIT 1")->fetchColumn(),'
        + '"gruppo" => (int) $pdo->query("SELECT id FROM `groups` ORDER BY id LIMIT 1")->fetchColumn(),'
        + '"quiz" => (int) $pdo->query("SELECT id FROM quizzes WHERE h5p_file IS NULL ORDER BY id LIMIT 1")->fetchColumn(),'
        + '"h5p" => (int) $pdo->query("SELECT id FROM quizzes WHERE h5p_file IS NOT NULL ORDER BY id LIMIT 1")->fetchColumn(),'
        + ']);'));
    const bozza = parseInt(php("$pdo->exec(\"INSERT INTO courses (title, slug, is_published, enrollment_mode, created_by, presso)"
        + " VALUES ('[elimina-testo] bozza', 'elimina-testo-bozza', 0, 'closed', 1, 'supervisore')\"); echo $pdo->lastInsertId();"), 10);

    const browser = await chromium.launch();
    try {
        const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', 'admin@test.it');
        await page.fill('input[name="password"]', PASSWORD);
        await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);

        const casi = [
            ['Elimina corso', '/admin/courses/' + ids.corso + '/edit', 'Elimina corso',
                'Vengono rimossi anche moduli, lezioni, questionari, tentativi, iscrizioni e certificati collegati.'],
            ['Elimina corso, spento (bozza presso il supervisore)', '/admin/courses/' + bozza + '/edit', 'Elimina corso',
                'Vengono rimossi anche moduli, lezioni, questionari, tentativi, iscrizioni e certificati collegati.'],
            ['Elimina sessione', '/live/' + ids.live, 'Elimina sessione',
                'Viene rimosso anche l’evento su Google Calendar, se collegato.'],
        ];
        for (const [nome, url, comando, attesa] of casi) {
            await page.goto(BASE + url);
            const r = await riquadro(page, comando);
            check(nome + ': il comando c’è', !!r);
            if (!r) continue;
            check(nome + ': la frase', r.testo === attesa, [r.testo]);
            check(nome + ': a 0,92 rem', Math.abs(r.px - 0.92 * r.radice) < 0.05, [r.px + 'px']);
            check(nome + ': anche il comando a 0,92 rem', Math.abs(r.pxComando - 0.92 * r.radice) < 0.05, [r.pxComando + 'px']);
            check(nome + ': accanto al comando', r.accanto);
            check(nome + ': niente card-meta nel riquadro', r.cardMeta === 0, [String(r.cardMeta)]);
            check(nome + ': frase e comando sulla stessa riga di testo', r.scarto < 0.5, [r.scarto.toFixed(2) + ' px']);
        }

        // Gli altri due riquadri con la frase accanto al comando.
        const altri = [['Elimina gruppo', '/admin/groups/' + ids.gruppo + '/edit', 'Elimina gruppo']];
        if (ids.quiz) altri.push(['Elimina il questionario', '/quizzes/' + ids.quiz + '/edit', 'Elimina il questionario']);
        if (ids.h5p) altri.push(['Elimina il questionario H5P', '/quizzes/' + ids.h5p + '/edit', 'Elimina il questionario']);
        for (const [nome, url, comando] of altri) {
            await page.goto(BASE + url);
            const r = await riquadro(page, comando);
            check(nome + ': frase e comando sulla stessa riga di testo', !!r && r.scarto < 0.5, [r ? r.scarto.toFixed(2) + ' px' : 'manca']);
        }

        await page.goto(BASE + '/admin/courses/' + ids.corso + '/edit');
        const corpo = await page.evaluate(() => document.body.textContent.replace(/\s+/g, ' '));
        check('Benvenuto del tutor: «MP3 o M4A, fino a N MB.»', /MP3 o M4A, fino a \d+ MB\./.test(corpo)
            && !corpo.includes('un minuto o due'));
    } finally {
        await browser.close();
        pulisci();
    }
    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail ? 1 : 0);
})();
