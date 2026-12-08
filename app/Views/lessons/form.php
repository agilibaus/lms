<?php

declare(strict_types=1);

use App\Core\Ritorno;
use App\Models\CourseModel;
use App\Controllers\LessonController;
use App\Core\Csrf;
use App\Core\Icona;
use App\Core\FileType;
use App\Core\H5P;
use App\Core\LezioneH5P;
use App\Core\OrphanFiles;
use App\Core\Upload;

/** @var array $module */
/** @var array|null $lesson */
/** @var array $materials */
/** @var array $h5p i contenuti H5P della lezione (23/10) */
/** @var array|null $precompilata i campi di una lezione nuova non creata, perche' un materiale non andava (20/11) */
$h5p ??= [];
$isEdit = $lesson !== null;
// I valori dei campi: quelli della lezione, o quelli appena scritti per una
// lezione nuova che non si e' potuta creare.
$valori = $lesson ?? ($precompilata ?? []);
// L'id della lezione, 0 quando si sta creando: la vista serve a entrambe le cose,
// e la riga esiste solo nel secondo caso.
$lessonId = (int) ($lesson['id'] ?? 0);
$action = $isEdit ? '/lessons/' . $lessonId : '/modules/' . $module['id'] . '/lessons';
$provider = $valori['video_provider'] ?? 'none';
?>
<div class="page-header">
    <?php /* Il titolo del corso, come nelle altre pagine che tornano al corso (17/11). */ ?>
    <?php $corsoDellaLezione = CourseModel::find((int) $module['course_id']); ?>
    <?php
    /* Da «Modifica lezione» sulla lezione si torna alla lezione (17/11). */
    [$indietro, $testoIndietro] = Ritorno::indietro($_GET, [
        'lezione' => static fn (int $id): ?string => $lesson !== null && $id === (int) $lesson['id'] ? (string) $lesson['title'] : null,
    ], '/courses/' . (int) $module['course_id'], (string) ($corsoDellaLezione['title'] ?? 'Corso'));
    ?>
    <a href="<?= htmlspecialchars($indietro) ?>" class="back-link"><span class="back-link-testo"><?= htmlspecialchars($testoIndietro) ?></span></a>
    <h1><?= $isEdit ? 'Modifica lezione' : 'Nuova lezione' ?> &mdash; <?= htmlspecialchars($module['title']) ?></h1>
</div>

<?php if (!empty($_SESSION['flash_info'])): ?>
    <div class="alert alert-info"><?= htmlspecialchars($_SESSION['flash_info']) ?></div>
    <?php unset($_SESSION['flash_info']); ?>
<?php endif; ?>

<?php if (!empty($_SESSION['flash_success'])): ?>
    <div class="alert alert-success"><?= htmlspecialchars($_SESSION['flash_success']) ?></div>
    <?php unset($_SESSION['flash_success']); ?>
<?php endif; ?>

<?php if (!empty($_SESSION['flash_error'])): ?>
    <div class="alert alert-error"><?= htmlspecialchars($_SESSION['flash_error']) ?></div>
    <?php unset($_SESSION['flash_error']); ?>
<?php endif; ?>

<form action="<?= htmlspecialchars($action) ?>" method="post" enctype="multipart/form-data" class="stacked-form lesson-form">
    <?= Csrf::field() ?>
    <label for="title">Titolo</label>
    <input type="text" id="title" name="title" required maxlength="<?= App\Controllers\LessonController::MAX_TITOLO ?>" value="<?= htmlspecialchars($valori['title'] ?? '') ?>">

    <label for="content_html">Contenuto della lezione</label>
    <textarea id="content_html" name="content_html" rows="18"><?= htmlspecialchars($valori['content_html'] ?? '') ?></textarea>
    <p class="form-hint">
        Testo formattato, elenchi, tabelle, immagini e video incorporati da YouTube o Vimeo
        (pulsante <em>Inserisci &rarr; Media</em>).
        <?php if (!$isEdit): ?>
            Le immagini si possono caricare dopo aver creato la lezione.
        <?php endif; ?>
        I documenti da scaricare (PDF e altri) si aggiungono più in basso, tra i materiali;
        gli esercizi H5P in «Contenuti interattivi H5P», e si mettono nel testo con
        <em>Esercizio H5P</em> nella barra dell'editor.
    </p>

    <label for="duration_seconds">Durata (secondi)</label>
    <input type="number" id="duration_seconds" name="duration_seconds" min="0"
           value="<?= (int) ($valori['duration_seconds'] ?? 0) ?>">

    <fieldset class="video-fieldset">
        <legend>Video</legend>

        <label for="video_provider">Provider</label>
        <select id="video_provider" name="video_provider"
                onchange="document.querySelectorAll('.video-provider-fields').forEach(function (el) { el.hidden = el.dataset.provider !== this.value; }, this)">
            <option value="none" <?= $provider === 'none' ? 'selected' : '' ?>>Nessuno</option>
            <option value="bunny" <?= $provider === 'bunny' ? 'selected' : '' ?>>Bunny Stream</option>
            <option value="cloudflare" <?= $provider === 'cloudflare' ? 'selected' : '' ?>>Cloudflare Stream</option>
            <option value="self_hosted" <?= $provider === 'self_hosted' ? 'selected' : '' ?>>Self-hosted (upload)</option>
        </select>

        <?php /* Un nome diverso per ciascun provider. Con lo stesso nome i due
                 campi partivano tutti e due — `hidden` nasconde, non esclude
                 dall'invio — e vinceva l'ultimo, cioe' quello vuoto: l'ID
                 scritto qui sopra non arrivava mai al salvataggio. */ ?>
        <div class="video-provider-fields" data-provider="bunny" <?= $provider !== 'bunny' ? 'hidden' : '' ?>>
            <label for="video_ref_bunny">ID video Bunny Stream</label>
            <input type="text" id="video_ref_bunny" name="video_ref_bunny"
                   value="<?= $provider === 'bunny' ? htmlspecialchars($valori['video_ref'] ?? '') : '' ?>">
        </div>

        <div class="video-provider-fields" data-provider="cloudflare" <?= $provider !== 'cloudflare' ? 'hidden' : '' ?>>
            <label for="video_ref_cf">ID video Cloudflare Stream</label>
            <input type="text" id="video_ref_cf" name="video_ref_cloudflare"
                   value="<?= $provider === 'cloudflare' ? htmlspecialchars($valori['video_ref'] ?? '') : '' ?>">
        </div>

        <div class="video-provider-fields" data-provider="self_hosted" <?= $provider !== 'self_hosted' ? 'hidden' : '' ?>>
            <p class="form-hint">Sconsigliato in produzione: preferisci Bunny/Cloudflare Stream per non appesantire il server.</p>
            <?php if ($isEdit && $provider === 'self_hosted' && !empty($lesson['video_ref'])): ?>
                <p class="form-hint">
                    Video attuale: <code><?= htmlspecialchars($lesson['video_ref']) ?></code> —
                    per toglierlo vedi "Video caricato sul server", sotto il pulsante Salva.
                </p>
            <?php endif; ?>
            <?php
            // Il limite vero e' il piu' basso fra quello della piattaforma e
            // quello del php.ini: annunciarne 500 MB su un server che ne
            // accetta 8 significa far perdere tempo a chi carica.
            $limiteIni = Upload::iniLimitBytes();
            $limiteApp = LessonController::VIDEO_MAX_BYTES;
            $limite = min($limiteIni, $limiteApp);
            ?>
            <label for="video_file">
                Carica file video (mp4/webm/mov/m4v, max <?= htmlspecialchars(FileType::humanSize($limite)) ?>)
            </label>
            <input type="file" id="video_file" name="video_file" accept="video/*">
            <?php if ($limiteIni < $limiteApp): ?>
                <p class="form-hint">
                    Il limite lo impone la configurazione di PHP
                    (<code>upload_max_filesize</code> e <code>post_max_size</code> nel php.ini),
                    non la piattaforma, che accetterebbe fino a
                    <?= htmlspecialchars(FileType::humanSize($limiteApp)) ?>.
                </p>
            <?php endif; ?>
        </div>
    </fieldset>

    <?php
    /* I contenuti H5P della lezione (23/10). Aggiunte e sostituzioni
       viaggiano con questo modulo e si fanno al «Salva», dopo il testo: chi
       carica un esercizio e poi lo mette nel testo non perde niente.
       «Elimina» invece appartiene a un modulo suo, piu' in basso
       (l'attributo `form`): un pulsante di invio qui dentro, prima di
       «Salva», sarebbe quello che parte premendo Invio nel titolo. */
    $nelTesto = LezioneH5P::segnaposti($lesson['content_html'] ?? null);
    ?>
    <fieldset class="video-fieldset h5p-lezione-fieldset" id="contenuti-h5p">
        <legend>Contenuti interattivi H5P</legend>

        <?php if ($h5p !== []): ?>
            <ul class="h5p-lezione-elenco">
                <?php foreach ($h5p as $c): ?>
                    <?php $cid = (int) $c['id']; ?>
                    <li>
                        <span class="h5p-lezione-nome"><?= htmlspecialchars((string) $c['h5p_file']) ?></span>
                        <span class="form-hint">
                            <?= htmlspecialchars(H5P::nome((string) $c['h5p_library'])) ?>
                            · <?= in_array($cid, $nelTesto, true) ? 'nel testo' : 'dopo il testo' ?>
                        </span>
                        <span class="h5p-lezione-comandi">
                            <?php /* Il campo del file c'e', ma si vede come «Sostituisci»:
                                     la sua etichetta apre la scelta del file. */ ?>
                            <input type="file" id="h5p-sostituisci-<?= $cid ?>" name="h5p_sostituisci[<?= $cid ?>]" accept=".h5p"
                                   class="sr-only h5p-lezione-file" aria-describedby="h5p-scelto-<?= $cid ?>">
                            <label for="h5p-sostituisci-<?= $cid ?>" class="h5p-lezione-sostituisci">Sostituisci<span class="sr-only"> <?= htmlspecialchars((string) $c['h5p_file']) ?></span></label>
                            <?php /* Come il video (29/10): toglie il contenuto dalla
                                     lezione, i suoi file restano sul server. */ ?>
                            <button type="submit" form="h5p-elimina-<?= $cid ?>" class="link-btn comando-con-icona"><?= Icona::svg('x-circle') ?>Rimuovi dalla lezione</button>
                        </span>
                        <span class="form-hint h5p-lezione-scelto" id="h5p-scelto-<?= $cid ?>" data-h5p-scelto hidden></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <label for="h5p_nuovi">Aggiungi un contenuto .h5p</label>
        <input type="file" id="h5p_nuovi" name="h5p_nuovi[]" accept=".h5p" multiple>
        <p class="form-hint">
            Qualunque contenuto H5P creato con Lumi, anche più d'uno: si carica con «<?= $isEdit ? 'Salva' : 'Crea lezione' ?>».
            Per metterlo nel testo usa <em>Esercizio H5P</em> nella barra dell'editor; se non lo metti, compare dopo il testo.
            Lo studente deve usare tutti gli esercizi per segnare la lezione come completata.
            Il punteggio non viene salvato: un esercizio che deve contare va caricato come questionario del modulo.
        </p>
    </fieldset>

    <?php /* I materiali alla creazione (20/11, Alessandro, variante C): un
             riquadro come quello degli esercizi H5P, e i file partono con
             «Crea lezione». Se uno non va la lezione non si crea, e la pagina
             torna compilata. Nella modifica i materiali hanno la loro sezione
             sotto il modulo, con l'elenco, l'ordine e «Carica». */ ?>
    <?php if (!$isEdit): ?>
        <fieldset class="video-fieldset materiali-nuovi-fieldset" id="materiali-nuovi">
            <legend>Materiali scaricabili</legend>
            <label for="materials">Aggiungi materiali</label>
            <input type="file" id="materials" name="materials[]" multiple>
            <p class="form-hint">
                PDF, documenti, presentazioni, fogli di calcolo, audio e archivi &mdash; max 50&nbsp;MB ciascuno.
                Si caricano con «Crea lezione»; l'ordine si cambia poi dalla modifica.
            </p>
        </fieldset>
    <?php endif; ?>

    <?php /* «Annulla» accanto a «Crea lezione» e a «Salva» (14/10, Alessandro:
             ovunque si crea o si salva): non salva niente e riporta al corso,
             alla scheda del modulo della lezione. */ ?>
    <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Salva' : 'Crea lezione' ?></button>
        <a href="/courses/<?= (int) $module['course_id'] ?>#modulo-<?= (int) $module['id'] ?>" class="btn btn-secondary">Annulla</a>
    </div>
</form>

<?php foreach ($h5p as $c): ?>
    <form id="h5p-elimina-<?= (int) $c['id'] ?>" action="/lessons/<?= $lessonId ?>/h5p/<?= (int) $c['id'] ?>/delete" method="post"
          data-h5p-elimina="<?= htmlspecialchars((string) $c['h5p_file']) ?>" hidden>
        <?= Csrf::field() ?>
    </form>
<?php endforeach; ?>

<?php if ($isEdit && $provider !== 'none'): ?>
    <?php /* Il rendiconto si raggiunge da qui e non dal menu: riguarda una
             lezione, e la lezione è questa. */ ?>
    <p class="form-hint">
        <a href="/lessons/<?= $lessonId ?>/fruizione">Fruizione del video</a> &mdash;
        quanta parte del video ha guardato ciascuno studente, con lo scarico in CSV e XLSX.
    </p>
<?php endif; ?>

<?php if ($isEdit && $provider === 'self_hosted' && !empty($lesson['video_ref'])): ?>
    <?php /* Moduli a parte, non pulsanti dentro quello principale: li' il
             primo pulsante di invio sarebbe stato uno di questi, e premere
             Invio in un campo di testo avrebbe tolto il video invece di
             salvare. */ ?>
    <section class="card video-actions">
        <h2 class="sottotitolo">Video caricato sul server</h2>

        <form action="/lessons/<?= $lessonId ?>/video/detach" method="post" class="inline-form">
            <?= Csrf::field() ?>
            <button type="submit" class="link-btn comando-con-icona"><?= Icona::svg('x-circle') ?>Rimuovi dalla lezione</button>
            <span class="form-hint">Il file resta sul server e si può ricaricare in un'altra lezione.</span>
        </form>

        <form action="/lessons/<?= $lessonId ?>/video/delete" method="post" class="inline-form"
              onsubmit="return confirm('Eliminare il file dal server? Questa operazione non si può annullare.');">
            <?= Csrf::field() ?>
            <button type="submit" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Rimuovi dalla lezione e dal server</button>
            <span class="form-hint">Il file viene cancellato dal disco: non si torna indietro.</span>
        </form>
    </section>
<?php endif; ?>

<?php if ($isEdit): ?>
    <section class="materials-section lesson-form" id="materiali">
        <h2 class="sottotitolo">Materiali scaricabili</h2>
        <p class="riquadro-intro">PDF, documenti, presentazioni, fogli di calcolo, audio e archivi &mdash; max 50&nbsp;MB ciascuno.
            L'ordine di questo elenco è quello che vedono gli studenti.</p>

        <?php if (empty($materials)): ?>
            <p class="empty-state-small">Nessun materiale caricato.</p>
        <?php else: ?>
            <ul class="material-list material-list-editable">
                <?php foreach ($materials as $index => $material): ?>
                    <?php $extension = pathinfo((string) $material['file_name'], PATHINFO_EXTENSION); ?>
                    <li>
                        <span class="file-icon file-icon-<?= FileType::family($extension) ?>" aria-hidden="true">
                            <?= htmlspecialchars(FileType::badge($extension)) ?>
                        </span>
                        <span class="material-info">
                            <span class="material-name"><?= htmlspecialchars($material['file_name']) ?></span>
                            <span class="nota-piccola">
                                <?= htmlspecialchars(FileType::label($extension)) ?> ·
                                <?= FileType::humanSize((int) $material['file_size_bytes']) ?>
                            </span>
                        </span>
                        <span class="material-actions">
                            <form action="/lessons/<?= $lessonId ?>/materials/<?= (int) $material['id'] ?>/move" method="post">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="direction" value="up">
                                <button type="submit" class="icon-btn" title="Sposta su"
                                        aria-label="Sposta su" <?= $index === 0 ? 'disabled' : '' ?>><?= Icona::svg('arrow-up') ?></button>
                            </form>
                            <form action="/lessons/<?= $lessonId ?>/materials/<?= (int) $material['id'] ?>/move" method="post">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="direction" value="down">
                                <button type="submit" class="icon-btn" title="Sposta giù"
                                        aria-label="Sposta giù" <?= $index === count($materials) - 1 ? 'disabled' : '' ?>><?= Icona::svg('arrow-down') ?></button>
                            </form>
                            <form action="/lessons/<?= $lessonId ?>/materials/<?= (int) $material['id'] ?>/delete"
                                  method="post" onsubmit="return confirm('Eliminare questo materiale?');">
                                <?= Csrf::field() ?>
                                <button type="submit" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Elimina</button>
                            </form>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <form action="/lessons/<?= $lessonId ?>/materials" method="post" enctype="multipart/form-data" class="stacked-form">
            <?= Csrf::field() ?>
            <label for="materials">Aggiungi materiali</label>
            <input type="file" id="materials" name="materials[]" multiple>
            <button type="submit" class="btn btn-primary">Carica</button>
        </form>
    </section>

    <?php $scollegati = OrphanFiles::forLesson($lessonId, $lesson); ?>
    <?php if ($scollegati['count'] > 0): ?>
        <p class="form-hint">
            In questa lezione ci sono <?= (int) $scollegati['count'] ?> file caricati che nessun
            contenuto usa più, per <?= htmlspecialchars(OrphanFiles::humanSize($scollegati['bytes'])) ?>
            (<?= htmlspecialchars(implode(', ', $scollegati['folders'])) ?>).
            Il riepilogo di tutta la piattaforma è in fondo a Gestione corsi.
        </p>
    <?php endif; ?>

    <form action="/lessons/<?= $lessonId ?>/delete" method="post"
          onsubmit="return confirm('Eliminare definitivamente questa lezione? I file caricati (video, materiali, immagini) restano sul server e non saranno più collegati a nessuna lezione.');">
        <?= Csrf::field() ?>
        <button type="submit" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Elimina lezione</button>
    </form>
<?php endif; ?>

<script src="<?= App\Core\Risorsa::url('/assets/vendor/tinymce/tinymce.min.js') ?>"></script>
<script src="<?= App\Core\Risorsa::url('/assets/js/h5p-editor.js') ?>"></script>
<script>
    // L'editor sta in casa: nessuna chiamata al cloud di TinyMCE e nessuna
    // chiave API. Il salvataggio ripassa comunque dal sanificatore lato server.
    tinymce.init({
        selector: '#content_html',
        language: 'it',
        base_url: '/assets/vendor/tinymce',
        license_key: 'gpl',
        promotion: false,
        branding: false,
        menubar: 'edit insert format table',
        plugins: 'advlist autolink autoresize charmap code fullscreen image link lists media searchreplace table wordcount',
        toolbar: 'undo redo | blocks | bold italic underline | bullist numlist | link image media table h5p | removeformat code fullscreen',
        // Gli stessi blocchi accettati dal sanificatore: h1 no, e' il titolo della pagina.
        block_formats: 'Paragrafo=p; Titolo=h2; Sottotitolo=h3; Sotto-sottotitolo=h4; Preformattato=pre',
        autoresize_bottom_margin: 24,
        // Il margine interno ai lati (14/10): l'estensione che allunga
        // l'editor lo scrive da se' sul corpo, a 1 px, e il testo partiva
        // attaccato al bordo. Sopra e sotto lo da' il foglio di stile.
        autoresize_overflow_padding: 16,
        min_height: 420,

        /*
         * Sul telefono l'editor si riduce. TinyMCE fa già da sé una parte del
         * lavoro — riconosce il dispositivo, toglie la barra dei menu e fa
         * scorrere la toolbar di lato — ma restano tredici comandi su una
         * striscia di 355 px, e per arrivare agli ultimi si scorre a lungo.
         *
         * Qui restano i comandi che servono alla cosa che si fa davvero da un
         * telefono: una correzione di testo. Tabelle, immagini, media,
         * schermo intero, codice sorgente, caratteri speciali e cerca/sostituisci
         * sono lavoro da scrivania, e un comando che non ci si aspetta di usare
         * li' in mezzo e' un comando che allunga la strada verso quelli veri.
         *
         * **Non si perde niente di quello che c'e' gia'**: togliere un
         * estensione toglie i suoi comandi, non il contenuto. Una lezione con
         * una tabella aperta dal telefono conserva la tabella; semplicemente
         * da li' non la si modifica. Verificato, non dedotto.
         *
         * `mobile` e' l'opzione prevista da TinyMCE per questo
         * (tiny.cloud/docs/tinymce/latest/tinymce-for-mobile).
         */
        mobile: {
            menubar: false,
            plugins: 'autolink autoresize lists link',
            toolbar: 'undo redo | blocks | bold italic | bullist numlist | link | removeformat',
        },

        content_css: '<?= App\Core\FoglioDiStile::href() ?>',
        // Le scelte di Aspetto anche dentro l'editor (20/11): carattere,
        // dimensione e colori del testo, come li vedra' lo studente.
        content_style: <?= json_encode(App\Core\Theme::stileEditor(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        // La formattazione libera (20/11, Alessandro): nel menu Formato i
        // caratteri che lo studente vede davvero, non l'elenco di TinyMCE.
        // Dimensioni, colori, allineamento e altezza della riga sono quelli
        // di TinyMCE; il salvataggio li tiene (`HtmlSanitizer::STILE`). Il
        // testo non formattato segue Aspetto; «Cancella la formattazione» ce
        // lo riporta.
        font_family_formats: <?= json_encode(App\Core\Theme::caratteriEditor(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        body_class: 'lesson-content',
        // Il segnaposto di un contenuto H5P (23/10): un blocco che si sposta,
        // si copia e si cancella intero, e non si scrive dentro.
        setup: function (editor) {
            window.PistacchioH5PEditor && window.PistacchioH5PEditor(editor, <?= json_encode(array_map(
                static fn (array $c): array => ['id' => (int) $c['id'], 'etichetta' => LezioneH5P::etichetta($c), 'voce' => $c['h5p_file'] . ' · ' . H5P::nome((string) $c['h5p_library'])],
                $h5p
            ), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
        },
        convert_urls: false,
        // Scheda "Carica" nella finestra dell'immagine: senza, l'unico modo di
        // inserire un'immagine sarebbe trascinarla dentro l'editor.
        image_uploadtab: true,
<?php if ($isEdit): ?>
        // Handler scritto a mano solo per allegare il token CSRF, che il Router
        // pretende su ogni POST.
        images_upload_handler: function (blobInfo) {
            return new Promise(function (resolve, reject) {
                var data = new FormData();
                data.append('file', blobInfo.blob(), blobInfo.filename());
                data.append('<?= App\Core\Csrf::FIELD ?>', '<?= htmlspecialchars(App\Core\Csrf::token(), ENT_QUOTES) ?>');

                fetch('/lessons/<?= $lessonId ?>/images', { method: 'POST', body: data, credentials: 'same-origin' })
                    .then(function (response) {
                        return response.json().then(function (body) {
                            if (!response.ok || !body.location) {
                                reject({ message: body.error || 'Caricamento non riuscito.', remove: true });
                                return;
                            }
                            resolve(body.location);
                        });
                    })
                    .catch(function () {
                        reject({ message: 'Caricamento non riuscito: server non raggiungibile.', remove: true });
                    });
            });
        },
        // Un'immagine incollata viene caricata come le altre, non incorporata
        // in base64: il sanificatore scarta data: e l'immagine sparirebbe.
        paste_data_images: true,
<?php else: ?>
        // Finche' la lezione non esiste non c'e' una cartella dove mettere le
        // immagini: meglio dirlo che lasciare fallire il caricamento.
        images_upload_handler: function () {
            return Promise.reject({
                message: 'Salva prima la lezione: le immagini si caricano dalla pagina di modifica.',
                remove: true
            });
        },
        paste_data_images: false,
<?php endif; ?>
    });
</script>
