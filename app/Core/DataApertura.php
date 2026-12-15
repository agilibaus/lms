<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Le date d'inizio sbagliate per errore (15/12, Alessandro: una fine nel
 * 2206 lasciava una sessione «In corso» per 180 anni). Una sessione live,
 * l'apertura di un modulo e la data di un modulo per un gruppo non si
 * fissano oltre due anni da oggi: e' un errore di battitura, e si ferma.
 *
 * L'ordine delle aperture che non segue quello dei moduli, invece, puo'
 * essere voluto: solo un avviso, mai un blocco.
 */
final class DataApertura
{
    public const MAX_ANNI_AVANTI = 2;

    public const ERRORE_LONTANA = 'L’inizio è oltre due anni da oggi: controlla la data di inizio.';

    public const AVVISO_ORDINE = 'Le date di apertura non seguono l’ordine dei moduli: controlla, oppure salva così se è voluto.';

    /** Il limite, come lo vuole il campo del browser: «2028-12-15T16:30». */
    public static function entro(): string
    {
        return (new \DateTimeImmutable('+' . self::MAX_ANNI_AVANTI . ' years'))->format('Y-m-d\TH:i');
    }

    /** Se la data (dal database, «Y-m-d H:i:s») e' oltre il limite. */
    public static function troppoLontana(?string $data): bool
    {
        return $data !== null && $data !== ''
            && $data > (new \DateTimeImmutable('+' . self::MAX_ANNI_AVANTI . ' years'))->format('Y-m-d H:i:s');
    }

    /** Dal database («2026-11-15 09:00:00») al campo («2026-11-15T09:00»). */
    public static function campo(?string $data): string
    {
        return $data === null || $data === '' ? '' : str_replace(' ', 'T', substr($data, 0, 16));
    }

    /**
     * Per il campo di un modulo: l'apertura piu' tarda fra i moduli prima e
     * la piu' presto fra quelli dopo, nel formato del campo ('' se nessuna).
     * I moduli senza data non contano. `$questo` null: un modulo nuovo, che
     * va in fondo.
     *
     * @param list<array<string, mixed>> $modules nell'ordine del corso, con `available_from`
     * @return array{dopo: string, prima: string}
     */
    public static function vicine(array $modules, ?int $questo): array
    {
        $prima = [];
        $dopo = [];
        // Un modulo nuovo non «passa» mai: tutti gli altri gli stanno prima.
        $passato = false;

        foreach ($modules as $m) {
            if ($questo !== null && (int) $m['id'] === $questo) {
                $passato = true;
                continue;
            }

            if (empty($m['available_from'])) {
                continue;
            }

            if ($passato) {
                $dopo[] = (string) $m['available_from'];
            } else {
                $prima[] = (string) $m['available_from'];
            }
        }

        return [
            'dopo' => $prima === [] ? '' : self::campo(max($prima)),
            'prima' => $dopo === [] ? '' : self::campo(min($dopo)),
        ];
    }
}
