<?php

declare(strict_types=1);

use App\Core\Ritorno;
use App\Auth\CourseRights;
use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\Icona;
use App\Core\VideoPoster;
use App\Core\FileType;
use App\Controllers\H5PController;
use App\Core\LezioneH5P;
use App\Core\VideoEmbed;

/** @var array $lesson */
/** @var array $module */
/** @var array $course */
/** @var array $materials */
/** @var array $h5p i contenuti H5P della lezione (23/10) */
/** @var bool $completed */
/** @var array{comando: string, indirizzo: string, frase: ?string}|null $passoDopo il passo dopo, per lo studente a lezione completata (15/12) */
/** @var array $liveSessions */
/** @var int|null $riprendiDa secondo da cui riprendere, null se non c'e' niente da riprendere */

/**
 * «12:04» invece di «724 secondi»: e' il numero che si legge sulla barra del
 * player, ed e' l'unico che aiuta a decidere se riprendere.
 */
$minutoSecondo = static function (int $secondi): string {
    return sprintf('%d:%02d', intdiv($secondi, 60), $secondi % 60);
};
?>
<div class="page-header">
    <a href="/courses/<?= (int) $course['id'] ?>" class="back-link">
        <?php /* Solo il titolo del corso, la pagina a cui torna (17/11). */ ?>
        <span class="back-link-testo"><?= htmlspecialchars($course['title']) ?></span>
    </a>
    <div class="lesson-title-riga">
        <h1 class="lesson-title"><?= htmlspecialchars($lesson['title']) ?></h1>
        <?php /* Lo stato sta accanto al titolo, dove si guarda per prima cosa;
                 il pulsante per segnarla resta in fondo, perche' e' un'azione
                 che si compie dopo aver letto o guardato. Fuori dall'h1
                 (23/11): non e' parte del titolo. */ ?>
        <?php if (Auth::hasRole('studente') && $completed): ?>
            <span class="badge badge-muted lesson-done">
                <?= Icona::svg('check-circle-fill', 'lesson-done-check') ?> Lezione completata
            </span>
        <?php endif; ?>
    </div>
</div>

<?php if (CourseRights::canEdit((int) $course['id'])): ?>
    <p><a href="<?= htmlspecialchars(Ritorno::link('/lessons/' . (int) $lesson['id'] . '/edit', 'lezione', (int) $lesson['id'])) ?>" class="btn btn-primary btn-con-icona"><?= Icona::svg('pencil') ?>Modifica lezione</a></p>
<?php endif; ?>

<?php
// La copertina e' il modo normale di presentare un video, qualunque sia il
// provider: senza, due lezioni affiancate avrebbero un aspetto diverso per
// una ragione tecnica che allo studente non dice niente.
$conVideo = $lesson['video_provider'] !== 'none';

// Lo sblocco del pulsante "completata" e' un'altra cosa (regola didattica,
// non presentazione): dal 27/10 (Alessandro) ogni lezione con il video
// aspetta che lo studente lo avvii, anche con testo, allegati o esercizi;
// con gli esercizi ci vogliono tutte e due le cose. Fino al 27/10 valeva
// solo per le lezioni con il solo video. La frase sotto il pulsante la
// compone lesson-completa.js.

// I contenuti H5P (23/10): ognuno al posto del suo segnaposto nel testo,
// quelli non messi dopo il testo. Lo studente li deve usare tutti per
// segnare la lezione come completata (h5p-lezione.js).
$h5pPerId = [];

foreach ($h5p as $c) {
    $h5pPerId[(int) $c['id']] = $c;
}

$esercizio = static function (int $id) use ($h5pPerId): string {
    $c = $h5pPerId[$id];
    $titolo = trim((string) $c['h5p_title']) !== '' ? (string) $c['h5p_title'] : (string) $c['h5p_file'];

    return '<figure class="lezione-h5p" data-lezione-h5p'
        . ' data-percorso="' . htmlspecialchars(H5PController::percorsoLezione($c)) . '"'
        . ' data-titolo="' . htmlspecialchars('Esercizio interattivo: ' . $titolo) . '">'
        . '<div class="h5p-contenitore"></div>'
        . '<noscript><p class="empty-state">Per usare questo esercizio serve JavaScript attivo nel browser.</p></noscript>'
        // Vuota e nascosta: serve solo a dire che l'esercizio non si carica
        // (h5p-lezione.js). La scritta «non dà una valutazione» e' stata
        // tolta il 02/01/2027 (Alessandro): confondeva e basta.
        . '<figcaption class="lezione-h5p-nota" hidden></figcaption>'
        . '</figure>';
};

$composto = LezioneH5P::componi($lesson['content_html'] ?? null, array_keys($h5pPerId), $esercizio);
$testoLezione = $composto['html'];

foreach (LezioneH5P::dopoIlTesto($h5p, $composto['messi']) as $c) {
    $testoLezione .= $esercizio((int) $c['id']);
}

$iframe = VideoEmbed::isIframeProvider((string) $lesson['video_provider']);
$embed = VideoEmbed::render($lesson['video_provider'], $lesson['video_ref'], (int) $lesson['id'], $conVideo);
?>
<?php if ($embed !== ''): ?>
    <div class="lesson-video" id="lesson-video"
         data-lesson="<?= (int) $lesson['id'] ?>"
         data-attende-avvio>

        <?php /* Nascosta nell'HTML e scoperta dal JavaScript: senza, la
                 copertina resterebbe li' davanti a un player che nessuno puo'
                 avviare. */ ?>
        <div class="video-start" data-avvio hidden>
            <?= VideoPoster::svg((int) $lesson['id'], (string) $lesson['title']) ?>
            <?php /* I due pulsanti stanno sulla copertina che c'e' gia': niente
                     interfaccia nuova, e nessun salto a sorpresa dentro il video.
                     Compaiono in coppia solo se c'e' davvero qualcosa da
                     riprendere — la decisione la prende il server, non questa
                     vista. */ ?>
            <?php /* Con due scelte niente cerchio del play: e' un pulsante
                     solo insieme all'etichetta, ma all'occhio ne sembrano due,
                     e accanto a "Guarda dall'inizio" faceva tre comandi per due
                     azioni. Qui le due scelte hanno la stessa forma, perche'
                     sono la stessa cosa — far partire il video — e cambia
                     solo da dove. */ ?>
            <?php if ($riprendiDa !== null): ?>
                <div class="video-start-choices">
                    <button type="button" class="video-start-pill" data-avvia data-da="<?= (int) $riprendiDa ?>">
                        <span class="video-start-pill-icon" aria-hidden="true">&#9654;</span>
                        Riprendi da <?= htmlspecialchars($minutoSecondo($riprendiDa)) ?>
                    </button>
                    <button type="button" class="video-start-pill" data-avvia data-da="0">
                        <span class="video-start-pill-icon" aria-hidden="true">&#9654;</span>
                        Guarda dall'inizio
                    </button>
                </div>
            <?php else: ?>
                <button type="button" class="video-start-button" data-avvia data-da="0">
                    <span class="video-start-icon" aria-hidden="true">&#9654;</span>
                    <span class="video-start-label">Guarda la lezione</span>
                </button>
            <?php endif; ?>
        </div>

        <?= $embed ?>

        <?php if ($iframe): ?>
            <?php /* Senza JavaScript l'iframe qui sopra resta senza indirizzo:
                     qui c'e' lo stesso player, caricato subito. I video sul
                     nostro server non ne hanno bisogno, il loro src c'e'
                     sempre. */ ?>
            <noscript>
                <?= VideoEmbed::render($lesson['video_provider'], $lesson['video_ref'], (int) $lesson['id']) ?>
            </noscript>
        <?php endif; ?>

        <p class="lesson-video-actions">
            <button type="button" class="btn btn-secondary" data-focus-enter hidden>
                Senza distrazioni
            </button>
        </p>

        <button type="button" class="btn lesson-focus-exit" data-focus-exit hidden>
            &times; Torna alla lezione
        </button>
    </div>
<?php endif; ?>

<?php if (!empty($liveSessions)): ?>
    <section class="live-sessions-box riquadro riquadro-filo">
        <h2>Incontri dal vivo di questo modulo</h2>

        <ul class="live-session-list">
            <?php foreach ($liveSessions as $session): ?>
                <?php
                $inizio = new DateTimeImmutable((string) $session['starts_at']);
                $fine = new DateTimeImmutable((string) $session['ends_at']);
                // Calcolato dal database, non qui: server e MySQL possono
                // stare su fusi diversi.
                $apribile = (bool) $session['joinable'];
                $iniziato = (bool) $session['started'];
                $link = (string) ($session['meet_link'] ?? '');
                ?>
                <li>
                    <span class="live-session-info">
                        <span class="live-session-title"><?= htmlspecialchars((string) $session['title']) ?></span>
                        <span class="nota">
                            <?= htmlspecialchars($inizio->format('d/m/Y')) ?>,
                            <?= htmlspecialchars($inizio->format('H:i')) ?>–<?= htmlspecialchars($fine->format('H:i')) ?>
                            <?= $iniziato ? ' · in corso' : ($apribile ? ' · si può entrare' : '') ?>
                        </span>
                    </span>

                    <?php if ($link === ''): ?>
                        <span class="nota">Link non ancora disponibile</span>
                    <?php elseif ($apribile): ?>
                        <?php /* Si passa da /live/{id}/join, non dritti a Meet: e' li'
                                 che l'ingresso viene registrato fra le presenze. Da qui
                                 si entrava senza lasciare traccia, e chi seguiva gli
                                 incontri dalla lezione risultava sempre assente.

                                 La riunione si apre in una seconda scheda: chiudendo
                                 Meet la lezione e' ancora li' dov'era. Nella stessa
                                 scheda il ritorno dipenderebbe dal tasto Indietro, che
                                 rimanderebbe dentro la riunione passando di nuovo per
                                 il reindirizzo. */ ?>
                        <a class="btn btn-primary live-session-join"
                           href="/live/<?= (int) $session['id'] ?>/join"
                           target="_blank" rel="noopener">Entra nella riunione</a>
                    <?php else: ?>
                        <span class="nota">Si entra da 15 minuti prima</span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php if ($testoLezione !== ''): ?>
    <div class="lesson-content"><?= $testoLezione ?></div>
<?php endif; ?>

<?php if (!empty($materials)): ?>
    <section class="materials-section">
        <h2 class="sottotitolo">Materiali</h2>
        <ul class="material-list">
            <?php foreach ($materials as $material): ?>
                <?php $extension = pathinfo((string) $material['file_name'], PATHINFO_EXTENSION); ?>
                <li>
                    <span class="file-icon file-icon-<?= FileType::family($extension) ?>" aria-hidden="true">
                        <?= htmlspecialchars(FileType::badge($extension)) ?>
                    </span>
                    <span class="material-info">
                        <a class="material-name" href="/materials/<?= (int) $material['id'] ?>/download">
                            <?= htmlspecialchars($material['file_name']) ?>
                        </a>
                        <span class="nota-piccola">
                            <?= htmlspecialchars(FileType::label($extension)) ?> ·
                            <?= FileType::humanSize((int) $material['file_size_bytes']) ?>
                        </span>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php if (Auth::hasRole('studente') && !$completed): ?>
    <?php /* Il pulsante e' abilitato nell'HTML e lo disabilita il JavaScript:
             se il JavaScript non c'e' o qualcosa va storto, lo studente puo'
             comunque concludere la lezione. Uno bloccato e' un danno vero;
             uno che segna senza aver premuto play e' un fastidio. */ ?>
    <form action="/lessons/<?= (int) $lesson['id'] ?>/complete" method="post" class="comando-con-frase">
        <?= Csrf::field() ?>
        <button type="submit" class="btn btn-primary" data-completa>Segna come completata</button>
        <?php /* La frase la scrive lesson-completa.js, con quello che
                 manca: «Guarda il video», «fai l'esercizio», o tutti e due.
                 Sotto il pulsante, non di fianco (02/01/2027, Alessandro). */ ?>
        <p class="form-hint" data-avviso-completa role="status" hidden></p>
    </form>
<?php endif; ?>

<?php if ($passoDopo !== null): ?>
    <?php /* Il passo dopo, al posto di «Segna come completata» (15/12):
             solo un pulsante, mai un passaggio automatico. */ ?>
    <div class="passo-dopo" id="passo-dopo">
        <?php if ($passoDopo['frase'] !== null): ?>
            <p class="form-hint"><?= htmlspecialchars($passoDopo['frase']) ?></p>
        <?php endif; ?>
        <a href="<?= htmlspecialchars($passoDopo['indirizzo']) ?>" class="btn btn-primary"><?= htmlspecialchars($passoDopo['comando']) ?></a>
    </div>
<?php endif; ?>

<?php if ($embed !== '' || $h5p !== []): ?>
    <script src="<?= App\Core\Risorsa::url('/assets/js/lesson-completa.js') ?>"></script>
<?php endif; ?>

<?php if ($embed !== ''): ?>
    <?php /* Prima quello del video: e' lui a sapere se davanti c'e' la
             copertina, e il secondo se ne serve per decidere quando mostrare
             il pulsante della modalita' senza distrazioni. */ ?>
    <script src="<?= App\Core\Risorsa::url('/assets/js/lesson-video.js') ?>"></script>
    <script src="<?= App\Core\Risorsa::url('/assets/js/lesson-focus.js') ?>"></script>

    <?php /* La tracciatura riguarda solo chi sta seguendo il corso: lo staff
             guarda i video per lavoro, e quel tempo non e' didattica di
             nessuno. Il controller lo rifiuterebbe comunque, ma non c'e'
             ragione di far partire lo script e le sue richieste. */ ?>
    <?php if (Auth::hasRole('studente')): ?>
        <script src="<?= App\Core\Risorsa::url('/assets/vendor/playerjs/player.min.js') ?>"></script>
        <script src="<?= App\Core\Risorsa::url('/assets/js/lesson-tracking.js') ?>"
                data-lezione="<?= (int) $lesson['id'] ?>"
                data-token="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES) ?>"></script>
    <?php endif; ?>
<?php endif; ?>

<?php if ($h5p !== []): ?>
    <script src="<?= App\Core\Risorsa::url('/assets/h5p/main.bundle.js') ?>"></script>
    <script src="<?= App\Core\Risorsa::url('/assets/js/h5p-lezione.js') ?>"></script>
<?php endif; ?>
