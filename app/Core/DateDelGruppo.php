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
 * «Aperto» e «chiuso» sono quelli che vede lo studente, con la data e con i
 * questionari obbligatori: la regola e' `CourseAccess::locksDi`, la stessa
 * della sua pagina. Per questo contano tutti i moduli del corso, anche senza
 * una data del gruppo: possono dipendere da uno che ce l'ha.
 *
 * Si chiama `prima()` prima di toccare il gruppo, e `frase()` dopo. Contano
 * gli studenti iscritti che non hanno finito il corso.
 */
final class DateDelGruppo
{
    /**
     * I moduli chiusi di adesso, per ogni studente e corso con le date del
     * gruppo.
     *
     * @return list<array{utente: int, corso: int, chiusi: array<int, array{motivo: string, available_from: ?string}>}>
     */
    public static function prima(int $groupId, ?int $userId = null, ?int $courseId = null): array
    {
        return array_map(
            static fn (array $r): array => $r + ['chiusi' => CourseAccess::locksDi($r['utente'], $r['corso'])],
            GroupModuleDateModel::seguono($groupId, $userId, $courseId)
        );
    }

    /**
     * La frase da aggiungere al messaggio, con uno spazio davanti; vuota se
     * per nessuno cambia qualcosa.
     *
     * @param list<array{utente: int, corso: int, chiusi: array<int, array{motivo: string, available_from: ?string}>}> $prima
     */
    public static function frase(array $prima, bool $unoSolo = false): string
    {
        $aperti = [];
        $chiusi = [];
        $spostati = [];

        foreach ($prima as $r) {
            $ora = CourseAccess::locksDi($r['utente'], $r['corso']);
            $aperti += array_diff_key($r['chiusi'], $ora);
            $chiusi += array_diff_key($ora, $r['chiusi']);

            // Chiuso per data prima e dopo, ma si apre in un altro giorno.
            foreach (array_intersect_key($ora, $r['chiusi']) as $modulo => $blocco) {
                if ($blocco['motivo'] === CourseAccess::MOTIVO_DATA && $r['chiusi'][$modulo]['motivo'] === CourseAccess::MOTIVO_DATA
                    && $blocco['available_from'] !== $r['chiusi'][$modulo]['available_from']) {
                    $spostati[$modulo] = true;
                }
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
