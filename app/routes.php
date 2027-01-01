<?php

declare(strict_types=1);

use App\Controllers\Admin\BoardCategoryController;
use App\Controllers\Admin\CourseController as AdminCourseController;
use App\Controllers\Admin\GroupController as AdminGroupController;
use App\Controllers\Admin\GroupNoticeController;
use App\Controllers\Admin\PermissionController as AdminPermissionController;
use App\Controllers\Admin\PrivacyController as AdminPrivacyController;
use App\Controllers\Admin\SettingsController;
use App\Controllers\Admin\UserController as AdminUserController;
use App\Controllers\Admin\UserImportController;
use App\Controllers\Admin\TutorWelcomeController;
use App\Controllers\AgendaController;
use App\Controllers\AuthController;
use App\Controllers\BoardController;
use App\Controllers\CatalogController;
use App\Controllers\CertificateController;
use App\Controllers\CourseController;
use App\Controllers\FontController;
use App\Controllers\GroupPageController;
use App\Controllers\H5PController;
use App\Controllers\LessonController;
use App\Controllers\LiveSessionController;
use App\Controllers\ModuleController;
use App\Controllers\PasswordResetController;
use App\Controllers\MarchioController;
use App\Controllers\PrivacyController;
use App\Controllers\SaluteController;
use App\Controllers\ProfileController;
use App\Controllers\FirstAccessController;
use App\Controllers\QuestionController;
use App\Controllers\TreParoleController;
use App\Controllers\WelcomeController;
use App\Controllers\QuizController;
use App\Controllers\RegistrationController;
use App\Controllers\ReportController;
use App\Controllers\VideoProgressController;
use App\Controllers\StripeController;

/** @var App\Core\Router $router */

$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout']);

// --- Registrazione e verifica dell'indirizzo --------------------------
$router->get('/register', [RegistrationController::class, 'showForm']);
$router->post('/register', [RegistrationController::class, 'register']);
$router->get('/register/verifica-inviata', [RegistrationController::class, 'pending']);
$router->get('/register/rinvia', [RegistrationController::class, 'resendForm']);
$router->post('/register/rinvia', [RegistrationController::class, 'resend']);
$router->get('/verifica-email/{token}', [RegistrationController::class, 'verify']);

// --- Recupero password ------------------------------------------------
$router->get('/password/dimenticata', [PasswordResetController::class, 'requestForm']);
$router->post('/password/dimenticata', [PasswordResetController::class, 'sendLink']);
$router->get('/password/reimposta/{token}', [PasswordResetController::class, 'resetForm']);
$router->post('/password/reimposta/{token}', [PasswordResetController::class, 'reset']);

// --- Catalogo e auto-iscrizione ---------------------------------------
// Privacy (18/11): l'informativa si legge senza accedere.
$router->get('/privacy', [PrivacyController::class, 'show']);
// Logo e favicon dell'organizzazione (06/12): senza accesso, li mostrano
// anche le pagine di accesso.
$router->get('/marchio/logo', [MarchioController::class, 'logo']);
$router->get('/marchio/favicon', [MarchioController::class, 'favicon']);
$router->get('/marchio/sfondo', [MarchioController::class, 'sfondo']);
// Pistacchio risponde? Per `bin/sorveglia` (23/11): «ok» o 503.
$router->get('/salute', [SaluteController::class, 'show']);
$router->post('/privacy/avviso', [PrivacyController::class, 'chiudiAvviso']);
$router->get('/profilo/cancellazione', [PrivacyController::class, 'cancellazioneForm']);
$router->post('/profilo/cancellazione', [PrivacyController::class, 'chiediCancellazione']);
// «Scarica i tuoi dati» (19/11): il file XLSX con i dati dello studente.
$router->get('/profilo/i-tuoi-dati', [PrivacyController::class, 'scaricaDati']);
// «Scarica il tuo percorso» (18/12): il PDF di un corso, o uno zip con un PDF per corso.
$router->get('/profilo/il-tuo-percorso', [PrivacyController::class, 'scaricaPercorso']);

$router->get('/catalogo', [CatalogController::class, 'index']);
$router->post('/catalogo/{id}/iscrizione', [CatalogController::class, 'enroll']);

// --- Video di benvenuto ------------------------------------------------
// La pagina risponde a chiunque abbia fatto accesso: ci si arriva dirottati
// al primo accesso, oppure dal collegamento nel profilo per rivederlo.
$router->get('/benvenuto', [WelcomeController::class, 'show']);
$router->post('/benvenuto/visto', [WelcomeController::class, 'seen']);

// --- Profilo dell'utente ----------------------------------------------
$router->get('/profilo', [ProfileController::class, 'show']);
$router->post('/profilo', [ProfileController::class, 'update']);
$router->post('/profilo/come-ti-vedono', [ProfileController::class, 'updateNameDisplay']);

// Il primo accesso dello studente (08/10): la scelta di come lo vedono gli
// altri e, se serve, la nuova password, in una pagina sola.
$router->get('/primo-accesso', [FirstAccessController::class, 'show']);
$router->post('/primo-accesso', [FirstAccessController::class, 'save']);
$router->get('/profilo/password', [ProfileController::class, 'passwordForm']);
$router->post('/profilo/password', [ProfileController::class, 'changePassword']);
$router->post('/profilo/immagine', [ProfileController::class, 'updateAvatar']);
$router->post('/profilo/immagine/elimina', [ProfileController::class, 'deleteAvatar']);
$router->get('/utenti/{id}/immagine', [ProfileController::class, 'avatar']);

// La pagina di un gruppo per chi ne fa parte: tutor al centro, compagni
// attorno. `/gruppi/{id}/immagine` (il logo) ha un segmento in piu', quindi
// le due rotte non si catturano a vicenda.
$router->get('/gruppi/{id}', [GroupPageController::class, 'show']);
// La pagina del gruppo si scalda (12/10): «Il giro del cerchio» e «Ci sarò».
$router->get('/gruppi/{id}/domande-passate', [GroupPageController::class, 'archive']);
$router->post('/gruppi/{id}/domanda', [GroupPageController::class, 'ask']);
$router->post('/gruppi/{id}/risposta', [GroupPageController::class, 'answer']);
$router->post('/gruppi/{id}/ci-saro', [GroupPageController::class, 'rsvp']);
$router->post('/gruppi/risposte/{answerId}', [GroupPageController::class, 'moderate']);

// --- Copertina del corso (file in /storage, servito dall'applicazione) --
$router->get('/corsi/{id}/copertina', [CourseController::class, 'cover']);
$router->get('/corsi/{id}/copertina/{size}', [CourseController::class, 'cover']);

$router->get('/', [CourseController::class, 'index']);
$router->get('/courses/{id}', [CourseController::class, 'show']);

$router->get('/courses/{courseId}/modules/create', [ModuleController::class, 'createForm']);
$router->post('/courses/{courseId}/modules', [ModuleController::class, 'store']);
// La verifica finale nasce con il suo questionario (30/10).
$router->get('/courses/{courseId}/verifica-finale/create', [ModuleController::class, 'verificaForm']);
$router->post('/courses/{courseId}/verifica-finale', [ModuleController::class, 'verificaStore']);
$router->get('/modules/{id}/edit', [ModuleController::class, 'editForm']);
$router->post('/modules/{id}', [ModuleController::class, 'update']);
$router->post('/modules/{id}/delete', [ModuleController::class, 'destroy']);

$router->get('/modules/{moduleId}/lessons/create', [LessonController::class, 'createForm']);
$router->post('/modules/{moduleId}/lessons', [LessonController::class, 'store']);
$router->get('/lessons/{id}', [LessonController::class, 'show']);
$router->get('/lessons/{id}/edit', [LessonController::class, 'editForm']);
$router->post('/lessons/{id}', [LessonController::class, 'update']);
$router->post('/lessons/{id}/delete', [LessonController::class, 'destroy']);
$router->post('/lessons/{id}/materials', [LessonController::class, 'uploadMaterial']);
$router->post('/lessons/{id}/materials/{materialId}/delete', [LessonController::class, 'deleteMaterial']);
$router->post('/modules/{id}/move', [ModuleController::class, 'move']);
$router->post('/lessons/{id}/move', [LessonController::class, 'move']);
$router->post('/lessons/{id}/materials/{materialId}/move', [LessonController::class, 'moveMaterial']);
$router->post('/lessons/{id}/images', [LessonController::class, 'uploadImage']);
$router->get('/lessons/{id}/images/{file}', [LessonController::class, 'showImage']);
$router->get('/lessons/{id}/video', [LessonController::class, 'streamVideo']);
$router->post('/lessons/{id}/video/detach', [LessonController::class, 'detachVideo']);
$router->post('/lessons/{id}/video/delete', [LessonController::class, 'deleteVideo']);
$router->post('/lessons/{id}/complete', [LessonController::class, 'complete']);

// Fruizione dei video: lo script del player scrive sulla POST, staff e
// tutor leggono il rendiconto sulle GET.
$router->post('/lessons/{id}/fruizione', [VideoProgressController::class, 'store']);
$router->get('/lessons/{id}/fruizione', [VideoProgressController::class, 'report']);
$router->get('/lessons/{id}/fruizione/{formato}', [VideoProgressController::class, 'download']);
$router->get('/materials/{id}/download', [LessonController::class, 'downloadMaterial']);

// Pubblica di proposito: il carattere serve anche alla pagina di accesso,
// cioe' a chi l'accesso non l'ha ancora fatto. Un file di carattere non
// contiene dati di nessuno.
$router->get('/assets/fonts/catalogo/{file}', [FontController::class, 'serve']);

// --- Quiz -------------------------------------------------------------
$router->get('/modules/{moduleId}/quiz/create', [QuizController::class, 'createForm']);
$router->post('/modules/{moduleId}/quiz', [QuizController::class, 'store']);
$router->get('/quizzes/{id}/edit', [QuizController::class, 'editForm']);
$router->post('/quizzes/{id}', [QuizController::class, 'update']);
$router->post('/quizzes/{id}/delete', [QuizController::class, 'destroy']);
$router->post('/quizzes/{id}/questions', [QuizController::class, 'storeQuestion']);
$router->get('/questions/{id}/edit', [QuizController::class, 'editQuestionForm']);
$router->post('/questions/{id}', [QuizController::class, 'updateQuestion']);
$router->post('/questions/{id}/move', [QuizController::class, 'moveQuestion']);
$router->post('/questions/{id}/delete', [QuizController::class, 'destroyQuestion']);
// Questionari H5P (22/10): i file del contenuto per il riproduttore (fino a
// sei livelli di cartelle, quanti ne usano le librerie H5P), il punteggio a
// fine esercizio, il foglio di stile del tema dentro l'esercizio.
$router->get('/quizzes/{id}/h5p/{p1}', [H5PController::class, 'file']);
$router->get('/quizzes/{id}/h5p/{p1}/{p2}', [H5PController::class, 'file']);
$router->get('/quizzes/{id}/h5p/{p1}/{p2}/{p3}', [H5PController::class, 'file']);
$router->get('/quizzes/{id}/h5p/{p1}/{p2}/{p3}/{p4}', [H5PController::class, 'file']);
$router->get('/quizzes/{id}/h5p/{p1}/{p2}/{p3}/{p4}/{p5}', [H5PController::class, 'file']);
$router->get('/quizzes/{id}/h5p/{p1}/{p2}/{p3}/{p4}/{p5}/{p6}', [H5PController::class, 'file']);
$router->post('/quizzes/{id}/h5p/tentativo', [H5PController::class, 'tentativo']);
$router->get('/h5p/tema.css', [H5PController::class, 'tema']);

// Contenuti H5P nelle lezioni (23/10): i file per il riproduttore, come
// quelli dei questionari; l'eliminazione da Modifica lezione.
$router->get('/lessons/{id}/h5p/{contenuto}/{p1}', [H5PController::class, 'fileLezione']);
$router->get('/lessons/{id}/h5p/{contenuto}/{p1}/{p2}', [H5PController::class, 'fileLezione']);
$router->get('/lessons/{id}/h5p/{contenuto}/{p1}/{p2}/{p3}', [H5PController::class, 'fileLezione']);
$router->get('/lessons/{id}/h5p/{contenuto}/{p1}/{p2}/{p3}/{p4}', [H5PController::class, 'fileLezione']);
$router->get('/lessons/{id}/h5p/{contenuto}/{p1}/{p2}/{p3}/{p4}/{p5}', [H5PController::class, 'fileLezione']);
$router->get('/lessons/{id}/h5p/{contenuto}/{p1}/{p2}/{p3}/{p4}/{p5}/{p6}', [H5PController::class, 'fileLezione']);
$router->post('/lessons/{id}/h5p/{contenuto}/delete', [LessonController::class, 'deleteH5P']);
$router->get('/quizzes/{id}', [QuizController::class, 'show']);
$router->post('/quizzes/{id}/attempts', [QuizController::class, 'submit']);
$router->get('/attempts/{id}', [QuizController::class, 'result']);

// --- Certificati ------------------------------------------------------
$router->get('/certificates', [CertificateController::class, 'index']);
$router->get('/certificates/{id}/download', [CertificateController::class, 'download']);
$router->post('/certificates/issue', [CertificateController::class, 'issue']);
$router->post('/certificates/{id}/revoke', [CertificateController::class, 'revoke']);
$router->get('/verify/{code}', [CertificateController::class, 'verify']);

// --- Report -----------------------------------------------------------
$router->get('/reports', [ReportController::class, 'index']);
// «Studenti fermi» (20/10): chi non avanza da 7, 14 o 30 giorni.
$router->get('/reports/fermi', [ReportController::class, 'fermi']);
$router->get('/reports/fermi/{formato}', [ReportController::class, 'fermiDownload']);

// L'elenco completo di un taglio. Sta PRIMA delle rotte con {id} perche' il
// router prende la prima che combacia, e `/reports/courses` non deve finire
// in `/reports/courses/{id}` con un id vuoto.
$router->get('/reports/elenco/{sezione}', [ReportController::class, 'lista']);

/*
 * Ogni report si scarica in CSV e in XLSX: il formato e' l'ultimo segmento
 * dell'indirizzo. Un segmento diverso da «xlsx» vale CSV, cosi' i vecchi
 * collegamenti a «/csv» continuano a funzionare e un indirizzo inventato
 * non produce un file a sorpresa.
 */
// La griglia prima di `{formato}`: altrimenti «griglia» verrebbe preso per un
// formato e finirebbe in un CSV del report del corso.
$router->get('/reports/courses/{id}/griglia', [ReportController::class, 'griglia']);
$router->get('/reports/courses/{id}/griglia/{formato}', [ReportController::class, 'grigliaDownload']);
// I questionari come la griglia: prima di `{formato}`.
$router->get('/reports/courses/{id}/questionari', [ReportController::class, 'questionari']);
$router->get('/reports/courses/{id}', [ReportController::class, 'course']);
$router->get('/reports/courses/{id}/{formato}', [ReportController::class, 'courseDownload']);
$router->get('/reports/students/{id}', [ReportController::class, 'student']);
$router->get('/reports/students/{id}/{formato}', [ReportController::class, 'studentDownload']);
$router->get('/reports/live/{id}', [ReportController::class, 'liveSession']);
$router->get('/reports/live/{id}/{formato}', [ReportController::class, 'liveSessionDownload']);
// Fruizione dei video, per corso. Le rotte specifiche prima di quelle con
// {id} non serve qui perche' il segmento fisso e' il primo, ma la coppia
// pagina/scarico segue lo stesso ordine delle altre.
$router->get('/reports/fruizione/{id}', [ReportController::class, 'videoCourse']);
$router->get('/reports/fruizione/{id}/{formato}', [ReportController::class, 'videoCourseDownload']);
$router->get('/reports/groups/{id}', [ReportController::class, 'group']);
$router->get('/reports/groups/{id}/{formato}', [ReportController::class, 'groupDownload']);

// --- Pannello di amministrazione --------------------------------------
$router->get('/admin/users', [AdminUserController::class, 'index']);
// Prima delle rotte con {id}: una rotta con segnaposto cattura qualunque
// segmento, e 'csv' verrebbe preso per un identificativo.
$router->get('/admin/users/csv', [AdminUserController::class, 'exportCsv']);
$router->get('/admin/users/xlsx', [AdminUserController::class, 'exportXlsx']);
// Anche queste prima di «{id}», per lo stesso motivo del CSV qui sopra.
$router->get('/admin/users/importa', [UserImportController::class, 'form']);
$router->post('/admin/users/importa/anteprima', [UserImportController::class, 'preview']);
$router->post('/admin/users/importa', [UserImportController::class, 'run']);
$router->post('/admin/users/inviti/manda', [AdminUserController::class, 'sendInvites']);
// Le righe selezionate nell'elenco (20/11): «Modifica» e «Elimina» dalla barra,
// e l'eliminazione confermata. Prima di «{id}» anche queste.
$router->get('/admin/users/selezione', [AdminUserController::class, 'selezione']);
$router->post('/admin/users/elimina', [AdminUserController::class, 'eliminaSelezionati']);
$router->get('/admin/users/create', [AdminUserController::class, 'createForm']);
$router->post('/admin/users', [AdminUserController::class, 'store']);
$router->get('/admin/users/{id}/edit', [AdminUserController::class, 'editForm']);
$router->post('/admin/users/{id}', [AdminUserController::class, 'update']);
$router->post('/admin/users/{id}/password', [AdminUserController::class, 'generateTemporaryPassword']);
$router->post('/admin/users/{id}/groups', [AdminUserController::class, 'addGroup']);
$router->post('/admin/users/{id}/groups/{groupId}/delete', [AdminUserController::class, 'removeGroup']);

$router->get('/admin/groups', [AdminGroupController::class, 'index']);
$router->get('/admin/groups/create', [AdminGroupController::class, 'createForm']);
$router->post('/admin/groups', [AdminGroupController::class, 'store']);
$router->get('/admin/groups/{id}/edit', [AdminGroupController::class, 'editForm']);
$router->post('/admin/groups/{id}', [AdminGroupController::class, 'update']);
$router->get('/gruppi/{id}/immagine', [AdminGroupController::class, 'logo']);
$router->post('/admin/groups/{id}/logo/elimina', [AdminGroupController::class, 'deleteLogo']);
$router->post('/admin/groups/{id}/delete', [AdminGroupController::class, 'destroy']);
$router->post('/admin/groups/{id}/members', [AdminGroupController::class, 'addMember']);
$router->post('/admin/groups/{id}/members/{userId}/delete', [AdminGroupController::class, 'removeMember']);
$router->post('/admin/groups/{id}/courses', [AdminGroupController::class, 'addCourse']);
$router->post('/admin/groups/{id}/courses/{courseId}/delete', [AdminGroupController::class, 'removeCourse']);
$router->get('/admin/groups/{id}/courses/{courseId}/date', [AdminGroupController::class, 'moduleDatesForm']);
$router->post('/admin/groups/{id}/courses/{courseId}/date', [AdminGroupController::class, 'saveModuleDates']);
// L'avviso al gruppo (28/12): lo scrive il tutor o l'Amministratore, «Ho
// letto» lo preme il partecipante in «I miei corsi».
$router->get('/admin/groups/{id}/avviso', [GroupNoticeController::class, 'form']);
$router->post('/admin/groups/{id}/avviso', [GroupNoticeController::class, 'store']);
$router->get('/admin/groups/{id}/avviso/modifica', [GroupNoticeController::class, 'editForm']);
$router->post('/admin/groups/{id}/avviso/modifica', [GroupNoticeController::class, 'update']);
$router->post('/admin/groups/{id}/avviso/togli', [GroupNoticeController::class, 'destroy']);
$router->post('/avvisi/{id}/letto', [GroupNoticeController::class, 'letto']);

$router->get('/admin/courses', [AdminCourseController::class, 'index']);
$router->get('/admin/courses/create', [AdminCourseController::class, 'createForm']);
$router->post('/admin/courses', [AdminCourseController::class, 'store']);
$router->get('/admin/courses/{id}/edit', [AdminCourseController::class, 'editForm']);
// Prima della rotta generica qui sotto: {id} cattura qualunque segmento,
// quindi registrata dopo, "ordine" verrebbe presa per un identificativo.
$router->post('/admin/courses/ordine', [AdminCourseController::class, 'reorder']);
$router->post('/admin/courses/{id}', [AdminCourseController::class, 'update']);
$router->post('/admin/courses/{id}/delete', [AdminCourseController::class, 'destroy']);
// Il passaggio della bozza all'Amministratore (14/11).
$router->post('/admin/courses/{id}/invia', [AdminCourseController::class, 'invia']);
$router->post('/admin/courses/{id}/riprendi', [AdminCourseController::class, 'riprendiCorso']);
$router->post('/admin/courses/{id}/move', [AdminCourseController::class, 'move']);
$router->post('/admin/courses/{id}/copertina', [AdminCourseController::class, 'updateCover']);
$router->post('/admin/courses/{id}/copertina/elimina', [AdminCourseController::class, 'deleteCover']);

// Il benvenuto del tutor all'inizio del corso (07/10): lo carica l'admin per
// ciascun tutor dei gruppi del corso; foto e audio li ricevono solo l'admin,
// il tutor e i suoi studenti in quel corso.
$router->post('/admin/courses/{id}/benvenuti/{tutorId}', [TutorWelcomeController::class, 'save']);
$router->post('/admin/courses/{id}/benvenuti/{tutorId}/elimina', [TutorWelcomeController::class, 'destroy']);
$router->get('/benvenuti/{id}/audio', [TutorWelcomeController::class, 'audio']);
$router->post('/benvenuti/{id}/ascoltato', [TutorWelcomeController::class, 'listened']);

// Le domande degli studenti al tutor e l'archivio delle risposte (07/10).
$router->post('/courses/{id}/domande', [QuestionController::class, 'store']);
// «Tre parole» alla fine di un modulo (21/10): l'invio dello studente e la
// pagina del tutor e dell'admin.
$router->post('/courses/{id}/moduli/{modulo}/tre-parole', [TreParoleController::class, 'invia']);
$router->get('/tre-parole', [TreParoleController::class, 'pagina']);
$router->get('/domande', [QuestionController::class, 'index']);
// L'archivio delle domande e risposte, per lo studente (09/10).
$router->get('/domande-e-risposte', [QuestionController::class, 'archive']);
$router->post('/domande/{id}/pubblica', [QuestionController::class, 'publish']);
$router->post('/domande/{id}/scarta', [QuestionController::class, 'discard']);
$router->post('/domande/{id}/modifica', [QuestionController::class, 'update']);
$router->post('/domande/{id}/togli', [QuestionController::class, 'withdraw']);

// --- Configurazione: posta elettronica e Google Meet ---
$router->get('/admin/settings', [SettingsController::class, 'index']);
// La versione installata e il codice sorgente (18/10).
$router->get('/admin/settings/informazioni', [SettingsController::class, 'informazioni']);
// Quando hanno girato i comandi pianificati (17/11): solo l'Amministratore.
$router->get('/admin/settings/comandi', [SettingsController::class, 'comandi']);
// La sorveglianza esterna (23/11): la chiave e il segnale di prova.
$router->post('/admin/settings/comandi', [SettingsController::class, 'updateComandi']);
$router->post('/admin/settings/comandi/prova', [SettingsController::class, 'testComandi']);
$router->get('/admin/settings/privacy', [AdminPrivacyController::class, 'index']);
$router->post('/admin/settings/privacy', [AdminPrivacyController::class, 'salva']);
$router->post('/admin/settings/privacy/inattivi', [AdminPrivacyController::class, 'inattivi']);
$router->post('/admin/settings/privacy/{id}/cancella', [AdminPrivacyController::class, 'cancella']);
$router->get('/admin/settings/posta', [SettingsController::class, 'mail']);
$router->post('/admin/settings/posta', [SettingsController::class, 'updateMail']);
$router->post('/admin/settings/posta/prova', [SettingsController::class, 'sendTestMail']);
// La coda delle email (30/10).
$router->get('/admin/settings/posta/coda', [SettingsController::class, 'coda']);
$router->post('/admin/settings/posta/coda/riprova-tutte', [SettingsController::class, 'codaRiprovaTutte']);
$router->post('/admin/settings/posta/coda/{id}/riprova', [SettingsController::class, 'codaRiprova']);
$router->post('/admin/settings/posta/coda/{id}/rimuovi', [SettingsController::class, 'codaRimuovi']);
$router->get('/admin/settings/email', [SettingsController::class, 'email']);
// Una sola email, o «mittente», o «segnaposto»: l'elenco al telefono porta qui (30/10).
$router->get('/admin/settings/email/voce/{voce}', [SettingsController::class, 'email']);
$router->post('/admin/settings/email', [SettingsController::class, 'updateEmail']);
$router->post('/admin/settings/email/testo', [SettingsController::class, 'updateModello']);
$router->post('/admin/settings/email/prova', [SettingsController::class, 'provaModello']);
// La pagina dei testi degli incontri, fino al 12/10: ora e' un gruppo di Email.
$router->get('/admin/settings/inviti', [SettingsController::class, 'liveMail']);
$router->get('/admin/settings/aspetto', [SettingsController::class, 'appearance']);
$router->post('/admin/settings/aspetto', [SettingsController::class, 'updateAppearance']);
$router->get('/admin/settings/aspetto/anteprima-carattere', [SettingsController::class, 'fontPreview']);
$router->post('/admin/settings/aspetto/logo/elimina', [SettingsController::class, 'rimuoviMarchioLogo']);
$router->post('/admin/settings/aspetto/favicon/elimina', [SettingsController::class, 'rimuoviMarchioFavicon']);
$router->post('/admin/settings/aspetto/sfondo/elimina', [SettingsController::class, 'rimuoviSfondoImmagine']);
$router->get('/admin/settings/benvenuto', [SettingsController::class, 'welcome']);
$router->post('/admin/settings/benvenuto', [SettingsController::class, 'updateWelcome']);
$router->get('/admin/settings/bunny', [SettingsController::class, 'bunny']);
$router->post('/admin/settings/bunny', [SettingsController::class, 'updateBunny']);
$router->get('/admin/settings/pagamenti', [SettingsController::class, 'pagamenti']);
$router->post('/admin/settings/pagamenti', [SettingsController::class, 'updatePagamenti']);

// Gli avvisi di Stripe (06/11): da Stripe, senza token CSRF; la provenienza
// la garantisce la firma (`AvvisoStripe`).
$router->postEsterna('/stripe/avvisi', [StripeController::class, 'avvisi']);
// Dove Stripe rimanda lo studente dopo il pagamento (06/11): la pagina d'attesa.
$router->get('/pagamento-ricevuto', [StripeController::class, 'ricevuto']);
$router->get('/admin/settings/attestati', [SettingsController::class, 'attestati']);
$router->post('/admin/settings/attestati', [SettingsController::class, 'updateAttestati']);
$router->post('/admin/settings/attestati/firma/elimina', [SettingsController::class, 'rimuoviFirmaAttestato']);
$router->get('/admin/settings/meet', [SettingsController::class, 'meet']);
$router->post('/admin/settings/meet', [SettingsController::class, 'updateMeet']);
$router->post('/admin/settings/meet/chiave/elimina', [SettingsController::class, 'deleteMeetKey']);
$router->post('/admin/settings/meet/prova', [SettingsController::class, 'testMeet']);
$router->post('/admin/courses/{id}/enrollments', [AdminCourseController::class, 'enroll']);
$router->post('/admin/courses/{id}/enrollments/{userId}/delete', [AdminCourseController::class, 'unenroll']);
$router->post('/admin/requests/{requestId}', [AdminCourseController::class, 'decideRequest']);

$router->get('/admin/permissions', [AdminPermissionController::class, 'index']);
$router->post('/admin/permissions', [AdminPermissionController::class, 'update']);

// --- Agenda -----------------------------------------------------------
$router->get('/agenda', [AgendaController::class, 'index']);
$router->get('/agenda/evento/{id}.ics', [AgendaController::class, 'evento']);
$router->post('/agenda/calendario', [AgendaController::class, 'rigenera']);
$router->post('/agenda/calendario/dimentica', [AgendaController::class, 'dimentica']);

/*
 * Il calendario personale da sottoscrivere: **l'unico indirizzo interno che
 * risponde senza accesso**, perche' a rileggerlo e' un programma e non una
 * persona. Al posto dell'accesso c'e' il token, che e' una credenziale: 24
 * byte casuali, revocabile dal profilo dell'agenda.
 */
$router->get('/calendario/{token}.ics', [AgendaController::class, 'feed']);

// --- Sessioni live (Google Meet) --------------------------------------
$router->get('/live', [LiveSessionController::class, 'index']);
$router->get('/live/create', [LiveSessionController::class, 'createForm']);
// Le date di «Ripeti l'incontro» (25/12), in JSON: prima di `/live/{id}`.
$router->get('/live/ricorrenza', [LiveSessionController::class, 'ricorrenza']);
$router->post('/live', [LiveSessionController::class, 'store']);
$router->get('/live/{id}/edit', [LiveSessionController::class, 'editForm']);
$router->get('/live/{id}/join', [LiveSessionController::class, 'join']);
$router->get('/live/{id}', [LiveSessionController::class, 'show']);
$router->post('/live/{id}', [LiveSessionController::class, 'update']);
$router->post('/live/{id}/delete', [LiveSessionController::class, 'destroy']);
$router->post('/live/{id}/sync', [LiveSessionController::class, 'syncGoogle']);
$router->post('/live/{id}/attendance/{userId}', [LiveSessionController::class, 'setAttendance']);

// La Bacheca (17/10): le risorse condivise di un corso, per categorie. Le
// categorie le crea l'admin da «Modifica corso».
$router->get('/bacheca', [BoardController::class, 'index']);
// Le bacheche di tutti i corsi e le categorie di un corso (06/11), per chi le gestisce.
$router->get('/bacheca/corsi/{id}/categorie', [BoardController::class, 'categories']);
$router->get('/bacheca/mie', [BoardController::class, 'mine']);
$router->get('/bacheca/condividi', [BoardController::class, 'shareForm']);
$router->get('/bacheca/nuova', [BoardController::class, 'createForm']);
$router->get('/bacheca/proposte', [BoardController::class, 'proposals']);
$router->get('/bacheca/categorie/{id}', [BoardController::class, 'category']);
$router->post('/bacheca/corsi/{id}/condividi', [BoardController::class, 'share']);
$router->post('/bacheca/corsi/{id}/nuova', [BoardController::class, 'store']);
$router->get('/bacheca/risorse/{id}/modifica', [BoardController::class, 'editForm']);
$router->get('/bacheca/risorse/{id}/download', [BoardController::class, 'download']);
$router->post('/bacheca/risorse/{id}', [BoardController::class, 'update']);
$router->post('/bacheca/risorse/{id}/pubblica', [BoardController::class, 'publish']);
$router->post('/bacheca/risorse/{id}/scarta', [BoardController::class, 'discard']);
$router->post('/bacheca/risorse/{id}/togli', [BoardController::class, 'withdraw']);
$router->post('/bacheca/risorse/{id}/evidenza', [BoardController::class, 'feature']);
$router->post('/bacheca/risorse/{id}/tengo', [BoardController::class, 'save']);
$router->post('/bacheca/risorse/{id}/uso', [BoardController::class, 'story']);
$router->post('/bacheca/usi/{id}', [BoardController::class, 'moderateUse']);
$router->post('/admin/courses/{id}/bacheca/categorie', [BoardCategoryController::class, 'store']);
$router->post('/admin/bacheca/categorie/{id}', [BoardCategoryController::class, 'update']);
$router->post('/admin/bacheca/categorie/{id}/elimina', [BoardCategoryController::class, 'destroy']);
$router->post('/admin/bacheca/categorie/{id}/sposta', [BoardCategoryController::class, 'move']);
