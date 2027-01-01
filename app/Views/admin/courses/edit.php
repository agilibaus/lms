<?php

declare(strict_types=1);

use App\Core\Ritorno;
use App\Core\ContestoStudente;
use App\Core\Quando;
use App\Core\Csrf;
use App\Core\ExStudente;
use App\Core\Icona;
use App\Core\Ordinamento;
use App\Core\Percentuale;

/** @var array $course */
/** @var array $requests */
/** @var array $enrollments */
/** @var array $availableStudents */
/** @var bool|null $bozza il corso e' in bozza: nessuno vi e' iscritto (06/11) */
/** @var bool $canDelete */
/** @var bool|null $supervisore il supervisore (30/10): solo i contenuti, niente iscritti, richieste e report */
$supervisore ??= false;
/** @var list<array<string, mixed>>|null $welcomes null se chi guarda non puo' caricare benvenuti */
/** @var list<array<string, mixed>>|null $bacheca le categorie della bacheca; null se chi guarda non le gestisce */
/** @var bool $tutor il tutor del corso (26/10): il suo benvenuto e i suoi studenti, in sola lettura */
/** @var string|null $presso presso chi e' la bozza (14/11): 'supervisore', 'amministratore', null se pubblicato */
/** @var bool|null $solaLettura chi guarda non ha la bozza presso di se': la legge soltanto (14/11) */
/** @var bool|null $puoInviare il supervisore, con la bozza presso di lui: «Invia all'Amministratore» */
/** @var bool|null $puoRiprendere l'Amministratore, con la bozza presso il supervisore: «Riprendi il corso» */
$presso ??= null;
$solaLettura ??= false;
$puoInviare ??= false;
$puoRiprendere ??= false;

$courseId = (int) $course['id'];

// Due tabelle, due insiemi di chiavi: l'indirizzo ne porta uno alla volta
// e l'altro lascia le sue righe come stanno.
$ordineRichieste = Ordinamento::daRichiesta([
    'richiedente' => ['full_name', Ordinamento::TESTO, 'email'],
    'richiesta' => ['requested_at', Ordinamento::DATA],
]);
$requests = $ordineRichieste->applica($requests);

$ordineIscritti = Ordinamento::daRichiesta([
    'studente' => ['full_name', Ordinamento::TESTO, 'email'],
    'iscritto' => ['enrolled_at', Ordinamento::DATA],
    'progresso' => ['progress_pct', Ordinamento::NUMERO],
]);
$enrollments = $ordineIscritti->applica($enrollments);
?>
<div class="page-header">
    <?php /* Dalla scheda di un gruppo si torna al gruppo (17/11); altrimenti a «Gestione corsi». */ ?>
    <?php
    $ritorno = Ritorno::daRichiesta($_GET, ['scheda-gruppo']);
    $gruppoRitorno = $ritorno !== null ? \App\Models\GroupModel::find($ritorno['id']) : null;
    ?>
    <?php if ($gruppoRitorno !== null): ?>
        <a href="<?= htmlspecialchars(Ritorno::indirizzo($ritorno)) ?>" class="back-link"><span class="back-link-testo"><?= htmlspecialchars((string) $gruppoRitorno['nome_staff']) ?></span></a>
    <?php else: ?>
        <a href="/admin/courses" class="back-link"><span class="back-link-testo">Gestione corsi</span></a>
    <?php endif; ?>
    <h1><?= htmlspecialchars((string) $course['title']) ?></h1>
    <p class="page-subtitle">
        <?php /* La bozza dice presso chi e' (14/11), all'Amministratore e al
                 supervisore; niente «report», che per una bozza e' sempre vuoto. */ ?>
        <?php if ($presso !== null && !$tutor): ?>
            <?= $presso === 'supervisore' ? 'Bozza presso supervisore' : 'Bozza presso Amministratore' ?> ·
            <a href="<?= htmlspecialchars(Ritorno::link('/courses/' . $courseId, 'scheda-corso', $courseId, $_GET)) ?>">gestisci contenuti</a>
        <?php elseif ($supervisore): ?>
            In bozza · <a href="<?= htmlspecialchars(Ritorno::link('/courses/' . $courseId, 'scheda-corso', $courseId, $_GET)) ?>">gestisci contenuti</a>
        <?php else: ?>
            <?= count($enrollments) ?> <?= count($enrollments) === 1 ? 'iscritto' : 'iscritti' ?> ·
            <a href="<?= htmlspecialchars(Ritorno::link('/courses/' . $courseId, 'scheda-corso', $courseId, $_GET)) ?>"><?= $tutor ? 'contenuti' : 'gestisci contenuti' ?></a> ·
            <a href="<?= htmlspecialchars(Ritorno::link('/reports/courses/' . $courseId, 'scheda-corso', $courseId, $_GET)) ?>">report</a>
        <?php endif; ?>
    </p>
</div>

<?php require __DIR__ . '/../_flash.php'; ?>

<?php if ($presso !== null && !$tutor): ?>
    <?php require __DIR__ . '/_passaggio.php'; ?>
<?php endif; ?>

<?php /* Dal 26/10 i dati, la copertina e gli iscritti li gestisce l'admin;
         il tutor qui ha il suo benvenuto e l'elenco dei suoi studenti. */ ?>
<?php if (!$tutor): ?>
<section class="card">
    <form action="/admin/courses/<?= $courseId ?>" method="post" class="form">
        <?= Csrf::field() ?>
        <?php /* Chi non ha la bozza presso di se' la legge (14/11): i campi
                 spenti in un colpo solo, come le risposte di un questionario
                 per lo staff, e niente «Salva» e «Annulla». Il titolo sta
                 dentro: fuori, il suo margine e quello del primo campo si
                 sommavano (29/12). */ ?>
        <fieldset class="campi-sola-lettura" <?= $solaLettura ? 'disabled' : '' ?>>
        <h2>Dati del corso</h2>
        <?php require __DIR__ . '/_fields.php'; ?>
        </fieldset>
        <?php if (!$solaLettura): ?>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Salva</button>
            <button type="reset" class="btn btn-secondary">Annulla</button>
        </div>
        <?php endif; ?>
    </form>
</section>

<?php require __DIR__ . '/_cover.php'; ?>
<?php endif; ?>

<?php if ($welcomes !== null): ?>
    <?php require __DIR__ . '/_welcomes.php'; ?>
<?php endif; ?>

<?php if ($bacheca !== null): ?>
    <?php require __DIR__ . '/_bacheca.php'; ?>
<?php endif; ?>

<?php if ($requests !== [] && !$supervisore): ?>
    <section class="card">
        <h2>Richieste di iscrizione <span class="badge badge-danger"><?= count($requests) ?></span></h2>
        <p class="riquadro-intro">
            Approvando, lo studente viene iscritto e riceve un'email; rifiutando, riceve un avviso.
        </p>

        <?php /* Sotto i 50 rem di spazio diventa un elenco di schede. */ ?>
        <div class="tabella-schede">
        <table class="data-table" role="table">
            <thead role="rowgroup">
            <tr role="row">
                <?= $ordineRichieste->th('Studente', 'richiedente') ?>
                <th scope="col" role="columnheader">Messaggio</th>
                <?= $ordineRichieste->th('Richiesta del', 'richiesta') ?>
                <th scope="col" role="columnheader" class="col-azioni"><span class="sr-only">Azioni</span></th>
            </tr>
            </thead>
            <tbody role="rowgroup">
            <?php foreach ($requests as $request): ?>
                <tr role="row">
                    <td role="cell" data-label="Studente">
                        <?= htmlspecialchars((string) $request['full_name']) ?>
                        <span class="cell-sub"><?= htmlspecialchars((string) $request['email']) ?></span>
                    </td>
                    <td role="cell" data-label="Messaggio"><?= $request['message'] !== null ? nl2br(htmlspecialchars((string) $request['message'])) : '—' ?></td>
                    <td role="cell" data-label="Richiesta del"><?= htmlspecialchars(Quando::dataOra((string) $request['requested_at'])) ?></td>
                    <td role="cell" class="row-actions col-azioni">
                        <form action="/admin/requests/<?= (int) $request['id'] ?>" method="post">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="decision" value="approve">
                            <button type="submit" class="link-btn comando-con-icona"><?= Icona::svg('check-lg') ?>Approva</button>
                        </form>
                        <form action="/admin/requests/<?= (int) $request['id'] ?>" method="post"
                              onsubmit="return confirm('Rifiutare la richiesta? Lo studente riceverà un avviso.');">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="decision" value="reject">
                            <button type="submit" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('x-lg') ?>Rifiuta</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>
<?php endif; ?>

<?php if (!$supervisore): ?>
<section class="card">
    <h2>Iscritti</h2>
    <p class="riquadro-intro">
        <?php if ($tutor): ?>
            I tuoi studenti in questo corso: si iscrivono dai tuoi gruppi. Le altre iscrizioni e le richieste dal
            catalogo le gestisce l’Amministratore.
        <?php elseif ($bozza ?? false): ?>
            Il corso è in bozza: gli studenti si iscrivono quando viene pubblicato. In quel momento vengono iscritti
            i membri dei gruppi a cui è assegnato.
        <?php else: ?>
            Le iscrizioni possono arrivare anche dai gruppi: assegnando il corso a un gruppo, i membri vengono iscritti qui.
        <?php endif; ?>
    </p>

    <?php if ($enrollments === []): ?>
        <p class="empty-state-small">Nessuno studente iscritto.</p>
    <?php else: ?>
        <?php /* Come sopra. */ ?>
        <div class="tabella-schede">
        <table class="data-table" role="table">
            <thead role="rowgroup">
            <tr role="row">
                <?= $ordineIscritti->th('Studente', 'studente') ?>
                <?= $ordineIscritti->th('Iscritto il', 'iscritto') ?>
                <?= $ordineIscritti->th('Progresso', 'progresso') ?>
                <?php if (!$tutor): ?>
                    <th scope="col" role="columnheader" class="col-azioni"><span class="sr-only">Azioni</span></th>
                <?php endif; ?>
            </tr>
            </thead>
            <tbody role="rowgroup">
            <?php foreach ($enrollments as $row): ?>
                <tr role="row">
                    <td role="cell" data-label="Studente">
                        <a href="<?= htmlspecialchars(ContestoStudente::link((int) $row['user_id'], 'gestione', (int) $course['id'], $_GET)) ?>"><?= htmlspecialchars((string) $row['full_name']) ?></a>
                        <span class="cell-sub"><?= htmlspecialchars((string) $row['email']) ?></span>
                        <?php /* Lo studente diventato staff (13/11, variante 3A). */ ?>
                        <?php $exStudente = ExStudente::frase((string) $row['role']); ?>
                        <?php if ($exStudente !== null): ?>
                            <span class="cell-sub"><?= htmlspecialchars($exStudente) ?></span>
                        <?php endif; ?>
                    </td>
                    <td role="cell" data-label="Iscritto il"><?= htmlspecialchars(Quando::dataOra((string) $row['enrolled_at'])) ?></td>
                    <td role="cell" data-label="Progresso">
                        <?= Percentuale::intera($row['progress_pct']) ?>
                        <?php if ($row['completed_at'] !== null): ?>
                            <span class="badge badge-success">Completato</span>
                        <?php endif; ?>
                    </td>
                    <?php if (!$tutor): ?>
                    <td role="cell" class="row-actions col-azioni">
                        <form action="/admin/courses/<?= $courseId ?>/enrollments/<?= (int) $row['user_id'] ?>/delete" method="post"
                              onsubmit="return confirm('Rimuovere l’iscrizione? Progresso, tentativi dei questionari e attestato di questo corso verranno eliminati.');">
                            <?= Csrf::field() ?>
                            <button type="submit" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Rimuovi</button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

    <?php if ($bozza ?? false): ?>
        <?php /* A una bozza non si iscrive nessuno: niente «Iscrivi» (06/11). */ ?>
    <?php elseif ($tutor): ?>
        <?php /* Il tutor non iscrive: lo dice la frase in cima al riquadro. */ ?>
    <?php elseif ($availableStudents !== []): ?>
        <form action="/admin/courses/<?= $courseId ?>/enrollments" method="post" class="form form-inline">
            <?= Csrf::field() ?>
            <select name="user_id" aria-label="Studente da iscrivere">
                <?php foreach ($availableStudents as $student): ?>
                    <option value="<?= (int) $student['id'] ?>">
                        <?= htmlspecialchars((string) $student['full_name']) ?> — <?= htmlspecialchars((string) $student['email']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary">Iscrivi</button>
        </form>
    <?php else: ?>
        <p class="form-hint">Tutti gli studenti registrati sono già iscritti.</p>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($canDelete): ?>
    <?php /* Solo il comando e una breve spiegazione, senza titolo (Elena,
                 07/10): un titolo «Elimina …» sopra un comando «Elimina
                 definitivamente» diceva la stessa cosa due volte. Un `div` e non
                 una `section`: senza titolo non e' una sezione della pagina. */ ?>
    <?php /* Il comando e accanto, a 0,92 rem, che cosa sparisce: come in
             «Elimina gruppo» (30/11, Alessandro). Prima la frase stava sopra,
             a 0,8 rem. */ ?>
    <?php $sparisce = 'Vengono rimossi anche moduli, lezioni, questionari, tentativi e iscrizioni. Gli attestati già rilasciati restano.'; ?>
    <div class="card">
        <?php /* Una bozza presso il supervisore non si elimina (14/11): prima
                 si riprende. Il comando resta, spento. */ ?>
        <?php if ($presso === 'supervisore'): ?>
            <div class="elimina-riga">
                <span class="comando-spento" aria-disabled="true"><?= Icona::svg('trash3') ?>Elimina corso</span>
                <p class="form-hint"><?= $sparisce ?></p>
            </div>
        <?php else: ?>
        <form action="/admin/courses/<?= $courseId ?>/delete" method="post" class="elimina-riga"
              onsubmit="return confirm('Eliminare definitivamente questo corso e i suoi dati? Gli attestati già rilasciati restano.');">
            <?= Csrf::field() ?>
            <button type="submit" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Elimina corso</button>
            <p class="form-hint"><?= $sparisce ?></p>
        </form>
        <?php endif; ?>
    </div>
<?php endif; ?>
