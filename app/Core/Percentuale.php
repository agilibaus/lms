<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Le percentuali di voti e progresso come si leggono, a schermo e nel PDF
 * «Il tuo percorso» (01/01/2027, Alessandro): intere e **per difetto**.
 *
 * Al piu' vicino, un questionario non superato con il 66,67% e la soglia al
 * 67% si leggeva «67%», e un corso quasi finito «100%». Per difetto, il voto
 * che si legge arriva alla soglia solo se il questionario e' superato, e il
 * 100% c'e' solo quando c'e' davvero tutto.
 *
 * Cambia solo quello che si legge: l'esito si decide sul valore del
 * database, con i suoi due decimali, e i file dei report li tengono.
 */
final class Percentuale
{
    /** «66%» da 66.67; «0%» da un valore vuoto. */
    public static function intera(float|int|string|null $valore): string
    {
        return (int) floor((float) $valore) . '%';
    }
}
