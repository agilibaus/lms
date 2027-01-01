<?php

declare(strict_types=1);

use App\Core\ReportSections;
use App\Core\Ritorno;
use App\Core\ContestoStudente;
use App\Core\Ordinamento;
use App\Core\Icona;
use App\Core\Percentuale;

/** @var array $group */
/** @var array $courses */
/** @var array $members */
/** @var array $rows */

$ordine = Ordinamento::daRichiesta([
    'studente' => ['full_name', Ordinamento::TESTO, 'email'],
    'corso' => ['course_title', Ordinamento::TESTO],
    // Chi non e' iscritto a quel corso non ha una percentuale: quelle
    // righe finiscono in fondo in tutti e due i versi.
    'progresso' => ['progress_pct', Ordinamento::NUMERO],
    'quiz' => ['quizzes_passed', Ordinamento::NUMERO],
    'certificato' => ['certificate_code', Ordinamento::TESTO],
]);
$rows = $ordine->applica($rows);
?>
<div class="page-header">
    <?php
    /* Da Report › Gruppi si torna all'elenco, da Gruppi o dalla scheda del
       gruppo li' (17/11); altrimenti a «Report». */
    [$indietro, $testoIndietro] = Ritorno::indietro($_GET, [
        'elenco-gruppi' => static fn (int $id): string => (string) ReportSections::tutte()['groups']['titolo'],
        'gruppi' => static fn (int $id): string => 'Gruppi',
        'scheda-gruppo' => static fn (int $id): ?string => $id === (int) $group['id'] ? (string) $group['nome_staff'] : null,
    ], '/reports', 'Report');
    ?>
    <a href="<?= htmlspecialchars($indietro) ?>" class="back-link"><span class="back-link-testo"><?= htmlspecialchars($testoIndietro) ?></span></a>
    <h1><?= htmlspecialchars((string) $group['nome_staff']) ?></h1>
    <p class="page-subtitle">
        Tutor: <?= htmlspecialchars((string) ($group['tutor_name'] ?? '—')) ?> ·
        <?php /* Al singolare con uno (24/11), come nella scheda del gruppo. */ ?>
        <?= count($members) === 1 ? '1 membro' : count($members) . ' membri' ?> ·
        <?= count($courses) === 1 ? '1 corso assegnato' : count($courses) . ' corsi assegnati' ?>
    </p>
    <?php /* Stessa tendina dell'elenco dei report: XLSX prima perche' si apre
             con un doppio clic, CSV per chi deve darlo in pasto a un programma.
             `details`/`summary` funziona senza JavaScript. */ ?>
    <p>
        <details class="dropdown">
            <summary class="btn btn-secondary btn-con-icona"><?= Icona::svg('download') ?>Scarica</summary>
            <div class="dropdown-menu">
                <?php if (App\Core\Xlsx::disponibile()): ?>
                    <a href="/reports/groups/<?= (int) $group['id'] ?>/xlsx">XLSX</a>
                <?php endif; ?>
                <a href="/reports/groups/<?= (int) $group['id'] ?>/csv">CSV</a>
            </div>
        </details>
    </p>
</div>

<?php if ($courses === []): ?>
    <p class="empty-state">
        Nessun corso assegnato a questo gruppo: non c'è avanzamento da mostrare.
    </p>
<?php elseif ($rows === []): ?>
    <p class="empty-state">Questo gruppo non ha ancora membri.</p>
<?php else: ?>
    <?php /* Cinque colonne non stanno su un telefono: sotto i 50 rem di
             spazio la tabella diventa un elenco di schede, come nel report
             per corso. I `role` espliciti servono perche' cambiando il
             `display` la tabella perderebbe le proprie semantiche. */ ?>
    <section class="card">
        <h2>Membri (<?= count($members) ?>)</h2>
    <div class="tabella-schede">
    <table class="data-table" role="table">
        <thead role="rowgroup">
        <tr role="row">
            <?= $ordine->th('Studente', 'studente') ?>
            <?= $ordine->th('Corso', 'corso') ?>
            <?= $ordine->th('Progresso', 'progresso', 'col-numero') ?>
            <?= $ordine->th('Questionari superati', 'quiz', 'col-numero') ?>
            <?= $ordine->th('Attestato', 'certificato') ?>
        </tr>
        </thead>
        <tbody role="rowgroup">
        <?php foreach ($rows as $row): ?>
            <tr role="row">
                <td role="cell" data-label="Studente">
                    <a href="<?= htmlspecialchars(ContestoStudente::link((int) $row['user_id'], 'gruppo', (int) $group['id'], $_GET)) ?>"><?= htmlspecialchars((string) $row['full_name']) ?></a>
                    <span class="cell-sub"><?= htmlspecialchars((string) $row['email']) ?></span>
                </td>
                <td role="cell" data-label="Corso"><?= htmlspecialchars((string) $row['course_title']) ?></td>
                <td role="cell" data-label="Progresso" class="col-numero">
                    <?php if ($row['progress_pct'] === null): ?>
                        <span class="badge">Non iscritto</span>
                    <?php else: ?>
                        <?php /* L'etichetta prima del numero: a destra, le
                                 cifre restano incolonnate (23/11). */ ?>
                        <?php if ($row['completed_at'] !== null): ?>
                            <span class="badge badge-success">Completato</span>
                        <?php endif; ?>
                        <?= Percentuale::intera($row['progress_pct']) ?>
                    <?php endif; ?>
                </td>
                <td role="cell" data-label="Questionari superati" class="col-numero"><?= (int) $row['quizzes_passed'] ?>/<?= (int) $row['quizzes_total'] ?></td>
                <td role="cell" data-label="Attestato">
                    <?php if (empty($row['certificate_code'])): ?>
                        —
                    <?php elseif ($row['certificate_revoked_at'] !== null): ?>
                        <span class="badge badge-danger">Revocato</span>
                    <?php else: ?>
                        <code><?= htmlspecialchars((string) $row['certificate_code']) ?></code>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    </section>
<?php endif; ?>

<script src="<?= App\Core\Risorsa::url('/assets/js/dropdown.js') ?>"></script>
