/**
 * Gli incontri di un modulo non ancora aperto si vedono (06/12, Alessandro).
 *
 * Prima lo studente non li vedeva affatto: l'incontro compariva in Agenda e
 * in «Sessioni live» solo il giorno in cui il modulo si apriva. Ora c'e',
 * senza collegamento e senza «Entra»:
 *
 * - Agenda, mese: la pillola a righe non e' un collegamento, e la legenda
 *   ha «Si apre con il rispettivo modulo» (variante B); al telefono il
 *   puntino e' un cerchietto vuoto;
 * - Agenda, elenco, e «Sessioni live»: il titolo non e' un collegamento e
 *   sotto c'e' «Si apre con il modulo <em>…</em> il gg/mm/aaaa alle h:mm»;
 * - la pagina dell'incontro e «Entra» restano chiusi (403), e la pagina
 *   dice quando si apre; il file .ics si scarica, senza il link Meet.
 *
 * Crea qui un corso «[incontri-chiusi]» con due moduli — uno aperto e uno
 * che si apre fra tre giorni alle 9:00 — un incontro per modulo e uno
 * studente, e li toglie alla fine.
 *
 * Esecuzione:  node tests/incontri_modulo_chiuso.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[incontri-chiusi]';
const EMAIL = 'studente@incontri-chiusi.invalid';
const MEET = 'https://meet.google.com/pro-vain-cnt';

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

const togli = () => php('$pdo->prepare("DELETE FROM courses WHERE title = ?")->execute([$argv[1]]);'
    + ' $pdo->prepare("DELETE FROM users WHERE email = ?")->execute([$argv[2]]);', MARCHIO, EMAIL);

function semina() {
    togli();
    return JSON.parse(php(`
        $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
        $pdo->prepare('INSERT INTO courses (title, slug, is_published, enrollment_mode, created_by) VALUES (?, ?, 1, "open", ?)')
            ->execute([$argv[1], 'incontri-chiusi-' . time(), $admin]);
        $corso = (int) $pdo->lastInsertId();
        $apertura = $pdo->query("SELECT DATE(NOW() + INTERVAL 3 DAY) + INTERVAL 9 HOUR")->fetchColumn();
        $modulo = static function (string $titolo, int $pos, ?string $da) use ($pdo, $corso): int {
            $pdo->prepare('INSERT INTO modules (course_id, title, position, available_from) VALUES (?, ?, ?, ?)')
                ->execute([$corso, $titolo, $pos, $da]);
            return (int) $pdo->lastInsertId();
        };
        $incontro = static function (int $m, string $titolo, string $inizio) use ($pdo, $admin, $argv): int {
            $pdo->prepare("INSERT INTO live_sessions (module_id, title, starts_at, ends_at, meet_link, created_by)
                           VALUES (?, ?, $inizio, $inizio + INTERVAL 1 HOUR, ?, ?)")->execute([$m, $titolo, $argv[3], $admin]);
            return (int) $pdo->lastInsertId();
        };
        $aperto = $incontro($modulo('Primi passi', 1, null), 'Incontro di avvio', 'NOW() + INTERVAL 2 DAY');
        $chiuso = $incontro($modulo('Ascolto attivo', 2, $apertura), 'Laboratorio di ascolto', 'DATE(NOW() + INTERVAL 5 DAY) + INTERVAL 17 HOUR');
        $pdo->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at, name_display)
                       VALUES (?, ?, 'Prova', 'Chiusi', 'studente', 1, NOW(), NOW(), 'full')")
            ->execute([$argv[2], password_hash($argv[4], PASSWORD_DEFAULT)]);
        $pdo->prepare('INSERT INTO enrollments (user_id, course_id) VALUES (?, ?)')->execute([(int) $pdo->lastInsertId(), $corso]);
        $mese = $pdo->query("SELECT DATE_FORMAT(DATE(NOW() + INTERVAL 5 DAY), '%Y-%m')")->fetchColumn();
        $a = new DateTimeImmutable($apertura);
        echo json_encode(['aperto' => $aperto, 'chiuso' => $chiuso, 'mese' => $mese,
            'frase' => 'Si apre con il modulo <em>Ascolto attivo</em> il ' . $a->format('d/m/Y') . ' alle ' . $a->format('G:i')]);
    `, MARCHIO, EMAIL, MEET, PASSWORD));
}

async function entra(browser, viewport) {
    const page = await (await browser.newContext({ viewport })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', EMAIL);
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    return page;
}

/** La voce di un incontro in un elenco (Agenda o «Sessioni live»). */
async function voce(page, titolo) {
    return page.evaluate((t) => {
        const li = [...document.querySelectorAll('li.agenda-voce')].find((l) => l.textContent.includes(t));
        if (!li) {
            return null;
        }
        const nota = li.querySelector('.agenda-cosa .nota');
        return {
            link: !!li.querySelector('.agenda-cosa > a'),
            titoloTesto: li.querySelector('.agenda-titolo-chiuso')?.textContent.trim() ?? null,
            nota: nota ? nota.innerHTML.trim() : null,
            entra: !!li.querySelector('a[href$="/join"]'),
            calendario: li.querySelector('a[href^="/agenda/evento/"]')?.getAttribute('href') ?? null,
        };
    }, titolo);
}

(async () => {
    const S = semina();
    const browser = await chromium.launch();

    try {
        console.log('Agenda, mese (computer)');
        let page = await entra(browser, { width: 1280, height: 900 });
        await page.goto(BASE + '/agenda?mese=' + S.mese);
        const mese = await page.evaluate(() => {
            const pillole = [...document.querySelectorAll('.agenda-griglia .agenda-pillola')];
            const chiusa = pillole.find((p) => p.textContent.includes('Laboratorio di ascolto'));
            const legenda = document.querySelector('.agenda-legenda .agenda-legenda-chiuso');
            return {
                tag: chiusa ? chiusa.tagName : null,
                classe: chiusa ? chiusa.classList.contains('agenda-chiuso') : false,
                righe: chiusa ? getComputedStyle(chiusa).backgroundImage.includes('repeating-linear-gradient') : false,
                legenda: legenda ? legenda.textContent.trim() : null,
                segno: !!legenda?.querySelector('.agenda-segno.agenda-chiuso'),
            };
        });
        check('la pillola dell\'incontro chiuso c\'è, a righe, e non è un collegamento',
            mese.tag === 'SPAN' && mese.classe && mese.righe, [JSON.stringify(mese)]);
        check('la legenda dice «Si apre con il rispettivo modulo», con il suo segno',
            mese.legenda === 'Si apre con il rispettivo modulo' && mese.segno, [JSON.stringify(mese)]);

        console.log('Agenda, elenco');
        await page.goto(BASE + '/agenda?vista=elenco');
        let v = await voce(page, 'Laboratorio di ascolto');
        check('l\'incontro chiuso c\'è, con il titolo senza collegamento',
            v !== null && !v.link && v.titoloTesto === 'Laboratorio di ascolto', [JSON.stringify(v)]);
        check('sotto il titolo: ' + S.frase.replace(/<\/?em>/g, '*'), v !== null && v.nota === S.frase, [JSON.stringify(v)]);
        check('niente «Entra», sì «Aggiungi al calendario»',
            v !== null && !v.entra && v.calendario === '/agenda/evento/' + S.chiuso + '.ics', [JSON.stringify(v)]);
        const aperto = await voce(page, 'Incontro di avvio');
        check('l\'incontro del modulo aperto resta un collegamento, senza la frase',
            aperto !== null && aperto.link && (aperto.nota === null || !aperto.nota.includes('Si apre')), [JSON.stringify(aperto)]);

        console.log('Sessioni live');
        await page.goto(BASE + '/live');
        v = await voce(page, 'Laboratorio di ascolto');
        check('l\'incontro chiuso c\'è, con il titolo senza collegamento e la stessa frase',
            v !== null && !v.link && v.nota === S.frase, [JSON.stringify(v)]);
        check('niente «Entra», sì «Aggiungi al calendario»',
            v !== null && !v.entra && v.calendario === '/agenda/evento/' + S.chiuso + '.ics', [JSON.stringify(v)]);

        console.log('Pagina, ingresso e calendario');
        let r = await page.goto(BASE + '/live/' + S.chiuso);
        const testo = await page.textContent('body');
        check('la pagina dell\'incontro resta chiusa e dice quando si apre',
            r.status() === 403 && testo.includes('Questo incontro si apre con il modulo Ascolto attivo il'),
            ['stato ' + r.status()]);
        r = await page.request.get(BASE + '/live/' + S.chiuso + '/join', { maxRedirects: 0 });
        check('«Entra» scritto a mano non porta a Meet', r.status() === 403, ['stato ' + r.status() + ' ' + (r.headers().location || '')]);
        r = await page.request.get(BASE + '/agenda/evento/' + S.chiuso + '.ics');
        const ics = await r.text();
        check('il file del calendario si scarica, senza il link Meet',
            r.status() === 200 && ics.includes('SUMMARY:Laboratorio di ascolto') && !ics.includes('meet.google.com'),
            ['stato ' + r.status()]);

        console.log('Agenda, mese (telefono)');
        page = await entra(browser, { width: 390, height: 844 });
        await page.goto(BASE + '/agenda?mese=' + S.mese);
        const tel = await page.evaluate(() => ({
            punto: (() => {
                const p = document.querySelector('.agenda-mini .agenda-punto.agenda-chiuso');
                return p ? getComputedStyle(p).backgroundColor : null;
            })(),
            pillola: [...document.querySelectorAll('.agenda-giorni .agenda-pillola.agenda-chiuso')].map((p) => p.tagName),
        }));
        check('il puntino è un cerchietto vuoto', tel.punto === 'rgba(0, 0, 0, 0)', [JSON.stringify(tel)]);
        check('nel giorno, la pillola a righe non è un collegamento',
            tel.pillola.length === 1 && tel.pillola[0] === 'SPAN', [JSON.stringify(tel)]);
    } finally {
        await browser.close();
        togli();
    }

    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail === 0 ? 0 : 1);
})();
