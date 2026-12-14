<?php

declare(strict_types=1);

use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\Donazioni;
use App\Core\Icona;

/** @var string $content */
/** @var string|null $pageTitle */
/** @var bool|null $senzaMenu  la pagina senza menu (06/12): il benvenuto al primo accesso */

// Una pagina che non lascia andare altrove — il benvenuto, finche' non si
// preme il suo pulsante — non mostra un menu che non porterebbe da nessuna
// parte (06/12, Alessandro, A): in alto solo logo, nome ed «Esci».
$senzaMenu = (bool) ($senzaMenu ?? false);
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php /* Lo stesso nome delle pagine pubbliche (23/11, Alessandro). */ ?>
    <title><?= isset($pageTitle) && $pageTitle !== '' ? htmlspecialchars((string) $pageTitle) . ' · ' : '' ?><?= htmlspecialchars(App\Core\Marchio::nome()) ?></title>
    <?= App\Core\Marchio::faviconHtml() ?>
    <link rel="stylesheet" href="<?= App\Core\FoglioDiStile::href() ?>">
<?php /* I colori scelti dal pannello, DOPO il foglio di stile: l'ultima
         dichiarazione vince, e cosi' `style.css` non viene mai riscritto —
         le patch future non ci vanno in conflitto (§8.5). Niente quando non
         c'e' niente da cambiare. */ ?>
<?php $coloriTema = App\Core\Theme::bloccoFont() . App\Core\Theme::blocco(); ?>
<?php if ($coloriTema !== ''): ?>
    <style><?= $coloriTema ?></style>
<?php endif; ?>
</head>
<body>
<div class="app-shell<?= $senzaMenu ? ' app-senza-menu' : '' ?>">
    <?php if (!$senzaMenu): ?>
    <?php /* Due comandi distinti per due comportamenti distinti, non uno solo:
             su telefono "spuntato" vuol dire cassetto aperto, su desktop vuol
             dire menu nascosto. Con una casella sola lo stato si rovescerebbe
             passando da una misura all'altra, e la preferenza ricordata
             arriverebbe al telefono con il significato opposto. */ ?>
    <input type="checkbox" id="nav-toggle" class="nav-toggle-checkbox">
    <?php /* La striscia dietro al pulsante del menu, solo sotto i 768 px.
             Il pulsante e' fermo in alto a sinistra e la pagina gli scorre
             sotto: da solo e' un quadratino di 38 px che si confonde con
             qualunque cosa passi sotto, e che copre cio' che ci finisce
             dietro. Con la striscia il contenuto scorre sotto una fascia
             piena larga quanto lo schermo, come in qualsiasi applicazione
             con l'intestazione fissa. Non ha contenuto ne' ruolo: e'
             decorazione, quindi `aria-hidden`. */ ?>
    <div class="nav-bar" aria-hidden="true"></div>
    <label for="nav-toggle" class="nav-toggle-btn" aria-label="Apri menu">
        <span></span><span></span><span></span>
    </label>
    <label for="nav-toggle" class="nav-overlay" aria-hidden="true"></label>

    <?php /* Su desktop il comando e' la casella stessa, trasparente e sovrapposta
             al disegno del pulsante: cosi' si raggiunge con il tabulatore e si
             attiva con la barra spaziatrice, senza JavaScript. Lo stato lo dice
             la casella («spuntato» = menu nascosto): `aria-expanded` non e'
             previsto su una casella di spunta e non viene usato. */ ?>
    <input type="checkbox" id="nav-collapse" class="nav-collapse-checkbox"
           aria-label="Nascondi il menu di navigazione">
    <span class="nav-collapse-btn" aria-hidden="true">
        <span></span><span></span><span></span>
    </span>
    <script>
        /* Il ripristino sta qui, subito dopo la casella, e non in fondo alla
           pagina: uno script in fondo farebbe vedere il menu aperto per un
           istante prima di richiuderlo. Senza JavaScript il menu parte aperto
           a ogni pagina, come deciso. */
        (function () {
            var chiave = 'pistacchio-nav-collapsed';
            var casella = document.getElementById('nav-collapse');

            try {
                if (localStorage.getItem(chiave) === '1') {
                    casella.checked = true;
                }
            } catch (e) {
                /* Navigazione privata o archiviazione negata: si prosegue
                   senza ricordare nulla. */
            }

            casella.addEventListener('change', function () {
                try {
                    localStorage.setItem(chiave, casella.checked ? '1' : '0');
                } catch (e) {
                }
            });
        })();
    </script>

    <aside class="sidebar">
        <div class="sidebar-brand">
            <?php /* alt vuoto: il nome sta gia' scritto accanto, e un lettore
                     di schermo lo direbbe due volte. Logo e nome
                     dell'organizzazione, se impostati in Aspetto (06/12). */ ?>
            <img src="<?= htmlspecialchars(App\Core\Marchio::logoUrl()) ?>" alt="" width="26" height="26" class="brand-icon">
            <?= htmlspecialchars(App\Core\Marchio::nomeBarra()) ?>
        </div>

        <?php
        $percorso = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';

        /**
         * Segna la voce corrispondente alla pagina aperta.
         *
         * Il confronto e' per prefisso, cosi' restano segnate anche le pagine
         * interne di una sezione: /admin/courses/3/edit tiene acceso
         * "Gestione corsi". La casa fa eccezione, altrimenti il prefisso "/"
         * starebbe sotto a tutto.
         *
         * Le pagine che non appartengono a nessuna voce — un corso, una
         * lezione, un modulo, un quiz — non ne accendono nessuna: li' si sta
         * dentro un contenuto, non in una sezione del menu.
         */
        $voce = static function (string $href) use ($percorso): string {
            $attiva = $href === '/'
                ? $percorso === '/'
                : ($percorso === $href || str_starts_with($percorso, $href . '/'));

            return $attiva ? ' nav-link-active" aria-current="page' : '';
        };
        ?>
        <?php
        /* Il ramo del corso (17/10, Alessandro, variante C): dentro un corso,
           sotto «I miei corsi» (o «Corsi») compaiono il nome del corso e, rientrate,
           le sue voci, Bacheca e «L'esperto risponde». Fuori dai corsi non ci
           sono. Il corso lo dicono i dati della pagina (`CorsoCorrente`). */
        $ramo = isset($corsoCorrente) && $corsoCorrente !== null ? \App\Core\CorsoCorrente::ramo((int) $corsoCorrente) : null;
        $ramoHtml = '';

        if ($ramo !== null) {
            $id = (int) $ramo['id'];
            // Il nome del corso e' un collegamento solo per chi apre il corso
            // (06/11): il supervisore, nella bacheca di un corso pubblicato,
            // ne vede il nome ma non i contenuti.
            $ramoHtml = '<div class="nav-corso" role="group" aria-label="' . htmlspecialchars('Corso: ' . $ramo['title'], ENT_QUOTES) . '">'
                . (\App\Auth\BachecaScope::apreIlCorso($id)
                    ? '<a href="/courses/' . $id . '" class="nav-link nav-corso-nome">' . htmlspecialchars($ramo['title']) . '</a>'
                    : '<span class="nav-link nav-corso-nome">' . htmlspecialchars($ramo['title']) . '</span>');

            if ($ramo['bacheca']) {
                $ramoHtml .= '<a href="/bacheca?corso=' . $id . '" class="nav-link nav-corso-voce' . $voce('/bacheca') . '">Bacheca'
                    . ($ramo['daValutare'] > 0
                        ? ' <span class="nav-conteggio">' . (int) $ramo['daValutare'] . '<span class="sr-only"> da valutare</span></span>'
                        : '')
                    . '</a>';
            }

            if ($ramo['esperto']) {
                $ramoHtml .= '<a href="/domande-e-risposte?corso=' . $id . '" class="nav-link nav-corso-voce' . $voce('/domande-e-risposte') . '">L\'esperto risponde</a>';
            }

            if (!empty($ramo['treParole'])) {
                $ramoHtml .= '<a href="/tre-parole?corso=' . $id . '" class="nav-link nav-corso-voce' . $voce('/tre-parole') . '">Tre parole</a>';
            }

            // «Il mio gruppo» (18/10): con il corso nell'indirizzo, cosi' sulla
            // pagina del gruppo il ramo resta quello di questo corso.
            if ($ramo['gruppo'] !== null) {
                $ramoHtml .= '<a href="/gruppi/' . (int) $ramo['gruppo'] . '?corso=' . $id . '" class="nav-link nav-corso-voce' . $voce('/gruppi') . '">Il mio gruppo</a>';
            }

            $ramoHtml .= '</div>';
        }
        ?>
        <nav class="sidebar-nav">
            <?php /* Il supervisore (30/10) ha «Corsi» (i corsi in bozza), «Gestione
                     corsi», «Impostazioni» e «Profilo»: niente catalogo, agenda,
                     incontri e certificati, che non sono suoi. */ ?>
            <?php $supervisore = Auth::hasRole('supervisore'); ?>
            <?php if (Auth::hasRole('admin', 'supervisore', 'tutor', 'assistente')): ?>
                <a href="/" class="nav-link<?= $voce('/') ?>">Corsi</a>
                <?= $ramoHtml ?>
            <?php else: ?>
                <a href="/" class="nav-link<?= $voce('/') ?>">I miei corsi</a>
                <?= $ramoHtml ?>
                <a href="/catalogo" class="nav-link<?= $voce('/catalogo') ?>">Esplora corsi</a>
            <?php endif; ?>
            <?php if (Auth::canAny('report.view', 'report.view_assigned')): ?>
                <a href="/reports" class="nav-link<?= $voce('/reports') ?>">Report</a>
            <?php endif; ?>
            <?php /* La voce «Bacheche» (06/11, rinominata il 13/11) non c'e' piu'
                     dal 13/11 (Alessandro): il supervisore, che legge tutti i
                     corsi, arriva alla bacheca di ognuno dal ramo del corso, come
                     l'Amministratore, e le proposte da valutare le vede in «Corsi»
                     e nel ramo. */ ?>
            <?php if (Auth::can('question.answer')): ?>
                <?php
                /* Le domande degli studenti (07/10), con il numero di quelle in
                   attesa: si vede che ce ne sono senza aprire la pagina. */
                $inAttesa = \App\Models\QuestionModel::pendingCount((int) Auth::id(), true);
                ?>
                <a href="/domande" class="nav-link<?= $voce('/domande') ?>">Domande<?php if ($inAttesa > 0): ?>
                    <span class="nav-conteggio"><?= $inAttesa ?><span class="sr-only"> in attesa</span></span><?php endif; ?></a>
            <?php endif; ?>
            <?php /* L'Agenda sta sopra a «Sessioni live» perche' risponde a
                     una domanda piu' frequente — «che cosa mi aspetta» — e
                     perche' le sessioni sono una delle cose che contiene.
                     Restano due voci: «Sessioni live» e' il posto dove lo
                     staff le crea e le modifica, l'agenda e' il posto dove
                     si guardano. */ ?>
            <?php /* All'assistente solo con l'interruttore «Incontri e aperture
                     moduli» acceso (27/11, Alessandro): spento, l'Agenda e' vuota. */ ?>
            <?php if (!$supervisore && (!Auth::hasRole('assistente') || Auth::can('live.view_assigned'))): ?>
                <a href="/agenda" class="nav-link<?= $voce('/agenda') ?>">Agenda</a>
            <?php endif; ?>
            <?php /* All'assistente solo con l'interruttore «Incontri» acceso (26/10). */ ?>
            <?php if (!$supervisore && (!Auth::hasRole('assistente') || Auth::can('live.view_assigned'))): ?>
                <a href="/live" class="nav-link<?= $voce('/live') ?>">Sessioni live</a>
            <?php endif; ?>
            <?php if (!$supervisore): ?>
                <a href="/certificates" class="nav-link<?= $voce('/certificates') ?>">Attestati</a>
            <?php endif; ?>
            <a href="/profilo" class="nav-link<?= $voce('/profilo') ?>">Profilo</a>

            <?php if (Auth::canAny('user.manage', 'student.manage', 'group.manage', 'group.manage_own', 'course.create', 'course.edit', 'course.delete', 'settings.manage') || Auth::hasRole('admin')): ?>
                <span class="nav-section">Amministrazione</span>

                <?php if (Auth::canAny('course.create', 'course.edit', 'course.delete')): ?>
                    <a href="/admin/courses" class="nav-link<?= $voce('/admin/courses') ?>">Gestione corsi</a>
                <?php endif; ?>
                <?php if (Auth::canAny('group.manage', 'group.manage_own')): ?>
                    <a href="/admin/groups" class="nav-link<?= $voce('/admin/groups') ?>">Gruppi</a>
                <?php endif; ?>
                <?php if (Auth::canAny('user.manage', 'student.manage')): ?>
                    <a href="/admin/users" class="nav-link<?= $voce('/admin/users') ?>">Utenti</a>
                <?php endif; ?>
                <?php /* Cinque pagine di configurazione sotto una voce sola: si
                         toccano una volta e poi quasi mai, e una voce si guadagna
                         il posto nel menu solo se e' un luogo dove si torna in
                         giorni diversi (Sezione 4). Corsi, gruppi e utenti restano
                         fuori: quelli sono il lavoro quotidiano.

                         L'evidenziazione e' per prefisso, quindi la voce resta
                         accesa dentro ogni /admin/settings/... ; la pagina dei
                         permessi vive altrove e va aggiunta a mano. */ ?>
                <?php if (Auth::can('settings.manage') || Auth::hasRole('admin') || $supervisore): ?>
                    <?php $inImpostazioni = $voce('/admin/settings') !== '' || $voce('/admin/permissions') !== ''; ?>
                    <?php
                    /* Quanti comandi pianificati sono fermi o mai partiti
                       (17/11), solo all'Amministratore: un cron fermo non
                       se ne lamenta da solo. */
                    $comandiFermi = Auth::can('settings.manage')
                        ? \App\Core\ComandiPianificati::daControllare(static fn (string $k): ?string => \App\Core\Settings::get($k), time(),
                            \App\Core\Sorveglianza::stato() === \App\Core\Sorveglianza::ATTIVA)
                        : 0;
                    // Le richieste di cancellazione dei dati (18/11): nel
                    // menu un numero solo, la somma; quale riquadro lo
                    // dice il punto esclamativo dentro Impostazioni.
                    $richiestePrivacy = Auth::can('settings.manage') ? \App\Models\PrivacyModel::contaRichieste() : 0;
                    $daGuardare = $comandiFermi + $richiestePrivacy;
                    ?>
                    <a href="/admin/settings"
                       class="nav-link<?= $inImpostazioni ? ' nav-link-active" aria-current="page' : '' ?>">Impostazioni<?php if ($daGuardare > 0): ?>
                        <span class="nav-conteggio"><?= $daGuardare ?><span class="sr-only"> <?= $daGuardare === 1 ? 'cosa da controllare' : 'cose da controllare' ?></span></span><?php endif; ?></a>
                <?php endif; ?>
            <?php endif; ?>
        </nav>

        <?php /* «Dona» (07/12, Alessandro, variante B): solo per gli
                 studenti, in fondo al menu, sopra il nome. Porta alla pagina
                 di Stripe, in una nuova scheda (`App\Core\Donazioni`). */ ?>
        <?php if (Donazioni::perChiGuarda()): ?>
            <div class="dona-menu">
                <a class="btn btn-secondary btn-block btn-con-icona" href="<?= htmlspecialchars(Donazioni::link()) ?>"
                   target="_blank" rel="noopener noreferrer">Dona<?= Icona::svg('heart-fill', 'icona-cuore') ?><span class="sr-only"> (si apre in una nuova scheda)</span></a>
            </div>
        <?php endif; ?>

        <div class="sidebar-footer">
            <a class="sidebar-user" href="/profilo">
                <?php if (Auth::avatar() !== null): ?>
                    <img class="avatar avatar-sm" src="/utenti/<?= (int) Auth::id() ?>/immagine" alt="">
                <?php else: ?>
                    <span class="avatar avatar-sm avatar-placeholder" aria-hidden="true">
                        <?= htmlspecialchars(mb_strtoupper(mb_substr(Auth::name() ?? '?', 0, 1))) ?>
                    </span>
                <?php endif; ?>
                <span class="user-name"><?= htmlspecialchars(Auth::name() ?? '') ?></span>
            </a>
            <form action="/logout" method="post">
    <?= Csrf::field() ?>
                <button type="submit" class="link-btn">Esci</button>
            </form>
        </div>
    </aside>
    <?php endif; ?>

    <?php
    /*
     * Il saluto dopo l'accesso (08/10): «Che bello rivederti, Marta! 🌸»,
     * sulla prima pagina, una volta sola, solo agli studenti (lo prepara
     * AuthController::login). Compare e sparisce da solo in 5 secondi, con
     * un'animazione di solo stile: funziona anche senza JavaScript. E' un
     * `role="status"`, quindi un lettore di schermo lo legge una volta senza
     * interrompere; non si clicca e non copre niente che si debba toccare.
     * Il fiore e' decorativo, `aria-hidden`: letto, sarebbe «fiore di
     * ciliegio» in coda al saluto.
     * Al telefono (30/10, Alessandro, A1) sta nella barra in alto, accanto
     * al menu, senza riquadro: sospeso sopra la pagina copriva il titolo e
     * il primo corso. `saluto-testo` lo tiene centrato nella barra anche su
     * due righe.
     */
    $saluto = $_SESSION['saluto'] ?? null;
    unset($_SESSION['saluto']);
    ?>
    <?php if (is_string($saluto) && $saluto !== ''): ?>
        <div class="saluto" role="status"><span class="saluto-testo">Che bello rivederti, <?= htmlspecialchars($saluto) ?>! <span aria-hidden="true">🌸</span></span></div>
    <?php endif; ?>

    <main class="main-content">
        <?php if ($senzaMenu): ?>
            <?php /* Dentro l'area principale: ne prende i margini, cosi' logo ed
                     «Esci» stanno allineati al video su ogni schermo. */ ?>
            <header class="testa-senza-menu">
                <span class="sidebar-brand">
                    <img src="<?= htmlspecialchars(App\Core\Marchio::logoUrl()) ?>" alt="" width="26" height="26" class="brand-icon">
                    <?= htmlspecialchars(App\Core\Marchio::nomeBarra()) ?>
                </span>
                <form action="/logout" method="post">
                    <?= Csrf::field() ?>
                    <button type="submit" class="link-btn">Esci</button>
                </form>
            </header>
        <?php endif; ?>
        <?php /* Il contenuto in un involucro, e sotto la riga del programma:
                 l'area principale e' una colonna alta almeno quanto lo
                 schermo (07/12). Dentro l'involucro i margini si comportano
                 come prima. */ ?>
        <div class="contenuto-pagina">
            <?= $content ?>
        </div>
        <?php require __DIR__ . '/piede.php'; ?>
    </main>
</div>
<?php /* «Annulla» che rimette i valori salvati (14/10): contatori, editor e pannelli. */ ?>
<script src="<?= App\Core\Risorsa::url('/assets/js/annulla.js') ?>" defer></script>
<?php /* Le tendine (Esc e un tocco fuori le chiudono) e «Ordina per» nelle
         schede delle tabelle al telefono (30/10), su ogni pagina. */ ?>
<script src="<?= App\Core\Risorsa::url('/assets/js/dropdown.js') ?>" defer></script>
<script src="<?= App\Core\Risorsa::url('/assets/js/schede-ordina.js') ?>" defer></script>
<?php /* «Hai modifiche non salvate. Uscire comunque?» (14/12). */ ?>
<script src="<?= App\Core\Risorsa::url('/assets/js/modifiche-non-salvate.js') ?>" defer></script>
<?php /* Il pulsante premuto aspetta e non si preme due volte (14/12). */ ?>
<script src="<?= App\Core\Risorsa::url('/assets/js/invio-in-corso.js') ?>" defer></script>
<?php /* L'immagine scelta si vede prima di salvarla (14/12). */ ?>
<script src="<?= App\Core\Risorsa::url('/assets/js/anteprima-immagine.js') ?>" defer></script>
<?php /* Nome ed «Esci» in basso a sinistra: su una riga se ci stanno (19/11). */ ?>
<script src="<?= App\Core\Risorsa::url('/assets/js/piede-barra.js') ?>" defer></script>
</body>
</html>
