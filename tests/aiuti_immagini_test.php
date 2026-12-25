<?php

declare(strict_types=1);

/**
 * Le frasi accanto ai caricamenti di immagini dicono i formati nello stesso
 * ordine, con PNG per primo, e la virgola prima di «fino a» (12/12,
 * Alessandro). Il gruppo ha la frase nuova: formati, peso e iniziali.
 *
 * Legge i file, senza server.
 *
 * Esecuzione:  php tests/aiuti_immagini_test.php
 */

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

$radice = dirname(__DIR__);
$righe = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($radice . '/app', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }

    foreach (file($file->getPathname()) ?: [] as $n => $riga) {
        $righe[] = [substr($file->getPathname(), strlen($radice) + 1) . ':' . ($n + 1), $riga];
    }
}

$cerca = static fn (string $schema): array => array_map(
    static fn (array $r): string => $r[0],
    array_values(array_filter($righe, static fn (array $r): bool => preg_match($schema, $r[1]) === 1))
);

echo PHP_EOL . 'Formati e peso' . PHP_EOL;
$jpgPrima = $cerca('/\bJPG, PNG\b/');
check('nessuna frase con «JPG, PNG»: PNG viene per primo', $jpgPrima === [], implode(', ', $jpgPrima));
$senzaVirgola = $cerca('/(PNG|JPG|GIF|WebP) fino a/');
check('la virgola prima di «fino a»', $senzaVirgola === [], implode(', ', $senzaVirgola));

echo PHP_EOL . 'Immagine del gruppo' . PHP_EOL;
$campi = (string) file_get_contents($radice . '/app/Views/admin/groups/_fields.php');
check('la frase nuova', str_contains(preg_replace('/\s+/', ' ', $campi),
    'PNG, JPG, GIF o WebP, fino a 4 MB. Viene ritagliata quadrata. Senza immagine, il gruppo mostra le sue iniziali.'));
check('il peso detto e' . "'" . ' quello vero (4 MB)', str_contains((string) file_get_contents($radice . '/app/Core/GroupLogo.php'),
    'MAX_BYTES = 4 * 1024 * 1024'));

echo PHP_EOL . "$ok OK, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
