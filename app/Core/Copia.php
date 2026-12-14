<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Il comando «Copia» accanto a un valore da incollare altrove (14/12,
 * Alessandro): gli indirizzi per Stripe in Impostazioni › Pagamenti,
 * l'indirizzo del calendario personale nell'Agenda.
 *
 * Un comando come gli altri (icona e parola, senza riquadro). Toccato, per
 * due secondi dice «Copiato» con la spunta, e il lettore di schermo sente
 * «Copiato». Le due scritte stanno una sull'altra e la piu' larga decide la
 * larghezza: il campo accanto non cambia misura (style.css, «Copia»).
 *
 * Nasce `hidden` e lo accende public/assets/js/copia.js: senza JavaScript
 * non farebbe niente, e il valore resta selezionabile a mano come prima.
 * Il nome per il lettore di schermo dice che cosa copia, e comincia con la
 * parola che si vede.
 */
final class Copia
{
    /**
     * @param string $bersaglio l'id del campo (value) o dell'elemento (testo)
     * @param string $cosa      che cosa si copia, per il nome: «l'indirizzo degli avvisi»
     */
    public static function comando(string $bersaglio, string $cosa): string
    {
        return '<button type="button" class="link-btn comando-con-icona copia-comando" data-copia="'
            . htmlspecialchars($bersaglio, ENT_QUOTES) . '" aria-label="' . htmlspecialchars('Copia ' . $cosa, ENT_QUOTES) . '" hidden>'
            . '<span class="copia-scritta">' . Icona::svg('copy') . 'Copia</span>'
            . '<span class="copia-scritta copia-fatto">' . Icona::svg('check-lg') . 'Copiato</span>'
            . '</button>';
    }

    /** Lo script, da mettere una volta nella pagina. */
    public static function script(): string
    {
        return '<script src="' . Risorsa::url('/assets/js/copia.js') . '" defer></script>';
    }
}
