<?php

declare(strict_types=1);

namespace App\Core;

/**
 * L'indirizzo di un file di `public/assets` con la data di modifica
 * (08/12, Alessandro): `/assets/js/annulla.js?v=1765180800`.
 *
 * PERCHE'. Il server non dice al browser per quanto tenere foglio e script,
 * e il browser per un po' riusa la copia che ha: dopo un aggiornamento la
 * pagina nuova arrivava con il file vecchio, finche' non si faceva
 * Ctrl+F5. Il server ignora cio' che segue il `?`; per il browser invece e'
 * un altro indirizzo, quindi quando il file cambia lo scarica di nuovo.
 *
 * La data, e non il numero di versione: cambia solo il file che e'
 * cambiato, e gli altri restano nella memoria del browser.
 *
 * Le viste non scrivono `src="/assets/…"` a mano (tests/risorse_test.php).
 */
final class Risorsa
{
    public static function url(string $percorso): string
    {
        $file = dirname(__DIR__, 2) . '/public' . $percorso;

        return is_file($file) ? $percorso . '?v=' . filemtime($file) : $percorso;
    }
}
