/**
 * Anteprima dell'immagine scelta, prima di salvare (14/12, Alessandro):
 * public/assets/js/anteprima-immagine.js.
 *
 * Negli otto punti di caricamento (profilo, scheda utente, gruppo,
 * copertina del corso, logo, favicon e sfondo in Aspetto, firma
 * dell'attestato):
 *   - scelta un'immagine, compare nel posto di quella finale, con la sua
 *     forma, insieme alla frase «Anteprima: …»; le iniziali o «Immagine
 *     attuale:» spariscono; la frase sta subito sotto il campo, in tutti
 *     gli otto punti, in verde e grassetto;
 *   - tolta l'immagine (o premuto «Annulla» nella copertina), torna tutto
 *     com'era;
 *   - un file troppo pesante o di un formato non accettato: errore sotto il
 *     campo, campo vuoto, nessuna anteprima.
 * Sul telefono: l'anteprima non esce dal riquadro.
 *
 * Non salva niente: nessun dato da togliere.
 *
 * Esecuzione:  node tests/anteprima_immagine.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettagli = []) {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta);
    if (!condizione) {
        dettagli.forEach((d) => console.log('         · ' + d));
    }
}

function php(codice) {
    return execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
        + ' $pdo = App\\Core\\Database::connection();' + codice], { cwd: RADICE, encoding: 'utf8' });
}

// Un PNG vero di 2×1 pixel (rettangolare, come una foto): lo genera PHP.
const PNG = Buffer.from(php('$i = imagecreatetruecolor(40, 20); ob_start(); imagepng($i); echo base64_encode(ob_get_clean());'), 'base64');
const immagine = { name: 'foto.png', mimeType: 'image/png', buffer: PNG };

async function entra(browser, viewport, email) {
    const ctx = await browser.newContext({ viewport });
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type=submit]')]);
    return page;
}

/** Il posto dell'anteprima, la frase e gli elementi che spariscono. */
const stato = (page, id) => page.evaluate((id) => {
    const posto = document.querySelector('img[data-anteprima-di="' + id + '"]');
    const visibile = (e) => e.getClientRects().length > 0;
    const r = posto.getBoundingClientRect();
    const input = document.getElementById(id);
    const errore = document.getElementById(id + '-errore');
    return {
        src: posto.getAttribute('src'),
        caricata: posto.complete && posto.naturalWidth > 0,
        visibile: visibile(posto) || !!posto.closest('[data-foto-field]') && !posto.hidden,
        larghezza: r.width,
        dentro: r.right <= document.documentElement.clientWidth + 0.5,
        frase: [...document.querySelectorAll('[data-anteprima-mostra="' + id + '"]')]
            .filter((e) => !e.hidden).map((e) => e.textContent.trim()).filter((t) => t !== '').join('|'),
        nascosti: [...document.querySelectorAll('[data-anteprima-nascondi="' + id + '"]')].filter((e) => e.hidden).length,
        daNascondere: document.querySelectorAll('[data-anteprima-nascondi="' + id + '"]').length,
        file: input.files.length,
        // La frase subito dopo il campo (nel profilo, dopo la riga del campo
        // con il suo pulsante).
        sottoIlCampo: [...document.querySelectorAll('p.form-hint[data-anteprima-mostra="' + id + '"]')]
            .every((p) => p.previousElementSibling === (input.closest('.form-inline') || input)),
        // In evidenza: verde dei pulsanti e grassetto, non grigia come le
        // indicazioni.
        evidenza: [...document.querySelectorAll('p.form-hint[data-anteprima-mostra="' + id + '"]')]
            .every((p) => { const s = getComputedStyle(p);
                return s.color === 'rgb(79, 114, 86)' && Number(s.fontWeight) >= 600; }),
        errore: errore ? errore.textContent : '',
        invalido: input.getAttribute('aria-invalid') === 'true'
            && (input.getAttribute('aria-describedby') || '').includes(id + '-errore'),
    };
}, id);

async function prova(page, nome, id, frase, telefono) {
    const prima = await stato(page, id);
    check(nome + ': prima della scelta, nessuna frase', prima.frase === '', [JSON.stringify(prima)]);

    await page.setInputFiles('#' + id, immagine);
    await page.waitForFunction((id) => {
        const p = document.querySelector('img[data-anteprima-di="' + id + '"]');
        return p.complete && p.naturalWidth > 0 && (p.getAttribute('src') || '').startsWith('blob:');
    }, id, { timeout: 3000 }).catch(() => {});
    const dopo = await stato(page, id);
    check(nome + ': l\'anteprima nel posto dell\'immagine, con la frase',
        (dopo.src || '').startsWith('blob:') && dopo.caricata && dopo.visibile && dopo.frase === frase
            && dopo.nascosti === dopo.daNascondere && dopo.file === 1 && dopo.sottoIlCampo && dopo.evidenza,
        [JSON.stringify(dopo)]);
    if (telefono) {
        check(nome + ' (telefono): l\'anteprima non esce dallo schermo', dopo.dentro && dopo.larghezza > 0, [JSON.stringify(dopo)]);
        return;
    }
    if (prima.visibile && prima.larghezza > 0) {
        check(nome + ': stessa forma dell\'immagine di prima', Math.abs(dopo.larghezza - prima.larghezza) < 1,
            [prima.larghezza + ' → ' + dopo.larghezza]);
    }

    await page.setInputFiles('#' + id, []);
    const tolta = await stato(page, id);
    check(nome + ': tolta l\'immagine, torna tutto com\'era',
        tolta.src === prima.src && tolta.frase === '' && tolta.nascosti === 0 && tolta.visibile === prima.visibile,
        [JSON.stringify(prima), JSON.stringify(tolta)]);
}

async function pesante(page, nome, id, byte, attesa) {
    await page.setInputFiles('#' + id, { name: 'grande.png', mimeType: 'image/png', buffer: Buffer.alloc(byte + 1) });
    const s = await stato(page, id);
    check(nome + ': troppo pesante, errore subito e campo vuoto',
        s.errore === attesa && s.invalido && s.file === 0 && s.frase === '', [JSON.stringify(s)]);
    await page.setInputFiles('#' + id, immagine);
    const s2 = await stato(page, id);
    check(nome + ': scelta poi una buona, l\'errore se ne va', s2.errore === '' && !s2.invalido && s2.file === 1, [JSON.stringify(s2)]);
    await page.setInputFiles('#' + id, []);
}

(async () => {
    const corso = php('echo $pdo->query("SELECT id FROM courses ORDER BY id LIMIT 1")->fetchColumn();').trim();
    const browser = await chromium.launch();

    for (const [schermo, viewport] of [['computer', { width: 1280, height: 800 }], ['telefono', { width: 390, height: 844 }]]) {
        const tel = schermo === 'telefono';
        console.log('\n' + schermo);

        const stud = await entra(browser, viewport, 'stud@test.it');
        await stud.goto(BASE + '/profilo');
        const bottone = (await stud.textContent('#profilo-avatar ~ button[type=submit]')).trim();
        await prova(stud, 'Profilo', 'profilo-avatar', 'Anteprima: premi «' + bottone + '» per salvarla.', tel);
        if (!tel) {
            await pesante(stud, 'Profilo', 'profilo-avatar', 8 * 1024 * 1024,
                'L’immagine pesa più di 8 MB: scegline una più leggera.');
        }
        await stud.context().close();

        const admin = await entra(browser, viewport, 'admin@test.it');
        await admin.goto(BASE + '/admin/groups/create');
        await prova(admin, 'Nuovo gruppo', 'logo', 'Anteprima: si salva con il gruppo.', tel);
        if (!tel) {
            await pesante(admin, 'Nuovo gruppo', 'logo', 4 * 1024 * 1024,
                'L’immagine pesa più di 4 MB: scegline una più leggera.');
        }

        await admin.goto(BASE + '/admin/users/create');
        if (await admin.$('#role')) {
            await admin.selectOption('#role', 'tutor').catch(() => {});
        }
        await prova(admin, 'Nuovo utente', 'avatar', 'Anteprima: si salva con l’utente.', tel);

        await admin.goto(BASE + '/admin/courses/' + corso + '/edit');
        await prova(admin, 'Copertina', 'cover', 'Anteprima: premi «Salva copertina» per salvarla.', tel);
        if (!tel) {
            const prima = await stato(admin, 'cover');
            await admin.setInputFiles('#cover', immagine);
            await admin.click('form[action$="/copertina"] button[type=reset]');
            await admin.waitForTimeout(100);
            const dopo = await stato(admin, 'cover');
            check('Copertina: «Annulla» rimette quella di prima',
                dopo.src === prima.src && dopo.frase === '' && dopo.file === 0, [JSON.stringify(dopo)]);
        }

        await admin.goto(BASE + '/admin/settings/aspetto');
        if (tel) {
            // Al telefono le sezioni partono chiuse.
            await admin.evaluate(() => document.querySelectorAll('details.aspetto-sezione').forEach((d) => { d.open = true; }));
        }
        await prova(admin, 'Logo', 'marchio-logo', 'Anteprima: premi «Salva» per salvarla.', tel);
        await prova(admin, 'Favicon', 'marchio-favicon', 'Anteprima: premi «Salva» per salvarla.', tel);
        await prova(admin, 'Sfondo', 'sfondo-immagine', 'Anteprima: premi «Salva» per salvarla.', tel);
        if (!tel) {
            await admin.setInputFiles('#marchio-logo', { name: 'logo.gif', mimeType: 'image/gif', buffer: PNG });
            const s = await stato(admin, 'marchio-logo');
            check('Logo: formato non accettato, errore subito e campo vuoto',
                s.errore === 'Questo formato non è accettato: scegli un’immagine PNG, JPG o WebP.' && s.file === 0 && s.frase === '',
                [JSON.stringify(s)]);
            await admin.setInputFiles('#marchio-logo', []);
            await pesante(admin, 'Sfondo', 'sfondo-immagine', 2 * 1024 * 1024,
                'L’immagine pesa più di 2 MB: scegline una più leggera.');
        }

        await admin.goto(BASE + '/admin/settings/attestati');
        await prova(admin, 'Firma', 'attestato-firma', 'Anteprima: premi «Salva» per salvarla.', tel);
        await admin.context().close();
    }

    await browser.close();
    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
