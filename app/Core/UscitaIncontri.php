<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Mail\LiveSessionNotifier;
use App\Models\LiveSessionModel;
use App\Models\UserModel;

/**
 * Lo studente che esce dagli incontri ancora da venire (01/01/2027,
 * Alessandro): tolto dal gruppo, o dal corso se l'incontro e' di tutto il
 * corso. Nella pagina dell'incontro non entrava gia' piu', ma nessuno glielo
 * diceva, e aveva ancora l'email con l'invito.
 *
 * Chi e' atteso lo dice una regola sola (`LiveSessionModel::atteso()`): si
 * chiama `prima()` prima di toglierlo e `avvisa()` dopo, e contano gli
 * incontri in cui non e' piu' atteso. Chi e' anche in un altro gruppo, o resta
 * atteso per un'altra strada, non riceve niente.
 *
 * L'invito si toglie: se lo studente rientra ne riceve uno nuovo, con
 * l'orario di quel momento (`Avvisi::inviti`). Con l'invito va via il suo
 * «Ci sarò», che altrimenti resta nella pagina del gruppo.
 */
final class UscitaIncontri
{
    /**
     * Gli incontri non conclusi a cui lo studente e' invitato adesso.
     *
     * @return list<array<string, mixed>>
     */
    public static function prima(int $userId): array
    {
        return LiveSessionModel::inviti($userId);
    }

    /**
     * Toglie gli inviti persi e mette in coda l'email, una sola anche con
     * piu' incontri. Restituisce la frase per il messaggio, con uno spazio
     * davanti; vuota se non ne ha perso nessuno, o se l'account non e' attivo.
     *
     * @param list<array<string, mixed>> $prima
     */
    public static function avvisa(int $userId, array $prima): string
    {
        $ancora = array_column(LiveSessionModel::inviti($userId), 'id');
        $persi = array_values(array_filter(
            $prima,
            static fn (array $s): bool => !in_array($s['id'], $ancora, true)
        ));

        if ($persi === []) {
            return '';
        }

        foreach ($persi as $s) {
            LiveSessionModel::togliInvito((int) $s['id'], $userId);
        }

        $studente = UserModel::find($userId);

        if ($studente === null || (int) $studente['is_active'] !== 1) {
            return '';
        }

        return ' ' . LiveSessionNotifier::summary(LiveSessionNotifier::uscita($persi, $studente), 'Avvisi');
    }
}
