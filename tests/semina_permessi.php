<?php

declare(strict_types=1);

/**
 * Semina i dati su cui gira la verifica dei permessi.
 *
 * Esecuzione:  php tests/semina_permessi.php
 * Stampa su stdout un JSON con gli identificativi creati; lo legge
 * `tests/permessi.js`, che non deve indovinare nessun numero.
 *
 * PERCHE' SERVONO DUE MONDI. Un controllo sui permessi ha senso solo se c'e'
 * qualcosa che non si deve poter toccare. Con un corso solo e un tutor solo
 * non c'e' niente da violare: ogni pagina e' legittimamente di chi la apre,
 * e il controllo direbbe sempre di si' senza aver verificato niente.
 *
 * Quindi si creano **due mondi paralleli e simmetrici**, A e B, con
 * proprietari diversi:
 *
 *   mondo A   corso, gruppo (tutor 1), modulo, lezione, quiz, domanda,
 *             incontro dal vivo, e uno studente iscritto solo ad A
 *   mondo B   gli stessi oggetti, ma gruppo del tutor 2 e un altro studente
 *
 * La domanda a cui risponde la verifica e' allora precisa: lo studente di A
 * riesce ad aprire la lezione di B scrivendone l'indirizzo? Il tutor di A
 * riesce a cancellare la domanda di B?
 *
 * SI RISEMINA A OGNI GIRO, cancellando prima quello che c'era. Due ragioni:
 * i controlli devono partire da uno stato noto, e fra le prove ce ne sono
 * alcune che **provano a cancellare** — se una di quelle riuscisse, cioe' se
 * trovasse un difetto vero, il giro successivo ripartirebbe comunque intero.
 *
 * ATTENZIONE: tocca il database dell'installazione su cui gira. E' pensato
 * per il container di sviluppo, non per la produzione. Per non fare danni
 * cancella **solo** le righe che ha creato lui, riconoscibili dal prefisso
 * nel titolo.
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';

use App\Core\Database;

/** Prefisso che marca tutto cio' che appartiene a questa semina. */
const MARCHIO = '[prova-permessi]';

$pdo = Database::connection();

// Gli interruttori dei ruoli (26/10) ripartono tutti accesi: un giro di
// prove che si ferma a meta' con qualcuno spento non lascia il giro dopo con
// regole diverse.
$pdo->exec("DELETE FROM settings WHERE setting_key LIKE 'ROLE\\_%'");

// --- utenti: devono esistere gia', sono quelli dell'installazione di prova --
function utente(PDO $pdo, string $email): int
{
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email');
    $stmt->execute(['email' => $email]);
    $id = $stmt->fetchColumn();

    if ($id === false) {
        fwrite(STDERR, "Manca l'utente $email: la semina ha bisogno degli utenti di prova.\n");
        exit(1);
    }

    return (int) $id;
}

$admin = utente($pdo, 'admin@test.it');
$tutorA = utente($pdo, 'tutor1@test.it');
$tutorB = utente($pdo, 'tutor2@test.it');
$assistente = utente($pdo, 'assist@test.it');
$studenteA = utente($pdo, 'stud@test.it');
$studenteB = utente($pdo, 'strano@test.it');

// Uno studente che non ha mai fatto accesso.
//
// PERCHE' UN UTENTE APPOSTA. Il benvenuto si mostra a chi ha la casella
// `welcome_seen_at` vuota, e gli altri utenti di prova non possono averla
// vuota: verrebbero dirottati alla pagina del benvenuto a ogni richiesta e
// non proverebbero piu' niente di quello per cui esistono. Questo invece
// nasce vergine a ogni semina ed e' l'unico su cui si prova il primo
// accesso. Lo crea la semina se non c'e': e' roba sua, non una delle sei
// utenze che il pacchetto si aspetta di trovare.
$pdo->prepare(
    'INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at)
     VALUES (:e, :p, :n, :c, "studente", 1, NOW())
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), is_active = 1'
)->execute([
    'e' => 'nuovo@test.it',
    'p' => password_hash('Password1!', PASSWORD_DEFAULT),
    // Nome e cognome separati dal 07/10: `full_name` e' calcolato.
    'n' => MARCHIO,
    'c' => 'studente al primo accesso',
]);
$studenteNuovo = utente($pdo, 'nuovo@test.it');

// La casella torna vuota a ogni semina, cosi' la prova del primo accesso
// si puo' ripetere.
$pdo->prepare('UPDATE users SET welcome_seen_at = NULL, must_change_password = 0 WHERE id = :id')
    ->execute(['id' => $studenteNuovo]);

// I due studenti di prova hanno gia' visto il video di benvenuto.
//
// Senza questa riga uno studente con la casella vuota verrebbe dirottato
// alla pagina del benvenuto a ogni richiesta, e **tutte** le prove che
// aprono una pagina da studente finirebbero li' invece che dove dovevano:
// non sarebbe un difetto del benvenuto, ma una semina che consegna utenti
// in uno stato ambiguo.
//
// LO STAFF RESTA CON LA CASELLA VUOTA, ED E' VOLUTO. Il benvenuto non si
// mostra allo staff per via del **ruolo**, non perche' l'abbia gia' visto:
// se lo si segnasse come visto, la prova «l'amministratore non viene
// portato al benvenuto» sarebbe verde anche togliendo la regola sul ruolo,
// cioe' verde per il motivo sbagliato. Verificato: con lo staff a NULL,
// togliere quella regola fa diventare rosse tutte e tre quelle prove.
$pdo->prepare('UPDATE users SET welcome_seen_at = NOW()
                WHERE welcome_seen_at IS NULL AND id IN (:sa, :sb)')
    ->execute(['sa' => $studenteA, 'sb' => $studenteB]);

// --- pulizia di quello che c'era ------------------------------------------
//
// L'ordine conta solo dove non c'e' una cascata: i corsi si portano dietro
// moduli, lezioni, quiz e iscrizioni, i gruppi i propri membri.

$pdo->prepare('DELETE FROM live_sessions WHERE title LIKE :m')->execute(['m' => MARCHIO . '%']);
// Gli attestati non se ne vanno piu' con il corso (01/01/2027).
$pdo->exec("DELETE FROM certificates WHERE file_path = 'certificates/prova-permessi.pdf'");
$pdo->prepare('DELETE FROM courses WHERE title LIKE :m')->execute(['m' => MARCHIO . '%']);
$pdo->prepare('DELETE FROM `groups` WHERE name LIKE :m')->execute(['m' => MARCHIO . '%']);

// --- un mondo ---------------------------------------------------------------

/**
 * @return array<string, int>
 */
function mondo(PDO $pdo, string $lettera, int $tutor, int $studente, int $admin): array
{
    $nome = MARCHIO . ' mondo ' . $lettera;

    $pdo->prepare('INSERT INTO courses (title, slug, description, is_published, enrollment_mode, created_by)
                   VALUES (:t, :s, :d, 1, :m, :a)')
        ->execute([
            // Il corso di B e' «su richiesta» (10/10): in Gestione corsi la
            // colonna «Stato» ha cosi' due modalita' da mettere in ordine, e
            // nel catalogo dell'admin c'e' il modulo della richiesta, con il
            // contatore di «Due righe su di te» da misurare.
            'm' => $lettera === 'B' ? 'request' : 'open',
            't' => $nome,
            's' => 'prova-permessi-' . strtolower($lettera) . '-' . bin2hex(random_bytes(4)),
            // Quella di B e' piu' lunga dell'estratto delle schede (10/10): nel
            // catalogo dell'admin compare con i tre puntini e «Leggi tutto».
            'd' => $lettera === 'B'
                ? "Corso creato dalla verifica dei permessi. Ha una descrizione lunga apposta, su due paragrafi:\n\n"
                    . 'nel catalogo deve comparire tagliata, con i tre puntini, e «Leggi tutto» la apre per intero.'
                : 'Corso creato dalla verifica dei permessi.',
            'a' => $admin,
        ]);
    $corso = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO `groups` (name, tutor_id) VALUES (:n, :t)')
        ->execute(['n' => $nome, 't' => $tutor]);
    $gruppo = (int) $pdo->lastInsertId();

    // E' questo legame — gruppo del tutor → corso — a decidere che cosa un
    // tutor puo' modificare (`CourseRights::tutorCourseIds`).
    $pdo->prepare('INSERT INTO group_course_access (group_id, course_id) VALUES (:g, :c)')
        ->execute(['g' => $gruppo, 'c' => $corso]);

    $pdo->prepare('INSERT INTO group_members (group_id, user_id) VALUES (:g, :u)')
        ->execute(['g' => $gruppo, 'u' => $studente]);

    $pdo->prepare('INSERT INTO enrollments (user_id, course_id) VALUES (:u, :c)')
        ->execute(['u' => $studente, 'c' => $corso]);

    $pdo->prepare('INSERT INTO modules (course_id, title, position) VALUES (:c, :t, 0)')
        ->execute(['c' => $corso, 't' => $nome . ' modulo']);
    $modulo = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO lessons (module_id, title, content_html, position)
                   VALUES (:m, :t, :h, 0)')
        // Due paragrafi (09/10): il capolettera va solo all'inizio del primo,
        // e accessibilita.js lo verifica.
        ->execute(['m' => $modulo, 't' => $nome . ' lezione',
                   'h' => '<p>Contenuto della lezione, primo paragrafo.</p><p>Secondo paragrafo.</p>']);
    $lezione = (int) $pdo->lastInsertId();

    // Con `--lezioni-fatte` (permessi.js, 27/10) la lezione del modulo e'
    // fatta: il questionario e' il test d'uscita e si apre solo con le
    // lezioni del modulo completate, e quelle prove lo svolgono. Chi non
    // l'ha fatta (l'altra classe) prova il questionario chiuso.
    // accessibilita.js semina senza: guarda «Inizia da qui» sulla lezione.
    if (in_array('--lezioni-fatte', $GLOBALS['argv'] ?? [], true)) {
        $pdo->prepare('INSERT INTO lesson_progress (user_id, lesson_id) VALUES (:u, :l)')
            ->execute(['u' => $studente, 'l' => $lezione]);
    }

    $pdo->prepare('INSERT INTO quizzes (module_id, title, passing_score_pct) VALUES (:m, :t, 60)')
        ->execute(['m' => $modulo, 't' => $nome . ' quiz']);
    $quiz = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO quiz_questions (quiz_id, question_text, question_type, position)
                   VALUES (:q, :t, "single_choice", 0)')
        ->execute(['q' => $quiz, 't' => 'Domanda del mondo ' . $lettera . '?']);
    $domanda = (int) $pdo->lastInsertId();

    foreach ([['Giusta', 1], ['Sbagliata', 0]] as $i => [$testo, $giusta]) {
        $pdo->prepare('INSERT INTO quiz_options (question_id, option_text, is_correct, position)
                       VALUES (:d, :t, :c, :p)')
            ->execute(['d' => $domanda, 't' => $testo, 'c' => $giusta, 'p' => $i]);
    }

    // --- i casi che i controlli di accessibilita' non vedevano ------------
    //
    // Il 06/10, montato l'ambiente con il database vero di Elena, sono usciti
    // sette difetti che con i dati di prova non comparivano mai: le pagine
    // che li avrebbero mostrati erano vuote, o mostravano un altro caso. Le
    // righe qui sotto li rendono visibili anche a chi non ha quel database,
    // e `accessibilita.js` apre le pagine con gli id che questa semina
    // restituisce invece di sperare che l'id 1 sia il caso giusto.

    // Una domanda vero/falso: e' il solo tipo il cui modulo di modifica
    // scriveva «Vero» e «Falso» fuori da un'etichetta.
    $pdo->prepare('INSERT INTO quiz_questions (quiz_id, question_text, question_type, position)
                   VALUES (:q, :t, "true_false", 1)')
        ->execute(['q' => $quiz, 't' => 'Affermazione del mondo ' . $lettera . '.']);
    $domandaVeroFalso = (int) $pdo->lastInsertId();

    foreach ([['Vero', 1], ['Falso', 0]] as $i => [$testo, $giusta]) {
        $pdo->prepare('INSERT INTO quiz_options (question_id, option_text, is_correct, position)
                       VALUES (:d, :t, :c, :p)')
            ->execute(['d' => $domandaVeroFalso, 't' => $testo, 'c' => $giusta, 'p' => $i]);
    }

    // Un materiale su una lezione **aperta**: quello del modulo chiuso non si
    // vede nella pagina della lezione, e il nome del file e' un comando a se'
    // che deve essere alto almeno 24 px.
    $materialeFile = __DIR__ . '/../storage/materials/prova-permessi.pdf';

    if (!is_dir(dirname($materialeFile))) {
        mkdir(dirname($materialeFile), 0775, true);
    }

    if (!is_file($materialeFile)) {
        file_put_contents($materialeFile, "%PDF-1.4\n% file di prova della verifica dei permessi\n");
    }

    $pdo->prepare('INSERT INTO lesson_materials (lesson_id, file_name, file_path, file_type, file_size_bytes)
                   VALUES (:l, "dispensa del mondo.pdf", "materials/prova-permessi.pdf", "application/pdf", :s)')
        ->execute(['l' => $lezione, 's' => filesize($materialeFile)]);
    $materiale = (int) $pdo->lastInsertId();

    // Un certificato emesso allo studente: senza, l'elenco dei certificati e
    // la colonna del report per gruppo restano vuoti, e una tabella vuota
    // non sfora mai. Si cancella con il corso, per cascata.
    //
    // **Il file deve esistere sul disco** (17/10), come quello del
    // materiale: senza, chi prova a scaricare il certificato di un altro
    // riceve 404 per il file mancante, e un controllo lo conterebbe come un
    // rifiuto del permesso. Fino al 17/10 il file non c'era.
    $certificatoFile = __DIR__ . '/../storage/certificates/prova-permessi.pdf';

    if (!is_dir(dirname($certificatoFile))) {
        mkdir(dirname($certificatoFile), 0775, true);
    }

    if (!is_file($certificatoFile)) {
        file_put_contents($certificatoFile, "%PDF-1.4\n% certificato di prova della verifica dei permessi\n");
    }

    $pdo->prepare('INSERT INTO certificates (user_id, course_id, certificate_code, file_path, issued_by)
                   VALUES (:u, :c, :k, "certificates/prova-permessi.pdf", :a)')
        ->execute([
            'u' => $studente,
            'c' => $corso,
            'k' => 'PROVA-' . $lettera . '-' . strtoupper(bin2hex(random_bytes(6))),
            'a' => $admin,
        ]);
    $certificato = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO live_sessions (module_id, group_id, title, starts_at, ends_at, meet_link, created_by)
                   VALUES (:m, :g, :t, DATE_ADD(NOW(), INTERVAL 3 DAY),
                           DATE_ADD(NOW(), INTERVAL 3 DAY) + INTERVAL 60 MINUTE,
                           "https://meet.google.com/prova-permessi", :a)')
        ->execute(['m' => $modulo, 'g' => $gruppo, 't' => $nome . ' incontro', 'a' => $admin]);
    $incontro = (int) $pdo->lastInsertId();

    // Un incontro gia' concluso, che nell'agenda finisce nello Storico.
    // Serve a provare che li' non si offra di metterlo in calendario: con
    // soli incontri futuri non ci sarebbe nessuno Storico da guardare.
    $pdo->prepare('INSERT INTO live_sessions (module_id, group_id, title, starts_at, ends_at, meet_link, created_by)
                   VALUES (:m, :g, :t, DATE_SUB(NOW(), INTERVAL 2 DAY),
                           DATE_SUB(NOW(), INTERVAL 2 DAY) + INTERVAL 60 MINUTE,
                           "https://meet.google.com/prova-permessi-concluso", :a)')
        ->execute(['m' => $modulo, 'g' => $gruppo, 't' => $nome . ' incontro concluso', 'a' => $admin]);
    $incontroConcluso = (int) $pdo->lastInsertId();

    // Un incontro dentro alla finestra d'ingresso: comincia fra cinque
    // minuti. Serve a provare che «Entra» compaia quando deve — con soli
    // incontri lontani la prova sarebbe verde anche se il comando non
    // comparisse mai.
    $pdo->prepare('INSERT INTO live_sessions (module_id, group_id, title, starts_at, ends_at, meet_link, created_by)
                   VALUES (:m, :g, :t, DATE_ADD(NOW(), INTERVAL 5 MINUTE),
                           DATE_ADD(NOW(), INTERVAL 65 MINUTE),
                           "https://meet.google.com/prova-permessi-imminente", :a)')
        ->execute(['m' => $modulo, 'g' => $gruppo, 't' => $nome . ' incontro imminente', 'a' => $admin]);
    $incontroImminente = (int) $pdo->lastInsertId();

    // --- un secondo modulo, chiuso da una data nel futuro ------------------
    //
    // Serve al rilascio progressivo (§8.7). Senza un modulo chiuso non c'e'
    // niente da provare a scavalcare: con uno, si puo' chiedere allo
    // studente iscritto — che quel corso lo puo' aprire legittimamente — di
    // raggiungerne la lezione, il quiz, il materiale e l'incontro scrivendo
    // l'indirizzo. Sono quattro ingressi distinti, e il controllo va in
    // ciascuno.
    //
    // La data e' relativa a NOW() e non scritta a mano: un file di prova con
    // dentro "2027-01-01" smette di provare quello che prova nel 2027.

    $pdo->prepare('INSERT INTO modules (course_id, title, position, available_from)
                   VALUES (:c, :t, 1, DATE_ADD(NOW(), INTERVAL 30 DAY))')
        ->execute(['c' => $corso, 't' => $nome . ' modulo chiuso']);
    $moduloChiuso = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO lessons (module_id, title, content_html, position)
                   VALUES (:m, :t, :h, 0)')
        ->execute([
            'm' => $moduloChiuso,
            't' => $nome . ' lezione chiusa',
            'h' => '<p>Contenuto non ancora disponibile.</p>',
        ]);
    $lezioneChiusa = (int) $pdo->lastInsertId();

    // **Il file deve esistere davvero sul disco.** Senza, la richiesta
    // arriverebbe in fondo e risponderebbe 404 per il file mancante: un
    // rifiuto che il controllo conterebbe come buono, mentre del permesso
    // non avrebbe provato niente. E' un verde falso, ed e' stato trovato
    // proprio rompendo di proposito la regola della data per vedere se il
    // controllo diventava rosso: tre prove su quattro lo diventavano,
    // questa no.
    $materialeFile = __DIR__ . '/../storage/materials/prova-permessi.pdf';

    if (!is_dir(dirname($materialeFile))) {
        mkdir(dirname($materialeFile), 0775, true);
    }

    if (!is_file($materialeFile)) {
        file_put_contents($materialeFile, "%PDF-1.4\n% file di prova della verifica dei permessi\n");
    }

    $pdo->prepare('INSERT INTO lesson_materials (lesson_id, file_name, file_path, file_type, file_size_bytes)
                   VALUES (:l, "dispensa.pdf", "materials/prova-permessi.pdf", "application/pdf", :s)')
        ->execute(['l' => $lezioneChiusa, 's' => filesize($materialeFile)]);
    $materialeChiuso = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO quizzes (module_id, title, passing_score_pct) VALUES (:m, :t, 60)')
        ->execute(['m' => $moduloChiuso, 't' => $nome . ' quiz chiuso']);
    $quizChiuso = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO live_sessions (module_id, group_id, title, starts_at, ends_at, meet_link, created_by)
                   VALUES (:m, :g, :t, DATE_ADD(NOW(), INTERVAL 31 DAY),
                           DATE_ADD(NOW(), INTERVAL 31 DAY) + INTERVAL 60 MINUTE,
                           "https://meet.google.com/prova-permessi-chiuso", :a)')
        ->execute(['m' => $moduloChiuso, 'g' => $gruppo, 't' => $nome . ' incontro chiuso', 'a' => $admin]);
    $incontroChiuso = (int) $pdo->lastInsertId();

    // Un tentativo dello studente sul quiz del suo mondo (17/10): la pagina
    // del tentativo la apre lo staff dal report dello studente, e prima la
    // apriva qualunque tutor o assistente, di qualunque studente. Non
    // superato, perche' non cambi niente di cio' che lo studente vede nel
    // corso (rilascio, certificato, «Riprendi da qui»).
    $pdo->prepare('INSERT INTO quiz_attempts (user_id, quiz_id, score_pct, passed) VALUES (:u, :q, 0, 0)')
        ->execute(['u' => $studente, 'q' => $quiz]);
    $tentativo = (int) $pdo->lastInsertId();

    return [
        'tentativo' => $tentativo,
        'corso' => $corso,
        'gruppo' => $gruppo,
        'modulo' => $modulo,
        'lezione' => $lezione,
        'quiz' => $quiz,
        'domanda' => $domanda,
        'domanda_vero_falso' => $domandaVeroFalso,
        'materiale' => $materiale,
        'certificato' => $certificato,
        'incontro' => $incontro,
        'incontro_concluso' => $incontroConcluso,
        'incontro_imminente' => $incontroImminente,
        'studente' => $studente,
        'tutor' => $tutor,
        'modulo_chiuso' => $moduloChiuso,
        'lezione_chiusa' => $lezioneChiusa,
        'materiale_chiuso' => $materialeChiuso,
        'quiz_chiuso' => $quizChiuso,
        'incontro_chiuso' => $incontroChiuso,
    ];
}

$a = mondo($pdo, 'A', $tutorA, $studenteA, $admin);
$b = mondo($pdo, 'B', $tutorB, $studenteB, $admin);

// L'assistente segue il tutor di A e **non** quello di B: e' cosi' che si
// vede se il suo perimetro e' davvero quello del proprio tutor.
$pdo->prepare('DELETE FROM assistant_tutors WHERE assistant_id = :a')->execute(['a' => $assistente]);
$pdo->prepare('INSERT INTO assistant_tutors (assistant_id, tutor_id) VALUES (:a, :t)')
    ->execute(['a' => $assistente, 't' => $tutorA]);

// --- le foto del profilo e la pagina del gruppo (06/10) --------------------
//
// Chi vede la foto di chi lo decide `GroupPeers`. Per provarlo servono foto
// **vere sul disco**: senza file la richiesta risponderebbe 404 per la foto
// mancante, cioe' un rifiuto che il controllo conterebbe come buono senza
// aver provato la regola — lo stesso verde falso del materiale chiuso. Per
// questo ce l'hanno lo studente di A, lo studente di B e i due tutor (dal
// 09/10 un tutor ha sempre una foto, e la sua e' anche quella del benvenuto),
// e l'admin fa la controprova sulla foto di B.

function fotoDiProva(PDO $pdo, int $userId, array $colore): void
{
    $relativo = 'avatars/' . $userId . '/prova-permessi.png';
    $assoluto = __DIR__ . '/../storage/' . $relativo;

    if (!is_dir(dirname($assoluto))) {
        mkdir(dirname($assoluto), 0775, true);
    }

    if (!is_file($assoluto)) {
        $img = imagecreatetruecolor(96, 96);
        imagefill($img, 0, 0, imagecolorallocate($img, $colore[0], $colore[1], $colore[2]));
        imagepng($img, $assoluto);
        imagedestroy($img);
    }

    $pdo->prepare('UPDATE users SET avatar_path = :p WHERE id = :id')
        ->execute(['p' => $relativo, 'id' => $userId]);
}

fotoDiProva($pdo, $studenteA, [79, 114, 86]);
fotoDiProva($pdo, $studenteB, [160, 90, 60]);
fotoDiProva($pdo, $tutorA, [70, 90, 140]);
fotoDiProva($pdo, $tutorB, [140, 70, 90]);

// Le presentazioni (06/10). Il tutor e lo studente di A ne hanno una, e una
// la ha lo studente di B: e' quella che la pagina del gruppo di A non deve
// mostrare. Le frasi sono riconoscibili apposta, perche' `permessi.js` le
// cerca nel testo della pagina.
$presentazione = $pdo->prepare('UPDATE users SET bio = :b WHERE id = :id');
$presentazione->execute(['id' => $tutorA, 'b' => "Presentazione del tutor del mondo A.\nSeconda riga, dopo un a capo."]);
$presentazione->execute(['id' => $studenteA, 'b' => 'Presentazione dello studente del mondo A.']);
$presentazione->execute(['id' => $studenteB, 'b' => 'Presentazione dello studente del mondo B, che A non deve leggere.']);

// Il benvenuto del tutor (07/10): uno per il tutor di ciascun mondo, nel
// suo corso, con l'audio vero sul disco; la foto e' quella del profilo
// (09/10), seminata qui sopra. Come per le foto del profilo: senza file, un
// rifiuto sarebbe verde per il motivo sbagliato. L'audio non e' un MP3 che si
// possa ascoltare: ai controlli serve che esista e che arrivi a chi deve.
function benvenutoDiProva(PDO $pdo, int $corso, int $tutor, string $lettera): int
{
    $cartella = __DIR__ . '/../storage/welcomes/' . $corso;

    if (!is_dir($cartella)) {
        mkdir($cartella, 0775, true);
    }

    $audio = 'welcomes/' . $corso . '/prova-permessi.mp3';
    file_put_contents(__DIR__ . '/../storage/' . $audio, "ID3\x03\x00\x00\x00\x00\x00\x00" . str_repeat("\x00", 2048));

    $pdo->prepare('INSERT INTO course_tutor_welcomes (course_id, tutor_id, audio_path, transcript)
                   VALUES (:c, :t, :a, :x)')
        ->execute([
            'c' => $corso,
            't' => $tutor,
            'a' => $audio,
            'x' => "Benvenuti nel corso del mondo " . $lettera . ".\nSono il vostro tutor.",
        ]);

    return (int) $pdo->lastInsertId();
}

$a['benvenuto'] = benvenutoDiProva($pdo, $a['corso'], $tutorA, 'A');

// Una copertina e una descrizione al corso del mondo A (07/10): la testa
// della pagina del corso — copertina a fascia, descrizione, benvenuto — si
// controlla solo se c'e' tutta. Prima i blocchi avevano quattro larghezze
// diverse e nessun controllo lo vedeva, perche' il corso di prova non aveva
// copertina.
$copertina = 'course-covers/prova-permessi.jpg';
if (!is_dir(__DIR__ . '/../storage/course-covers')) {
    mkdir(__DIR__ . '/../storage/course-covers', 0775, true);
}
$img = imagecreatetruecolor(1600, 900);
imagefill($img, 0, 0, imagecolorallocate($img, 79, 114, 86));
imagejpeg($img, __DIR__ . '/../storage/' . $copertina, 80);
imagedestroy($img);
$pdo->prepare('UPDATE courses SET cover_image = :c, description = :d WHERE id = :id')
    // Con il capolettera scritto a mano (25/11): accessibilita.js lo misura.
    ->execute(['c' => $copertina, 'd' => '<p class="capolettera">Il corso di prova del mondo A, con una descrizione di una riga.</p>', 'id' => $a['corso']]);
// Gli obiettivi (11/10): nel corso del mondo A quello del corso, con un
// elenco, e quello di tutti e due i moduli. Lo studente di A non ha fatto
// niente, quindi il modulo in corso e' il primo: li' l'obiettivo e' completo,
// nel modulo chiuso ridotto. Il mondo B resta senza, cioe' come un corso di
// prima.
$pdo->prepare('UPDATE courses SET objective = :o WHERE id = :id')
    ->execute(['o' => "Al termine del corso saprai:\n<ul>\n<li>riconoscere i <strong>permessi</strong> di ogni ruolo;</li>\n<li>provarli tutti.</li>\n</ul>", 'id' => $a['corso']]);
$pdo->prepare('UPDATE modules SET objective = :o WHERE id = :id')
    ->execute(['o' => 'Conoscere il mondo A e le sue <em>lezioni</em>.', 'id' => $a['modulo']]);
$pdo->prepare('UPDATE modules SET objective = :o WHERE id = :id')
    ->execute(['o' => 'Arrivare al modulo che si apre fra trenta giorni.', 'id' => $a['modulo_chiuso']]);
// La gerarchia dei moduli (11/10): un terzo modulo nel mondo A, aperto e
// con una lezione. Lo studente di A non ha fatto niente: il primo modulo e'
// in corso, quello chiuso e' il prossimo (aperto, con la data), e questo e'
// una riga «1 lezione» che si apre.
$pdo->prepare('INSERT INTO modules (course_id, title, objective, position) VALUES (:c, :t, :o, 2)')
    ->execute(['c' => $a['corso'], 't' => '[prova-permessi] mondo A modulo dopo', 'o' => 'Il passo che viene dopo.']);
$a['modulo_dopo'] = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO lessons (module_id, title, content_html, position) VALUES (:m, :t, :h, 0)')
    ->execute(['m' => $a['modulo_dopo'], 't' => '[prova-permessi] mondo A lezione dopo', 'h' => '<p>Una lezione del modulo dopo.</p>']);
$b['benvenuto'] = benvenutoDiProva($pdo, $b['corso'], $tutorB, 'B');

// Le domande (07/10): in ciascun corso una pubblicata sul primo modulo, una
// pubblicata sul corso in generale, una in attesa assegnata al tutor del
// mondo e una scartata. L'archivio, la pagina «Domande» e i permessi hanno
// sempre qualcosa da mostrare e da negare.
function domandeDiProva(PDO $pdo, array $mondo, int $studente, int $tutor, string $lettera): void
{
    $ins = $pdo->prepare(
        'INSERT INTO course_questions (course_id, module_id, student_id, tutor_id, question, answer, status, answered_by, answered_at)
         VALUES (:c, :m, :s, :t, :q, :a, :st, :by, :at)'
    );
    $righe = [
        [$mondo['modulo'], 'Domanda pubblicata sul modulo del mondo ' . $lettera . '?', 'Risposta del tutor del mondo ' . $lettera . '.', 'published'],
        [null, 'Domanda pubblicata sul corso in generale del mondo ' . $lettera . '?', 'Risposta generale del mondo ' . $lettera . '.', 'published'],
        [$mondo['modulo'], 'Domanda in attesa del mondo ' . $lettera . '?', null, 'pending'],
        [null, 'Domanda scartata del mondo ' . $lettera . '?', null, 'discarded'],
    ];
    foreach ($righe as [$modulo, $domanda, $risposta, $stato]) {
        $ins->execute([
            // In attesa senza tutor: dal 09/10 risponde l'esperto, l'admin.
            'c' => $mondo['corso'], 'm' => $modulo, 's' => $studente, 't' => $stato === 'pending' ? null : $tutor, 'q' => $domanda, 'a' => $risposta,
            'st' => $stato, 'by' => $stato === 'pending' ? null : $tutor, 'at' => $stato === 'pending' ? null : date('Y-m-d H:i:s'),
        ]);
        if ($stato === 'pending') {
            $GLOBALS['domandaInAttesa'][$lettera] = (int) $pdo->lastInsertId();
        }
        if ($stato === 'published' && $modulo !== null) {
            $GLOBALS['domandaPubblicata'][$lettera] = (int) $pdo->lastInsertId();
        }
    }
}

domandeDiProva($pdo, $a, $studenteA, $tutorA, 'A');
domandeDiProva($pdo, $b, $studenteB, $tutorB, 'B');
$a['domanda_in_attesa'] = $GLOBALS['domandaInAttesa']['A'];
$b['domanda_in_attesa'] = $GLOBALS['domandaInAttesa']['B'];
$a['domanda_pubblicata'] = $GLOBALS['domandaPubblicata']['A'];
$b['domanda_pubblicata'] = $GLOBALS['domandaPubblicata']['B'];

// La Bacheca (17/10): in ogni mondo tre categorie (la terza giallo chiaro:
// il suo titolo, scurito, deve leggersi, e i controlli del contrasto lo vedono) — una con le risorse,
// una con una sola, una vuota (il riquadro «Nessuna risorsa») — e
// in quella piena una risorsa del tutor con il file, in evidenza; una
// dello studente con un link; una proposta in attesa e una non pubblicata.
// Lo studente si tiene la risorsa del tutor, racconta come l'ha usata, e
// ha un racconto nascosto dal tutor sull'altra. Il file esiste sul disco,
// per lo stesso motivo del materiale: un 404 per il file mancante
// passerebbe per un rifiuto del permesso.
function bachecaDiProva(PDO $pdo, array $mondo, int $studente, int $tutor, string $lettera): array
{
    $file = __DIR__ . '/../storage/bacheca/prova-permessi.pdf';

    if (!is_dir(dirname($file))) {
        mkdir(dirname($file), 0775, true);
    }

    if (!is_file($file)) {
        file_put_contents($file, "%PDF-1.4\n% scheda di prova della bacheca\n");
    }

    $cat = $pdo->prepare('INSERT INTO board_categories (course_id, name, color, description, position) VALUES (:c, :n, :k, :d, :p)');
    $cat->execute(['c' => $mondo['corso'], 'n' => 'Comunicare con mio figlio', 'k' => '#4F7256', 'p' => 0,
        'd' => 'Ascolto e dialogo, i momenti di tensione, i conflitti, le frasi per aprire una conversazione.']);
    $categoria = (int) $pdo->lastInsertId();
    $cat->execute(['c' => $mondo['corso'], 'n' => 'Vita digitale', 'k' => '#015A5E', 'p' => 1,
        'd' => 'Smartphone e social, videogiochi e tempi, sicurezza online, come parlarne in famiglia.']);
    $categoria2 = (int) $pdo->lastInsertId();
    $cat->execute(['c' => $mondo['corso'], 'n' => 'Prendersi cura di sé come genitore', 'k' => '#FFF59D', 'p' => 2, 'd' => null]);
    $vuota = (int) $pdo->lastInsertId();

    $ris = $pdo->prepare(
        'INSERT INTO board_resources (course_id, category_id, module_id, author_id, title, kind, url, description, file_path, file_name, file_size,
                                      status, featured, published_at, created_at)
         VALUES (:c, :k, :m, :a, :t, :ki, :u, :d, :fp, :fn, :fs, :s, :f, :pa, NOW() - INTERVAL :g DAY)'
    );
    // Ogni risorsa ha il suo modulo (25/10): tutte in quello aperto, tranne
    // una nel modulo chiuso da una data, con il file sul disco come le altre
    // (senza, un download rifiutato sarebbe un 404 e non un permesso).
    $righe = [
        'risorsa' => [$categoria, $tutor, 'Dieci domande per aprire una conversazione ' . $lettera, 'scheda', null,
            'Una pagina di domande aperte da usare a tavola o in macchina, quando il dialogo sembra inceppato.',
            'bacheca/prova-permessi.pdf', 'dieci-domande.pdf', filesize($file), 'published', 1, 3],
        'risorsa_studente' => [$categoria, $studente, 'Ascoltare senza correggere ' . $lettera, 'podcast', 'https://esempio.invalid/podcast',
            "Una puntata breve su come ascoltare un figlio arrabbiato.\nProva a ripetere con parole tue quello che ha detto.",
            null, null, null, 'published', 0, 2],
        'risorsa_digitale' => [$categoria2, $tutor, 'Lo smartphone in camera di notte ' . $lettera, 'articolo', 'https://esempio.invalid/articolo',
            'Un articolo su sonno e schermi, con proposte concrete.', null, null, null, 'published', 0, 1],
        'proposta' => [$categoria, $studente, 'Un’app per i compiti condivisi ' . $lettera, 'altro', 'https://esempio.invalid/app',
            'Un’app gratuita per dividere le faccende di casa tra fratelli.', null, null, null, 'pending', 0, 1],
        'scartata' => [$categoria, $studente, 'Una proposta non pubblicata ' . $lettera, 'altro', null,
            'Questa il tutor non l’ha pubblicata.', null, null, null, 'discarded', 0, 4],
        'risorsa_chiusa' => [$categoria, $tutor, 'Per il modulo che si apre fra trenta giorni ' . $lettera, 'scheda', null,
            'Una scheda che lo studente vedrà quando il modulo si apre.',
            'bacheca/prova-permessi.pdf', 'modulo-chiuso.pdf', filesize($file), 'published', 0, 1],
    ];
    /** @var array<string, int> $ids */
    $ids = [];

    foreach ($righe as $chiave => [$k, $a, $t, $ki, $u, $d, $fp, $fn, $fs, $st, $f, $giorni]) {
        $ris->execute(['c' => $mondo['corso'], 'k' => $k, 'm' => $chiave === 'risorsa_chiusa' ? $mondo['modulo_chiuso'] : $mondo['modulo'], 'a' => $a, 't' => $t, 'ki' => $ki, 'u' => $u, 'd' => $d,
            'fp' => $fp, 'fn' => $fn, 'fs' => $fs, 's' => $st, 'f' => $f,
            'pa' => $st === 'published' ? date('Y-m-d H:i:s', time() - $giorni * 86400) : null, 'g' => $giorni]);
        $ids['bacheca_' . $chiave] = (int) $pdo->lastInsertId();
    }

    $pdo->prepare('INSERT INTO board_saves (user_id, resource_id) VALUES (:u, :r)')
        ->execute(['u' => $studente, 'r' => $ids['bacheca_risorsa']]);
    $uso = $pdo->prepare('INSERT INTO board_uses (resource_id, user_id, body, hidden_at, hidden_by) VALUES (:r, :u, :b, :h, :by)');
    $uso->execute(['r' => $ids['bacheca_risorsa'], 'u' => $studente, 'b' => 'L’ho provata a cena: la terza domanda ha funzionato.', 'h' => null, 'by' => null]);
    $ids['bacheca_uso'] = (int) $pdo->lastInsertId();
    $uso->execute(['r' => $ids['bacheca_risorsa_studente'], 'u' => $studente, 'b' => 'Un racconto che il tutor ha nascosto.',
        'h' => date('Y-m-d H:i:s'), 'by' => $tutor]);
    $ids['bacheca_uso_nascosto'] = (int) $pdo->lastInsertId();

    return $ids + ['bacheca_categoria' => $categoria, 'bacheca_categoria2' => $categoria2, 'bacheca_categoria_vuota' => $vuota];
}

$a += bachecaDiProva($pdo, $a, $studenteA, $tutorA, 'A');
$b += bachecaDiProva($pdo, $b, $studenteB, $tutorB, 'B');

// Un'altra classe dello stesso corso A (25/10): un gruppo con un tutor suo,
// il terzo, e uno studente. La risorsa e' di tutti, le persone della classe:
// lo studente di A non deve leggere il suo racconto ne' il suo nome sulla
// risorsa che ha proposto, e lui non deve leggere quelli dello studente di
// A; il tutor di A non legge quelli dell'altra classe, il terzo tutor non
// legge quelli del gruppo di A. Il terzo tutor e non il tutor di A, cosi' il
// perimetro del tutor di A non cambia; e un tutor ci vuole, perche' un
// gruppo senza mostra «—» nella colonna Tutor, e `ordinamento_pagine.js`
// salterebbe la prova dell'ordine alfabetico di quella colonna. Gli utenti
// restano fra una semina e l'altra, come i compagni.
$pdo->prepare(
    'INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at)
     VALUES (:e, :p, "Tutor", "Tre", "tutor", 1, NOW(), NOW())
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), role = "tutor", is_active = 1'
)->execute(['e' => 'tutor3@test.it', 'p' => password_hash('Password1!', PASSWORD_DEFAULT)]);
$tutorTre = utente($pdo, 'tutor3@test.it');
$pdo->prepare(
    'INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at, name_display)
     VALUES (:e, :p, "Studente", "Altrogruppo", "studente", 1, NOW(), NOW(), "full")
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), last_name = VALUES(last_name), is_active = 1, name_display = "full", welcome_seen_at = NOW()'
)->execute(['e' => 'altrogruppo@test.it', 'p' => password_hash('Password1!', PASSWORD_DEFAULT)]);
$altroGruppo = utente($pdo, 'altrogruppo@test.it');
$pdo->prepare('INSERT INTO `groups` (name, tutor_id) VALUES (:n, :t)')->execute(['n' => MARCHIO . ' mondo A altra classe', 't' => $tutorTre]);
$a['altra_classe'] = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO group_course_access (group_id, course_id) VALUES (:g, :c)')->execute(['g' => $a['altra_classe'], 'c' => $a['corso']]);
$pdo->prepare('INSERT INTO group_members (group_id, user_id) VALUES (:g, :u)')->execute(['g' => $a['altra_classe'], 'u' => $altroGruppo]);
$pdo->prepare('INSERT INTO enrollments (user_id, course_id) VALUES (:u, :c)')->execute(['u' => $altroGruppo, 'c' => $a['corso']]);
$pdo->prepare(
    'INSERT INTO board_resources (course_id, category_id, module_id, author_id, title, kind, url, description, status, decided_by, published_at)
     VALUES (:c, :k, :m, :a, :t, "articolo", "https://esempio.invalid/altra-classe", "Proposta da uno studente di un\'altra classe.", "published", :by, NOW())'
)->execute(['c' => $a['corso'], 'k' => $a['bacheca_categoria'], 'm' => $a['modulo'], 'a' => $altroGruppo,
    't' => 'Una risorsa proposta dall\'altra classe A', 'by' => $admin]);
$a['bacheca_risorsa_altra'] = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO board_uses (resource_id, user_id, body) VALUES (:r, :u, :b)')
    ->execute(['r' => $a['bacheca_risorsa'], 'u' => $altroGruppo, 'b' => 'Racconto dell’altra classe: lo leggono solo i suoi compagni.']);
$a['bacheca_uso_altra'] = (int) $pdo->lastInsertId();

// Chi e' atteso a un incontro (25/10, conflitti 1 e 2). L'incontro del
// mondo A ha modulo e gruppo: e' del solo gruppo, e lo studente dell'altra
// classe — iscritto allo stesso corso — non lo vede piu'. Un incontro di
// tutto il corso (solo il modulo) e' degli iscritti entro la sua fine che,
// quando e' stato creato, non avevano finito il corso: quello futuro e'
// dello studente di A e dell'altra classe, non di chi il corso l'aveva gia'
// finito; quello passato, creato venti giorni fa e finito dieci giorni fa,
// e' dello studente di A (iscritto da sessanta) e di chi ha finito ieri,
// non dello studente dell'altra classe, iscritto oggi. Chi ha finito ha gia'
// scelto come mostrare il nome: senza, ogni pagina lo porterebbe al primo
// accesso, che risponde 200 e farebbe passare per «consentito» un rifiuto.
$pdo->prepare('UPDATE enrollments SET enrolled_at = NOW() - INTERVAL 60 DAY WHERE user_id = :u AND course_id = :c')
    ->execute(['u' => $studenteA, 'c' => $a['corso']]);
$pdo->prepare(
    'INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at, name_display)
     VALUES (:e, :p, "Studente", "Finito", "studente", 1, NOW(), NOW(), "full")
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), is_active = 1, welcome_seen_at = NOW(), name_display = "full"'
)->execute(['e' => 'finito@test.it', 'p' => password_hash('Password1!', PASSWORD_DEFAULT)]);
$finito = utente($pdo, 'finito@test.it');
$pdo->prepare('INSERT INTO enrollments (user_id, course_id, enrolled_at, progress_pct, completed_at)
               VALUES (:u, :c, NOW() - INTERVAL 60 DAY, 100, NOW() - INTERVAL 1 DAY)')
    ->execute(['u' => $finito, 'c' => $a['corso']]);
$pdo->prepare('INSERT INTO live_sessions (module_id, group_id, title, starts_at, ends_at, meet_link, created_by)
               VALUES (:m, NULL, :t, DATE_ADD(NOW(), INTERVAL 4 DAY),
                       DATE_ADD(NOW(), INTERVAL 4 DAY) + INTERVAL 60 MINUTE,
                       "https://meet.google.com/prova-permessi-corso", :a)')
    ->execute(['m' => $a['modulo'], 't' => MARCHIO . ' mondo A incontro del corso', 'a' => $admin]);
$a['incontro_corso'] = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO live_sessions (module_id, group_id, title, starts_at, ends_at, meet_link, created_by, created_at)
               VALUES (:m, NULL, :t, NOW() - INTERVAL 10 DAY - INTERVAL 60 MINUTE, NOW() - INTERVAL 10 DAY,
                       "https://meet.google.com/prova-permessi-corso-passato", :a, NOW() - INTERVAL 20 DAY)')
    ->execute(['m' => $a['modulo'], 't' => MARCHIO . ' mondo A incontro del corso passato', 'a' => $admin]);
$a['incontro_corso_passato'] = (int) $pdo->lastInsertId();

// L'esperto risponde come la Bacheca (25/10, conflitto 4): una domanda
// pubblicata dello studente dell'altra classe, sul modulo aperto, e una
// dello studente di A sul modulo chiuso. Lo studente di A legge la prima
// senza il nome di chi l'ha fatta, e non legge la seconda nemmeno se e' sua;
// il tutor di A legge tutte e due, con il nome dello studente di A soltanto.
$domanda = $pdo->prepare(
    'INSERT INTO course_questions (course_id, module_id, student_id, question, answer, status, answered_by, answered_at)
     VALUES (:c, :m, :s, :q, :r, "published", :by, NOW())'
);
$domanda->execute(['c' => $a['corso'], 'm' => $a['modulo'], 's' => $altroGruppo,
    'q' => 'Domanda dell\'altra classe del mondo A?', 'r' => 'Risposta all\'altra classe.', 'by' => $admin]);
$a['domanda_altra_classe'] = (int) $pdo->lastInsertId();
$domanda->execute(['c' => $a['corso'], 'm' => $a['modulo_chiuso'], 's' => $studenteA,
    'q' => 'Domanda sul modulo chiuso del mondo A?', 'r' => 'Risposta sul modulo chiuso.', 'by' => $admin]);
$a['domanda_modulo_chiuso'] = (int) $pdo->lastInsertId();

// Le date dei moduli per gruppo (26/10, conflitto 3): un modulo del corso A
// che per il corso si apre fra trenta giorni, per l'altra classe si e'
// aperto ieri e per il gruppo di A si apre fra venti. Lo studente
// dell'altra classe ne apre la lezione, quello di A no, e vede la data del
// suo gruppo. L'altra classe e' iscritta da cinque giorni, cosi' l'apertura
// di ieri le deve l'email (e l'incontro del corso passato, finito dieci
// giorni fa, resta non suo).
$pdo->prepare('UPDATE enrollments SET enrolled_at = NOW() - INTERVAL 5 DAY WHERE user_id = :u AND course_id = :c')
    ->execute(['u' => $altroGruppo, 'c' => $a['corso']]);
// Con l'obiettivo, come gli altri moduli del corso A: la pagina del corso
// da staff li vuole tutti completi (`accessibilita.js`).
$pdo->prepare('INSERT INTO modules (course_id, title, objective, position, available_from) VALUES (:c, :t, :o, 3, NOW() + INTERVAL 30 DAY)')
    ->execute(['c' => $a['corso'], 't' => MARCHIO . ' mondo A modulo con le date del gruppo', 'o' => 'Aprirsi quando la classe è pronta.']);
$a['modulo_gruppo'] = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO lessons (module_id, title, content_html, position) VALUES (:m, :t, :h, 0)')
    ->execute(['m' => $a['modulo_gruppo'], 't' => MARCHIO . ' mondo A lezione con le date del gruppo', 'h' => '<p>Si apre con la data del gruppo.</p>']);
$a['lezione_gruppo'] = (int) $pdo->lastInsertId();
$dataGruppo = $pdo->prepare('INSERT INTO group_module_dates (group_id, module_id, available_from) VALUES (:g, :m, NOW() + INTERVAL :n DAY)');
$dataGruppo->execute(['g' => $a['altra_classe'], 'm' => $a['modulo_gruppo'], 'n' => -1]);
$dataGruppo->execute(['g' => $a['gruppo'], 'm' => $a['modulo_gruppo'], 'n' => 20]);
$a['data_gruppo_A'] = (string) $pdo->query("SELECT DATE_FORMAT(NOW() + INTERVAL 20 DAY, '%Y-%m-%d')")->fetchColumn();

// Lo studente seguito porta con se' solo i corsi che fa con chi lo segue
// (26/10, conflitto 4 su tutor e assistente). Un corso C senza gruppi, a cui
// lo studente di A e' iscritto da solo, con un tentativo e un certificato: il
// tutor di A, che lo segue nel corso A, non ne vede niente; l'admin si'.
// «Un corso…» perche' venga dopo «mondo A» in ordine alfabetico: lo
// studente che apre la Bacheca di un corso non suo torna al primo dei suoi.
$pdo->prepare('INSERT INTO courses (title, slug, description, is_published, enrollment_mode, created_by)
               VALUES (:t, :s, "Corso senza gruppi della verifica dei permessi.", 1, "open", :a)')
    ->execute(['t' => MARCHIO . ' un corso senza gruppi', 's' => 'prova-permessi-c-' . bin2hex(random_bytes(4)), 'a' => $admin]);
$c = ['corso' => (int) $pdo->lastInsertId()];
$pdo->prepare('INSERT INTO modules (course_id, title, position) VALUES (:c, :t, 0)')
    ->execute(['c' => $c['corso'], 't' => MARCHIO . ' corso senza gruppi, modulo']);
$c['modulo'] = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO quizzes (module_id, title, passing_score_pct) VALUES (:m, :t, 60)')
    ->execute(['m' => $c['modulo'], 't' => MARCHIO . ' corso senza gruppi, quiz']);
$c['quiz'] = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO enrollments (user_id, course_id) VALUES (:u, :c)')->execute(['u' => $studenteA, 'c' => $c['corso']]);
$pdo->prepare('INSERT INTO quiz_attempts (user_id, quiz_id, score_pct, passed) VALUES (:u, :q, 0, 0)')
    ->execute(['u' => $studenteA, 'q' => $c['quiz']]);
$c['tentativo'] = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO certificates (user_id, course_id, certificate_code, file_path, issued_by)
               VALUES (:u, :c, :k, "certificates/prova-permessi.pdf", :a)')
    ->execute(['u' => $studenteA, 'c' => $c['corso'], 'k' => 'PROVA-C-' . strtoupper(bin2hex(random_bytes(6))), 'a' => $admin]);
$c['certificato'] = (int) $pdo->lastInsertId();

// I contatti del benvenuto (07/10): il tutor di A ha l'email per gli
// studenti e il gruppo di A il link WhatsApp; il tutor di B e il suo gruppo
// no, e nel loro benvenuto non deve comparire niente. Si riscrivono a ogni
// semina, cosi' un controllo che li cambia non lascia tracce al giro dopo.
$pdo->prepare('UPDATE users SET contact_email = :e WHERE id = :id')
    ->execute(['e' => 'tutor.uno.studenti@example.invalid', 'id' => $tutorA]);
$pdo->prepare('UPDATE users SET contact_email = NULL WHERE id = :id')->execute(['id' => $tutorB]);
$pdo->prepare('UPDATE `groups` SET whatsapp_url = :u WHERE id = :id')
    ->execute(['u' => 'https://chat.whatsapp.com/ProvaPermessiMondoA', 'id' => $a['gruppo']]);

// Un gruppo con abbastanza persone da fare un cerchio, per i controlli di
// accessibilita': con il solo studente del mondo A ci sarebbe un punto, non
// un cerchio, e i nomi sui due fianchi non si vedrebbero mai. Otto
// partecipanti — lo studente di A e sette compagni senza foto, cosi' si
// vedono anche le iniziali — e il tutor di A al centro. Uno dei nomi e'
// lungo apposta: e' lui che deve andare a capo senza uscire dalla pagina.
//
// I compagni sono utenti veri e restano fra una semina e l'altra (come
// `nuovo@test.it`); il gruppo invece si cancella e si ricrea con il marchio.
$pdo->prepare('INSERT INTO `groups` (name, tutor_id) VALUES (:n, :t)')
    ->execute(['n' => MARCHIO . ' cerchio', 't' => $tutorA]);
$gruppoCerchio = (int) $pdo->lastInsertId();

$pdo->prepare('INSERT INTO group_members (group_id, user_id) VALUES (:g, :u)')
    ->execute(['g' => $gruppoCerchio, 'u' => $studenteA]);

for ($n = 1; $n <= 7; $n++) {
    $pdo->prepare(
        'INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, welcome_seen_at)
         VALUES (:e, :p, :nome, :cognome, "studente", 1, NOW(), NOW())
         ON DUPLICATE KEY UPDATE first_name = VALUES(first_name), last_name = VALUES(last_name)'
    )->execute([
        'e' => 'compagno' . $n . '@test.it',
        'p' => password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT),
        'nome' => $n === 3 ? 'Compagna' : 'Compagno',
        'cognome' => $n === 3 ? 'con un nome davvero molto lungo Bartolomeo-Castiglioni' : (string) $n,
    ]);

    $pdo->prepare('INSERT INTO group_members (group_id, user_id) VALUES (:g, :u)')
        ->execute(['g' => $gruppoCerchio, 'u' => utente($pdo, 'compagno' . $n . '@test.it')]);
}

// Come compaiono agli altri studenti (07/10): il compagno 5 ha scelto le
// sole iniziali, il 6 il solo nome, gli altri il predefinito. Si riscrive a
// ogni semina, cosi' una prova che lo cambia non lascia tracce.
$pdo->exec("UPDATE users SET name_display = 'full' WHERE email LIKE 'compagno%@test.it' OR email IN ('stud@test.it', 'strano@test.it')");

// Il primo accesso (08/10): chi non ha ancora scelto come lo vedono gli
// altri va alla pagina «Primo accesso». Gli studenti delle prove hanno gia'
// scelto (qui sopra); lo studente «al primo accesso» no, e «primo@test.it»
// ha in piu' una password temporanea da cambiare, come chi riceve le
// credenziali per email. Si rimettono cosi' a ogni semina.
$pdo->exec("UPDATE users SET name_display = NULL WHERE email = 'nuovo@test.it'");
$pdo->prepare(
    'INSERT INTO users (email, password_hash, first_name, last_name, role, is_active, email_verified_at, must_change_password, name_display)
     VALUES (:e, :p, :n, :c, "studente", 1, NOW(), 1, NULL)
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), must_change_password = 1, name_display = NULL,
                             password_changed_at = NULL, welcome_seen_at = NULL'
)->execute([
    'e' => 'primo@test.it',
    'p' => password_hash('Password1!', PASSWORD_DEFAULT),
    'n' => 'Marta',
    'c' => 'Rossi',
]);
$pdo->exec("UPDATE users SET name_display = 'initials' WHERE email = 'compagno5@test.it'");
$pdo->exec("UPDATE users SET name_display = 'first' WHERE email = 'compagno6@test.it'");

// La compagna dal nome lungo ha anche la presentazione piu' lunga possibile,
// mille caratteri e una parola senza spazi: e' lei che deve stare nella
// scheda senza farla uscire dallo schermo, sul telefono come su computer.
$lunga = 'Unaparolalunghissimasenzaspazichenonsapreidovemandareacapo'
    . str_repeat(' Una frase qualunque per arrivare al limite.', 30);
$presentazione->execute([
    'id' => utente($pdo, 'compagno3@test.it'),
    'b' => mb_substr($lunga, 0, 1000),
]);

// Il giro del cerchio (12/10): nel gruppo da otto, una domanda passata con
// una risposta e la domanda aperta del tutor di A, con tre risposte: una
// normale, una lunga quanto il limite con una parola senza spazi (deve
// restare nella scheda), e una nascosta dal tutor. Lo studente di A non ha
// risposto: vede il campo per farlo.
$pdo->prepare("INSERT INTO group_questions (group_id, author_id, question, created_at)
               VALUES (:g, :a, 'Com\u{2019}è andata la prima settimana?', NOW() - INTERVAL 7 DAY)")
    ->execute(['g' => $gruppoCerchio, 'a' => $tutorA]);
$domandaPassata = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO group_answers (question_id, user_id, answer) VALUES (:q, :u, :r)')
    ->execute(['q' => $domandaPassata, 'u' => utente($pdo, 'compagno1@test.it'), 'r' => 'Bene, ma la mattina non trovo mai il momento.']);
$pdo->prepare("INSERT INTO group_questions (group_id, author_id, question)
               VALUES (:g, :a, 'Che cosa ti porti via dal secondo modulo?')")
    ->execute(['g' => $gruppoCerchio, 'a' => $tutorA]);
$domandaAperta = (int) $pdo->lastInsertId();
$risposta = $pdo->prepare('INSERT INTO group_answers (question_id, user_id, answer, hidden_at, hidden_by)
                           VALUES (:q, :u, :r, :h, :b)');
$risposta->execute(['q' => $domandaAperta, 'u' => utente($pdo, 'compagno1@test.it'),
    'r' => 'Fermarmi un attimo prima di rispondere ai bambini, anche quando ho fretta.', 'h' => null, 'b' => null]);
$risposta->execute(['q' => $domandaAperta, 'u' => utente($pdo, 'compagno3@test.it'),
    'r' => mb_substr('Unaparolalunghissimasenzaspazichenonsapreidovemandareacapo' . str_repeat(' e poi ancora qualche parola', 10), 0, 200),
    'h' => null, 'b' => null]);
$risposta->execute(['q' => $domandaAperta, 'u' => utente($pdo, 'compagno2@test.it'),
    'r' => 'Una risposta che il tutor ha nascosto.', 'h' => date('Y-m-d H:i:s'), 'b' => $tutorA]);
$rispostaNascosta = (int) $pdo->lastInsertId();

echo json_encode([
    'utenti' => [
        'admin' => $admin,
        'tutorA' => $tutorA,
        'tutorB' => $tutorB,
        'assistente' => $assistente,
        'studenteA' => $studenteA,
        'studenteB' => $studenteB,
        'studenteNuovo' => $studenteNuovo,
        'altroGruppo' => $altroGruppo,
        'tutorTre' => $tutorTre,
        'finito' => $finito,
    ],
    'gruppo_cerchio' => $gruppoCerchio,
    'domanda_aperta' => $domandaAperta,
    'risposta_nascosta' => $rispostaNascosta,
    'A' => $a,
    'B' => $b,
    'C' => $c,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
