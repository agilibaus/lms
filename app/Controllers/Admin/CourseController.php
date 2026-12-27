<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Admin\TutorWelcomeController;
use App\Auth\Auth;
use App\Auth\CourseRights;
use App\Auth\StudentScope;
use App\Core\CorsiAPagamento;
use App\Core\CourseCover;
use App\Core\Mail\Mailer;
use App\Core\TestoBreve;
use App\Core\Url;
use App\Core\View;
use App\Models\BoardModel;
use App\Models\CourseModel;
use App\Models\TreParoleModel;
use App\Models\EnrollmentModel;
use App\Models\EnrollmentRequestModel;
use App\Models\GroupModel;
use App\Models\IncontriPrevistiModel;
use App\Models\TutorWelcomeModel;
use App\Models\UserModel;
use App\Core\Errore;

/**
 * Gestione corsi e iscrizioni individuali.
 *
 * Creazione con `course.create`, modifica con `course.edit`,
 * eliminazione con `course.delete`.
 */
class CourseController extends AdminController
{
    /**
     * Quanto puo' essere lunga la descrizione del corso: 3.000 caratteri,
     * chiesto da Alessandro il 10/10. Dall'11/10 conta il testo visibile,
     * perche' la descrizione accetta qualche tag: il controllo e' qui, in
     * `rifiutaOltreIlLimite()`, e il contatore conta allo stesso modo.
     */
    public const MAX_DESCRIPTION_CHARS = 3000;

    /**
     * L'obiettivo del corso: facoltativo, al massimo 1.000 caratteri, con il
     * contatore (11/10, Alessandro). Dove si mostra agli studenti non e'
     * ancora deciso.
     *
     * Obiettivo e descrizione accettano qualche tag HTML (`TestoBreve`), e il
     * limite conta solo il testo visibile: oltre il limite il salvataggio si
     * rifiuta e il modulo torna con il testo scritto (`RIPRENDI`).
     */
    public const MAX_OBJECTIVE_CHARS = 1000;

    /** La chiave di sessione del modulo da riproporre dopo un rifiuto. */
    private const RIPRENDI = 'corso_da_riprendere';

    public function index(array $params = []): void
    {
        Auth::requirePermission('course.create', 'course.edit', 'course.delete');

        // Il tutor vede i corsi dei suoi gruppi (26/10): li' trova il suo
        // benvenuto e i suoi studenti; i contenuti li modifica l'admin.
        // Il supervisore (30/10) vede i corsi in bozza, come l'admin li vede
        // tutti; i pubblicati, per lui, non ci sono.
        $supervisore = Auth::hasRole('supervisore');
        $tutor = !Auth::hasRole('admin') && !$supervisore;
        $suoi = $supervisore ? CourseModel::idsInBozza() : CourseRights::courseIdsFor((int) Auth::id());

        View::render('admin/courses/index', [
            'pageTitle' => 'Gestione corsi',
            'courses' => $tutor || $supervisore
                ? array_values(array_filter(CourseModel::allForStaff(), static fn (array $c): bool => in_array((int) $c['id'], $suoi, true)))
                : CourseModel::allForStaff(),
            'tutor' => $tutor,
            'supervisore' => $supervisore,
            'canCreate' => Auth::can('course.create'),
            'canDelete' => Auth::can('course.delete'),
            // Solo le richieste dei corsi che chi guarda puo' gestire (13/10):
            // un tutor non deve leggere richieste che non puo' ne' vedere ne'
            // decidere. Per l'admin `editableCourseIds()` e' null, cioe' tutte.
            'pendingRequests' => $supervisore ? 0 : EnrollmentRequestModel::countPending(CourseRights::editableCourseIds()),
        ]);
    }

    public function createForm(array $params = []): void
    {
        Auth::requirePermission('course.create');

        View::render('admin/courses/form', [
            'pageTitle' => 'Nuovo corso',
            'course' => self::riprendi(0),
        ]);
    }

    public function store(array $params = []): void
    {
        Auth::requirePermission('course.create');

        $data = $this->dataFromPost();

        if ($data['title'] === '') {
            $this->fail('Il titolo del corso è obbligatorio.', '/admin/courses/create');
        }

        $modalita = self::modalitaDaSalvare($data['enrollment_mode'], null);
        $data['enrollment_mode'] = $modalita;

        $this->rifiutaOltreIlLimite($data, 0, '/admin/courses/create');

        // Nessuna delle due e' gia' scelta: una regola che non si e' vista non
        // si scopre a corso avviato (25/12).
        if ($data['completato_con'] === null) {
            $this->riproponi($data, 0, '/admin/courses/create', 'Scegli quando il corso è completato.');
        }

        $this->rifiutaIncontri($data, 0, '/admin/courses/create');

        $pagamento = $this->pagamentoDaSalvare($data, $modalita, null, '/admin/courses/create');

        $courseId = CourseModel::create(
            $data['title'],
            CourseModel::uniqueSlug($data['slug'] !== '' ? $data['slug'] : $data['title']),
            $data['description'],
            // Il corso del supervisore nasce in bozza: pubblica l'admin (30/10).
            Auth::hasRole('supervisore') ? false : $data['is_published'],
            (int) Auth::id(),
            $modalita,
            $data['objective'],
            // La bozza del supervisore nasce presso di lui (14/11): la modifica
            // lui, l'Amministratore la legge finche' non gli passa.
            Auth::hasRole('supervisore') ? 'supervisore' : 'amministratore'
        );

        if ($pagamento !== null) {
            CourseModel::impostaPagamento($courseId, $pagamento['prezzo'], $pagamento['link'], $pagamento['plink']);
        }

        CourseModel::impostaCompletatoCon($courseId, $data['completato_con']);
        CourseModel::impostaIncontriPrevisti($courseId, (int) $data['incontri'] ?: null);
        TreParoleModel::imposta($courseId, $data['three_words']);

        $this->success('Corso creato.', '/admin/courses/' . $courseId . '/edit');
    }

    public function editForm(array $params): void
    {
        Auth::requirePermission('course.edit', 'course.build');

        // L'admin modifica il corso; il tutor apre la pagina dei corsi dei
        // suoi gruppi per il suo benvenuto e i suoi studenti, in sola lettura
        // (26/10, conflitti 1 e 3). Una bozza la apre in sola lettura anche
        // chi non la ha presso di se' (14/11): l'Amministratore quella presso
        // il supervisore, il supervisore quella presso l'Amministratore.
        $solaLettura = CourseRights::leggeLaBozza((int) $params['id']);
        $tutor = !$solaLettura && !CourseRights::canEdit((int) $params['id']);

        if ($tutor && !in_array((int) $params['id'], CourseRights::courseIdsFor((int) Auth::id()), true)) {
            CourseRights::requireEdit((int) $params['id']);
        }

        $course = CourseModel::find((int) $params['id']);

        if ($course === null) {
            $this->notFound('Corso non trovato.');
            return;
        }

        $enrolled = EnrollmentModel::forCourse((int) $course['id']);
        $enrolledIds = array_map(static fn (array $row): int => (int) $row['user_id'], $enrolled);

        if ($tutor) {
            $suoi = StudentScope::studentiNelCorso((int) $course['id']) ?? [];
            $enrolled = array_values(array_filter($enrolled, static fn (array $r): bool => in_array((int) $r['user_id'], $suoi, true)));
        }

        View::render('admin/courses/edit', [
            'pageTitle' => $course['title'],
            'tutor' => $tutor,
            // Il supervisore costruisce i contenuti: niente iscritti, richieste
            // e report (30/10).
            'supervisore' => Auth::hasRole('supervisore'),
            'course' => array_merge($course, self::riprendi((int) $course['id']) ?? []),
            'requests' => $tutor ? [] : EnrollmentRequestModel::pendingForCourse((int) $course['id']),
            'enrollments' => $enrolled,
            'availableStudents' => $tutor ? [] : array_values(array_filter(
                UserModel::byRoles(['studente']),
                static fn (array $u): bool => !in_array((int) $u['id'], $enrolledIds, true)
            )),
            // Dal primo iscritto non si cambia piu' quando il corso e'
            // completato (25/12).
            'completatoBloccato' => $enrolledIds !== [],
            'canDelete' => Auth::can('course.delete'),
            // Dal database, non dal modulo riproposto: a una bozza non si
            // iscrive nessuno (06/11).
            'bozza' => (int) $course['is_published'] === 0,
            // Il passaggio della bozza (14/11): presso chi e', se chi guarda la
            // legge soltanto, e quale comando ha.
            'presso' => CourseRights::presso((int) $course['id']),
            'solaLettura' => $solaLettura,
            'puoInviare' => Auth::hasRole('supervisore') && CourseRights::presso((int) $course['id']) === 'supervisore',
            'puoRiprendere' => Auth::hasRole('admin') && CourseRights::presso((int) $course['id']) === 'supervisore',
            // L'admin vede il blocco di ogni tutor del corso, il tutor solo il
            // proprio; chi non ne puo' gestire nessuno, la sezione non la vede.
            'welcomes' => Auth::can('course.welcome') || Auth::can('course.welcome_own')
                ? array_values(array_filter(
                    TutorWelcomeModel::tutorsForCourse((int) $course['id']),
                    static fn (array $w): bool => TutorWelcomeController::puoGestire((int) $w['tutor_id'])
                ))
                : null,
            // Le categorie della bacheca (17/10): solo per chi le gestisce.
            'bacheca' => Auth::can('board.manage') ? BoardModel::categorie((int) $course['id']) : null,
        ]);
    }

    public function update(array $params): void
    {
        Auth::requirePermission('course.edit', 'course.build');
        CourseRights::requireEdit((int) $params['id']);

        $course = CourseModel::find((int) $params['id']);

        if ($course === null) {
            $this->notFound('Corso non trovato.');
            return;
        }

        $id = (int) $course['id'];
        $redirect = '/admin/courses/' . $id . '/edit';
        $data = $this->dataFromPost();

        if ($data['title'] === '') {
            $this->fail('Il titolo del corso è obbligatorio.', $redirect);
        }

        $modalita = self::modalitaDaSalvare($data['enrollment_mode'], $course);
        $data['enrollment_mode'] = $modalita;

        $this->rifiutaOltreIlLimite($data, $id, $redirect);

        // Quando il corso e' completato si sceglie finche' non ha iscritti
        // (25/12): dal primo, le voci sono spente e non arrivano, e resta
        // com'era. Una scelta diversa arriva solo se qualcuno si e' iscritto
        // mentre la pagina era aperta, o a mano.
        if ($data['completato_con'] !== null && $data['completato_con'] !== $course['completato_con']
            && EnrollmentModel::quantiNelCorso($id) > 0) {
            $data['completato_con'] = null;
            $this->riproponi($data, $id, $redirect, 'Il corso ha già degli iscritti: non si può più cambiare quando è completato.');
        }

        // Gli incontri previsti, con la stessa regola (27/12).
        $this->rifiutaIncontri($data, $id, $redirect);

        if ($data['incontri'] !== null && ((int) $data['incontri'] ?: null) !== ($course['incontri_previsti'] === null ? null : (int) $course['incontri_previsti'])
            && EnrollmentModel::quantiNelCorso($id) > 0) {
            $data['incontri'] = null;
            $this->riproponi($data, $id, $redirect, 'Il corso ha già degli iscritti: il numero degli incontri previsti non si può più cambiare.');
        }

        $pagamento = $this->pagamentoDaSalvare($data, $modalita, $course, $redirect);

        // Pubblicato o bozza (06/11): il supervisore non lo cambia. Un corso
        // con iscritti non torna in bozza, perche' una bozza non ha iscritti;
        // un corso che si pubblica iscrive i membri dei gruppi a cui e'
        // assegnato.
        $eraPubblicato = (int) $course['is_published'] === 1;
        $pubblicato = Auth::hasRole('supervisore') ? $eraPubblicato : $data['is_published'];

        if ($eraPubblicato && !$pubblicato) {
            $iscritti = EnrollmentModel::quantiNelCorso($id);

            if ($iscritti > 0) {
                $this->riproponi($data, $id, $redirect, $iscritti === 1
                    ? 'Il corso ha 1 iscritto: non può tornare in bozza.'
                    : 'Il corso ha ' . $iscritti . ' iscritti: non può tornare in bozza.');
            }
        }

        CourseModel::update(
            $id,
            $data['title'],
            CourseModel::uniqueSlug($data['slug'] !== '' ? $data['slug'] : $data['title'], $id),
            $data['description'],
            // Il supervisore non pubblica: il corso resta com'e' (in bozza,
            // perche' su un pubblicato non arriva).
            $pubblicato,
            $modalita,
            $data['objective']
        );

        if ($pagamento !== null) {
            CourseModel::impostaPagamento($id, $pagamento['prezzo'], $pagamento['link'], $pagamento['plink']);
        }

        if ($data['completato_con'] !== null) {
            CourseModel::impostaCompletatoCon($id, $data['completato_con']);
        }

        if ($data['incontri'] !== null) {
            CourseModel::impostaIncontriPrevisti($id, (int) $data['incontri'] ?: null);
        }

        TreParoleModel::imposta($id, $data['three_words']);

        if (!$eraPubblicato && $pubblicato) {
            // Le «Iscrizione confermata» le manda bin/avvisi, a scaglioni.
            $nuovi = EnrollmentModel::iscriviAllaPubblicazione($id);

            if ($nuovi > 0) {
                $this->success('Corso pubblicato: ' . ($nuovi === 1
                    ? 'iscritto 1 membro dei gruppi a cui è assegnato.'
                    : 'iscritti ' . $nuovi . ' membri dei gruppi a cui è assegnato.'), $redirect);
            }
        }

        $this->success('Corso aggiornato.', $redirect);
    }

    /**
     * «Invia all'Amministratore» (14/11, Alessandro): il supervisore passa la
     * sua bozza all'Amministratore. Da quel momento la modifica l'Amministratore
     * e il supervisore la legge; non si torna indietro. L'Amministratore
     * riceve l'email (Messaggi email › «Corso inviato all'Amministratore»).
     */
    public function invia(array $params): void
    {
        Auth::requireLogin();
        $course = CourseModel::find((int) $params['id']);
        $redirect = '/admin/courses/' . (int) $params['id'] . '/edit';

        if (!Auth::hasRole('supervisore') || $course === null) {
            Errore::pagina(403, 'Accesso negato.');
            exit;
        }

        if (!CourseModel::passaAllAmministratore((int) $course['id'], 'invio')) {
            $this->fail('Il corso non è presso di te: non si può inviare.', $redirect);
        }

        $link = Url::to($redirect);

        foreach (UserModel::amministratoriAttivi() as $admin) {
            Mailer::subitoOInCoda(Mailer::corsoInviato(
                (string) $admin['email'],
                (string) $admin['full_name'],
                (string) Auth::name(),
                (string) $course['title'],
                $link
            ));
        }

        $this->success('Corso inviato all’Amministratore.', $redirect);
    }

    /**
     * «Riprendi il corso» (14/11, Alessandro): l'Amministratore si prende la
     * bozza presso il supervisore, prima che gliela invii. Da quel momento la
     * modifica lui; il supervisore che l'ha creata la legge e riceve l'email
     * (Messaggi email › «Corso ripreso dall'Amministratore»).
     */
    public function riprendiCorso(array $params): void
    {
        Auth::requireLogin();
        $course = CourseModel::find((int) $params['id']);
        $redirect = '/admin/courses/' . (int) $params['id'] . '/edit';

        if (!Auth::hasRole('admin') || $course === null) {
            Errore::pagina(403, 'Accesso negato.');
            exit;
        }

        if (!CourseModel::passaAllAmministratore((int) $course['id'], 'ripresa')) {
            $this->fail('Il corso non è presso il supervisore: non c’è niente da riprendere.', $redirect);
        }

        $autore = UserModel::find((int) $course['created_by']);

        if ($autore !== null && $autore['role'] === 'supervisore' && (int) $autore['is_active'] === 1) {
            Mailer::subitoOInCoda(Mailer::corsoRipreso(
                (string) $autore['email'],
                (string) $autore['full_name'],
                (string) $course['title'],
                Url::to($redirect)
            ));
        }

        $this->success('Corso ripreso: ora lo modifichi tu.', $redirect);
    }

    public function destroy(array $params): void
    {
        Auth::requirePermission('course.delete');

        $course = CourseModel::find((int) $params['id']);

        if ($course === null) {
            $this->notFound('Corso non trovato.');
            return;
        }

        // Come ogni altra modifica di un corso: il permesso non basta, il
        // corso dev'essere fra quelli che si possono modificare (13/10). Oggi
        // `course.delete` ce l'ha solo l'admin, che li modifica tutti; se un
        // giorno lo avesse anche il tutor, cancellerebbe solo i suoi.
        CourseRights::requireEdit((int) $course['id']);

        // Moduli, lezioni, iscrizioni, tentativi e certificati vengono eliminati
        // a cascata: i file caricati in /storage restano invece su disco.
        CourseModel::delete((int) $course['id']);

        $this->success('Corso eliminato.', '/admin/courses');
    }

    // ---------------------------------------------------------------
    // Ordine
    // ---------------------------------------------------------------

    /**
     * Sposta un corso di un posto: e' la via che funziona senza JavaScript,
     * ed e' anche quella raggiungibile da tastiera.
     */
    public function move(array $params): void
    {
        Auth::requirePermission('course.edit');
        // L'ordine dei corsi e' uno solo, per tutta la piattaforma e per il
        // catalogo di ogni studente: lo decide l'admin, che e' anche chi crea i
        // corsi. Un tutor con due corsi su sette non riordina gli altri cinque.
        Auth::requireRole('admin');

        $course = CourseModel::find((int) $params['id']);

        if ($course === null) {
            $this->notFound('Corso non trovato.');
            return;
        }

        CourseModel::move((int) $course['id'], ($_POST['direction'] ?? '') === 'up' ? 'up' : 'down');

        $this->redirectBackToCourses();
    }

    /**
     * Ordine completo, come arriva dal trascinamento.
     *
     * Risponde JSON perche' la chiamata parte dalla pagina senza ricaricarla:
     * dopo un trascinamento le schede sono gia' al loro posto, e ricaricare
     * farebbe sobbalzare la pagina sotto le mani di chi sta lavorando.
     */
    public function reorder(array $params = []): void
    {
        Auth::requirePermission('course.edit');
        // L'ordine dei corsi e' uno solo, per tutta la piattaforma e per il
        // catalogo di ogni studente: lo decide l'admin, che e' anche chi crea i
        // corsi. Un tutor con due corsi su sette non riordina gli altri cinque.
        Auth::requireRole('admin');

        $ids = $_POST['ids'] ?? '';
        $ids = is_string($ids) ? array_filter(explode(',', $ids), 'is_numeric') : [];

        if ($ids === []) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'Nessun ordine ricevuto.']);
            return;
        }

        CourseModel::reorder(array_map('intval', $ids));

        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
    }

    /**
     * Le frecce compaiono in due pagine: si torna da dove si e' partiti.
     */
    private function redirectBackToCourses(): void
    {
        $from = (string) ($_POST['from'] ?? '');
        $destination = $from === 'admin' ? '/admin/courses' : '/';

        header('Location: ' . $destination);
        exit;
    }

    // ---------------------------------------------------------------
    // Copertina
    // ---------------------------------------------------------------

    /**
     * Salva testo alternativo e, se ne e' stata scelta una, la nuova immagine.
     *
     * Il testo si puo' correggere senza ricaricare l'immagine: e' il caso piu'
     * frequente, visto che l'immagine si sceglie una volta sola.
     */
    public function updateCover(array $params): void
    {
        Auth::requirePermission('course.edit', 'course.build');
        CourseRights::requireEdit((int) $params['id']);

        $course = CourseModel::find((int) $params['id']);

        if ($course === null) {
            $this->notFound('Corso non trovato.');
            return;
        }

        $id = (int) $course['id'];
        $redirect = '/admin/courses/' . $id . '/edit';
        $current = $course['cover_image'] !== null && $course['cover_image'] !== '' ? (string) $course['cover_image'] : null;
        $alt = CourseCover::normalizeAlt($_POST['cover_alt'] ?? null);
        $uploaded = !empty($_FILES['cover']['name']);

        if (!$uploaded) {
            if ($current === null && $alt !== null) {
                $this->fail('Il testo alternativo descrive la copertina: carica prima un\'immagine.', $redirect);
            }

            CourseModel::updateCover($id, $current, $alt);

            $this->success('Testo alternativo aggiornato.', $redirect);
        }

        try {
            $path = CourseCover::store($_FILES['cover'], $id);
        } catch (\RuntimeException $e) {
            $this->fail($e->getMessage(), $redirect);
        }

        // Prima si scrive in tabella, poi si cancella il file vecchio: al
        // contrario, un errore in mezzo lascerebbe la riga che punta al nulla.
        CourseModel::updateCover($id, $path, $alt);
        CourseCover::delete($current);

        $this->success('Copertina aggiornata.', $redirect);
    }

    public function deleteCover(array $params): void
    {
        Auth::requirePermission('course.edit', 'course.build');
        CourseRights::requireEdit((int) $params['id']);

        $course = CourseModel::find((int) $params['id']);

        if ($course === null) {
            $this->notFound('Corso non trovato.');
            return;
        }

        $id = (int) $course['id'];
        $current = $course['cover_image'] !== null && $course['cover_image'] !== '' ? (string) $course['cover_image'] : null;

        CourseModel::updateCover($id, null, null);
        CourseCover::delete($current);

        $this->success('Copertina rimossa.', '/admin/courses/' . $id . '/edit');
    }

    // ---------------------------------------------------------------
    // Iscrizioni individuali
    // ---------------------------------------------------------------

    public function enroll(array $params): void
    {
        Auth::requirePermission('course.edit');
        CourseRights::requireEdit((int) $params['id']);

        $course = CourseModel::find((int) $params['id']);

        if ($course === null) {
            $this->notFound('Corso non trovato.');
            return;
        }

        $redirect = '/admin/courses/' . (int) $course['id'] . '/edit';
        $userId = (int) ($_POST['user_id'] ?? 0);

        $iscritto = UserModel::find($userId);

        if ($iscritto === null) {
            $this->fail('Utente non trovato.', $redirect);
        }

        // Ai corsi si iscrivono solo gli studenti (13/11): l'elenco propone
        // gia' solo loro, e un invio fatto a mano si ferma qui.
        if ($iscritto['role'] !== 'studente') {
            $this->fail('Ai corsi si iscrivono solo gli studenti.', $redirect);
        }

        // A una bozza non si iscrive nessuno (06/11): e' un corso non ancora
        // finito. I membri dei gruppi li iscrive la pubblicazione.
        if ((int) $course['is_published'] === 0) {
            $this->fail('Il corso è in bozza: gli studenti si iscrivono quando viene pubblicato.', $redirect);
        }

        // L'«Iscrizione confermata» la manda bin/avvisi (12/10).
        EnrollmentModel::enroll($userId, (int) $course['id'], true);

        $this->success('Studente iscritto.', $redirect);
    }

    public function unenroll(array $params): void
    {
        Auth::requirePermission('course.edit');
        CourseRights::requireEdit((int) $params['id']);

        $course = CourseModel::find((int) $params['id']);

        if ($course === null) {
            $this->notFound('Corso non trovato.');
            return;
        }

        EnrollmentModel::remove((int) $params['userId'], (int) $course['id']);

        $this->success(
            'Iscrizione rimossa, insieme al progresso e all’eventuale attestato per questo corso.',
            '/admin/courses/' . (int) $course['id'] . '/edit'
        );
    }

    // ---------------------------------------------------------------
    // Richieste di iscrizione
    // ---------------------------------------------------------------

    public function decideRequest(array $params): void
    {
        Auth::requirePermission('course.edit');

        $request = EnrollmentRequestModel::findById((int) $params['requestId']);

        if ($request === null) {
            $this->notFound('Richiesta non trovata.');
            return;
        }

        $courseId = (int) $request['course_id'];
        CourseRights::requireEdit($courseId);
        $userId = (int) $request['user_id'];
        $redirect = '/admin/courses/' . $courseId . '/edit';
        $approve = ($_POST['decision'] ?? '') === 'approve';

        if ($request['status'] !== 'pending') {
            $this->fail('Questa richiesta è già stata valutata.', $redirect);
        }

        // Una richiesta fatta a corso pubblicato, che nel frattempo e' tornato
        // in bozza (06/11): si approva quando il corso e' di nuovo pubblicato.
        $corsoRichiesta = CourseModel::find($courseId);

        if ($approve && $corsoRichiesta !== null && (int) $corsoRichiesta['is_published'] === 0) {
            $this->fail('Il corso è in bozza: la richiesta si approva quando viene pubblicato.', $redirect);
        }

        // Chi l'ha fatta da studente e nel frattempo e' diventato staff non si
        // iscrive piu' (13/11): approvarla direbbe «iscritto» senza esserlo.
        $richiedente = UserModel::find($userId);

        if ($approve && ($richiedente === null || $richiedente['role'] !== 'studente')) {
            $this->fail('Chi ha fatto la richiesta non è più uno studente: si può solo rifiutare.', $redirect);
        }

        EnrollmentRequestModel::decide((int) $request['id'], $approve ? 'approved' : 'rejected', (int) Auth::id());

        if ($approve) {
            EnrollmentModel::enroll($userId, $courseId);

            Mailer::subitoOInCoda(Mailer::enrollmentConfirmed(
                (string) $request['email'],
                (string) $request['full_name'],
                (string) $request['course_title'],
                Url::to('/courses/' . $courseId)
            ));

            $this->success('Richiesta approvata: lo studente è iscritto ed è stato avvisato.', $redirect);
        }

        Mailer::subitoOInCoda(Mailer::enrollmentRejected(
            (string) $request['email'],
            (string) $request['full_name'],
            (string) $request['course_title']
        ));

        $this->success('Richiesta rifiutata: lo studente è stato avvisato.', $redirect);
    }

    // ---------------------------------------------------------------

    /**
     * @return array{title: string, slug: string, objective: string|null, description: string|null, is_published: bool, enrollment_mode: string, three_words: bool, completato_con: string|null, incontri: string|null, prezzo: string, link: string, plink: string}
     */
    private function dataFromPost(): array
    {
        // Obiettivo e descrizione si salvano come sono stati scritti, a capo
        // convertiti: niente taglio, perche' il limite conta il testo
        // visibile e un taglio a meta' di un tag romperebbe l'HTML. Il
        // controllo del limite e' in `rifiutaOltreIlLimite()`.
        $description = TestoBreve::normalizza((string) ($_POST['description'] ?? ''));
        $objective = TestoBreve::normalizza((string) ($_POST['objective'] ?? ''));
        $mode = (string) ($_POST['enrollment_mode'] ?? 'closed');

        return [
            'title' => trim((string) ($_POST['title'] ?? '')),
            'slug' => trim((string) ($_POST['slug'] ?? '')),
            'objective' => $objective === '' ? null : $objective,
            'description' => $description === '' ? null : $description,
            'is_published' => isset($_POST['is_published']),
            'enrollment_mode' => in_array($mode, ['open', 'request', 'closed', CorsiAPagamento::MODALITA], true) ? $mode : 'closed',
            'three_words' => isset($_POST['three_words']),
            'completato_con' => in_array($_POST['completato_con'] ?? null, ['lezioni', 'questionari'], true) ? $_POST['completato_con'] : null,
            // Come e' stato scritto: '' vuol dire nessuno, null che il campo
            // era spento e non e' arrivato (`rifiutaIncontri()`).
            'incontri' => isset($_POST['incontri_previsti']) ? trim((string) $_POST['incontri_previsti']) : null,
            // I tre campi del pagamento, come sono stati scritti: contano solo
            // con «A pagamento» (`pagamentoDaSalvare()`).
            'prezzo' => trim((string) ($_POST['price'] ?? '')),
            'link' => trim((string) ($_POST['payment_link_url'] ?? '')),
            'plink' => trim((string) ($_POST['payment_link_id'] ?? '')),
        ];
    }

    /**
     * La modalita' d'iscrizione da salvare (06/11, `CorsiAPagamento`).
     * «A pagamento» la sceglie solo l'admin, e solo a interruttore acceso; un
     * corso gia' a pagamento resta tale per chi non e' admin (il supervisore),
     * e anche per l'admin a interruttore spento, finche' non ne sceglie
     * un'altra. Una scelta non ammessa lascia la modalita' com'era.
     *
     * @param array<string, mixed>|null $corso null per un corso nuovo
     */
    private static function modalitaDaSalvare(string $richiesta, ?array $corso): string
    {
        $attuale = $corso === null ? null : (string) $corso['enrollment_mode'];
        $admin = Auth::hasRole('admin');

        if ($attuale === CorsiAPagamento::MODALITA && !$admin) {
            return $attuale;
        }

        if ($richiesta === CorsiAPagamento::MODALITA && !CorsiAPagamento::nelModulo($admin, $attuale)) {
            return $attuale ?? 'closed';
        }

        return $richiesta;
    }

    /**
     * Prezzo, link e identificativo da salvare con «A pagamento», controllati;
     * null quando non c'e' niente da scrivere (un'altra modalita', o un corso
     * a pagamento salvato da chi non e' admin, che i tre campi non li ha).
     * Se qualcosa non va, o il corso non puo' diventare a pagamento perche' e'
     * assegnato a un gruppo o ha richieste in attesa, il salvataggio si
     * rifiuta e il modulo torna con quello che era stato scritto.
     *
     * @param array{title: string, slug: string, objective: string|null, description: string|null, is_published: bool, enrollment_mode: string, three_words: bool, completato_con: string|null, incontri: string|null, prezzo: string, link: string, plink: string} $data
     * @param array<string, mixed>|null $corso
     * @return array{prezzo: int, link: string, plink: string}|null
     */
    private function pagamentoDaSalvare(array $data, string $modalita, ?array $corso, string $redirect): ?array
    {
        if ($modalita !== CorsiAPagamento::MODALITA || !Auth::hasRole('admin')) {
            return null;
        }

        $id = $corso === null ? 0 : (int) $corso['id'];
        $prezzo = CorsiAPagamento::prezzoDaTesto($data['prezzo']);
        $problema = null;

        if ($id > 0) {
            $problema = CorsiAPagamento::impedimento(
                GroupModel::nomiPerCorso($id),
                count(EnrollmentRequestModel::pendingForCourse($id))
            );
        }

        if ($problema === null && ($data['prezzo'] === '' || $data['link'] === '' || $data['plink'] === '')) {
            $problema = 'Per un corso a pagamento servono il prezzo, il link di pagamento e il suo identificativo.';
        } elseif ($problema === null && $prezzo === null) {
            $problema = 'Il prezzo va scritto in euro, per esempio 49,00.';
        } elseif ($problema === null && !CorsiAPagamento::linkValido($data['link'])) {
            $problema = 'Il link di pagamento deve cominciare con https://, come quello copiato da Stripe.';
        } elseif ($problema === null && !CorsiAPagamento::identificativoValido($data['plink'])) {
            $problema = 'L’identificativo del link comincia con «plink_»: si legge nella pagina del link su Stripe.';
        }

        if ($problema === null) {
            $altro = CourseModel::altroConIdentificativo($data['plink'], $id);

            if ($altro !== null) {
                $problema = 'L’identificativo del link è già usato dal corso «' . $altro . '».';
            }
        }

        if ($problema !== null) {
            $this->riproponi($data, $id, $redirect, $problema);
        }

        return ['prezzo' => $prezzo, 'link' => $data['link'], 'plink' => $data['plink']];
    }

    /**
     * Gli incontri previsti: niente, o un numero da 1 a `MAX` (27/12). Il
     * browser lo controlla gia'; qui per chi non passa dal modulo.
     *
     * @param array{title: string, slug: string, objective: string|null, description: string|null, is_published: bool, enrollment_mode: string, three_words: bool, completato_con: string|null, incontri: string|null, prezzo: string, link: string, plink: string} $data
     */
    private function rifiutaIncontri(array $data, int $courseId, string $redirect): void
    {
        $scritto = (string) $data['incontri'];

        if ($scritto !== '' && (!ctype_digit($scritto) || (int) $scritto < 1 || (int) $scritto > IncontriPrevistiModel::MAX)) {
            $this->riproponi($data, $courseId, $redirect, 'Gli incontri previsti sono un numero da 1 a ' . IncontriPrevistiModel::MAX . ', o niente.');
        }
    }

    /**
     * Obiettivo o descrizione oltre il limite: il salvataggio si rifiuta,
     * con una frase che dice di quanto, e il modulo torna con quello che
     * era stato scritto (11/10, Alessandro: «rifiuta, tiene il testo»).
     * Un salvataggio rifiutato per un'altra ragione, come il titolo
     * mancante, il testo non lo tiene: e' il comportamento di prima.
     *
     * @param array{title: string, slug: string, objective: string|null, description: string|null, is_published: bool, enrollment_mode: string, three_words: bool, completato_con: string|null, incontri: string|null, prezzo: string, link: string, plink: string} $data
     */
    private function rifiutaOltreIlLimite(array $data, int $courseId, string $redirect): void
    {
        $problemi = array_filter([
            TestoBreve::problema("L'obiettivo del corso", (string) $data['objective'], self::MAX_OBJECTIVE_CHARS),
            TestoBreve::problema('La descrizione', (string) $data['description'], self::MAX_DESCRIPTION_CHARS),
        ]);

        if ($problemi === []) {
            return;
        }

        $this->riproponi($data, $courseId, $redirect, implode(' ', $problemi));
    }

    /**
     * Rifiuta il salvataggio e ripropone il modulo con quello che era stato
     * scritto, una volta sola (`riprendi()`).
     *
     * @param array{title: string, slug: string, objective: string|null, description: string|null, is_published: bool, enrollment_mode: string, three_words: bool, completato_con: string|null, incontri: string|null, prezzo: string, link: string, plink: string} $data
     */
    private function riproponi(array $data, int $courseId, string $redirect, string $messaggio): never
    {
        $_SESSION[self::RIPRENDI] = [
            'id' => $courseId,
            'campi' => [
                'title' => $data['title'],
                'slug' => $data['slug'],
                'objective' => $data['objective'],
                'description' => $data['description'],
                'is_published' => $data['is_published'] ? 1 : 0,
                'enrollment_mode' => $data['enrollment_mode'],
                // I campi del pagamento tornano come testo, anche se non si
                // leggono: il prezzo sbagliato si corregge, non si riscrive.
                'prezzo_testo' => $data['prezzo'],
                'payment_link_url' => $data['link'],
                'payment_link_id' => $data['plink'],
                // Spenta, la scelta non arriva: resta quella del corso.
            ] + ($data['completato_con'] === null ? [] : ['completato_con' => $data['completato_con']])
                + ($data['incontri'] === null ? [] : ['incontri_previsti' => $data['incontri']]),
        ];

        $this->fail($messaggio, $redirect);
    }

    /**
     * Il modulo rifiutato da riproporre, una volta sola: per il corso
     * indicato (0 per «Nuovo corso»), o null.
     *
     * @return array<string, mixed>|null
     */
    private static function riprendi(int $courseId): ?array
    {
        $salvato = $_SESSION[self::RIPRENDI] ?? null;
        unset($_SESSION[self::RIPRENDI]);

        if (!is_array($salvato) || (int) ($salvato['id'] ?? -1) !== $courseId || !is_array($salvato['campi'] ?? null)) {
            return null;
        }

        return $salvato['campi'];
    }
}
