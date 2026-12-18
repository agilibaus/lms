<?php

declare(strict_types=1);

use App\Core\Csrf;

/** @var string|null $notice */

ob_start();
?>
<?php /* Sotto il titolo una frase che spiega, come in Accedi e Registrati
   (18/12, Alessandro): prima ripeteva il nome della pagina, e la frase che
   spiegava stava in un paragrafo a parte, che ora non c'è più. */ ?>
<p class="auth-subtitle">Inserisci l'indirizzo del tuo account e ricevi un link per scegliere una nuova password.</p>

<?php if (!empty($notice)): ?>
    <div class="alert alert-success"><?= htmlspecialchars($notice) ?></div>
<?php endif; ?>

<form action="/password/dimenticata" method="post" class="auth-form">
    <?= Csrf::field() ?>

    <label for="email">Email</label>
    <input type="email" id="email" name="email" required maxlength="190" autofocus autocomplete="email">

    <button type="submit" class="btn btn-primary btn-block">Invia il link</button>
</form>

<p class="auth-links"><a href="/login">Torna all'accesso</a></p>
<?php
$cardContent = ob_get_clean();
require __DIR__ . '/_card.php';
