<?php

declare(strict_types=1);

use App\Core\CampoContato;
use App\Core\CorsiAPagamento;
use App\Core\Csrf;
use App\Core\Donazioni;
use App\Core\Ordinamento;

/**
 * Impostazioni › Pagamenti (06/11, variante A dei due mockup): l'interruttore
 * generale dei corsi a pagamento, il riquadro «Stripe» (chiave degli avvisi,
 * indirizzo da copiare su Stripe, modalita' di prova) e sotto i pagamenti
 * ricevuti, filtrabili per corso. In fondo alle impostazioni «Donazioni»
 * (07/12, Alessandro): il link di Stripe per «Dona» e il testo del
 * riquadro in fondo al corso.
 *
 * @var bool $attivi
 * @var bool $prova
 * @var bool $haChiave
 * @var string $indirizzoAvvisi
 * @var string $indirizzoRitorno
 * @var array|null $lastUpdate
 * @var list<array<string, mixed>> $pagamenti
 * @var list<array{id: int, title: string}> $corsiPagati
 * @var int $corsoScelto
 * @var array{accese: bool, link: string, titolo: string, testo: string, titoloSalvato: bool, testoSalvato: bool, organizzazione: string} $donazioni
 */
?>
<div class="page-header">
    <a href="/admin/settings" class="back-link"><span class="back-link-testo">Impostazioni</span></a>
    <h1>Pagamenti</h1>
    <p class="page-subtitle">I corsi a pagamento: lo studente paga su Stripe e Pistacchio LMS lo iscrive quando il pagamento arriva. E le donazioni all’organizzazione, anche queste su Stripe.</p>
</div>

<?php require __DIR__ . '/../_flash.php'; ?>

<form action="/admin/settings/pagamenti" method="post" class="form">
    <?= Csrf::field() ?>

    <section class="card">
        <h2>Corsi a pagamento</h2>

        <?php /* Il valore nascosto arriva anche a casella spenta: cosi' lo spento
                 si salva come '0', non come «non inviato». */ ?>
        <input type="hidden" name="<?= CorsiAPagamento::KEY ?>" value="0">
        <label class="checkbox-label ruoli-interruttore">
            <input type="checkbox" name="<?= CorsiAPagamento::KEY ?>" value="1" id="pagamenti-attivi"
                   aria-describedby="pagamenti-attivi-cosa" <?= $attivi ? 'checked' : '' ?>>
            <span>
                <span class="ruoli-interruttore-nome">Corsi a pagamento</span>
                <span class="ruoli-interruttore-cosa" id="pagamenti-attivi-cosa">Accesa, i corsi a pagamento pubblicati compaiono nel catalogo con il prezzo. Spenta, i corsi a pagamento non compaiono nel catalogo.</span>
            </span>
        </label>
    </section>

    <section class="card">
        <h2>Stripe</h2>

        <label for="stripe-chiave">Chiave degli avvisi</label>
        <input type="password" id="stripe-chiave" name="<?= CorsiAPagamento::KEY_SEGRETO ?>" autocomplete="off"
               aria-describedby="stripe-chiave-aiuto"
               placeholder="<?= $haChiave ? 'impostata — scrivi qui per sostituirla' : 'nessuna chiave impostata' ?>">
        <p class="form-hint" id="stripe-chiave-aiuto">
            Comincia con «whsec_». Si copia da Stripe, nella pagina dell’endpoint degli avvisi. Se lasci il
            campo vuoto resta quella di prima.
        </p>
        <?php if ($haChiave): ?>
            <label class="checkbox-label">
                <input type="checkbox" name="cancella_chiave" value="1">
                <span>Cancella la chiave salvata (gli avvisi di Stripe verranno rifiutati, e nessuno sarà iscritto dopo aver pagato)</span>
            </label>
        <?php endif; ?>

        <label for="stripe-indirizzo">Indirizzo degli avvisi</label>
        <div class="campo-copia">
            <input type="text" id="stripe-indirizzo" value="<?= htmlspecialchars($indirizzoAvvisi) ?>" readonly
                   aria-describedby="stripe-indirizzo-aiuto">
            <?= App\Core\Copia::comando('stripe-indirizzo', 'l’indirizzo degli avvisi') ?>
        </div>
        <p class="form-hint stripe-eventi" id="stripe-indirizzo-aiuto">
            Da incollare su Stripe come indirizzo dell’endpoint, con gli eventi «checkout.session.completed» e
            «checkout.session.async_payment_succeeded».
        </p>

        <label for="stripe-ritorno">Indirizzo dopo il pagamento</label>
        <div class="campo-copia">
            <input type="text" id="stripe-ritorno" value="<?= htmlspecialchars($indirizzoRitorno) ?>" readonly
                   aria-describedby="stripe-ritorno-aiuto">
            <?= App\Core\Copia::comando('stripe-ritorno', 'l’indirizzo dopo il pagamento') ?>
        </div>
        <p class="form-hint stripe-eventi" id="stripe-ritorno-aiuto">
            Da incollare su Stripe in ogni link di pagamento: «Dopo il pagamento» › reindirizza i clienti al tuo
            sito. È lo stesso per tutti i corsi.
        </p>

        <input type="hidden" name="<?= CorsiAPagamento::KEY_PROVA ?>" value="0">
        <label class="checkbox-label ruoli-interruttore">
            <input type="checkbox" name="<?= CorsiAPagamento::KEY_PROVA ?>" value="1" id="pagamenti-prova"
                   aria-describedby="pagamenti-prova-cosa" <?= $prova ? 'checked' : '' ?>>
            <span>
                <span class="ruoli-interruttore-nome">Modalità di prova</span>
                <span class="ruoli-interruttore-cosa" id="pagamenti-prova-cosa">Accesa, Pistacchio LMS accetta solo i pagamenti di prova di Stripe (link «test_» e carte di prova). Spenta, solo i pagamenti veri.</span>
            </span>
        </label>
    </section>

    <section class="card" id="donazioni">
        <h2>Donazioni</h2>

        <input type="hidden" name="<?= Donazioni::KEY_ATTIVE ?>" value="0">
        <label class="checkbox-label ruoli-interruttore">
            <input type="checkbox" name="<?= Donazioni::KEY_ATTIVE ?>" value="1" id="donazioni-attive"
                   aria-describedby="donazioni-attive-cosa" <?= $donazioni['accese'] ? 'checked' : '' ?>>
            <span>
                <span class="ruoli-interruttore-nome">«Dona»</span>
                <span class="ruoli-interruttore-cosa" id="donazioni-attive-cosa">Accesa, gli studenti vedono «Dona» in fondo al menu e, quando completano un corso, il riquadro qui sotto in fondo al corso. Spenta, non vedono né l’uno né l’altro.</span>
            </span>
        </label>

        <label for="donazioni-link">Link di Stripe per le donazioni</label>
        <input type="text" inputmode="url" id="donazioni-link" name="<?= Donazioni::KEY_LINK ?>" maxlength="<?= Donazioni::MAX_LINK ?>"
               value="<?= htmlspecialchars($donazioni['link']) ?>" aria-describedby="donazioni-link-aiuto">
        <p class="form-hint" id="donazioni-link-aiuto">
            Si crea su Stripe come link di pagamento, scegliendo che sia chi dona a decidere l’importo. Comincia
            con «https://». Si apre in una nuova scheda; non usa la chiave né gli indirizzi qui sopra.
        </p>

        <?php /* Titolo e testo con il predefinito scritto nel campo, in grigio
                 chiaro finche' e' quello: come in Video di benvenuto. */ ?>
        <label for="donazioni-titolo">Titolo del riquadro</label>
        <input type="text" id="donazioni-titolo" name="<?= Donazioni::KEY_TITOLO ?>" maxlength="<?= Donazioni::MAX_TITOLO ?>"
               value="<?= htmlspecialchars($donazioni['titolo']) ?>"
               data-predefinito="<?= htmlspecialchars(Donazioni::TITOLO_PREDEFINITO) ?>"
               class="<?= $donazioni['titoloSalvato'] ? '' : 'campo-predefinito' ?>" aria-describedby="donazioni-titolo-aiuto">
        <p class="form-hint" id="donazioni-titolo-aiuto">
            In fondo al corso completato. Svuotando il campo torna «<?= htmlspecialchars(Donazioni::TITOLO_PREDEFINITO) ?>».
        </p>

        <?= CampoContato::html('donazioni-testo', 'Testo del riquadro', Donazioni::KEY_TESTO, Donazioni::MAX_TESTO,
            $donazioni['testo'], 3, false, '',
            ['class' => $donazioni['testoSalvato'] ? '' : 'campo-predefinito', 'data-predefinito' => Donazioni::TESTO_PREDEFINITO]) ?>
        <p class="form-hint">
            <code>{organizzazione}</code> diventa il nome scritto in Messaggi email › Nome dell’organizzazione, ora
            «<?= htmlspecialchars($donazioni['organizzazione']) ?>». Svuotando il campo torna il testo predefinito.
        </p>
    </section>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Salva</button>
        <a href="/admin/settings" class="btn btn-secondary">Annulla</a>
    </div>
</form>
<?= App\Core\Copia::script() ?>

<?php if ($lastUpdate !== null): ?>
    <p class="form-hint">
        Ultima modifica:
        <?= htmlspecialchars(date('d/m/Y H:i', (int) strtotime((string) $lastUpdate['updated_at'])))
            . ($lastUpdate['full_name'] !== null
                ? ' — ' . htmlspecialchars((string) $lastUpdate['full_name'])
                : '') ?>
    </p>
<?php endif; ?>

<?php
// Le colonne «Studente» ed «Email» si ordinano (26/11, Alessandro): per
// nome, con l'email come spareggio fra omonimi, e per email.
// Senza un ordine scelto restano dal piu' recente, come arrivano.
$pagamenti = array_map(static fn (array $p): array => $p + ['email_mostrata' => (string) ($p['user_email'] ?? $p['email'] ?? '')], $pagamenti);
// Dopo il clic la pagina riparte dalla tabella (26/11), che sta in fondo.
$ordine = Ordinamento::daRichiesta([
    'studente' => ['full_name', Ordinamento::TESTO, 'email_mostrata'],
    'email' => ['email_mostrata', Ordinamento::TESTO],
])->ancora('pagamenti-ricevuti');
$pagamenti = $ordine->applica($pagamenti);
?>
<section class="card pagamenti-ricevuti" id="pagamenti-ricevuti">
    <h2>Pagamenti ricevuti</h2>

    <?php if ($corsiPagati !== []): ?>
        <?php /* Il filtro per corso (06/11, Alessandro): un modulo GET, funziona
                 senza JavaScript. */ ?>
        <form method="get" action="/admin/settings/pagamenti#pagamenti-ricevuti" class="form form-inline">
            <?php /* L'ordine scelto resta filtrando per corso. */ ?>
            <?php if ($ordine->chiave() !== null): ?>
                <input type="hidden" name="ordina" value="<?= htmlspecialchars((string) $ordine->chiave()) ?>">
                <input type="hidden" name="verso" value="<?= htmlspecialchars($ordine->verso()) ?>">
            <?php endif; ?>
            <select name="corso" aria-label="Corso">
                <option value="0">Tutti i corsi</option>
                <?php foreach ($corsiPagati as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $corsoScelto ? 'selected' : '' ?>><?= htmlspecialchars((string) $c['title']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary">Filtra</button>
        </form>
    <?php endif; ?>

    <?php if ($pagamenti === []): ?>
        <p class="empty-state-small"><?= $corsoScelto > 0 ? 'Nessun pagamento per questo corso.' : 'Nessun pagamento ricevuto.' ?></p>
    <?php else: ?>
        <div class="tabella-schede">
        <table class="data-table" role="table">
            <thead role="rowgroup">
            <tr role="row">
                <th scope="col" role="columnheader">Data</th>
                <?= $ordine->th('Studente', 'studente') ?>
                <?= $ordine->th('Email', 'email') ?>
                <th scope="col" role="columnheader">Corso</th>
                <th scope="col" role="columnheader">Importo</th>
                <th scope="col" role="columnheader" class="col-esito">Esito</th>
            </tr>
            </thead>
            <tbody role="rowgroup">
            <?php foreach ($pagamenti as $p): ?>
                <tr role="row">
                    <td role="cell" data-label="Data"><?= htmlspecialchars(date('d/m/Y H:i', (int) strtotime((string) $p['received_at']))) ?></td>
                    <td role="cell" data-label="Studente"><?= $p['full_name'] !== null ? htmlspecialchars((string) $p['full_name']) : '—' ?></td>
                    <?php /* L'email in una colonna sua (26/11, Alessandro): era sotto il nome. */ ?>
                    <td role="cell" data-label="Email"><?= $p['email_mostrata'] !== '' ? htmlspecialchars($p['email_mostrata']) : '—' ?></td>
                    <td role="cell" data-label="Corso"><?= $p['course_title'] !== null ? htmlspecialchars((string) $p['course_title']) : '—' ?></td>
                    <td role="cell" data-label="Importo">
                        <?= htmlspecialchars(CorsiAPagamento::prezzo((int) $p['amount_total'])) ?>
                        <?php if ((int) $p['amount_total'] < (int) $p['amount_subtotal']): ?>
                            <span class="cell-sub">con sconto, su <?= htmlspecialchars(CorsiAPagamento::prezzo((int) $p['amount_subtotal'])) ?></span>
                        <?php endif; ?>
                        <?php if ((int) $p['livemode'] === 0): ?>
                            <span class="cell-sub">di prova</span>
                        <?php endif; ?>
                    </td>
                    <td role="cell" data-label="Esito" class="col-esito">
                        <?php if ($p['esito'] === 'iscritto'): ?>
                            <span class="badge badge-success">Iscrizione completata</span>
                        <?php else: ?>
                            <?php /* La causale (26/11, Alessandro): su computer in un
                                     fumetto che si apre passando con il mouse o
                                     arrivando con Tab sull'etichetta, e si chiude con
                                     Esc; il lettore di schermo la legge con
                                     l'etichetta. Nelle schede del telefono resta
                                     scritta sotto. */ ?>
                            <span class="suggerimento">
                                <span class="badge badge-danger suggerimento-etichetta" tabindex="0"
                                      aria-describedby="causale-<?= (int) $p['id'] ?>">Iscrizione non riuscita<span class="suggerimento-segno" aria-hidden="true">ⓘ</span></span>
                                <span class="suggerimento-testo" id="causale-<?= (int) $p['id'] ?>" role="tooltip"><?= htmlspecialchars((string) $p['motivo']) ?></span>
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</section>

<script src="<?= App\Core\Risorsa::url('/assets/js/suggerimento.js') ?>" defer></script>
<script src="<?= App\Core\Risorsa::url('/assets/js/quiz-open-count.js') ?>"></script>
<script src="<?= App\Core\Risorsa::url('/assets/js/email-predefinito.js') ?>"></script>
