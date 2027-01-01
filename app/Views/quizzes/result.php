<?php

declare(strict_types=1);

use App\Models\UserModel;
use App\Core\Percentuale;
use App\Core\Quando;
use App\Core\Ritorno;
/** @var array $attempt */
/** @var array $quiz */
/** @var array $module */
/** @var array|null $course */
/** @var int $questionCount */
/** @var int $scoredCount domande che fanno punteggio (le aperte non ci sono) */
/** @var list<array{question_text: string, answer_text: string}> $openAnswers */
/** @var array|null $best */
/** @var bool $perStaff chi guarda non e' lo studente del tentativo (26/12) */
/** @var array<int, array{domanda: string, tipo: string, giusta: bool, date: array<int, string>, corrette: array<int, string>}> $risposte solo per lo staff */
/** @var array<int, array<string, mixed>> $tentativi dal piu' recente, solo per lo staff */

$passed = (int) $attempt['passed'] === 1;
$scorePct = (float) $attempt['score_pct'];

// Le risposte giuste si ricavano dal punteggio, che è calcolato sulle sole
// domande valutate: il denominatore dev'essere quello, altrimenti il conto
// non torna in un quiz che contiene domande aperte.
$correct = (int) round($scorePct / 100 * $scoredCount);

// Un questionario H5P (22/10) non ha domande in Pistacchio: il punteggio
// e' quello dell'esercizio, «5 su 5».
$h5p = ($quiz['kind'] ?? '') === 'h5p';

// Un quiz di sole domande aperte non si supera né si fallisce: si consegna.
$soloAperte = $scoredCount === 0 && !$h5p;
?>
<div class="page-header">
    <?php
    /* Aperto dallo staff dal report di uno studente (17/11), si torna al
       report, con il nome dello studente: e' il titolo di quella pagina. Il
       report deve essere dello studente del tentativo. */
    $ritorno = Ritorno::daRichiesta($_GET, ['report-studente']);
    $studenteRitorno = $ritorno !== null && $ritorno['id'] === (int) $attempt['user_id'] ? UserModel::find($ritorno['id']) : null;
    ?>
    <?php if ($studenteRitorno !== null): ?>
        <a href="<?= htmlspecialchars(Ritorno::indirizzo($ritorno)) ?>" class="back-link"><span class="back-link-testo"><?= htmlspecialchars((string) $studenteRitorno['full_name']) ?></span></a>
    <?php else: ?>
        <a href="/courses/<?= (int) $module['course_id'] ?>" class="back-link"><span class="back-link-testo"><?= htmlspecialchars($course['title'] ?? 'Corso') ?></span></a>
    <?php endif; ?>
    <h1>Esito: <?= htmlspecialchars($quiz['title']) ?></h1>
    <?php if ($perStaff): ?>
        <?php $posto = array_search((int) $attempt['id'], array_map('intval', array_column($tentativi, 'id')), true); ?>
        <p class="page-subtitle">Tentativo <?= count($tentativi) - (int) $posto ?> di <?= count($tentativi) ?> · <?= htmlspecialchars(Quando::dataOra((string) $attempt['attempted_at'])) ?></p>
    <?php endif; ?>
</div>

<?php if ($soloAperte): ?>
    <?php /* Nessun punteggio da mostrare: farebbe credere a una valutazione
             che non c'è stata. */ ?>
    <div class="result-panel result-passed">
        <p class="result-label">Questionario consegnato</p>
        <p class="result-detail">
            Questo questionario è fatto di sole domande aperte: non assegna un punteggio.
            Le risposte sono state registrate e le leggerà il tutor.
        </p>
    </div>
<?php else: ?>
    <div class="result-panel <?= $passed ? 'result-passed' : 'result-failed' ?>">
        <p class="result-score"><?= Percentuale::intera($scorePct) ?></p>
        <p class="result-label"><?= $passed ? 'Questionario superato' : 'Questionario non superato' ?></p>
        <p class="result-detail">
            <?php if ($h5p): ?>
                <?php if ($attempt['h5p_raw'] !== null && $attempt['h5p_max'] !== null): ?>
                    Esercizio interattivo: <?= htmlspecialchars(App\Core\H5P::punti((float) $attempt['h5p_raw'], (float) $attempt['h5p_max'])) ?> ·
                <?php endif; ?>
                soglia richiesta <?= (int) $quiz['passing_score_pct'] ?>%
            <?php else: ?>
            <?= $correct ?> risposte corrette su <?= (int) $scoredCount ?> ·
            soglia richiesta <?= (int) $quiz['passing_score_pct'] ?>%
            <?php if ($questionCount > $scoredCount): ?>
                <br>
                <?= (int) ($questionCount - $scoredCount) ?>
                <?= $questionCount - $scoredCount === 1 ? 'domanda aperta non entra' : 'domande aperte non entrano' ?>
                nel punteggio.
            <?php endif; ?>
            <?php endif; ?>
        </p>
    </div>
<?php endif; ?>

<?php if ($perStaff): ?>
    <?php require __DIR__ . '/_tentativo_staff.php'; ?>
<?php elseif ($openAnswers !== []): ?>
    <section class="card">
        <h2>Le risposte aperte</h2>
        <p class="riquadro-intro">
            Non fanno punteggio: sono state registrate e le legge il tutor.
        </p>
        <dl class="risposte-aperte">
            <?php foreach ($openAnswers as $aperta): ?>
                <div>
                    <dt><?= htmlspecialchars($aperta['question_text']) ?></dt>
                    <dd><?= nl2br(htmlspecialchars($aperta['answer_text'])) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </section>
<?php endif; ?>

<?php /* Lo staff legge soltanto: niente «Riprova» (26/12), e per tornare
         c'e' il nome dello studente in alto. */ ?>
<?php if (!$perStaff): ?>
<?php if ($best !== null && !$passed): ?>
    <p class="form-hint">
        Miglior risultato finora: <?= Percentuale::intera($best['score_pct']) ?>
        su <?= (int) $best['attempts'] === 1 ? '1 tentativo' : (int) $best['attempts'] . ' tentativi' ?>. I tentativi sono illimitati.
    </p>
<?php endif; ?>

<div class="form-actions">
    <?php if (!$passed && !$soloAperte): ?>
        <a href="/quizzes/<?= (int) $quiz['id'] ?>" class="btn btn-primary">Riprova il questionario</a>
    <?php endif; ?>
    <a href="/courses/<?= (int) $module['course_id'] ?>" class="btn btn-secondary">Torna al corso</a>
</div>
<?php endif; ?>
