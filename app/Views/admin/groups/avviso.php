<?php

declare(strict_types=1);

use App\Core\CampoContato;
use App\Core\Csrf;
use App\Core\DataApertura;
use App\Core\Icona;
use App\Core\Ordinamento;
use App\Core\Quando;
use App\Models\GroupNoticeModel;

/**
 * «Avvisa il gruppo» (28/12, Alessandro; mockup approvato). Senza avviso il
 * modulo per scriverlo; con un avviso in corso il testo con i comandi per
 * modificarlo (31/12) e toglierlo, e sotto la tabella di chi l'ha letto,
 * nella forma dei membri nella scheda del gruppo. Mai tutti e due insieme: «Modifica» apre il modulo al posto dell'avviso.
 *
 * @var array<string, mixed> $group
 * @var array<string, mixed>|null $avviso
 * @var list<array{full_name: string, email: string, read_at: string|null}>|null $letture
 * @var string $testo
 * @var string $finoAl
 * @var string|null $errore
 * @var bool $modifica il modulo cambia l'avviso in corso
 */

$groupId = (int) $group['id'];
?>
<div class="page-header">
    <a href="/admin/groups/<?= $groupId ?>/edit" class="back-link"><span class="back-link-testo"><?= htmlspecialchars((string) $group['nome_staff']) ?></span></a>
    <h1>Avvisa il gruppo</h1>
    <p class="page-subtitle">I partecipanti lo vedono in cima a «I miei corsi», finché non premono «Ho letto»</p>
</div>

<?php require __DIR__ . '/../_flash.php'; ?>

<?php if ($errore !== null): ?>
    <div class="alert alert-error" role="alert"><?= htmlspecialchars($errore) ?></div>
<?php endif; ?>

<?php if (!$modifica && $avviso !== null && $letture !== null): ?>
    <section class="card">
        <h2>Avviso in corso</h2>
        <p><?= nl2br(htmlspecialchars((string) $avviso['notice']), false) ?></p>
        <p class="card-meta">Inviato il <?= Quando::dataOra((string) $avviso['created_at']) ?> · visibile fino al <?= Quando::data((string) $avviso['visible_until']) ?></p>

        <div class="module-card-actions">
            <a href="/admin/groups/<?= $groupId ?>/avviso/modifica" class="link-btn comando-con-icona"><?= Icona::svg('pencil') ?>Modifica</a>
            <form action="/admin/groups/<?= $groupId ?>/avviso/togli" method="post"
                  onsubmit="return confirm('Togliere l’avviso? Chi non l’ha ancora letto non lo vedrà più.');">
                <?= Csrf::field() ?>
                <button type="submit" class="link-btn comando-con-icona"><?= Icona::svg('x-circle') ?>Togli l’avviso</button>
            </form>
        </div>
    </section>

    <?php
    $letti = count(array_filter($letture, static fn (array $r): bool => $r['read_at'] !== null));
    $ordine = Ordinamento::daRichiesta([
        'nome' => ['full_name', Ordinamento::TESTO, 'email'],
        'letto' => ['read_at', Ordinamento::DATA],
    ]);
    ?>
    <section class="card">
        <?php if ($letture === []): ?>
            <h2>Partecipanti</h2>
            <p class="empty-state-small">Il gruppo non ha ancora partecipanti.</p>
        <?php else: ?>
            <h2>Letto da <?= $letti ?> <?= $letti === 1 ? 'partecipante' : 'partecipanti' ?> su <?= count($letture) ?></h2>
            <div class="tabella-schede">
            <table class="data-table" role="table">
                <thead role="rowgroup">
                <tr role="row">
                    <?= $ordine->th('Nome', 'nome') ?>
                    <?= $ordine->th('Letto il', 'letto') ?>
                </tr>
                </thead>
                <tbody role="rowgroup">
                <?php foreach ($ordine->applica($letture) as $riga): ?>
                    <tr role="row">
                        <td role="cell" data-label="Nome"><?= htmlspecialchars($riga['full_name']) ?></td>
                        <td role="cell" data-label="Letto il"><?= $riga['read_at'] === null ? 'Non ancora' : Quando::dataOra($riga['read_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </section>
<?php else: ?>
    <section class="card">
        <h2><?= $modifica ? 'Modifica l’avviso' : 'Nuovo avviso' ?></h2>
        <form action="/admin/groups/<?= $groupId ?>/avviso<?= $modifica ? '/modifica' : '' ?>" method="post" class="form">
            <?= Csrf::field() ?>
            <?= CampoContato::html('notice', 'Testo', 'notice', GroupNoticeModel::MAX_TESTO, $testo, 4, true) ?>
            <p class="form-hint">Lo vede solo chi entra in Pistacchio: per le cose urgenti avvisa anche in un altro modo.</p>

            <label for="visible_until">Visibile fino al</label>
            <input type="date" id="visible_until" name="visible_until" required
                   min="<?= date('Y-m-d') ?>" max="<?= substr(DataApertura::entro(), 0, 10) ?>"
                   value="<?= htmlspecialchars($finoAl) ?>">
            <?php if ($modifica): ?>
                <p class="form-hint">Se cambi il testo, l’avviso ricompare a tutti, anche a chi lo ha già letto, e il conto delle letture riparte da zero.</p>
            <?php endif; ?>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $modifica ? 'Salva' : 'Invia l’avviso' ?></button>
                <a href="/admin/groups/<?= $groupId ?>/<?= $modifica ? 'avviso' : 'edit' ?>" class="btn btn-secondary">Annulla</a>
            </div>
        </form>
    </section>
    <script src="<?= App\Core\Risorsa::url('/assets/js/quiz-open-count.js') ?>"></script>
<?php endif; ?>
