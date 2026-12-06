<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Mail\CodaEmail;
use App\Core\Mail\LiveSessionMail;
use App\Core\Mail\Mailer;
use App\Models\EnrollmentModel;
use App\Models\LiveSessionModel;

/**
 * Le email che parte `bin/avvisi`, ogni quarto d'ora (12/10).
 *
 * Qui stanno le email che non possono partire nella pagina che le causa:
 *
 *   - **«Iscrizione confermata» per le iscrizioni fatte dallo staff**: a mano
 *     dalla scheda del corso, entrando in un gruppo, con un corso assegnato
 *     a un gruppo intero. Un gruppo di cento persone ne manderebbe cento da
 *     una pagina sola, oltre il limite di invii del provider: qui ne partono
 *     `PER_GIRO` per volta, come gli inviti (venti ogni quarto d'ora, scelta
 *     di Elena).
 *   - **il promemoria degli incontri dal vivo**: il giorno dell'incontro,
 *     sette ore prima dell'inizio, a chi e' atteso, se gli inviti sono gia'
 *     partiti (`LiveSessionModel::daRicordare()`). Partendo ogni quarto
 *     d'ora, arriva fra sette ore e sei ore e tre quarti prima.
 *
 * La regola e' quella del rilascio dei moduli: **prima la riga, poi
 * l'email**. Una conferma si toglie dalla coda e solo dopo si manda: se la
 * posta rifiuta, quella conferma e' perduta (lo studente trova comunque il
 * corso entrando), ma due giri sovrapposti non mandano la stessa email due
 * volte.
 */
final class Avvisi
{
    /** Quante conferme per giro. */
    public const PER_GIRO = 20;

    public const ULTIMO_GIRO = 'AVVISI_LAST_RUN_AT';

    /**
     * Manda le conferme in coda. Con `$prova` le elenca soltanto, senza
     * mandare e senza toccare la coda.
     *
     * @return array{mandate: int, fallite: list<string>, prova: list<string>}
     */
    public static function conferme(int $quante = self::PER_GIRO, bool $prova = false): array
    {
        $mandate = 0;
        $fallite = [];
        $elenco = [];

        foreach (EnrollmentModel::conferme($quante) as $riga) {
            if ($prova) {
                $elenco[] = $riga['email'] . ' ← «' . $riga['course_title'] . '»';
                continue;
            }

            if (!EnrollmentModel::prendiConferma((int) $riga['id'])) {
                continue;
            }

            $messaggio = Mailer::enrollmentConfirmed(
                (string) $riga['email'],
                (string) $riga['full_name'],
                (string) $riga['course_title'],
                Url::to('/courses/' . (int) $riga['course_id'])
            );

            // Dal 30/10 in coda: la coda la segna partita a invio riuscito,
            // e la ritenta per 24 ore (`bin/avvisi` la svuota subito dopo).
            if (CodaEmail::aggiungi($messaggio) === CodaEmail::IN_CODA) {
                $mandate++;
            } else {
                $fallite[] = (string) $riga['email'];
            }
        }

        return ['mandate' => $mandate, 'fallite' => $fallite, 'prova' => $elenco];
    }

    /**
     * Mette in coda gli inviti agli incontri dal vivo (06/12, Alessandro): a
     * ogni atteso di un incontro non ancora concluso che non l'ha ancora
     * ricevuto. Lo chiama `bin/avvisi` a ogni giro, per chi e' diventato
     * atteso dopo, e la pagina che crea o modifica un incontro, con
     * `$sessionId`, perche' i primi partano subito. Con `$prova` li elenca
     * soltanto.
     *
     * L'invito non ha il link Meet: si entra dalla pagina dell'incontro, che
     * per lo studente si apre con il suo modulo. Per questo parte anche a chi
     * ha il modulo ancora chiuso.
     *
     * @return array{mandate: int, fallite: list<string>, prova: list<string>}
     */
    public static function inviti(bool $prova = false, ?int $sessionId = null): array
    {
        $mandate = 0;
        $fallite = [];
        $elenco = [];
        $sessioni = [];

        foreach (LiveSessionModel::daInvitare($sessionId) as $persona) {
            $id = (int) $persona['session_id'];
            $sessioni[$id] ??= LiveSessionModel::find($id);
            $sessione = $sessioni[$id];
            $email = trim((string) $persona['email']);

            if ($sessione === null || $email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            if ($prova) {
                $elenco[] = $email . ' ← «' . $sessione['title'] . '»';
                continue;
            }

            if (!LiveSessionModel::prendiInvito($id, (int) $persona['id'])) {
                continue;
            }

            if (CodaEmail::aggiungi(LiveSessionMail::invite($sessione, $persona)) === CodaEmail::IN_CODA) {
                $mandate++;
                // Da qui parte il promemoria del giorno (12/10).
                LiveSessionModel::segnaInvitiMandati($id);
            } else {
                $fallite[] = $email;
            }
        }

        return ['mandate' => $mandate, 'fallite' => $fallite, 'prova' => $elenco];
    }

    /**
     * Manda i promemoria degli incontri di oggi che cominciano entro sette
     * ore. Con `$prova` li elenca soltanto.
     *
     * @return array{mandate: int, fallite: list<string>, prova: list<string>}
     */
    public static function promemoria(bool $prova = false): array
    {
        $mandate = 0;
        $fallite = [];
        $elenco = [];

        foreach (LiveSessionModel::daRicordare() as $sessionId) {
            $sessione = LiveSessionModel::find($sessionId);

            if ($sessione === null) {
                continue;
            }

            // A chi ha ricevuto l'invito (06/12): un promemoria di un
            // incontro mai annunciato arriverebbe dal nulla.
            foreach (LiveSessionModel::invitati($sessionId) as $persona) {
                $email = trim((string) $persona['email']);

                if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    continue;
                }

                if ($prova) {
                    if (!LiveSessionModel::giaRicordato($sessionId, (int) $persona['id'])) {
                        $elenco[] = $email . ' ← «' . $sessione['title'] . '»';
                    }

                    continue;
                }

                if (!LiveSessionModel::prendiPromemoria($sessionId, (int) $persona['id'])) {
                    continue;
                }

                if (CodaEmail::aggiungi(LiveSessionMail::reminder($sessione, $persona)) === CodaEmail::IN_CODA) {
                    $mandate++;
                } else {
                    $fallite[] = $email;
                }
            }
        }

        return ['mandate' => $mandate, 'fallite' => $fallite, 'prova' => $elenco];
    }
}
