<?php

declare(strict_types=1);

use App\Core\AccountInattivi;
use App\Core\Csrf;
use App\Core\Privacy;
use App\Core\Quando;

/**
 * Impostazioni › Privacy (18/11, Alessandro).
 *
 * @var list<array{id: int, full_name: string, email: string, deletion_requested_at: string}> $richieste
 * @var bool $inattiviAccesa
 * @var list<array{id: int, full_name: string, email: string, last_seen_at: ?string, created_at: string,
 *     inactivity_notice_at: ?string, inactivity_delete_on: ?string, inactivity_failed_at: ?string}> $inattivi
 * @var array{id: int, content_html: string, published_at: string, corrected_at: ?string}|null $inVigore
 * @var list<array{id: int, published_at: string}> $precedenti
 * @var int $adesso
 */
?>
<div class="page-header">
    <a href="/admin/settings" class="back-link"><span class="back-link-testo">Impostazioni</span></a>
    <h1>Privacy</h1>
</div>

<?php require __DIR__ . '/../_flash.php'; ?>

<section class="card">
    <h2>Richieste di cancellazione</h2>
    <?php if ($richieste === []): ?>
        <p class="empty-state">Nessuna richiesta.</p>
    <?php else: ?>
        <p class="form-hint">Chi ha chiesto la cancellazione dal profilo ha già l’accesso chiuso. L’account va cancellato entro un mese dalla richiesta.</p>
        <div class="tabella-schede">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Studente</th>
                        <th scope="col">Chiesta il</th>
                        <th scope="col">Da cancellare entro</th>
                        <th scope="col"><span class="sr-only">Azioni</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($richieste as $r): ?>
                        <tr>
                            <td data-label="Studente">
                                <a href="/admin/users/<?= $r['id'] ?>/edit"><?= htmlspecialchars($r['full_name']) ?></a>
                                <span class="cell-sub"><?= htmlspecialchars($r['email']) ?></span>
                            </td>
                            <td data-label="Chiesta il"><?= htmlspecialchars(Quando::data($r['deletion_requested_at'])) ?></td>
                            <td data-label="Da cancellare entro">
                                <?= htmlspecialchars(Quando::data(Privacy::entro($r['deletion_requested_at']))) ?>
                                <?php if (Privacy::scaduta($r['deletion_requested_at'], $adesso)): ?>
                                    <span class="badge badge-danger">Scaduta</span>
                                <?php endif; ?>
                            </td>
                            <td class="row-actions">
                                <form action="/admin/settings/privacy/<?= $r['id'] ?>/cancella" method="post"
                                      onsubmit="return confirm('Cancellare l’account di <?= htmlspecialchars(addslashes($r['full_name']), ENT_QUOTES) ?>? Iscrizioni, progressi, risposte e attestati verranno rimossi, e non si torna indietro.');">
                                    <?= Csrf::field() ?>
                                    <button type="submit" class="link-btn link-btn-danger">Cancella l’account</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php /* Gli account inattivi (01/01/2027, Alessandro, mockup): l'interruttore
         come in Pagamenti, e chi e' in scadenza. Anche a interruttore spento:
         cosi' si sa prima chi riceverebbe l'avviso. */ ?>
<section class="card">
    <h2>Account inattivi</h2>
    <form action="/admin/settings/privacy/inattivi" method="post" class="form"<?= $inattiviAccesa ? '' : ' onsubmit="return !this.elements[\'inattivi-accesa\'].checked || confirm(\'Accendere la cancellazione automatica? Gli studenti in scadenza riceveranno gli avvisi, e chi non accede verrà cancellato.\');"' ?>>
        <?= Csrf::field() ?>
        <input type="hidden" name="<?= AccountInattivi::KEY ?>" value="0">
        <label class="checkbox-label ruoli-interruttore">
            <input type="checkbox" name="<?= AccountInattivi::KEY ?>" value="1" id="inattivi-accesa"
                   aria-describedby="inattivi-cosa" <?= $inattiviAccesa ? 'checked' : '' ?>>
            <span>
                <span class="ruoli-interruttore-nome">Cancellazione automatica</span>
                <span class="ruoli-interruttore-cosa" id="inattivi-cosa">Accesa, l’account di uno studente che non accede da <?= AccountInattivi::MESI ?> mesi viene cancellato, con i suoi attestati. Lo studente riceve un’email <?= AccountInattivi::GIORNI_PRIMO ?> giorni prima e una <?= AccountInattivi::GIORNI_SECONDO ?> giorni prima: se accede, l’account resta. Non riguarda chi ha un corso attivo o un attestato rilasciato negli ultimi <?= AccountInattivi::MESI ?> mesi. Spenta, nessuno viene avvisato né cancellato.</span>
            </span>
        </label>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Salva</button>
            <a href="/admin/settings" class="btn btn-secondary">Annulla</a>
        </div>
    </form>
</section>

<section class="card">
    <h2>Account in scadenza</h2>
    <?php if ($inattivi === []): ?>
        <p class="empty-state">Nessun account in scadenza.</p>
    <?php else: ?>
        <p class="form-hint">
            <?= $inattiviAccesa
                ? 'Se lo studente accede, esce da questo elenco. Se un avviso non parte, l’account non viene cancellato: controlla l’indirizzo dello studente.'
                : 'La cancellazione automatica è spenta. Se la accendi, questi studenti ricevono il primo avviso.' ?>
        </p>
        <div class="tabella-schede">
            <table class="data-table" role="table">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader">Studente</th>
                        <th scope="col" role="columnheader">Ultimo accesso</th>
                        <?php if ($inattiviAccesa): ?>
                            <th scope="col" role="columnheader">Primo avviso</th>
                            <th scope="col" role="columnheader">Scadenza</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    <?php foreach ($inattivi as $i): ?>
                        <tr role="row">
                            <?php /* Ogni valore in un elemento solo: nelle schede del telefono
                                     ogni figlio della cella prende una riga sua. */ ?>
                            <td role="cell" data-label="Studente"><span>
                                <a href="/admin/users/<?= $i['id'] ?>/edit"><?= htmlspecialchars($i['full_name']) ?></a>
                                <span class="cell-sub"><?= htmlspecialchars($i['email']) ?></span>
                            </span></td>
                            <td role="cell" data-label="Ultimo accesso"><span>
                                <?php if ($i['last_seen_at'] === null): ?>
                                    Nessun accesso
                                    <span class="cell-sub">Registrazione: <?= htmlspecialchars(Quando::data($i['created_at'])) ?></span>
                                <?php else: ?>
                                    <?= htmlspecialchars(Quando::data($i['last_seen_at'])) ?>
                                <?php endif; ?>
                            </span></td>
                            <?php if ($inattiviAccesa): ?>
                                <td role="cell" data-label="Primo avviso">
                                    <?php if ($i['inactivity_notice_at'] !== null): ?>
                                        <?= htmlspecialchars(Quando::data($i['inactivity_notice_at'])) ?>
                                    <?php elseif ($i['inactivity_failed_at'] !== null): ?>
                                        <span class="badge badge-danger">Email non partita</span>
                                    <?php else: ?>
                                        In partenza
                                    <?php endif; ?>
                                </td>
                                <td role="cell" data-label="Scadenza">
                                    <?php /* Partito il primo e non il secondo: non si cancella. */ ?>
                                    <?php if ($i['inactivity_notice_at'] === null): ?>
                                        <span class="valore-assente">—</span>
                                    <?php elseif ($i['inactivity_failed_at'] !== null): ?>
                                        <span class="badge badge-danger">Secondo avviso non partito</span>
                                    <?php else: ?>
                                        <?= htmlspecialchars(Quando::data((string) $i['inactivity_delete_on'])) ?>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Informativa</h2>
    <p class="riquadro-intro">
        <?php if ($inVigore !== null): ?>
            Versione in vigore: <strong><?= htmlspecialchars(Quando::data($inVigore['published_at'])) ?></strong> ·
            <a href="<?= Privacy::PAGINA ?>">vedi la pagina pubblica</a>.
        <?php else: ?>
            Non ancora pubblicata: finché non lo è, la registrazione, l’email «Il tuo accesso», la pagina di accesso e il profilo non la nominano.
        <?php endif; ?>
    </p>

    <form action="/admin/settings/privacy" method="post" class="stacked-form lesson-form privacy-form">
        <?= Csrf::field() ?>
        <label for="content_html" class="sr-only">Testo dell’informativa</label>
        <textarea id="content_html" name="content_html" rows="24"><?= htmlspecialchars($inVigore['content_html'] ?? '') ?></textarea>

        <?php if ($inVigore !== null): ?>
            <p class="form-hint">
                «Salva la correzione» cambia il testo della versione in vigore, senza avvisare nessuno: per i refusi.
                «Pubblica una nuova versione» mette la data di oggi e mostra l’avviso agli studenti al prossimo accesso.
            </p>
        <?php else: ?>
            <p class="form-hint">Il titolo della pagina e la data della versione li aggiunge Pistacchio: qui solo il testo, dalla prima sezione.</p>
        <?php endif; ?>

        <div class="privacy-azioni">
            <?php if ($inVigore !== null): ?>
                <button type="submit" name="azione" value="correggi" class="btn btn-secondary">Salva la correzione</button>
                <button type="submit" name="azione" value="pubblica" class="btn btn-primary"
                        onclick="return confirm('Pubblicare una nuova versione? Tutti gli studenti vedranno l’avviso al prossimo accesso.');">Pubblica una nuova versione</button>
            <?php else: ?>
                <button type="submit" name="azione" value="pubblica" class="btn btn-primary">Pubblica l’informativa</button>
            <?php endif; ?>
            <?php /* Rimette il testo salvato, anche nell'editor (annulla.js). */ ?>
            <button type="reset" class="btn btn-secondary">Annulla</button>
        </div>
    </form>
</section>

<?php if ($precedenti !== []): ?>
    <section class="card">
        <h2>Versioni precedenti</h2>
        <ul class="privacy-elenco">
            <?php foreach ($precedenti as $p): ?>
                <li><a href="<?= Privacy::PAGINA ?>?versione=<?= $p['id'] ?>"><?= htmlspecialchars(Quando::data($p['published_at'])) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<script src="<?= App\Core\Risorsa::url('/assets/vendor/tinymce/tinymce.min.js') ?>"></script>
<script>
    // Lo stesso editor delle lezioni, senza immagini, video ed esercizi H5P:
    // l'informativa e' testo, titoli, elenchi, tabelle e collegamenti. Il
    // salvataggio ripassa comunque dal sanificatore (`Privacy::TAG`).
    tinymce.init({
        selector: '#content_html',
        language: 'it',
        base_url: '/assets/vendor/tinymce',
        license_key: 'gpl',
        promotion: false,
        branding: false,
        menubar: 'edit insert format table',
        plugins: 'advlist autolink autoresize charmap code fullscreen link lists searchreplace table wordcount',
        toolbar: 'undo redo | blocks | bold italic underline | bullist numlist | link table | removeformat code fullscreen',
        block_formats: 'Paragrafo=p; Titolo=h2; Sottotitolo=h3; Sotto-sottotitolo=h4',
        autoresize_bottom_margin: 24,
        autoresize_overflow_padding: 16,
        min_height: 420,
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
        convert_urls: false,
    });
</script>
