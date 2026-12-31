<?php

declare(strict_types=1);

use App\Core\Quando;
use App\Core\RiepilogoPercorso;

/**
 * «Il tuo percorso» (18/12, Alessandro): il PDF di un corso dello studente,
 * reso da Dompdf (A4 verticale). Le cinque parti nell'ordine deciso:
 * scheda anagrafica, riepilogo del corso, stato di completamento (moduli e
 * incontri dal vivo), risultati e valutazioni, attestati.
 *
 * Non deve sembrare l'attestato: niente cornice, firma, dati fiscali; in
 * cima la frase che lo dice. Niente flexbox ne' grid: Dompdf regge solo il
 * box model classico. Il piede con le pagine lo scrive `RiepilogoPercorso`.
 *
 * @var string $organizzazione
 * @var string|null $logo
 * @var array<string, mixed> $scheda
 * @var array<string, mixed> $corso
 * @var list<array{name: string, tutor: string|null}> $gruppi
 * @var list<array{title: string, is_final: int, lezioni: int, fatte: int}> $moduli
 * @var list<array<string, mixed>> $incontri
 * @var list<array<string, mixed>> $questionari
 */

$h = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$soglie = array_values(array_unique(array_map(static fn (array $q): int => (int) $q['passing_score_pct'], $questionari)));
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 64px 64px 72px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; line-height: 1.5; color: #1f2a24; }
        .testata { text-align: center; font-size: 9pt; color: #5f6b64; border-bottom: 1px solid #c9d1cc; padding-bottom: 8px; margin-bottom: 22px; }
        .testata img { margin-bottom: 4px; }
        h1 { font-size: 18pt; line-height: 1.2; margin: 0 0 4px; }
        .corso { font-size: 13pt; margin: 0 0 6px; }
        .avviso { font-size: 9pt; color: #5f6b64; margin: 0 0 18px; }
        h2 { font-size: 12pt; line-height: 1.2; margin: 22px 0 8px; padding-bottom: 4px; border-bottom: 1px solid #c9d1cc; page-break-after: avoid; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; vertical-align: top; padding: 4px 8px 4px 0; line-height: 1.3; }
        th { font-size: 9pt; color: #5f6b64; font-weight: normal; border-bottom: 1px solid #c9d1cc; }
        td { border-bottom: 1px solid #eef1ef; }
        tr { page-break-inside: avoid; }
        .n { text-align: right; }
        .dati td { border: 0; padding: 2px 8px 2px 0; }
        .dati td.voce { width: 34%; color: #5f6b64; }
        .sotto { font-size: 9pt; color: #5f6b64; }
        .blocco { page-break-inside: avoid; margin-top: 12px; }
        .nota { font-size: 9pt; color: #5f6b64; margin: 6px 0 0; }
        p { margin: 0; }
    </style>
</head>
<body>

<div class="testata">
    <?php if ($logo !== null): ?>
        <img src="<?= $logo ?>" alt="" width="56" height="56"><br>
    <?php endif; ?>
    <?= $h($organizzazione) ?>
</div>

<h1>Il tuo percorso</h1>
<p class="corso"><?= $h($corso['course_title']) ?></p>
<p class="avviso">Questo documento riassume il tuo percorso nel corso. Non è un attestato.</p>

<h2>Scheda anagrafica</h2>
<table class="dati">
    <tr><td class="voce">Nome</td><td><?= $h($scheda['first_name']) ?></td></tr>
    <tr><td class="voce">Cognome</td><td><?= $h($scheda['last_name']) ?></td></tr>
    <tr><td class="voce">Email</td><td><?= $h($scheda['email']) ?></td></tr>
    <tr><td class="voce">Registrazione</td><td><?= Quando::data((string) $scheda['created_at']) ?></td></tr>
</table>

<h2>Riepilogo del corso</h2>
<table class="dati">
    <tr><td class="voce">Corso</td><td><?= $h($corso['course_title']) ?></td></tr>
    <?php foreach ($gruppi as $gruppo): ?>
        <tr><td class="voce">Gruppo</td><td><?= $h($gruppo['name']) ?><?= $gruppo['tutor'] !== null ? ', con ' . $h($gruppo['tutor']) : '' ?></td></tr>
    <?php endforeach; ?>
    <tr><td class="voce">Iscrizione</td><td><?= Quando::data((string) $corso['enrolled_at']) ?></td></tr>
    <tr><td class="voce">Moduli</td><td><?= count($moduli) ?></td></tr>
    <tr><td class="voce">Lezioni</td><td><?= (int) $corso['lessons_total'] ?></td></tr>
</table>

<h2>Stato di completamento</h2>
<table class="dati">
    <tr><td class="voce">Avanzamento</td><td><?= RiepilogoPercorso::percento($corso['progress_pct']) ?></td></tr>
    <tr><td class="voce">Completato il</td><td><?= $corso['completed_at'] !== null ? Quando::data((string) $corso['completed_at']) : 'Non ancora' ?></td></tr>
</table>

<?php if ($moduli !== []): ?>
    <div class="blocco">
        <table>
            <thead><tr><th>Modulo</th><th class="n">Lezioni completate</th></tr></thead>
            <?php foreach ($moduli as $modulo): ?>
                <tr>
                    <td><?= $h($modulo['title']) ?><?= $modulo['is_final'] === 1 ? ' (verifica finale)' : '' ?></td>
                    <td class="n"><?= $modulo['lezioni'] > 0 ? $modulo['fatte'] . ' di ' . $modulo['lezioni'] : '—' ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
<?php endif; ?>

<?php if ($incontri !== []): ?>
    <div class="blocco">
        <table>
            <thead><tr><th>Incontro dal vivo</th><th>Data</th><th class="n">Presenza</th></tr></thead>
            <?php foreach ($incontri as $incontro): ?>
                <tr>
                    <td><?= $h($incontro['title']) ?><?php if (($incontro['module_title'] ?? null) !== null): ?><br><span class="sotto"><?= $h($incontro['module_title']) ?></span><?php endif; ?></td>
                    <td><?= Quando::dataOra((string) $incontro['starts_at']) ?></td>
                    <td class="n"><?= $incontro['joined_at'] !== null ? 'Presente' : ((int) $incontro['concluso'] === 1 ? 'Assente' : 'In programma') ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
<?php else: ?>
    <p class="nota">Nessun incontro dal vivo.</p>
<?php endif; ?>

<h2>Risultati e valutazioni</h2>
<?php if ($questionari === []): ?>
    <p>Il corso non ha questionari.</p>
<?php else: ?>
    <table>
        <thead><tr><th>Questionario</th><th class="n">Tentativi</th><th class="n">Miglior punteggio</th><th class="n">Esito</th></tr></thead>
        <?php foreach ($questionari as $q): ?>
            <?php $tentativi = (int) $q['attempts']; ?>
            <tr>
                <td><?= $h($q['quiz_title']) ?><br><span class="sotto"><?= $h($q['module_title']) ?></span></td>
                <td class="n"><?= $tentativi ?></td>
                <td class="n"><?= $tentativi > 0 && $q['best_score_pct'] !== null ? RiepilogoPercorso::percento($q['best_score_pct']) : '—' ?></td>
                <td class="n"><?= $tentativi === 0 ? 'Non svolto' : ((int) $q['passed'] === 1 ? 'Superato' : 'Non superato') ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
    <p class="nota">Vale il punteggio migliore fra i tentativi<?= count($soglie) === 1 ? '; per superare un questionario serve almeno il ' . $soglie[0] . '%' : '' ?>.</p>
<?php endif; ?>

<h2>Attestati</h2>
<?php if (!empty($corso['certificate_code']) && $corso['certificate_revoked_at'] === null): ?>
    <p>Attestato ottenuto il <?= Quando::data((string) $corso['certificate_issued_at']) ?>, codice di verifica <?= $h($corso['certificate_code']) ?>.</p>
<?php elseif (!empty($corso['certificate_code'])): ?>
    <p>Attestato revocato il <?= Quando::data((string) $corso['certificate_revoked_at']) ?>.</p>
<?php elseif ((int) $corso['rilascia_attestato'] === 0): ?>
    <p>Questo corso non rilascia un attestato.</p>
<?php else: ?>
    <p>Attestato non ancora ottenuto.</p>
<?php endif; ?>

</body>
</html>
