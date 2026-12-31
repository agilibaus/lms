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
     * atteso dopo, e la pagina che crea o modifica un incontro, con `$solo`,
     * perche' i primi partano subito. Con `$prova` li elenca soltanto.
     *
     * UNA REGOLA SOLA (25/12, Alessandro): se gli inviti da mandare a una
     * persona sono piu' di uno, parte una email sola con tutte le date. Vale
     * per un incontro che si ripete e per chi entra in un gruppo o in un
     * corso con piu' incontri in programma. `mandate` conta le email.
     *
     * L'invito non ha il link Meet: si entra dalla pagina dell'incontro, che
     * per lo studente si apre con il suo modulo. Per questo parte anche a chi
     * ha il modulo ancora chiuso.
     *
     * @param int|list<int>|null $solo un incontro, o quelli di una serie
     * @return array{mandate: int, fallite: list<string>, prova: list<string>}
     */
    public static function inviti(bool $prova = false, int|array|null $solo = null): array
    {
        $mandate = 0;
        $fallite = [];
        $elenco = [];
        $sessioni = [];
        $persone = [];

        // Le righe arrivano in ordine di data: lo restano dentro ogni persona.
        foreach (LiveSessionModel::daInvitare($solo) as $riga) {
            $id = (int) $riga['session_id'];
            $sessioni[$id] ??= LiveSessionModel::find($id);
            $email = trim((string) $riga['email']);

            if ($sessioni[$id] === null || $email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            $persone[(int) $riga['id']]['persona'] = $riga;
            $persone[(int) $riga['id']]['incontri'][$id] = $sessioni[$id];
        }

        foreach ($persone as $userId => $voce) {
            $email = trim((string) $voce['persona']['email']);

            if ($prova) {
                $elenco[] = $email . ' ← ' . implode(', ', array_map(
                    static fn (array $s): string => '«' . $s['title'] . '»',
                    $voce['incontri']
                ));
                continue;
            }

            // Prima la riga, poi l'email: solo gli inviti presi in carico qui.
            $presi = array_values(array_filter(
                $voce['incontri'],
                static fn (array $s): bool => LiveSessionModel::prendiInvito((int) $s['id'], $userId)
            ));

            if ($presi === []) {
                continue;
            }

            $messaggio = count($presi) === 1
                ? LiveSessionMail::invite($presi[0], $voce['persona'])
                : LiveSessionMail::invites($presi, $voce['persona']);

            if (CodaEmail::aggiungi($messaggio) === CodaEmail::IN_CODA) {
                $mandate++;

                // Da qui parte il promemoria del giorno (12/10), di ciascuno.
                foreach ($presi as $s) {
                    LiveSessionModel::segnaInvitiMandati((int) $s['id']);
                }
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

    /**
     * Gli attestati dei corsi che prevedono incontri (27/12, Alessandro):
     * l'incontro conclusivo finisce da solo, e l'attestato parte al giro
     * dopo. Prima rifa' i conti dell'avanzamento, per la stessa ragione. Con
     * `$prova` li elenca soltanto.
     *
     * @return array{emessi: int, fallite: list<string>, prova: list<string>}
     */
    public static function attestati(bool $prova = false): array
    {
        $emessi = 0;
        $fallite = [];
        $elenco = [];

        if (!$prova) {
            EnrollmentModel::ricalcolaConIncontri();
        }

        foreach (EnrollmentModel::attestatiDaEmettere(self::PER_GIRO) as $riga) {
            $chi = $riga['email'] . ' ← «' . $riga['course_title'] . '»';

            if ($prova) {
                $elenco[] = $chi;
                continue;
            }

            try {
                $emessi += CertificateService::issueIfEligible((int) $riga['user_id'], (int) $riga['course_id']) === null ? 0 : 1;
            } catch (\RuntimeException $e) {
                error_log('[Certificati] ' . $e->getMessage());
                $fallite[] = 'attestato di ' . $chi;
            }
        }

        return ['emessi' => $emessi, 'fallite' => $fallite, 'prova' => $elenco];
    }

    /**
     * I corsi completati senza attestato (31/12, Alessandro): l'email
     * «Corso completato» a chi non l'ha ancora avuta. Va dopo `attestati()`,
     * che rifa' i conti dell'avanzamento. Con `$prova` li elenca soltanto.
     *
     * @return array{mandate: int, prova: list<string>}
     */
    public static function completati(bool $prova = false): array
    {
        $mandate = 0;
        $elenco = [];

        foreach (EnrollmentModel::completatiDaAvvisare(self::PER_GIRO) as $riga) {
            if ($prova) {
                $elenco[] = $riga['email'] . ' ← «' . $riga['course_title'] . '»';
                continue;
            }

            $mandate += CertificateService::avvisaSenzaAttestato((int) $riga['user_id'], (int) $riga['course_id']) ? 1 : 0;
        }

        return ['mandate' => $mandate, 'prova' => $elenco];
    }
}
