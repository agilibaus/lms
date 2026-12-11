<?php

declare(strict_types=1);

/**
 * Il verso delle foto scattate con il telefono (11/12, Alessandro): una foto
 * salvata di lato, con il dato EXIF «Orientation», viene salvata dritta in
 * tutte le immagini che Pistacchio ridisegna.
 *
 * - App\Core\Orientamento legge il dato e gira l'immagine negli otto casi
 *   dello standard, al pixel;
 * - un PNG e un JPG senza il dato restano come sono;
 * - immagine del gruppo, copertina del corso, logo e sfondo della pagina di
 *   accesso, da una foto girata di un quarto di giro nei due versi, escono
 *   dritte. (La foto del profilo passa da is_uploaded_file(): la prova
 *   tests/orientamento_foto.js la carica dal profilo.)
 *
 * I file di prova stanno in una cartella temporanea e sotto storage/, in
 * cartelle con identificativi che nessun gruppo o corso ha; alla fine si
 * tolgono.
 *
 * Esecuzione:  php tests/orientamento_test.php
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';
require __DIR__ . '/aiuti/foto_telefono.php';

use App\Core\CourseCover;
use App\Core\GroupLogo;
use App\Core\Marchio;
use App\Core\Orientamento;
use App\Core\SfondoAccesso;
use App\Core\Upload;

$ok = 0;
$fail = 0;

function check(string $label, bool $condition, string $dettaglio = ''): void
{
    global $ok, $fail;
    $condition ? $ok++ : $fail++;
    echo ($condition ? '  OK   ' : '  FAIL ') . $label . PHP_EOL;

    if (!$condition && $dettaglio !== '') {
        echo '         · ' . $dettaglio . PHP_EOL;
    }
}

if (!extension_loaded('gd') || !function_exists('exif_read_data')) {
    echo 'Servono le estensioni gd ed exif di PHP.' . PHP_EOL;
    exit(1);
}

$cartella = sys_get_temp_dir() . '/pistacchio-orientamento-' . bin2hex(random_bytes(4));
mkdir($cartella);
$daTogliere = [];

/** Scrive la foto «da telefono» e ne restituisce il percorso. */
function salvaFoto(string $cartella, GdImage $vista, int $valore): string
{
    $file = $cartella . '/foto-' . $valore . '-' . bin2hex(random_bytes(3)) . '.jpg';
    file_put_contents($file, jpgConOrientamento(fotoDiLato($vista, $valore), $valore));

    return $file;
}

/** Una classe che manca sul codice di prima e' un FAIL, non un errore. */
function prova(callable $fai): mixed
{
    try {
        return $fai();
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

try {
    echo 'Gli otto casi dello standard, al pixel' . PHP_EOL;
    $vista = imagecreatetruecolor(3, 2);
    $colori = [];
    for ($y = 0; $y < 2; $y++) {
        for ($x = 0; $x < 3; $x++) {
            $colori[$y][$x] = imagecolorallocate($vista, 40 * $x + 20, 100 * $y + 20, 7 * ($x + 3 * $y));
            imagesetpixel($vista, $x, $y, $colori[$y][$x]);
        }
    }

    for ($valore = 1; $valore <= 8; $valore++) {
        $girata = prova(fn () => Orientamento::gira(fotoDiLato($vista, $valore), $valore));
        $uguale = $girata instanceof GdImage && imagesx($girata) === 3 && imagesy($girata) === 2;
        for ($y = 0; $uguale && $y < 2; $y++) {
            for ($x = 0; $x < 3; $x++) {
                $uguale = $uguale && imagecolorat($girata, $x, $y) === imagecolorat($vista, $x, $y);
            }
        }
        check("Orientation {$valore}: girata si vede come la foto dritta", $uguale, is_string($girata) ? $girata : '');
    }

    echo 'Il dato letto dal file' . PHP_EOL;
    $foto = rossoSopraBluSotto(60, 80);
    for ($valore = 1; $valore <= 8; $valore++) {
        $letto = prova(fn () => Orientamento::valore(salvaFoto($cartella, $foto, $valore)));
        check("un JPG con Orientation {$valore} dà {$valore}", $letto === $valore, var_export($letto, true));
    }

    $senza = $cartella . '/senza.jpg';
    imagejpeg($foto, $senza);
    check('un JPG senza il dato dà 1', prova(fn () => Orientamento::valore($senza)) === 1);
    $png = $cartella . '/foto.png';
    imagepng($foto, $png);
    check('un PNG dà 1', prova(fn () => Orientamento::valore($png)) === 1);
    check('con un quarto di giro larghezza e altezza si scambiano',
        prova(fn () => Orientamento::dimensioni(salvaFoto($cartella, $foto, 6), 80, 60)) === [60, 80]);

    // Le quattro immagini ridisegnate, con le misure che ciascuna accetta.
    $immagini = [
        'immagine del gruppo' => [rossoSopraBluSotto(800, 600), static fn (string $f): string => GroupLogo::render($f, 999999991)],
        'copertina del corso' => [rossoSopraBluSotto(1600, 1200), static fn (string $f): string => CourseCover::render($f, 999999991)],
        'logo' => [rossoSopraBluSotto(600, 600), static fn (string $f): string => Marchio::disegna($f, (int) filesize($f))],
        'sfondo della pagina di accesso' => [rossoSopraBluSotto(2000, 1200), static fn (string $f): string => SfondoAccesso::disegna($f, (int) filesize($f))],
    ];

    foreach ($immagini as $nome => [$vistaGrande, $disegna]) {
        echo ucfirst($nome) . PHP_EOL;
        foreach ([6 => 'girata a destra', 8 => 'girata a sinistra', 1 => 'già dritta'] as $valore => $come) {
            $risultato = prova(fn () => $disegna(salvaFoto($cartella, $vistaGrande, $valore)));
            $salvata = is_string($risultato) ? Upload::absolutePath($risultato) : '';
            $esiste = $salvata !== '' && is_file($salvata);
            if ($esiste) {
                $daTogliere[] = $salvata;
            }
            check("una foto {$come} si salva dritta", $esiste && dritta($salvata), $esiste ? '' : (string) $risultato);
        }
    }
} finally {
    foreach ($daTogliere as $file) {
        @unlink($file);
    }
    foreach (['group-logos/999999991', 'course-covers/999999991'] as $sotto) {
        $dir = Upload::absolutePath($sotto);
        foreach (glob($dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);
    }
    foreach (glob($cartella . '/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($cartella);
}

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
