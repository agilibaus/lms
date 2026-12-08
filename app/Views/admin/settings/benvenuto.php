<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Welcome;

/**
 * @var string $provider
 * @var string $videoRef
 * @var bool $configurato
 * @var bool $titoloSalvato
 * @var bool $sottotitoloSalvato
 * @var array<string, string> $sources
 * @var array|null $lastUpdate
 */
?>
<div class="page-header">
    <a href="/admin/settings" class="back-link"><span class="back-link-testo">Impostazioni</span></a>
    <h1>Video di benvenuto</h1>
    <p class="page-subtitle">
        Il video che uno studente vede al primo accesso. Lo si può rivedere dal
        proprio profilo.
    </p>
</div>

<?php require __DIR__ . '/../_flash.php'; ?>

<?php if ($configurato): ?>
    <div class="alert alert-success">
        Il benvenuto è attivo: chi accede per la prima volta vedrà il video prima dei
        propri corsi.
    </div>
<?php else: ?>
    <?php /* La frase di Alessandro (25/11). Tolto anche l'avviso «Chi è già
             iscritto non lo vedrà»: valeva per gli account che c'erano il
             05/10, e in produzione, con un'installazione nuova, gli studenti
             nascono tutti dopo. */ ?>
    <div class="alert alert-info">
        Nessun video configurato: la pagina di benvenuto compare dopo aver scelto un provider e
        inserito l'identificativo del video qui sotto.
    </div>
<?php endif; ?>

<form action="/admin/settings/benvenuto" method="post" class="form">
    <?= Csrf::field() ?>

    <label for="welcome-provider">Dove sta il video</label>
    <select id="welcome-provider" name="WELCOME_VIDEO_PROVIDER">
        <?php foreach (Welcome::PROVIDERS as $valore => $etichetta): ?>
            <option value="<?= htmlspecialchars($valore) ?>"
                    <?= $provider === $valore ? 'selected' : '' ?>>
                <?= htmlspecialchars($etichetta) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <p class="form-hint">Gli stessi delle lezioni, tranne il video caricato sul server.</p>

    <label for="welcome-ref">Identificativo del video</label>
    <input type="text" id="welcome-ref" name="WELCOME_VIDEO_REF" maxlength="190"
           value="<?= htmlspecialchars($videoRef) ?>">
    <p class="form-hint">
        Su Bunny Stream è il GUID del video, lo stesso che si incolla nelle lezioni.
    </p>

    <?php /* Titolo e riga sotto (06/12, Alessandro): come il nome in Aspetto
             e i testi di Messaggi email, il predefinito scritto nel campo,
             in grigio chiaro finche' e' quello. */ ?>
    <label for="welcome-titolo">Titolo della pagina</label>
    <input type="text" id="welcome-titolo" name="WELCOME_TITOLO" maxlength="<?= Welcome::MAX_TITOLO ?>"
           value="<?= htmlspecialchars(Welcome::titolo()) ?>"
           data-predefinito="<?= htmlspecialchars(Welcome::TITOLO_PREDEFINITO) ?>"
           class="<?= $titoloSalvato ? '' : 'campo-predefinito' ?>" aria-describedby="welcome-titolo-aiuto">
    <p class="form-hint" id="welcome-titolo-aiuto">
        In cima alla pagina di benvenuto, sopra il video. Svuotando il campo torna «<?= htmlspecialchars(Welcome::TITOLO_PREDEFINITO) ?>».
    </p>

    <label for="welcome-sottotitolo">Sottotitolo della pagina</label>
    <input type="text" id="welcome-sottotitolo" name="WELCOME_SOTTOTITOLO" maxlength="<?= Welcome::MAX_SOTTOTITOLO ?>"
           value="<?= htmlspecialchars(Welcome::sottotitolo()) ?>"
           data-predefinito="<?= htmlspecialchars(Welcome::SOTTOTITOLO_PREDEFINITO) ?>"
           class="<?= $sottotitoloSalvato ? '' : 'campo-predefinito' ?>" aria-describedby="welcome-sottotitolo-aiuto">
    <p class="form-hint" id="welcome-sottotitolo-aiuto">
        Sotto il titolo, al primo accesso. Svuotando il campo torna «<?= htmlspecialchars(Welcome::SOTTOTITOLO_PREDEFINITO) ?>»
    </p>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Salva</button>
        <a href="/admin/settings" class="btn btn-secondary">Annulla</a>
    </div>
</form>

<?php if ($lastUpdate !== null): ?>
    <p class="form-hint">
        Ultima modifica:
        <?= htmlspecialchars(date('d/m/Y H:i', (int) strtotime((string) $lastUpdate['updated_at'])))
            . ($lastUpdate['full_name'] !== null
                ? ' — ' . htmlspecialchars((string) $lastUpdate['full_name'])
                : '') ?>
    </p>
<?php endif; ?>

<script src="<?= App\Core\Risorsa::url('/assets/js/email-predefinito.js') ?>"></script>
