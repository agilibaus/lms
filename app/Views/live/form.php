<?php

declare(strict_types=1);

use App\Controllers\LiveSessionController;
use App\Core\CampoContato;
use App\Core\Csrf;
use App\Core\SerieIncontri;

/** @var array|null $session */
/** @var list<array{id: int, label: string, corso: int, contano: bool}> $modules contano: nel corso contano gli incontri (27/12) */
/** @var array $groups */
/** @var array<int, list<int>> $corsiDeiGruppi per gruppo, i suoi corsi (27/12) */
/** @var bool $googleConfigured */
/** @var bool $soloGruppo il tutor: prima il gruppo, obbligatorio (26/10) */

/** @var list<array<string, mixed>>|null $successivi gli incontri dopo, nella stessa serie (29/12) */

$isEdit = $session !== null;
$successivi ??= [];
// L'id dell'incontro, 0 quando si sta creando: la vista serve a entrambe le cose,
// e la riga esiste solo nel secondo caso.
$sessionId = (int) ($session['id'] ?? 0);
$action = $isEdit ? '/live/' . $sessionId : '/live';

$toInput = static function (?string $value): string {
    return $value === null || $value === ''
        ? ''
        : (new DateTimeImmutable($value))->format('Y-m-d\TH:i');
};
?>
<div class="page-header">
    <a href="/live" class="back-link"><span class="back-link-testo">Sessioni live</span></a>
    <h1><?= $isEdit ? 'Modifica sessione' : 'Nuova sessione live' ?></h1>
</div>

<?php require __DIR__ . '/../admin/_flash.php'; ?>

<?php if (!$googleConfigured): ?>
    <div class="alert alert-warning">
        Google Calendar non è configurato: nessun link Meet verrà creato automaticamente.
        Puoi incollarne uno creato a mano nel campo in fondo.
    </div>
<?php endif; ?>

<form action="<?= htmlspecialchars($action) ?>" method="post" class="form">
    <?= Csrf::field() ?>

    <label for="title">Titolo</label>
    <input type="text" id="title" name="title" maxlength="200" required
           value="<?= htmlspecialchars((string) ($session['title'] ?? '')) ?>">

    <?= CampoContato::html('description', 'Descrizione', 'description', LiveSessionController::MAX_DESCRIPTION_CHARS,
        (string) ($session['description'] ?? ''), 3) ?>
    <script src="<?= App\Core\Risorsa::url('/assets/js/quiz-open-count.js') ?>"></script>

    <?php /* Le date sbagliate si fermano subito sotto il campo, senza perdere
             quanto scritto (sessione-date.js, 15/12); il server controlla
             comunque. */ ?>
    <label for="starts_at">Inizio</label>
    <input type="datetime-local" id="starts_at" name="starts_at" required
           value="<?= htmlspecialchars($toInput($session['starts_at'] ?? null)) ?>"
           data-entro="<?= (new DateTimeImmutable('+' . LiveSessionController::MAX_ANNI_AVANTI . ' years'))->format('Y-m-d\TH:i') ?>"
           data-errore="<?= htmlspecialchars(LiveSessionController::ERRORE_INIZIO_LONTANO) ?>">

    <label for="ends_at">Fine</label>
    <input type="datetime-local" id="ends_at" name="ends_at" required
           value="<?= htmlspecialchars($toInput($session['ends_at'] ?? null)) ?>"
           data-durata-max-ore="<?= LiveSessionController::MAX_DURATA_ORE ?>"
           data-errore="<?= htmlspecialchars(LiveSessionController::ERRORE_DURATA) ?>">

    <?php if (!$isEdit): ?>
        <?php require __DIR__ . '/_ripeti.php'; ?>
    <?php elseif ($successivi !== []): ?>
        <?php /* La serie (29/12, Alessandro): solo data e ora, gli altri campi
                 restano di questo incontro. */ ?>
        <fieldset class="checkbox-group">
            <label class="ripeti-scelta">
                <input type="checkbox" name="successivi" value="1" autocomplete="off">
                <span><?= htmlspecialchars(SerieIncontri::casella('Sposta', $successivi)) ?></span>
            </label>
        </fieldset>
    <?php endif; ?>

    <?php if ($soloGruppo): ?>
        <?php /* Il tutor (26/10, conflitto 2): prima il gruppo, obbligatorio;
                 il modulo e' il tema, facoltativo. Gli incontri per tutto il
                 corso li crea l'admin. */ ?>
        <label for="group_id">Gruppo</label>
        <select id="group_id" name="group_id" required>
            <?php foreach ($groups as $group): ?>
                <option value="<?= (int) $group['id'] ?>" data-nome="<?= htmlspecialchars((string) $group['name']) ?>"
                    <?= (int) ($session['group_id'] ?? 0) === (int) $group['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string) $group['nome_staff']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="module_id">Modulo (facoltativo)</label>
        <select id="module_id" name="module_id" aria-describedby="modulo-aperto">
            <option value="0">— nessuno —</option>
            <?php foreach ($modules as $module): ?>
                <option value="<?= (int) $module['id'] ?>" data-corso="<?= $module['corso'] ?>" <?= $module['contano'] ? 'data-contano' : '' ?>
                    <?= (int) ($session['module_id'] ?? 0) === (int) $module['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string) $module['label']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="form-hint" id="modulo-aperto">Lo studente vede l’incontro da quando il modulo è aperto.</p>
        <noscript><p class="form-hint">
            L’incontro è per il gruppo. Senza modulo non conta per completare il corso.
        </p></noscript>
    <?php else: ?>
        <label for="module_id">Modulo di corso</label>
        <select id="module_id" name="module_id" aria-describedby="modulo-aperto">
            <option value="0">— nessuno —</option>
            <?php foreach ($modules as $module): ?>
                <option value="<?= (int) $module['id'] ?>" data-corso="<?= $module['corso'] ?>" <?= $module['contano'] ? 'data-contano' : '' ?>
                    <?= (int) ($session['module_id'] ?? 0) === (int) $module['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string) $module['label']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="form-hint" id="modulo-aperto">Lo studente vede l’incontro da quando il modulo è aperto.</p>

        <label for="group_id">Gruppo</label>
        <select id="group_id" name="group_id">
            <option value="0">— nessuno —</option>
            <?php foreach ($groups as $group): ?>
                <option value="<?= (int) $group['id'] ?>" data-nome="<?= htmlspecialchars((string) $group['name']) ?>"
                    <?= (int) ($session['group_id'] ?? 0) === (int) $group['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string) $group['nome_staff']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <noscript><p class="form-hint">
            Indica almeno uno dei due. Con il solo modulo l’incontro è per tutti gli iscritti al corso che non l’hanno
            ancora finito; con un gruppo è solo per quel gruppo. Senza modulo non conta per completare il corso.
        </p></noscript>
    <?php endif; ?>

    <?php /* Che cosa vuol dire la scelta fatta (27/12, testi di Alessandro):
             una frase sola, che cambia con i due campi. La scrive
             sessione-gruppo.js; prima c'era un paragrafo con tutti i casi
             insieme, che resta per chi non ha JavaScript. */ ?>
    <div class="sessione-scelta" id="sessione-scelta" role="status" data-corsi="<?= htmlspecialchars((string) json_encode($corsiDeiGruppi)) ?>"></div>

    <label for="meet_link">Link Meet manuale (facoltativo)</label>
    <input type="url" id="meet_link" name="meet_link" maxlength="255" placeholder="https://meet.google.com/..."
           value="<?= htmlspecialchars((string) ($session['meet_link'] ?? '')) ?>">
    <p class="form-hint">
        Se lo compili, viene usato questo link e la sessione non viene sincronizzata con Google Calendar.
        Lasciandolo vuoto, il link viene creato automaticamente insieme all'evento (se Google è configurato).<?= $isEdit ? '' : '
        Se l’incontro si ripete, il link che scrivi qui vale per tutti; lasciando vuoto, ogni incontro ha il suo.' ?>

    </p>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Salva' : 'Crea sessione' ?></button>
        <a href="/live" class="btn btn-secondary">Annulla</a>
    </div>
</form>
<script src="<?= App\Core\Risorsa::url('/assets/js/sessione-date.js') ?>" defer></script>
<script src="<?= App\Core\Risorsa::url('/assets/js/sessione-gruppo.js') ?>" defer></script>
<?php if (!$isEdit): ?>
    <script src="<?= App\Core\Risorsa::url('/assets/js/sessione-ripeti.js') ?>"></script>
<?php endif; ?>
