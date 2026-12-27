/**
 * Gli incontri previsti da un corso nelle pagine (27/12, Alessandro): il
 * campo nella scheda del corso, l'avviso dello studente, il report, i file,
 * quanti incontri ha in calendario il gruppo (`ContoIncontri`) e la presenza
 * segnata a mano che fa partire l'attestato. La regola sta in
 * `incontri_previsti_test.php`.
 *
 * Crea un corso e un gruppo e alla fine toglie tutto.
 *
 * Esecuzione:  node tests/incontri_previsti.js   (server di sviluppo acceso)
 */
'use strict';

const { chromium } = require('/home/claude/.npm-global/lib/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASE = process.env.LMS_URL || 'http://127.0.0.1:8123';
const PASS = process.env.LMS_PASS || 'Password1!';
const FOTO = process.env.FOTO || '';
const TITOLO = 'Prova incontri previsti';

let ok = 0;
let fail = 0;

function check(etichetta, condizione, dettaglio = '') {
    condizione ? ok++ : fail++;
    console.log((condizione ? '  OK   ' : '  FAIL ') + etichetta + (condizione ? '' : '\n         · ' + String(dettaglio).slice(0, 400)));
}

const php = (codice, ...argomenti) => execFileSync('php', ['-r', 'require "vendor/autoload.php"; require "config/config.php";'
    + ' $db = App\\Core\\Database::connection();' + codice, '--', ...argomenti.map(String)], { cwd: path.join(__dirname, '..'), encoding: 'utf8' });

const togli = () => php(`
    foreach ($db->query("SELECT ce.file_path FROM certificates ce JOIN courses c ON c.id = ce.course_id WHERE c.title = '$argv[1]'")->fetchAll(PDO::FETCH_COLUMN) as $f) { @unlink(App\\Core\\Upload::absolutePath($f)); }
    $db->prepare('DELETE FROM courses WHERE title = ?')->execute([$argv[1]]);
    $db->prepare('DELETE FROM \`groups\` WHERE description = ?')->execute([$argv[1]]);
    $db->exec("DELETE FROM email_queue WHERE to_email LIKE 'incontri-previsti-%'");
    $db->exec("DELETE FROM users WHERE email LIKE 'incontri-previsti-%@esempio.invalid'");
`, TITOLO);

(async () => {
    togli();
    const browser = await chromium.launch();

    try {
        const entra = async (email, larghezza = 1280) => {
            const page = await (await browser.newContext({ viewport: { width: larghezza, height: 900 } })).newPage();
            await page.goto(BASE + '/login');
            await page.fill('input[name="email"]', email);
            await page.fill('input[name="password"]', PASS);
            await Promise.all([page.waitForNavigation(), page.click('form.auth-form button[type="submit"]')]);
            return page;
        };
        const foto = async (page, nome) => { if (FOTO) await page.screenshot({ path: path.join(FOTO, nome + '.png'), fullPage: true }); };
        const admin = await entra('admin@test.it');

        console.log('La scheda del corso');
        await admin.goto(BASE + '/admin/courses/create');
        await admin.fill('#title', TITOLO);
        await admin.check('input[name=completato_con][value=lezioni]');
        await admin.check('input[name=is_published]');
        await admin.evaluate(() => { const c = document.querySelector('#incontri_previsti'); c.type = 'text'; c.value = '3,5'; });
        await foto(admin, 'scheda');
        await Promise.all([admin.waitForNavigation(), admin.click('form.form .btn-primary')]);
        check('un numero che non va si rifiuta, e resta scritto', (await admin.textContent('.alert-error')).includes('da 1 a 99')
            && await admin.inputValue('#title') === TITOLO, await admin.textContent('main'));
        await admin.fill('#incontri_previsti', '2');
        await Promise.all([admin.waitForNavigation(), admin.click('form.form .btn-primary')]);
        check('2 si salva', await admin.inputValue('#incontri_previsti') === '2');
        const corso = Number(new URL(admin.url()).pathname.split('/')[3]);

        const D = JSON.parse(php(`
            [$t, $corso] = [$argv[1], (int) $argv[2]];
            $admin = (int) $db->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
            $m = App\\Models\\ModuleModel::create($corso, 'Modulo');
            $l = App\\Models\\LessonModel::create($m, 'Lezione', '<p>Testo</p>', 'none', null);
            $g = App\\Models\\GroupModel::create('Prova giallo', $t, null);
            App\\Models\\GroupModel::addCourse($g, $corso);
            $hash = password_hash($argv[3], PASSWORD_DEFAULT);
            $u = [];
            foreach (['uno', 'due'] as $n) {
                $db->prepare("INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, name_display, privacy_version_id, email_verified_at)
                    SELECT ?, ?, 'Prova', ?, 'studente', 1, name_display, privacy_version_id, NOW() FROM users WHERE email = 'stud@test.it'")
                    ->execute(["incontri-previsti-$n@esempio.invalid", $hash, $n]);
                $u[$n] = (int) $db->lastInsertId();
                App\\Models\\GroupModel::addMember($g, $u[$n]);
                App\\Models\\EnrollmentModel::enroll($u[$n], $corso, true);
            }
            $db->exec("UPDATE enrollments SET enrolled_at = NOW() - INTERVAL 30 DAY, confirmation_pending = 0 WHERE course_id = $corso");
            $db->exec("UPDATE group_members SET joined_at = NOW() - INTERVAL 30 DAY WHERE group_id = $g");
            $s = [];
            foreach (['Prova di ascolto' => -48, 'Incontro conclusivo' => 48] as $nome => $h) {
                $s[] = App\\Models\\LiveSessionModel::create($m, $g, $nome, null, date('Y-m-d H:00:00', time() + $h * 3600), date('Y-m-d H:30:00', time() + ($h + 1) * 3600), null, null, $admin);
            }
            App\\Models\\LiveSessionAttendanceModel::markManually($s[0], $u['uno']);
            foreach ($u as $id) { App\\Models\\LessonProgressModel::markCompleted($id, $l); }
            App\\Models\\EnrollmentModel::ricalcolaAvanzamentoCorso($corso);
            echo json_encode(['u' => $u, 's' => $s, 'g' => $g]);
        `, TITOLO, corso, PASS));

        await admin.reload();
        check('con gli iscritti il campo e\' spento e dice perche\'', await admin.isDisabled('#incontri_previsti')
            && (await admin.textContent('#incontri-previsti-hint')).includes('ha già degli iscritti'));
        await Promise.all([admin.waitForNavigation(), admin.click('form.form .btn-primary')]);
        check('salvando la scheda il numero resta', await admin.inputValue('#incontri_previsti') === '2');

        console.log('La pagina dello studente');
        for (const l of [1280, 390]) {
            const uno = await entra('incontri-previsti-uno@esempio.invalid', l);
            await uno.goto(BASE + '/courses/' + corso);
            const a = await uno.locator('main .alert').allTextContents();
            check(`a ${l}: aspetta l'ultimo, un avviso azzurro`, a.length === 1 && await uno.locator('main .alert-info').count() === 1
                && a[0].includes('ti aspetta ancora un incontro dal vivo: «Incontro conclusivo»') && a[0].includes('L’attestato arriva alla fine dell’incontro.'), JSON.stringify(a));
            await foto(uno, 'studente-uno-' + l);
            const due = await entra('incontri-previsti-due@esempio.invalid', l);
            await due.goto(BASE + '/courses/' + corso);
            const b = await due.locator('main .alert').allTextContents();
            check(`a ${l}: ne ha perso uno e ne aspetta un altro, giallo e poi azzurro`, b.length === 2 && b[0].includes('non risulti presente a un incontro dal vivo: «Prova di ascolto»')
                && b[1].trim().startsWith('Ti aspetta ancora un incontro') && !b[1].includes('attestato'), JSON.stringify(b));
            check(`a ${l}: niente esce dallo schermo`, await due.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await foto(due, 'studente-due-' + l);
        }

        console.log('Il report e i file');
        for (const l of [1280, 390]) {
            await admin.setViewportSize({ width: l, height: 900 });
            await admin.goto(BASE + '/reports/courses/' + corso + '?ordina=incontri&verso=asc');
            const celle = await admin.locator('td[data-label="Incontri"]').allTextContents();
            check(`a ${l}: «2 incontri previsti» e la colonna, che si ordina`, (await admin.textContent('.page-subtitle')).includes('2 incontri previsti')
                && celle.map((c) => c.trim()).sort().join() === '0/2,1/2', celle.join());
            await foto(admin, 'report-' + l);
        }
        await admin.goto(BASE + '/reports/students/' + D.u.uno);
        check('dettaglio studente: «Incontri 1/2»', /Incontri\s+1\/2/.test(await admin.textContent('.card-meta')));
        await foto(admin, 'dettaglio');
        const csv = async (u) => (await (await admin.context().request.get(BASE + u)).text()).replace(/^\uFEFF/, '').split(/\r?\n/).map((r) => r.split(';'));
        for (const [nome, u, chi] of [['report del corso', `/reports/courses/${corso}/csv`, 'Prova uno'], ['dettaglio studente', `/reports/students/${D.u.uno}/csv`, TITOLO]]) {
            const righe = await csv(u);
            const i = righe[0].indexOf('Incontri');
            const r = righe.find((x) => x[0].replace(/"/g, '').split(' ').sort().join() === chi.split(' ').sort().join()) || [];
            check(`file del ${nome}: colonna «Incontri» con 1/2`, i > 0 && r.length === righe[0].length && r[i].replace(/["']/g, '') === '1/2', JSON.stringify(righe.slice(0, 3)));
        }

        console.log('Quanti in calendario');
        const campo = php('echo App\\Core\\Csrf::FIELD;');
        await admin.setViewportSize({ width: 1280, height: 900 });
        await admin.goto(BASE + '/live/create');
        const segno = await admin.locator(`input[name="${campo}"]`).first().inputValue();
        const modulo = php('echo App\\Models\\ModuleModel::forCourse((int) $argv[1])[0]["id"];', corso);
        const posta = async (url, form = {}) => {
            await admin.context().request.post(BASE + url, { form: { [campo]: segno, ...form }, maxRedirects: 0 });
            await admin.goto(BASE + '/live');
            return (await admin.locator('main .alert-success').allTextContents()).join().trim();
        };
        const gruppo = async () => {
            await admin.goto(`${BASE}/admin/groups/${D.g}/edit`);
            return (await admin.textContent('.assign-avviso')).trim().replace(/\s+/g, ' ');
        };
        check('2 di 2: una riga, nessun avviso', await gruppo() === 'Incontri in calendario: 2 di 2 previsti.' && await admin.locator('.assign-avviso .alert').count() === 0, await gruppo());
        await foto(admin, 'gruppo-pari');
        const giorno = new Date(Date.now() + 20 * 864e5).toISOString().slice(0, 10);
        const nuovo = { title: 'In piu', group_id: D.g, module_id: modulo, starts_at: giorno + 'T18:00', ends_at: giorno + 'T19:00', meet_link: 'https://meet.google.com/abc-defg-hij' };
        const creato = await posta('/live', nuovo);
        check('creandone uno in piu\' lo dice', creato.endsWith(`Incontri in calendario per «${TITOLO}»: 3, uno più dei 2 previsti.`), creato);
        check('e nella pagina del gruppo l\'avviso, senza «Crea un incontro»', (await gruppo()).includes('Contano tutti') && !(await gruppo()).includes('Crea un incontro')
            && await admin.locator('.assign-avviso .alert-warning').count() === 1, await gruppo());
        console.log('La frase sotto modulo e gruppo');
        const S = JSON.parse(php(`
            $senza = App\\Models\\CourseModel::create($argv[1], 'prova-incontri-senza-' . time(), null, false, (int) $db->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn());
            $m = App\\Models\\ModuleModel::create($senza, 'Senza incontri');
            $altro = App\\Models\\GroupModel::create('Prova verde', $argv[1], null);
            App\\Models\\GroupModel::addCourse((int) $argv[2], $senza);
            echo json_encode(['modulo' => $m, 'altro' => $altro]);`, TITOLO, D.g));
        for (const l of [1280, 390]) {
            await admin.setViewportSize({ width: l, height: 900 });
            await admin.goto(BASE + '/live/create');
            for (const [nome, m, g, atteso, tipo] of [
                ['niente di scelto', 0, 0, 'Scegli un gruppo, un modulo o tutti e due.', 'form-hint'],
                ['gruppo e modulo', modulo, D.g, 'L’incontro è per il gruppo Prova giallo e conta per completare il corso. In calendario ce ne sono 3, uno più dei 2 previsti.', 'alert-info'],
                ['gruppo e modulo di un corso che non ne prevede', S.modulo, D.g, 'L’incontro è per il gruppo Prova giallo e non conta per completare il corso.', 'alert-info'],
                ['solo gruppo', 0, D.g, 'L’incontro è per il gruppo Prova giallo e non conta per completare alcun corso.', 'alert-info'],
                ['solo modulo', modulo, 0, 'Senza gruppo l’incontro conta per tutti gli iscritti al corso, anche delle altre edizioni.', 'alert-warning'],
                ['solo modulo di un corso che non ne prevede', S.modulo, 0, 'L’incontro è per tutti gli iscritti al corso che non l’hanno ancora finito.', 'alert-info'],
                ['un corso che il gruppo non segue', modulo, S.altro, 'Il corso di questo modulo non è assegnato al gruppo Prova verde.', 'alert-warning'],
            ]) {
                await admin.selectOption('#module_id', String(m));
                await admin.selectOption('#group_id', String(g));
                const detto = (await admin.textContent('#sessione-scelta')).trim();
                check(`a ${l}: ${nome}`, detto === atteso && await admin.locator('#sessione-scelta .' + tipo).count() === 1, detto);
                if (nome === 'gruppo e modulo') await foto(admin, 'scelta-' + l);
            }
            check(`a ${l}: niente esce dallo schermo`, await admin.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        }
        await admin.setViewportSize({ width: 1280, height: 900 });
        await admin.goto(`${BASE}/live/${D.s[1]}/edit`);
        check('modificando un incontro la frase c\'e\' subito', (await admin.textContent('#sessione-scelta')).includes('conta per completare il corso. In calendario'));
        const tutor = await entra('tutor1@test.it');
        await tutor.goto(BASE + '/live/create');
        check('il tutor la legge per il suo gruppo, gia\' scelto', (await tutor.textContent('#sessione-scelta')).startsWith('L’incontro è per il gruppo '), await tutor.textContent('#sessione-scelta'));

        console.log('Spostare ed eliminare');
        const inPiu = php('echo $db->query("SELECT MAX(id) FROM live_sessions")->fetchColumn();');
        const spostato = await posta('/live/' + inPiu, { ...nuovo, module_id: '0' });
        check('togliendo il modulo non conta piu\', e lo dice', spostato.endsWith('2 di 2 previsti.'), spostato);
        const senza = await posta(`/live/${inPiu}/delete`);
        check('eliminando un incontro senza modulo il conto non si dice', senza.startsWith('Sessione eliminata.') && !senza.includes('calendario'), senza);
        const meno = await posta(`/live/${D.s[0]}/delete`);
        check('eliminandone uno che contava si\'', meno.endsWith('1 di 2 previsti.'), meno);
        check('e il gruppo avvisa che nessuno puo\' completare', (await gruppo()).endsWith('1 di 2 previsti. Finché non ci sono tutti, nessuno può completare il corso. Crea un incontro.'), await gruppo());
        await foto(admin, 'gruppo-meno');
        // Rimesso com'era: gia' fatto, con la presenza.
        php(`$s = App\\Models\\LiveSessionModel::create((int) $argv[1], (int) $argv[2], 'Prova di ascolto', null, date('Y-m-d H:i:s', time() - 172800), date('Y-m-d H:i:s', time() - 169200), null, null, (int) $db->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn());
            App\\Models\\LiveSessionAttendanceModel::markManually($s, (int) $argv[3]);`, modulo, D.g, D.u.uno);

        console.log('La presenza segnata dopo');
        php('$db->exec("UPDATE live_sessions SET starts_at = NOW() - INTERVAL 2 HOUR, ends_at = NOW() - INTERVAL 1 HOUR WHERE id = " . (int) $argv[1]);', D.s[1]);
        await admin.goto(BASE + '/live/' + D.s[1]);
        const token = await admin.locator(`input[name="${campo}"]`).first().inputValue();
        await admin.context().request.post(`${BASE}/live/${D.s[1]}/attendance/${D.u.uno}`, { form: { [campo]: token, present: '1' }, maxRedirects: 0 });
        await admin.goto(BASE + '/live/' + D.s[1]);
        const esito = await admin.textContent('main .alert-success');
        check('l\'esito dice che l\'attestato e\' partito', esito.includes('Presenza registrata. Lo studente ha completato il corso: attestato emesso.'), esito);
        const uno = await entra('incontri-previsti-uno@esempio.invalid');
        await uno.goto(BASE + '/courses/' + corso);
        check('lo studente vede il riquadro verde e nessun altro avviso', await uno.locator('main .alert').count() === 1 && (await uno.textContent('main .alert-success')).includes('Hai completato il corso'));
        const altro = php('echo $db->query("SELECT id FROM courses WHERE incontri_previsti IS NULL ORDER BY id LIMIT 1")->fetchColumn();');
        await admin.goto(BASE + '/reports/courses/' + altro);
        check('un corso senza incontri previsti: report come prima', await admin.locator('td[data-label="Incontri"]').count() === 0 && !(await admin.textContent('.page-subtitle')).includes('previst'));
    } finally {
        await browser.close();
        togli();
    }

    console.log(`\n${ok} OK, ${fail} FAIL`);
    process.exit(fail > 0 ? 1 : 0);
})();
