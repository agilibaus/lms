<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\GroupModel;
use App\Models\QuestionModel;
use App\Models\TutorWelcomeModel;
use App\Models\UserModel;

/**
 * Che cosa succede eliminando un tutor (01/01/2027, testi di Alessandro): la
 * conferma parlava di iscrizioni, progressi e attestati, che un tutor di
 * solito non ha, e non dei gruppi che restano senza tutor.
 */
final class UscitaTutor
{
    /**
     * Le righe sotto il suo nome nella conferma, solo quelle che servono.
     *
     * @param list<int> $eliminati tutti quelli della stessa conferma: un
     *                             assistente di due tutor eliminati insieme
     *                             resta senza nessuno
     * @return list<string>
     */
    public static function righe(int $tutorId, array $eliminati): array
    {
        $righe = [];
        $gruppi = GroupModel::nomiComeTutor($tutorId);
        $domande = QuestionModel::pendingCount($tutorId, false);
        $assistenti = UserModel::assistentiSoloDi($tutorId, $eliminati);
        $benvenuti = count(TutorWelcomeModel::audioDelTutor($tutorId));

        if ($gruppi !== []) {
            $righe[] = (count($gruppi) === 1 ? '1 gruppo resta' : count($gruppi) . ' gruppi restano')
                . ' senza tutor: ' . implode(', ', $gruppi) . '.';
        }

        if ($domande > 0) {
            $righe[] = ($domande === 1 ? '1 domanda senza risposta passa' : $domande . ' domande senza risposta passano')
                . ' all’Amministratore.';
        }

        if ($assistenti !== []) {
            $righe[] = implode(', ', $assistenti) . (count($assistenti) === 1
                ? ', assistente, non affianca più nessun tutor.'
                : ', assistenti, non affiancano più nessun tutor.');
        }

        if ($benvenuti > 0) {
            $righe[] = $benvenuti === 1
                ? 'Viene eliminato il suo benvenuto in 1 corso.'
                : 'Vengono eliminati i suoi benvenuti in ' . $benvenuti . ' corsi.';
        }

        return $righe;
    }

    /** Dopo averlo eliminato, con uno spazio davanti; vuota se non aveva gruppi. */
    public static function dopo(int $gruppi): string
    {
        return match (true) {
            $gruppi === 0 => '',
            $gruppi === 1 => ' 1 gruppo è ora senza tutor: assegnane uno nuovo in Gruppi.',
            default => ' ' . $gruppi . ' gruppi sono ora senza tutor: assegnane uno nuovo in Gruppi.',
        };
    }
}
