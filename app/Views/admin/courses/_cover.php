<?php

declare(strict_types=1);

use App\Core\CourseCover;
use App\Core\Csrf;
use App\Core\Icona;

/**
 * Copertina del corso: caricamento, testo alternativo, rimozione.
 *
 * Form separato da quello dei dati perche' porta un file: tenerli insieme
 * significherebbe che ogni salvataggio del titolo passa da un upload.
 *
 * @var array $course
 * @var bool|null $solaLettura chi non ha la bozza presso di se' la legge (14/11)
 */

$courseId = (int) $course['id'];
$coverUrl = CourseCover::url($course, false);
$isExternal = $coverUrl !== null && CourseCover::isExternalUrl($coverUrl);
$solaLettura ??= false;
?>
<section class="card">
    <h2>Copertina</h2>
    <p class="riquadro-intro">
        Compare nell'elenco dei corsi, nel catalogo e in cima a questa pagina.
        Viene ritagliata al centro in formato 16:9: scegli un'immagine dove
        quello che conta non sta sui bordi.
    </p>

    <?php if ($coverUrl !== null): ?>
        <div class="cover-preview">
            <img src="<?= htmlspecialchars($coverUrl) ?>" alt="<?= htmlspecialchars(CourseCover::altFor($course)) ?>"
                 data-anteprima-di="cover">
        </div>

        <?php if ($isExternal): ?>
            <p class="form-hint">
                Questa copertina e' un indirizzo esterno impostato a mano nel database.
                Caricando un'immagine viene sostituita da un file sul server.
            </p>
        <?php endif; ?>
    <?php else: ?>
        <p class="empty-state" data-anteprima-nascondi="cover">Nessuna copertina: nell'elenco il corso mostra un riquadro con le sue iniziali.</p>
        <?php /* Il posto dell'anteprima (anteprima-immagine.js, 14/12). */ ?>
        <div class="cover-preview" data-anteprima-mostra="cover" hidden>
            <img alt="" data-anteprima-di="cover">
        </div>
    <?php endif; ?>

    <form action="/admin/courses/<?= $courseId ?>/copertina" method="post" class="form" enctype="multipart/form-data">
        <?= Csrf::field() ?>

        <?php /* In sola lettura (14/11): campi spenti, niente comandi. */ ?>
        <fieldset class="campi-sola-lettura" <?= $solaLettura ? 'disabled' : '' ?>>
        <label for="cover"><?= $coverUrl !== null ? 'Sostituisci immagine' : 'Immagine' ?></label>
        <input type="file" id="cover" name="cover" accept="image/jpeg,image/png,image/gif,image/webp"
               data-anteprima-max-byte="<?= CourseCover::MAX_BYTES ?>">
        <p class="form-hint" data-anteprima-mostra="cover" hidden>Anteprima: premi «Salva copertina» per salvarla.</p>
        <p class="form-hint">PNG, JPG, GIF o WebP, fino a 8 MB. Larghezza consigliata almeno 1280 px.</p>

        <label for="cover_alt">Testo alternativo</label>
        <input type="text" id="cover_alt" name="cover_alt" maxlength="255"
               value="<?= htmlspecialchars((string) ($course['cover_alt'] ?? '')) ?>"
               placeholder="Descrivi l'immagine a chi non la vede">
        <p class="form-hint">
            Lo leggono i lettori di schermo e compare se l'immagine non si carica.
            Descrivi cosa si vede, non ripetere il titolo del corso: se lo lasci vuoto viene usato il titolo.
        </p>
        </fieldset>

        <?php if (!$solaLettura): ?>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Salva copertina</button>
            <button type="reset" class="btn btn-secondary">Annulla</button>
        </div>
        <?php endif; ?>
    </form>

    <?php if ($coverUrl !== null && !$solaLettura): ?>
        <form action="/admin/courses/<?= $courseId ?>/copertina/elimina" method="post"
              onsubmit="return confirm('Rimuovere la copertina di questo corso?');">
            <?= Csrf::field() ?>
            <button type="submit" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Rimuovi copertina</button>
        </form>
    <?php endif; ?>
</section>
