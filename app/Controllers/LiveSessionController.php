<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Core\CampoContato;
use App\Core\CertificateService;
use App\Core\CalendarioIncontri;
use App\Auth\CourseRights;
use App\Core\CourseAccess;
use App\Core\Google\GoogleException;
use App\Core\Google\MeetCalendar;
use App\Core\LiveScope;
use App\Core\Mail\LiveSessionNotifier;
use App\Core\View;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\GroupModel;
use App\Models\IncontriCorsoModel;
use App\Models\LiveSessionAttendanceModel;
use App\Models\LiveSessionModel;
use App\Models\ModuleModel;
use App\Core\Agenda;
use App\Core\Avvisi;
use App\Core\Database;
use App\Core\DataApertura;
use App\Core\Ricorrenza;
use App\Core\SerieIncontri;
use App\Core\Mail\CodaEmail;
use App\Core\Errore;

/**
 * Sessioni live su Google Meet.
 *
 * Il link Meet viene creato insieme all'evento su Google Calendar quando le
 * credenziali sono configurate; se Google non e' configurato o risponde con un
 * errore, la sessione viene comunque salvata e il tutor puo' incollare un link
 * creato a mano. L'integrazione accelera il lavoro, non lo blocca.
 */
class LiveSessionController
{
    /** La descrizione della sessione dal vivo: 1.000 caratteri (10/10, Alessandro). */
    public const MAX_DESCRIPTION_CHARS = 1000;

    /**
     * Le date sbagliate per errore (15/12, Alessandro: una fine nel 2206
     * lasciava la sessione «In corso» per 180 anni). Un incontro puo' finire
     * dopo mezzanotte, ma non durare piu' di un giorno; e non si fissa oltre
     * due anni da oggi. Vale per chiunque crei o modifichi una sessione.
     */
    public const MAX_DURATA_ORE = 24;
    public const MAX_ANNI_AVANTI = \App\Core\DataApertura::MAX_ANNI_AVANTI;
    public const ERRORE_INIZIO_LONTANO = \App\Core\DataApertura::ERRORE_LONTANA;
    public const ERRORE_DURATA = 'La sessione dura più di 24 ore: controlla la data di fine.';

    /** In coda agli avvisi di un incontro rimasto senza link (29/12, Alessandro). */
    private const SENZA_LINK = ' In assenza del link, il promemoria del giorno non parte.';

    public function index(array $params = []): void
    {
        Auth::requireLogin();

        // L'assistente con «Incontri» spento (Impostazioni › Ruoli): accesso
        // negato, come i Report con il loro interruttore spento (24/11,
        // Alessandro). Prima la pagina, aperta dall'indirizzo, diceva
        // «Nessuna sessione in programma», come se non ce ne fossero.
        if (Auth::hasRole('assistente') && !Auth::can('live.view_assigned')) {
            Errore::pagina(403, 'Accesso negato: non hai i permessi per consultare le sessioni live.');
            exit;
        }

        $isStaff = $this->canManage();

        View::render('live/index', [
            'pageTitle' => 'Sessioni live',
            // L'elenco mostra quello che si puo' aprire: un incontro di un
            // modulo chiuso darebbe 403 al clic, e un elenco che propone
            // porte chiuse e' peggio di un elenco piu' corto.
            'sessions' => LiveScope::elencoPer((int) Auth::id()),
            'canManage' => $isStaff,
            // L'assistente vede la tabella dello staff, in sola lettura
            // (26/10, conflitto 6).
            'tabella' => $isStaff || Auth::hasRole('assistente'),
            'googleConfigured' => MeetCalendar::isConfigured(),
        ]);
    }

    public function show(array $params): void
    {
        Auth::requireLogin();

        $session = LiveSessionModel::find((int) $params['id']);

        if ($session === null) {
            $this->notFound('Sessione non trovata.');
            return;
        }

        if (!$this->canView($session)) {
            $this->rifiuta($session);
            return;
        }

        // Presenze e partecipanti solo per le sessioni del proprio perimetro.
        // L'assistente le legge, senza cambiarle (26/10, conflitto 6).
        $canManage = $this->canManage() && $this->inScope($session);
        // Con l'interruttore «Report» (26/10): le presenze sono dati degli
        // studenti, e senza i report l'assistente non li vede.
        $vedePresenze = $canManage || (Auth::hasRole('assistente') && Auth::can('report.view_assigned'));

        View::render('live/show', [
            'pageTitle' => $session['title'],
            'session' => $session,
            'canManage' => $canManage,
            'vedePresenze' => $vedePresenze,
            'participants' => $vedePresenze ? LiveSessionModel::participants((int) $session['id']) : [],
            // Gli inviti partono da soli (06/12): quanti l'hanno gia' ricevuto.
            'invitati' => $canManage ? count(LiveSessionModel::invitati((int) $session['id'])) : 0,
            'attendance' => $vedePresenze ? LiveSessionAttendanceModel::forSession((int) $session['id']) : [],
            'hasJoined' => LiveSessionAttendanceModel::hasJoined((int) $session['id'], (int) Auth::id()),
            // Il corso dell'incontro e' in bozza: gli inviti partono quando
            // viene pubblicato (06/11, 06/12).
            'inBozza' => LiveSessionModel::inBozza($session),
            'successivi' => $canManage ? $this->successivi($session) : [],
        ]);
    }


    public function createForm(array $params = []): void
    {
        $this->requireManage();

        View::render('live/form', [
            'pageTitle' => 'Nuova sessione live',
            'session' => null,
            'modules' => $this->moduleOptions(),
            'groups' => $gruppi = $this->groupOptions(),
            'corsiDeiGruppi' => GroupModel::corsiDi(array_map(static fn (array $g): int => (int) $g['id'], $gruppi)),
            'soloGruppo' => !Auth::hasRole('admin'),
            'googleConfigured' => MeetCalendar::isConfigured(),
        ]);
    }

    public function store(array $params = []): void
    {
        $this->requireManage();

        $data = $this->dataFromPost();
        $error = $this->validate($data);

        if ($error !== null) {
            $this->fail($error, '/live/create');
        }

        if (($_POST['ripeti'] ?? '') === '1') {
            $this->storeSerie($data);
        }

        $googleEventId = null;
        $meetLink = $data['meet_link'];
        $warning = null;

        // Link Meet automatico solo se non ne e' gia' stato incollato uno a mano.
        if ($meetLink === null) {
            [$googleEventId, $meetLink, $warning] = $this->createGoogleEvent($data);
        }

        $sessionId = LiveSessionModel::create(
            $data['module_id'],
            $data['group_id'],
            $data['title'],
            $data['description'],
            $data['starts_at'],
            $data['ends_at'],
            $googleEventId,
            $meetLink,
            (int) Auth::id()
        );

        self::ricalcola($data['module_id']);

        if ($warning !== null) {
            $_SESSION['flash_error'] = $warning;
        }

        // Gli inviti partono da soli, subito (06/12, Alessandro).
        $this->success('Sessione creata.' . $this->inviaInviti($sessionId) . self::ultimoDopo($data), '/live/' . $sessionId);
    }

    /**
     * Le date di «Ripeti l'incontro» (25/12, Alessandro), in JSON: la pagina
     * le mostra prima di creare, e la regola resta scritta una volta sola
     * (`App\Core\Ricorrenza`), la stessa che usa `storeSerie()`.
     */
    public function ricorrenza(array $params = []): void
    {
        $this->requireManage();

        $inizio = $this->normalizeDateTime(is_string($_GET['starts_at'] ?? null) ? $_GET['starts_at'] : '');
        $risposta = ['errore' => null, 'riassunto' => null, 'mensile' => null, 'giorno' => null, 'date' => []];

        if ($inizio !== '') {
            $primo = new \DateTimeImmutable($inizio);
            $risposta['giorno'] = (int) $primo->format('N');
            $risposta['mensile'] = Ricorrenza::vociMensili($primo);
            $regola = Ricorrenza::daModulo($primo, $_GET);
            $date = is_string($regola) ? $regola : $regola->date();

            if (is_string($date)) {
                $risposta['errore'] = $date;
            } else {
                $risposta['riassunto'] = $regola->riassunto($date);
                $risposta['date'] = array_map(static fn (string $d): array => [
                    'data' => $d,
                    'testo' => Ricorrenza::nomeGiorno((int) (new \DateTimeImmutable($d))->format('N')) . ' '
                        . (new \DateTimeImmutable($d))->format('d/m/Y'),
                ], $date);
            }
        }

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($risposta, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * Crea gli incontri di una ripetizione (25/12, Alessandro). Dopo, ognuno
     * e' un incontro come gli altri: si modifica e si elimina da solo o, dal
     * 29/12, insieme ai successivi (`SerieIncontri`).
     *
     * Prima gli eventi su Google, poi le righe tutte insieme in una
     * transazione: il giro di `bin/avvisi`, che puo' partire nel frattempo,
     * non vede una serie a meta' e non manda due inviti.
     *
     * @param array<string, mixed> $data i dati gia' controllati del primo incontro
     */
    private function storeSerie(array $data): never
    {
        $inizio = new \DateTimeImmutable($data['starts_at']);
        $fine = new \DateTimeImmutable($data['ends_at']);
        $regola = Ricorrenza::daModulo($inizio, $_POST);
        $date = is_string($regola) ? $regola : $regola->date();

        if (is_string($date)) {
            $this->fail($date, '/live/create');
        }

        $escluse = is_array($_POST['escluse'] ?? null) ? $_POST['escluse'] : [];
        $date = array_values(array_diff($date, array_filter($escluse, 'is_string')));

        if ($date === []) {
            $this->fail('Hai escluso tutte le date: lasciane almeno una.', '/live/create');
        }

        // La fine cade lo stesso numero di giorni dopo l'inizio (di solito
        // zero), alla stessa ora: cosi' l'ora legale non sposta niente.
        $giorni = (int) $inizio->setTime(0, 0)->diff($fine->setTime(0, 0))->days;
        $orari = array_map(static fn (string $d): array => [
            new \DateTimeImmutable($d . ' ' . $inizio->format('H:i:s')),
            (new \DateTimeImmutable($d . ' ' . $fine->format('H:i:s')))->modify('+' . $giorni . ' days'),
        ], $date);

        // Fino a sessanta richieste a Google una dopo l'altra: chi chiude la
        // pagina nel frattempo non deve lasciare il lavoro a meta'.
        ignore_user_abort(true);
        set_time_limit(0);

        $calendario = $data['meet_link'] === null ? MeetCalendar::fromEnv() : null;
        $eventi = [];
        $avviso = null;

        if ($calendario !== null) {
            ['eventi' => $eventi, 'errore' => $errore] = $calendario->createEvents($data['title'], $data['description'], $orari);

            if ($errore !== null) {
                error_log('[Google] ' . $errore);
                $avviso = sprintf(
                    'Google ha rifiutato la richiesta (%s): %d %s senza link Meet. Aprili per riprovare la sincronizzazione o inserire un link a mano.' . self::SENZA_LINK,
                    $errore,
                    count($orari) - count($eventi),
                    count($orari) - count($eventi) === 1 ? 'incontro è' : 'incontri sono'
                );
            }
        } elseif ($data['meet_link'] === null) {
            $avviso = 'Google Calendar non è configurato: gli incontri sono stati salvati senza link Meet, puoi inserirne uno manualmente.' . self::SENZA_LINK;
        }

        $pdo = Database::connection();
        $ids = [];

        try {
            $pdo->beginTransaction();

            foreach ($orari as $i => [$da, $a]) {
                $ids[] = LiveSessionModel::create(
                    $data['module_id'],
                    $data['group_id'],
                    $data['title'],
                    $data['description'],
                    $da->format('Y-m-d H:i:s'),
                    $a->format('Y-m-d H:i:s'),
                    $eventi[$i]['event_id'] ?? null,
                    $data['meet_link'] ?? $eventi[$i]['meet_link'] ?? null,
                    (int) Auth::id()
                );
            }

            if (count($ids) > 1) {
                LiveSessionModel::segnaSerie($ids);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // Niente salvato: via anche gli eventi, o resterebbero nel
            // calendario di Google senza un incontro.
            foreach ($eventi as $evento) {
                try {
                    $calendario?->deleteEvent($evento['event_id']);
                } catch (GoogleException $g) {
                    error_log('[Google] ' . $g->getMessage());
                }
            }

            throw $e;
        }

        self::ricalcola($data['module_id']);

        if ($avviso !== null) {
            $_SESSION['flash_error'] = $avviso;
        }

        $this->success(
            (count($ids) === 1 ? 'Sessione creata.' : count($ids) . ' sessioni create.') . $this->inviaInviti($ids) . self::ultimoDopo($data),
            '/live'
        );
    }

    public function editForm(array $params): void
    {
        $this->requireManage();

        $session = LiveSessionModel::find((int) $params['id']);
        $this->requireInScope($session);

        if ($session === null) {
            $this->notFound('Sessione non trovata.');
            return;
        }

        View::render('live/form', [
            'pageTitle' => 'Modifica sessione',
            'session' => $session,
            'successivi' => $this->successivi($session),
            'modules' => $this->moduleOptions(),
            'groups' => $gruppi = $this->groupOptions(),
            'corsiDeiGruppi' => GroupModel::corsiDi(array_map(static fn (array $g): int => (int) $g['id'], $gruppi)),
            'soloGruppo' => !Auth::hasRole('admin'),
            'googleConfigured' => MeetCalendar::isConfigured(),
        ]);
    }

    public function update(array $params): void
    {
        $this->requireManage();

        $session = LiveSessionModel::find((int) $params['id']);
        $this->requireInScope($session);

        if ($session === null) {
            $this->notFound('Sessione non trovata.');
            return;
        }

        $id = (int) $session['id'];
        $redirect = '/live/' . $id . '/edit';
        $data = $this->dataFromPost();
        $error = $this->validate($data);

        if ($error !== null) {
            $this->fail($error, $redirect);
        }

        // Gli orari di prima servono dopo, per dire nell'avviso da dove si
        // sposta l'incontro: vanno letti finche' la riga e' ancora quella.
        $primaInizio = (string) $session['starts_at'];
        $primaFine = (string) $session['ends_at'];
        $orarioCambiato = $data['starts_at'] !== $primaInizio || $data['ends_at'] !== $primaFine;

        // I successivi della serie, se si e' scelto di spostarli insieme
        // (29/12): solo data e ora, il resto e' di questo incontro.
        $successivi = $orarioCambiato && ($_POST['successivi'] ?? '') === '1' ? $this->successivi($session) : [];
        $spostati = [];

        foreach ($successivi as $s) {
            $nuovi = SerieIncontri::sposta(['starts_at' => $primaInizio, 'ends_at' => $primaFine], $data, $s);

            if (DataApertura::troppoLontana($nuovi['starts_at'])) {
                $this->fail('Spostandoli tutti, gli ultimi incontri sarebbero oltre due anni da oggi: controlla la data di inizio.', $redirect);
            }

            $spostati[] = $nuovi + $s;
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            LiveSessionModel::update(
                $id,
                $data['module_id'],
                $data['group_id'],
                $data['title'],
                $data['description'],
                $data['starts_at'],
                $data['ends_at']
            );

            foreach ($spostati as $s) {
                LiveSessionModel::spostaA((int) $s['id'], $s['starts_at'], $s['ends_at']);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();

            throw $e;
        }

        self::ricalcola($data['module_id'], $session['module_id'], ...array_column($spostati, 'module_id'));

        // Il link incollato a mano ha la precedenza e stacca la sessione da Google.
        $linkManuale = $data['meet_link'] !== null && $data['meet_link'] !== $session['meet_link'];

        if ($linkManuale) {
            LiveSessionModel::updateGoogleReferences($id, null, $data['meet_link']);
        }

        $warning = $linkManuale ? null : $this->syncGoogleEvent($session, $data);
        $warning = $this->allineaSuccessivi($spostati) ?? $warning;

        if ($warning !== null) {
            $_SESSION['flash_error'] = $warning;
        }

        $messaggio = $linkManuale
            ? 'Sessione aggiornata con il link inserito manualmente.'
            : 'Sessione aggiornata.';

        if ($spostati !== []) {
            $messaggio .= (count($spostati) === 1 ? ' Spostato anche l’incontro dopo.' : ' Spostati anche i ' . count($spostati) . ' incontri dopo.')
                . $this->notifyChanges([$session, ...$successivi]);
        } elseif ($orarioCambiato) {
            $messaggio .= ' ' . $this->notifyChange($id, $primaInizio, $primaFine);
        }

        // Dopo il cambio di orario, che va a chi aveva gia' l'invito: chi
        // diventa atteso adesso (un altro gruppo) riceve l'invito con
        // l'orario nuovo, e non anche l'avviso del cambio.
        $messaggio .= $this->inviaInviti($id) . (self::ultimoDopo($data) ?: self::ultimoDopo($session));

        $this->success(trim($messaggio), '/live/' . $id);
    }

    public function destroy(array $params): void
    {
        $this->requireManage();

        $session = LiveSessionModel::find((int) $params['id']);
        $this->requireInScope($session);

        if ($session === null) {
            $this->notFound('Sessione non trovata.');
            return;
        }

        // Insieme ai successivi della serie (29/12, Alessandro).
        $successivi = ($_POST['successivi'] ?? '') === '1' ? $this->successivi($session) : [];

        if ($successivi !== []) {
            $this->eliminaSerie([$session, ...$successivi]);
        }

        $warning = null;

        if (!empty($session['google_event_id'])) {
            $calendar = MeetCalendar::fromEnv();

            try {
                $calendar?->deleteEvent((string) $session['google_event_id']);
            } catch (GoogleException $e) {
                error_log('[Google] ' . $e->getMessage());
                $warning = 'Sessione eliminata, ma l’evento su Google Calendar va rimosso a mano: ' . $e->getMessage();
            }
        }

        // I destinatari vanno letti prima della cancellazione: dopo, la riga
        // non c'e' piu' e la lista tornerebbe vuota. Di un incontro gia'
        // concluso non si avvisa nessuno: non c'e' piu' niente da disdire.
        // Solo chi aveva ricevuto l'invito (06/12).
        $daAvvisare = $this->isOver($session) ? [] : LiveSessionModel::invitati((int) $session['id']);

        LiveSessionModel::delete((int) $session['id']);
        self::ricalcola($session['module_id']);

        if ($warning !== null) {
            $_SESSION['flash_error'] = $warning;
        }

        $messaggio = 'Sessione eliminata.';

        if ($daAvvisare !== []) {
            $messaggio .= ' ' . LiveSessionNotifier::summary(
                LiveSessionNotifier::cancellation($session, $daAvvisare),
                'Avvisi di annullamento'
            );
        }

        $this->success($messaggio . self::ultimoDopo($session), '/live');
    }

    /**
     * Elimina piu' incontri di una serie, con una sola email a testa. Un
     * evento che Google non toglie non ferma gli altri incontri; dopo il
     * primo rifiuto non si insiste, o una rete ferma terrebbe la pagina ad
     * aspettare una volta per incontro.
     *
     * @param non-empty-list<array<string, mixed>> $incontri in ordine di data
     */
    private function eliminaSerie(array $incontri): never
    {
        ignore_user_abort(true);
        set_time_limit(0);

        $calendar = MeetCalendar::fromEnv();
        $conEvento = array_values(array_filter($incontri, static fn (array $s): bool => !empty($s['google_event_id'])));

        foreach ($conEvento as $i => $s) {
            try {
                MeetCalendar::riprova(static fn () => $calendar?->deleteEvent((string) $s['google_event_id']));
            } catch (GoogleException $e) {
                error_log('[Google] ' . $e->getMessage());
                $restano = count($conEvento) - $i;
                $_SESSION['flash_error'] = 'Sessioni eliminate, ma '
                    . ($restano === 1 ? 'un evento va rimosso' : $restano . ' eventi vanno rimossi')
                    . ' a mano da Google Calendar: ' . $e->getMessage();
                break;
            }
        }

        // Prima di cancellare: dopo, gli inviti non ci sono piu'.
        $persone = LiveSessionNotifier::perPersona($incontri);
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            foreach ($incontri as $s) {
                LiveSessionModel::delete((int) $s['id']);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();

            throw $e;
        }

        self::ricalcola(...array_column($incontri, 'module_id'));

        $messaggio = count($incontri) . ' sessioni eliminate.';

        if ($persone !== []) {
            $messaggio .= ' ' . LiveSessionNotifier::summary(LiveSessionNotifier::cancellations($persone), 'Avvisi di annullamento');
        }

        $this->success($messaggio . self::ultimoDopo($incontri[0]), '/live');
    }

    /**
     * I successivi della serie che chi guarda puo' gestire: un tutor non
     * tocca un incontro passato nel frattempo a un gruppo non suo.
     *
     * @param array<string, mixed> $session
     * @return list<array<string, mixed>>
     */
    private function successivi(array $session): array
    {
        return array_values(array_filter(LiveSessionModel::successivi($session), $this->inScope(...)));
    }

    /**
     * Allinea gli eventi Google dei successivi spostati. Torna l'avviso, se
     * Google ne ha rifiutato uno: dal primo rifiuto non si insiste.
     *
     * @param list<array<string, mixed>> $spostati con gli orari nuovi
     */
    private function allineaSuccessivi(array $spostati): ?string
    {
        $conEvento = array_values(array_filter($spostati, static fn (array $s): bool => !empty($s['google_event_id'])));

        if ($conEvento === []) {
            return null;
        }

        ignore_user_abort(true);
        set_time_limit(0);

        foreach ($conEvento as $i => $s) {
            if (($avviso = $this->syncGoogleEvent($s, $s)) !== null) {
                $restano = count($conEvento) - $i;

                return $restano === 1
                    ? $avviso
                    : $avviso . ' Vale per ' . $restano . ' degli incontri dopo: aprili e salvali per riprovare.';
            }
        }

        return null;
    }

    /**
     * Una sola email a testa con tutti gli incontri spostati (29/12). Le
     * righe si rileggono: servono i dati aggiornati.
     *
     * @param non-empty-list<array<string, mixed>> $prima gli incontri com'erano
     */
    private function notifyChanges(array $prima): string
    {
        $orari = [];
        $adesso = [];

        foreach ($prima as $s) {
            $nuovo = LiveSessionModel::find((int) $s['id']);

            if ($nuovo !== null && !$this->isOver($nuovo)) {
                $orari[(int) $s['id']] = ['starts_at' => (string) $s['starts_at'], 'ends_at' => (string) $s['ends_at']];
                $adesso[] = $nuovo;
            }
        }

        $esito = LiveSessionNotifier::changes($adesso, $orari);

        return $esito['recipients'] === 0 ? '' : ' ' . LiveSessionNotifier::summary($esito, 'Avvisi del cambio di orario');
    }

    /**
     * Ingresso dallo studente: registra la presenza e reindirizza al Meet.
     */
    public function join(array $params): void
    {
        Auth::requireLogin();

        $session = LiveSessionModel::find((int) $params['id']);

        if ($session === null) {
            $this->notFound('Sessione non trovata.');
            return;
        }

        if (!$this->canView($session)) {
            $this->rifiuta($session);
            return;
        }

        if (empty($session['meet_link'])) {
            $this->fail('Questa sessione non ha ancora un link Meet.', '/live/' . (int) $session['id']);
        }

        // Lo staff entra senza comparire fra i presenti, assistente compreso
        // (26/10): partecipa per lavoro, non e' uno studente atteso.
        if (!$this->canManage() && !Auth::hasRole('assistente')) {
            LiveSessionAttendanceModel::markJoined((int) $session['id'], (int) Auth::id());
        }

        header('Location: ' . $session['meet_link']);
        exit;
    }

    /**
     * Gli incontri entrano nell'avanzamento dei corsi in cui contano
     * (27/12): dopo averne creato, spostato o eliminato uno si rifa' il
     * conto dei corsi dei moduli dati.
     */
    private static function ricalcola(int|string|null ...$moduleIds): void
    {
        $corsi = [];

        foreach (array_filter($moduleIds) as $moduleId) {
            $corsi[] = (int) (ModuleModel::find((int) $moduleId)['course_id'] ?? 0);
        }

        EnrollmentModel::ricalcolaConIncontri($corsi);
    }

    /**
     * Quando e' adesso l'ultimo incontro del gruppo, da aggiungere all'esito
     * (27/12, `CalendarioIncontri`): se nel corso del modulo gli incontri
     * contano. Di un incontro di tutto il corso non si dice: ogni gruppo ha
     * il suo calendario, nella sua pagina.
     *
     * @param array<string, mixed> $incontro
     */
    private static function ultimoDopo(array $incontro): string
    {
        if (empty($incontro['group_id']) || empty($incontro['module_id'])) {
            return '';
        }

        $courseId = (int) (ModuleModel::find((int) $incontro['module_id'])['course_id'] ?? 0);
        $c = IncontriCorsoModel::delGruppo((int) $incontro['group_id'])[$courseId] ?? null;

        return $c === null ? '' : ' ' . CalendarioIncontri::esito($c['ultimo']);
    }

    /**
     * La presenza segnata a mano puo' essere l'ultima cosa che mancava
     * (27/12): se nel corso contano e lo studente adesso ha tutto,
     * l'attestato parte qui. Torna la frase da aggiungere all'esito.
     *
     * @param array<string, mixed> $session
     */
    private static function attestatoDopoLaPresenza(array $session, int $userId): string
    {
        $courseId = (int) ($session['course_id'] ?? 0);

        if ($courseId <= 0 || (int) (CourseModel::find($courseId)['incontri_contano'] ?? 0) === 0) {
            return '';
        }

        EnrollmentModel::ricalcolaAvanzamentoCorso($courseId, $userId);

        if (!CourseModel::rilasciaAttestato($courseId)) {
            return CertificateService::avvisaSenzaAttestato($userId, $courseId) ? ' Lo studente ha completato il corso.' : '';
        }

        try {
            return CertificateService::issueIfEligible($userId, $courseId) === null
                ? ''
                : ' Lo studente ha completato il corso: attestato emesso.';
        } catch (\RuntimeException $e) {
            error_log('[Certificati] ' . $e->getMessage());

            return '';
        }
    }

    /**
     * Registro presenze del tutor: segna o toglie un partecipante.
     */
    public function setAttendance(array $params): void
    {
        $this->requireManage();

        $session = LiveSessionModel::find((int) $params['id']);
        $this->requireInScope($session);

        if ($session === null) {
            $this->notFound('Sessione non trovata.');
            return;
        }

        $sessionId = (int) $session['id'];
        $userId = (int) $params['userId'];

        if (($_POST['present'] ?? '0') === '1') {
            LiveSessionAttendanceModel::markManually($sessionId, $userId);
            $this->success('Presenza registrata.' . self::attestatoDopoLaPresenza($session, $userId), '/live/' . $sessionId);
        }

        LiveSessionAttendanceModel::remove($sessionId, $userId);
        // La percentuale scende; il completato e l'attestato restano (27/12).
        self::ricalcola($session['module_id']);

        $this->success('Presenza rimossa.', '/live/' . $sessionId);
    }

    /**
     * Riprova la creazione dell'evento Google per una sessione che ne e' priva
     * (utile quando le credenziali arrivano dopo, o dopo un errore temporaneo).
     */
    public function syncGoogle(array $params): void
    {
        $this->requireManage();

        $session = LiveSessionModel::find((int) $params['id']);
        $this->requireInScope($session);

        if ($session === null) {
            $this->notFound('Sessione non trovata.');
            return;
        }

        $id = (int) $session['id'];
        $calendar = MeetCalendar::fromEnv();

        if ($calendar === null) {
            $this->fail('Google Calendar non è configurato: inserisci un link Meet manuale.', '/live/' . $id);
        }

        try {
            $event = $calendar->createEvent(
                (string) $session['title'],
                $session['description'] !== null ? (string) $session['description'] : null,
                new \DateTimeImmutable((string) $session['starts_at']),
                new \DateTimeImmutable((string) $session['ends_at'])
            );
        } catch (GoogleException $e) {
            error_log('[Google] ' . $e->getMessage());
            $this->fail('Google ha rifiutato la richiesta: ' . $e->getMessage(), '/live/' . $id);
        } catch (\Exception $e) {
            $this->fail('Date della sessione non valide: ' . $e->getMessage(), '/live/' . $id);
        }

        LiveSessionModel::updateGoogleReferences($id, $event['event_id'], $event['meet_link']);

        $this->success(
            $event['meet_link'] !== null
                ? 'Evento creato su Google Calendar con link Meet.'
                : 'Evento creato su Google Calendar, ma senza link Meet: verifica la delega a livello di dominio.' . self::SENZA_LINK,
            '/live/' . $id
        );
    }

    // ---------------------------------------------------------------
    // Helper privati
    // ---------------------------------------------------------------

    /**
     * La gestione delle sessioni segue `course.edit` (admin e tutor).
     */
    /**
     * La sessione rientra nel perimetro dell'utente? L'admin le vede tutte; il
     * tutor quelle dei moduli dei corsi assegnati ai suoi gruppi, e quelle
     * rivolte direttamente a un suo gruppo.
     */
    /*
     * Le tre regole di visibilita' stanno in `App\Core\LiveScope`, non
     * qui: dalla 0090 le pagine che mostrano incontri sono due — questa e
     * l'agenda — e una regola scritta in due posti prima o poi dice due
     * cose diverse. Questi metodi restano come scorciatoie leggibili.
     */
    private function inScope(array $session): bool
    {
        return LiveScope::gestibile($session);
    }

    private function requireInScope(?array $session): void
    {
        // Una sessione che non esiste la lascia al 404 del chiamante.
        if ($session !== null && !$this->inScope($session)) {
            Errore::pagina(403, 'Accesso negato: questo incontro non riguarda i tuoi corsi o i tuoi gruppi.');
            exit;
        }
    }

    private function isMyGroup(int $groupId): bool
    {
        return LiveScope::gruppoMio($groupId);
    }

    private function groupOptions(): array
    {
        return Auth::hasRole('admin') ? GroupModel::all() : GroupModel::forTutor((int) Auth::id());
    }

    private function canManage(): bool
    {
        return Auth::can('course.edit');
    }

    private function requireManage(): void
    {
        Auth::requirePermission('course.edit');
    }

    private function canView(array $session): bool
    {
        return LiveScope::visibile($session);
    }

    /**
     * La pagina rifiutata. Se l'incontro e' dello studente ma il suo modulo
     * e' ancora chiuso (06/12), dice quando si apre: ci si arriva anche dal
     * calendario sul telefono, dove l'incontro c'e' gia'.
     *
     * @param array<string, mixed> $session
     */
    private function rifiuta(array $session): void
    {
        $chiuso = LiveScope::chiusoConIlModulo($session);

        if ($chiuso !== null) {
            $apertura = !empty($chiuso['modulo_apertura']) ? new \DateTimeImmutable((string) $chiuso['modulo_apertura']) : null;
            Errore::pagina(403, 'Questo incontro ' . lcfirst(strip_tags(Agenda::fraseChiuso((string) $chiuso['module_title'], $apertura))) . '.');

            return;
        }

        Errore::pagina(403, 'Questa sessione non è fra quelle a cui sei iscritto.');
    }

    /**
     * @return array{module_id: int|null, group_id: int|null, title: string, description: string|null, starts_at: string, ends_at: string, meet_link: string|null}
     */
    private function dataFromPost(): array
    {
        $moduleId = (int) ($_POST['module_id'] ?? 0);
        $groupId = (int) ($_POST['group_id'] ?? 0);
        $description = CampoContato::taglia((string) ($_POST['description'] ?? ''), self::MAX_DESCRIPTION_CHARS);
        $meetLink = trim((string) ($_POST['meet_link'] ?? ''));

        return [
            'module_id' => $moduleId > 0 ? $moduleId : null,
            'group_id' => $groupId > 0 ? $groupId : null,
            'title' => trim((string) ($_POST['title'] ?? '')),
            'description' => $description === '' ? null : $description,
            'starts_at' => $this->normalizeDateTime((string) ($_POST['starts_at'] ?? '')),
            'ends_at' => $this->normalizeDateTime((string) ($_POST['ends_at'] ?? '')),
            'meet_link' => $meetLink === '' ? null : $meetLink,
        ];
    }

    /**
     * @param array{module_id: int|null, group_id: int|null, title: string, starts_at: string, ends_at: string, meet_link: string|null} $data
     */
    private function validate(array $data): ?string
    {
        if ($data['title'] === '') {
            return 'Il titolo della sessione è obbligatorio.';
        }

        if ($data['starts_at'] === '' || $data['ends_at'] === '') {
            return 'Indica data e ora di inizio e di fine.';
        }

        if ($data['ends_at'] <= $data['starts_at']) {
            return 'La fine della sessione deve essere successiva all’inizio.';
        }

        if ($data['starts_at'] > (new \DateTimeImmutable('+' . self::MAX_ANNI_AVANTI . ' years'))->format('Y-m-d H:i:s')) {
            return self::ERRORE_INIZIO_LONTANO;
        }

        if (strtotime($data['ends_at']) - strtotime($data['starts_at']) > self::MAX_DURATA_ORE * 3600) {
            return self::ERRORE_DURATA;
        }

        // Senza modulo ne' gruppo la sessione non avrebbe partecipanti.
        if ($data['module_id'] === null && $data['group_id'] === null) {
            return 'Collega la sessione a un modulo di corso, a un gruppo, o a entrambi.';
        }

        if ($data['module_id'] !== null && ModuleModel::find($data['module_id']) === null) {
            return 'Modulo non trovato.';
        }

        // La verifica finale non e' un contenuto del corso (28/10): niente
        // incontri, nemmeno con un invio costruito a mano.
        if ($data['module_id'] !== null && !empty(ModuleModel::find($data['module_id'])['is_final'])) {
            return 'La verifica finale non ha incontri: scegli un altro modulo.';
        }

        if ($data['group_id'] !== null && GroupModel::find($data['group_id']) === null) {
            return 'Gruppo non trovato.';
        }

        // Il tutor programma incontri per i suoi gruppi (26/10, conflitto 2):
        // il gruppo e' obbligatorio, e il modulo, se c'e', e' di un corso del
        // gruppo. Gli incontri di tutto il corso li crea l'admin. La tendina
        // mostra gia' solo questi, ma una richiesta costruita a mano non passa
        // dalla tendina.
        if (!Auth::hasRole('admin')) {
            if ($data['group_id'] === null) {
                return 'Scegli il gruppo: gli incontri per tutto il corso li crea l\'Amministratore.';
            }

            if (!$this->isMyGroup($data['group_id'])) {
                return 'Il gruppo scelto non è uno dei tuoi.';
            }

            if ($data['module_id'] !== null) {
                $module = ModuleModel::find($data['module_id']);

                if ($module !== null && !in_array((int) $module['course_id'], GroupModel::courseIds($data['group_id']), true)) {
                    return 'Il modulo scelto non è di un corso del gruppo.';
                }
            }
        }

        // Solo https, come i link di pagamento: `FILTER_VALIDATE_URL` da solo
        // accetta qualunque schema, `javascript://` compreso (27/12).
        if ($data['meet_link'] !== null
            && (!str_starts_with(strtolower($data['meet_link']), 'https://') || !filter_var($data['meet_link'], FILTER_VALIDATE_URL))) {
            return 'Il link Meet non è valido: deve cominciare con «https://».';
        }

        return null;
    }

    /**
     * Converte l'input datetime-local ("2026-09-20T18:30") nel formato MySQL.
     */
    private function normalizeDateTime(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        $date = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value)
            ?: \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value);

        return $date === false ? '' : $date->format('Y-m-d H:i:s');
    }

    /**
     * @param array<string, mixed> $data
     * @return array{0: string|null, 1: string|null, 2: string|null} id evento, link Meet, eventuale avviso
     */
    private function createGoogleEvent(array $data): array
    {
        $calendar = MeetCalendar::fromEnv();

        if ($calendar === null) {
            return [null, null, 'Google Calendar non è configurato: la sessione è stata salvata senza link Meet, puoi inserirne uno manualmente.' . self::SENZA_LINK];
        }

        try {
            $event = $calendar->createEvent(
                $data['title'],
                $data['description'],
                new \DateTimeImmutable($data['starts_at']),
                new \DateTimeImmutable($data['ends_at'])
            );
        } catch (GoogleException $e) {
            error_log('[Google] ' . $e->getMessage());

            return [null, null, 'Sessione salvata, ma Google ha rifiutato la richiesta (' . $e->getMessage() . '). Puoi inserire un link Meet manuale o riprovare la sincronizzazione.' . self::SENZA_LINK];
        }

        return [$event['event_id'], $event['meet_link'], null];
    }

    /**
     * @param array<string, mixed> $session
     * @param array<string, mixed> $data
     */
    private function syncGoogleEvent(array $session, array $data): ?string
    {
        if (empty($session['google_event_id'])) {
            return null;
        }

        $calendar = MeetCalendar::fromEnv();

        if ($calendar === null) {
            return 'Sessione aggiornata, ma Google Calendar non è più configurato: l’evento non è stato allineato.';
        }

        try {
            $event = MeetCalendar::riprova(static fn (): array => $calendar->updateEvent(
                (string) $session['google_event_id'],
                $data['title'],
                $data['description'],
                new \DateTimeImmutable($data['starts_at']),
                new \DateTimeImmutable($data['ends_at'])
            ));
        } catch (GoogleException $e) {
            error_log('[Google] ' . $e->getMessage());

            return 'Sessione aggiornata, ma l’evento Google non è stato allineato: ' . $e->getMessage();
        }

        if ($event['meet_link'] !== null) {
            LiveSessionModel::updateGoogleReferences(
                (int) $session['id'],
                $event['event_id'],
                $event['meet_link']
            );
        }

        return null;
    }

    /**
     * Avvisa del cambio di orario e restituisce la frase da aggiungere al
     * messaggio di conferma.
     *
     * La sessione viene riletta: l'avviso deve riportare il link e i dati
     * aggiornati, non quelli con cui la pagina era stata aperta.
     */
    private function notifyChange(int $id, string $previousStart, string $previousEnd): string
    {
        $session = LiveSessionModel::find($id);

        if ($session === null || $this->isOver($session)) {
            return '';
        }

        // A chi aveva ricevuto l'invito (06/12). Nessuno: niente da dire.
        $invitati = LiveSessionModel::invitati($id);

        if ($invitati === []) {
            return '';
        }

        return LiveSessionNotifier::summary(
            LiveSessionNotifier::change(
                $session,
                ['starts_at' => $previousStart, 'ends_at' => $previousEnd],
                $invitati
            ),
            'Avvisi del cambio di orario'
        );
    }

    /**
     * Mette subito in coda gli inviti di un incontro appena creato o
     * modificato (06/12, Alessandro): a chi e' atteso e non l'ha ancora
     * ricevuto. Gli altri, che diventano attesi dopo, li prende `bin/avvisi`.
     * Restituisce la frase da aggiungere al messaggio di conferma. Per una
     * serie (25/12) ognuno riceve un invito solo, con tutte le date.
     *
     * @param int|list<int> $id
     */
    private function inviaInviti(int|array $id): string
    {
        $esito = Avvisi::inviti(false, $id);

        if ($esito['mandate'] === 0) {
            return '';
        }

        return sprintf(
            ' Inviti in coda per %d %s%s: partono al prossimo giro della posta, entro %d minuti.',
            $esito['mandate'],
            $esito['mandate'] === 1 ? 'partecipante' : 'partecipanti',
            is_array($id) && count($id) > 1 ? ', uno solo a testa con tutte le date' : '',
            CodaEmail::MINUTI_DEL_GIRO
        );
    }

    /**
     * @param array<string, mixed> $session
     */
    private function isOver(array $session): bool
    {
        return strtotime((string) $session['ends_at']) < time();
    }


    /**
     * Moduli disponibili, etichettati con il corso di appartenenza.
     */
    private function moduleOptions(): array
    {
        $options = [];

        // Il tutor sceglie il tema fra i moduli dei corsi dei suoi gruppi.
        $suoi = Auth::hasRole('admin') ? null : CourseRights::courseIdsFor((int) Auth::id());

        $corsi = array_values(array_filter(
            CourseModel::allForStaff(),
            static fn (array $c): bool => $suoi === null || in_array((int) $c['id'], $suoi, true)
        ));
        // Senza la verifica finale (28/10): non e' un contenuto del corso.
        $moduli = ModuleModel::contenutiDeiCorsi(array_map(static fn (array $c): int => (int) $c['id'], $corsi));

        foreach ($corsi as $course) {
            foreach ($moduli[(int) $course['id']] as $module) {
                $options[] = [
                    'id' => (int) $module['id'],
                    'label' => $course['title'] . ' — ' . $module['title'],
                    'corso' => (int) $course['id'],
                    // Gli incontri contano: la frase di form.php (27/12).
                    'contano' => (int) $course['incontri_contano'] === 1,
                ];
            }
        }

        return $options;
    }

    private function success(string $message, string $location): never
    {
        $_SESSION['flash_success'] = $message;

        $this->redirect($location);
    }

    private function fail(string $message, string $location): never
    {
        $_SESSION['flash_error'] = $message;

        $this->redirect($location);
    }

    private function redirect(string $location): never
    {
        header('Location: ' . $location);
        exit;
    }

    private function notFound(string $message): void
    {
        Errore::pagina(404, $message);
    }
}
