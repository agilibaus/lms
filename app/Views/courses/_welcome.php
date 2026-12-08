<?php

declare(strict_types=1);

use App\Core\Csrf;

/**
 * Il benvenuto del tutor in cima alla pagina del corso (07/10), per lo
 * studente: completo nelle prime visite, poi ridotto a una riga che lo
 * riapre («Mostra»). La riga e' un `details`, quindi si apre senza
 * JavaScript. Dentro la scheda, sotto il nome, l'email del tutor e il link
 * al gruppo WhatsApp dello studente, se ci sono: nella riga ridotta no, si
 * vedono riaprendola (scelta di Elena).
 *
 * Lo script serve solo a una cosa: dire al server che l'audio e' stato
 * ascoltato fino in fondo, cosi' dalla visita dopo il benvenuto e' ridotto.
 * Senza, vale il conto delle visite.
 *
 * La foto e' quella del profilo del tutor (09/10), la stessa della pagina
 * del gruppo: un tutor ha sempre una foto (`AvatarImage::obbligatoria()`).
 * Se mancasse lo stesso — un tutor rimasto senza da prima della regola —
 * la scheda resta senza immagine invece di mostrarne una rotta.
 *
 * @var array{id:int, tutor_id:int, tutor_name:string, contact_email:?string, avatar_path:?string,
 *            transcript:string, group_id?:int, group_name:string, whatsapp_url:?string, modo:string} $welcome
 */

$wid = (int) $welcome['id'];
$nome = htmlspecialchars((string) $welcome['tutor_name']);
$foto = !empty($welcome['avatar_path']) ? '/utenti/' . (int) $welcome['tutor_id'] . '/immagine' : null;

// I contatti: l'email che il tutor ha scritto nel profilo e il link del
// gruppo WhatsApp dello studente. Ciascuno solo se c'e'. Le icone sono
// disegni generici (una busta, un fumetto), non il logo di WhatsApp, che e'
// un marchio. Il link WhatsApp si apre in una scheda nuova: porta fuori da
// Pistacchio, e chi torna ritrova il corso dove l'aveva lasciato.
$contatti = '';
if (!empty($welcome['contact_email'])) {
    $email = htmlspecialchars((string) $welcome['contact_email']);
    $contatti .= '<li><span class="tutor-benvenuto-icona tutor-benvenuto-icona-email" aria-hidden="true"></span>'
        . '<a href="mailto:' . $email . '">' . $email . '</a></li>';
}
if (!empty($welcome['whatsapp_url'])) {
    $contatti .= '<li><span class="tutor-benvenuto-icona tutor-benvenuto-icona-chat" aria-hidden="true"></span>'
        . '<a href="' . htmlspecialchars((string) $welcome['whatsapp_url']) . '" target="_blank" rel="noopener">'
        . 'Entra nel gruppo WhatsApp «' . htmlspecialchars((string) $welcome['group_name']) . '»'
        . '<span class="sr-only"> (si apre in una nuova scheda)</span></a></li>';
}

// «Tutor del tuo gruppo in questo corso»: «tuo gruppo» porta alla pagina del
// gruppo (12/10, Alessandro), cosi' dal corso la si raggiunge senza passare
// dal profilo. E' il gruppo da cui viene il benvenuto, quello del corso. Un
// collegamento in una frase: verde e sottolineato, per la regola generale.
$tuoGruppo = !empty($welcome['group_id'])
    ? '<a href="/gruppi/' . (int) $welcome['group_id'] . '">tuo gruppo</a>'
    : 'tuo gruppo';

$scheda = '<section class="tutor-benvenuto riquadro" aria-labelledby="tutor-benvenuto-titolo">'
    . '<div class="tutor-benvenuto-media">'
    . ($foto !== null ? '<img class="tutor-benvenuto-foto" src="' . $foto . '" alt="">' : '')
    . '<audio controls preload="none" src="/benvenuti/' . $wid . '/audio"'
    . ' aria-label="Benvenuto di ' . $nome . '"'
    . ' data-ascoltato="/benvenuti/' . $wid . '/ascoltato"'
    . ' data-token="' . htmlspecialchars(Csrf::token(), ENT_QUOTES) . '"></audio>'
    . '</div>'
    . '<div class="tutor-benvenuto-testo">'
    . '<h2 id="tutor-benvenuto-titolo">Il benvenuto di ' . $nome . '</h2>'
    . '<p class="riquadro-intro">Tutor del ' . $tuoGruppo . ' in questo corso.</p>'
    . ($contatti !== '' ? '<ul class="tutor-benvenuto-contatti" role="list">' . $contatti . '</ul>' : '')
    . '<details class="tutor-benvenuto-trascrizione"><summary>Leggi il testo</summary>'
    . '<p>' . nl2br(htmlspecialchars((string) $welcome['transcript']), false) . '</p>'
    . '</details>'
    . '</div>'
    . '</section>';
?>
<?php if ($welcome['modo'] === 'completo'): ?>
    <?= $scheda ?>
<?php else: ?>
    <details class="tutor-benvenuto-ridotto riga-ridotta">
        <summary class="riquadro">
            <?php if ($foto !== null): ?>
                <img class="tutor-benvenuto-miniatura" src="<?= $foto ?>" alt="">
            <?php endif; ?>
            <span class="riga-ridotta-nome">Il benvenuto di <?= $nome ?></span>
            <?php /* «Mostra» da chiuso, «Nascondi» da aperto (Elena, 07/10): le
                     scambia lo stile sullo stato del `details`, quindi anche
                     senza JavaScript. Quella nascosta e' `display: none`, e un
                     lettore di schermo legge solo l'altra. */ ?>
            <span class="tutor-benvenuto-riascolta"><span class="tutor-benvenuto-se-chiuso">Mostra</span><span class="tutor-benvenuto-se-aperto">Nascondi</span></span>
        </summary>
        <?= $scheda ?>
    </details>
<?php endif; ?>
<script src="<?= App\Core\Risorsa::url('/assets/js/benvenuto.js') ?>"></script>
