<?php

declare(strict_types=1);

use App\Core\CampoContato;
use App\Core\Csrf;
use App\Core\Mail\Modelli;

/**
 * Impostazioni › Messaggi email (12/10): i dati comuni a tutte le email, poi ogni
 * email con il suo testo. La pagina si costruisce da `Modelli::elenco()`:
 * un'email nuova e' una voce in piu' li', non un pezzo di pagina in piu' qui.
 *
 * @var array<string, string> $comuni
 * @var bool $mittenteDaFile
 * @var array<string, array{oggetto: string, testo: string}> $testi
 * @var array|null $lastUpdate
 * @var bool $logTransport
 * @var string|null $myEmail
 */

$e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);
$elenco = Modelli::elenco();
$perGruppo = [];

foreach ($elenco as $chiave => $voce) {
    $perGruppo[$voce['gruppo']][$chiave] = $voce;
}

// Una parte sola (30/10, Alessandro): `/admin/settings/email/voce/{voce}`,
// dove porta l'elenco al telefono. Dopo «Salva» e «Manda una prova a me» si
// torna qui (campo `pagina`).
$solo ??= null;
// Al computer (30/10, Alessandro, B) la pagina ha due colonne: l'elenco a
// sinistra e la voce scelta a destra; la pagina principale sceglie
// «Organizzazione e mittente». Al telefono, come dalla 0315: la principale e'
// l'elenco, la pagina di una voce e' solo quella voce.
$corrente = $solo ?? 'mittente';
$campoPagina = $solo === null ? '' : '<input type="hidden" name="pagina" value="/admin/settings/email/voce/' . $e($solo) . '">';
$titoliComuni = ['mittente' => ['Organizzazione e mittente', 'Valgono per tutte le email.'], 'segnaposto' => ['Segnaposto comuni', 'Si possono usare in ogni email.']];
[$titoloScelta, $quandoScelta] = $titoliComuni[$corrente] ?? [$elenco[$corrente]['titolo'], $elenco[$corrente]['quando']];
$attuale = static fn (string $voce): string => $voce === $corrente ? ' aria-current="page"' : '';
?>
<?php if ($solo !== null): ?>
<?php [$titoloSolo, $quandoSolo] = $titoliComuni[$solo] ?? [$elenco[$solo]['titolo'], $elenco[$solo]['quando']]; ?>
<?php /* Solo al telefono: la pagina di una voce ha il suo titolo. */ ?>
<div class="page-header email-testa-voce">
    <a href="/admin/settings/email" class="back-link"><span class="back-link-testo">Messaggi email</span></a>
    <h1><?= $e($titoloSolo) ?></h1>
    <p class="page-subtitle"><?= $e($quandoSolo) ?></p>
</div>
<?php endif; ?>
<div class="page-header email-testa<?= $solo !== null ? ' email-testa-sola' : '' ?>">
    <a href="/admin/settings" class="back-link"><span class="back-link-testo">Impostazioni</span></a>
    <h1>Messaggi email</h1>
    <p class="page-subtitle">
        Ogni email parte dal testo predefinito: se vuoi modificalo e salva. L’invio delle email si imposta in
        <a href="/admin/settings/posta">Server di posta elettronica</a>.
    </p>
</div>

<?php require __DIR__ . '/../_flash.php'; ?>

<?php if ($logTransport): ?>
    <div class="alert alert-info"><p>
        L’invio è in modalità “Registro”: i messaggi vengono scritti in <code>storage/mail</code>
        e non raggiungono nessuno. Si cambia nella pagina <a href="/admin/settings/posta">Server di posta elettronica</a>.
    </p></div>
<?php endif; ?>

<div class="email-due-colonne <?= $solo === null ? 'email-indice' : 'email-voce' ?>">
    <nav class="email-elenco" aria-label="Le email">
        <h2>Per tutte le email</h2>
        <ul class="card email-voci">
            <?php foreach ($titoliComuni as $voceComune => [$titolo, $quando]): ?>
                <li><a href="/admin/settings/email/voce/<?= $e($voceComune) ?>"<?= $attuale($voceComune) ?>>
                    <span class="email-voce-titolo"><?= $e($titolo) ?></span>
                    <span class="card-meta"><?= $e($quando) ?></span>
                </a></li>
            <?php endforeach; ?>
        </ul>
        <?php foreach (Modelli::GRUPPI as $gruppo => $nomeGruppo): ?>
            <?php if (empty($perGruppo[$gruppo])) {
                continue;
            } ?>
            <h2><?= $e($nomeGruppo) ?></h2>
            <ul class="card email-voci">
                <?php foreach ($perGruppo[$gruppo] as $chiave => $voce): ?>
                    <li><a href="/admin/settings/email/voce/<?= $e($chiave) ?>"<?= $attuale($chiave) ?>>
                        <span class="email-voce-titolo"><?= $e($voce['titolo']) ?></span>
                        <span class="card-meta"><?= $e($voce['quando']) ?></span>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>
    </nav>

<div class="email-scelta">
<div class="email-scelta-testa">
    <h2><?= $e($titoloScelta) ?></h2>
    <?php if (isset($elenco[$corrente])): /* le due parti comuni la frase l'hanno nel riquadro */ ?>
        <p class="form-hint"><?= $e($quandoScelta) ?></p>
    <?php endif; ?>
</div>
<?php if ($corrente === 'mittente'): ?>
<section class="card">
    <p class="form-hint">Valgono per tutte le email.</p>

    <form action="/admin/settings/email" method="post" class="form">
        <?= $campoPagina ?>
        <?= Csrf::field() ?>

        <label for="<?= Modelli::ORGANIZZAZIONE ?>">Nome dell’organizzazione</label>
        <input type="text" id="<?= Modelli::ORGANIZZAZIONE ?>" name="<?= Modelli::ORGANIZZAZIONE ?>" maxlength="100"
               value="<?= $e($comuni[Modelli::ORGANIZZAZIONE]) ?>">
        <p class="form-hint">
            Prende il posto di <code>{organizzazione}</code>. Finché è vuoto vale «<?= $e(Modelli::PIATTAFORMA) ?>».
        </p>

        <label for="MAIL_FROM_NAME">Nome del mittente</label>
        <input type="text" id="MAIL_FROM_NAME" name="MAIL_FROM_NAME" maxlength="100"
               value="<?= $e($comuni['MAIL_FROM_NAME']) ?>"
               placeholder="<?= $e(Modelli::organizzazione()) ?>">
        <p class="form-hint">Quello che si legge nella casella di chi riceve. Vuoto, vale il nome dell’organizzazione.</p>

        <label for="MAIL_FROM_ADDRESS">Indirizzo del mittente</label>
        <input type="email" id="MAIL_FROM_ADDRESS" name="MAIL_FROM_ADDRESS"
               value="<?= $e($comuni['MAIL_FROM_ADDRESS']) ?>"
               placeholder="no-reply@tuodominio.it">
        <p class="form-hint">
            Usa un indirizzo del dominio da cui partono davvero le email, quello del server impostato in
            Server di posta elettronica: un mittente di un altro dominio finisce facilmente nello spam.
            <?php if ($mittenteDaFile): ?>Adesso vale quello del file <code>.env</code>.<?php endif; ?>
        </p>

        <label for="<?= Modelli::RISPONDI_A ?>">Rispondi a</label>
        <input type="email" id="<?= Modelli::RISPONDI_A ?>" name="<?= Modelli::RISPONDI_A ?>"
               value="<?= $e($comuni[Modelli::RISPONDI_A]) ?>"
               placeholder="segreteria@tuodominio.it">
        <p class="form-hint">
            Dove arrivano le risposte, se il mittente è un indirizzo che nessuno legge. Prende il posto di
            <code>{contatto}</code>; vuoto, vale l’indirizzo del mittente.
        </p>

        <?= CampoContato::html(Modelli::CHIUSURA, 'Chiusura', Modelli::CHIUSURA, Modelli::MAX_CHIUSURA,
            $comuni[Modelli::CHIUSURA], 5, false, Modelli::CHIUSURA_PREDEFINITA) ?>
        <p class="form-hint">Si aggiunge in fondo a ogni email. Può usare i segnaposto comuni.</p>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Salva</button>
            <button type="reset" class="btn btn-secondary">Annulla</button>
        </div>
    </form>
</section>
<?php endif; ?>

<?php if ($corrente === 'segnaposto'): ?>
<section class="card">
    <p class="form-hint">
        Si possono usare in ogni email, nell’oggetto e nel testo. Quelli che non esistono restano scritti
        come sono, così un errore di battitura si vede nella prova invece di sparire.
    </p>
    <table class="data-table tabella-a-capo">
        <thead>
        <tr><th scope="col">Segnaposto</th><th scope="col">Diventa</th></tr>
        </thead>
        <tbody>
        <?php foreach (Modelli::segnapostoComuni() as $segnaposto => $spiegazione): ?>
            <tr>
                <td><code><?= $e($segnaposto) ?></code></td>
                <td><?= $e($spiegazione) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>

<?php foreach (Modelli::GRUPPI as $gruppo => $nomeGruppo): ?>
    <?php if (empty($perGruppo[$gruppo]) || !isset($perGruppo[$gruppo][$corrente])) {
        continue;
    } ?>

    <?php foreach ($perGruppo[$gruppo] as $chiave => $voce): ?>
        <?php if ($corrente !== $chiave) {
            continue;
        } ?>
        <section class="card" id="email-<?= $e($chiave) ?>">

            <?php if ($voce['segnaposto'] !== []): ?>
                <table class="data-table tabella-a-capo">
                    <caption class="sr-only">Segnaposto di questa email</caption>
                    <thead>
                    <tr><th scope="col">Segnaposto</th><th scope="col">Diventa</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($voce['segnaposto'] as $segnaposto => $spiegazione): ?>
                        <tr>
                            <td><code><?= $e($segnaposto) ?></code></td>
                            <td>
                                <?= $e($spiegazione) ?>
                                <?php if (in_array($segnaposto, $voce['obbligatori'], true)): ?>
                                    — non può mancare nel testo
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <?php
            // Il testo predefinito sta gia' nei campi (05/12, Alessandro): in
            // grigio chiaro finche' e' quello, scuro quando ci si clicca o lo
            // si cambia (`email-predefinito.js`). Salvato com'e', o svuotato,
            // vale il predefinito: il server non ne salva una copia.
            [$oggettoPredefinito, $testoPredefinito] = $voce['predefinito'];
            $oggettoSalvato = $testi[$chiave]['oggetto'];
            $testoSalvato = $testi[$chiave]['testo'];
            $personalizzata = $oggettoSalvato !== '' || $testoSalvato !== '';
            ?>
            <form action="/admin/settings/email/testo" method="post" class="form">
                <?= Csrf::field() ?>
                <input type="hidden" name="chiave" value="<?= $e($chiave) ?>">
                <?= $campoPagina ?>

                <label for="oggetto-<?= $e($chiave) ?>">Oggetto</label>
                <input type="text" id="oggetto-<?= $e($chiave) ?>" name="oggetto" maxlength="200"
                       value="<?= $e($oggettoSalvato !== '' ? $oggettoSalvato : $oggettoPredefinito) ?>"
                       data-predefinito="<?= $e($oggettoPredefinito) ?>"
                       class="<?= $oggettoSalvato === '' ? 'campo-predefinito' : '' ?>">

                <?= CampoContato::html('testo-' . $chiave, 'Testo', 'testo', Modelli::MAX_TESTO,
                    $testoSalvato !== '' ? $testoSalvato : $testoPredefinito, 12, false, '',
                    ['class' => $testoSalvato === '' ? 'campo-predefinito' : '', 'data-predefinito' => $testoPredefinito]) ?>
                <p class="form-hint">
                    Svuotando il campo torna il testo predefinito. La chiusura viene aggiunta automaticamente.
                </p>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Salva</button>
                    <button type="reset" class="btn btn-secondary">Annulla</button>
                    <button type="submit" class="btn btn-secondary" formaction="/admin/settings/email/prova">
                        Manda una prova a me
                    </button>
                    <?php if ($personalizzata): ?>
                        <?php /* Fa perdere il testo scritto: rosso e con la conferma. */ ?>
                        <button type="submit" name="azione" value="predefinito" class="link-btn link-btn-danger"
                                onclick="return confirm('Tornare al testo predefinito? Il testo personalizzato di questa email si perde.');">
                            Torna al testo predefinito
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        </section>
    <?php endforeach; ?>
<?php endforeach; ?>

<?php if (isset($elenco[$corrente])): ?>
<p class="form-hint">
    La prova parte<?= $myEmail !== null && $myEmail !== '' ? ' a ' . $e($myEmail) : ' al tuo indirizzo' ?>
    con quello che è scritto nei campi, anche se non l’hai ancora salvato, e con valori di esempio al posto
    dei segnaposto. Le prove degli incontri partono senza il file per il calendario.
</p>
<?php endif; ?>

<script src="<?= App\Core\Risorsa::url('/assets/js/quiz-open-count.js') ?>"></script>
<script src="<?= App\Core\Risorsa::url('/assets/js/email-elenco.js') ?>"></script>
<script src="<?= App\Core\Risorsa::url('/assets/js/email-predefinito.js') ?>"></script>

<?php if ($lastUpdate !== null): ?>
    <p class="form-hint">
        Ultima modifica:
        <?= $e(date('d/m/Y H:i', strtotime((string) $lastUpdate['updated_at'])))
            . ($lastUpdate['full_name'] !== null ? ' — ' . $e((string) $lastUpdate['full_name']) : '') ?>
    </p>
<?php endif; ?>
</div>
</div>
