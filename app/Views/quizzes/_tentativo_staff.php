<?php

declare(strict_types=1);

use App\Core\Percentuale;
use App\Core\Quando;
use App\Core\Ritorno;

/**
 * Il tentativo di uno studente visto dallo staff (26/12, Alessandro): le
 * risposte domanda per domanda, con quella giusta dove ha sbagliato, e tutti
 * i suoi tentativi. Solo per lo staff: con le soluzioni in mano lo studente
 * rifarebbe il questionario copiandole.
 *
 * @var array $attempt
 * @var bool $h5p
 * @var bool $soloAperte si consegna, senza punteggio
 * @var array<string, mixed>|null $studenteRitorno lo studente del report da cui si arriva
 * @var array{da: string, id: int, torna: array<string, string>}|null $ritorno
 * @var array<int, array{domanda: string, tipo: string, giusta: bool, date: array<int, string>, corrette: array<int, string>}> $risposte
 * @var array<int, array<string, mixed>> $tentativi
 */

// Una risposta sta sulla riga della sua etichetta; piu' d'una, in elenco.
$elenco = static function (string $etichetta, array $voci): string {
    if (count($voci) < 2) {
        return '<p>' . $etichetta . ': ' . ($voci === [] ? '—' : htmlspecialchars($voci[0])) . '</p>';
    }

    return '<p>' . $etichetta . ':</p><ul><li>' . implode('</li><li>', array_map('htmlspecialchars', $voci)) . '</li></ul>';
};
?>
<?php if ($h5p): ?>
    <p class="form-hint">Di un contenuto H5P si conserva il punteggio, non le singole risposte.</p>
<?php elseif ($risposte !== []): ?>
    <section class="card" id="risposte">
        <h2>Le risposte</h2>
        <dl class="risposte-aperte">
            <?php foreach ($risposte as $i => $r): ?>
                <?php $aperta = $r['tipo'] === 'open'; ?>
                <div>
                    <dt class="question-item-head">
                        <span><span class="quiz-question-numero"><?= $i + 1 ?>.</span> <?= htmlspecialchars($r['domanda']) ?></span>
                        <?php if ($aperta): ?>
                            <span class="badge">Aperta</span>
                        <?php else: ?>
                            <span class="badge <?= $r['giusta'] ? 'badge-success' : 'badge-danger' ?>"><?= $r['giusta'] ? 'Corretta' : 'Sbagliata' ?></span>
                        <?php endif; ?>
                    </dt>
                    <?php if ($aperta): ?>
                        <dd><?= htmlspecialchars($r['date'][0] ?? '—') ?></dd>
                    <?php else: ?>
                        <dd class="risposta-data">
                            <?= $elenco('Ha risposto', $r['date']) ?>
                            <?= $r['giusta'] ? '' : $elenco('Risposta corretta', $r['corrette']) ?>
                        </dd>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </dl>
    </section>
<?php endif; ?>

<?php if (count($tentativi) > 1): ?>
    <section class="card" id="tentativi">
        <h2>Tutti i tentativi</h2>
        <div class="tabella-schede">
        <table class="data-table" role="table">
            <thead role="rowgroup">
            <tr role="row">
                <th scope="col" role="columnheader">Data</th>
                <th scope="col" role="columnheader" class="col-numero">Punteggio</th>
                <th scope="col" role="columnheader">Esito</th>
                <th scope="col" role="columnheader" class="col-azioni"><span class="sr-only">Azioni</span></th>
            </tr>
            </thead>
            <tbody role="rowgroup">
            <?php foreach ($tentativi as $t): ?>
                <?php
                $questo = (int) $t['id'] === (int) $attempt['id'];
                $superato = (int) $t['passed'] === 1;
                $esito = $soloAperte ? 'Consegnato' : ($superato ? 'Superato' : 'Non superato');
                // Da un tentativo all'altro il ritorno al report resta.
                $indirizzo = '/attempts/' . (int) $t['id'];
                $indirizzo = $ritorno === null || $studenteRitorno === null ? $indirizzo : Ritorno::link($indirizzo, $ritorno['da'], $ritorno['id'], $ritorno['torna']);
                ?>
                <tr role="row"<?= $questo ? ' aria-current="true"' : '' ?>>
                    <td role="cell" data-label="Data"><?= htmlspecialchars(Quando::dataOra((string) $t['attempted_at'])) ?></td>
                    <td role="cell" data-label="Punteggio" class="col-numero"><?= $soloAperte ? '—' : Percentuale::intera($t['score_pct']) ?></td>
                    <td role="cell" data-label="Esito"><span class="badge <?= $superato ? 'badge-success' : 'badge-danger' ?>"><?= $esito ?></span></td>
                    <td role="cell" class="row-actions col-azioni">
                        <?php if ($questo): ?>
                            <span class="cell-sub">In questa pagina</span>
                        <?php else: ?>
                            <a href="<?= htmlspecialchars($indirizzo) ?>">Dettaglio</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>
<?php endif; ?>
