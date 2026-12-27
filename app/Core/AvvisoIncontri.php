<?php

declare(strict_types=1);

namespace App\Core;

/**
 * L'avviso nella pagina del corso per chi ha finito le lezioni e a cui manca
 * un incontro dal vivo (27/12, testi di Alessandro). Senza, si leggerebbe
 * una percentuale sotto il 100% con tutte le lezioni fatte, e nessun
 * attestato, senza sapere perche'.
 *
 * Azzurro per gli incontri ancora da fare, giallo per quelli in cui risulta
 * assente; se ci sono tutti e due, prima il giallo.
 */
final class AvvisoIncontri
{
    /**
     * @param array{persi: list<array<string, mixed>>, futuri: list<array<string, mixed>>, senza_data: int} $mancanti
     *        da `IncontriPrevistiModel::mancanti`
     * @param bool $restoFatto anche i questionari che servono: solo allora si promette l'attestato
     * @return list<array{tipo: string, testo: string}> tipo: «info» o «warning»
     */
    public static function avvisi(array $mancanti, bool $restoFatto): array
    {
        $avvisi = [];
        $persi = $mancanti['persi'];

        if ($persi !== []) {
            $avvisi[] = ['tipo' => 'warning', 'testo' => 'Hai completato tutte le lezioni, ma non risulti presente a '
                . (count($persi) === 1 ? 'un incontro dal vivo: ' : count($persi) . ' incontri dal vivo: ')
                . implode('; ', array_map(static fn (array $i): string => '«' . $i['title'] . '», ' . Quando::data((string) $i['starts_at']), $persi))
                . '. Per completare il corso serve la presenza a tutti: parlane con il tuo tutor.'];
        }

        $futuri = $mancanti['futuri'];
        $senzaData = $mancanti['senza_data'];
        $quanti = count($futuri) + $senzaData;

        if ($quanti === 0) {
            return $avvisi;
        }

        $testo = ($persi === [] ? 'Hai completato tutte le lezioni. Per completare il corso ti ' : 'Ti ')
            . ($quanti === 1 ? 'aspetta ancora un incontro dal vivo' : 'aspettano ancora ' . $quanti . ' incontri dal vivo');

        if ($futuri !== []) {
            $testo .= ': ' . implode('; ', array_map(self::quando(...), $futuri));
        }

        $testo .= '.';

        if ($senzaData > 0) {
            $testo .= match (true) {
                $futuri === [] => ' La data non è ancora in calendario.',
                $senzaData === 1 => ' Uno non è ancora in calendario.',
                default => ' ' . $senzaData . ' non sono ancora in calendario.',
            };
        }

        if ($persi === [] && $restoFatto) {
            $testo .= ' L’attestato arriva alla fine dell’' . ($quanti === 1 ? 'incontro.' : 'ultimo.');
        }

        $avvisi[] = ['tipo' => 'info', 'testo' => $testo];

        return $avvisi;
    }

    /** @param array<string, mixed> $incontro */
    private static function quando(array $incontro): string
    {
        $da = new \DateTimeImmutable((string) $incontro['starts_at']);
        $a = new \DateTimeImmutable((string) $incontro['ends_at']);

        // U+2060: l'orario non si spezza a fine riga, dopo il trattino.
        return '«' . $incontro['title'] . '», ' . $da->format('d/m/Y, H:i') . "–\u{2060}" . $a->format('H:i');
    }
}
