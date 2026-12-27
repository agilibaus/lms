<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Le due colonne del gruppo nei file scaricati dallo staff (27/12,
 * Alessandro): «Gruppo» e, accanto, «Codice identificativo». Nelle pagine
 * stanno insieme; in un foglio di calcolo divise si ordinano, si filtrano e
 * si contano per codice, cioe' per edizione.
 *
 * Chi e' in piu' gruppi li ha tutti nella stessa cella, divisi da «; », e i
 * codici nello stesso ordine; un gruppo senza codice ha «—» al suo posto,
 * come i tutor nell'elenco degli utenti (20/11). Se nessuno dei suoi gruppi
 * ha un codice la cella resta vuota.
 */
final class ColonneGruppo
{
    public const INTESTAZIONI = ['Gruppo', 'Codice identificativo'];

    /**
     * @param list<array{nome: string, codice: string}> $gruppi
     * @return array{0: string, 1: string} le due celle
     */
    public static function celle(array $gruppi): array
    {
        $codici = array_column($gruppi, 'codice');

        return [
            implode('; ', array_column($gruppi, 'nome')),
            implode('', $codici) === '' ? '' : implode('; ', array_map(static fn (string $c): string => $c === '' ? '—' : $c, $codici)),
        ];
    }

    /**
     * Le celle di un gruppo solo, o vuote senza gruppo.
     *
     * @return array{0: string, 1: string}
     */
    public static function uno(?string $nome, ?string $codice): array
    {
        return [(string) $nome, (string) $codice];
    }
}
