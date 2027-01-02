/**
 * «Segna come completata» e il video di Bunny (02/01/2027, Alessandro): si
 * accende quando il video scorre, non quando si tocca la copertina, perche'
 * Safari su iPhone non lo fa partire da solo. Se il lettore tace, dopo 10
 * secondi si accende lo stesso. La frase sta sotto il pulsante.
 * E la pagina dell'incontro: da quando si entra, e che cosa si trova.
 *
 * Il lettore e' finto: una pagina al posto di quella di Bunny, che manda gli
 * stessi avvisi (protocollo player.js). Crea un corso, un gruppo e due
 * incontri; alla fine toglie tutto.
 *
 * Esecuzione:  node tests/video_scorre.js   (server di sviluppo acceso,
 * semina dei permessi fatta: entra come stud@test.it e admin@test.it)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[video-scorre]';

// Il lettore finto: «pronto», il primo secondo a video fermo, e poi il tempo
// che avanza solo quando si preme il suo play.
const LETTORE = `<button id="play">Play</button><button id="guasto">Guasto</button><script>
    var ascolta = {};
    function manda(evento, valore) {
        parent.postMessage(JSON.stringify({ context: 'player.js', version: '0.0.11', event: evento, value: valore, listener: ascolta[evento] }), '*');
    }
    addEventListener('message', function (e) {
        var d = JSON.parse(e.data);
        if (d.method === 'addEventListener') {
            ascolta[d.value] = d.listener;
            if (d.value === 'timeupdate') { manda('timeupdate', { seconds: 0, duration: 60 }); }
        }
    });
    var v = { src: location.href, events: ['ready', 'play', 'pause', 'ended', 'timeupdate', 'error'], methods: ['play', 'pause', 'addEventListener', 'removeEventListener'] };
    addEventListener('load', function () { setTimeout(function () { manda('ready', v); }, 50); });
    document.getElementById('play').onclick = function () { manda('timeupdate', { seconds: 0.25, duration: 60 }); };
    document.getElementById('guasto').onclick = function () { manda('error', { code: 2, msg: 'prova' }); };
</script>`;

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

const nuovo = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2)); echo $pdo->lastInsertId();', sql, ...a).trim();

function togli() {
    nuovo('DELETE FROM live_sessions WHERE title LIKE ?', MARCHIO + '%');
    nuovo('DELETE FROM `groups` WHERE name = ?', MARCHIO);
    nuovo('DELETE FROM courses WHERE title = ?', MARCHIO);
}

(async () => {
    togli();
    const corso = nuovo("INSERT INTO courses (title, slug, is_published, created_by) SELECT ?, 'video-scorre', 1, id FROM users WHERE email = 'admin@test.it'", MARCHIO);
    const modulo = nuovo("INSERT INTO modules (course_id, title, position) VALUES (?, 'Modulo', 0)", corso);
    const lezione = nuovo("INSERT INTO lessons (module_id, title, video_provider, video_ref, position) VALUES (?, 'Lezione', 'bunny', '00000000-0000-0000-0000-000000000000', 0)", modulo);
    nuovo("INSERT INTO enrollments (user_id, course_id) SELECT id, ? FROM users WHERE email = 'stud@test.it'", corso);
    const gruppo = nuovo('INSERT INTO `groups` (name) VALUES (?)', MARCHIO);
    nuovo("INSERT INTO group_members (group_id, user_id) SELECT ?, id FROM users WHERE email = 'stud@test.it'", gruppo);
    const incontro = (titolo, da, a) => nuovo("INSERT INTO live_sessions (title, starts_at, ends_at, group_id, meet_link, google_event_id, created_by) SELECT ?, " + da + ', ' + a + ", ?, 'https://meet.google.com/abc-defg-hij', 'prova', id FROM users WHERE email = 'admin@test.it'", MARCHIO + ' ' + titolo, gruppo);
    const anno = new Date().getFullYear() + 1;
    const futuro = incontro('futuro', `'${anno}-03-05 18:00:00'`, `'${anno}-03-05 19:00:00'`);
    const adesso = incontro('adesso', 'NOW() + INTERVAL 5 MINUTE', 'NOW() + INTERVAL 65 MINUTE');
    const concluso = incontro('concluso', 'NOW() - INTERVAL 2 DAY', 'NOW() - INTERVAL 47 HOUR');
    const browser = await chromium.launch();

    const entra = async (email) => {
        const ctx = await browser.newContext({ viewport: { width: 393, height: 760 } });
        const page = await ctx.newPage();
        await page.goto(BASE + '/login');
        await page.fill('input[name="email"]', email);
        await page.fill('input[name="password"]', PASSWORD);
        await page.click('form.auth-form button[type="submit"]');
        await page.waitForLoadState('networkidle');
        return page;
    };

    try {
        const page = await entra('stud@test.it');
        let pagina = LETTORE;
        await page.context().route(/mediadelivery\.net/, (r) => r.fulfill({ contentType: 'text/html', body: pagina }));
        const stato = () => page.evaluate(() => {
            const b = document.querySelector('[data-completa]');
            const h = document.querySelector('[data-avviso-completa]');
            return { spento: b.disabled, frase: h.hidden ? '' : h.textContent.trim(), sotto: h.hidden ? null : h.getBoundingClientRect().top >= b.getBoundingClientRect().bottom,
                allineata: h.hidden ? null : Math.abs(h.getBoundingClientRect().left - b.getBoundingClientRect().left) < 1 };
        });
        const apri = async () => {
            await page.evaluate(() => sessionStorage.clear());
            await page.goto(BASE + '/lessons/' + lezione);
        };
        const lettore = () => page.frameLocator('#lesson-video iframe');

        await apri();
        let s = await stato();
        check('la frase sta sotto il pulsante, allineata', s.spento && s.sotto && s.allineata && s.frase === 'Guarda il video per poter segnare la lezione come completata.', [JSON.stringify(s)]);
        await page.click('[data-avvia]');
        await page.waitForTimeout(1500);
        s = await stato();
        check('toccata la copertina, a video fermo il pulsante resta spento', s.spento && s.frase !== '', [JSON.stringify(s)]);
        await page.waitForTimeout(10000);
        s = await stato();
        check('e resta spento anche dopo dieci secondi: il lettore ha risposto', s.spento, [JSON.stringify(s)]);
        await lettore().locator('#play').click();
        await page.waitForTimeout(300);
        s = await stato();
        check('partito il video, si accende e la frase sparisce', !s.spento && s.frase === '', [JSON.stringify(s)]);
        await page.reload();
        s = await stato();
        check('ricaricata la pagina, resta acceso', !s.spento, [JSON.stringify(s)]);

        await apri();
        await page.click('[data-avvia]');
        await page.waitForTimeout(800);
        await lettore().locator('#guasto').click();
        await page.waitForTimeout(300);
        s = await stato();
        check('se il lettore segnala un errore, lo studente non resta bloccato', !s.spento, [JSON.stringify(s)]);

        pagina = 'niente';
        await apri();
        await page.click('[data-avvia]');
        await page.waitForTimeout(1000);
        const subito = await stato();
        await page.waitForTimeout(9800);
        s = await stato();
        check('se il lettore tace, si accende dopo dieci secondi', subito.spento && !s.spento, [JSON.stringify([subito, s])]);

        // La pagina dell'incontro
        const riquadro = async (p, id) => {
            await p.goto(BASE + '/live/' + id);
            return (await p.locator('section.card').first().innerText()).replace(/\s+/g, ' ').trim();
        };
        let t = await riquadro(page, futuro);
        check('incontro lontano: giorno e ora da cui si entra, e il calendario', t === 'Partecipa all’incontro Potrai entrare il 05/03/' + anno
            + ' dalle 17:45, 15 minuti prima dell’inizio. Torna su questa pagina: troverai il pulsante «Entra nella sessione». Aggiungi al calendario', [t]);
        const ics = await page.request.get(BASE + await page.getByRole('link', { name: 'Aggiungi al calendario' }).getAttribute('href').catch(() => '/manca'));
        check('il collegamento dà il file dell\'incontro', ics.status() === 200 && (await ics.text()).includes('BEGIN:VEVENT'), [String(ics.status())]);
        t = await riquadro(page, adesso);
        check('quando si può entrare: il pulsante, senza la frase su Google', t.startsWith('Partecipa all’incontro Entra nella sessione') && !t.includes('Google'), [t]);
        t = await riquadro(page, concluso);
        check('concluso, per chi non risulta entrato', t === 'Incontro concluso Non è più possibile entrare.', [t]);
        nuovo("INSERT INTO live_session_attendance (session_id, user_id, joined_at) SELECT ?, id, NOW() - INTERVAL 2 DAY FROM users WHERE email = 'stud@test.it'", concluso);
        t = await riquadro(page, concluso);
        check('concluso, per chi è entrato', t === 'Incontro concluso Non è più possibile entrare. Il tuo ingresso è stato registrato.', [t]);
        nuovo('UPDATE live_sessions SET meet_link = NULL WHERE id = ?', concluso);
        t = await riquadro(page, concluso);
        check('concluso senza link: lo stesso riquadro', t.startsWith('Incontro concluso Non è più possibile entrare.'), [t]);
        nuovo("UPDATE live_sessions SET meet_link = 'https://meet.google.com/abc-defg-hij' WHERE id = ?", concluso);

        const admin = await entra('admin@test.it');
        t = await riquadro(admin, futuro);
        check('chi organizza legge anche da dove viene il link', t.includes('Link creato da Google Calendar insieme all’evento.') && t.includes('Potrai entrare il') && !t.includes('Aggiungi al calendario'), [t]);
        t = await riquadro(admin, concluso);
        check('chi organizza, a incontro concluso: niente frase su Google', t === 'Incontro concluso Non è più possibile entrare.', [t]);
    } finally {
        await browser.close();
        togli();
    }

    console.log('\nTotale: ' + ok + ' superati, ' + fail + ' falliti');
    process.exit(fail === 0 ? 0 : 1);
})().catch((e) => {
    console.error(e);
    togli();
    process.exit(1);
});
