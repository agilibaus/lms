/**
 * La foto dell'amministratore la vedono tutti gli utenti che hanno fatto
 * accesso (17/12, Alessandro): «L'amministratore e' super partes».
 *   - studente, assistente e un tutor che non sono in un gruppo con lui la
 *     ricevono;
 *   - nel giro del cerchio, una domanda fatta da un amministratore che non
 *     e' nel gruppo mostra la sua foto, non un'immagine rotta;
 *   - chi non ha fatto accesso non la vede.
 * Le altre foto seguono la regola di sempre (le prove in permessi.js).
 *
 * Usa il gruppo «cerchio» della semina dei permessi. Mette per la prova una
 * foto all'amministratore e una domanda sua nel gruppo, e alla fine rimette
 * tutto com'era.
 *
 * Esecuzione:  node tests/foto_amministratore.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const DOMANDA = '[foto-amministratore] Una domanda dell\'amministratore?';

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

const prima = JSON.parse(php(`
    $a = $pdo->query("SELECT id, avatar_path FROM users WHERE email = 'admin@test.it'")->fetch(PDO::FETCH_ASSOC);
    $g = (int) $pdo->query("SELECT id FROM \`groups\` WHERE name = '[prova-permessi] cerchio'")->fetchColumn();
    // L'amministratore non deve essere nel gruppo: e' il caso da provare.
    $q = $pdo->prepare('SELECT COUNT(*) FROM group_members WHERE group_id = ? AND user_id = ?');
    $q->execute([$g, (int) $a['id']]);
    echo json_encode(['id' => (int) $a['id'], 'avatar' => $a['avatar_path'], 'gruppo' => $g, 'membro' => (int) $q->fetchColumn()]);
`));

if (!prima.gruppo) {
    console.error('Manca il gruppo «cerchio» della semina dei permessi: esegui prima node tests/permessi.js.');
    process.exit(1);
}

function semina() {
    php(`$rel = 'avatars/' . (int) $argv[1] . '/foto-amministratore-prova.png';
        $abs = 'storage/' . $rel;
        if (!is_dir(dirname($abs))) { mkdir(dirname($abs), 0775, true); }
        $img = imagecreatetruecolor(96, 96); imagefill($img, 0, 0, imagecolorallocate($img, 180, 60, 50)); imagepng($img, $abs);
        $pdo->prepare('UPDATE users SET avatar_path = ? WHERE id = ?')->execute([$rel, (int) $argv[1]]);
        $pdo->prepare('INSERT INTO group_questions (group_id, author_id, question) VALUES (?, ?, ?)')->execute([(int) $argv[2], (int) $argv[1], $argv[3]]);`,
    prima.id, prima.gruppo, DOMANDA);
}

function rimetti() {
    php(`$pdo->prepare('DELETE FROM group_questions WHERE question = ?')->execute([$argv[1]]);
        $pdo->prepare('UPDATE users SET avatar_path = ? WHERE id = ?')->execute([$argv[2] === '' ? null : $argv[2], (int) $argv[3]]);
        @unlink('storage/avatars/' . (int) $argv[3] . '/foto-amministratore-prova.png');`,
    DOMANDA, prima.avatar || '', prima.id);
}

async function entra(browser, email) {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await ctx.newPage();
    await page.goto(BASE + '/login');
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type=submit]')]);
    return page;
}

(async () => {
    check('l\'amministratore di prova non è nel gruppo', prima.membro === 0, [String(prima.membro)]);
    semina();
    const browser = await chromium.launch();
    const foto = BASE + '/utenti/' + prima.id + '/immagine';

    try {
        for (const email of ['stud@test.it', 'assist@test.it', 'tutor2@test.it']) {
            const page = await entra(browser, email);
            const r = await page.request.get(foto);
            check(email + ': riceve la foto dell\'amministratore', r.status() === 200 && r.headers()['content-type'] === 'image/png',
                [String(r.status()), String(r.headers()['content-type'])]);

            if (email === 'stud@test.it') {
                await page.goto(BASE + '/gruppi/' + prima.gruppo);
                // La foto e' `loading="lazy"`: si carica quando arriva sullo
                // schermo. Si porta li' e si aspetta che finisca, bene o male.
                const giro = await page.evaluate(async () => {
                    const img = document.querySelector('.giro-testa img.giro-foto');
                    if (!img) {
                        return null;
                    }
                    img.scrollIntoView();
                    if (!img.complete) {
                        await new Promise((fatto) => { img.addEventListener('load', fatto); img.addEventListener('error', fatto); setTimeout(fatto, 3000); });
                    }
                    return { completa: img.complete, larga: img.naturalWidth };
                });
                check('nel giro del cerchio, la domanda dell\'amministratore mostra la sua foto, non un\'immagine rotta',
                    giro !== null && giro.completa && giro.larga > 0, [JSON.stringify(giro)]);
            }
            await page.context().close();
        }

        const ctx = await browser.newContext();
        const r = await ctx.request.get(foto, { maxRedirects: 0 });
        check('senza accesso: niente foto, si va alla pagina di accesso',
            r.status() === 302 && (r.headers().location || '').includes('/login'), [String(r.status()), String(r.headers().location)]);
        await ctx.close();
    } finally {
        await browser.close();
        rimetti();
    }

    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); rimetti(); process.exit(1); });
