<?php

declare(strict_types=1);

/**
 * Una foto come la salva un telefono, per i test dell'orientamento: i pixel
 * di lato (o capovolti, o rispecchiati) e nel file il dato EXIF
 * «Orientation» che dice come girarli per vederla dritta.
 *
 * I pixel si spostano uno per uno secondo la tabella dello standard EXIF
 * (dove stanno la prima riga e la prima colonna salvate), senza usare
 * App\Core\Orientamento: cosi' il test non controlla la classe con se stessa.
 */

/**
 * I pixel salvati per un'immagine che, girata secondo $valore, si vede come
 * $vista.
 */
function fotoDiLato(GdImage $vista, int $valore): GdImage
{
    $w = imagesx($vista);
    $h = imagesy($vista);
    $quarto = $valore >= 5;
    $salvata = imagecreatetruecolor($quarto ? $h : $w, $quarto ? $w : $h);

    for ($sy = 0; $sy < imagesy($salvata); $sy++) {
        for ($sx = 0; $sx < imagesx($salvata); $sx++) {
            // Il pixel (sx, sy) salvato e' il pixel (x, y) di come si vede.
            [$x, $y] = match ($valore) {
                2 => [$w - 1 - $sx, $sy],
                3 => [$w - 1 - $sx, $h - 1 - $sy],
                4 => [$sx, $h - 1 - $sy],
                5 => [$sy, $sx],
                6 => [$w - 1 - $sy, $sx],
                7 => [$w - 1 - $sy, $h - 1 - $sx],
                8 => [$sy, $h - 1 - $sx],
                default => [$sx, $sy],
            };
            imagesetpixel($salvata, $sx, $sy, imagecolorat($vista, $x, $y));
        }
    }

    return $salvata;
}

/** Un JPG con il dato Orientation, come lo scrive un telefono. */
function jpgConOrientamento(GdImage $salvata, int $valore): string
{
    ob_start();
    imagejpeg($salvata, null, 95);
    $jpg = (string) ob_get_clean();

    // Il segmento APP1 «Exif»: intestazione TIFF (Intel), un IFD con una
    // voce sola, Orientation (0x0112), di tipo SHORT.
    $tiff = 'II' . pack('v', 42) . pack('V', 8)
        . pack('v', 1)
        . pack('v', 0x0112) . pack('v', 3) . pack('V', 1) . pack('v', $valore) . pack('v', 0)
        . pack('V', 0);
    $app1 = "Exif\0\0" . $tiff;

    return substr($jpg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpg, 2);
}

/** Un'immagine da vedere dritta: meta' alta rossa, meta' bassa blu. */
function rossoSopraBluSotto(int $larghezza, int $altezza): GdImage
{
    $immagine = imagecreatetruecolor($larghezza, $altezza);
    imagefilledrectangle($immagine, 0, 0, $larghezza - 1, intdiv($altezza, 2) - 1, imagecolorallocate($immagine, 220, 30, 30));
    imagefilledrectangle($immagine, 0, intdiv($altezza, 2), $larghezza - 1, $altezza - 1, imagecolorallocate($immagine, 30, 30, 220));

    return $immagine;
}

/** Vero se nell'immagine salvata il rosso sta sopra e il blu sotto. */
function dritta(string $file): bool
{
    $immagine = @imagecreatefromstring((string) file_get_contents($file));

    if ($immagine === false) {
        return false;
    }

    $w = imagesx($immagine);
    $h = imagesy($immagine);
    $sopra = imagecolorsforindex($immagine, imagecolorat($immagine, intdiv($w, 2), intdiv($h, 4)));
    $sotto = imagecolorsforindex($immagine, imagecolorat($immagine, intdiv($w, 2), intdiv($h * 3, 4)));

    return $sopra['red'] > 150 && $sopra['blue'] < 100 && $sotto['blue'] > 150 && $sotto['red'] < 100;
}
