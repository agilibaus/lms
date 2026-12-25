<?php

declare(strict_types=1);

use App\Auth\Auth;
use App\Core\TreParole;

/**
 * «Tre parole» (21/10, Alessandro): le parole che gli studenti scrivono alla
 * fine di un modulo, per il tutor del gruppo e per l'amministrazione, come
 * spunti per l'incontro. Le regole in `App\Core\TreParole`.
 *
 * DUE VISTE. Si apre sulle **anonime** (le parole che tornano e le terne in
 * un ordine che non dice chi le ha scritte): se il tutor la apre mentre
 * condivide lo schermo nel Meet, i nomi non compaiono per sbaglio. **Con i
 * nomi** e' un clic: una riga per studente, e in fondo, in grigio, chi ha
 * completato il modulo ma non ha ancora scritto le parole.
 *
 * @var array<string, mixed> $corso
 * @var list<array<string, mixed>> $moduli
 * @var int $numero
 * @var array<string, mixed>|null $modulo
 * @var array<int, string> $gruppi
 * @var int|null $gruppo
 * @var string $vista
 * @var list<array<string, mixed>> $righe
 * @var list<array{user_id: int, full_name: string, completato_il: string}> $aCuiChiedere
 * @var int $membri i membri del gruppo, per «1 studente su 7»
 */

$esc = static fn (?string $v): string => htmlspecialchars((string) $v);
$corsoId = (int) $corso['id'];

/** L'indirizzo della pagina con le scelte fatte, cambiandone una. */
$indirizzo = static function (array $cambia) use ($corsoId, $numero, $gruppo, $vista): string {
    $q = array_merge([
        'corso' => $corsoId,
        'modulo' => $numero,
        'gruppo' => $gruppo,
        'vista' => $vista === TreParole::NOMI ? TreParole::NOMI : null,
    ], $cambia);

    return '/tre-parole?' . http_build_query(array_filter($q, static fn ($v): bool => $v !== null));
};

$terne = array_map(static fn (array $r): array => [(string) $r['word1'], (string) $r['word2'], (string) $r['word3']], $righe);
$ricorrenti = TreParole::ricorrenti($terne);
$risposto = array_map(static fn (array $r): int => (int) $r['user_id'], $righe);
$mancano = array_values(array_filter($aCuiChiedere, static fn (array $s): bool => !in_array($s['user_id'], $risposto, true)));
$quanti = count($righe) + count($mancano);
$attivo = !empty($corso['three_words_since']);
?>
<div class="page-header">
    <a href="/courses/<?= $corsoId ?>" class="back-link"><span class="back-link-testo"><?= $esc((string) $corso['title']) ?></span></a>
    <h1>Tre parole</h1>
    <p class="page-subtitle">Le parole degli studenti alla fine di ogni modulo. Le più grandi sono le più scritte.</p>
    <?php if (!$attivo): ?>
        <p class="page-subtitle">
            Il corso non chiede le tre parole: si attivano in
            <?php if (Auth::can('course.edit')): ?>
                <a href="/admin/courses/<?= $corsoId ?>/edit">Modifica corso</a>.
            <?php else: ?>
                Modifica corso.
            <?php endif; ?>
        </p>
    <?php endif; ?>
</div>

<?php if ($moduli === []): ?>
    <p class="empty-state">Il corso non ha ancora moduli.</p>
<?php elseif ($gruppo === null): ?>
    <p class="empty-state">Il corso non è assegnato a nessun gruppo: le tre parole si leggono per gruppo.</p>
<?php else: ?>
    <?php /** @var array<string, mixed> $modulo c'e' sempre, se il corso ha moduli */ ?>
    <?php /* Gruppo e modulo in due menu (30/10, Alessandro, proposta A),
             dentro un modulo che li manda con GET: l'indirizzo dice ancora
             che cosa si sta guardando, come quando erano collegamenti. Con
             JavaScript la scelta ricarica da sola (tre-parole.js), senza c'e'
             «Mostra». Si guarda sempre un gruppo: niente «Tutti». */ ?>
    <div class="tp-filtri">
        <form method="get" action="/tre-parole" class="tp-scelte" data-tp-scelte>
            <input type="hidden" name="corso" value="<?= $corsoId ?>">
            <?php if ($vista === TreParole::NOMI): ?>
                <input type="hidden" name="vista" value="<?= $esc(TreParole::NOMI) ?>">
            <?php endif; ?>
            <span class="tp-scelta">
                <label for="tp-gruppo">Gruppo</label>
                <select id="tp-gruppo" name="gruppo" class="campo">
                    <?php foreach ($gruppi as $id => $nome): ?>
                        <option value="<?= (int) $id ?>" <?= $gruppo === $id ? 'selected' : '' ?>><?= $esc($nome) ?></option>
                    <?php endforeach; ?>
                </select>
            </span>
            <span class="tp-scelta">
                <label for="tp-modulo">Modulo</label>
                <select id="tp-modulo" name="modulo" class="campo">
                    <?php foreach ($moduli as $i => $m): ?>
                        <option value="<?= $i + 1 ?>" <?= $numero === $i + 1 ? 'selected' : '' ?>><?= $esc((string) $m['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </span>
            <button type="submit" class="btn btn-secondary tp-mostra">Mostra</button>
        </form>
    <div class="griglia-filtri">
        <span class="nota" id="tp-vista">Vista</span>
        <nav class="agenda-viste" aria-labelledby="tp-vista">
            <?php foreach ([TreParole::ANONIME => 'Anonime', TreParole::NOMI => 'Nominative'] as $v => $etichetta): ?>
                <a href="<?= $esc($indirizzo(['vista' => $v === TreParole::NOMI ? $v : null])) ?>" class="<?= $vista === $v ? 'attiva' : '' ?>"
                   <?= $vista === $v ? 'aria-current="page"' : '' ?>><?= $etichetta ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
    </div>
    <script src="<?= App\Core\Risorsa::url('/assets/js/tre-parole.js') ?>"></script>

    <section class="card tre-parole-lettura" aria-labelledby="tp-titolo">
        <h2 id="tp-titolo">
            Modulo <?= $numero ?> · <?= $esc((string) $modulo['title']) ?>
            · Gruppo <?= $esc($gruppi[$gruppo]) ?>
        </h2>

        <?php if ($righe === []): ?>
            <p class="empty-state">Ancora nessuna risposta per questo modulo.</p>
            <?php if ($vista === TreParole::NOMI && $mancano !== []): ?>
                <p class="tp-quanti">
                    Hanno completato il modulo e non hanno ancora risposto:
                    <?= $esc(implode(', ', array_column($mancano, 'full_name'))) ?>.
                </p>
            <?php endif; ?>
        <?php else: ?>
            <?php /* «1 studente su 7 ha risposto» (30/10, Alessandro): il 7 sono i
                     membri del gruppo. */ ?>
            <p class="tp-quanti">
                <?= count($righe) ?> <?= count($righe) === 1 ? 'studente' : 'studenti' ?> su <?= $membri ?>
                <?= count($righe) === 1 ? 'ha risposto' : 'hanno risposto' ?>
            </p>

            <?php if ($vista === TreParole::ANONIME): ?>
                <?php
                // La nuvola (30/10, Alessandro, forma B): la parola piu' scritta
                // nel mezzo, le altre alternate ai due lati, ad altezze sfalsate.
                // Ogni quantita' ha la sua misura e il suo colore, fissi (×1 …
                // ×5, poi «da ×6»), spiegati dalla riga «Quante volte». Lo
                // sfalsamento e' spazio vero sopra o sotto la parola, non uno
                // spostamento a vista: le righe si allargano invece di
                // sovrapporsi. Le tre parole di ciascuno non si elencano piu':
                // la nuvola le conta, la vista «Nominative» le mostra per nome.
                $ordinate = $ricorrenti;
                usort($ordinate, static fn (array $a, array $b): int => $b['volte'] <=> $a['volte'] ?: strcmp(mb_strtolower($a['parola']), mb_strtolower($b['parola'])));
                $nuvola = [];
                foreach ($ordinate as $i => $r) {
                    $i % 2 === 0 ? array_unshift($nuvola, $r) : $nuvola[] = $r;
                }
                $sfalsa = ['tp-su', 'tp-poco-giu', '', 'tp-giu', 'tp-poco-su', 'tp-giu'];
                $quantita = array_values(array_unique(array_map(static fn (array $r): int => min($r['volte'], 6), $ricorrenti)));
                sort($quantita);
                ?>
                <?php /* Senza sottotitolo (26/11, Alessandro): che le piu' grandi sono
                         le piu' scritte lo dice il sottotitolo della pagina. */ ?>
                <ul class="tp-nuvola" role="list">
                    <?php foreach ($nuvola as $i => $r): ?>
                        <li class="tp-n<?= min($r['volte'], 6) ?> <?= $sfalsa[$i % 6] ?>"><?= $esc($r['parola']) ?><span class="tp-volte">×<?= $r['volte'] ?><span class="sr-only"> <?= $r['volte'] === 1 ? 'volta' : 'volte' ?></span></span></li>
                    <?php endforeach; ?>
                </ul>
                <p class="tp-legenda">Quante volte:
                    <?php foreach ($quantita as $q): ?>
                        <span class="tp-n<?= $q ?>"><?= $q === 6 ? 'da ×6' : '×' . $q ?></span>
                    <?php endforeach; ?>
                </p>
            <?php else: ?>
                <?php /* Senza titoletto anche qui (26/11): la tabella dice da sola chi le ha scritte. */ ?>
                <div class="tabella-schede">
                    <table class="data-table" role="table">
                        <thead role="rowgroup">
                            <tr role="row">
                                <th scope="col" role="columnheader">Studente</th>
                                <th scope="col" role="columnheader">Parole</th>
                                <th scope="col" role="columnheader">Data</th>
                            </tr>
                        </thead>
                        <tbody role="rowgroup">
                            <?php foreach ($righe as $r): ?>
                                <tr role="row">
                                    <td role="cell" data-label="Studente"><?= $esc((string) $r['full_name']) ?></td>
                                    <td role="cell" data-label="Parole"><?= $esc($r['word1']) ?> · <?= $esc($r['word2']) ?> · <?= $esc($r['word3']) ?></td>
                                    <td role="cell" data-label="Data"><?= $esc(date('d/m/Y', (int) strtotime((string) $r['created_at']))) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php foreach ($mancano as $s): ?>
                                <tr role="row" class="tp-manca">
                                    <td role="cell" data-label="Studente"><?= $esc($s['full_name']) ?></td>
                                    <td role="cell" data-label="Parole"><span class="valore-assente">—</span></td>
                                    <td role="cell" data-label="Data"><span class="valore-assente">—</span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php /* La riga grigia la spiega una nota sotto la tabella (24/12,
                         Alessandro): nelle due colonne, al posto di «non ha
                         ancora risposto», il trattino. */ ?>
                <?php if ($mancano !== []): ?>
                    <p class="form-hint">In grigio chi ha completato il modulo e non ha ancora scritto le parole.</p>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>
