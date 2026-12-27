/**
 * Il codice identificativo dei gruppi (26/12, Alessandro): due «Giallo» di
 * edizioni diverse convivono con codici diversi, e lo staff li distingue.
 *
 * - dalla pagina: lo stesso nome si rifiuta senza codice o con lo stesso
 *   codice, si accetta con uno diverso; un codice fuori formato si rifiuta,
 *   nel browser e sul server; uno scritto nel formato di prima (26/12) si
 *   legge ancora e si corregge salvando;
 * - scrivendo si suggeriscono i codici gia' usati, al tutor solo i suoi, e la
 *   pagina e l'importazione dicono la misura massima;
 * - lo staff legge «nome · codice» in elenchi, menu, sessioni live, agenda e
 *   calendario, report e file scaricati; «Gruppi» si ordina per codice;
 * - **lo studente non legge il codice da nessuna parte**: pagine, calendario
 *   sottoscritto, i suoi dati, l'email dell'incontro;
 * - l'importazione mette lo studente nel «Giallo» giusto.
 *
 * Crea il suo corso, i gruppi, gli utenti e l'incontro, e alla fine li toglie.
 *
 * Esecuzione:  node tests/codice_gruppo.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const NOME = 'Giallo prova codice';
const UNO = 'Codice-Zeta-2026';
const DUE = 'Codice-Alfa-2027';
const TUTOR = 'codice-tutor@esempio.invalid';
const STUDENTE = 'codice-studente@esempio.invalid';
const IMPORTATO = 'codice-importato@esempio.invalid';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.forEach((d) => console.log('         · ' + (typeof d === 'string' ? d : JSON.stringify(d))));
    }
}

const php = (codice, ...argomenti) => execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
    + ' $db = App\\Core\\Database::connection();' + codice, '--', ...argomenti.map(String)], { cwd: RADICE, encoding: 'utf8' });

const togli = () => php(`
    $db->prepare("DELETE FROM live_sessions WHERE title = ?")->execute([$argv[1]]);
    $db->prepare("DELETE FROM courses WHERE title = ?")->execute([$argv[1]]);
    $db->prepare("DELETE FROM \`groups\` WHERE name IN (?, CONCAT(?, ' bis'))")->execute([$argv[1], $argv[1]]);
    $db->prepare("DELETE FROM users WHERE email IN (?, ?, ?)")->execute([$argv[2], $argv[3], $argv[4]]);
`, NOME, TUTOR, STUDENTE, IMPORTATO);

const gruppi = () => JSON.parse(php('$s = $db->prepare("SELECT id, code FROM `groups` WHERE name = ? ORDER BY id"); $s->execute([$argv[1]]); echo json_encode($s->fetchAll(PDO::FETCH_ASSOC));', NOME));

const utenti = () => JSON.parse(php(`
    $ids = [];
    foreach (['tutor' => $argv[1], 'studente' => $argv[2]] as $ruolo => $email) {
        $db->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at, name_display)
                      VALUES (?, ?, 'Prova', 'Codice', ?, 1, NOW(), NOW(), 'full')")->execute([$email, password_hash($argv[3], PASSWORD_DEFAULT), $ruolo]);
        $ids[$ruolo] = (int) $db->lastInsertId();
    }
    echo json_encode($ids);
`, TUTOR, STUDENTE, PASSWORD));

// Il corso, lo studente nel secondo gruppo, un incontro del gruppo senza corso, i due calendari.
const semina = (g, u) => JSON.parse(php(`
    [, $nome, $uno, $due, $tutor, $studente] = $argv;
    $admin = (int) $db->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $corso = App\\Models\\CourseModel::create($nome, 'prova-codice-' . time(), null, true, $admin);
    $m = App\\Models\\ModuleModel::create($corso, 'Primo');
    $db->prepare('UPDATE modules SET available_from = NOW() + INTERVAL 3 DAY WHERE id = ?')->execute([$m]);
    foreach ([$uno, $due] as $g) {
        App\\Models\\GroupModel::addCourse((int) $g, $corso);
        $db->prepare('UPDATE \`groups\` SET tutor_id = ? WHERE id = ?')->execute([$tutor, $g]);
    }
    App\\Models\\GroupModel::addMember((int) $due, (int) $studente);
    App\\Models\\EnrollmentModel::enroll((int) $studente, $corso, true);
    $db->prepare('UPDATE enrollments SET enrolled_at = NOW() - INTERVAL 40 DAY WHERE user_id = ?')->execute([$studente]);
    $db->prepare("INSERT INTO live_sessions (group_id, title, starts_at, ends_at, created_by) VALUES (?, ?, NOW() + INTERVAL 2 DAY, NOW() + INTERVAL 50 HOUR, ?)")->execute([$due, $nome, $admin]);
    $live = (int) $db->lastInsertId();
    // Uno gia' concluso, per il report dello studente.
    $db->prepare("INSERT INTO live_sessions (group_id, title, starts_at, ends_at, created_by) VALUES (?, ?, NOW() - INTERVAL 50 HOUR, NOW() - INTERVAL 2 DAY, ?)")->execute([$due, $nome, $admin]);
    $gruppoEmail = App\\Core\\Mail\\LiveSessionMail::variables(App\\Models\\LiveSessionModel::find($live))['{gruppo}'];
    $cal = [];
    foreach (['tutor' => $tutor, 'studente' => $studente] as $chi => $id) {
        App\\Models\\AgendaModel::rigeneraToken((int) $id);
        $s = $db->prepare('SELECT calendar_token FROM users WHERE id = ?');
        $s->execute([$id]);
        $cal[$chi] = (string) $s->fetchColumn();
    }
    echo json_encode(['corso' => $corso, 'live' => $live, 'cal' => $cal, 'email' => $gruppoEmail]);
`, NOME, g[0].id, g[1].id, u.tutor, u.studente));

async function entra(browser, email) {
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
    return page;
}

(async () => {
    togli();
    const browser = await chromium.launch();

    try {
        const u = utenti();
        const a = await entra(browser, 'admin@test.it');
        const crea = async (codice) => {
            await a.goto(BASE + '/admin/groups/create');
            await a.locator('#code').evaluate((e) => { e.removeAttribute('maxlength'); e.removeAttribute('pattern'); });
            await a.fill('#name', NOME);
            await a.fill('#code', codice);
            await a.click('.form-actions button[type="submit"]');
            await a.waitForLoadState('networkidle');
            return a.evaluate(() => ((document.querySelector('.alert-error') || {}).textContent || '').replace(/\s+/g, ' ').trim());
        };

        let e = await crea('  ' + UNO + ' ');
        check('il primo si crea, e il codice perde gli spazi ai lati', e === '' && gruppi()[0]?.code === UNO, [e, gruppi()]);
        e = await crea(UNO.toUpperCase());
        check('stesso nome e stesso codice: rifiutato', gruppi().length === 1 && e === `Esiste già un gruppo che si chiama «${NOME} · ${UNO}»: cambia il codice identificativo o scegli un nome diverso.`, [e]);
        const accettati = [];
        for (const codice of ['x'.repeat(41), 'Aurora_2027', 'Aurora 2027', 'Città2027', 'FSE/2027', '2027.1']) {
            e = await crea(codice);
            if (gruppi().length !== 1 || e !== 'Il codice identificativo può avere al massimo 40 caratteri: lettere senza accento, numeri e trattini, senza spazi.') accettati.push([codice, e]);
        }
        check('troppo lungo, con spazi, accenti o altri segni: rifiutato', accettati.length === 0, accettati);
        await a.goto(BASE + '/admin/groups/create');
        const browserDice = await a.locator('#code').evaluate((c) => ['Aurora 2027', 'Città', 'a/b', 'a_b', 'FSE-2027-b', 'x'.repeat(40), ''].map((v) => { c.value = v; return c.checkValidity(); }));
        check('il browser lo dice prima di mandare', JSON.stringify(browserDice) === '[false,false,false,false,true,true,true]', [browserDice]);
        e = await crea('');
        check('senza codice, accanto a uno che ce l\'ha: si crea', e === '' && gruppi().length === 2 && gruppi()[1].code === null, [e, gruppi()]);
        e = await crea('');
        check('un secondo senza codice: rifiutato', gruppi().length === 2 && e === `Esiste già un gruppo che si chiama «${NOME}»: aggiungi un codice identificativo o scegli un nome diverso.`, [e]);

        const secondo = gruppi()[1].id;
        await a.goto(BASE + `/admin/groups/${secondo}/edit`);
        await a.fill('#code', DUE);
        await a.locator('form', { has: a.locator('#code') }).locator('button[type="submit"]').click();
        await a.waitForLoadState('networkidle');
        check('il codice si aggiunge dalla scheda, che lo mostra nel titolo', gruppi()[1].code === DUE && (await a.locator('h1').innerText()) === `${NOME} · ${DUE}`, [gruppi(), await a.locator('h1').innerText()]);

        const g = gruppi();
        const S = semina(g, u);
        const intero = `${NOME} · ${DUE}`;

        // I codici suggeriti: quelli usati, ognuno una volta, maiuscole a parte.
        php('$db->prepare("INSERT INTO `groups` (name, code) VALUES (?, ?)")->execute([$argv[1], $argv[2]]);', NOME + ' bis', UNO.toUpperCase());
        // «Utenti»: il codice sotto il nome, il tutor sulla riga del suo gruppo.
        php('App\\Models\\GroupModel::addMember((int) $argv[1], (int) $argv[2]);', g[0].id, u.studente);
        await a.goto(BASE + '/admin/users');
        const coppie = await a.locator('tr', { hasText: STUDENTE }).evaluate((r) => [...r.querySelectorAll('[data-label="Gruppi"] > .cell-line')].map((c, i) =>
            [c.title, Math.abs(c.getBoundingClientRect().top - r.querySelectorAll('[data-label="Tutor"] > .cell-line')[i].getBoundingClientRect().top)]));
        check('in «Utenti» ogni tutor sta sulla riga del suo gruppo', coppie.length === 2 && coppie[0][0] === intero && coppie.every((c) => c[1] < 1), coppie);
        php('$db->prepare("DELETE FROM group_members WHERE group_id = ? AND user_id = ?")->execute([$argv[1], $argv[2]]);', g[0].id, u.studente);

        const suggeriti = async (page, url) => {
            await page.goto(BASE + url);
            return page.locator('#code').evaluate((c) => [...c.list.options].map((o) => o.value).filter((v) => /^codice[ -](zeta|alfa)/i.test(v)).map((v) => v.toLowerCase()));
        };
        const tutti = JSON.stringify([DUE, UNO].map((c) => c.toLowerCase()));
        let s1 = await suggeriti(a, '/admin/groups/create');
        let s2 = await suggeriti(a, `/admin/groups/${g[0].id}/edit`);
        check('il campo suggerisce i codici gia\' usati, ognuno una volta', JSON.stringify(s1) === tutti && JSON.stringify(s2) === tutti, [s1, s2]);
        php('$db->prepare("UPDATE `groups` SET code = ? WHERE name = ?")->execute([$argv[2], $argv[1]]);', NOME + ' bis', 'Codice-Zeta-altri');
        const st = await entra(browser, TUTOR);
        s1 = await suggeriti(st, `/admin/groups/${g[0].id}/edit`);
        check('al tutor solo quelli dei suoi gruppi', JSON.stringify(s1) === tutti, [s1]);
        // Un codice del 26/12, libero: si legge, non si suggerisce, si corregge salvando.
        php('$db->prepare("UPDATE `groups` SET code = ? WHERE name = ?")->execute([$argv[2], $argv[1]]);', NOME + ' bis', 'Codice Zeta di prima');
        s1 = await suggeriti(a, '/admin/groups/create');
        await a.goto(BASE + '/admin/groups');
        await a.locator('.gruppi-tabella tr', { hasText: 'Codice Zeta di prima' }).locator('a').first().click();
        await a.waitForLoadState('networkidle');
        const prima = [await a.locator('h1').innerText(), await a.locator('#code').evaluate((c) => c.checkValidity())];
        check('un codice nel formato di prima si legge, non si suggerisce, e salvando va corretto',
            JSON.stringify(s1) === tutti && prima[0] === `${NOME} bis · Codice Zeta di prima` && prima[1] === false, [s1, prima]);
        php('$db->prepare("DELETE FROM `groups` WHERE name = ?")->execute([$argv[1]]);', NOME + ' bis');
        const aiuto = (await a.locator('#code-aiuto').textContent()).trim();
        await a.goto(BASE + '/admin/users/importa');
        const nota = await a.locator('tr', { has: a.locator('code:text-is("codice identificativo")') }).locator('td').last().textContent();
        check('il formato sotto il campo e nella pagina dell\'importazione', aiuto.startsWith('Massimo 40 caratteri: lettere, numeri e trattini, senza spazi.') && nota.includes('Massimo 40 caratteri: lettere, numeri e trattini, senza spazi.'), [aiuto, nota]);

        // Lo staff: ogni pagina e ogni file con il nome del gruppo.
        const t = await entra(browser, TUTOR);
        const legge = async (page, url) => {
            const r = await page.context().request.get(BASE + url);
            const testo = (await r.text()).replace(/&middot;/g, '·');
            return r.status() === 200 ? testo : 'stato ' + r.status();
        };
        const mancano = [];
        for (const [page, url] of [
            [a, '/admin/users/' + u.studente + '/edit'], [a, '/admin/users'], [a, '/live'], [a, '/live/create'], [a, '/live/' + S.live], [a, '/agenda'],
            [a, `/admin/groups/${g[1].id}/courses/${S.corso}/date`], [a, '/admin/courses/' + S.corso + '/edit?da=scheda-gruppo&da_id=' + g[1].id],
            [a, '/gruppi/' + g[1].id], [a, '/reports/elenco/groups?cerca=' + encodeURIComponent(DUE)], [a, '/reports/elenco/live'], [a, '/reports/groups/' + g[1].id],
            [a, '/reports/live/' + S.live], [a, '/reports/students/' + u.studente + '?scheda=incontri'], [a, '/reports/students/' + u.studente + '/csv'], [a, '/reports/fermi'],
            [a, '/reports/fermi/csv'], [a, `/reports/courses/${S.corso}/griglia`], [a, '/tre-parole?corso=' + S.corso], [a, '/admin/users/importa'],
            [t, '/admin/groups'], [t, '/live'], [t, '/agenda'], [t, '/reports/elenco/groups'], [t, '/calendario/' + S.cal.tutor + '.ics'],
        ]) {
            // In «Gruppi» il codice ha la sua colonna; il calendario va a capo ogni 75 byte.
            const testo = (await legge(page, url)).replace(/\r\n /g, '');
            if (!testo.includes(url === '/admin/groups' ? DUE : intero)) {
                mancano.push(url + (testo.length < 20 ? ' (' + testo + ')' : ''));
            }
        }
        check('lo staff legge nome e codice in ogni pagina e file', mancano.length === 0, mancano);

        await a.goto(BASE + '/admin/groups?ordina=codice&verso=asc');
        const codici = (await a.locator('.gruppi-tabella td[data-label="Codice"]').allInnerTexts()).filter((c) => [UNO, DUE].includes(c));
        check('«Gruppi» si ordina per codice', JSON.stringify(codici) === JSON.stringify([DUE, UNO]), codici);

        // La finestra in cui la tabella e' larga appena piu' di 50 rem.
        const cornice = 1280 - await a.locator('.gruppi-tabella').evaluate((e) => e.clientWidth);
        for (const w of [1280, cornice + 802]) {
            await a.setViewportSize({ width: w, height: 900 });
            const m = await a.evaluate(() => {
                const t = document.querySelector('.gruppi-tabella');
                const file = [...t.querySelectorAll('td.row-actions')].map((c) => {
                    const y = [...c.children].map((x) => x.getBoundingClientRect()).map((q) => (q.top + q.bottom) / 2);
                    return Math.max(...y) - Math.min(...y);
                });
                return { comandi: Math.max(...file), esce: t.scrollWidth - t.clientWidth };
            });
            check(`a ${w} px i comandi di «Gruppi» stanno su una riga e la tabella non esce`, m.comandi < 4 && m.esce <= 0, [m]);
        }
        await a.setViewportSize({ width: 1280, height: 900 });

        // Quaranta caratteri che non possono andare a capo da soli.
        const INTERO = 'W'.repeat(40);
        php('$db->prepare("UPDATE `groups` SET code = ? WHERE id = ?")->execute([$argv[2], $argv[1]]);', g[1].id, INTERO);
        const escono = [];
        for (const w of [1280, cornice + 802, 375]) {
            await a.setViewportSize({ width: w, height: 900 });
            for (const url of ['/admin/groups', `/admin/groups/${g[1].id}/edit`, `/admin/groups/${g[1].id}/courses/${S.corso}/date`, '/gruppi/' + g[1].id, '/admin/users', `/admin/users/${u.studente}/edit`,
                '/live', '/live/' + S.live, '/live/create', '/agenda', '/reports/elenco/groups', '/reports/elenco/live', '/reports/groups/' + g[1].id, '/reports/live/' + S.live,
                '/reports/students/' + u.studente + '?scheda=incontri', '/reports/fermi', `/reports/courses/${S.corso}`, `/reports/courses/${S.corso}/griglia`, '/tre-parole?corso=' + S.corso, '/admin/users/importa']) {
                await a.goto(BASE + url);
                const m = await a.evaluate((codice) => {
                    const fuori = [];
                    const giro = document.createTreeWalker(document.querySelector('main') || document.body, NodeFilter.SHOW_TEXT);
                    while (giro.nextNode()) {
                        const p = giro.currentNode.parentElement;
                        if (!giro.currentNode.textContent.includes(codice) || p.closest('option, script, .sr-only') || getComputedStyle(p).textOverflow === 'ellipsis') continue;
                        const r = document.createRange();
                        r.selectNodeContents(giro.currentNode);
                        const scatola = (p.closest('td, th, .card, li') || document.documentElement).getBoundingClientRect();
                        if ([...r.getClientRects()].some((q) => q.width > 0 && (q.right > scatola.right + 1 || q.right > innerWidth + 1))) fuori.push(p.className || p.tagName);
                    }
                    return { pagina: document.documentElement.scrollWidth - innerWidth, fuori };
                }, INTERO);
                if (m.pagina > 0 || m.fuori.length > 0) escono.push([w, url, m]);
            }
        }
        check('un codice di 40 caratteri senza trattini non esce da nessuna parte', escono.length === 0, escono);
        await a.setViewportSize({ width: 375, height: 900 });
        await a.goto(BASE + `/reports/courses/${S.corso}/griglia`);
        const larga = await a.locator('.griglia-codice').first().evaluate((c) => c.closest('td').getBoundingClientRect().width);
        check('e nella Griglia non allarga la colonna', larga < 200, [larga]);
        php('$db->prepare("UPDATE `groups` SET code = ? WHERE id = ?")->execute([$argv[2], $argv[1]]);', g[1].id, DUE);
        await a.setViewportSize({ width: 1280, height: 900 });

        // Lo studente: mai.
        const s = await entra(browser, STUDENTE);
        const visti = [];
        const vuote = [];
        const pagine = ['/', '/profilo', '/live', '/live/' + S.live, '/agenda', '/gruppi/' + g[1].id, `/gruppi/${g[1].id}?corso=${S.corso}`, `/gruppi/${g[1].id}/domande-passate`,
            '/courses/' + S.corso, '/bacheca?corso=' + S.corso, '/calendario/' + S.cal.studente + '.ics'];
        for (const url of pagine) {
            const testo = await legge(s, url);
            if (testo.startsWith('stato ')) vuote.push(url + ' ' + testo);
            if (testo.replace(/\r\n /g, '').includes(DUE)) visti.push(url);
        }
        check('le pagine dello studente si aprono, e il gruppo c\'e\'', vuote.length === 0 && (await legge(s, '/gruppi/' + g[1].id)).includes('Gruppo ' + NOME), vuote);
        check('lo studente non legge il codice in nessuna pagina', visti.length === 0, visti);
        const fuori = php(`
            $utente = App\\Models\\UserModel::find((int) $argv[1]);
            echo json_encode([
                App\\Models\\DatiPersonaliModel::class => (static function () use ($argv) {
                    $out = [];
                    foreach ((new ReflectionClass(App\\Models\\DatiPersonaliModel::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
                        if ($m->isStatic() && $m->getNumberOfRequiredParameters() === 1) {
                            try { $out[$m->getName()] = $m->invoke(null, (int) $argv[1]); } catch (Throwable) { }
                        }
                    }
                    return $out;
                })(),
            ], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        `, u.studente);
        check('nemmeno nelle email dell\'incontro: {gruppo} e\' il nome', S.email === NOME, [S.email]);
        check('nemmeno nei dati che scarica', fuori.includes(NOME) && !fuori.includes(DUE), [fuori.slice(0, 200)]);

        // L'importazione.
        await a.goto(BASE + '/admin/users/importa');
        const csv = (codice) => ({ name: 'e.csv', mimeType: 'text/csv', buffer: Buffer.from(`email;nome;cognome;gruppo;codice identificativo\n${IMPORTATO};Prova;Importata;${NOME};${codice}\n`) });
        await a.setInputFiles('#file', csv(''));
        await a.click('.form-actions button[type="submit"]');
        await a.waitForLoadState('networkidle');
        let esito = await a.locator('td[data-label="Esito"]').innerText();
        check('importazione: senza codice la riga si ferma', esito.includes(`i gruppi «${NOME}» sono più di uno: indica il codice identificativo`), [esito]);
        await a.goto(BASE + '/admin/users/importa');
        await a.setInputFiles('#file', csv(UNO.toLowerCase()));
        await a.click('.form-actions button[type="submit"]');
        await a.waitForLoadState('networkidle');
        const anteprima = await a.locator('td[data-label="Gruppo"]').innerText();
        await a.click('.form-actions button[type="submit"]');
        await a.waitForLoadState('networkidle');
        const dove = JSON.parse(php('$q = $db->prepare("SELECT gm.group_id FROM group_members gm JOIN users u ON u.id = gm.user_id WHERE u.email = ?"); $q->execute([$argv[1]]); echo json_encode(array_map("intval", $q->fetchAll(PDO::FETCH_COLUMN)));', IMPORTATO));
        check('importazione: con il codice entra nel gruppo giusto', anteprima === `${NOME} · ${UNO}` && JSON.stringify(dove) === JSON.stringify([Number(g[0].id)]), [anteprima, dove]);

        // Il telefono.
        await a.setViewportSize({ width: 375, height: 800 });
        await a.goto(BASE + '/admin/groups');
        const righe = (await a.locator('.gruppi-riga-titolo').allInnerTexts()).filter((r) => r.startsWith(NOME));
        const scorre = await a.evaluate(() => document.documentElement.scrollWidth > innerWidth);
        check('sul telefono il codice sta accanto al nome, e niente scorre di lato', JSON.stringify(righe) === JSON.stringify([intero, `${NOME} · ${UNO}`]) && !scorre, [righe]);
    } finally {
        await browser.close();
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
