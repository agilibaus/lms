<?php

declare(strict_types=1);

use App\Core\DataApertura;
use App\Core\Ricorrenza;

/*
 * «Ripeti l'incontro» in «Nuova sessione live» (25/12, Alessandro, sul modello
 * di Zoom): la ricorrenza, la fine e l'elenco delle date, da cui togliere
 * quelle che non vanno. Dopo la creazione ogni incontro e' indipendente:
 * per questo in «Modifica sessione» non c'e'; li' si sceglie se spostare
 * anche i successivi (29/12).
 *
 * Le date le calcola il server (`/live/ricorrenza`); sessione-ripeti.js le
 * mostra e nasconde i campi che non servono. Senza JavaScript i campi sono
 * tutti visibili e si creano tutte le date.
 */
$oggi = new DateTimeImmutable('today');
?>
<label class="checkbox-label ruoli-interruttore ripeti-interruttore">
    <input type="checkbox" name="ripeti" value="1" id="ripeti" autocomplete="off">
    <span>
        <span class="ruoli-interruttore-nome">Ripeti l’incontro</span>
        <span class="ruoli-interruttore-cosa">Crea più incontri in una volta sola, alla stessa ora.</span>
    </span>
</label>

<fieldset class="ripeti" id="ripeti-campi">
    <legend class="sr-only">Ripetizione dell’incontro</legend>

    <div class="ripeti-riga">
        <div>
            <label for="ricorrenza">Ricorrenza</label>
            <select id="ricorrenza" name="ricorrenza">
                <?php foreach (Ricorrenza::TIPI as $valore => $nome): ?>
                    <option value="<?= $valore ?>" <?= $valore === 'settimanale' ? 'selected' : '' ?>><?= $nome ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="ripeti-ogni">Ripeti ogni</label>
            <div class="ripeti-valore">
                <input type="number" id="ripeti-ogni" name="ogni" value="1" min="1" max="<?= Ricorrenza::MAX_OGNI ?>"
                       aria-describedby="ripeti-unita">
                <span id="ripeti-unita">giorni, settimane o mesi</span>
            </div>
        </div>
    </div>

    <fieldset class="checkbox-group" id="ripeti-giorni">
        <legend>Nei giorni</legend>
        <div class="ripeti-scelte">
            <?php for ($g = 1; $g <= 7; $g++): ?>
                <?php $nome = Ricorrenza::nomeGiorno($g); ?>
                <label class="ripeti-scelta">
                    <input type="checkbox" name="giorni[]" value="<?= $g ?>" aria-label="<?= $nome ?>">
                    <span aria-hidden="true"><?= mb_convert_case(mb_substr($nome, 0, 3), MB_CASE_TITLE) ?></span>
                </label>
            <?php endfor; ?>
        </div>
    </fieldset>

    <fieldset class="checkbox-group" id="ripeti-mese">
        <legend>Quando nel mese</legend>
        <?php /* Con l'inizio scelto le voci dicono il giorno: «Il secondo giovedì del mese». */ ?>
        <?php foreach (['giorno' => 'Lo stesso giorno del mese', 'settimana' => 'La stessa settimana e lo stesso giorno',
            'ultimo' => 'L’ultima volta che quel giorno cade nel mese'] as $valore => $nome): ?>
            <label class="ripeti-scelta">
                <input type="radio" name="mensile" value="<?= $valore ?>" <?= $valore === 'giorno' ? 'checked' : '' ?>>
                <span><?= $nome ?></span>
            </label>
        <?php endforeach; ?>
    </fieldset>

    <fieldset class="checkbox-group" id="ripeti-fine">
        <legend>Fine della ripetizione</legend>
        <div class="ripeti-valore">
            <label class="ripeti-scelta">
                <input type="radio" name="fine_ripetizione" value="numero" checked>
                <span>Dopo</span>
            </label>
            <input type="number" id="ripeti-quanti" name="quanti" value="7" min="2" max="<?= Ricorrenza::MAX_DATE ?>"
                   aria-label="Numero di incontri">
            <span>incontri</span>
        </div>
        <div class="ripeti-valore">
            <label class="ripeti-scelta">
                <input type="radio" name="fine_ripetizione" value="data">
                <span>Entro il</span>
            </label>
            <input type="date" id="ripeti-entro" name="entro" aria-label="Data entro cui finisce la ripetizione"
                   max="<?= $oggi->modify('+' . DataApertura::MAX_ANNI_AVANTI . ' years')->format('Y-m-d') ?>">
        </div>
    </fieldset>

    <fieldset class="checkbox-group" id="ripeti-elenco" hidden>
        <legend>Date degli incontri</legend>
        <p class="form-hint ripeti-riassunto" id="ripeti-riassunto" role="status"></p>
        <ul class="ripeti-date" id="ripeti-date"></ul>
        <p class="form-hint" id="ripeti-aiuto">
            Togli la spunta alle date in cui l’incontro non si fa. Dopo la creazione ogni incontro si modifica o si
            elimina da solo, oppure insieme ai successivi.
        </p>
    </fieldset>
</fieldset>
