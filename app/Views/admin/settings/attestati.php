<?php

declare(strict_types=1);

use App\Core\Attestato;
use App\Core\Csrf;
use App\Core\Icona;

/**
 * Impostazioni › Attestati (12/12, Alessandro): l'ente in cima, i dati in
 * fondo e la firma. Fatta come Pagamenti: riquadri in un solo modulo, un
 * solo «Salva». La rimozione della firma e' immediata, con la conferma: un
 * modulo a parte, qui fuori, che il pulsante richiama con `form`, come il
 * logo in Aspetto.
 *
 * @var array<string, string> $valori
 * @var string $nomeAspetto
 * @var string|null $firma l'immagine come `data:`, o null
 * @var array|null $lastUpdate
 */

$campo = static function (string $chiave, string $id, string $etichetta, array $valori, string $aiuto = ''): string {
    $html = '<label for="' . $id . '">' . htmlspecialchars($etichetta) . '</label>' . "\n"
        . '        <input type="text" id="' . $id . '" name="' . $chiave . '" maxlength="' . Attestato::TESTI[$chiave] . '"'
        . ' value="' . htmlspecialchars($valori[$chiave]) . '"' . ($aiuto !== '' ? ' aria-describedby="' . $id . '-aiuto"' : '') . '>' . "\n";

    if ($aiuto !== '') {
        $html .= '        <p class="form-hint" id="' . $id . '-aiuto">' . $aiuto . '</p>' . "\n";
    }

    return $html;
};
?>
<div class="page-header">
    <a href="/admin/settings" class="back-link"><span class="back-link-testo">Impostazioni</span></a>
    <h1>Attestati</h1>
    <p class="page-subtitle">Che cosa compare sull’attestato, oltre al nome dello studente e al corso.</p>
</div>

<?php require __DIR__ . '/../_flash.php'; ?>

<?php if ($firma !== null): ?>
    <form id="attestato-firma-elimina" action="/admin/settings/attestati/firma/elimina" method="post" hidden
          onsubmit="return confirm('Rimuovere la firma? Gli attestati rilasciati da ora non l’avranno.');">
        <?= Csrf::field() ?>
    </form>
<?php endif; ?>

<form action="/admin/settings/attestati" method="post" enctype="multipart/form-data" class="form">
    <?= Csrf::field() ?>

    <section class="card">
        <h2>Intestazione</h2>

        <?= $campo(Attestato::KEY_ENTE, 'attestato-ente', 'Ente che rilascia l’attestato', $valori,
            'In cima all’attestato, sotto il logo. Lasciando il campo vuoto compare il nome scelto in Aspetto («'
            . htmlspecialchars($nomeAspetto) . '»).') ?>
    </section>

    <section class="card">
        <h2>Piede</h2>
        <p class="riquadro-intro">In fondo all’attestato, su una riga. I campi vuoti non compaiono.</p>

        <?= $campo(Attestato::KEY_INDIRIZZO, 'attestato-indirizzo', 'Indirizzo', $valori) ?>
        <?= $campo(Attestato::KEY_PIVA, 'attestato-piva', 'Partita IVA', $valori) ?>
        <?= $campo(Attestato::KEY_CF, 'attestato-cf', 'Codice fiscale', $valori) ?>
    </section>

    <section class="card">
        <h2>Firma</h2>

        <label for="attestato-firma"><?= $firma !== null ? 'Sostituisci l’immagine della firma' : 'Immagine della firma' ?></label>
        <?php if ($firma !== null): ?>
            <img class="firma-anteprima" src="<?= $firma ?>" alt="La firma attuale" data-anteprima-di="attestato-firma">
        <?php else: ?>
            <img class="firma-anteprima" alt="" data-anteprima-di="attestato-firma" hidden>
        <?php endif; ?>
        <input type="file" id="attestato-firma" name="firma" accept="image/png,image/jpeg,image/gif"
               aria-describedby="attestato-firma-aiuto" data-anteprima-max-byte="<?= Attestato::MAX_BYTES ?>">
        <p class="form-hint" data-anteprima-mostra="attestato-firma" hidden>Anteprima: premi «Salva» per salvarla.</p>
        <p class="form-hint" id="attestato-firma-aiuto">
            PNG, JPG o GIF, fino a 1 MB. Meglio su fondo bianco o trasparente, più larga che alta.
            Senza immagine, l’attestato non ha la firma.
        </p>
        <?php if ($firma !== null): ?>
            <button type="submit" form="attestato-firma-elimina" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Rimuovi la firma</button>
        <?php endif; ?>

        <?= $campo(Attestato::KEY_RUOLO, 'attestato-ruolo', 'Ruolo', $valori) ?>
        <?= $campo(Attestato::KEY_FIRMATARIO, 'attestato-firmatario', 'Nome', $valori, 'Sotto la firma, uno sopra l’altro.') ?>
    </section>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Salva</button>
        <a href="/admin/settings" class="btn btn-secondary">Annulla</a>
    </div>
</form>

<?php if ($lastUpdate !== null): ?>
    <p class="form-hint">
        Ultima modifica:
        <?= htmlspecialchars(date('d/m/Y H:i', (int) strtotime((string) $lastUpdate['updated_at'])))
            . ($lastUpdate['full_name'] !== null
                ? ' — ' . htmlspecialchars((string) $lastUpdate['full_name'])
                : '') ?>
    </p>
<?php endif; ?>
