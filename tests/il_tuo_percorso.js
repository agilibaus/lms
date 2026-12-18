/**
 * «Scarica il tuo percorso» (18/12, Alessandro): il riquadro Privacy del
 * profilo e lo scaricamento. Il contenuto del PDF lo prova
 * `tests/il_tuo_percorso_test.php`.
 *
 * COSA VERIFICA:
 *
 *   1. **Senza corsi** il pulsante non c'e', e l'indirizzo risponde 404.
 *   2. **Il riquadro Privacy**: tre blocchi nell'ordine deciso, ciascuno con
 *      il comando e sotto la sua frase, con i testi di Alessandro; la frase
 *      alla stessa distanza dal suo comando in tutti e tre (il pulsante e il
 *      collegamento rosso), i blocchi staccati di 24 px; la cancellazione con
 *      il cestino di «Rimuovi immagine». Sul computer e sul telefono.
 *   3. **Un corso**: arriva il PDF, con il nome del corso.
 *   4. **Piu' corsi**: arriva «Il tuo percorso.zip», con un PDF per corso.
 *   5. **Lo staff** riceve 403.
 *
 * Esecuzione:  node tests/il_tuo_percorso.js   (server di sviluppo acceso,
 * dopo `php tests/semina_permessi.php`)
 *
 * Lo studente di prova si crea e si toglie, con le sue iscrizioni.
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const fs = require('node:fs');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const STUDENTE = 'il-tuo-percorso@test.it';
const CORSO_A = '[prova-permessi] mondo A';
const CORSO_SENZA_GRUPPI = '[prova-permessi] un corso senza gruppi';

const FRASI = [
    ['Scarica i tuoi dati', 'Tutti i dati che Pistacchio conserva su di te, in un foglio di calcolo da aprire con Excel o con altre applicazioni.'],
    ['Scarica il tuo percorso', 'Il riepilogo di ogni corso: lezioni, incontri e risultati, un PDF per corso. È da leggere, non è un attestato.'],
    ['Chiedi la cancellazione dei tuoi dati', 'L’accesso si chiude subito e l’account viene cancellato entro un mese.'],
];

let ok = 0;
let CESTINO = '';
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

const valore = (sql, ...a) => php('$s = $pdo->prepare($argv[1]); $s->execute(array_slice($argv, 2)); echo $s->fetchColumn();', sql, ...a).trim();
const esegui = (sql, ...a) => php('$pdo->prepare($argv[1])->execute(array_slice($argv, 2));', sql, ...a);

function creaStudente() {
    esegui('DELETE FROM users WHERE email = ?', STUDENTE);
    php('App\\Models\\UserModel::create($argv[1], $argv[2], "Prova", "Percorso");', STUDENTE, PASSWORD);
    esegui("UPDATE users SET name_display = 'full', welcome_seen_at = NOW() WHERE email = ?", STUDENTE);
    return Number(valore('SELECT id FROM users WHERE email = ?', STUDENTE));
}

function iscrivi(uid, titolo) {
    esegui('INSERT INTO enrollments (user_id, course_id) SELECT ?, id FROM courses WHERE title = ?', uid, titolo);
}

async function entra(browser, email, opzioni = {}) {
    const ctx = await browser.newContext(opzioni);
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', PASSWORD);
    await page.click('form.auth-form button[type="submit"]');
    await page.waitForLoadState('networkidle');
    if (page.url().includes('/login')) {
        throw new Error('accesso non riuscito per ' + email);
    }
    return { ctx, page };
}

// Il riquadro Privacy: per ogni blocco il comando, la frase e le distanze.
// La distanza si misura da dove il comando finisce a vista (il bordo del
// pulsante, il fondo del testo del collegamento) alla cima del testo della
// frase.
const leggiRiquadro = (page) => page.evaluate(() => {
    const sezione = [...document.querySelectorAll('section.card')].find((c) => c.querySelector('h2')?.textContent.trim() === 'Privacy');
    if (!sezione) {
        return null;
    }
    const testo = (el) => {
        const r = document.createRange();
        r.selectNodeContents(el);
        const rs = [...r.getClientRects()];
        return { top: Math.min(...rs.map((x) => x.top)), bottom: Math.max(...rs.map((x) => x.bottom)) };
    };
    return [...sezione.querySelectorAll(':scope > .comando-con-frase')].map((b) => {
        const [comando, frase] = b.children;
        const fondo = comando.classList.contains('btn') ? comando.getBoundingClientRect().bottom : testo(comando).bottom;
        const dopo = b.nextElementSibling;
        return {
            comando: comando.textContent.trim(),
            frase: frase?.matches('p.form-hint') ? frase.textContent.trim() : null,
            figli: b.children.length,
            distanza: testo(frase).top - fondo,
            staccoDopo: dopo ? dopo.getBoundingClientRect().top - b.getBoundingClientRect().bottom : null,
        };
    });
});

async function scarica(page) {
    await page.goto(BASE + '/profilo');
    if (await page.locator('section.card a', { hasText: 'Scarica il tuo percorso' }).count() === 0) {
        return { nome: '(nessun pulsante «Scarica il tuo percorso»)', contenuto: Buffer.alloc(0), percorso: '' };
    }
    const [file] = await Promise.all([
        page.waitForEvent('download'),
        page.locator('section.card a', { hasText: 'Scarica il tuo percorso' }).click(),
    ]);
    return { nome: file.suggestedFilename(), contenuto: fs.readFileSync(await file.path()), percorso: await file.path() };
}

(async () => {
    const browser = await chromium.launch();
    let uid = 0;

    try {
        uid = creaStudente();
        CESTINO = php('echo App\\Core\\Icona::svg("trash3");');

        console.log('1. Senza corsi');
        const st = await entra(browser, STUDENTE);
        await st.page.goto(BASE + '/profilo');
        let blocchi = await leggiRiquadro(st.page);
        check('il riquadro c\'e\', senza «Scarica il tuo percorso»', blocchi !== null
            && JSON.stringify(blocchi.map((b) => b.comando)) === JSON.stringify([FRASI[0][0], FRASI[2][0]]), [JSON.stringify(blocchi)]);
        const vuoto = await st.page.request.get(BASE + '/profilo/il-tuo-percorso');
        check('l\'indirizzo risponde 404', vuoto.status() === 404, [String(vuoto.status())]);

        // Lo studente e' su un dispositivo alla volta (0570): gli accessi
        // del punto 2 chiudono questa sessione, e al punto 3 si rientra.
        await st.ctx.close();

        console.log('\n2. Il riquadro Privacy');
        iscrivi(uid, CORSO_A);
        for (const [nome, opzioni] of [['computer', { viewport: { width: 1280, height: 900 } }],
            ['telefono', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true }]]) {
            const v = await entra(browser, STUDENTE, opzioni);
            await v.page.goto(BASE + '/profilo');
            blocchi = await leggiRiquadro(v.page);
            check(`${nome}: tre blocchi nell'ordine deciso, comando e sotto la sua frase, con i testi decisi`, blocchi !== null
                && JSON.stringify(blocchi.map((b) => [b.comando, b.frase, b.figli])) === JSON.stringify(FRASI.map(([c, f]) => [c, f, 2])),
                [JSON.stringify(blocchi)]);
            const distanze = (blocchi || []).map((b) => b.distanza);
            check(`${nome}: la frase alla stessa distanza dal suo comando, pulsante o collegamento (entro 1 px)`,
                distanze.length === 3 && Math.max(...distanze) - Math.min(...distanze) <= 1, distanze.map((d) => d.toFixed(1)));
            // Il cestino (18/12): «Chiedi la cancellazione dei tuoi dati» ha la
            // stessa icona di «Rimuovi immagine», il cestino del vocabolario
            // (`Icona::svg('trash3')`), con la stessa classe.
            const icone = await v.page.evaluate((cestino) => {
                const t = document.createElement('template');
                t.innerHTML = cestino;
                const canc = [...document.querySelectorAll('a.link-btn-danger')].find((e) => e.textContent.includes('Chiedi la cancellazione dei tuoi dati'));
                return { uguale: canc?.querySelector('svg')?.innerHTML === t.content.querySelector('svg')?.innerHTML, classe: canc?.classList.contains('comando-con-icona') ?? false };
            }, CESTINO);
            check(`${nome}: la cancellazione ha il cestino, come «Rimuovi immagine»`, icone.uguale && icone.classe, [JSON.stringify(icone)]);
            check(`${nome}: i blocchi staccati di 24 px`, (blocchi || []).slice(0, 2).every((b) => Math.abs(b.staccoDopo - 24) < 0.5),
                (blocchi || []).map((b) => String(b.staccoDopo)));
            await v.ctx.close();
        }

        console.log('\n3. Un corso: il PDF');
        const st2 = await entra(browser, STUDENTE);
        const uno = await scarica(st2.page);
        check('il file ha il nome del corso', uno.nome === CORSO_A + '.pdf', [uno.nome]);
        check('…ed e\' un PDF', uno.contenuto.subarray(0, 5).toString() === '%PDF-', [uno.contenuto.subarray(0, 8).toString()]);

        console.log('\n4. Piu\' corsi: lo zip');
        iscrivi(uid, CORSO_SENZA_GRUPPI);
        const due = await scarica(st2.page);
        check('il file si chiama «Il tuo percorso.zip» ed e\' uno zip', due.nome === 'Il tuo percorso.zip'
            && due.contenuto.subarray(0, 2).toString() === 'PK', [due.nome]);
        const dentro = due.percorso === '' ? '[[],[]]' : php('$z = new ZipArchive(); $z->open($argv[1]); $n = []; for ($i = 0; $i < $z->numFiles; $i++) { $n[] = $z->getNameIndex($i); $c[] = substr((string) $z->getFromIndex($i), 0, 5); } sort($n); echo json_encode([$n, array_unique($c)]);', due.percorso);
        const [nomi, inizi] = JSON.parse(dentro);
        check('dentro, un PDF per corso con il nome del corso', JSON.stringify(nomi) === JSON.stringify([CORSO_A + '.pdf', CORSO_SENZA_GRUPPI + '.pdf'].sort())
            && JSON.stringify(Object.values(inizi)) === JSON.stringify(['%PDF-']), [dentro]);
        await st2.ctx.close();

        console.log('\n5. Lo staff');
        const admin = await entra(browser, 'admin@test.it');
        const negato = await admin.page.request.get(BASE + '/profilo/il-tuo-percorso');
        check('l\'Amministratore riceve 403', negato.status() === 403, [String(negato.status())]);
        await admin.ctx.close();
    } finally {
        esegui('DELETE FROM users WHERE email = ?', STUDENTE);
        await browser.close();
    }

    console.log(`\nTotale: ${ok} superati, ${fail} falliti`);
    process.exit(fail === 0 ? 0 : 1);
})().catch((e) => {
    console.error(e);
    try { esegui('DELETE FROM users WHERE email = ?', STUDENTE); } catch (_) { /* gia' tolto */ }
    process.exit(1);
});
