<?php

declare(strict_types=1);

use App\Core\FiltroGruppo;

/**
 * Il menu «Gruppo» dei report di un corso (26/12, `FiltroGruppo`): un modulo
 * GET sulla stessa pagina, senza JavaScript. Tiene l'ordine, il modulo aperto
 * e da dove si e' arrivati.
 *
 * @var FiltroGruppo $filtro
 */
if (!$filtro->disponibile()) {
    return;
}

$scelta = $filtro->scelta();
$voce = static fn (string $valore, string $testo): string => '<option value="' . htmlspecialchars($valore) . '"'
    . ($valore === (string) $scelta ? ' selected' : '') . '>' . htmlspecialchars($testo) . '</option>';
$codici = $filtro->codici();
?>
<form method="get" class="form-inline report-filtro">
    <?php foreach (['ordina', 'verso', 'modulo', 'da', 'da_id', 'torna'] as $nome): ?>
        <?php if (is_string($_GET[$nome] ?? null)): ?>
            <input type="hidden" name="<?= $nome ?>" value="<?= htmlspecialchars($_GET[$nome]) ?>">
        <?php endif; ?>
    <?php endforeach; ?>
    <label for="filtro-gruppo">Gruppo</label>
    <select id="filtro-gruppo" name="<?= FiltroGruppo::PARAMETRO ?>" class="campo">
        <?= $voce('', 'Tutti gli iscritti') ?>
        <?php if ($codici !== []): ?>
            <optgroup label="Per codice">
                <?php foreach ($codici as $valore => $testo): ?>
                    <?= $voce($valore, $testo) ?>
                <?php endforeach; ?>
            </optgroup>
        <?php endif; ?>
        <optgroup label="Per gruppo">
            <?php foreach ($filtro->gruppi() as $id => $nome): ?>
                <?= $voce((string) $id, $nome) ?>
            <?php endforeach; ?>
        </optgroup>
        <?php if ($filtro->offreSenzaGruppo()): ?>
            <?= $voce($filtro->valoreSenzaGruppo(), 'Senza gruppo') ?>
        <?php endif; ?>
    </select>
    <button type="submit" class="btn btn-secondary">Filtra</button>
</form>
