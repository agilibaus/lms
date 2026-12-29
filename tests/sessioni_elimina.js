/**
 * «Elimina» nella tabella di «Sessioni live» (06/12, Alessandro).
 *
 * Prima la tabella aveva solo «Modifica»: per eliminare un incontro bisognava
 * aprirlo. Ora:
 *
 * - accanto a «Modifica» c'e' «Elimina», per chi puo' modificare
 *   l'incontro (l'Amministratore tutti, il tutor quelli dei suoi gruppi);
 * - sul computer i due comandi stanno su una riga sola (29/12, Alessandro;
 *   prima uno sotto l'altro);
 *   nelle schede del telefono «Elimina» c'e' anche;
 * - la conferma e' «Eliminare questa sessione e le presenze registrate? Gli
 *   invitati riceveranno l'avviso di annullamento.», senza la seconda frase
 *   per un incontro concluso; la stessa nella pagina dell'incontro;
 * - rifiutata, l'incontro resta; accettata, se ne va.
 *
 * Crea qui due gruppi «[sessioni-elimina]» (di tutor1 e di tutor2) con i
 * loro incontri, e li toglie alla fine.
 *
 * Esecuzione:  node tests/sessioni_elimina.js   (server di sviluppo acceso, semina fatta)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[sessioni-elimina]';
const PRIMA = 'Eliminare questa sessione e le presenze registrate?';
const AVVISO = PRIMA + ' Gli invitati riceveranno l’avviso di annullamento.';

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

const togli = () => php('$pdo->prepare("DELETE ls FROM live_sessions ls JOIN `groups` g ON g.id = ls.group_id WHERE g.name LIKE ?")->execute([$argv[1] . "%"]);'
    + ' $pdo->prepare("DELETE FROM `groups` WHERE name LIKE ?")->execute([$argv[1] . "%"]);', MARCHIO);
const esiste = (id) => php('$s = $pdo->prepare("SELECT COUNT(*) FROM live_sessions WHERE id = ?"); $s->execute([$argv[1]]); echo $s->fetchColumn();', id).trim() === '1';

function semina() {
    togli();
    return JSON.parse(php(`
        $gruppo = static function (string $nome, string $tutor) use ($pdo): int {
            $pdo->prepare('INSERT INTO \`groups\` (name, tutor_id) VALUES (?, (SELECT id FROM users WHERE email = ?))')->execute([$nome, $tutor]);
            return (int) $pdo->lastInsertId();
        };
        $incontro = static function (int $g, string $titolo, string $inizio) use ($pdo): int {
            $pdo->prepare("INSERT INTO live_sessions (group_id, title, starts_at, ends_at, created_by)
                           VALUES (?, ?, $inizio, $inizio + INTERVAL 1 HOUR, (SELECT id FROM users WHERE email = 'admin@test.it'))")->execute([$g, $titolo]);
            return (int) $pdo->lastInsertId();
        };
        $suo = $gruppo($argv[1] . ' del tutor', 'tutor1@test.it');
        $altro = $gruppo($argv[1] . ' di un altro tutor', 'tutor2@test.it');
        echo json_encode([
            'futuro' => $incontro($suo, $argv[1] . ' futuro', 'NOW() + INTERVAL 3 DAY'),
            'concluso' => $incontro($suo, $argv[1] . ' concluso', 'NOW() - INTERVAL 3 DAY'),
            'altro' => $incontro($altro, $argv[1] . ' di un altro', 'NOW() + INTERVAL 4 DAY'),
        ]);
    `, MARCHIO));
}

async function entra(browser, email, viewport) {
    const page = await (await browser.newContext({ viewport })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    return page;
}

/** Il comando «Elimina» di un incontro nella tabella (o nelle schede). */
const comando = (page, id, dove) => page.evaluate(([id, dove]) => {
    const form = document.querySelector(dove + ' form[action="/live/' + id + '/delete"]');
    if (!form) {
        return null;
    }
    const td = form.closest('td');
    const modifica = td.querySelector('a[href="/live/' + id + '/edit"]');
    const visibile = form.getBoundingClientRect().width > 0;
    const a = modifica?.getBoundingClientRect();
    const b = form.querySelector('button').getBoundingClientRect();
    return {
        testo: form.querySelector('button').textContent.trim(),
        rosso: form.querySelector('button').classList.contains('link-btn-danger'),
        conferma: (form.getAttribute('onsubmit') || '').replace(/^return confirm\('|'\);$/g, ''),
        visibile,
        dopo: !!a && b.left > a.right && Math.abs((a.top + a.bottom) - (b.top + b.bottom)) < 4,
    };
}, [id, dove]);

(async () => {
    const S = semina();
    const browser = await chromium.launch();

    try {
        console.log('Amministratore, computer');
        let page = await entra(browser, 'admin@test.it', { width: 1280, height: 900 });
        await page.goto(BASE + '/live');
        let c = await comando(page, S.futuro, '.live-tabella');
        check('accanto a «Modifica» c\'è «Elimina», rosso, sulla stessa riga',
            c !== null && c.testo === 'Elimina' && c.rosso && c.visibile && c.dopo, [JSON.stringify(c)]);
        check('la conferma dice dell\'avviso di annullamento', c !== null && c.conferma === AVVISO, [JSON.stringify(c)]);
        c = await comando(page, S.concluso, '.live-tabella');
        check('per un incontro concluso c\'è anche, e la conferma non promette l\'avviso', c !== null && c.conferma === PRIMA, [JSON.stringify(c)]);
        c = await comando(page, S.altro, '.live-tabella');
        check('l\'Amministratore lo ha anche sugli incontri degli altri gruppi', c !== null, [JSON.stringify(c)]);

        await page.goto(BASE + '/live/' + S.futuro);
        const pagina = await page.evaluate((id) => (document.querySelector('form[action="/live/' + id + '/delete"]')?.getAttribute('onsubmit') || '')
            .replace(/^return confirm\('|'\);$/g, ''), S.futuro);
        check('nella pagina dell\'incontro la stessa conferma', pagina === AVVISO, [pagina]);

        await page.goto(BASE + '/live');
        if (await page.locator('.live-tabella form[action="/live/' + S.futuro + '/delete"] button').count() === 1) {
            let chiesto = '';
            page.once('dialog', (d) => { chiesto = d.message(); d.dismiss(); });
            await page.locator('.live-tabella form[action="/live/' + S.futuro + '/delete"] button').click();
            await page.waitForTimeout(500);
            check('rifiutata la conferma, l\'incontro resta', chiesto === AVVISO && esiste(S.futuro), [chiesto]);
            page.once('dialog', (d) => d.accept());
            await Promise.all([page.waitForNavigation(), page.locator('.live-tabella form[action="/live/' + S.futuro + '/delete"] button').click()]);
            const avviso = (await page.locator('.alert-success').allTextContents()).join(' ');
            check('accettata, l\'incontro se ne va e si torna a Sessioni live', !esiste(S.futuro) && new URL(page.url()).pathname === '/live'
                && avviso.includes('Sessione eliminata.'), [page.url(), avviso]);
        } else {
            check('rifiutata la conferma, l\'incontro resta', false, ['nessun «Elimina»']);
            check('accettata, l\'incontro se ne va e si torna a Sessioni live', false, ['nessun «Elimina»']);
        }
        await page.context().close();

        console.log('Telefono');
        page = await entra(browser, 'admin@test.it', { width: 390, height: 844 });
        await page.goto(BASE + '/live');
        c = await comando(page, S.concluso, '.live-schede');
        check('nelle schede c\'è «Elimina»', c !== null && c.visibile && c.testo === 'Elimina', [JSON.stringify(c)]);
        await page.context().close();

        console.log('Tutor');
        page = await entra(browser, 'tutor1@test.it', { width: 1280, height: 900 });
        await page.goto(BASE + '/live');
        c = await comando(page, S.concluso, '.live-tabella');
        check('il tutor ha «Elimina» sugli incontri dei suoi gruppi', c !== null && c.visibile, [JSON.stringify(c)]);
        c = await comando(page, S.altro, '.live-tabella');
        check('e non su quelli di un altro tutor', c === null, [JSON.stringify(c)]);
        await page.context().close();
    } finally {
        await browser.close();
        togli();
    }

    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail === 0 ? 0 : 1);
})();
