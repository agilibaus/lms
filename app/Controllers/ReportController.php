<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Auth\StudentScope;
use App\Core\ContestoStudente;
use App\Core\ColonneGruppo;
use App\Core\Csv;
use App\Core\FiltroGruppo;
use App\Core\GrigliaCorso;
use App\Core\LiveScope;
use App\Core\Ordinamento;
use App\Core\ReportSections;
use App\Core\StudentiFermi;
use App\Core\View;
use App\Core\Xlsx;
use App\Models\CourseModel;
use App\Models\ErroriQuestionariModel;
use App\Models\GrigliaCorsoModel;
use App\Models\GroupModel;
use App\Models\LiveSessionModel;
use App\Models\MaterialDownloadModel;
use App\Models\QuizAttemptModel;
use App\Models\ReportModel;
use App\Models\StudentiFermiModel;
use App\Models\UserModel;
use App\Models\VideoProgressModel;
use App\Core\Errore;

/**
 * Report di avanzamento: per corso, per studente, per gruppo — con export CSV.
 *
 * Permessi: admin/tutor hanno `report.view` (tutto); l'assistente ha
 * `report.view_assigned` e vede solo gli studenti dei gruppi del proprio tutor.
 */
class ReportController
{
    /**
     * L'indice: sceglie il taglio, non lo stampa.
     *
     * Prima stampava cinque tabelle intere, e con 605 studenti la pagina era
     * alta 22.000 px. Adesso sono cinque riquadri con il proprio numero
     * chiave: chi arriva vede in uno schermo quali tagli esistono e quanto
     * c'e' dentro ciascuno, poi apre quello che gli serve. I conteggi
     * costano quanto costava stampare le righe, perche' i dati si leggono
     * comunque tutti — ma non si disegnano.
     */
    public function index(array $params = []): void
    {
        $this->requireReportAccess();

        $sezioni = [];

        foreach (array_keys(ReportSections::tutte()) as $chiave) {
            $sezioni[$chiave] = count($this->righeDi($chiave));
        }

        View::render('reports/index', [
            'pageTitle' => 'Report',
            'sezioni' => ReportSections::tutte(),
            'conteggi' => $sezioni,
            'fermi' => count($this->fermiNelPerimetro(StudentiFermi::SOGLIA_INIZIALE)),
            'restricted' => $this->allowedStudentIds() !== null,
        ]);
    }

    /**
     * «Studenti fermi» (20/10): chi non avanza in un corso da 7, 14 o 30
     * giorni, o non l'ha mai iniziato. Il perimetro e' quello degli altri
     * report: l'admin tutti, il tutor gli studenti dei suoi gruppi,
     * l'assistente quelli dei suoi tutor. Le regole in `StudentiFermi`.
     */
    public function fermi(array $params = []): void
    {
        $this->requireReportAccess();

        $soglia = StudentiFermi::soglia($_GET['giorni'] ?? null);
        $ordine = Ordinamento::daRichiesta(self::FERMI_ORDINABILI);

        View::render('reports/fermi', [
            'pageTitle' => 'Studenti fermi',
            'soglia' => $soglia,
            'ordine' => $ordine,
            'righe' => $ordine->applica($this->fermiNelPerimetro($soglia)),
            'restricted' => $this->allowedStudentIds() !== null,
        ]);
    }

    /**
     * Le colonne di «Studenti fermi» che si ordinano: chiave dell'indirizzo
     * => [campo, tipo, spareggio]. «Iscritto da» e «Ultima visita» si
     * ordinano sui giorni che mostrano, «Ultima attivita'» sulla data vera,
     * lo stato nell'ordine mai → entra → esce (`StudentiFermi::ordineStato`).
     */
    private const FERMI_ORDINABILI = [
        'studente' => ['full_name', Ordinamento::TESTO, 'email'],
        'corso' => ['course_title', Ordinamento::TESTO, 'full_name'],
        'gruppo' => ['gruppo_nome', Ordinamento::TESTO, 'full_name'],
        'iscritto' => ['iscritto_giorni', Ordinamento::NUMERO, 'full_name'],
        'attivita' => ['ultima_at', Ordinamento::DATA, 'full_name'],
        'visita' => ['visita_giorni', Ordinamento::NUMERO, 'full_name'],
        'stato' => ['stato_ordine', Ordinamento::NUMERO, 'full_name'],
        'avanzamento' => ['progress_pct', Ordinamento::NUMERO, 'full_name'],
    ];

    /**
     * GET /reports/fermi/{formato} — la stessa tabella in XLSX o CSV (21/10,
     * Alessandro), con la soglia e l'ordine scelti nella pagina. Le date
     * sono intere, i giorni sono numeri: nel foglio si riordina e si filtra.
     */
    public function fermiDownload(array $params): void
    {
        $this->requireReportAccess();

        $soglia = StudentiFermi::soglia($_GET['giorni'] ?? null);
        $ordine = Ordinamento::daRichiesta(self::FERMI_ORDINABILI);
        $formato = self::formato($params);
        $xlsx = $formato === 'xlsx';
        $righe = [];

        foreach ($ordine->applica($this->fermiNelPerimetro($soglia)) as $r) {
            $righe[] = [
                $r['full_name'],
                $r['email'],
                $r['course_title'],
                ...ColonneGruppo::celle($r['gruppi_celle']),
                $r['enrolled_at'],
                $r['iscritto_giorni'],
                $r['ultima_at'] ?? '',
                $r['ultima_cosa'] ?? '',
                $r['giorni'],
                $r['last_visit_at'] ?? '',
                StudentiFermi::etichettaStato((string) $r['stato']),
                self::decimale((float) $r['progress_pct'], $xlsx),
            ];
        }

        $this->inviaReport(
            $formato,
            'studenti-fermi-' . $soglia . '-giorni-' . date('Y-m-d'),
            ['Studente', 'Email', 'Corso', ...ColonneGruppo::INTESTAZIONI, 'Iscritto il', 'Giorni dall\'iscrizione', 'Ultima attività il',
                'Ultima attività', 'Giorni da fermo', 'Ultima visita al corso', 'Stato', 'Progresso %'],
            $righe,
            [5 => 'data', 6 => 'numero', 7 => 'data', 9 => 'numero', 10 => 'data', 12 => 'numero'],
            'Studenti fermi'
        );
    }

    /**
     * Un elenco completo, con ricerca e paginazione.
     *
     * Una sola azione per tutti e cinque i tagli: cambiano i dati e le
     * colonne, non quello che la pagina fa. Cinque azioni identiche
     * sarebbero cinque posti in cui correggere lo stesso difetto.
     */
    public function lista(array $params): void
    {
        $this->requireReportAccess();

        $chiave = (string) ($params['sezione'] ?? '');

        if (!ReportSections::esiste($chiave)) {
            Errore::pagina(404, 'Report non trovato.');
            return;
        }

        $sezione = ReportSections::tutte()[$chiave];
        $cerca = trim((string) ($_GET['cerca'] ?? ''));
        // `cerca` e' campo => intestazione: a filtrare servono le chiavi,
        // le intestazioni sono per il suggerimento mostrato nel campo.
        $righe = ReportSections::filtra($this->righeDi($chiave), array_keys($sezione['cerca']), $cerca);

        // Si ordina **prima** di paginare: ordinando dopo si riordinerebbero
        // le cinquanta righe di questa pagina, e «il punteggio piu' alto»
        // sarebbe il piu' alto della pagina aperta, non del report.
        $ordine = Ordinamento::daRichiesta(ReportSections::ordinabili($chiave));
        $fetta = ReportSections::pagina($ordine->applica($righe), (int) ($_GET['pagina'] ?? 1));

        View::render('reports/lista', [
            'pageTitle' => $sezione['titolo'],
            'chiave' => $chiave,
            'sezione' => $sezione,
            'righe' => $fetta['righe'],
            'pagina' => $fetta['pagina'],
            'pagine' => $fetta['pagine'],
            'totale' => $fetta['totale'],
            'cerca' => $cerca,
            'ordine' => $ordine,
            'restricted' => $this->allowedStudentIds() !== null,
        ]);
    }

    /**
     * I dati di un taglio, gia' ristretti al perimetro di chi guarda.
     *
     * @return array<int, array<string, mixed>>
     */
    private function righeDi(string $chiave): array
    {
        switch ($chiave) {
            case 'courses':
                // I numeri contano solo gli studenti del perimetro (26/10,
                // conflitto 5), come le righe che si aprono dal corso.
                return $this->filterCourses(ReportModel::coursesOverview(StudentScope::sqlNelPerimetro('%u', 'c.id')));

            case 'groups':
                return $this->visibleGroups();

            case 'students':
                return ReportModel::studentsOverview(StudentScope::sqlNelPerimetro('u.id', '%c'), $this->allowedStudentIds());

            case 'live':
                // Lo staff con un perimetro vede gli incontri dei suoi gruppi
                // (`sessionVisible`): si chiedono solo quelli.
                return LiveSessionModel::overview(
                    StudentScope::sqlNelPerimetro('%u', 'm.course_id'),
                    $this->visibleCourseIds() === null ? null : array_map(static fn (array $g): int => (int) $g['id'], $this->visibleGroups())
                );

            case 'fruizione':
                return $this->filterCourses(VideoProgressModel::coursesWithVideo());
        }

        return [];
    }


    // ---------------------------------------------------------------
    // Report per incontro dal vivo
    // ---------------------------------------------------------------

    public function liveSession(array $params): void
    {
        $this->requireReportAccess();

        $session = LiveSessionModel::find((int) $params['id']);

        if ($session !== null && !$this->sessionVisible($session)) {
            Errore::pagina(403, 'Accesso negato: questo incontro non riguarda i corsi o i gruppi che segui.');
            exit;
        }

        if ($session === null) {
            Errore::pagina(404, 'Incontro non trovato.');
            return;
        }

        View::render('reports/live_session', [
            'pageTitle' => 'Report · ' . $session['title'],
            'session' => $session,
            'rows' => $this->liveSessionRows((int) $session['id']),
            'restricted' => $this->allowedStudentIds() !== null,
            // La frase che porta alla pagina dell'incontro solo a chi la
            // puo' aprire (19/11: il supervisore legge il report, non
            // l'incontro, e il collegamento gli dava 403).
            // Le presenze le corregge chi gestisce l'incontro, non chi lo apre e basta.
            'correggePresenze' => LiveScope::gestibile($session),
        ]);
    }

    public function liveSessionDownload(array $params): void
    {
        $this->requireReportAccess();

        $session = LiveSessionModel::find((int) $params['id']);

        if ($session !== null && !$this->sessionVisible($session)) {
            Errore::pagina(403, 'Accesso negato: questo incontro non riguarda i corsi o i gruppi che segui.');
            exit;
        }

        if ($session === null) {
            Errore::pagina(404, 'Incontro non trovato.');
            return;
        }

        $rows = [];
        // Di un incontro di gruppo, quel gruppo; di uno di tutto il corso, i
        // gruppi del corso in cui sta ciascuno (27/12).
        $delGruppo = ColonneGruppo::uno($session['group_name'], $session['group_code']);
        $gruppi = $session['group_id'] === null && $session['course_id'] !== null
            ? GroupModel::degliStudenti((int) $session['course_id'])
            : null;

        foreach ($this->liveSessionRows((int) $session['id']) as $row) {
            $rows[] = [
                $row['full_name'],
                $row['email'],
                ...($gruppi === null ? $delGruppo : ColonneGruppo::celle($gruppi[(int) $row['id']] ?? [])),
                $row['joined_at'] === null ? 'assente' : 'presente',
                $row['joined_at'] ?? '',
                self::delayLabel($row),
                self::sourceLabel($row['source']),
            ];
        }

        $this->inviaReport(
            self::formato($params),
            'report-incontro-' . Csv::slug((string) $session['title']),
            ['Partecipante', 'Email', ...ColonneGruppo::INTESTAZIONI, 'Presenza', 'Ingresso', 'Ritardo (minuti)', 'Origine'],
            $rows,
            [5 => 'data', 6 => 'numero'],
            'Incontro'
        );
    }

    // ---------------------------------------------------------------
    // Report per corso
    // ---------------------------------------------------------------

    public function course(array $params): void
    {
        $this->requireReportAccess();

        $course = CourseModel::find((int) $params['id']);

        if ($course) {
            $this->requireVisibleCourse((int) $course['id']);
        }

        if (!$course) {
            Errore::pagina(404, 'Corso non trovato.');
            return;
        }

        $filtro = $this->filtroGruppo((int) $course['id']);
        $rows = $this->courseRows((int) $course['id'], $filtro);

        View::render('reports/course', [
            'pageTitle' => 'Report · ' . $course['title'],
            'course' => $course,
            'filtro' => $filtro,
            'rows' => $rows,
            'totals' => ReportModel::courseTotals((int) $course['id']),
            'materiali' => self::materialiScaricati((int) $course['id'], $rows),
        ]);
    }

    /**
     * «Questionari del corso» (26/12): le domande piu' sbagliate. Mostra le
     * risposte, quindi la vede chi puo' aprire i tentativi, e solo con i
     * propri studenti.
     */
    public function questionari(array $params): void
    {
        $this->requireReportAccess();

        $course = CourseModel::find((int) $params['id']);

        if (!$course) {
            Errore::pagina(404, 'Corso non trovato.');
            return;
        }

        $this->requireVisibleCourse((int) $course['id']);

        if (!StudentScope::vedeITentativi()) {
            Errore::pagina(403, 'Non puoi consultare i tentativi dei questionari.');
            return;
        }

        $filtro = $this->filtroGruppo((int) $course['id']);

        View::render('reports/questionari', [
            'pageTitle' => 'Questionari · ' . $course['title'],
            'course' => $course,
            'filtro' => $filtro,
            'questionari' => ErroriQuestionariModel::delCorso((int) $course['id'], self::studentiScelti((int) $course['id'], $filtro)),
            'restricted' => $this->allowedStudentIds() !== null,
        ]);
    }

    public function courseDownload(array $params): void
    {
        $this->requireReportAccess();

        $course = CourseModel::find((int) $params['id']);

        if ($course) {
            $this->requireVisibleCourse((int) $course['id']);
        }

        if (!$course) {
            Errore::pagina(404, 'Corso non trovato.');
            return;
        }

        $formato = self::formato($params);
        $xlsx = $formato === 'xlsx';

        $totals = ReportModel::courseTotals((int) $course['id']);
        $rows = [];

        $filtro = $this->filtroGruppo((int) $course['id']);
        $iscritti = $this->courseRows((int) $course['id'], $filtro);
        $gruppi = GroupModel::degliStudenti((int) $course['id']);
        // Gli incontri solo se nel corso contano, come nella pagina (27/12).
        $conIncontri = $totals['incontri'];

        foreach ($iscritti as $row) {
            $rows[] = [
                $row['full_name'],
                $row['email'],
                ...ColonneGruppo::celle($gruppi[(int) $row['user_id']] ?? []),
                $row['enrolled_at'],
                self::decimale((float) $row['progress_pct'], $xlsx),
                $row['lessons_completed'] . '/' . $totals['lessons'],
                ...($conIncontri ? [$row['incontri_fatti'] . '/' . $row['incontri_totale']] : []),
                $row['quizzes_passed'] . '/' . $totals['quizzes'],
                $row['completed_at'] ?? '',
                ...($totals['attestato'] ? [$this->certificateLabel($row)] : []),
            ];
        }

        // Chi ha scaricato i materiali (17/11): in fondo, dopo una riga
        // bianca, come gli incontri nel file dello studente. Una riga per
        // scaricamento, con gruppo, codice e data sotto le colonne uguali.
        $materiali = self::materialiScaricati((int) $course['id'], $iscritti);

        if ($materiali !== []) {
            $rows[] = [];
            $rows[] = ['Studente', 'Materiale', ...ColonneGruppo::INTESTAZIONI, 'Scaricato il', 'Lezione'];

            foreach ($materiali as $materiale) {
                foreach ($materiale['scaricati'] as $s) {
                    $rows[] = [
                        $s['full_name'],
                        $materiale['file_name'],
                        ...ColonneGruppo::celle($gruppi[(int) $s['user_id']] ?? []),
                        $s['first_at'],
                        $materiale['lesson_title'],
                    ];
                }
            }
        }

        $this->inviaReport(
            $formato,
            'report-corso-' . Csv::slug((string) $course['title']) . self::nelNome($filtro),
            ['Studente', 'Email', ...ColonneGruppo::INTESTAZIONI, 'Iscritto il', 'Progresso %', 'Lezioni completate',
                ...($conIncontri ? ['Incontri'] : []), 'Questionari superati', 'Completato il', ...($totals['attestato'] ? ['Attestato'] : [])],
            $rows,
            [4 => 'data', 5 => 'numero', $conIncontri ? 9 : 8 => 'data'],
            'Corso'
        );
    }

    // ---------------------------------------------------------------
    // Griglia del corso
    // ---------------------------------------------------------------

    /** Le colonne della griglia che si ordinano: lo studente e l'avanzamento. */
    private const GRIGLIA_ORDINABILI = [
        'studente' => ['full_name', Ordinamento::TESTO, 'email'],
        'avanzamento' => ['progress_pct', Ordinamento::NUMERO, 'full_name'],
    ];

    /**
     * GET /reports/courses/{id}/griglia — una riga per studente, una colonna
     * per modulo o, con `?modulo=N`, per attivita' di quel modulo (21/10).
     * Le regole in `GrigliaCorso`, i dati in `GrigliaCorsoModel`.
     */
    public function griglia(array $params): void
    {
        $dati = $this->datiGriglia((int) $params['id']);

        if ($dati === null) {
            return;
        }

        View::render('reports/griglia', [
            'pageTitle' => 'Griglia · ' . $dati['course']['title'],
        ] + $dati + [
            'modulo' => GrigliaCorso::modulo($_GET['modulo'] ?? null, count($dati['moduli'])),
        ]);
    }

    /**
     * GET /reports/courses/{id}/griglia/{formato} — la griglia in XLSX o CSV,
     * sempre con tutte le attivita' in colonna: nel foglio si filtra meglio
     * che a schermo. Il gruppo scelto e l'ordine valgono anche qui.
     */
    public function grigliaDownload(array $params): void
    {
        $dati = $this->datiGriglia((int) $params['id']);

        if ($dati === null) {
            return;
        }

        $formato = self::formato($params);
        $xlsx = $formato === 'xlsx';
        $intestazioni = ['Studente', 'Email', ...ColonneGruppo::INTESTAZIONI];
        $tipi = [];

        foreach ($dati['moduli'] as $n => $m) {
            foreach ($m['voci'] as $v) {
                $titolo = GrigliaCorso::intestazione($n + 1, $v['tipo'], $v['titolo']);

                if ($v['tipo'] === GrigliaCorso::QUESTIONARIO) {
                    $tipi[count($intestazioni)] = 'numero';
                    $intestazioni[] = $titolo . ' · punteggio migliore %';
                    $intestazioni[] = $titolo . ' · superato';
                } else {
                    if ($v['tipo'] === GrigliaCorso::LEZIONE) {
                        $tipi[count($intestazioni)] = 'data';
                    }
                    $intestazioni[] = $titolo;
                }
            }
        }

        $tipi[count($intestazioni)] = 'numero';
        $intestazioni[] = 'Progresso %';
        $tipi[count($intestazioni)] = 'data';
        $intestazioni[] = 'Completato il';
        $intestazioni[] = 'Attestato';

        $righe = [];

        foreach ($dati['studenti'] as $s) {
            $riga = [$s['full_name'], $s['email'], ...ColonneGruppo::celle($s['gruppi_celle'])];

            foreach ($dati['moduli'] as $m) {
                foreach ($m['voci'] as $v) {
                    $c = $s['caselle'][$v['chiave']];

                    // Le lezioni con la data in cui sono state completate;
                    // gli incontri con una parola; il questionario con il
                    // punteggio migliore e se e' superato.
                    if ($v['tipo'] === GrigliaCorso::QUESTIONARIO) {
                        $riga[] = isset($c['punteggio']) ? self::decimale((float) $c['punteggio'], $xlsx) : '';
                        $riga[] = match ($c['stato']) {
                            GrigliaCorso::FATTO => 'sì',
                            GrigliaCorso::TENTATO => 'no',
                            default => '',
                        };
                    } elseif ($v['tipo'] === GrigliaCorso::LEZIONE) {
                        $riga[] = $c['quando'] ?? '';
                    } else {
                        $riga[] = match ($c['stato']) {
                            GrigliaCorso::FATTO => 'presente',
                            GrigliaCorso::ASSENTE => 'assente',
                            GrigliaCorso::FUTURO => 'non ancora svolto',
                            default => 'non previsto',
                        };
                    }
                }
            }

            $riga[] = self::decimale($s['progress_pct'], $xlsx);
            $riga[] = $s['completed_at'] ?? '';
            $riga[] = $s['certificato'] ? 'sì' : '';
            $righe[] = $riga;
        }

        $this->inviaReport(
            $formato,
            'griglia-' . Csv::slug((string) $dati['course']['title']) . self::nelNome($dati['filtro']) . '-' . date('Y-m-d'),
            $intestazioni,
            $righe,
            $tipi,
            'Griglia'
        );
    }

    /**
     * Quello che serve alla griglia, a schermo e nel file: il corso, i
     * moduli con le attivita', il menu «Gruppo», gli studenti del perimetro
     * (della scelta fatta) nell'ordine scelto. Null se il corso non
     * c'e' (la risposta e' gia' partita).
     *
     * @return array<string, mixed>|null
     */
    private function datiGriglia(int $courseId): ?array
    {
        $this->requireReportAccess();

        $course = CourseModel::find($courseId);

        if (!$course) {
            Errore::pagina(404, 'Corso non trovato.');

            return null;
        }

        $this->requireVisibleCourse((int) $course['id']);

        $filtro = $this->filtroGruppo((int) $course['id']);
        $moduli = GrigliaCorsoModel::moduli((int) $course['id']);
        $ordine = Ordinamento::daRichiesta(self::GRIGLIA_ORDINABILI);

        return [
            'course' => $course,
            'moduli' => $moduli,
            'filtro' => $filtro,
            'ordine' => $ordine,
            'studenti' => $ordine->applica(GrigliaCorsoModel::studenti((int) $course['id'], $moduli, self::studentiScelti((int) $course['id'], $filtro))),
            'restricted' => $this->allowedStudentIds() !== null,
        ];
    }

    // ---------------------------------------------------------------
    // Fruizione dei video
    // ---------------------------------------------------------------

    /**
     * GET /reports/fruizione/{id} — quanto ha guardato ciascuno studente di
     * ogni lezione con video del corso.
     *
     * E' il taglio che serve a rendicontare: una persona per riga, tutte le
     * lezioni in fila. La pagina della singola lezione
     * (`/lessons/{id}/fruizione`) guarda invece una lezione alla volta —
     * stessi dati, due letture.
     */
    public function videoCourse(array $params): void
    {
        [$course, $lezioni, $righe, $filtro] = $this->videoCourseData((int) $params['id']);

        View::render('reports/fruizione', [
            'pageTitle' => 'Fruizione video · ' . $course['title'],
            'course' => $course,
            'filtro' => $filtro,
            'lezioni' => $lezioni,
            'righe' => $righe,
            // Il titolo della lezione porta al suo dettaglio solo se chi
            // guarda lo puo' aprire: la regola e' quella della pagina stessa
            // (17/10), invece di una copia che poteva dire un'altra cosa.
            'dettaglioApribile' => VideoProgressController::apribile((int) $course['id']),
        ]);
    }

    /**
     * GET /reports/fruizione/{id}/csv e .../xlsx.
     */
    public function videoCourseDownload(array $params): void
    {
        [$course, $lezioni, $righe, $filtro] = $this->videoCourseData((int) $params['id']);

        $intestazioni = ['Studente', 'Email', 'Corso', ...ColonneGruppo::INTESTAZIONI];
        $gruppi = GroupModel::degliStudenti((int) $course['id']);
        $tipi = [];

        foreach ($lezioni as $lezione) {
            $intestazioni[] = $lezione['title'] . ' (%)';
            $tipi[count($intestazioni) - 1] = 'numero';
        }

        $intestazioni[] = 'Media sulle lezioni con video (%)';
        $tipi[count($intestazioni) - 1] = 'numero';
        $intestazioni[] = 'Tempo guardato in totale (secondi)';
        $tipi[count($intestazioni) - 1] = 'numero';
        $intestazioni[] = 'Lezioni avviate';
        $tipi[count($intestazioni) - 1] = 'numero';

        $dati = [];

        foreach ($righe as $riga) {
            $cella = [$riga['full_name'], $riga['email'], $course['title'], ...ColonneGruppo::celle($gruppi[(int) $riga['user_id']] ?? [])];

            foreach ($lezioni as $lezione) {
                $valore = $riga['per_lezione'][$lezione['id']]['percentuale'] ?? null;
                $cella[] = $valore === null ? '' : $valore;
            }

            $cella[] = $riga['percentuale_media'] === null ? '' : $riga['percentuale_media'];
            // Secondi, quindi un intero: esce uguale nei due formati.
            $cella[] = VideoProgressController::secondi((int) $riga['secondi_totali']);
            $cella[] = (int) $riga['lezioni_avviate'];

            $dati[] = $cella;
        }

        $this->inviaReport(
            self::formato($params),
            'fruizione-video-' . Csv::slug((string) $course['title']) . self::nelNome($filtro) . '-' . date('Y-m-d'),
            $intestazioni,
            $dati,
            $tipi,
            'Fruizione'
        );
    }

    /**
     * Corso, lezioni con video e matrice, con i controlli di sempre: accesso
     * ai report, corso dentro il perimetro, righe ristrette agli studenti
     * che chi guarda puo' vedere, e alla scelta del menu «Gruppo».
     *
     * @return array{0: array, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>, 3: FiltroGruppo}
     */
    private function videoCourseData(int $courseId): array
    {
        $this->requireReportAccess();

        $course = CourseModel::find($courseId);

        if ($course === null) {
            Errore::pagina(404, 'Corso non trovato.');
            exit;
        }

        $this->requireVisibleCourse($courseId);

        $lezioni = VideoProgressModel::videoLessonsForCourse($courseId);
        $righe = VideoProgressModel::courseMatrix($courseId, $lezioni);

        $filtro = $this->filtroGruppo($courseId);
        $allowed = self::studentiScelti($courseId, $filtro);

        if ($allowed !== null) {
            $righe = array_values(array_filter(
                $righe,
                static fn (array $r): bool => in_array((int) $r['user_id'], $allowed, true)
            ));
        }

        return [$course, $lezioni, $righe, $filtro];
    }

    // ---------------------------------------------------------------
    // Report per studente
    // ---------------------------------------------------------------

    public function student(array $params): void
    {
        $this->requireReportAccess();

        $student = $this->findVisibleStudent((int) $params['id']);

        if ($student === null) {
            return;
        }

        $courses = $this->corsiVisibili((int) $student['id'], ReportModel::studentDetail((int) $student['id']));
        $incontri = $this->incontriVisibili((int) $student['id']);
        $contesto = $this->contestoStudente((int) $student['id'], $courses);

        if ($contesto !== null) {
            [$courses, $incontri] = self::nelContesto($contesto, $courses, $incontri);
        }

        $quizzesByCourse = [];
        $materialiByCourse = [];

        foreach ($courses as $course) {
            $quizzesByCourse[$course['course_id']] = QuizAttemptModel::summaryForUserAndCourse(
                (int) $student['id'],
                (int) $course['course_id']
            );
            $materialiByCourse[$course['course_id']] = MaterialDownloadModel::delloStudenteNelCorso(
                (int) $student['id'],
                (int) $course['course_id']
            );
        }

        View::render('reports/student', [
            'pageTitle' => 'Report · ' . $student['full_name'],
            'student' => $student,
            'contesto' => $contesto,
            'courses' => $courses,
            'quizzesByCourse' => $quizzesByCourse,
            'materialiByCourse' => $materialiByCourse,
            'liveAttendance' => self::presenze($incontri),
            'liveSessions' => $incontri,
        ]);
    }

    public function studentDownload(array $params): void
    {
        $this->requireReportAccess();

        $student = $this->findVisibleStudent((int) $params['id']);

        if ($student === null) {
            return;
        }

        $formato = self::formato($params);
        $xlsx = $formato === 'xlsx';

        // Il file segue la pagina da cui si scarica: solo il corso o il
        // gruppo da cui si e' arrivati, se se ne e' arrivati da uno (17/11).
        $corsi = $this->corsiVisibili((int) $student['id'], ReportModel::studentDetail((int) $student['id']));
        $sessions = $this->incontriVisibili((int) $student['id']);
        $contesto = $this->contestoStudente((int) $student['id'], $corsi);

        if ($contesto !== null) {
            [$corsi, $sessions] = self::nelContesto($contesto, $corsi, $sessions);
        }

        $rows = [];

        foreach ($corsi as $row) {
            $rows[] = [
                $row['course_title'],
                $row['enrolled_at'],
                self::decimale((float) $row['progress_pct'], $xlsx),
                $row['lessons_completed'] . '/' . $row['lessons_total'],
                // Vuota nei corsi in cui non contano (27/12).
                $row['incontri_totale'] === null ? '' : $row['incontri_fatti'] . '/' . $row['incontri_totale'],
                $row['quizzes_passed'] . '/' . $row['quizzes_total'],
                $row['completed_at'] ?? '',
                $this->certificateLabel($row),
            ];
        }

        // Gli incontri dal vivo hanno colonne diverse dai corsi: invece di
        // allargare la tabella con campi che per i corsi resterebbero vuoti,
        // si aggiungono in fondo, dopo una riga bianca e una loro intestazione.
        // Un foglio di calcolo li legge come un secondo blocco.

        if ($sessions !== []) {
            $rows[] = [];
            // «Corso» e «Gruppo» in due colonne (24/11), come nella pagina.
            $rows[] = ['Incontro dal vivo', 'Quando', 'Corso', ...ColonneGruppo::INTESTAZIONI, 'Presenza', 'Ingresso', 'Ritardo (minuti)'];

            foreach ($sessions as $session) {
                $rows[] = [
                    $session['title'],
                    $session['starts_at'],
                    $session['course_title'] ?? '',
                    ...ColonneGruppo::uno($session['group_name'], $session['group_code']),
                    $session['joined_at'] === null ? 'assente' : 'presente',
                    $session['joined_at'] ?? '',
                    self::delayLabel($session),
                ];
            }
        }

        // I materiali scaricati (17/11), terzo blocco: uno per riga, con la
        // data nella colonna delle date; vuota se non ancora scaricato.
        $materiali = [];

        foreach ($corsi as $corso) {
            foreach (MaterialDownloadModel::delloStudenteNelCorso((int) $student['id'], (int) $corso['course_id']) as $m) {
                $materiali[] = [$m['file_name'], $m['first_at'] ?? '', $corso['course_title'], $m['lesson_title']];
            }
        }

        if ($materiali !== []) {
            $rows[] = [];
            $rows[] = ['Materiale', 'Scaricato il', 'Corso', 'Lezione'];
            array_push($rows, ...$materiali);
        }

        /*
         * Niente colonna dichiarata come numero qui: sotto le righe dei
         * corsi ce ne sono altre con un significato diverso — gli incontri
         * dal vivo — e nella terza colonna hanno un testo. Dire al foglio
         * di calcolo che quella colonna e' numerica la farebbe litigare con
         * meta' del proprio contenuto.
         */
        $this->inviaReport(
            $formato,
            'report-studente-' . Csv::slug((string) $student['full_name']),
            ['Corso', 'Iscritto il', 'Progresso %', 'Lezioni completate', 'Incontri', 'Questionari superati', 'Completato il', 'Attestato'],
            $rows,
            // Due tabelle una sotto l'altra (corsi, poi incontri): la colonna
            // 1 ha date in tutte e due, la 6 il completamento dei corsi e
            // l'ingresso degli incontri (06/11).
            [1 => 'data', 6 => 'data'],
            'Studente'
        );
    }

    // ---------------------------------------------------------------
    // Report per gruppo
    // ---------------------------------------------------------------

    public function group(array $params): void
    {
        $this->requireReportAccess();

        $group = $this->findVisibleGroup((int) $params['id']);

        if ($group === null) {
            return;
        }

        View::render('reports/group', [
            'pageTitle' => 'Report · ' . $group['nome_staff'],
            'group' => $group,
            'courses' => GroupModel::courses((int) $group['id']),
            'members' => GroupModel::members((int) $group['id']),
            'rows' => ReportModel::groupDetail((int) $group['id']),
        ]);
    }

    public function groupDownload(array $params): void
    {
        $this->requireReportAccess();

        $group = $this->findVisibleGroup((int) $params['id']);

        if ($group === null) {
            return;
        }

        $formato = self::formato($params);
        $xlsx = $formato === 'xlsx';

        $rows = [];

        foreach (ReportModel::groupDetail((int) $group['id']) as $row) {
            $rows[] = [
                $row['full_name'],
                $row['email'],
                $row['course_title'],
                ...ColonneGruppo::uno($group['name'], $group['code']),
                $row['progress_pct'] === null
                    ? 'non iscritto'
                    : self::decimale((float) $row['progress_pct'], $xlsx),
                $row['quizzes_passed'] . '/' . $row['quizzes_total'],
                $row['completed_at'] ?? '',
                $this->certificateLabel($row),
            ];
        }

        // Colonna del progresso non dichiarata numerica: dove lo studente
        // non e' iscritto al corso c'e' scritto «non iscritto», ed e'
        // un'informazione, non uno zero.
        $this->inviaReport(
            $formato,
            'report-gruppo-' . Csv::slug((string) $group['nome_staff']),
            ['Studente', 'Email', 'Corso', ...ColonneGruppo::INTESTAZIONI, 'Progresso %', 'Questionari superati', 'Completato il', 'Attestato'],
            $rows,
            [7 => 'data'],
            'Gruppo'
        );
    }

    // ---------------------------------------------------------------
    // Helper privati
    // ---------------------------------------------------------------

    /**
     * Manda un report nel formato chiesto. Tutti i report passano di qui,
     * cosi' CSV e XLSX escono per forza dagli stessi dati: se un giorno si
     * aggiunge una colonna, non c'e' un secondo posto da ricordarsi.
     *
     * `$tipi` dice quali colonne sono numeri e quali date. Nell'XLSX i numeri
     * si sommano e le date sono date vere, mostrate come «16/09/2026 18:00»;
     * nel CSV le date escono come «2026-09-16 18:00» (06/11). Le date si
     * passano sempre come vengono dal database.
     *
     * @param list<string>                                  $intestazioni
     * @param array<int, array<int, string|int|float|null>> $righe
     * @param array<int, string>                            $tipi
     */
    private function inviaReport(
        string $formato,
        string $nomeSenzaEstensione,
        array $intestazioni,
        array $righe,
        array $tipi = [],
        string $foglio = 'Report'
    ): void {
        if ($formato === 'xlsx') {
            if (!Xlsx::disponibile()) {
                Errore::pagina(500, 'Il formato XLSX richiede l\'estensione zip di PHP, che qui non c\'è. Scarica il CSV.');
                exit;
            }

            Xlsx::send($nomeSenzaEstensione . '.xlsx', $intestazioni, $righe, $tipi, $foglio);
            return;
        }

        Csv::send($nomeSenzaEstensione . '.csv', $intestazioni, $righe, $tipi);
    }

    /**
     * Il formato chiesto nell'indirizzo, con il CSV come ripiego: un
     * segmento inventato non deve produrre un file a sorpresa.
     *
     * @param array<string, mixed> $params
     */
    private static function formato(array $params): string
    {
        return ($params['formato'] ?? 'csv') === 'xlsx' ? 'xlsx' : 'csv';
    }

    /**
     * Un numero per il foglio di calcolo, la sua scrittura italiana per il
     * CSV: Excel in italiano legge «12.5» come una data e «12,5» come un
     * numero. Gli interi non hanno questo problema e passano com'e'.
     */
    private static function decimale(float $valore, bool $xlsx): string|float
    {
        return $xlsx ? round($valore, 2) : number_format($valore, 2, ',', '');
    }

    private function requireReportAccess(): void
    {
        Auth::requireLogin();

        if (!Auth::can('report.view') && !Auth::can('report.view_assigned')) {
            Errore::pagina(403, 'Accesso negato: non hai i permessi per consultare i report.');
            exit;
        }
    }

    /**
     * I tutor di cui l'utente vede il lavoro: la regola sta in StudentScope
     * (17/10), la stessa della pagina del tentativo di un quiz.
     *
     * @return int[]|null
     */
    private function scopeTutorIds(): ?array
    {
        return StudentScope::tutorIds();
    }

    /**
     * Gli studenti del perimetro (null = tutti): anche questa da StudentScope.
     *
     * @return int[]|null
     */
    private function allowedStudentIds(): ?array
    {
        return StudentScope::studentIds();
    }

    /**
     * Gli Studenti fermi del perimetro: solo le coppie studente-corso che
     * chi guarda segue (26/10).
     *
     * @return list<array<string, mixed>>
     */
    private function fermiNelPerimetro(int $soglia): array
    {
        $righe = StudentiFermiModel::elenco($soglia, $this->allowedStudentIds());
        $coppie = StudentScope::coppie();

        if ($coppie === null) {
            return $righe;
        }

        return array_values(array_filter(
            $righe,
            static fn (array $r): bool => in_array((int) $r['course_id'], $coppie[(int) $r['user_id']] ?? [], true)
        ));
    }

    /**
     * Dei corsi di uno studente, quelli che chi guarda segue (26/10,
     * conflitto 4): i corsi che lo studente fa in un gruppo dei tutor del
     * perimetro.
     *
     * @param list<array<string, mixed>> $corsi
     * @return list<array<string, mixed>>
     */
    private function corsiVisibili(int $studentId, array $corsi): array
    {
        $visibili = StudentScope::corsiDi($studentId);

        if ($visibili === null) {
            return $corsi;
        }

        return array_values(array_filter(
            $corsi,
            static fn (array $c): bool => in_array((int) $c['course_id'], $visibili, true)
        ));
    }

    /**
     * Gli incontri di uno studente che chi guarda segue: quelli dei gruppi
     * del perimetro (26/10).
     *
     * @return array<int, array<string, mixed>>
     */
    private function incontriVisibili(int $studentId): array
    {
        $incontri = LiveSessionModel::forUserWithAttendance($studentId);
        $gruppi = StudentScope::gruppiIds();

        if ($gruppi === null) {
            return $incontri;
        }

        return array_values(array_filter(
            $incontri,
            static fn (array $s): bool => !empty($s['group_id']) && in_array((int) $s['group_id'], $gruppi, true)
        ));
    }

    /**
     * Il corso o il gruppo da cui si e' aperto il report dello studente
     * (17/11, vedi `ContestoStudente`), se regge: il corso deve essere uno
     * di quelli dello studente che chi guarda vede; il gruppo uno di quelli
     * che chi guarda segue, con lo studente fra i membri. Altrimenti null, e
     * la pagina e' la scheda completa di sempre.
     *
     * @param list<array<string, mixed>> $corsi i corsi visibili dello studente
     * @return array<string, mixed>|null il contesto, con `indietro` (dove
     *         porta il collegamento in alto), `etichetta` (che cosa dice) e
     *         `corsi` (gli id dei corsi da mostrare)
     */
    private function contestoStudente(int $studentId, array $corsi): ?array
    {
        $contesto = ContestoStudente::daRichiesta($_GET);

        if ($contesto === null) {
            return null;
        }

        if ($contesto['tipo'] === 'corso') {
            $titolo = null;

            foreach ($corsi as $c) {
                if ((int) $c['course_id'] === $contesto['id']) {
                    $titolo = (string) $c['course_title'];
                }
            }

            if ($titolo === null) {
                return null;
            }

            $etichetta = match ($contesto['da']) {
                'griglia' => 'Griglia del corso',
                'fermi' => 'Studenti fermi',
                default => $titolo,
            };

            return $contesto + [
                'indietro' => ContestoStudente::indietro($contesto),
                'etichetta' => $etichetta,
                'corsi' => [$contesto['id']],
            ];
        }

        $gruppo = GroupModel::find($contesto['id']);
        $visibili = array_map(static fn (array $g): int => (int) $g['id'], $this->visibleGroups());

        if ($gruppo === null
            || !in_array($contesto['id'], $visibili, true)
            || !in_array($studentId, GroupModel::memberIds($contesto['id']), true)) {
            return null;
        }

        return $contesto + [
            'indietro' => ContestoStudente::indietro($contesto),
            'etichetta' => (string) $gruppo['nome_staff'],
            'corsi' => GroupModel::courseIds($contesto['id']),
        ];
    }

    /**
     * Corsi e incontri ristretti al contesto.
     *
     * Con un corso: gli incontri del corso, e quelli dei gruppi a cui il
     * corso e' assegnato che non sono legati a nessun corso. Con un gruppo:
     * gli incontri del gruppo, e quelli dei suoi corsi non legati a nessun
     * gruppo. Un incontro di un corso per un altro gruppo, dal gruppo, non
     * c'entra.
     *
     * @param array<string, mixed> $contesto
     * @param list<array<string, mixed>> $corsi
     * @param list<array<string, mixed>> $incontri
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private static function nelContesto(array $contesto, array $corsi, array $incontri): array
    {
        $idCorsi = $contesto['corsi'];
        $corsi = array_values(array_filter(
            $corsi,
            static fn (array $c): bool => in_array((int) $c['course_id'], $idCorsi, true)
        ));

        if ($contesto['tipo'] === 'corso') {
            return [$corsi, LiveSessionModel::delCorso($incontri, (int) $contesto['id'])];
        }

        $tiene = static fn (array $s): bool => $s['group_id'] !== null
            ? (int) $s['group_id'] === $contesto['id']
            : ($s['course_id'] !== null && in_array((int) $s['course_id'], $idCorsi, true));

        return [$corsi, array_values(array_filter($incontri, $tiene))];
    }

    /**
     * I materiali del corso, ciascuno con gli studenti che l'hanno scaricato
     * (17/11): solo gli iscritti che chi guarda vede, cosi' «4 su 7» conta
     * sugli stessi studenti della tabella degli iscritti.
     *
     * @param list<array<string, mixed>> $iscritti le righe di `courseRows`
     * @return array<int, array{id: int, file_name: string, lesson_title: string, scaricati: list<array<string, mixed>>, su: int}>
     */
    private static function materialiScaricati(int $courseId, array $iscritti): array
    {
        $materiali = MaterialDownloadModel::materialiDelCorso($courseId);

        if ($materiali === []) {
            return [];
        }

        $visibili = array_flip(array_map(static fn (array $r): int => (int) $r['user_id'], $iscritti));
        $perMateriale = [];

        foreach (MaterialDownloadModel::scaricamentiDelCorso($courseId) as $s) {
            if (isset($visibili[(int) $s['user_id']])) {
                $perMateriale[(int) $s['material_id']][] = $s;
            }
        }

        return array_map(static fn (array $m): array => $m + [
            'scaricati' => $perMateriale[(int) $m['id']] ?? [],
            'su' => count($visibili),
        ], $materiali);
    }

    /**
     * Presenze sugli incontri dati: quanti seguiti, su quanti attesi.
     *
     * @param list<array<string, mixed>> $incontri
     * @return array{attended: int, total: int}
     */
    private static function presenze(array $incontri): array
    {
        return [
            'attended' => count(array_filter($incontri, static fn (array $s): bool => $s['joined_at'] !== null)),
            'total' => count($incontri),
        ];
    }

    /** I gruppi del perimetro, calcolati una volta per richiesta. */
    private ?array $gruppiVisibili = null;

    /** I corsi del perimetro (false = non ancora calcolati, null = tutti). */
    private array|null|false $corsiVisibili = false;

    private function visibleGroups(): array
    {
        if ($this->gruppiVisibili !== null) {
            return $this->gruppiVisibili;
        }

        $tutors = $this->scopeTutorIds();

        return $this->gruppiVisibili = $tutors === null ? GroupModel::all() : GroupModel::forTutors($tutors);
    }

    /**
     * Corsi del perimetro: quelli assegnati ai gruppi dei tutor del perimetro.
     * null = tutti.
     *
     * @return int[]|null
     */
    private function visibleCourseIds(): ?array
    {
        if ($this->corsiVisibili !== false) {
            return $this->corsiVisibili;
        }

        if ($this->scopeTutorIds() === null) {
            return $this->corsiVisibili = null;
        }

        return $this->corsiVisibili = GroupModel::courseIdsForGroups(
            array_map(static fn (array $g): int => (int) $g['id'], $this->visibleGroups())
        );
    }

    /**
     * Ferma chi apre a mano il report di un corso fuori dal suo perimetro.
     */
    private function requireVisibleCourse(int $courseId): void
    {
        $visible = $this->visibleCourseIds();

        if ($visible !== null && !in_array($courseId, $visible, true)) {
            Errore::pagina(403, 'Accesso negato: questo corso non è assegnato ai gruppi che segui.');
            exit;
        }
    }

    /**
     * Una sessione e' visibile se riguarda un corso del perimetro, attraverso
     * il suo modulo, oppure uno dei gruppi del perimetro.
     */
    private function sessionVisible(array $session): bool
    {
        $courses = $this->visibleCourseIds();

        if ($courses === null) {
            return true;
        }

        // Gli incontri dei gruppi del perimetro, e solo quelli (26/10,
        // conflitto 2): non quelli del gruppo di un'altra classe dello
        // stesso corso, e nemmeno quelli di tutto il corso, che sono
        // dell'admin. Le stesse di «Sessioni live» (`LiveScope`).
        $groups = array_map(static fn (array $g): int => (int) $g['id'], $this->visibleGroups());

        return !empty($session['group_id']) && in_array((int) $session['group_id'], $groups, true);
    }

    private function filterCourses(array $courses): array
    {
        $visible = $this->visibleCourseIds();

        if ($visible === null) {
            return $courses;
        }

        return array_values(array_filter(
            $courses,
            static fn (array $c): bool => in_array((int) $c['id'], $visible, true)
        ));
    }

    /**
     * Il menu «Gruppo» dei report di un corso (26/12): i gruppi del corso che
     * chi guarda segue, e «Senza gruppo» per chi vede tutti gli iscritti, se
     * ce n'e'.
     */
    private function filtroGruppo(int $courseId): FiltroGruppo
    {
        $gruppi = GroupModel::delCorso($courseId);
        $tutti = $this->scopeTutorIds() === null;

        if (!$tutti) {
            $suoi = array_map(static fn (array $g): int => (int) $g['id'], $this->visibleGroups());
            $gruppi = array_values(array_filter($gruppi, static fn (array $g): bool => in_array((int) $g['id'], $suoi, true)));
        }

        return new FiltroGruppo($gruppi, $tutti && GroupModel::iscrittiSenzaGruppo($courseId) !== [], $_GET);
    }

    /**
     * Gli studenti del corso che chi guarda segue e che stanno nella scelta
     * del menu «Gruppo»; null = tutti.
     *
     * @return int[]|null
     */
    private static function studentiScelti(int $courseId, FiltroGruppo $filtro): ?array
    {
        $perimetro = StudentScope::studentiNelCorso($courseId);
        $scelti = GroupModel::studentiDelFiltro($filtro, $courseId);

        if ($perimetro === null || $scelti === null) {
            return $perimetro ?? $scelti;
        }

        return array_values(array_intersect($perimetro, $scelti));
    }

    /** La scelta nel nome del file scaricato: «report-corso-genitori-giallo-2027». */
    private static function nelNome(FiltroGruppo $filtro): string
    {
        $etichetta = $filtro->etichetta();

        return $etichetta === null ? '' : '-' . Csv::slug($etichetta);
    }

    private function courseRows(int $courseId, FiltroGruppo $filtro): array
    {
        $rows = ReportModel::courseDetail($courseId);
        $allowed = self::studentiScelti($courseId, $filtro);

        if ($allowed === null) {
            return $rows;
        }

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => in_array((int) $row['user_id'], $allowed, true)
        ));
    }

    /**
     * Restituisce lo studente se visibile all'utente corrente, altrimenti
     * emette 404/403 e restituisce null.
     */
    private function findVisibleStudent(int $userId): ?array
    {
        $student = UserModel::find($userId);

        if ($student === null) {
            Errore::pagina(404, 'Utente non trovato.');
            return null;
        }

        $allowed = $this->allowedStudentIds();

        if ($allowed !== null && !in_array($userId, $allowed, true)) {
            Errore::pagina(403, 'Questo studente non rientra nei gruppi che segui.');
            return null;
        }

        return $student;
    }

    private function findVisibleGroup(int $groupId): ?array
    {
        $group = GroupModel::find($groupId);

        if ($group === null) {
            Errore::pagina(404, 'Gruppo non trovato.');
            return null;
        }

        $visibleIds = array_map(static fn (array $g): int => (int) $g['id'], $this->visibleGroups());

        if (!in_array($groupId, $visibleIds, true)) {
            Errore::pagina(403, 'Questo gruppo non rientra in quelli che segui.');
            return null;
        }

        return $group;
    }

    /**
     * Partecipanti di un incontro, ristretti al perimetro di chi guarda:
     * l'assistente vede solo gli studenti dei gruppi del proprio tutor, come
     * gia' avviene per le righe del report di corso.
     */
    private function liveSessionRows(int $sessionId): array
    {
        $rows = LiveSessionModel::participantsWithAttendance($sessionId);
        // Di un incontro di tutto il corso, gli studenti di quel corso nel
        // perimetro (26/10); di un incontro di gruppo, i membri del gruppo,
        // che sono tutti nel perimetro se il gruppo lo e'.
        $sessione = LiveSessionModel::find($sessionId);
        $allowed = !empty($sessione['group_id']) || empty($sessione['course_id'])
            ? $this->allowedStudentIds()
            : StudentScope::studentiNelCorso((int) $sessione['course_id']);

        if ($allowed === null) {
            return $rows;
        }

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => in_array((int) $row['id'], $allowed, true)
        ));
    }

    /**
     * Ritardo in minuti rispetto all'inizio: solo se positivo, perche' entrare
     * cinque minuti prima non e' un ritardo di meno cinque.
     *
     * @param array<string, mixed> $row
     */
    public static function delayLabel(array $row): string
    {
        if ($row['joined_at'] === null || $row['delay_minutes'] === null) {
            return '';
        }

        $minutes = (int) $row['delay_minutes'];

        return $minutes > 0 ? (string) $minutes : '0';
    }

    public static function dateTimeLabel(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $moment = strtotime($value);

        return $moment === false ? '' : date('d/m/Y H:i', $moment);
    }

    public static function sourceLabel(?string $source): string
    {
        return match ($source) {
            'platform' => 'piattaforma',
            'manual' => 'segnata dal tutor',
            default => '',
        };
    }

    private function certificateLabel(array $row): string
    {
        if (empty($row['certificate_code'])) {
            return 'no';
        }

        return ($row['certificate_revoked_at'] ?? null) !== null
            ? 'revocato (' . $row['certificate_code'] . ')'
            : $row['certificate_code'];
    }
}
