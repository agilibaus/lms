<?php

declare(strict_types=1);

use App\Core\Ritorno;
use App\Core\Quando;
use App\Auth\Auth;
use App\Auth\CourseRights;
use App\Controllers\QuizController;
use App\Core\Csrf;
use App\Core\Icona;
use App\Core\Percentuale;
use App\Core\QuizScoring;

/** @var array $quiz */
/** @var array $module */
/** @var array|null $course */
/** @var array $questions */
/** @var array<int, array> $optionsByQuestion */
/** @var array<int, int> $correctCountByQuestion quante risposte corrette ha ogni domanda */
/** @var array $attempts */
/** @var array|null $best */
/** @var bool $concluso superato al 100% dallo studente: tutto spento (23/10) */
?>
<div class="page-header">
    <a href="/courses/<?= (int) $module['course_id'] ?>" class="back-link"><span class="back-link-testo"><?= htmlspecialchars($course['title'] ?? 'Corso') ?></span></a>
    <h1><?= htmlspecialchars($quiz['title']) ?></h1>
    <p class="page-subtitle">
        Modulo: <?= htmlspecialchars($module['title']) ?> ·
        soglia di superamento <?= (int) $quiz['passing_score_pct'] ?>%<?= $concluso ? '' : ' · tentativi illimitati' ?>
    </p>
</div>

<?php /* Lo stesso pulsante che la pagina della lezione ha da sempre, e che
         qui mancava: da un contenuto si arriva a modificarlo. Senza, l'unica
         via per modificare o eliminare un quiz era un collegamento
         nell'intestazione del modulo, e chi partiva dal quiz non la trovava.
         Il permesso e' quello del corso, come per la lezione. */ ?>
<?php if ($course !== null && CourseRights::canEdit((int) $course['id'])): ?>
    <p><a href="<?= htmlspecialchars(Ritorno::link('/quizzes/' . (int) $quiz['id'] . '/edit', 'questionario', (int) $quiz['id'])) ?>" class="btn btn-primary btn-con-icona"><?= Icona::svg('pencil') ?>Modifica questionario</a></p>
<?php endif; ?>

<?php if (!empty($_SESSION['flash_error'])): ?>
    <div class="alert alert-error"><?= htmlspecialchars($_SESSION['flash_error']) ?></div>
    <?php unset($_SESSION['flash_error']); ?>
<?php endif; ?>

<?php if ($concluso): ?>
    <?php /* Superato al 100% (23/10, Alessandro): il questionario resta
             visibile ma spento, e non si rifà. Con sole domande aperte
             non si supera, si consegna: «Consegnato». */ ?>
    <div class="alert alert-success quiz-concluso-avviso">
        <?= Icona::svg('check-circle-fill') ?><strong><?= htmlspecialchars(QuizScoring::fraseConcluso(QuizScoring::conteggioValutate($questions))) ?></strong>
    </div>
<?php elseif ($best !== null): ?>
    <div class="alert <?= $best['passed'] ? 'alert-success' : 'alert-warning' ?>">
        Miglior risultato: <?= Percentuale::intera($best['score_pct']) ?>
        (<?= $best['passed'] ? 'superato' : 'non superato' ?>) su <?= (int) $best['attempts'] === 1 ? '1 tentativo' : (int) $best['attempts'] . ' tentativi' ?>.
    </div>
<?php endif; ?>

<?php if ($questions === []): ?>
    <p class="empty-state">Questo questionario non ha ancora domande.</p>
<?php else: ?>
    <form action="/quizzes/<?= (int) $quiz['id'] ?>/attempts" method="post" class="quiz-form<?= $concluso ? ' quiz-concluso' : '' ?>">
        <?= Csrf::field() ?>
        <?php /* Concluso: un `fieldset` disattivato spegne in un colpo solo
                 tutte le risposte e il pulsante, anche da tastiera. */ ?>
        <?php /* Chi non e' studente vede le domande in sola lettura: le
                 risposte spente come in un questionario concluso. Era del
                 supervisore (06/11); dal 13/11 vale per tutti gli altri
                 ruoli, come il blocco in `QuizController::submit`. */ ?>
        <?php $solaLettura = !Auth::hasRole('studente'); ?>
        <fieldset class="quiz-concluso-campi" <?= $concluso || $solaLettura ? 'disabled' : '' ?>>
        <ol class="quiz-question-list">
            <?php foreach ($questions as $indice => $question): ?>
                <?php
                $qid = (int) $question['id'];
                $tipo = (string) $question['question_type'];
                $opzioni = $optionsByQuestion[$qid] ?? [];
                $quante = (int) ($correctCountByQuestion[$qid] ?? 0);
                ?>
                <li class="quiz-question">
                    <?php if ($tipo === 'open'): ?>
                        <?php /* La domanda aperta ha un campo solo: niente `fieldset`,
                                 la domanda e' l'etichetta del campo (18/10). Sta sulla
                                 stessa riga del contatore, come nel profilo e nelle
                                 domande all'esperto (`campo-contato-testa`), e sotto
                                 subito il campo, alla stessa distanza delle opzioni
                                 dalla loro domanda. Prima c'erano la legenda, la riga
                                 del contatore e poi il campo: 34 px dal titolo.

                                 Il contatore resta la descrizione del campo
                                 (`aria-describedby`), senza `aria-live`: un
                                 contatore che parla a ogni tasto coprirebbe quello che
                                 la persona sta scrivendo. Senza JavaScript resta
                                 scritto «3000 caratteri rimasti», che a campo vuoto e'
                                 vero, e il limite lo fa rispettare `maxlength`. */ ?>
                        <div class="quiz-question-group quiz-open-wrap quiz-open-domanda">
                            <div class="campo-contato-testa">
                                <label class="quiz-question-text" for="aperta-<?= $qid ?>">
                                    <span class="quiz-question-numero"><?= (int) $indice + 1 ?>.</span>
                                    <?= htmlspecialchars($question['question_text']) ?>
                                    <span class="quiz-question-hint">Risposta libera, non fa punteggio</span>
                                </label>
                                <span class="quiz-open-count" id="resta-<?= $qid ?>"
                                      data-max="<?= QuizController::MAX_OPEN_CHARS ?>">
                                    <?= QuizController::MAX_OPEN_CHARS ?> caratteri rimasti
                                </span>
                            </div>
                            <textarea id="aperta-<?= $qid ?>" name="open[<?= $qid ?>]" rows="4"
                                      maxlength="<?= QuizController::MAX_OPEN_CHARS ?>" required
                                      aria-describedby="resta-<?= $qid ?>"
                                      class="quiz-open-answer campo"></textarea>
                        </div>
                    <?php else: ?>
                    <?php /* `fieldset` e non solo un paragrafo: le opzioni di una
                             domanda sono un gruppo, e un lettore di schermo deve
                             annunciare la domanda prima di ogni risposta. */ ?>
                    <fieldset class="quiz-question-group">
                        <legend class="quiz-question-text">
                            <?php /* Il numero sta dentro la legenda e non nel
                                     segnalino della lista: un `fieldset` non
                                     mette il segnalino accanto alla domanda ma
                                     a meta' del blocco, perche' la legenda non
                                     fa parte del flusso normale. Qui il numero
                                     viene letto insieme alla domanda, che e'
                                     anche l'ordine in cui serve sentirlo. */ ?>
                            <span class="quiz-question-numero"><?= (int) $indice + 1 ?>.</span>
                            <?= htmlspecialchars($question['question_text']) ?>
                            <?php if ($tipo === 'multiple_choice' && $quante > 1): ?>
                                <?php /* Quante risposte aspettarsi: senza, «tutto o
                                         niente» diventa un indovinello. */ ?>
                                <span class="quiz-question-hint">Seleziona <?= $quante ?> risposte</span>
                            <?php endif; ?>
                        </legend>
                        <?php foreach ($opzioni as $option): ?>
                            <label class="quiz-option">
                                <?php if (QuizScoring::piuRisposte($tipo)): ?>
                                    <?php /* Niente `required` sulle caselle: il browser
                                             lo pretenderebbe su ognuna, cioe' tutte
                                             spuntate. Che si risponda a tutto lo
                                             verifica il server. */ ?>
                                    <input type="checkbox"
                                           name="answers[<?= $qid ?>][]"
                                           value="<?= (int) $option['id'] ?>">
                                <?php else: ?>
                                    <input type="radio"
                                           name="answers[<?= $qid ?>]"
                                           value="<?= (int) $option['id'] ?>" required>
                                <?php endif; ?>
                                <span><?= htmlspecialchars($option['option_text']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>

        <?php if (Auth::hasRole('studente')): ?>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Invia risposte</button>
                <?php /* «Annulla» (14/10): non invia niente e torna al corso, alla scheda del modulo. */ ?>
                <?php if (!$concluso): ?>
                    <a href="/courses/<?= (int) $module['course_id'] ?>#modulo-<?= (int) $module['id'] ?>" class="btn btn-secondary">Annulla</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="form-hint">Sola lettura: le risposte non si inviano.</p>
        <?php endif; ?>
        </fieldset>
    </form>

    <?php /* In fondo e non in testa: lo script cerca i campi, quindi deve
             trovarli gia' nel documento. Caricato solo se il quiz ha delle
             domande, cioe' dove c'e' il modulo. */ ?>
    <script src="<?= App\Core\Risorsa::url('/assets/js/quiz-open-count.js') ?>"></script>
<?php endif; ?>

<?php if ($attempts !== []): ?>
    <section class="card">
        <h2>I tuoi tentativi</h2>
        <?php /* Sul telefono la tabella usciva dallo schermo e «Dettaglio»
                 restava tagliato (23/11): sotto i 50 rem le righe diventano
                 schede, come nei certificati. I `role` servono perche'
                 cambiando il `display` la tabella perderebbe le sue semantiche. */ ?>
        <div class="tabella-schede">
        <table class="data-table" role="table">
            <thead role="rowgroup">
            <tr role="row">
                <th scope="col" role="columnheader">Data</th>
                <th scope="col" role="columnheader">Punteggio</th>
                <th scope="col" role="columnheader">Esito</th>
                <th scope="col" role="columnheader" class="col-azioni"><span class="sr-only">Azioni</span></th>
            </tr>
            </thead>
            <tbody role="rowgroup">
            <?php foreach ($attempts as $attempt): ?>
                <tr role="row">
                    <td role="cell" data-label="Data"><?= htmlspecialchars(Quando::dataOra((string) $attempt['attempted_at'])) ?></td>
                    <td role="cell" data-label="Punteggio"><?= Percentuale::intera($attempt['score_pct']) ?></td>
                    <td role="cell" data-label="Esito"><?= (int) $attempt['passed'] === 1 ? 'Superato' : 'Non superato' ?></td>
                    <td role="cell" class="row-actions col-azioni"><a href="/attempts/<?= (int) $attempt['id'] ?>">Dettaglio</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>
<?php endif; ?>
