<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Quanti incontri ha in calendario un gruppo, rispetto a quelli previsti dal
 * corso (27/12, testi di Alessandro). Se il numero non torna, il corso non si
 * completa o chiede piu' presenze: il tutor lo deve sapere mentre li
 * programma, non quando uno studente chiede dov'e' l'attestato. I numeri
 * vengono da `IncontriPrevistiModel::delGruppo`.
 */
final class ContoIncontri
{
    /** «3 di 4 previsti», o «5, uno più dei 4 previsti». */
    public static function conto(int $inCalendario, int $previsti): string
    {
        $diPiu = $inCalendario - $previsti;

        if ($diPiu <= 0) {
            return $inCalendario . ' di ' . $previsti . ($previsti === 1 ? ' previsto' : ' previsti');
        }

        return $inCalendario . ', ' . ($diPiu === 1 ? 'uno' : $diPiu) . ' più '
            . ($previsti === 1 ? 'di quello previsto' : 'dei ' . $previsti . ' previsti');
    }

    /** «In calendario ce ne sono 2 di 4 previsti.» */
    public static function inCalendario(int $inCalendario, int $previsti): string
    {
        return 'In calendario ce ' . ($inCalendario === 1 ? 'n’è ' : 'ne sono ') . self::conto($inCalendario, $previsti) . '.';
    }

    /** Che cosa comporta, se il numero non torna; vuoto se torna. */
    public static function conseguenza(int $inCalendario, int $previsti): string
    {
        return match (true) {
            $inCalendario < $previsti => 'Finché non ci sono tutti, nessuno può completare il corso.',
            $inCalendario > $previsti => 'Contano tutti: per completare il corso serve la presenza a ognuno. Un incontro facoltativo si crea senza modulo.',
            default => '',
        };
    }
}
