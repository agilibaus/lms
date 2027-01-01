<?php

declare(strict_types=1);

use App\Core\ReportSections;
use App\Core\Ritorno;
use App\Core\ContestoStudente;
use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\ExStudente;
use App\Core\Ordinamento;
use App\Core\Icona;
use App\Core\Percentuale;

/** @var array $course */
/** @var array $rows */
/** @var array{lessons: int, quizzes: int, incontri: bool, attestato: bool} $totals */
/** @var App\Core\FiltroGruppo $filtro il menu «Gruppo» (26/12) */
/** @var list<array<string, mixed>>|null $materiali */

$materiali ??= [];

// «Lezioni» e «Quiz superati» mostrano «3/12»: si ordinano sul numero di
// sinistra, perche' il denominatore e' uguale per tutta la tabella.
$ordine = Ordinamento::daRichiesta([
    'studente' => ['full_name', Ordinamento::TESTO, 'email'],
    'progresso' => ['progress_pct', Ordinamento::NUMERO],
    'lezioni' => ['lessons_completed', Ordinamento::NUMERO],
    'incontri' => ['incontri_fatti', Ordinamento::NUMERO],
    'quiz' => ['quizzes_passed', Ordinamento::NUMERO],
    'certificato' => ['certificate_code', Ordinamento::TESTO],
]);
$rows = $ordine->applica($rows);

// I materiali (17/11) si ordinano per conto loro, con chiavi che la tabella
// degli iscritti non riconosce: l'indirizzo ne porta una alla volta, e
// l'altra tabella resta com'e'. Senza ordine, quello del corso.
$ordineMateriali = Ordinamento::daRichiesta([
    'materiale' => ['file_name', Ordinamento::TESTO],
    'lezione' => ['lesson_title', Ordinamento::TESTO],
    'scaricato' => ['quanti', Ordinamento::NUMERO],
]);
$materiali = $ordineMateriali->applica(array_map(
    static fn (array $m): array => $m + ['quanti' => count($m['scaricati'])],
    $materiali
));
?>
<div class="page-header">
    <?php
    /* Da Report › Corsi si torna all'elenco, da Gestione corsi o dalla
       scheda del corso li' (17/11); altrimenti a «Report». */
    [$indietro, $testoIndietro] = Ritorno::indietro($_GET, [
        'elenco-corsi' => static fn (int $id): string => (string) ReportSections::tutte()['courses']['titolo'],
        'gestione-corsi' => static fn (int $id): string => 'Gestione corsi',
        'scheda-corso' => static fn (int $id): ?string => $id === (int) $course['id'] ? (string) $course['title'] : null,
    ], '/reports', 'Report');
    ?>
    <a href="<?= htmlspecialchars($indietro) ?>" class="back-link"><span class="back-link-testo"><?= htmlspecialchars($testoIndietro) ?></span></a>
    <h1><?= htmlspecialchars((string) $course['title']) ?></h1>
    <p class="page-subtitle">
        <?= (int) $totals['lessons'] ?> <?= (int) $totals['lessons'] === 1 ? 'lezione' : 'lezioni' ?> ·
        <?= (int) $totals['quizzes'] ?> <?= (int) $totals['quizzes'] === 1 ? 'questionario' : 'questionari' ?> ·
        <?= count($rows) ?> <?= count($rows) === 1 ? 'iscritto' : 'iscritti' ?>
    </p>
    <?php /* Stessa tendina dell'elenco dei report: XLSX prima perche' si apre
             con un doppio clic, CSV per chi deve darlo in pasto a un programma.
             `details`/`summary` funziona senza JavaScript. In un `div`, non in
             un `p`: un `details` dentro un paragrafo lo chiude, e il
             paragrafo restava vuoto. */ ?>
    <div class="report-comandi">
        <details class="dropdown">
            <summary class="btn btn-secondary btn-con-icona"><?= Icona::svg('download') ?>Scarica</summary>
            <div class="dropdown-menu">
                <?php if (App\Core\Xlsx::disponibile()): ?>
                    <a href="<?= htmlspecialchars($filtro->indirizzo('/reports/courses/' . (int) $course['id'] . '/xlsx')) ?>">XLSX</a>
                <?php endif; ?>
                <a href="<?= htmlspecialchars($filtro->indirizzo('/reports/courses/' . (int) $course['id'] . '/csv')) ?>">CSV</a>
            </div>
        </details>
        <?php /* Un collegamento a un'altra pagina, senza icona (vocabolario
                 delle icone in `Icona`). */ ?>
        <a href="<?= htmlspecialchars($filtro->indirizzo('/reports/courses/' . (int) $course['id'] . '/griglia')) ?>" class="btn btn-secondary">Griglia del corso</a>
        <?php if ((int) $totals['quizzes'] > 0 && \App\Auth\StudentScope::vedeITentativi()): ?>
            <a href="<?= htmlspecialchars($filtro->indirizzo('/reports/courses/' . (int) $course['id'] . '/questionari')) ?>" class="btn btn-secondary">Questionari del corso</a>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($_SESSION['flash_success'])): ?>
    <div class="alert alert-success"><?= htmlspecialchars($_SESSION['flash_success']) ?></div>
    <?php unset($_SESSION['flash_success']); ?>
<?php endif; ?>

<?php if (!empty($_SESSION['flash_error'])): ?>
    <div class="alert alert-error"><?= htmlspecialchars($_SESSION['flash_error']) ?></div>
    <?php unset($_SESSION['flash_error']); ?>
<?php endif; ?>

<?php require __DIR__ . '/_filtro_gruppo.php'; ?>

<?php if ($rows === []): ?>
    <p class="empty-state">Nessuno studente iscritto<?= $filtro->scelta() === null ? ' a questo corso' : ' in questa scelta' ?>.</p>
<?php else: ?>
    <?php /* Sei colonne su un telefono non ci stanno: sotto i 50 rem di
             spazio la tabella diventa un elenco di schede. I `role` espliciti
             servono perché cambiando il `display` la tabella perderebbe le
             proprie semantiche. */ ?>
    <section class="card">
        <h2>Iscritti (<?= count($rows) ?>)</h2>
    <div class="tabella-schede">
    <table class="data-table" role="table">
        <thead role="rowgroup">
        <tr role="row">
            <?= $ordine->th('Studente', 'studente') ?>
            <?= $ordine->th('Progresso', 'progresso', 'col-numero') ?>
            <?= $ordine->th('Lezioni', 'lezioni', 'col-numero') ?>
            <?php if ($totals['incontri']): ?>
                <?= $ordine->th('Incontri', 'incontri', 'col-numero') ?>
            <?php endif; ?>
            <?= $ordine->th('Questionari superati', 'quiz', 'col-numero') ?>
            <?php /* Mai un attestato in questo corso (31/12): niente colonna di trattini. */ ?>
            <?php if ($totals['attestato']): ?>
                <?= $ordine->th('Attestato', 'certificato') ?>
            <?php endif; ?>
            <th scope="col" role="columnheader" class="col-azioni"><span class="sr-only">Azioni</span></th>
        </tr>
        </thead>
        <tbody role="rowgroup">
        <?php foreach ($rows as $row): ?>
            <tr role="row">
                <td role="cell" data-label="Studente">
                    <a href="<?= htmlspecialchars(ContestoStudente::link((int) $row['user_id'], 'corso', (int) $course['id'], $_GET)) ?>"><?= htmlspecialchars((string) $row['full_name']) ?></a>
                    <span class="cell-sub"><?= htmlspecialchars((string) $row['email']) ?></span>
                    <?php /* Lo studente diventato staff (13/11, variante 3A). */ ?>
                    <?php $exStudente = ExStudente::frase((string) $row['role']); ?>
                    <?php if ($exStudente !== null): ?>
                        <span class="cell-sub"><?= htmlspecialchars($exStudente) ?></span>
                    <?php endif; ?>
                </td>
                <?php /* L'etichetta prima del numero: a destra, le cifre
                         restano incolonnate (23/11). */ ?>
                <?php /* In un elemento solo: sul telefono la percentuale finiva
                         sotto «Progresso» (26/12). */ ?>
                <td role="cell" data-label="Progresso" class="col-numero"><span>
                    <?php if ($row['completed_at'] !== null): ?>
                        <span class="badge badge-success">Completato</span>
                    <?php endif; ?>
                    <?= Percentuale::intera($row['progress_pct']) ?>
                </span></td>
                <td role="cell" data-label="Lezioni" class="col-numero"><?= (int) $row['lessons_completed'] ?>/<?= (int) $totals['lessons'] ?></td>
                <?php if ($totals['incontri']): ?>
                    <td role="cell" data-label="Incontri" class="col-numero"><?= (int) $row['incontri_fatti'] ?>/<?= (int) $row['incontri_totale'] ?></td>
                <?php endif; ?>
                <td role="cell" data-label="Questionari superati" class="col-numero"><?= (int) $row['quizzes_passed'] ?>/<?= (int) $totals['quizzes'] ?></td>
                <?php if ($totals['attestato']): ?>
                <td role="cell" data-label="Attestato">
                    <?php if (empty($row['certificate_code'])): ?>
                        —
                    <?php elseif ($row['certificate_revoked_at'] !== null): ?>
                        <span class="badge badge-danger">Revocato</span>
                    <?php else: ?>
                        <code><?= htmlspecialchars((string) $row['certificate_code']) ?></code>
                    <?php endif; ?>
                </td>
                <?php endif; ?>
                <td role="cell" class="col-azioni row-actions">
                    <?php /* Solo a uno studente (13/11): a chi e' diventato staff no. E
                             solo se il corso rilascia l'attestato (31/12). */ ?>
                    <?php if (Auth::can('certificate.issue') && (int) $course['rilascia_attestato'] === 1 && empty($row['certificate_code']) && $exStudente === null): ?>
                        <form action="/certificates/issue" method="post">
    <?= Csrf::field() ?>
                            <input type="hidden" name="user_id" value="<?= (int) $row['user_id'] ?>">
                            <input type="hidden" name="course_id" value="<?= (int) $course['id'] ?>">
                            <input type="hidden" name="redirect_to" value="<?= htmlspecialchars($filtro->indirizzo('/reports/courses/' . (int) $course['id'])) ?>">
                            <button type="submit" class="link-btn">Emetti attestato</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    </section>
<?php endif; ?>

<?php if ($materiali !== []): ?>
    <?php /* Chi ha scaricato i materiali (17/11, Alessandro): il conteggio e i
             nomi in due colonne, la data accanto al nome. Chi non ha
             scaricato non si elenca: lo dice il conteggio. */ ?>
    <section class="card">
        <h2>Materiali (<?= count($materiali) ?>)</h2>
        <p class="riquadro-intro">Chi ha scaricato i materiali delle lezioni, e quando la prima volta. Si contano solo gli studenti.</p>
        <div class="tabella-schede">
        <table class="data-table report-materiali" role="table">
            <thead role="rowgroup">
            <tr role="row">
                <?= $ordineMateriali->th('Materiale', 'materiale') ?>
                <?= $ordineMateriali->th('Lezione', 'lezione') ?>
                <?= $ordineMateriali->th('Scaricato da', 'scaricato', 'col-numero') ?>
                <th scope="col" role="columnheader">Nomi</th>
            </tr>
            </thead>
            <tbody role="rowgroup">
            <?php foreach ($materiali as $materiale): ?>
                <tr role="row">
                    <td role="cell" data-label="Materiale"><?= htmlspecialchars((string) $materiale['file_name']) ?></td>
                    <td role="cell" data-label="Lezione"><?= htmlspecialchars((string) $materiale['lesson_title']) ?></td>
                    <td role="cell" data-label="Scaricato da" class="col-numero"><?= (int) $materiale['quanti'] ?> su <?= (int) $materiale['su'] ?></td>
                    <td role="cell" data-label="Nomi">
                        <?php if ($materiale['scaricati'] === []): ?>
                            <span class="valore-assente">—</span>
                        <?php else: ?>
                            <ul class="elenco-scaricati">
                                <?php foreach ($materiale['scaricati'] as $s): ?>
                                    <li><?= htmlspecialchars((string) $s['full_name']) ?>
                                        <span class="nota-piccola elenco-scaricati-quando"><?= htmlspecialchars(App\Controllers\ReportController::dateTimeLabel((string) $s['first_at'])) ?></span></li>
                                <?php endforeach; ?>
                            </ul>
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
