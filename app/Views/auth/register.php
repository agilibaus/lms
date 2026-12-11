<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Privacy;

/** @var array<string, string> $errori  campo => frase, sotto il campo (24/11) */
/** @var array $old */
/** @var int $minPassword */
/** @var string $passwordHint */

ob_start();
?>
<p class="auth-subtitle">Crea il tuo account studente</p>
<?php
// L'errore di un campo, subito sotto il campo (24/11, Alessandro): tutti
// insieme, brevi, piccoli e rossi.
$errore = static function (string $campo) use ($errori): string {
    return isset($errori[$campo])
        ? '<p class="campo-errore" id="errore-' . $campo . '">' . htmlspecialchars($errori[$campo]) . '</p>'
        : '';
};
// E collegato al campo per i lettori di schermo (24/11): il campo si segna
// come non valido e dice il suo errore (la password anche la regola). Il
// cursore va sul primo campo da correggere, invece che sempre sul nome.
$primoErrore = array_key_first($errori);
$attributi = static function (string $campo, array $descrizioni = []) use ($errori, $primoErrore): string {
    if (isset($errori[$campo])) {
        $descrizioni[] = 'errore-' . $campo;
    }

    return ($descrizioni !== [] ? ' aria-describedby="' . implode(' ', $descrizioni) . '"' : '')
        . (isset($errori[$campo]) ? ' aria-invalid="true"' : '')
        . (($primoErrore ?? 'first_name') === $campo ? ' autofocus' : '');
};
?>

<form action="/register" method="post" class="auth-form">
    <?= Csrf::field() ?>

    <?php /* Nome e cognome separati (07/10): dal profilo lo studente potra'
             scegliere di comparire agli altri con il solo nome o le iniziali. */ ?>
    <?php /* Affiancati (Elena, 07/10): uno sopra l'altro allungavano il modulo
             senza bisogno. Dove lo spazio non basta vanno a capo da soli. */ ?>
    <div class="campi-affiancati">
        <div>
            <label for="first_name">Nome</label>
            <input type="text" id="first_name" name="first_name" required maxlength="100"
                   autocomplete="given-name"<?= $attributi('first_name') ?>
                   value="<?= htmlspecialchars((string) ($old['first_name'] ?? '')) ?>">
            <?= $errore('first_name') ?>
        </div>
        <div>
            <label for="last_name">Cognome</label>
            <input type="text" id="last_name" name="last_name" required maxlength="100"
                   autocomplete="family-name"<?= $attributi('last_name') ?>
                   value="<?= htmlspecialchars((string) ($old['last_name'] ?? '')) ?>">
            <?= $errore('last_name') ?>
        </div>
    </div>

    <label for="email">Email</label>
    <input type="email" id="email" name="email" required maxlength="190" autocomplete="email"<?= $attributi('email') ?>
           value="<?= htmlspecialchars((string) ($old['email'] ?? '')) ?>">
    <?= $errore('email') ?>

    <label for="password">Password</label>
    <span class="campo-password">
        <input type="password" id="password" name="password" required
               minlength="<?= (int) $minPassword ?>" autocomplete="new-password"<?= $attributi('password', ['regola-password']) ?>>
        <?= App\Core\OcchioPassword::pulsante() ?>
    </span>
    <?php /* La regola subito sotto il campo a cui si riferisce (24/11). */ ?>
    <p class="form-hint regola-password" id="regola-password"><?= htmlspecialchars($passwordHint) ?></p>
    <?php /* L'errore dopo la regola, che resta subito sotto il campo. */ ?>
    <?= $errore('password') ?>

    <label for="password_confirm">Conferma password</label>
    <span class="campo-password">
        <input type="password" id="password_confirm" name="password_confirm" required
               minlength="<?= (int) $minPassword ?>" autocomplete="new-password"<?= $attributi('password_confirm') ?>>
        <?= App\Core\OcchioPassword::pulsante() ?>
    </span>
    <?= $errore('password_confirm') ?>

    <button type="submit" class="btn btn-primary btn-block">Registrati</button>

    <?php /* Privacy (18/11): l'informativa si comunica qui, con una frase e
             il collegamento. Nessuna casella da spuntare: e' una
             comunicazione, non un consenso. Solo quando ce n'e' una pubblicata. */ ?>
    <?php if (Privacy::inVigore() !== null): ?>
        <p class="form-hint nota-privacy">
            Registrandoti dichiari di aver preso visione della nostra
            <a href="<?= htmlspecialchars(Privacy::link('registrazione')) ?>" data-privacy-registrazione>Informativa sulla privacy</a>.
        </p>
    <?php endif; ?>
</form>

<p class="auth-links">
    Hai già un account? <a href="/login">Accedi</a>
</p>
<?php if (Privacy::inVigore() !== null): ?>
    <script src="<?= App\Core\Risorsa::url('/assets/js/registrazione-privacy.js') ?>" defer></script>
<?php endif; ?>
<?php /* L'occhio nei campi della password (11/12). */ ?>
<?= App\Core\OcchioPassword::script() ?>
<?php
$cardContent = ob_get_clean();
require __DIR__ . '/_card.php';
