<?php

declare(strict_types=1);

use App\Core\Csrf;

/**
 * L'anteprima: che cosa succederebbe premendo «Importa».
 *
 * @var list<array<string, mixed>> $righe
 * @var list<array<string, mixed>> $nuovi
 * @var list<array<string, mixed>> $aggiornati chi esiste gia' e riceve telefono o citta' (10/12)
 * @var list<array<string, mixed>> $scartate
 * @var string $nomeFile
 */
?>
<div class="page-header">
    <a href="/admin/users/importa" class="back-link"><span class="back-link-testo">Importa utenti</span></a>
    <h1>Anteprima</h1>
    <p class="page-subtitle">
        <?= htmlspecialchars($nomeFile) ?> — <?= count($righe) ?> righe lette.
        <strong>Non è stato ancora creato né cambiato niente.</strong>
    </p>
</div>

<?php require __DIR__ . '/../_flash.php'; ?>

<?php
// Le tre parti della frase (10/12): chi si crea, chi si aggiorna, chi si salta.
$daFare = count($nuovi) + count($aggiornati);
$parti = [];

if ($nuovi !== []) {
    $parti[] = (count($nuovi) === 1 ? 'verrà creato <strong>1</strong> utente' : 'verranno creati <strong>' . count($nuovi) . '</strong> utenti');
}

if ($aggiornati !== []) {
    $parti[] = (count($aggiornati) === 1 ? 'verrà aggiornato <strong>1</strong> utente' : 'verranno aggiornati <strong>' . count($aggiornati) . '</strong> utenti')
        . ' che esiste già';
}

if ($scartate !== []) {
    $parti[] = '<strong>' . count($scartate) . '</strong> ' . (count($scartate) === 1 ? 'riga verrà saltata' : 'righe verranno saltate');
}

$frase = count($parti) > 1
    ? implode(', ', array_slice($parti, 0, -1)) . ' e ' . end($parti)
    : ($parti[0] ?? '');
?>
<div class="alert <?= $daFare === 0 ? 'alert-warning' : 'alert-success' ?>">
    <?php if ($daFare === 0): ?>
        Nessuna riga importabile: sotto c'è scritto perché, riga per riga.
    <?php else: ?>
        <?= ucfirst($frase) ?>.
    <?php endif; ?>
</div>

<section class="card">
    <h2>Riga per riga</h2>

    <?php /* La prima colonna e' il numero di riga: niente titolo dalla prima colonna. */ ?>
    <div class="tabella-schede schede-senza-titolo">
        <table class="data-table" role="table">
            <thead role="rowgroup">
            <tr role="row">
                <th scope="col" role="columnheader">Riga</th>
                <th scope="col" role="columnheader">Email</th>
                <th scope="col" role="columnheader">Nome</th>
                <th scope="col" role="columnheader">Gruppo</th>
                <th scope="col" role="columnheader">Esito</th>
            </tr>
            </thead>
            <tbody role="rowgroup">
            <?php foreach ($righe as $riga): ?>
                <tr role="row" class="<?= $riga['errore'] !== null ? 'row-past' : '' ?>">
                    <td role="cell" data-label="Riga"><?= (int) $riga['numero'] ?></td>
                    <td role="cell" data-label="Email"><?= htmlspecialchars((string) $riga['email']) ?></td>
                    <td role="cell" data-label="Nome"><?= htmlspecialchars((string) $riga['nome']) ?><?php
                        // Telefono e citta' sotto il nome (10/12): in due colonne
                        // proprie la tabella non ci stava, e le parole si spezzavano.
                        $contatti = array_filter([(string) ($riga['telefono'] ?? ''), (string) ($riga['citta'] ?? '')], static fn (string $v): bool => $v !== '');
                        if ($contatti !== []): ?><span class="cell-sub"><?= htmlspecialchars(implode(' · ', $contatti)) ?></span><?php endif; ?></td>
                    <td role="cell" data-label="Gruppo"><?= htmlspecialchars((string) $riga['gruppo']) ?></td>
                    <td role="cell" data-label="Esito">
                        <?php if ($riga['errore'] === null && ($riga['azione'] ?? 'crea') === 'aggiorna'): ?>
                            <span class="badge badge-success">Da aggiornare</span>
                            <span class="cell-sub"><?= htmlspecialchars((string) $riga['nota']) ?></span>
                        <?php elseif ($riga['errore'] === null): ?>
                            <span class="badge badge-success">Da creare</span>
                        <?php else: ?>
                            <?php /* Il motivo scritto per esteso, non un'icona: chi
                                     guarda deve poter correggere il file, e per
                                     correggerlo deve sapere che cosa non andava. */ ?>
                            <span class="badge badge-muted">Saltata</span>
                            <span class="cell-sub"><?= htmlspecialchars((string) $riga['errore']) ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($daFare > 0): ?>
    <form action="/admin/users/importa" method="post" class="form">
        <?= Csrf::field() ?>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">
                <?php if ($nuovi === []): ?>
                    Aggiorna <?= count($aggiornati) ?> <?= count($aggiornati) === 1 ? 'utente' : 'utenti' ?>
                <?php elseif ($aggiornati === []): ?>
                    Importa <?= count($nuovi) ?> <?= count($nuovi) === 1 ? 'utente' : 'utenti' ?>
                <?php else: ?>
                    Importa <?= count($nuovi) ?> e aggiorna <?= count($aggiornati) ?>
                <?php endif; ?>
            </button>
            <a href="/admin/users/importa" class="btn btn-secondary">Cambia file</a>
        </div>
    </form>
<?php else: ?>
    <p><a href="/admin/users/importa" class="btn btn-secondary">Torna indietro</a></p>
<?php endif; ?>
