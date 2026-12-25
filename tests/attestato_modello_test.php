<?php

declare(strict_types=1);

/**
 * L'attestato con ente, piede e firma (12/12, Alessandro), da Impostazioni ›
 * Attestati (App\Core\Attestato).
 *
 * - la firma: PNG, JPG e GIF, ridisegnata in PNG al massimo 900 × 300,
 *   mai ingrandita, con la trasparenza tenuta; WebP e oltre 1 MB rifiutati;
 * - l'intestazione: l'ente, o senza ente il nome di Aspetto;
 * - il piede: indirizzo, P. IVA e C.F. su una riga, solo quelli scritti;
 *   tutti vuoti, niente piede;
 * - la firma in basso a destra con ruolo e nome; senza niente, niente
 *   riquadro della firma;
 * - i testi passano da htmlspecialchars;
 * - il PDF resta di una pagina sola, anche con tutti i campi pieni fino al
 *   massimo.
 *
 * Rimette com'erano le impostazioni e cancella le immagini di prova.
 *
 * Esecuzione:  php tests/attestato_modello_test.php
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';

use App\Core\Attestato;
use App\Core\CertificateService;
use App\Core\Marchio;
use App\Core\Settings;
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

/** Il modello dell'attestato, reso come fa CertificateService. */
function modello(): string
{
    $metodo = new ReflectionMethod(CertificateService::class, 'renderTemplate');

    return (string) $metodo->invoke(null, [
        'code' => 'PROVA-1234',
        'fullName' => 'Giulia Bianchi',
        'courseTitle' => 'Corso di prova',
        'issuedAt' => new DateTimeImmutable('2026-12-12'),
        'verifyUrl' => 'https://esempio.it/verify/PROVA-1234',
    ]);
}

function pagine(string $html): int
{
    $dompdf = new Dompdf\Dompdf(['isRemoteEnabled' => false]);
    $dompdf->setPaper('A4', 'landscape');
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->render();

    return $dompdf->getCanvas()->get_page_count();
}

function imposta(array $valori): void
{
    foreach (Attestato::TESTI as $chiave => $massimo) {
        Settings::set($chiave, $valori[$chiave] ?? '', null);
    }
}

/** Un file immagine temporaneo, disegnato da $disegna. */
function immagine(string $tipo, int $l, int $a, bool $trasparente = false): string
{
    $img = imagecreatetruecolor($l, $a);

    if ($trasparente) {
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    } else {
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
    }

    imageline($img, 5, (int) ($a / 2), $l - 5, (int) ($a / 2), imagecolorallocate($img, 20, 30, 90));
    $file = tempnam(sys_get_temp_dir(), 'firma');

    if ($tipo === 'gif') {
        if ($trasparente) {
            $p = imagecreate($l, $a);
            $sfondo = imagecolorallocate($p, 255, 0, 255);
            imagecolortransparent($p, $sfondo);
            imageline($p, 5, (int) ($a / 2), $l - 5, (int) ($a / 2), imagecolorallocate($p, 20, 30, 90));
            imagegif($p, $file);
        } else {
            imagegif($img, $file);
        }
    } elseif ($tipo === 'jpg') {
        imagejpeg($img, $file, 90);
    } elseif ($tipo === 'webp') {
        imagewebp($img, $file);
    } else {
        imagepng($img, $file);
    }

    return $file;
}

$prima = [];

foreach (array_merge(Attestato::KEYS, [Marchio::KEY_NOME]) as $chiave) {
    $prima[$chiave] = (string) (Settings::stored($chiave) ?? '');
}

$creati = [];

try {
    echo PHP_EOL . 'Le chiavi si possono salvare' . PHP_EOL;
    check('tutte e sette', count(array_filter(Attestato::KEYS, [Settings::class, 'isWritable'])) === 7);

    echo PHP_EOL . 'Immagine della firma' . PHP_EOL;
    $f = immagine('png', 1200, 400, true);
    $creati[] = $r = Attestato::disegnaFirma($f, filesize($f));
    $png = imagecreatefrompng(Upload::absolutePath($r));
    check('PNG 1200 × 400: rimpicciolita a 900 × 300', imagesx($png) === 900 && imagesy($png) === 300,
        imagesx($png) . ' × ' . imagesy($png));
    check('PNG: la trasparenza resta', (imagecolorat($png, 0, 0) >> 24 & 0x7F) === 127);
    unlink($f);

    $f = immagine('jpg', 400, 100);
    $creati[] = $r = Attestato::disegnaFirma($f, filesize($f));
    $png = imagecreatefrompng(Upload::absolutePath($r));
    check('JPG 400 × 100: non ingrandita, salvata in PNG', imagesx($png) === 400 && imagesy($png) === 100
        && str_ends_with($r, '.png'));
    unlink($f);

    $f = immagine('gif', 300, 900, true);
    $creati[] = $r = Attestato::disegnaFirma($f, filesize($f));
    $png = imagecreatefrompng(Upload::absolutePath($r));
    check('GIF 300 × 900: 100 × 300, alta al massimo 300', imagesx($png) === 100 && imagesy($png) === 300,
        imagesx($png) . ' × ' . imagesy($png));
    check('GIF: lo sfondo trasparente resta trasparente', (imagecolorat($png, 0, 0) >> 24 & 0x7F) === 127);
    unlink($f);

    foreach ([['webp', 'WebP rifiutata', null], ['png', 'oltre 1 MB rifiutata', Attestato::MAX_BYTES + 1]] as [$tipo, $etichetta, $byte]) {
        $f = immagine($tipo, 200, 80);
        $messaggio = '';

        try {
            $creati[] = Attestato::disegnaFirma($f, $byte ?? filesize($f));
        } catch (RuntimeException $e) {
            $messaggio = $e->getMessage();
        }

        check($etichetta, $messaggio !== '', 'nessun errore');
        unlink($f);
    }

    echo PHP_EOL . 'Tutto impostato' . PHP_EOL;
    Settings::set(Marchio::KEY_NOME, 'Nome di Aspetto', null);
    imposta([
        Attestato::KEY_ENTE => 'Ente di prova APS',
        Attestato::KEY_INDIRIZZO => 'Via Roma 12, 40121 Bologna (BO)',
        Attestato::KEY_PIVA => '01234567890',
        Attestato::KEY_CF => '91234567890',
        Attestato::KEY_RUOLO => 'La Presidente',
        Attestato::KEY_FIRMATARIO => 'Maria Rossi',
    ]);
    Attestato::assegnaFirma($creati[0]);
    $html = modello();
    check('intestazione: l’ente', str_contains($html, '<div class="brand">Ente di prova APS</div>'));
    check('il nome di Aspetto non c’è', !str_contains($html, 'Nome di Aspetto'));
    check('piede su una riga', str_contains($html,
        '<div class="piede">Via Roma 12, 40121 Bologna (BO) · P. IVA 01234567890 · C.F. 91234567890</div>'));
    check('la firma come immagine', (bool) preg_match('#<td class="firma">\s*<img src="data:image/png;base64,#', $html));
    check('ruolo e nome sotto la firma', str_contains($html, 'La Presidente')
        && str_contains($html, '<span class="firma-nome">Maria Rossi</span>'));
    check('PDF di una pagina', pagine($html) === 1);

    echo PHP_EOL . 'Campi pieni fino al massimo' . PHP_EOL;
    $lunghi = [];

    foreach (Attestato::TESTI as $chiave => $massimo) {
        $lunghi[$chiave] = str_repeat('Mm ', (int) ($massimo / 3));
    }

    imposta($lunghi);
    check('PDF ancora di una pagina', pagine(modello()) === 1);

    echo PHP_EOL . 'Campi vuoti' . PHP_EOL;
    imposta([Attestato::KEY_PIVA => '01234567890']);
    $html = modello();
    check('senza ente: il nome di Aspetto', str_contains($html, '<div class="brand">Nome di Aspetto</div>'));
    check('solo la P. IVA nel piede', str_contains($html, '<div class="piede">P. IVA 01234567890</div>'));
    check('firma senza ruolo né nome: solo l’immagine', str_contains($html, '<td class="firma">')
        && !str_contains($html, '<span class="firma-nome">'));

    Attestato::rimuoviFirma();
    imposta([]);
    $html = modello();
    check('tutto vuoto: niente piede', !str_contains($html, 'class="piede"'));
    check('tutto vuoto: niente riquadro della firma', !str_contains($html, 'class="firma"'));
    check('la firma rimossa non c’è più', !Attestato::haFirma());
    check('PDF di una pagina', pagine($html) === 1);

    echo PHP_EOL . 'Testi al sicuro' . PHP_EOL;
    imposta([Attestato::KEY_ENTE => 'A & B <i>', Attestato::KEY_RUOLO => '"Il" <b>']);
    $html = modello();
    check('ente', str_contains($html, '<div class="brand">A &amp; B &lt;i&gt;</div>'));
    check('ruolo', str_contains($html, '&quot;Il&quot; &lt;b&gt;'));
} finally {
    foreach ($prima as $chiave => $valore) {
        Settings::set($chiave, $valore, null);
    }

    foreach ($creati as $relativo) {
        if ($relativo !== $prima[Attestato::KEY_FIRMA]) {
            Marchio::cancella($relativo);
        }
    }
}

echo PHP_EOL . "$ok OK, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
