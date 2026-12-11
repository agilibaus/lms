<?php

declare(strict_types=1);

defined('LMS_INSTALLER') || exit('Accesso diretto non consentito.');

/** @var array<string, string> $data */
/** @var string|null $error */
/** @var string $token */

// L'occhio nei campi della password (11/12): lo stesso pulsante di
// App\Core\OcchioPassword, scritto qui perche' l'installazione non usa le
// classi di app/. Lo accende /assets/js/password-occhio.js.
$occhio = '<button type="button" class="campo-password-occhio" aria-pressed="false"'
    . ' aria-label="Mostra la password" title="Mostra la password" hidden>'
    . '<svg class="icona icona-eye" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true" focusable="false"><path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/><path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/></svg>'
    . '<svg class="icona icona-eye-slash" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true" focusable="false"><path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7 7 0 0 0-2.79.588l.77.771A6 6 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755q-.247.248-.517.486z"/><path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829"/><path d="M3.35 5.47q-.27.24-.518.487A13 13 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7 7 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12z"/></svg>'
    . '</button>';
?>
<div class="alert alert-success">Schema importato: il database è pronto.</div>

<p>Crea l'Amministratore. Da qui in poi tutti gli altri utenti si gestiscono dal pannello,
   senza toccare il database.</p>

<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<form method="post" action="?step=admin" class="form">
    <input type="hidden" name="_token" value="<?= htmlspecialchars($token) ?>">

    <label for="first_name">Nome</label>
    <input type="text" id="first_name" name="first_name" required maxlength="100"
           value="<?= htmlspecialchars($data['admin_first_name'] ?? '') ?>">

    <label for="last_name">Cognome</label>
    <input type="text" id="last_name" name="last_name" required maxlength="100"
           value="<?= htmlspecialchars($data['admin_last_name'] ?? '') ?>">

    <label for="email">Email</label>
    <input type="email" id="email" name="email" required maxlength="190"
           value="<?= htmlspecialchars($data['admin_email'] ?? '') ?>">

    <label for="password">Password</label>
    <span class="campo-password">
        <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
        <?= $occhio ?>
    </span>

    <label for="password_confirm">Conferma password</label>
    <span class="campo-password">
        <input type="password" id="password_confirm" name="password_confirm" required minlength="8"
               autocomplete="new-password">
        <?= $occhio ?>
    </span>
    <p class="form-hint">Almeno 8 caratteri. Sarà la password con cui accederai alla piattaforma.</p>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Continua</button>
    </div>
</form>
<script src="/assets/js/password-occhio.js" defer></script>
