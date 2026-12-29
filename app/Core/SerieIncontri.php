<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Un incontro insieme ai successivi della sua serie (29/12, Alessandro):
 * spostarli e eliminarli in una volta, con una sola email a testa.
 *
 * La serie nasce da «Ripeti l'incontro» (`live_sessions.serie`). Dopo la
 * creazione ogni incontro resta indipendente: «insieme ai successivi» e' una
 * scelta di chi modifica o elimina, spenta all'inizio.
 */
final class SerieIncontri
{
    /**
     * Gli orari nuovi di un incontro successivo: lo stesso spostamento del
     * primo, nella data e nell'ora. Un incontro gia' spostato da solo
     * conserva la sua differenza dagli altri.
     *
     * Si conta sull'ora dell'orologio, come se il fuso non ci fosse: con il
     * cambio dell'ora legale in mezzo, le 21:00 restano le 21:00.
     *
     * @param array{starts_at: string, ends_at: string} $prima del primo
     * @param array{starts_at: string, ends_at: string} $dopo del primo
     * @param array<string, mixed> $incontro
     * @return array{starts_at: string, ends_at: string}
     */
    public static function sposta(array $prima, array $dopo, array $incontro): array
    {
        $utc = new \DateTimeZone('UTC');
        $secondi = static fn (string $v): int => (new \DateTimeImmutable($v, $utc))->getTimestamp();
        $nuovo = static fn (string $campo): string => (new \DateTimeImmutable((string) $incontro[$campo], $utc))
            ->modify(sprintf('%+d seconds', $secondi($dopo[$campo]) - $secondi($prima[$campo])))
            ->format('Y-m-d H:i:s');

        return ['starts_at' => $nuovo('starts_at'), 'ends_at' => $nuovo('ends_at')];
    }

    /**
     * La casella, nelle due pagine: «Sposta anche i 3 incontri successivi».
     *
     * @param 'Sposta'|'Elimina' $verbo
     * @param non-empty-list<array<string, mixed>> $successivi
     */
    public static function casella(string $verbo, array $successivi): string
    {
        return $verbo . (count($successivi) === 1
            ? ' anche l’incontro successivo'
            : ' anche i ' . count($successivi) . ' incontri successivi');
    }

    /** @param non-empty-list<array<string, mixed>> $successivi in ordine di data */
    public static function confermaElimina(array $successivi): string
    {
        $ultimo = Quando::data((string) $successivi[count($successivi) - 1]['starts_at']);

        return 'Eliminare questa sessione e ' . (count($successivi) === 1
            ? 'quella successiva, del ' . $ultimo
            : 'le ' . count($successivi) . ' successive, fino al ' . $ultimo)
            . ', con le presenze registrate? Gli invitati riceveranno l’avviso di annullamento.';
    }
}
