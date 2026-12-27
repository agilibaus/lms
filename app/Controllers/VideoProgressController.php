<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Auth\CourseRights;
use App\Auth\StudentScope;
use App\Core\ColonneGruppo;
use App\Core\Csrf;
use App\Core\Csv;
use App\Core\View;
use App\Core\WatchIntervals;
use App\Core\Xlsx;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\GroupModel;
use App\Models\LessonModel;
use App\Models\ModuleModel;
use App\Models\VideoProgressModel;
use App\Core\Errore;

/**
 * Riceve dal player quanto lo studente ha guardato, e mostra il rendiconto
 * di una lezione.
 *
 * Sul dato in arrivo, da tenere bene a mente leggendo questo file: lo manda
 * il JavaScript dello studente, e il JavaScript dello studente e' modificabile
 * da chiunque apra gli strumenti per sviluppatori. I controlli qui sotto
 * rendono inefficace la falsificazione ingenua — non si guardano dieci minuti
 * di video in due minuti di orologio, non si guarda un video oltre la sua
 * durata — ma **non rendono il dato infalsificabile**, e nessun controllo
 * lato server puo' farlo, perche' il dato nasce dalla parte sbagliata della
 * rete. Vedi pistacchio-lms.md Sezione 8.2.
 */
class VideoProgressController
{
    /**
     * Ogni quanto lo script manda i dati. Serve a sapere quanto tempo di
     * orologio e' lecito che sia passato fra due invii: se ne arrivano tre
     * al secondo, il tetto di plausibilita' non li lascia passare comunque.
     */
    public const REPORT_EVERY_SECONDS = 60;

    /**
     * Sotto questa soglia «riprendi» non compare: tornare al secondo 12 non
     * e' riprendere, e' ricominciare con un fastidio in piu'.
     */
    public const RESUME_MIN_SECONDS = 30;

    /**
     * E nemmeno negli ultimi secondi: chi e' arrivato in fondo vuole
     * rivederlo da capo, non riprendere dai titoli di coda.
     */
    public const RESUME_TAIL_SECONDS = 30;

    // ---------------------------------------------------------------
    // Ricezione
    // ---------------------------------------------------------------

    /**
     * POST /lessons/{id}/fruizione — chiamato dallo script del player.
     *
     * Risponde sempre JSON, anche in errore: dall'altra parte c'e' un
     * `fetch`, non un browser che naviga.
     */
    public function store(array $params): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        // Gli stessi controlli di ogni altra pagina — utente ancora
        // esistente, sessione non aperta con una password poi cambiata,
        // nessun cambio password in sospeso — ma come risposta invece che
        // come rimando: un 302 verso `/login` il `fetch` lo seguirebbe, e
        // lo script si ritroverebbe in mano la pagina di accesso senza
        // capire che la sessione e' scaduta.
        if (!Auth::sessionIsCurrent()) {
            http_response_code(401);
            echo json_encode(['errore' => 'sessione scaduta']);
            return;
        }

        if (!Csrf::isValid($_POST[Csrf::FIELD] ?? null)) {
            http_response_code(419);
            echo json_encode(['errore' => 'token non valido']);
            return;
        }

        $lessonId = (int) $params['id'];
        $lesson = LessonModel::find($lessonId);

        if ($lesson === null) {
            http_response_code(404);
            echo json_encode(['errore' => 'lezione non trovata']);
            return;
        }

        $module = ModuleModel::find((int) $lesson['module_id']);

        if ($module === null) {
            http_response_code(404);
            echo json_encode(['errore' => 'lezione non trovata']);
            return;
        }

        $userId = (int) Auth::id();
        $courseId = (int) $module['course_id'];

        // Solo lo studente iscritto genera fruizione. Lo staff puo' guardare i
        // video per lavoro, e quel tempo non e' didattica di nessuno: non va
        // nel rendiconto, nemmeno se ha iscrizioni (13/11: uno studente
        // diventato staff le conserva). La stessa regola di «Segna come
        // fatta» e dell'invio dei questionari (0360).
        if (!Auth::hasRole('studente')) {
            http_response_code(204);
            return;
        }

        if (EnrollmentModel::find($userId, $courseId) === null) {
            http_response_code(403);
            echo json_encode(['errore' => 'non iscritto']);
            return;
        }

        $durata = self::durationFromPost();
        $posizione = max(0, (int) ($_POST['posizione'] ?? 0));

        if ($durata !== null && $durata > 0) {
            $posizione = min($posizione, $durata);
        }

        $nuovi = WatchIntervals::fromJson(
            isset($_POST['intervalli']) ? (string) $_POST['intervalli'] : null,
            $durata
        );

        // Quanto orologio e' passato dall'ultima scrittura di questo
        // studente su questa lezione. La prima volta non c'e' un «prima»:
        // vale l'intervallo di invio, cosi' la finestra iniziale e' la
        // stessa delle successive.
        //
        // Il conto lo fa il database: vedi il commento su
        // `secondsSinceLastWrite()`, e' l'unico modo perche' i due istanti
        // vengano dallo stesso orologio.
        $trascorsi = VideoProgressModel::secondsSinceLastWrite($userId, $lessonId)
            ?? self::REPORT_EVERY_SECONDS;

        $nuovi = WatchIntervals::capToElapsed($nuovi, $trascorsi);

        try {
            VideoProgressModel::record($userId, $lessonId, $posizione, $durata, $nuovi);
        } catch (\Throwable $e) {
            error_log('[Fruizione] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['errore' => 'salvataggio non riuscito']);
            return;
        }

        echo json_encode(['salvato' => true]);
    }

    /**
     * La durata dichiarata dal player, o null se non l'ha ancora detta. Una
     * durata assurda si scarta: con cinquecento studenti basta un player
     * confuso per sporcare le percentuali di tutti. La lezione non ha piu'
     * una durata scritta a mano (10/12): era solo un ripiego, e nessuna
     * lezione la usava.
     */
    private static function durationFromPost(): ?int
    {
        $dichiarata = isset($_POST['durata']) ? (int) $_POST['durata'] : 0;

        // 24 ore: nessuna lezione dura tanto, e oltre quel numero siamo
        // davanti a un millisecondo scambiato per un secondo.
        if ($dichiarata > 0 && $dichiarata <= 86400) {
            return $dichiarata;
        }

        return null;
    }

    // ---------------------------------------------------------------
    // Rendiconto
    // ---------------------------------------------------------------

    /**
     * GET /lessons/{id}/fruizione — la pagina del rendiconto.
     */
    public function report(array $params): void
    {
        [$lesson, $module, $course, $righe] = $this->reportData((int) $params['id']);

        View::render('lessons/fruizione', [
            'pageTitle' => 'Fruizione — ' . $lesson['title'],
            'lesson' => $lesson,
            'module' => $module,
            'course' => $course,
            'righe' => $righe,
            'riepilogo' => self::riepilogo($righe),
            // «Modifica lezione» solo a chi la puo' modificare, cioe'
            // l'Amministratore (19/11): tutor, assistente e supervisore
            // leggono il rendiconto, e il collegamento dava loro 403.
            'puoModificare' => CourseRights::canEdit((int) $course['id']),
        ]);
    }

    /**
     * GET /lessons/{id}/fruizione/csv e .../xlsx — lo stesso rendiconto da
     * portare fuori. Il formato lo sceglie chi scarica, i dati sono gli
     * stessi: un rendiconto che cambia a seconda del formato non e' un
     * rendiconto.
     */
    public function download(array $params): void
    {
        [$lesson, , $course, $righe] = $this->reportData((int) $params['id']);

        $formato = (string) ($params['formato'] ?? 'csv');
        $nome = 'fruizione-lezione-' . (int) $lesson['id'] . '-' . date('Y-m-d');

        $intestazioni = [
            'Studente', 'Email', 'Corso', ...ColonneGruppo::INTESTAZIONI, 'Lezione',
            'Percentuale vista', 'Tempo guardato (secondi)', 'Durata video (secondi)',
            'Ultima posizione (secondi)', 'Prima visita', 'Ultima visita', 'Completata il',
        ];

        $xlsx = $formato === 'xlsx';

        if ($xlsx && !Xlsx::disponibile()) {
            Errore::pagina(500, 'Il formato XLSX richiede l\'estensione zip di PHP, che qui non c\'è. Scarica il CSV.');
            return;
        }

        /*
         * Tutti i tempi sono in secondi, quindi numeri interi: escono
         * uguali nei due formati. Erano minuti con un decimale, e li'
         * i due formati dovevano divergere, perche' Excel in italiano
         * legge «12.5» come una data. Con gli interi il problema non si
         * pone piu'.
         */
        $dati = [];
        // Le tre date sono date vere nell'XLSX, «2026-09-16 18:00» nel CSV (06/11).
        $tipi = [6 => 'numero', 7 => 'numero', 8 => 'numero', 9 => 'numero', 10 => 'data', 11 => 'data', 12 => 'data'];
        $gruppi = GroupModel::degliStudenti((int) $course['id']);

        foreach ($righe as $riga) {
            $dati[] = [
                $riga['full_name'],
                $riga['email'],
                $course['title'],
                ...ColonneGruppo::celle($gruppi[(int) $riga['user_id']] ?? []),
                $lesson['title'],
                $riga['percentage'] === null ? '' : $riga['percentage'],
                self::secondi($riga['watched_seconds']),
                $riga['duration_seconds'] === null ? '' : self::secondi($riga['duration_seconds']),
                $riga['position_seconds'] === null ? '' : self::secondi($riga['position_seconds']),
                $riga['first_seen_at'] ?? '',
                $riga['updated_at'] ?? '',
                $riga['completed_at'] ?? '',
            ];
        }

        if ($xlsx) {
            Xlsx::send($nome . '.xlsx', $intestazioni, $dati, $tipi, 'Fruizione');
            return;
        }

        Csv::send($nome . '.csv', $intestazioni, $dati, $tipi);
    }

    /**
     * Chi in sessione puo' aprire la fruizione delle lezioni di questo corso.
     * Una regola sola: la usano questa pagina e il report per corso, per
     * decidere se il titolo di una lezione e' un collegamento.
     *
     * - Ci vuole un modo di arrivarci: poter modificare il corso (da
     *   Modifica lezione) o uno dei due permessi dei report. Con
     *   `report.view_assigned` anche l'assistente (17/10, Alessandro): le
     *   righe sono gia' ristrette ai suoi studenti, qui sotto.
     * - E il corso deve essere di un gruppo del perimetro (StudentScope):
     *   `report.view` ce l'ha anche il tutor, e fino al 17/10 apriva la
     *   fruizione di qualunque lezione. L'admin vede tutto.
     */
    public static function apribile(int $courseId): bool
    {
        // «Admin» e non «puo' modificare il corso» (30/10). Dal 06/11 il
        // supervisore ha i report: passa da `report.view`, con il perimetro
        // di tutti (`StudentScope`).
        if (!Auth::hasRole('admin') && !Auth::can('report.view') && !Auth::can('report.view_assigned')) {
            return false;
        }

        $tutori = StudentScope::tutorIds();

        if ($tutori === null) {
            return true;
        }

        foreach ($tutori as $tutorId) {
            if (in_array($courseId, CourseRights::courseIdsFor($tutorId), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Carica lezione, modulo, corso e righe, dopo aver verificato che chi
     * chiede possa vedere quella lezione. Sta in un posto solo perche' la
     * pagina e i due scaricamenti devono dare esattamente gli stessi dati e
     * gli stessi controlli.
     *
     * @return array{0: array, 1: array, 2: array, 3: list<array<string, mixed>>}
     */
    private function reportData(int $lessonId): array
    {
        // Anche il supervisore, che dal 06/11 ha i report (`apribile`).
        Auth::requireRole('admin', 'supervisore', 'tutor', 'assistente');

        $lesson = LessonModel::find($lessonId);

        if ($lesson === null) {
            Errore::pagina(404, 'Lezione non trovata.');
            exit;
        }

        $module = ModuleModel::find((int) $lesson['module_id']);

        if ($module === null) {
            Errore::pagina(404, 'Lezione non trovata.');
            exit;
        }

        $course = CourseModel::find((int) $module['course_id']);

        if ($course === null) {
            Errore::pagina(404, 'Corso non trovato.');
            exit;
        }

        if (!self::apribile((int) $course['id'])) {
            Errore::pagina(403, 'Accesso negato: questa lezione non è in un corso dei gruppi che segui, '
                . 'o non hai i permessi per consultare i report.');
            exit;
        }

        $righe = VideoProgressModel::reportForLesson($lessonId, (int) $module['course_id']);

        // Gli studenti di questo corso che chi guarda segue (26/10).
        $studenti = StudentScope::studentiNelCorso((int) $module['course_id']);

        if ($studenti !== null) {
            $righe = array_values(array_filter(
                $righe,
                static fn (array $r): bool => in_array((int) $r['user_id'], $studenti, true)
            ));
        }

        return [$lesson, $module, $course, $righe];
    }

    /**
     * I due numeri in cima alla pagina. Sono medie sugli **iscritti**, non
     * su chi ha guardato: la media di chi ha guardato direbbe sempre bene,
     * ed e' esattamente il numero che non serve a un rendiconto.
     *
     * @param  list<array<string, mixed>> $righe
     * @return array{iscritti: int, avviati: int, media: int|null, completati: int}
     */
    public static function riepilogo(array $righe): array
    {
        $iscritti = count($righe);
        $avviati = 0;
        $completati = 0;
        $somma = 0;
        $conPercentuale = 0;

        foreach ($righe as $riga) {
            if (($riga['watched_seconds'] ?? 0) > 0) {
                $avviati++;
            }

            if (($riga['completed_at'] ?? null) !== null) {
                $completati++;
            }

            if ($riga['percentage'] !== null) {
                $somma += (int) $riga['percentage'];
                $conPercentuale++;
            }
        }

        return [
            'iscritti' => $iscritti,
            'avviati' => $avviati,
            'media' => $conPercentuale > 0 ? (int) round($somma / $conPercentuale) : null,
            'completati' => $completati,
        ];
    }

    /**
     * I tempi si mostrano in **secondi**, non in minuti: sono la misura in
     * cui il dato nasce, e i minuti con un decimale costringevano a
     * riconvertirli per confrontarli con la durata del video. Scelta di
     * Elena il 30/09, su video che durano in media 45 minuti.
     *
     * Restano un numero intero in ogni formato, quindi qui non serve
     * distinguere fra foglio di calcolo e CSV come per i decimali.
     */
    public static function secondi(int $secondi): int
    {
        return max(0, $secondi);
    }


}
