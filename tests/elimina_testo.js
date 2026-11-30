/**
 * «Elimina corso» ed «Elimina sessione» (30/11, Alessandro): la frase che dice
 * che cosa sparisce sta accanto al comando, a 0,92 rem come le altre frasi
 * esplicative (form-hint), come in «Elimina gruppo». Prima stava sopra, a
 * 0,8 rem (card-meta). Anche la variante spenta, bozza presso il supervisore.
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
        const frase = card.querySelector('.form-hint');
        const a = cmd.getBoundingClientRect();
        const b = frase?.getBoundingClientRect();
        return {
            testo: pulito(frase?.textContent),
            px: frase ? parseFloat(getComputedStyle(frase).fontSize) : 0,
            radice: parseFloat(getComputedStyle(document.documentElement).fontSize),
            accanto: !!b && b.left >= a.right && b.top < a.bottom,
            cardMeta: card.querySelectorAll('.card-meta').length,
        };
    }, comando);
}

(async () => {
    pulisci();
    const ids = JSON.parse(php('echo json_encode(['
        + '"corso" => (int) $pdo->query("SELECT id FROM courses ORDER BY id LIMIT 1")->fetchColumn(),'
        + '"live" => (int) $pdo->query("SELECT id FROM live_sessions ORDER BY id LIMIT 1")->fetchColumn(),'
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
            check(nome + ': accanto al comando', r.accanto);
            check(nome + ': niente card-meta nel riquadro', r.cardMeta === 0, [String(r.cardMeta)]);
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
