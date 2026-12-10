/**
 * La lezione senza durata scritta a mano (10/12, Alessandro).
 *
 * Il campo «Durata (secondi)» di «Nuova lezione» e la colonna
 * `lessons.duration_seconds` non ci sono piu': la durata del video la dice il
 * lettore a chi lo apre. La pagina «Fruizione del video» la prende da li':
 *
 *   - se qualcuno ha aperto il video, il sottotitolo dice «Il video dura …»
 *     e il riquadro azzurro non c'e';
 *   - se nessuno l'ha aperto, niente durata e niente riquadro.
 *
 * Le medie sono sugli iscritti (10/12, Alessandro): chi non ha mai aperto il
 * video ha 0%, nella pagina della lezione e nel report del corso, e viene
 * calcolato nella media.
 *
 * E sul telefono, nelle schede, le etichette delle celle di numeri vanno a
 * capo nella loro colonna invece di finire sopra il valore.
 *
 * Esecuzione:  node tests/lezione_senza_durata.js   (server di sviluppo
 * acceso, semina gia' fatta, migrazione 2026_12_10_lezioni_senza_durata.sql
 * eseguita). La lezione di prova si chiama «[senza-durata] …»: alla fine la
 * toglie.
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASSWORD = process.env.LMS_PASS || 'Password1!';
const RADICE = path.join(__dirname, '..');
const MARCHIO = '[senza-durata]';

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

const json = (sql, ...a) => JSON.parse(php('$s = $pdo->prepare($argv[1]); $s->execute(array_slice($argv, 2)); echo json_encode($s->fetchAll());', sql, ...a));

function pulisci() {
    php('$pdo->prepare("DELETE FROM lessons WHERE title LIKE ?")->execute([$argv[1] . "%"]);', MARCHIO);
}

const minutoSecondo = (s) => Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');

(async () => {
    pulisci();

    console.log('\n--- il database');
    const colonna = json("SELECT COUNT(*) n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lessons' AND COLUMN_NAME = 'duration_seconds'");
    check('la tabella lessons non ha piu\' la colonna duration_seconds', Number(colonna[0].n) === 0);

    // Una lezione con video che qualcuno ha aperto, e la durata piu' lunga
    // che il lettore ha dichiarato.
    const vista = json(
        'SELECT p.lesson_id, MAX(p.duration_seconds) d FROM lesson_video_progress p'
        + ' WHERE p.duration_seconds IS NOT NULL GROUP BY p.lesson_id ORDER BY p.lesson_id LIMIT 1'
    )[0];

    const modulo = json(
        "SELECT m.id FROM modules m JOIN courses c ON c.id = m.course_id WHERE c.title = '[prova-permessi] mondo A' AND COALESCE(m.is_final, 0) = 0 ORDER BY m.id LIMIT 1"
    )[0].id;
    php('$pdo->prepare("INSERT INTO lessons (module_id, title, content_html, video_provider, video_ref, position) VALUES (?, ?, \'<p>Testo.</p>\', \'bunny\', \'senza-durata\', 99)")->execute([$argv[1], $argv[2]]);',
        modulo, MARCHIO + ' video mai aperto');
    const maiAperta = json('SELECT id FROM lessons WHERE title = ?', MARCHIO + ' video mai aperto')[0].id;

    const browser = await chromium.launch();

    try {
        for (const [nome, viewport] of [['computer', { width: 1280, height: 900 }], ['telefono', { width: 390, height: 844 }]]) {
            const ctx = await browser.newContext({ viewport });
            const page = await ctx.newPage();
            await page.goto(BASE + '/login');
            await page.fill('input[name=email]', 'admin@test.it');
            await page.fill('input[name=password]', PASSWORD);
            await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type=submit]')]);

            console.log('\n--- ' + nome + ': Nuova lezione');
            await page.goto(BASE + '/modules/' + modulo + '/lessons/create');
            const modulo_ = await page.evaluate(() => ({
                campo: document.querySelector('#duration_seconds, [name="duration_seconds"]') !== null,
                etichetta: [...document.querySelectorAll('form.lesson-form label')].some((l) => /durata/i.test(l.textContent)),
                video: document.querySelector('.video-fieldset') !== null,
            }));
            check(nome + ': nessun campo «Durata», il riquadro «Video» c\'è',
                !modulo_.campo && !modulo_.etichetta && modulo_.video, [JSON.stringify(modulo_)]);

            console.log('\n--- ' + nome + ': Fruizione di un video aperto');
            if (vista === undefined) {
                check(nome + ': nel database c\'è una lezione con un video aperto', false);
            } else {
                await page.goto(BASE + '/lessons/' + vista.lesson_id + '/fruizione');
                const aperto = await page.evaluate(() => ({
                    sottotitolo: (document.querySelector('.page-subtitle')?.textContent || '').replace(/\s+/g, ' ').trim(),
                    avviso: document.querySelector('.alert-info') !== null,
                }));
                check(nome + ': il sottotitolo dice quanto dura il video, dalla durata del lettore',
                    aperto.sottotitolo.endsWith('Il video dura ' + minutoSecondo(Number(vista.d)) + '.'), [aperto.sottotitolo]);
                check(nome + ': nessun riquadro azzurro', !aperto.avviso);

                const medie = await page.evaluate(() => ({
                    media: [...document.querySelectorAll('.riepilogo-fruizione > div')]
                        .find((d) => d.querySelector('dt')?.textContent.trim() === 'Percentuale media vista')?.querySelector('dd')?.textContent.trim(),
                    viste: [...document.querySelectorAll('td[data-label="Vista"]')].map((td) => td.textContent.replace(/\s+/g, ' ').trim()),
                    nota: (document.querySelector('.nota-metodo p')?.textContent || '').replace(/\s+/g, ' ').trim(),
                }));
                const numeri = medie.viste.map((v) => parseInt(v, 10));
                const attesa = Math.round(numeri.reduce((a, n) => a + n, 0) / numeri.length) + '%';
                check(nome + ': ogni iscritto ha una percentuale, anche chi non ha aperto il video',
                    numeri.length > 0 && numeri.every((n) => Number.isInteger(n)), [JSON.stringify(medie.viste)]);
                check(nome + ': la media è su tutti gli iscritti', medie.media === attesa, [medie.media + ' invece di ' + attesa]);
                check(nome + ': «Come sono calcolati» lo dice',
                    medie.nota.endsWith('La percentuale media è su tutti gli iscritti: chi non ha mai aperto il video viene calcolato con 0%.'), [medie.nota]);

                console.log('\n--- ' + nome + ': il report del corso');
                const corso = json('SELECT m.course_id FROM lessons l JOIN modules m ON m.id = l.module_id WHERE l.id = ?', vista.lesson_id)[0].course_id;
                await page.goto(BASE + '/reports/fruizione/' + corso);
                const report = await page.evaluate(() => ({
                    trattini: document.querySelectorAll('.tabella-fruizione tbody .valore-assente').length,
                    frase: (document.querySelector('.tabella-larga + .form-hint, section.card .form-hint')?.textContent || '').replace(/\s+/g, ' ').trim(),
                }));
                check(nome + ': nel report del corso nessun trattino, chi non ha aperto un video ha 0%', report.trattini === 0, [JSON.stringify(report)]);
                check(nome + ': la frase sotto la tabella',
                    report.frase.endsWith('Chi non ha mai aperto un video ha 0% in quella lezione, e viene calcolato nella media.'), [report.frase]);

                if (nome === 'telefono') {
                    await page.goto(BASE + '/lessons/' + vista.lesson_id + '/fruizione');
                    // L'etichetta di ogni cella, rifatta con lo stile del
                    // suo ::before nella prima colonna della griglia, non
                    // deve arrivare sopra il valore.
                    const sovrapposte = await page.evaluate(() => {
                        const fuori = [];
                        for (const td of document.querySelectorAll('.tabella-schede .data-table tbody td[data-label]')) {
                            const prima = getComputedStyle(td, '::before');
                            if (prima.content === 'none' || prima.display === 'none') {
                                continue;
                            }
                            const valore = document.createRange();
                            valore.selectNodeContents(td);
                            const rv = [...valore.getClientRects()].filter((r) => r.width > 0);
                            if (rv.length === 0) {
                                continue;
                            }
                            const finta = document.createElement('span');
                            finta.textContent = td.dataset.label;
                            for (const p of ['fontSize', 'fontFamily', 'fontWeight', 'letterSpacing', 'textTransform', 'whiteSpace', 'lineHeight']) {
                                finta.style[p] = prima[p];
                            }
                            Object.assign(finta.style, { gridColumn: '1', gridRow: '1', visibility: 'hidden', display: 'block', width: 'max-content', maxWidth: '100%' });
                            td.appendChild(finta);
                            const etichetta = finta.getBoundingClientRect();
                            const sinistraValore = Math.min(...rv.map((r) => r.left));
                            finta.remove();
                            if (etichetta.right > sinistraValore + 0.5) {
                                fuori.push(td.dataset.label + ': ' + Math.round(etichetta.right) + ' > ' + Math.round(sinistraValore));
                            }
                        }
                        return fuori;
                    });
                    check('telefono: nelle schede nessuna etichetta finisce sopra il suo valore', sovrapposte.length === 0, sovrapposte.slice(0, 5));
                }
            }

            console.log('\n--- ' + nome + ': Fruizione di un video mai aperto');
            await page.goto(BASE + '/lessons/' + maiAperta + '/fruizione');
            const mai = await page.evaluate(() => ({
                avviso: document.querySelector('.alert-info') !== null,
                sottotitolo: (document.querySelector('.page-subtitle')?.textContent || '').replace(/\s+/g, ' ').trim(),
                media: [...document.querySelectorAll('.riepilogo-fruizione > div')]
                    .find((d) => d.querySelector('dt')?.textContent.trim() === 'Percentuale media vista')?.querySelector('dd')?.textContent.trim(),
                viste: [...document.querySelectorAll('td[data-label="Vista"]')].map((td) => td.textContent.replace(/\s+/g, ' ').trim()),
            }));
            check(nome + ': nessun riquadro azzurro, e il sottotitolo non dice una durata',
                !mai.avviso && !mai.sottotitolo.includes('Il video dura'), [JSON.stringify(mai)]);
            check(nome + ': ogni iscritto ha 0%, e la media è 0%',
                mai.media === '0%' && mai.viste.length > 0 && mai.viste.every((v) => v === '0%'), [JSON.stringify(mai)]);

            await ctx.close();
        }
    } finally {
        await browser.close();
        pulisci();
    }

    console.log('\n' + ok + ' OK, ' + fail + ' FAIL');
    process.exit(fail > 0 ? 1 : 0);
})().catch((e) => {
    console.error(e);
    pulisci();
    process.exit(2);
});
