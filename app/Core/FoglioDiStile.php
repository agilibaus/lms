<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Il foglio di stile servito ai browser (01/12, Alessandro): una copia di
 * `style.css` senza commenti e senza spazi superflui, `style.min.css`,
 * generata da `bin/foglio-compatto`. Il sorgente resta quello da leggere e
 * da modificare.
 *
 * Le pagine chiedono `href()`: la copia compatta se c'e' ed e' aggiornata
 * (non piu' vecchia del sorgente), altrimenti il sorgente. Cosi' una modifica
 * a `style.css` senza rigenerare la copia non resta mai invisibile.
 *
 * La compressione e' prudente: toglie i commenti, riduce gli spazi a uno e
 * li toglie solo attorno a `{`, `}`, `;` e `,`, dove non significano niente.
 * Non tocca i due punti (in un selettore lo spazio prima di `:hover` conta)
 * ne' i segni dei calcoli (`calc(a + b)` vuole gli spazi), e lascia
 * intatte le stringhe fra virgolette.
 */
final class FoglioDiStile
{
    private const SORGENTE = '/assets/css/style.css';
    private const COMPATTO = '/assets/css/style.min.css';

    public static function href(): string
    {
        $pubblica = dirname(__DIR__, 2) . '/public';
        $sorgente = $pubblica . self::SORGENTE;
        $compatto = $pubblica . self::COMPATTO;
        // Con la data nell'indirizzo (08/12): vedi Risorsa.
        if (is_file($compatto) && (!is_file($sorgente) || filemtime($compatto) >= filemtime($sorgente))) {
            return Risorsa::url(self::COMPATTO);
        }

        return Risorsa::url(self::SORGENTE);
    }

    public static function comprimi(string $css): string
    {
        $fuori = '';
        $n = strlen($css);
        for ($i = 0; $i < $n; $i++) {
            $c = $css[$i];
            // Le stringhe passano intatte.
            if ($c === '"' || $c === "'") {
                $j = $i + 1;
                while ($j < $n && $css[$j] !== $c) {
                    $j += $css[$j] === '\\' ? 2 : 1;
                }
                $fuori .= substr($css, $i, $j - $i + 1);
                $i = $j;
                continue;
            }
            // I commenti spariscono; al loro posto uno spazio, se serve a
            // separare due parole.
            if ($c === '/' && ($css[$i + 1] ?? '') === '*') {
                $fine = strpos($css, '*/', $i + 2);
                $i = $fine === false ? $n : $fine + 1;
                $fuori .= ' ';
                continue;
            }
            $fuori .= $c;
        }

        // Spazi e a capo: uno solo, e nessuno attorno a { } ; , (fuori dalle
        // stringhe, che qui non contengono questi casi dopo i commenti).
        $parti = preg_split('/("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')/', $fuori, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$fuori];
        foreach ($parti as $k => $p) {
            if ($k % 2 === 1) {
                continue;
            }
            $p = (string) preg_replace('/\s+/', ' ', $p);
            $p = (string) preg_replace('/\s*([{};,])\s*/', '$1', $p);
            $p = str_replace(';}', '}', $p);
            $parti[$k] = $p;
        }

        return trim(implode('', $parti)) . "\n";
    }
}
