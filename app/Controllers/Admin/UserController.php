<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\FiltroUtenti;
use App\Core\PersonName;
use App\Auth\Auth;
use App\Core\AvatarImage;
use App\Core\CampoContato;
use App\Core\CancellazioneAccount;
use App\Core\DateDelGruppo;
use App\Core\ColonneGruppo;
use App\Core\Csv;
use App\Core\Mail\MailException;
use App\Core\Mail\Mailer;
use App\Core\PasswordGenerator;
use App\Core\Privacy;
use App\Core\Upload;
use App\Core\Url;
use App\Core\Invites;
use App\Core\Settings;
use App\Core\StatoAccount;
use App\Core\TentativiAccesso;
use App\Core\UscitaIncontri;
use App\Core\UscitaTutor;
use App\Core\View;
use App\Core\Xlsx;
use App\Models\EnrollmentModel;
use App\Models\GroupModel;
use App\Models\PrivacyModel;
use App\Models\UserModel;
use App\Core\Errore;

/**
 * Gestione utenti.
 *
 * Accesso con `user.manage` (admin). Il supervisore, con `student.manage` (15/11, Alessandro), gestisce solo
 * gli studenti: li crea, anche da un file, ne modifica nome, cognome, email
 * e stato, li mette nei gruppi, manda la password temporanea, li elimina.
 * Non vede lo staff, non cambia ruoli e non scarica l'elenco.
 */
class UserController extends AdminController
{
    public function index(array $params = []): void
    {
        $this->requireUserAccess();

        $tutti = $this->visibleUsers();
        $filtro = FiltroUtenti::daRichiesta($_GET);

        View::render('admin/users/index', [
            'pageTitle' => 'Utenti',
            'users' => $filtro->applica($tutti),
            'totale' => count($tutti),
            'filtro' => $filtro,
            'vociFiltro' => $filtro->voci($tutti),
            'canManageAll' => Auth::can('user.manage'),
            // Gli inviti ancora da mandare. Si mostrano perche' un cron
            // fermo non si lamenta, e qui il silenzio vuol dire persone che
            // non riescono a entrare. Li vede anche il supervisore, che
            // importa: gli invitati sono tutti studenti.
            'invitiInAttesa' => UserModel::countPendingInvites(),
            'ultimoInvio' => Settings::get(Invites::KEY_LAST_RUN),
            // Il pulsante XLSX non compare dove il server non puo' produrlo:
            // meglio non offrirlo che offrirlo e fallire.
            'canExportXlsx' => Xlsx::disponibile(),
        ]);
    }

    /**
     * Manda a mano il prossimo scaglione di inviti.
     *
     * E' la rete di sicurezza del cron: se la pianificazione non e' mai
     * stata creata, o si e' fermata, il numero in fondo alla pagina Utenti
     * non scende e da li' si puo' far partire uno scaglione con un clic.
     * Senza, un cron fermo non si lamenta — e qui non si tratta di un
     * avviso mancato ma di persone che non possono entrare.
     */
    public function sendInvites(array $params = []): void
    {
        Auth::requirePermission('user.manage', 'student.manage');

        $esito = Invites::mandaScaglione();

        if ($esito['occupato']) {
            $this->fail('Un altro invio è in corso: riprova fra qualche minuto.', '/admin/users');
        }

        if ($esito['mandati'] === 0 && $esito['falliti'] === []) {
            $this->success('Non c\'erano inviti da mandare.', '/admin/users');
        }

        $messaggio = $esito['mandati'] . ($esito['mandati'] === 1 ? ' invito mandato' : ' inviti mandati')
            . '. In coda ne restano ' . $esito['restano'] . '.';

        if ($esito['falliti'] !== []) {
            $this->fail(
                $messaggio . ' Non sono partiti: ' . implode(', ', $esito['falliti'])
                . ' — restano in coda e riproveranno.',
                '/admin/users'
            );
        }

        $this->success($messaggio, '/admin/users');
    }

    public function createForm(array $params = []): void
    {
        $this->requireUserAccess();

        View::render('admin/users/form', [
            'pageTitle' => 'Nuovo utente',
            'user' => null,
            'tutors' => UserModel::byRoles(['tutor']),
            'roles' => $this->ruoliPer(null),
        ]);
    }

    public function store(array $params = []): void
    {
        $this->requireUserAccess();

        $data = $this->dataFromPost('/admin/users/create');

        if ($data['email'] === '') {
            $this->fail('L\'email è obbligatoria.', '/admin/users/create');
        }

        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $this->fail('Indirizzo email non valido.', '/admin/users/create');
        }

        if (UserModel::emailExists($data['email'])) {
            $this->fail('Esiste già un utente con questa email.', '/admin/users/create');
        }

        $this->rifiutaSecondoAdmin($data, null, '/admin/users/create');

        $foto = $this->fotoNelModulo();
        $this->controllaFoto($data['role'], $foto, false, '/admin/users/create');

        // La password iniziale la genera la piattaforma e la manda all'utente,
        // come la temporanea di un account esistente: l'admin non la sceglie e
        // non la vede, e chi entra deve sceglierne una sua.
        $password = PasswordGenerator::genera();

        $newId = UserModel::create(
            $data['email'],
            $password,
            $data['first_name'],
            $data['last_name'],
            $data['role'],
            $data['is_active'],
            true,
            true
        );

        // La foto si salva nella cartella dell'utente, quindi dopo averlo
        // creato. Se non si salva, l'utente si toglie: un tutor senza foto non
        // deve esistere nemmeno per un momento, e nessuna email e' ancora
        // partita.
        if ($foto) {
            try {
                UserModel::updateAvatar($newId, AvatarImage::store($_FILES['avatar'], $newId));
            } catch (\RuntimeException $e) {
                UserModel::delete($newId);
                $this->fail($e->getMessage() . ' L\'utente non è stato creato.', '/admin/users/create');
            }
        }

        UserModel::setAssistantTutors($newId, $data['role'], $data['tutor_ids']);
        UserModel::setContatti($newId, $data['phone'], $data['city']);

        // Qui l'ordine e' rovesciato rispetto alla password temporanea di un
        // account esistente, e per un motivo: li' un invio fallito avrebbe
        // bruciato una password funzionante, qui non c'e' niente da rovinare.
        // Perdere l'utente appena compilato per un'email non partita sarebbe
        // solo un fastidio: l'account resta, e l'invio si ripete dalla sua
        // scheda.
        //
        // Il testo e' «Il tuo accesso», come per chi arriva da un elenco
        // (12/10): quello della password temporanea parla di una password
        // precedente e di sessioni chiuse, che un account nuovo non ha.
        try {
            Mailer::send(Mailer::invite(
                $data['email'],
                $data['full_name'],
                $password,
                Url::to('/login'),
                $data['role'] === 'studente'
            ));
        } catch (MailException $e) {
            error_log('[Mail] ' . $e->getMessage());

            $this->fail(
                'Utente creato, ma l\'email con la password non e\' partita: cosi\' com\'e\' '
                . 'non puo\' ancora entrare. Controlla la configurazione della posta e usa '
                . '"Genera e invia password temporanea" dalla sua scheda.',
                '/admin/users/' . $newId . '/edit'
            );
        }

        // L'email conteneva l'informativa privacy: e' comunicata (18/11).
        if ($data['role'] === 'studente' && Privacy::inVigore() !== null) {
            PrivacyModel::segnaComunicata($newId, (int) Privacy::inVigore());
        }

        $this->success(
            'Utente creato. La password iniziale e\' stata inviata a ' . $data['email']
            . ', e al primo accesso dovra\' sceglierne una sua.',
            '/admin/users'
        );
    }

    public function editForm(array $params): void
    {
        $this->requireUserAccess();

        $user = $this->findManageableUser((int) $params['id']);

        if ($user === null) {
            return;
        }

        $groups = GroupModel::forUser((int) $user['id']);
        $currentIds = array_map(static fn (array $g): int => (int) $g['id'], $groups);

        View::render('admin/users/form', [
            'pageTitle' => 'Modifica utente',
            'user' => $user,
            'tutors' => UserModel::byRoles(['tutor']),
            'assistantTutorIds' => UserModel::tutorIdsForAssistant((int) $user['id']),
            'roles' => $user['role'] === 'admin' && (int) $user['is_active'] === 1
                ? $this->assignableRoles()
                : $this->ruoliPer((int) $user['id']),
            'groups' => $groups,
            'canManageGroups' => Auth::can('group.manage'),
            // I gruppi in cui chi guarda puo' mettere questo utente: tutti per
            // l'admin, nessuno per il tutor (26/10, `manageableGroups`).
            'availableGroups' => array_values(array_filter(
                $this->manageableGroups(),
                static fn (array $g): bool => !in_array((int) $g['id'], $currentIds, true)
            )),
        ]);
    }

    public function update(array $params): void
    {
        $this->requireUserAccess();

        $user = $this->findManageableUser((int) $params['id']);

        if ($user === null) {
            return;
        }

        $id = (int) $user['id'];
        $redirect = '/admin/users/' . $id . '/edit';
        $data = $this->dataFromPost($redirect);

        if ($data['email'] === '') {
            $this->fail('L\'email è obbligatoria.', $redirect);
        }

        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $this->fail('Indirizzo email non valido.', $redirect);
        }

        if (UserModel::emailExists($data['email'], $id)) {
            $this->fail('Esiste già un altro utente con questa email.', $redirect);
        }

        // Un amministratore non puo' togliersi da solo il ruolo o disattivarsi
        // (si chiuderebbe fuori dal pannello), ne' si puo' restare senza admin attivi.
        if ($id === (int) Auth::id() && ($data['role'] !== 'admin' || !$data['is_active'])) {
            $this->fail('Non puoi modificare il tuo ruolo o disattivare il tuo account.', $redirect);
        }

        if (
            $user['role'] === 'admin'
            && ($data['role'] !== 'admin' || !$data['is_active'])
            && UserModel::countActiveAdmins($id) === 0
        ) {
            $this->fail('Deve restare un Amministratore attivo.', $redirect);
        }

        // Diventare admin, o riattivare un admin disattivato, quando ce n'e'
        // gia' un altro attivo. Chi e' gia' admin attivo salva come prima.
        if (!($user['role'] === 'admin' && (int) $user['is_active'] === 1)) {
            $this->rifiutaSecondoAdmin($data, $id, $redirect);
        }

        $foto = $this->fotoNelModulo();
        $this->controllaFoto($data['role'], $foto, !empty($user['avatar_path']), $redirect);

        // Prima la foto nuova sul disco, poi la tabella, e solo alla fine si
        // toglie la vecchia: un errore in mezzo non lascia l'utente senza.
        $nuovaFoto = null;

        if ($foto) {
            try {
                $nuovaFoto = AvatarImage::store($_FILES['avatar'], $id);
            } catch (\RuntimeException $e) {
                $this->fail($e->getMessage(), $redirect);
            }
        }

        UserModel::update(
            $id,
            $data['email'],
            $data['first_name'],
            $data['last_name'],
            $data['role'],
            $data['is_active']
        );
        UserModel::setAssistantTutors($id, $data['role'], $data['tutor_ids']);
        UserModel::setContatti($id, $data['phone'], $data['city']);

        // Riattivato dopo una richiesta di cancellazione dei dati (18/11): la
        // richiesta non vale piu', ed esce da Impostazioni › Privacy.
        if ($data['is_active'] && ($user['deletion_requested_at'] ?? null) !== null) {
            PrivacyModel::annullaCancellazione($id);
        }

        // Uno studente che diventa staff esce dai suoi gruppi (13/11,
        // Alessandro): nei gruppi stanno solo gli studenti. Le iscrizioni ai
        // corsi restano, e fra gli iscritti lo dice una frase.
        if ($data['role'] !== 'studente') {
            GroupModel::removeFromAllGroups($id);
        }

        // Un tutor che diventa altro non e' piu' il tutor dei suoi gruppi
        // (18/12, Alessandro): restava registrato, e poteva porre le domande
        // del giro da supervisore. I gruppi restano senza tutor, e il
        // messaggio lo dice.
        $senzaTutor = $user['role'] === 'tutor' && $data['role'] !== 'tutor' ? GroupModel::togliTutor($id) : 0;

        // Un tutor disattivato resta il tutor dei suoi gruppi: la
        // disattivazione puo' essere temporanea (18/12, Alessandro). Il
        // messaggio avvisa che intanto i gruppi non hanno un tutor attivo.
        $gruppiDelDisattivato = $data['role'] === 'tutor' && !$data['is_active'] ? GroupModel::quantiComeTutor($id) : 0;

        if ($nuovaFoto !== null) {
            UserModel::updateAvatar($id, $nuovaFoto);

            if (!empty($user['avatar_path'])) {
                @unlink(Upload::absolutePath((string) $user['avatar_path']));
            }
        }

        // Le frasi dopo «Utente aggiornato.» (18/12, Alessandro).
        $giro = ': la domanda aperta del giro resta finché il nuovo tutor non ne propone una nuova.';
        $this->success('Utente aggiornato.' . match (true) {
            $senzaTutor === 1 => ' Era tutor di 1 gruppo: ora è senza tutor. Assegnane uno nuovo in Gruppi' . $giro,
            $senzaTutor > 1 => ' Era tutor di ' . $senzaTutor . ' gruppi: ora sono senza tutor. Assegnane uno nuovo in Gruppi' . $giro,
            $gruppiDelDisattivato === 1 => ' È tutor di 1 gruppo: finché è disattivato, il gruppo non ha un tutor attivo.',
            $gruppiDelDisattivato > 1 => ' È tutor di ' . $gruppiDelDisattivato . ' gruppi: finché è disattivato, i gruppi non hanno un tutor attivo.',
            default => '',
        }, '/admin/users');
    }

    /**
     * Genera una password temporanea e la manda all'utente.
     *
     * L'admin non la sceglie e non la vede: l'unica copia e' quella
     * nell'email, e in piattaforma resta solo la sua impronta. Chi entra con
     * questa password deve sceglierne una sua prima di fare altro.
     *
     * **L'ordine conta.** Prima si manda l'email, poi si scrive nel database:
     * se la posta non parte, la password vecchia resta valida. Al contrario,
     * un'email mai arrivata lascerebbe l'utente fuori dal proprio account
     * senza che nessuno se ne accorga.
     */
    public function generateTemporaryPassword(array $params): void
    {
        $this->requireUserAccess();

        $user = $this->findManageableUser((int) $params['id']);

        if ($user === null) {
            return;
        }

        // Non all'Amministratore (11/12, Alessandro): la sua password si
        // cambia dal profilo, e la scheda non ha il pulsante.
        if ($user['role'] === 'admin') {
            Errore::pagina(403, 'Accesso negato: la password dell\'Amministratore si cambia dal profilo.');

            return;
        }

        $redirect = '/admin/users/' . (int) $user['id'] . '/edit';
        $password = PasswordGenerator::genera();

        try {
            Mailer::send(Mailer::temporaryPassword(
                (string) $user['email'],
                (string) $user['full_name'],
                $password,
                Url::to('/login')
            ));
        } catch (MailException $e) {
            error_log('[Mail] ' . $e->getMessage());

            $this->fail(
                'Invio dell\'email non riuscito: la password non e\' stata cambiata e quella '
                . 'attuale resta valida. Controlla la configurazione della posta e riprova.',
                $redirect
            );
        }

        UserModel::updatePassword((int) $user['id'], $password, true);
        // Una password nuova sblocca l'account fermato dalle password
        // sbagliate (13/10): e' anche il modo in cui l'admin sblocca qualcuno.
        TentativiAccesso::azzera((string) $user['email']);

        $this->success(
            'Password temporanea inviata a ' . $user['email'] . '. Le sessioni aperte di '
            . 'questo utente sono state chiuse, e al primo accesso dovra\' scegliere una '
            . 'password sua.',
            $redirect
        );
    }

    // ---------------------------------------------------------------
    // Le righe selezionate (20/11, Alessandro, variante B)
    // ---------------------------------------------------------------
    // Nell'elenco non c'e' piu' la colonna «Modifica / Elimina»: si
    // selezionano le righe con le caselle, e i comandi stanno nella barra in
    // fondo. La barra e' un modulo GET verso `selezione()`: funziona anche
    // senza JavaScript, e allora la barra resta in fondo alla tabella con
    // tutti i comandi visibili. Il nome dell'utente apre la modifica.

    /**
     * «Modifica» porta alla scheda dell'unico utente selezionato; «Elimina»
     * apre la pagina di conferma, che dice chi verra' eliminato e chi no, e
     * perche'. Niente si cancella da qui: e' una GET.
     */
    public function selezione(array $params = []): void
    {
        $this->requireUserAccess();

        $ids = self::idsSelezionati($_GET['ids'] ?? null);
        $azione = (string) ($_GET['azione'] ?? '');

        if ($azione === 'modifica') {
            if (count($ids) !== 1) {
                $this->fail(
                    $ids === [] ? "Seleziona l'utente da modificare." : 'Seleziona un solo utente per modificarlo.',
                    '/admin/users'
                );
            }

            $this->redirect('/admin/users/' . $ids[0] . '/edit');
        }

        if ($azione !== 'elimina') {
            $this->redirect('/admin/users');
        }

        if ($ids === []) {
            $this->fail('Seleziona almeno un utente da eliminare.', '/admin/users');
        }

        $utenti = $this->utentiGestibili($ids);

        if ($utenti === null) {
            return;
        }

        $eliminabili = [];
        $bloccati = [];

        foreach ($utenti as $utente) {
            $motivo = self::motivoPerNonEliminare($utente);

            if ($motivo === null) {
                $eliminabili[] = $utente;
            } else {
                $bloccati[] = $utente + ['motivo' => $motivo];
            }
        }

        // Che cosa succede eliminando un tutor, sotto il suo nome, e se con
        // qualcuno se ne vanno iscrizioni o attestati (01/01/2027): anche uno
        // studente diventato staff li ha ancora.
        $ids = array_map(static fn (array $u): int => (int) $u['id'], $eliminabili);
        $haUnPercorso = false;

        foreach ($eliminabili as $i => $utente) {
            $eliminabili[$i]['conseguenze'] = $utente['role'] === 'tutor' ? UscitaTutor::righe((int) $utente['id'], $ids) : [];
            $haUnPercorso = $haUnPercorso || $utente['role'] === 'studente' || UserModel::haUnPercorso((int) $utente['id']);
        }

        View::render('admin/users/elimina', [
            'pageTitle' => count($eliminabili) === 1 ? 'Eliminare un utente?' : 'Eliminare ' . count($eliminabili) . ' utenti?',
            'eliminabili' => $eliminabili,
            'bloccati' => $bloccati,
            'haUnPercorso' => $haUnPercorso,
        ]);
    }

    /**
     * Elimina gli utenti confermati. Le regole si rileggono qui, una riga
     * alla volta e subito prima di eliminarla: fra la conferma e il clic
     * qualcosa puo' essere cambiato. Chi non si puo' eliminare resta, e
     * l'avviso dice chi e perche'.
     */
    public function eliminaSelezionati(array $params = []): void
    {
        $this->requireUserAccess();

        $ids = self::idsSelezionati($_POST['ids'] ?? null);

        if ($ids === []) {
            $this->fail('Seleziona almeno un utente da eliminare.', '/admin/users');
        }

        $utenti = $this->utentiGestibili($ids);

        if ($utenti === null) {
            return;
        }

        $eliminati = [];
        $rifiuti = [];
        $senzaTutor = 0;

        foreach ($utenti as $utente) {
            $motivo = self::motivoPerNonEliminare($utente);

            if ($motivo !== null) {
                $rifiuti[] = $utente['full_name'] . ' ' . $motivo . '.';
                continue;
            }

            $senzaTutor += $utente['role'] === 'tutor' ? GroupModel::quantiComeTutor((int) $utente['id']) : 0;
            self::elimina($utente);
            $eliminati[] = (string) $utente['full_name'];
        }

        if ($rifiuti !== []) {
            $_SESSION['flash_error'] = implode(' ', $rifiuti);
        }

        if ($eliminati === []) {
            $this->redirect('/admin/users');
        }

        $this->success(
            (count($eliminati) === 1
                ? 'Utente eliminato: ' . $eliminati[0] . '.'
                : count($eliminati) . ' utenti eliminati: ' . implode(', ', $eliminati) . '.')
                . UscitaTutor::dopo($senzaTutor),
            '/admin/users'
        );
    }

    /**
     * Gli identificativi mandati dalle caselle: numeri interi positivi, una
     * volta sola, nell'ordine in cui arrivano.
     *
     * @return list<int>
     */
    private static function idsSelezionati(mixed $valore): array
    {
        if (!is_array($valore)) {
            return [];
        }

        $ids = [];

        foreach ($valore as $v) {
            $id = is_scalar($v) ? (int) $v : 0;

            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Gli utenti selezionati, se chi guarda li puo' gestire tutti; altrimenti
     * nessuno: un indirizzo scritto a mano con un utente che non c'e' (404)
     * o che non e' suo (il supervisore e lo staff, 403) non ne elimina
     * nemmeno uno. Lo stesso criterio di `findManageableUser()`.
     *
     * @param list<int> $ids
     * @return ?list<array<string, mixed>>
     */
    private function utentiGestibili(array $ids): ?array
    {
        $utenti = [];

        foreach ($ids as $id) {
            $utente = $this->findManageableUser($id);

            if ($utente === null) {
                return null;
            }

            $utenti[] = $utente;
        }

        return $utenti;
    }

    /**
     * Perche' un utente non si elimina, o `null` se si puo'. La frase segue
     * il nome dell'utente: «Mario Rossi ha creato …».
     */
    private static function motivoPerNonEliminare(array $utente): ?string
    {
        $id = (int) $utente['id'];

        if ($id === (int) Auth::id()) {
            return 'è il tuo account e non può essere eliminato';
        }

        if ($utente['role'] === 'admin' && UserModel::countActiveAdmins($id) === 0) {
            return "è l'unico Amministratore attivo e non può essere eliminato";
        }

        if (UserModel::countCoursesCreated($id) > 0) {
            return 'risulta autore di uno o più corsi e non può essere eliminato: disattivalo';
        }

        // Come per i corsi (29/10, revisione del codice): prima il database
        // rifiutava e l'admin vedeva una pagina di errore 500.
        if (UserModel::countLiveSessionsCreated($id) > 0) {
            return 'ha creato uno o più incontri dal vivo e non può essere eliminato: disattivalo';
        }

        return null;
    }

    private static function elimina(array $utente): void
    {
        // Iscrizioni, progressi, tentativi e attestati se ne vanno con
        // l'utente: per conservarli, disattivarlo e' preferibile.
        CancellazioneAccount::esegui($utente);
    }

    // ---------------------------------------------------------------
    // Gruppi dell'utente
    // ---------------------------------------------------------------
    // Le stesse azioni esistono sulla scheda del gruppo: qui si parte
    // dall'utente, perche' e' da li' che si guarda quando ci si chiede a quali
    // gruppi appartiene.

    public function addGroup(array $params): void
    {
        $this->requireUserAccess();

        $user = $this->findManageableUser((int) $params['id']);

        if ($user === null) {
            return;
        }

        $userId = (int) $user['id'];
        $redirect = '/admin/users/' . $userId . '/edit';

        // Nei gruppi entrano solo gli studenti (13/11): per lo staff la pagina
        // non propone nemmeno la sezione.
        if ($user['role'] !== 'studente') {
            $this->fail('Nei gruppi entrano solo gli studenti.', $redirect);
        }

        $group = $this->findManageableGroup((int) ($_POST['group_id'] ?? 0));

        if ($group === null) {
            $this->fail('Gruppo non disponibile.', $redirect);
        }

        $groupId = (int) $group['id'];
        GroupModel::addMember($groupId, $userId);

        // Come dalla scheda del gruppo: chi entra eredita i corsi assegnati.
        // L'«Iscrizione confermata» la manda bin/avvisi (12/10).
        $created = EnrollmentModel::enrollMany([$userId], GroupModel::courseIds($groupId), true);

        $this->success(
            $created > 0
                ? 'Utente aggiunto al gruppo e iscritto a ' . $created . ' corsi.'
                : 'Utente aggiunto al gruppo.',
            $redirect
        );
    }

    public function removeGroup(array $params): void
    {
        $this->requireUserAccess();

        $user = $this->findManageableUser((int) $params['id']);

        if ($user === null) {
            return;
        }

        $redirect = '/admin/users/' . (int) $user['id'] . '/edit';
        $group = $this->findManageableGroup((int) $params['groupId']);

        if ($group === null) {
            $this->fail('Gruppo non disponibile.', $redirect);
        }

        $date = DateDelGruppo::prima((int) $group['id'], (int) $user['id']);
        $incontri = UscitaIncontri::prima((int) $user['id']);
        GroupModel::removeMember((int) $group['id'], (int) $user['id']);

        $this->success(
            'Utente rimosso dal gruppo. Le iscrizioni ai corsi restano attive: rimuovile dalla scheda del corso se necessario.'
                . DateDelGruppo::frase($date, true) . UscitaIncontri::avvisa((int) $user['id'], $incontri),
            $redirect
        );
    }

    // ---------------------------------------------------------------
    // Elenco scaricabile
    // ---------------------------------------------------------------

    /**
     * Solo `user.manage`: il supervisore, che gestisce gli studenti, non
     * scarica l'anagrafica di tutta la piattaforma (15/11).
     */
    public function exportCsv(array $params = []): void
    {
        Auth::requirePermission('user.manage');

        [$intestazione, $righe, $tipi] = $this->exportTable();

        // Le date come in tutti i file scaricati (06/11): nel CSV
        // «2026-09-16 18:00», che Excel riconosce e che si ordina; nel
        // foglio di calcolo date vere.
        Csv::send('utenti-' . date('Y-m-d') . '.csv', $intestazione, $righe, $tipi);
    }

    public function exportXlsx(array $params = []): void
    {
        Auth::requirePermission('user.manage');

        if (!Xlsx::disponibile()) {
            $this->fail(
                'Il foglio di calcolo richiede l\'estensione zip di PHP, che su questo server non e\' attiva. L\'elenco in CSV funziona comunque.',
                '/admin/users'
            );
        }

        [$intestazione, $righe, $tipi] = $this->exportTable();

        Xlsx::send('utenti-' . date('Y-m-d') . '.xlsx', $intestazione, $righe, $tipi, 'Utenti');
    }

    /**
     * Una sola descrizione delle colonne per tutti e due i formati: due
     * elenchi separati finirebbero per divergere, come e' successo fra
     * pannello e catalogo (pistacchio-lms.md Sezione 4).
     *
     * @return array{0: string[], 1: array<int, array<int, string|int|null>>, 2: array<int, string>}
     */
    private function exportTable(): array
    {
        $intestazione = [
            'ID', 'Nome', 'Email', 'Ruolo', 'Stato', 'Email verificata',
            'Gruppi', 'Codice identificativo', 'Tutor di riferimento', 'Telefono', 'Citta', 'Immagine',
            'Registrato il', 'Ultima modifica',
        ];

        $tipi = [
            'numero', 'testo', 'testo', 'testo', 'testo', 'data',
            'testo', 'testo', 'testo', 'testo', 'testo', 'testo',
            'data', 'data',
        ];

        $righe = [];

        // Con il filtro della pagina attivo, si scaricano solo gli utenti
        // filtrati (20/11, Alessandro): i collegamenti lo ripetono.
        foreach (FiltroUtenti::daRichiesta($_GET)->applica(UserModel::allForExport()) as $utente) {
            // Gruppi, codici e tutor in colonne con lo stesso ordine (20/11,
            // Alessandro): il primo tutor e' quello del primo gruppo, e un
            // gruppo senza tutor ha «—» al suo posto, cosi' l'ordine regge.
            // Per l'assistente la colonna Tutor resta quella di sempre, i
            // tutor che affianca.
            $coppie = UserModel::coppieGruppi($utente['gruppi_tutor'] ?? null);
            $tutor = $coppie === []
                ? (string) ($utente['tutor_riferimento'] ?? '')
                : implode('; ', array_map(static fn (array $c): string => $c['tutor'] ?? '—', $coppie));

            $righe[] = [
                (int) $utente['id'],
                (string) $utente['full_name'],
                (string) $utente['email'],
                Auth::roleLabel($utente['role'] ?? null),
                // Lo stesso stato dell'elenco (04/12), in minuscolo come prima.
                mb_strtolower(StatoAccount::etichetta(StatoAccount::di($utente))),
                $utente['email_verified_at'],
                ...ColonneGruppo::celle($coppie),
                $tutor,
                (string) ($utente['phone'] ?? ''),
                (string) ($utente['city'] ?? ''),
                ($utente['avatar_path'] ?? null) === null ? 'no' : 'si',
                $utente['created_at'],
                $utente['updated_at'],
            ];
        }

        return [$intestazione, $righe, $tipi];
    }

    // ---------------------------------------------------------------

    /**
     * Se il modulo porta una foto del profilo (09/10). La carica solo chi ha
     * `user.manage`: il supervisore non vede il campo, e un file mandato lo
     * stesso viene ignorato.
     */
    private function fotoNelModulo(): bool
    {
        return Auth::can('user.manage') && !empty($_FILES['avatar']['name']);
    }

    /**
     * Le due regole della foto dal pannello (09/10, decise da Alessandro):
     *
     *   - **un tutor ha sempre una foto del profilo** (`AvatarImage::obbligatoria()`):
     *     non si crea, e non si fa diventare tutor, un utente senza;
     *   - **dal pannello la foto si carica solo ai tutor.** Per gli altri ruoli
     *     e' facoltativa e la sceglie la persona dal proprio profilo: l'admin
     *     non mette una faccia a uno studente.
     */
    private function controllaFoto(string $ruolo, bool $haFile, bool $haGia, string $siSbaglia): void
    {
        if ($haFile && !AvatarImage::obbligatoria($ruolo)) {
            $this->fail(
                'Dal pannello la foto si carica solo ai tutor: per gli altri ruoli è facoltativa, '
                . 'e la persona la sceglie dal proprio profilo.',
                $siSbaglia
            );
        }

        if (AvatarImage::obbligatoria($ruolo) && !$haFile && !$haGia) {
            $this->fail(
                'Un tutor deve avere una foto del profilo: caricala nel campo «Foto del profilo». '
                . 'È quella che i suoi studenti vedono nella pagina del gruppo e nel benvenuto in cima ai corsi.',
                $siSbaglia
            );
        }
    }

    private function requireUserAccess(): void
    {
        Auth::requirePermission('user.manage', 'student.manage');
    }

    /**
     * Il supervisore (15/11): gestisce gli studenti e nessun altro. Chi entra
     * qui senza `user.manage` ha `student.manage` (`requireUserAccess`).
     * Fino al 16/11 c'era anche `assistant.manage`, il tutor che gestiva i
     * propri assistenti: non lo aveva piu' nessun ruolo dal 26/10, ed e'
     * stato tolto.
     */
    private static function soloStudenti(): bool
    {
        return !Auth::can('user.manage');
    }

    /**
     * Tutti per l'admin, solo gli studenti per il supervisore.
     */
    private function visibleUsers(): array
    {
        $tutti = UserModel::all();

        return self::soloStudenti()
            ? array_values(array_filter($tutti, static fn (array $u): bool => $u['role'] === 'studente'))
            : $tutti;
    }

    private function findManageableUser(int $id): ?array
    {
        $user = UserModel::find($id);

        if ($user === null) {
            Errore::pagina(404, 'Utente non trovato.');

            return null;
        }

        if (self::soloStudenti() && $user['role'] !== 'studente') {
            Errore::pagina(403, 'Puoi gestire soltanto gli studenti.');

            return null;
        }

        return $user;
    }

    /**
     * Gruppi in cui chi guarda mette o toglie un utente da questa pagina:
     * tutti con `group.manage` (l'admin e il supervisore), nessuno
     * altrimenti (26/10).
     */
    private function manageableGroups(): array
    {
        return Auth::can('group.manage') ? GroupModel::all() : [];
    }

    private function findManageableGroup(int $groupId): ?array
    {
        if ($groupId <= 0) {
            return null;
        }

        foreach ($this->manageableGroups() as $group) {
            if ((int) $group['id'] === $groupId) {
                return $group;
            }
        }

        return null;
    }

    /**
     * @return string[] ruoli assegnabili dall'utente corrente
     */
    private function assignableRoles(): array
    {
        return self::soloStudenti() ? ['studente'] : Auth::ROLES;
    }

    /**
     * L'amministratore e' uno solo (30/10, Alessandro): «Admin» si offre
     * solo a chi lo e' gia', o se non c'e' nessun altro admin attivo (cioe'
     * mai, in pratica: deve sempre restarcene uno). Un'opzione che verrebbe
     * sempre rifiutata sarebbe un comando che non fa quello che dice. Il
     * cambio di admin si fa a mano nel database.
     *
     * @return array<int, string>
     */
    private function ruoliPer(?int $userId): array
    {
        $ruoli = $this->assignableRoles();

        if (UserModel::altroAdminAttivo($userId) !== null) {
            $ruoli = array_values(array_filter($ruoli, static fn (string $r): bool => $r !== 'admin'));
        }

        return $ruoli;
    }

    /**
     * Rifiuta un secondo amministratore attivo (vedi `ruoliPer`), con il nome
     * di quello che c'e' gia'. Il controllo del server vale anche per chi
     * manda «admin» a mano.
     *
     * @param array{role: string, is_active: bool} $data
     */
    private function rifiutaSecondoAdmin(array $data, ?int $userId, string $redirect): void
    {
        if ($data['role'] !== 'admin' || !$data['is_active']) {
            return;
        }

        $altro = UserModel::altroAdminAttivo($userId);

        if ($altro !== null) {
            $this->fail('L\'Amministratore è uno solo, e c\'è già: ' . $altro['full_name']
                . '. Il cambio di Amministratore si fa nel database.', $redirect);
        }
    }

    /**
     * Nome e cognome si controllano qui (07/10): un errore rimanda a
     * `$siSbaglia` con la frase di `PersonName::clean()`.
     *
     * @return array{email: string, first_name: string, last_name: string, full_name: string,
     *               role: string, tutor_ids: int[], is_active: bool, phone: ?string, city: ?string}
     */
    private function dataFromPost(string $siSbaglia): array
    {
        try {
            [$firstName, $lastName] = PersonName::clean(
                (string) ($_POST['first_name'] ?? ''),
                (string) ($_POST['last_name'] ?? '')
            );
        } catch (\InvalidArgumentException $e) {
            $this->fail($e->getMessage(), $siSbaglia);
        }

        $role = (string) ($_POST['role'] ?? 'studente');
        $roles = $this->assignableRoles();

        if (!in_array($role, $roles, true)) {
            $role = $roles[0];
        }

        // Un assistente puo' affiancare piu' tutor: arrivano come elenco di caselle.
        $tutorIds = array_values(array_filter(
            array_map('intval', (array) ($_POST['tutor_ids'] ?? [])),
            static fn (int $v): bool => $v > 0
        ));

        // Il supervisore non sceglie i tutor: crea solo studenti.
        if (self::soloStudenti()) {
            $tutorIds = [];
        }

        return [
            'email' => trim((string) ($_POST['email'] ?? '')),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'full_name' => $firstName . ' ' . $lastName,
            'role' => $role,
            'tutor_ids' => $tutorIds,
            'is_active' => isset($_POST['is_active']),
            // Telefono e citta' (10/12): come dal profilo, tagliati alla misura
            // del campo; vuoti = NULL.
            'phone' => self::contatto('phone', 40),
            'city' => self::contatto('city', 120),
        ];
    }

    private static function contatto(string $campo, int $massimo): ?string
    {
        $valore = CampoContato::taglia((string) ($_POST[$campo] ?? ''), $massimo);

        return $valore === '' ? null : $valore;
    }
}
