<?php

declare(strict_types=1);

use App\Auth\Auth;
use App\Controllers\GroupPageController;
use App\Core\CourseCover;
use App\Core\Csrf;
use App\Core\Percentuale;
use App\Models\CourseModel;

/** @var array $courses */
/** @var string $heading */
/** @var bool $isStaff */
/** @var list<array<string, mixed>> $avvisiGruppo i messaggi dei suoi gruppi non ancora letti (28/12) */
/** @var bool|null $pagamentoInAttesa tornando da Stripe, il pagamento non ancora confermato (06/11) */
/** @var array<int, array{disponibili: int, fatte: int, prossima: ?string}> $availability */
?>
<div class="page-header">
    <h1><?= htmlspecialchars($heading) ?></h1>
</div>

<?php foreach ($avvisiGruppo as $avviso): ?>
    <?php /* L'avviso al gruppo (28/12, titolo di Alessandro): solo qui, finche'
             non preme «Ho letto». La forma dell'avviso di aggiornamento
             dell'informativa, ma giallo e con il testo scuro: con lo stesso
             azzurro si trascurava (31/12). */ ?>
    <div class="alert alert-warning avviso-privacy avviso-gruppo" role="status">
        <div>
            <h2 class="sottotitolo" id="avviso-<?= (int) $avviso['id'] ?>">Messaggio per <?= htmlspecialchars(lcfirst(GroupPageController::titolo((string) $avviso['group_name']))) ?><?= $avviso['author_first_name'] === null ? '' : ' da ' . htmlspecialchars((string) $avviso['author_first_name']) ?></h2>
            <?= nl2br(htmlspecialchars((string) $avviso['notice']), false) ?>
        </div>
        <form action="/avvisi/<?= (int) $avviso['id'] ?>/letto" method="post">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-primary" aria-describedby="avviso-<?= (int) $avviso['id'] ?>">Ho letto</button>
        </form>
    </div>
<?php endforeach; ?>

<?php if ($avvisoPrivacy ?? false): ?>
    <?php /* Privacy (18/11): solo qui, finche' lo studente non lo chiude. La x
             e' un modulo: funziona anche senza JavaScript. */ ?>
    <div class="alert alert-info avviso-privacy" role="status">
        <p>Abbiamo aggiornato l’informativa sulla privacy. <a href="<?= htmlspecialchars(App\Core\Privacy::link('avviso')) ?>">Leggi la nuova versione</a></p>
        <form action="/privacy/avviso" method="post">
            <?= App\Core\Csrf::field() ?>
            <button type="submit" class="avviso-chiudi" aria-label="Chiudi l’avviso"><span aria-hidden="true">×</span></button>
        </form>
    </div>
<?php endif; ?>

<?php if ($pagamentoInAttesa ?? false): ?>
    <?php /* Variante 2A (06/11): il riquadro informativo sotto il titolo. */ ?>
    <div class="alert alert-info" role="status">
        Il pagamento non è ancora confermato da Stripe: il corso comparirà qui appena arriva la conferma.
        Se non lo vedi, ricarica la pagina tra poco.
    </div>
<?php endif; ?>

<?php if (empty($courses)): ?>
    <?php if ($isStaff): ?>
        <p class="empty-state">Nessun corso disponibile al momento.</p>
    <?php else: ?>
        <p class="empty-state">
            Non sei iscritto a nessun corso. Guarda in <a href="/catalogo">Esplora corsi</a>.
        </p>
    <?php endif; ?>
<?php else: ?>
    <?php /* L'ordine dei corsi vale per tutta la piattaforma: lo decide l'admin. */ ?>
    <?php $riordinabile = Auth::hasRole('admin'); ?>
    <div class="course-grid"<?= $riordinabile ? ' data-riordinabile data-csrf="' . htmlspecialchars(Csrf::token()) . '"' : '' ?>>
        <?php foreach ($courses as $courseIndex => $course): ?>
            <a href="/courses/<?= (int) $course['id'] ?>" class="course-card" data-corso="<?= (int) $course['id'] ?>">
                <div class="course-card-cover">
                    <?php $cover = CourseCover::url($course); ?>
                    <?php if ($cover !== null): ?>
                        <img src="<?= htmlspecialchars($cover) ?>" alt="<?= htmlspecialchars(CourseCover::altFor($course)) ?>" loading="lazy">
                    <?php else: ?>
                        <?php require __DIR__ . '/_cover_placeholder.php'; ?>
                    <?php endif; ?>
                </div>
                <div class="course-card-body">
                    <?php /* h2 e non h3: sotto l'h1 della pagina non c'e' nessun h2,
                             e saltare un livello disorienta chi naviga per titoli
                             con un lettore di schermo. */ ?>
                    <h2 class="sottotitolo"><?= htmlspecialchars($course['title']) ?></h2>
                    <?php if (!empty($course['description'])): ?>
                        <p class="riquadro-intro">
                            <?= htmlspecialchars(CourseModel::estratto((string) $course['description'])) ?>
                        </p>
                    <?php endif; ?>

                    <?php if (isset($course['progress_pct'])): ?>
                        <div class="progress-bar">
                            <div class="progress-bar-fill" style="width: <?= Percentuale::intera($course['progress_pct']) ?>"></div>
                        </div>
                        <span class="cell-sub progress-label"><?= Percentuale::intera($course['progress_pct']) ?> completato</span>

                        <?php
                        /* La frase del rilascio progressivo.
                           La percentuale sopra e' sul corso intero e non cambia
                           significato; questa dice se lo studente e' in pari con
                           quello che oggi puo' aprire. Compare solo quando c'e'
                           davvero un modulo chiuso: su un corso tutto aperto
                           sarebbe una ripetizione della percentuale. */
                        $stato = $availability[(int) $course['id']] ?? null;
                        ?>
                        <?php if ($stato !== null && $stato['prossima'] !== null): ?>
                            <p class="rilascio-stato">
                                <?php if ($stato['disponibili'] > 0 && $stato['fatte'] >= $stato['disponibili']): ?>
                                    <span class="rilascio-inpari">Sei in pari</span>
                                <?php else: ?>
                                    <?= (int) $stato['fatte'] ?> di <?= (int) $stato['disponibili'] ?>
                                    lezioni disponibili
                                <?php endif; ?>
                                — prossimo modulo il
                                <?= htmlspecialchars(date('d/m/Y', strtotime((string) $stato['prossima']))) ?>
                            </p>
                        <?php endif; ?>
                    <?php elseif (!$course['is_published']): ?>
                        <span class="badge badge-muted">Bozza</span>
                    <?php endif; ?>
                    <?php if (isset($daValutare[(int) $course['id']])): ?>
                        <?php /* Le proposte della bacheca (17/10): la voce sta nel
                                 ramo del corso, e da qui si vede in quale corso
                                 aspettano. Su una riga sola (13/11, Alessandro):
                                 «12 da valutare in bacheca» occupa 157 px, la
                                 scheda piu' stretta (computer, 189 px) li tiene;
                                 «… proposte da valutare nella bacheca» no. */ ?>
                        <span class="course-card-valutare"><?= (int) $daValutare[(int) $course['id']] ?> da valutare in bacheca</span>
                    <?php endif; ?>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($riordinabile ?? false): ?>
    <script src="<?= App\Core\Risorsa::url('/assets/js/course-order.js') ?>"></script>
<?php endif; ?>
