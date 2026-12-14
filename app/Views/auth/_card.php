<?php

declare(strict_types=1);

use App\Core\AuthLayout;

/**
 * Cornice condivisa dalle pagine pubbliche di accesso, registrazione e
 * recupero password, e dalla pagina di cambio password obbligato.
 *
 * Due aspetti, scelti dal pannello (Aspetto): "guscio", il riquadro centrato
 * di sempre, e "affiancato", con la presentazione a sinistra e il modulo a
 * destra. Il contenuto — `$cardContent` — e' lo stesso nei due casi: cambia
 * solo cio' che gli sta intorno, e nessuna pagina va scritta due volte.
 *
 * @var string $pageTitle
 * @var string $cardContent
 * @var string|null $aspettoForzato  `AuthLayout::GUSCIO` per avere sempre il riquadro centrato
 */

// Una pagina puo' chiedere sempre il riquadro centrato (24/11): la verifica
// di un certificato, aperta quasi sempre da un estraneo, a cui la
// presentazione affiancata non serve.
$aspetto = $aspettoForzato ?? AuthLayout::current();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> · <?= htmlspecialchars(App\Core\Marchio::nome()) ?></title>
    <?= App\Core\AuthLayout::metaDescrizione() ?>
    <?= App\Core\Marchio::faviconHtml() ?>
    <?php /* Il font viene chiesto subito, in parallelo al foglio di stile,
             invece di aspettare che il CSS sia letto e analizzato: senza
             questa riga il testo compare prima nel carattere di sistema e
             cambia sotto gli occhi un attimo dopo. `crossorigin` serve anche
             se il file e' nostro — i font si scaricano sempre in modalita'
             CORS, e senza quell'attributo il browser lo scaricherebbe due
             volte. */ ?>
    <link rel="preload" href="/assets/fonts/albert-sans-latin.woff2" as="font"
          type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= App\Core\FoglioDiStile::href() ?>">
<?php /* I colori scelti dal pannello, DOPO il foglio di stile: l'ultima
         dichiarazione vince, e cosi' `style.css` non viene mai riscritto —
         le patch future non ci vanno in conflitto (§8.5). Niente quando non
         c'e' niente da cambiare. */ ?>
<?php /* I ritocchi sui singoli elementi stanno in fondo, dopo le variabili:
         sono regole piu' specifiche e devono poter vincere su quelle del
         foglio di stile. Valgono solo qui, per questo il guscio
         dell'applicazione non li stampa. */ ?>
<?php /* Lo sfondo scelto in Aspetto (07/12): un colore al posto di quello
         della tavolozza, o un'immagine. Dopo i ritocchi: vince su tutto. */ ?>
<?php $coloriTema = App\Core\Theme::bloccoFont() . App\Core\Theme::blocco()
    . App\Core\ElementStyle::blocco() . App\Core\SfondoAccesso::blocco(); ?>
<?php /* Con un'immagine i testi che ci stanno sopra hanno un velo chiaro,
         se non e' stato spento in Aspetto (08/12). */ ?>
<?php $conImmagine = App\Core\SfondoAccesso::haImmagine() && App\Core\SfondoAccesso::velo() ? ' auth-con-immagine' : ''; ?>
<?php if ($coloriTema !== ''): ?>
    <style><?= $coloriTema ?></style>
<?php endif; ?>
</head>
<?php if ($aspetto === AuthLayout::AFFIANCATO): ?>
<body class="auth-body-split<?= $conImmagine ?>">
<div class="auth-split">
    <section class="auth-scene">
        <div class="scene-brand">
            <?php /* alt vuoto: il nome sta gia' scritto accanto, e un lettore
                     di schermo lo direbbe due volte. */ ?>
            <img src="<?= htmlspecialchars(App\Core\Marchio::logoUrl()) ?>" alt="" width="34" height="34" class="scene-mark">
            <?= htmlspecialchars(App\Core\Marchio::nome()) ?>
        </div>

        <div class="scene-claim">
            <?php /* Gli a capo scritti dall'admin diventano <br>: e' lui a
                     decidere dove spezza il titolo, non la larghezza della
                     finestra. Il testo passa prima da htmlspecialchars. */ ?>
            <h2><?= nl2br(htmlspecialchars(AuthLayout::title()), false) ?></h2>
            <p><?= nl2br(htmlspecialchars(AuthLayout::text()), false) ?></p>
        </div>
    </section>

    <?php /* <main>: qui sta la pagina vera (il modulo). Senza, chi usa un
             lettore di schermo non ha un punto da cui partire (12/12,
             PageSpeed); la scena a sinistra e' solo presentazione. */ ?>
    <main class="auth-panel">
        <div class="auth-panel-inner">
            <?php /* Qui il titolo della pagina — "Accedi", "Registrati" — e non
                     il nome della piattaforma, che sta gia' a sinistra. Nel
                     guscio e' il contrario: li' non c'e' altro posto per il
                     marchio. */ ?>
            <h1 class="auth-panel-title"><?= htmlspecialchars($pageTitle) ?></h1>
            <?= $cardContent ?>
        </div>
        <?php require __DIR__ . '/../partials/piede.php'; ?>
    </main>
</div>
<?php /* «Accedi», «Registrati»: non si premono due volte (14/12). */ ?>
<script src="<?= App\Core\Risorsa::url('/assets/js/invio-in-corso.js') ?>" defer></script>
</body>
<?php else: ?>
<body class="auth-body<?= $conImmagine ?>">
<main class="auth-card">
    <h1 class="auth-title"><?= htmlspecialchars(App\Core\Marchio::nome()) ?></h1>
    <?= $cardContent ?>
</main>
<?php require __DIR__ . '/../partials/piede.php'; ?>
<script src="<?= App\Core\Risorsa::url('/assets/js/invio-in-corso.js') ?>" defer></script>
</body>
<?php endif; ?>
</html>
