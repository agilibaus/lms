<?php

declare(strict_types=1);

/**
 * «Powered by Pistacchio LMS © anno» in fondo a ogni pagina (07/12,
 * Alessandro): le pagine interne, quelle di accesso nei due aspetti e la
 * privacy. Qui «Pistacchio LMS» e' il programma, non l'organizzazione: per
 * questo e' scritto fisso, e porta al repository. L'anno e' quello di oggi.
 *
 * In fondo allo schermo quando la pagina e' corta, dopo il contenuto quando
 * e' lunga: lo decide il contenitore, con `margin-top: auto`.
 */
?>
<p class="piede-piattaforma nota-piccola">
    Powered by <a href="https://github.com/agilibaus/lms">Pistacchio LMS</a> © <?= date('Y') ?>
</p>
