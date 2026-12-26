<?php

declare(strict_types=1);

use App\Core\ReportSections;

/**
 * «Questionari del corso» (26/12, Alessandro): quali domande si sbagliano di
 * piu', per capire quale e' scritta male o quale lezione non e' chiara. Una
 * riga per questionario, chiusa, come i moduli nella pagina del corso.
 *
 * @var array<string, mixed> $course
 * @var array<int, array{titolo: string, h5p: bool, svolti: int, superati: int, aperte: int, domande: array<int, array{numero: int, testo: string, corrette: array<int, string>, risposte: int, errori: int, frequente: ?string, quanti: int}>}> $questionari
 * @var App\Core\FiltroGruppo $filtro il menu «Gruppo»
 * @var bool $restricted
 */

$esc = static fn (string $v): string => htmlspecialchars($v);
$studenti = static fn (int $n): string => $n . ' ' . ($n === 1 ? 'studente' : 'studenti');
$percento = static fn (int $parte, int $tutto): string => $tutto === 0 ? '—' : number_format($parte / $tutto * 100, 0) . '%';
?>
<div class="page-header">
    <a href="<?= $esc($filtro->indirizzo('/reports/courses/' . (int) $course['id'])) ?>" class="back-link"><span class="back-link-testo"><?= $esc((string) $course['title']) ?></span></a>
    <h1>Questionari del corso</h1>
    <p class="page-subtitle">
        <?= $esc((string) $course['title']) ?> ·
        <?= count($questionari) ?> <?= count($questionari) === 1 ? 'questionario' : 'questionari' ?> ·
        primo tentativo di ogni studente
    </p>
    <?php if ($restricted): ?>
        <p class="page-subtitle"><?= $esc(ReportSections::frasePerimetro()) ?></p>
    <?php endif; ?>
</div>

<?php if ($questionari === []): ?>
    <p class="empty-state">Il corso non ha questionari.</p>
<?php else: ?>
<?php require __DIR__ . '/_filtro_gruppo.php'; ?>
<div class="module-list">
    <?php foreach ($questionari as $q): ?>
        <?php
        // Di sole domande aperte: si consegna, non si supera.
        $conPunteggio = $q['h5p'] || $q['domande'] !== [];
        $riga = $q['svolti'] === 0
            ? 'Non ancora svolto'
            : $studenti($q['svolti']) . ($conPunteggio
                ? ' · ' . $q['superati'] . ' ' . ($q['superati'] === 1 ? 'superato' : 'superati') . ' (' . $percento($q['superati'], $q['svolti']) . ')'
                : '');
        ?>
        <details class="modulo-riga">
            <summary>
                <h2 class="modulo-riga-titolo"><?= $esc($q['titolo']) ?></h2>
                <span class="nota modulo-riga-stato"><?= $esc($riga) ?></span>
                <span class="obiettivo-comando"><span class="obiettivo-se-chiuso">Mostra</span><span class="obiettivo-se-aperto">Nascondi</span></span>
            </summary>
            <div class="modulo-riga-corpo">
                <?php if ($q['h5p']): ?>
                    <p class="form-hint">Di un contenuto H5P si conserva il punteggio, non le singole risposte.</p>
                <?php elseif ($q['svolti'] === 0): ?>
                    <p class="form-hint">Nessuno studente l’ha ancora svolto.</p>
                <?php elseif ($q['domande'] !== []): ?>
                    <div class="tabella-schede">
                    <table class="data-table colonne-fisse colonne-domande" role="table">
                        <thead role="rowgroup">
                        <tr role="row">
                            <th scope="col" role="columnheader">Domanda</th>
                            <th scope="col" role="columnheader" class="col-numero">Sbagliata da</th>
                            <th scope="col" role="columnheader">Errore più frequente</th>
                        </tr>
                        </thead>
                        <tbody role="rowgroup">
                        <?php foreach ($q['domande'] as $d): ?>
                            <?php /* Ogni cella in un elemento solo: sul telefono
                                     il secondo finirebbe sotto l'etichetta. */ ?>
                            <tr role="row">
                                <td role="cell" data-label="Domanda"><span><span class="quiz-question-numero"><?= $d['numero'] ?>.</span> <?= $esc($d['testo']) ?>
                                    <span class="cell-sub">Risposta corretta: <?= $esc(implode('; ', $d['corrette'])) ?></span></span></td>
                                <td role="cell" data-label="Sbagliata da" class="col-numero"><span><?= $percento($d['errori'], $d['risposte']) ?>
                                    <span class="cell-sub"><?= $d['errori'] ?> su <?= $d['risposte'] ?></span></span></td>
                                <td role="cell" data-label="Errore più frequente"><?php if ($d['frequente'] === null): ?><span class="valore-assente">—</span><?php else: ?><span><?= $esc($d['frequente']) ?>
                                    <span class="cell-sub"><?= $studenti($d['quanti']) ?></span></span><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif; ?>
                <?php if ($q['svolti'] > 0 && $q['aperte'] > 0): ?>
                    <p class="form-hint">
                        <?= $q['aperte'] === 1
                            ? 'La domanda aperta non fa punteggio e non è in elenco.'
                            : 'Le ' . $q['aperte'] . ' domande aperte non fanno punteggio e non sono in elenco.' ?>
                    </p>
                <?php endif; ?>
            </div>
        </details>
    <?php endforeach; ?>
</div>
<?php endif; ?>
