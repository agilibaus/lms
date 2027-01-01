<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\CertificateModel;
use App\Models\TutorWelcomeModel;
use App\Models\UserModel;

/**
 * La cancellazione di un account, in un posto solo (01/01/2027): dalla
 * pagina Utenti, da una richiesta dello studente e per inattivita'.
 *
 * Nel database iscrizioni, progressi, risposte e attestati se ne vanno a
 * cascata con l'utente. I file su disco no: la foto del profilo, i PDF
 * degli attestati, che portano il suo nome, e l'audio dei benvenuti di un
 * tutor si tolgono qui. Prima i PDF e l'audio restavano in `storage`.
 *
 * Prima il database, poi i file: se il database rifiuta, l'account resta
 * intero.
 */
final class CancellazioneAccount
{
    /**
     * @param array<string, mixed> $utente almeno `id` e `avatar_path`
     */
    public static function esegui(array $utente): void
    {
        $id = (int) $utente['id'];
        $file = array_column(CertificateModel::forUser($id), 'file_path');
        $audio = TutorWelcomeModel::audioDelTutor($id);

        UserModel::delete($id);

        foreach ($file as $percorso) {
            if ((string) $percorso !== '') {
                @unlink(Upload::absolutePath((string) $percorso));
            }
        }

        array_map(TutorWelcome::delete(...), $audio);

        if (!empty($utente['avatar_path'])) {
            @unlink(Upload::absolutePath((string) $utente['avatar_path']));
            @rmdir(Upload::absolutePath('avatars/' . $id));
        }
    }
}
