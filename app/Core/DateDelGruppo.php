<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\GroupModuleDateModel;

/**
 * Le date dei moduli di un gruppo che smettono di valere (01/01/2027,
 * Alessandro): uno studente tolto dal gruppo, un corso tolto dal gruppo, il
 * gruppo eliminato. Da quel momento vale la data del corso, o di un altro
 * gruppo dello studente, e un modulo chiuso puo' aprirsi subito, o il
 * contrario. Il comportamento e' quello giusto; qui la frase che lo dice.
 *
 * Si chiama `prima()` prima di toccare il gruppo, e `frase()` dopo. Contano
 * gli studenti iscritti che non hanno finito il corso, e solo la data: se un
 * modulo resta chiuso per un questionario obbligatorio, qui non si guarda.
 */
final class DateDelGruppo
{
    /**
     * Le aperture dei moduli che oggi hanno la data del gruppo.
     *
     * @return array<string, array{utente: int, modulo: int, data: ?string, aperto: bool}>
     */
    public static function prima(int $groupId, ?int $userId = null, ?int $courseId = null): array
    {
        return GroupModuleDateModel::aperture($groupId, $userId, $courseId);
    }

    /**
     * La frase da aggiungere al messaggio, con uno spazio davanti; vuota se
     * per nessuno cambia qualcosa.
     *
     * @param array<string, array{utente: int, modulo: int, data: ?string, aperto: bool}> $prima
     */
    public static function frase(array $prima, bool $unoSolo = false): string
    {
        $aperti = [];
        $chiusi = [];
        $spostati = [];

        foreach (GroupModuleDateModel::apertureDi($prima) as $chiave => $ora) {
            $era = $prima[$chiave];

            if ($ora['aperto'] && !$era['aperto']) {
                $aperti[$era['modulo']] = true;
            } elseif (!$ora['aperto'] && $era['aperto']) {
                $chiusi[$era['modulo']] = true;
            } elseif (!$ora['aperto'] && $ora['data'] !== $era['data']) {
                $spostati[$era['modulo']] = true;
            }
        }

        $voci = array_values(array_filter([
            self::voce(count($aperti), '1 modulo che era chiuso ora è aperto', ' moduli che erano chiusi ora sono aperti'),
            self::voce(count($chiusi), '1 modulo che era aperto ora è chiuso', ' moduli che erano aperti ora sono chiusi'),
            self::voce(count($spostati), '1 modulo si apre in un’altra data', ' moduli si aprono in un’altra data'),
        ]));

        if ($voci === []) {
            return '';
        }

        return ' Le date di questo gruppo non valgono più per ' . ($unoSolo ? 'lo studente' : 'i suoi studenti') . ': '
            . implode(', ', $voci) . '.';
    }

    private static function voce(int $quanti, string $uno, string $tanti): string
    {
        return match ($quanti) {
            0 => '',
            1 => $uno,
            default => $quanti . $tanti,
        };
    }
}
