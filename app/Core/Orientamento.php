<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Il verso delle foto scattate con il telefono (11/12, Alessandro).
 *
 * Molti telefoni salvano la foto di lato e scrivono nel file il dato EXIF
 * «Orientation», che dice come girarla: telefono, computer e browser la
 * mostrano dritta, la libreria grafica di PHP no, e ridisegnandola il dato
 * si perde. Le immagini che Pistacchio ridisegna (foto del profilo, immagine
 * del gruppo, copertina del corso, logo e favicon, sfondo della pagina di
 * accesso) passano da qui subito dopo l'apertura, e vengono salvate dritte.
 *
 * Senza l'estensione exif di PHP, o con un file senza quel dato (PNG, WebP,
 * GIF e molti JPG), l'immagine resta com'e'.
 */
final class Orientamento
{
    /** Il dato Orientation del file, da 1 (dritta) a 8; 1 se manca. */
    public static function valore(string $percorso): int
    {
        if (!function_exists('exif_read_data') || @exif_imagetype($percorso) !== IMAGETYPE_JPEG) {
            return 1;
        }

        $dati = @exif_read_data($percorso);
        $valore = is_array($dati) ? (int) ($dati['Orientation'] ?? 1) : 1;

        return $valore >= 1 && $valore <= 8 ? $valore : 1;
    }

    /**
     * Larghezza e altezza come la foto si vede, cioe' dopo averla girata:
     * con un quarto di giro (valori da 5 a 8) i due lati si scambiano.
     *
     * @return array{0: int, 1: int}
     */
    public static function dimensioni(string $percorso, int $larghezza, int $altezza): array
    {
        return self::valore($percorso) >= 5 ? [$altezza, $larghezza] : [$larghezza, $altezza];
    }

    /** L'immagine aperta da $percorso, girata come dice il suo dato Orientation. */
    public static function raddrizza(\GdImage $immagine, string $percorso): \GdImage
    {
        return self::gira($immagine, self::valore($percorso));
    }

    /**
     * Gira e rispecchia l'immagine secondo il valore di Orientation. Con un
     * valore diverso da 1 restituisce un'immagine nuova e libera quella data.
     */
    public static function gira(\GdImage $immagine, int $valore): \GdImage
    {
        // imagerotate() gira in senso antiorario: 270 e' un quarto di giro
        // in senso orario.
        [$angolo, $specchio] = match ($valore) {
            2 => [0, IMG_FLIP_HORIZONTAL],
            3 => [180, null],
            4 => [0, IMG_FLIP_VERTICAL],
            5 => [270, IMG_FLIP_HORIZONTAL],
            6 => [270, null],
            7 => [90, IMG_FLIP_HORIZONTAL],
            8 => [90, null],
            default => [0, null],
        };

        if ($angolo !== 0) {
            $girata = imagerotate($immagine, $angolo, 0);

            if ($girata === false) {
                return $immagine;
            }

            imagedestroy($immagine);
            $immagine = $girata;
        }

        if ($specchio !== null) {
            imageflip($immagine, $specchio);
        }

        return $immagine;
    }
}
