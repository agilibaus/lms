<?php

declare(strict_types=1);

use App\Core\Etichetta;
use App\Core\Ritorno;
use App\Core\Csrf;
use App\Core\Icona;
use App\Core\Ordinamento;
use App\Core\OrphanFiles;
use App\Models\CourseModel;

/** @var array $courses */
/** @var bool $canCreate */
/** @var bool $canDelete */
/** @var int $pendingRequests */
/** @var bool $tutor il tutor (26/10): i corsi dei suoi gruppi, per il benvenuto e i suoi studenti */
/** @var bool|null $supervisore il supervisore (30/10): i corsi in bozza, solo i contenuti */
$supervisore ??= false;

$ordine = Ordinamento::daRichiesta([
    'titolo' => ['title', Ordinamento::TESTO],
    // Pubblicato o bozza: un clic raggruppa le bozze da una parte. A parita',
    // la modalita' di iscrizione (10/10, Alessandro): la colonna le mostra
    // tutte e due, e ordinata sulla sola prima l'ordine dentro «pubblicato»
    // sembrava casuale. Fino al 05/11 lo spareggio era il dato,
    // `enrollment_mode`, che cadeva nello stesso ordine delle etichette;
    // con «a pagamento» (06/11, `paid`) non piu': lo spareggio e' l'etichetta
    // mostrata, e `ordinamento_pagine.js` lo verifica sul testo.
    // Dal 14/11 gli stati sono tre, e l'ordine e' quello delle parole
    // mostrate: «Bozza presso Amministratore», «Bozza presso supervisore»,
    // «Pubblicato». Le bozze restano raggruppate da una parte.
    // Dal 24/11 (Alessandro) stato e iscrizione stanno in due colonne, e
    // ognuna si ordina per conto suo; a parita', il titolo.
    'stato' => ['stato_etichetta', Ordinamento::TESTO, 'title'],
    'iscrizione' => ['modalita_etichetta', Ordinamento::TESTO, 'title'],
]);
$courses = array_map(
    static fn (array $c): array => $c + [
        // Senza «Iscrizione», che sta nell'intestazione della colonna (24/11).
        'modalita_etichetta' => CourseModel::enrollmentLabelBreve($c['enrollment_mode'] ?? 'closed'),
        'stato_etichetta' => (int) $c['is_published'] === 1
            ? 'Pubblicato'
            : (($c['presso'] ?? '') === 'supervisore' ? 'Bozza presso supervisore' : 'Bozza presso Amministratore'),
    ],
    $courses
);
$courses = $ordine->applica($courses);
?>
<div class="page-header">
    <h1>Gestione corsi</h1>
    <?php if ($tutor): ?>
        <p class="page-subtitle">I corsi dei tuoi gruppi: il tuo benvenuto e i tuoi studenti. I contenuti li modifica l’Amministratore.</p>
    <?php elseif (App\Auth\Auth::hasRole('supervisore')): ?>
        <p class="page-subtitle">Creazione dei corsi, che pubblica l’Amministratore. I contenuti (moduli, lezioni, questionari) si gestiscono dalla scheda del corso.</p>
    <?php else: ?>
        <p class="page-subtitle">Creazione, pubblicazione e iscrizioni. I contenuti (moduli, lezioni, questionari) si gestiscono dalla scheda del corso.</p>
    <?php endif; ?>
    <?php if ($canCreate): ?>
        <p><a href="/admin/courses/create" class="btn btn-primary btn-con-icona"><?= Icona::svg('plus-lg') ?>Nuovo corso</a></p>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../_flash.php'; ?>

<?php if ($pendingRequests > 0): ?>
    <div class="alert alert-warning">
        <?php /* Con una sola richiesta, al singolare (29/10: «Ci sono 1 richieste»). */ ?>
        <?php if ($pendingRequests === 1): ?>
            C’è 1 richiesta di iscrizione in attesa: la trovi nella scheda del corso interessato.
        <?php else: ?>
            Ci sono <?= (int) $pendingRequests ?> richieste di iscrizione in attesa: le trovi nella scheda dei corsi interessati.
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($courses === []): ?>
    <p class="empty-state">Nessun corso.</p>
<?php else: ?>
    <?php /* Sotto i 50 rem diventa un elenco di schede, come i gruppi: a 320 px
             titolo, due etichette e tre comandi non stanno in quattro colonne. */ ?>
    <?php /* Nel riquadro bianco, come i report (30/10, Alessandro): ogni elenco sta in un riquadro. */ ?>
    <div class="tabella-schede card">
    <table class="data-table" role="table">
        <thead role="rowgroup">
        <?php /* «Stato» e «Iscrizione» in due colonne (24/11, Alessandro): erano
                 due etichette nella stessa cella, «Stato». */ ?>
        <tr role="row"><?= $ordine->th('Titolo', 'titolo') ?><?= $ordine->th('Stato', 'stato') ?><?= $ordine->th('Iscrizione', 'iscrizione') ?><th scope="col" role="columnheader" class="col-azioni"><span class="sr-only">Azioni</span></th></tr>
        </thead>
        <tbody role="rowgroup">
        <?php foreach ($courses as $course): ?>
            <tr role="row">
                <td role="cell" data-label="Titolo">
                    <?php /* Dal 26/10 il tutor vede qui solo i corsi dei suoi gruppi,
                             e la pagina del corso gli mostra il suo benvenuto e i
                             suoi studenti. */ ?>
                    <a href="/admin/courses/<?= (int) $course['id'] ?>/edit"><?= htmlspecialchars((string) $course['title']) ?></a>
                    <span class="cell-sub">/<?= htmlspecialchars((string) $course['slug']) ?></span>
                </td>
                <td role="cell" data-label="Stato">
                    <?php /* Tre stati dal 14/11 (Alessandro): pubblicato, o bozza
                             presso chi la modifica. */ ?>
                    <span class="badge<?= (int) $course['is_published'] === 1 ? ' badge-success' : '' ?>"><?= htmlspecialchars(Etichetta::maiuscola((string) $course['stato_etichetta'])) ?></span>
                </td>
                <td role="cell" data-label="Iscrizione">
                    <?php /* Anche l'iscrizione chiusa ha la sua etichetta: prima la
                             riga taceva, e un corso pubblicato ma chiuso sembrava
                             disponibile agli studenti mentre nel catalogo non
                             compare affatto. */ ?>
                    <?php $mode = $course['enrollment_mode'] ?? 'closed'; ?>
                    <?php /* «a pagamento» (06/11): finche' il pagamento con Stripe non c'e',
                             il corso non compare nel catalogo e lo iscrive l'admin. */ ?>
                    <?php /* «Iscrizione gratuita» in verde, come nel catalogo (23/11). */ ?>
                    <span class="badge<?= $mode === 'open' ? ' badge-success' : '' ?>"
                          title="<?= match ($mode) {
                              'closed' => 'Non compare nel catalogo: iscrive solo lo staff, o l\'assegnazione a un gruppo',
                              'paid' => \App\Core\CorsiAPagamento::attivi()
                                  ? 'Compare nel catalogo degli studenti, con il prezzo, se è pubblicato'
                                  : 'Non compare nel catalogo: i corsi a pagamento sono spenti in Impostazioni › Pagamenti',
                              default => 'Compare nel catalogo degli studenti',
                          } ?>">
                        <?= htmlspecialchars((string) $course['modalita_etichetta']) ?>
                    </span>
                </td>
                <td role="cell" class="row-actions col-azioni">
                    <a href="<?= htmlspecialchars(Ritorno::link('/courses/' . (int) $course['id'], 'gestione-corsi', 0, $_GET)) ?>">Contenuti</a>
                    <?php if (!$supervisore && (int) $course['is_published'] === 0): ?>
                        <?php /* Una bozza non ha iscritti, e il suo report e' sempre
                                 vuoto: il comando resta, spento (14/11). */ ?>
                        <span class="comando-spento" aria-disabled="true"><?= Icona::svg('bar-chart') ?>Report</span>
                    <?php elseif (!$supervisore): ?>
                        <a href="<?= htmlspecialchars(Ritorno::link('/reports/courses/' . (int) $course['id'], 'gestione-corsi', 0, $_GET)) ?>" class="comando-con-icona"><?= Icona::svg('bar-chart') ?>Report</a>
                    <?php endif; ?>
                    <?php if ($canDelete && (int) $course['is_published'] === 0 && ($course['presso'] ?? '') === 'supervisore'): ?>
                        <?php /* Una bozza presso il supervisore non si elimina: prima
                                 l'Amministratore la riprende (14/11). Spento, allo
                                 stesso posto; al telefono a destra, come acceso. */ ?>
                        <span class="comando-spento comando-spento-elimina" aria-disabled="true"><?= Icona::svg('trash3') ?>Elimina</span>
                    <?php elseif ($canDelete): ?>
                        <form action="/admin/courses/<?= (int) $course['id'] ?>/delete" method="post"
                              onsubmit="return confirm('Eliminare definitivamente questo corso e i suoi dati? Gli attestati già rilasciati restano.');">
                            <?= Csrf::field() ?>
                            <button type="submit" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Elimina</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>

<?php if (!$tutor && !$supervisore): ?>
<?php
// Riepilogo dei file caricati che nessuna lezione usa piu'. Sta qui, in un
// punto solo del pannello, perche' il calcolo legge le cartelle di /storage
// e ripeterlo a ogni pagina sarebbe spreco.
$scollegati = OrphanFiles::summary();
?>
<section class="card orphan-summary">
    <h2>File sul server non collegati a nessuna lezione o questionario</h2>

    <?php if ($scollegati['total']['count'] === 0): ?>
        <p class="riquadro-intro">Nessuno: ogni file caricato è usato da una lezione o da un questionario.</p>
    <?php else: ?>
        <p class="riquadro-intro">
            Restano <strong><?= (int) $scollegati['total']['count'] ?></strong> file per
            <strong><?= htmlspecialchars(OrphanFiles::humanSize($scollegati['total']['bytes'])) ?></strong>.
            Si creano togliendo dalla lezione un video (senza eliminarlo) o un contenuto H5P,
            sostituendone uno, o eliminando un corso, un modulo, una lezione o un questionario.
            Vanno cancellati a mano dal server.
        </p>

        <table class="data-table">
            <thead>
            <tr><th>Cartella</th><th>File</th><th>Spazio</th></tr>
            </thead>
            <tbody>
            <?php foreach ($scollegati['folders'] as $nome => $dati): ?>
                <?php if ($dati['count'] === 0) { continue; } ?>
                <tr>
                    <td><code>storage/<?= htmlspecialchars((string) $nome) ?></code></td>
                    <td><?= (int) $dati['count'] ?></td>
                    <td><?= htmlspecialchars(OrphanFiles::humanSize($dati['bytes'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
<?php endif; ?>
