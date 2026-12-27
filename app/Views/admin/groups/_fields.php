<?php

declare(strict_types=1);

use App\Controllers\Admin\GroupController;
use App\Core\CampoContato;
use App\Core\GroupLogo;
use App\Models\GroupModel;

/**
 * Campi condivisi fra creazione e modifica del gruppo.
 *
 * @var array|null $group
 * @var array $tutors
 * @var bool $canChooseTutor
 * @var array<int, string> $codici i codici gia' usati (26/12)
 */
?>
<label for="name">Nome del gruppo</label>
<input type="text" id="name" name="name" maxlength="150" required
       value="<?= htmlspecialchars((string) ($group['name'] ?? '')) ?>">

<?php /* Il codice (26/12, Alessandro): distingue i «Giallo» di edizioni diverse.
         Il `datalist` suggerisce quelli gia' usati e lascia scriverne uno
         nuovo; senza la cronologia del browser, che ne suggerirebbe altri. */ ?>
<label for="code">Codice identificativo (facoltativo)</label>
<input type="text" id="code" name="code" maxlength="<?= GroupModel::MAX_CODICE ?>" list="codici-usati" autocomplete="off" aria-describedby="code-aiuto"
       pattern="<?= GroupModel::FORMATO_CODICE ?>" title="Massimo <?= GroupModel::MAX_CODICE ?> caratteri: lettere senza accento, numeri e trattini, senza spazi"
       value="<?= htmlspecialchars((string) ($group['code'] ?? '')) ?>">
<datalist id="codici-usati">
    <?php foreach ($codici as $codice): ?>
        <option value="<?= htmlspecialchars($codice) ?>"></option>
    <?php endforeach; ?>
</datalist>
<p class="form-hint" id="code-aiuto">
    Massimo <?= GroupModel::MAX_CODICE ?> caratteri: lettere senza accento, numeri e trattini, senza spazi.
    Distingue i gruppi con lo stesso nome, per esempio per anno o per ente finanziatore. Lo vede solo lo staff:
    gli studenti leggono solo il nome.
</p>

<?php $logo = isset($group) ? GroupLogo::url($group) : null; ?>
<?php /* Scelta un'immagine, qui compare l'anteprima (anteprima-immagine.js, 14/12). */ ?>
<?php if ($logo !== null): ?>
    <p class="form-hint" data-anteprima-nascondi="logo">Immagine attuale:</p>
    <p><img src="<?= htmlspecialchars($logo) ?>" alt="" class="group-logo group-logo-lg" data-anteprima-di="logo"></p>
<?php else: ?>
    <p data-anteprima-mostra="logo" hidden><img alt="" class="group-logo group-logo-lg" data-anteprima-di="logo"></p>
<?php endif; ?>

<label for="logo"><?= $logo !== null ? 'Sostituisci immagine' : 'Immagine del gruppo (facoltativa)' ?></label>
<input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/gif,image/webp"
       data-anteprima-max-byte="<?= GroupLogo::MAX_BYTES ?>">
<?php /* La frase subito sotto il campo, come negli altri punti (14/12). */ ?>
<p class="form-hint" data-anteprima-mostra="logo" hidden>Anteprima: si salva con il gruppo.</p>
<p class="form-hint">
    PNG, JPG, GIF o WebP, fino a 4 MB. Viene ritagliata quadrata. Senza immagine, il gruppo mostra le sue iniziali.
</p>

<?= CampoContato::html('description', 'Descrizione', 'description', GroupController::MAX_DESCRIPTION_CHARS,
    (string) ($group['description'] ?? ''), 3) ?>
<script src="<?= App\Core\Risorsa::url('/assets/js/quiz-open-count.js') ?>"></script>

<?php /* Il link compare agli studenti del gruppo nel benvenuto del tutor, in
         cima ai corsi (07/10). E' una chiave d'accesso al gruppo WhatsApp:
         non compare in nessun altro posto. */ ?>
<label for="whatsapp_url">Link di invito in WhatsApp (facoltativo)</label>
<input type="url" id="whatsapp_url" name="whatsapp_url" maxlength="255" inputmode="url"
       placeholder="https://chat.whatsapp.com/…"
       value="<?= htmlspecialchars((string) ($group['whatsapp_url'] ?? '')) ?>">
<p class="form-hint">
    In WhatsApp, nel gruppo: «Invita tramite link», poi copia il link. Gli studenti del
    gruppo lo trovano nel benvenuto del tutor, in cima a ogni corso.
</p>

<?php if ($canChooseTutor): ?>
    <label for="tutor_id">Tutor responsabile</label>
    <select id="tutor_id" name="tutor_id">
        <option value="0">— nessuno —</option>
        <?php foreach ($tutors as $tutor): ?>
            <option value="<?= (int) $tutor['id'] ?>"
                <?= (int) ($group['tutor_id'] ?? 0) === (int) $tutor['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars((string) $tutor['full_name']) ?><?= (int) ($tutor['is_active'] ?? 1) === 1 ? '' : ' (disattivato)' ?>
            </option>
        <?php endforeach; ?>
    </select>
    <p class="form-hint">Il tutor responsabile può gestire il gruppo e vederne i report.</p>
<?php endif; ?>
