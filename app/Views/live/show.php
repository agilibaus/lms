<?php

declare(strict_types=1);

use App\Auth\Auth;
use App\Controllers\GroupPageController;
use App\Models\GroupModel;
use App\Models\LiveSessionModel;
use App\Core\Ritorno;
use App\Core\Csrf;
use App\Core\Mail\CodaEmail;
use App\Core\Ordinamento;
use App\Core\Icona;
use App\Core\SerieIncontri;

/** @var array $session */
/** @var bool $canManage */
/** @var bool $vedePresenze chi organizza, e l'assistente in sola lettura (26/10) */
/** @var array $participants */
/** @var array<int, array{joined_at: string|null, source: string}> $attendance */
/** @var bool $hasJoined */
/** @var list<array<string, mixed>> $successivi gli incontri dopo, nella stessa serie (29/12) */
/** @var bool|null $inBozza il corso dell'incontro e' in bozza: niente inviti (06/11) */

$id = (int) $session['id'];
$startsAt = new DateTimeImmutable((string) $session['starts_at']);
$endsAt = new DateTimeImmutable((string) $session['ends_at']);
$now = new DateTimeImmutable('now');

/*
 * La presenza non sta nella riga del partecipante: sta in `$attendance`,
 * indicizzata per identificativo. Per ordinarci sopra si porta dentro alla
 * riga, invece di insegnare all'ordinamento a guardare in un secondo
 * elenco — sarebbe una cosa in piu' che puo' rompersi, per una pagina sola.
 */
$participants = array_map(
    static function (array $p) use ($attendance): array {
        $r = $attendance[(int) $p['id']] ?? null;

        return $p + [
            'ingresso' => $r === null ? null : $r['joined_at'],
            'origine' => $r === null || $r['joined_at'] === null ? null : $r['source'],
        ];
    },
    $participants
);

$ordine = Ordinamento::daRichiesta([
    'partecipante' => ['full_name', Ordinamento::TESTO, 'email'],
    'ingresso' => ['ingresso', Ordinamento::DATA],
    'origine' => ['origine', Ordinamento::TESTO],
]);
$participants = $ordine->applica($participants);
$isPast = $endsAt < $now;
// La finestra d'ingresso arriva dalla query, come in tutte le altre
// pagine: `LiveSessionModel::FINESTRA_SELECT`.
$apribile = (bool) ($session['joinable'] ?? false);
?>
<div class="page-header">
    <?php
    /* Da dove si arriva (17/11): dall'Agenda, dalla pagina del gruppo o dal
       report dell'incontro si torna li'; altrimenti a «Sessioni live». Il
       testo e' il titolo della pagina a cui si torna. */
    $ritorno = Ritorno::daRichiesta($_GET, ['agenda', 'gruppo', 'report-incontro']);
    $indietro = ['/live', 'Sessioni live'];
    if ($ritorno !== null && $ritorno['da'] === 'agenda') {
        $indietro = [Ritorno::indirizzo($ritorno), 'Agenda'];
    } elseif ($ritorno !== null && $ritorno['da'] === 'report-incontro' && $ritorno['id'] === (int) $session['id']) {
        $indietro = [Ritorno::indirizzo($ritorno), (string) $session['title']];
    } elseif ($ritorno !== null && $ritorno['da'] === 'gruppo' && ($gruppoRitorno = GroupModel::find($ritorno['id'])) !== null) {
        $indietro = [Ritorno::indirizzo($ritorno), GroupPageController::titoloPerChiGuarda($gruppoRitorno)];
    }
    ?>
    <a href="<?= htmlspecialchars($indietro[0]) ?>" class="back-link"><span class="back-link-testo"><?= htmlspecialchars($indietro[1]) ?></span></a>
    <h1><?= htmlspecialchars((string) $session['title']) ?></h1>
    <p class="page-subtitle">
        <?= htmlspecialchars($startsAt->format('d/m/Y H:i')) ?>–<?= htmlspecialchars($endsAt->format('H:i')) ?>
        <?php if (!empty($session['course_title'])): ?>
            · <?= htmlspecialchars((string) $session['course_title']) ?> / <?= htmlspecialchars((string) $session['module_title']) ?>
        <?php endif; ?>
        <?php if (!empty($session['group_name'])): ?>
            · Gruppo <?= htmlspecialchars((string) $session[Auth::hasRole('studente') ? 'group_name' : 'group_name_staff']) ?>
        <?php endif; ?>
    </p>
</div>

<?php require __DIR__ . '/../admin/_flash.php'; ?>

<?php if (!empty($session['description'])): ?>
    <p class="course-description"><?= nl2br(htmlspecialchars((string) $session['description'])) ?></p>
<?php endif; ?>

<section class="card">
    <?php /* Il titolo e la frase dicono che cosa fare (02/01/2027,
             Alessandro); da dove viene il link interessa solo a chi
             organizza. A incontro finito il titolo da' la notizia, e del
             link non si parla piu'. */ ?>
    <h2><?= $isPast ? 'Incontro concluso' : (!empty($session['meet_link']) ? 'Partecipa all’incontro' : 'Collegamento') ?></h2>

    <?php if ($isPast): ?>
        <p class="riquadro-intro">Non è più possibile entrare.<?= $hasJoined ? ' Il tuo ingresso è stato registrato.' : '' ?></p>
    <?php elseif (!empty($session['meet_link'])): ?>
        <?php if ($canManage): ?>
            <p class="riquadro-intro">
                <?= !empty($session['google_event_id'])
                    ? 'Link creato da Google Calendar insieme all’evento.'
                    : 'Link inserito manualmente: questa sessione non è sincronizzata con Google Calendar.' ?>
            </p>
        <?php endif; ?>
        <?php if ($apribile): ?>
            <?php /* La riunione si apre in una seconda scheda: chiudendo Meet si
                     ritrova Pistacchio dov'era, senza dover tornare indietro.
                     Google non offre un modo per rimandare al mittente chi esce
                     dalla riunione, quindi la scheda separata e' l'unico ritorno
                     che non dipende da un gesto dell'utente. */ ?>
            <p>
                <a href="/live/<?= $id ?>/join" class="btn btn-primary btn-con-icona"
                   target="_blank" rel="noopener"><?= Icona::svg('camera-video') ?>Entra nella sessione</a>
            </p>
            <p class="form-hint">Si apre in una nuova scheda: questa pagina resta aperta.</p>
        <?php else: ?>
            <?php $daQuando = $startsAt->modify('-' . LiveSessionModel::MINUTI_PRIMA . ' minutes'); ?>
            <p class="riquadro-intro">
                Potrai entrare il <?= htmlspecialchars($daQuando->format('d/m/Y')) ?> dalle <?= htmlspecialchars($daQuando->format('H:i')) ?>,
                <?= LiveSessionModel::MINUTI_PRIMA ?> minuti prima dell’inizio. Torna su questa pagina: troverai il pulsante «Entra nella sessione».
            </p>
            <?php if (Auth::hasRole('studente')): ?>
                <p><a href="/agenda/evento/<?= $id ?>.ics">Aggiungi al calendario</a></p>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($hasJoined): ?>
            <p class="form-hint">Il tuo ingresso è stato registrato.</p>
        <?php endif; ?>
    <?php else: ?>
        <p class="empty-state-small">Nessun link Meet associato a questa sessione.</p>
        <?php if ($canManage): ?>
            <form action="/live/<?= $id ?>/sync" method="post" class="form-inline">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-secondary">Crea l’evento su Google Calendar</button>
            </form>
            <p class="form-hint">In alternativa, inserisci un link manuale dalla pagina di modifica.</p>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php /* Gli inviti partono da soli (06/12, Alessandro): niente pulsante, solo
         quanti l'hanno ricevuto. */ ?>
<?php if ($canManage && !$isPast): ?>
    <section class="card">
        <h2>Inviti</h2>
        <?php if ($inBozza ?? false): ?>
            <p class="riquadro-intro">Il corso è in bozza: gli inviti vengono inviati automaticamente quando viene pubblicato.</p>
        <?php else: ?>
            <p class="riquadro-intro">
                Gli inviti vengono inviati automaticamente quando l’incontro viene creato e, entro
                <?= CodaEmail::MINUTI_DEL_GIRO ?> minuti, a chi entra nel gruppo o nel corso dopo.
                A chi è importato da un file arrivano dopo «Il tuo accesso».
                Non contengono il link Meet: lo studente entra da questa pagina, con «Entra».
            </p>
            <p>Ricevuto da <?= (int) ($invitati ?? 0) ?> su <?= count($participants) ?> <?= count($participants) === 1 ? 'partecipante' : 'partecipanti' ?>.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($vedePresenze): ?>
    <section class="card">
        <h2>Presenze</h2>
        <p class="riquadro-intro">
            <?php if ($canManage): ?>
                L’ingresso viene registrato quando lo studente apre il Meet da questa piattaforma; qui puoi
                correggerlo o segnare le presenze a mano, anche a sessione conclusa.
            <?php else: ?>
                L’ingresso viene registrato quando lo studente apre il Meet da questa piattaforma.
            <?php endif; ?>
        </p>

        <?php if ($participants === []): ?>
            <p class="empty-state-small">Nessun partecipante atteso: il modulo o il gruppo collegati non hanno iscritti.</p>
        <?php else: ?>
            <?php /* Sotto i 50 rem di spazio diventa un elenco di schede. */ ?>
            <div class="tabella-schede">
            <table class="data-table" role="table">
                <thead role="rowgroup">
                <tr role="row">
                    <?= $ordine->th('Partecipante', 'partecipante') ?>
                    <?= $ordine->th('Ingresso', 'ingresso') ?>
                    <?= $ordine->th('Origine', 'origine') ?>
                    <?php if ($canManage): ?>
                        <th scope="col" role="columnheader" class="col-azioni"><span class="sr-only">Azioni</span></th>
                    <?php endif; ?>
                </tr>
                </thead>
                <tbody role="rowgroup">
                <?php foreach ($participants as $participant): ?>
                    <?php
                    $record = $attendance[(int) $participant['id']] ?? null;
                    $present = $record !== null && $record['joined_at'] !== null;
                    ?>
                    <tr role="row">
                        <td role="cell" data-label="Partecipante">
                            <?= htmlspecialchars((string) $participant['full_name']) ?>
                            <span class="cell-sub"><?= htmlspecialchars((string) $participant['email']) ?></span>
                        </td>
                        <td role="cell" data-label="Ingresso">
                            <?php if ($present): ?>
                                <?= htmlspecialchars((new DateTimeImmutable((string) $record['joined_at']))->format('d/m/Y H:i')) ?>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td role="cell" data-label="Origine">
                            <?php if ($present): ?>
                                <span class="badge <?= $record['source'] === 'manual' ? '' : 'badge-success' ?>">
                                    <?= $record['source'] === 'manual' ? 'Segnata dal tutor' : 'Piattaforma' ?>
                                </span>
                            <?php else: ?>
                                <span class="badge badge-danger">Assente</span>
                            <?php endif; ?>
                        </td>
                        <?php if ($canManage): ?>
                        <td role="cell" class="row-actions col-azioni">
                            <form action="/live/<?= $id ?>/attendance/<?= (int) $participant['id'] ?>" method="post">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="present" value="<?= $present ? '0' : '1' ?>">
                                <button type="submit" class="link-btn">
                                    <?= $present ? 'Segna assente' : 'Segna presente' ?>
                                </button>
                            </form>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($canManage): ?>
    <?php /* Solo il comando e una breve spiegazione, senza titolo (Elena,
                 07/10): un titolo «Elimina …» sopra un comando «Elimina
                 definitivamente» diceva la stessa cosa due volte. Un `div` e non
                 una `section`: senza titolo non e' una sezione della pagina. */ ?>
    <?php /* Il comando e accanto, a 0,92 rem, che cosa sparisce: come in
             «Elimina gruppo» (30/11, Alessandro). */ ?>
    <?php /* Un incontro di una serie si elimina da solo o con i successivi
             (29/12, Alessandro): un comando solo e una casella. La casella sta
             in uno spazio largo come il cestino, cosi' le due scritte
             cominciano sulla stessa verticale. */ ?>
    <?php
    $conferma = htmlspecialchars(App\Core\Mail\LiveSessionNotifier::confermaElimina($isPast), ENT_QUOTES);
    ?>
    <div class="card">
        <?php if ($successivi === []): ?>
        <form action="/live/<?= $id ?>/delete" method="post" class="elimina-riga" onsubmit="return confirm('<?= $conferma ?>');">
        <?php else: ?>
        <form action="/live/<?= $id ?>/delete" method="post" class="form"
              onsubmit="return confirm(this.successivi.checked ? '<?= htmlspecialchars(SerieIncontri::confermaElimina($successivi), ENT_QUOTES) ?>' : '<?= $conferma ?>');">
        <div class="elimina-riga">
        <?php endif; ?>
            <?= Csrf::field() ?>
            <button type="submit" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Elimina sessione</button>
            <p class="form-hint">Viene rimosso anche l’evento su Google Calendar, se collegato.</p>
        <?php if ($successivi !== []): ?>
        </div>
        <fieldset class="checkbox-group">
            <label class="ripeti-scelta">
                <span class="comando-con-icona">
                    <span class="icona ripeti-valore"><input type="checkbox" name="successivi" value="1" autocomplete="off"></span>
                    <span><?= htmlspecialchars(SerieIncontri::casella('Elimina', $successivi)) ?></span>
                </span>
            </label>
        </fieldset>
        <?php endif; ?>
        </form>
    </div>
<?php endif; ?>
