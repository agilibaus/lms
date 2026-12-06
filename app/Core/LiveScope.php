<?php

declare(strict_types=1);

namespace App\Core;

use App\Auth\Auth;
use App\Auth\CourseRights;
use App\Auth\Ruoli;
use App\Models\GroupModel;
use App\Models\LiveSessionModel;
use App\Models\UserModel;

/**
 * Chi vede quale incontro dal vivo.
 *
 * PERCHE' E' USCITO DAL CONTROLLER. Queste tre decisioni stavano dentro a
 * `LiveSessionController` come metodi privati, e andavano bene finche' gli
 * incontri si guardavano da una pagina sola. Con l'agenda le pagine sono
 * due, e una regola di visibilita' scritta in due posti e' una regola che
 * prima o poi dice due cose diverse: la pagina stretta mostra qualcosa che
 * quella larga nasconde, e nessuno se ne accorge finche' non e' un
 * problema. Qui c'e' una definizione sola, e le due pagine la chiamano.
 *
 * LE TRE DECISIONI, che non sono la stessa cosa:
 *
 *   - `gestibile()`  — «e' roba mia da organizzare»: l'admin tutto, il
 *     tutor gli incontri dei gruppi di cui e' tutor (26/10: un incontro con
 *     un gruppo e' del suo tutor anche se ha un modulo; quelli di tutto il
 *     corso sono dell'admin). E' quella che decide se compaiono i comandi
 *     di modifica.
 *   - `visibile()`   — «lo posso aprire»: se e' nel mio elenco. Dal 17/10;
 *     prima lo staff apriva qualunque incontro, link Meet compreso, anche
 *     quelli che il suo elenco non mostrava.
 *   - `elencoPer()`  — l'elenco che ne esce per chi sta guardando: l'admin
 *     tutto, il tutor gli incontri dei suoi gruppi (26/10), l'assistente
 *     quelli dei gruppi dei suoi tutor, in sola lettura; gli studenti gli
 *     incontri di cui sono destinatari, e quelli di un modulo non ancora
 *     aperto segnati `modulo_chiuso`: si vedono ma non si aprono (§8.7,
 *     06/12).
 */
class LiveScope
{
    public static function gestibile(array $session): bool
    {
        if (Auth::hasRole('admin')) {
            return true;
        }

        // Un incontro con un gruppo e' del gruppo anche se ha un modulo
        // (26/10, conflitto 2): lo gestisce il tutor di quel gruppo, non il
        // tutor di un'altra classe dello stesso corso. Uno di tutto il corso
        // lo gestisce chi puo' modificare il corso.
        if (!empty($session['group_id'])) {
            return self::gruppoMio((int) $session['group_id']);
        }

        // Uno di tutto il corso lo gestisce l'admin, gia' passato sopra (dal
        // 30/10 scritto cosi': «puo' modificare il corso» vale anche per il
        // supervisore sui corsi in bozza, e gli incontri non sono suoi).
        return false;
    }

    /**
     * Si apre un incontro se e' nel proprio elenco: la pagina, l'ingresso in
     * riunione e l'elenco dicono la stessa cosa (17/10). Prima qui lo staff
     * passava sempre — `course.edit` o il ruolo — e un tutor apriva
     * l'incontro del gruppo di un collega, con il link Meet, scrivendo
     * l'indirizzo a mano.
     *
     * Per lo studente: destinatario e modulo aperto. Un incontro legato a un
     * modulo chiuso e' nel suo elenco (06/12) ma resta chiuso con il
     * modulo: altrimenti il link Meet del modulo di dicembre sarebbe
     * raggiungibile a ottobre scrivendo l'indirizzo a mano.
     */
    public static function visibile(array $session): bool
    {
        return self::soloVisibili([$session]) !== [];
    }

    /**
     * Gli incontri dati che chi e' in sessione puo' aprire, con l'elenco
     * calcolato una volta sola.
     *
     * @param array<int, array<string, mixed>> $sessions
     * @return array<int, array<string, mixed>>
     */
    public static function soloVisibili(array $sessions): array
    {
        if ($sessions === []) {
            return [];
        }
        // Un incontro di un modulo chiuso e' nell'elenco ma non si apre
        // (06/12): la pagina e «Entra» porterebbero al link Meet prima del
        // tempo.
        $miei = array_map('intval', array_column(array_filter(
            self::elencoDiUtente((int) Auth::id()),
            static fn (array $s): bool => !($s['modulo_chiuso'] ?? false)
        ), 'id'));

        return array_values(array_filter(
            $sessions,
            static fn (array $s): bool => in_array((int) $s['id'], $miei, true)
        ));
    }

    /**
     * Per chi e' in sessione, l'incontro e' suo ma il suo modulo e' ancora
     * chiuso (06/12)? Ne restituisce la riga, con `modulo_apertura`, perche'
     * la pagina rifiutata possa dire quando si apre invece di «non e' fra
     * le tue». Null in tutti gli altri casi.
     *
     * @param array<string, mixed> $session
     * @return array<string, mixed>|null
     */
    public static function chiusoConIlModulo(array $session): ?array
    {
        foreach (self::elencoDiUtente((int) Auth::id()) as $s) {
            if ((int) $s['id'] === (int) $session['id']) {
                return ($s['modulo_chiuso'] ?? false) ? $s : null;
            }
        }

        return null;
    }

    public static function gruppoMio(int $groupId): bool
    {
        if (Auth::hasRole('admin')) {
            return true;
        }

        // I gruppi del tutor si leggono una volta per richiesta: l'elenco
        // degli incontri lo chiede per ogni riga.
        $io = (int) Auth::id();
        self::$gruppiDelTutor[$io] ??= array_map(static fn (array $g): int => (int) $g['id'], GroupModel::forTutor($io));

        return in_array($groupId, self::$gruppiDelTutor[$io], true);
    }

    /** @var array<int, int[]> */
    private static array $gruppiDelTutor = [];

    /**
     * Gli incontri che questa persona puo' vedere.
     *
     * Due rami perche' sono due domande diverse: lo staff parte da tutti
     * gli incontri e tiene quelli del proprio perimetro; lo studente parte
     * dai propri e segna quelli di un modulo non ancora aperto (06/12): si
     * mostrano senza collegamento, perche' al clic darebbero 403.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function elencoPer(int $userId): array
    {
        return self::elencoDiUtente($userId);
    }

    /**
     * Lo stesso elenco, calcolato **senza la sessione**.
     *
     * PERCHE' ESISTE. Il calendario sottoscritto lo rilegge un programma,
     * ogni tanto, senza nessuno davanti: li' `Auth` non c'e'. Le regole
     * qui sopra guardano chi e' in sessione, e chiamate senza sessione
     * rispondono «nessuno» — cioe' un calendario vuoto, che e' la risposta
     * sbagliata piu' difficile da notare, perche' sembra solo che non ci
     * sia niente in programma. Visto misurando: il primo feed conteneva un
     * evento invece di tre.
     *
     * Quindi il ruolo si legge dal database invece che dalla sessione, e
     * la regola e' la stessa di sempre — tanto che la pagina «Sessioni
     * live» ora passa di qui anche lei: **una definizione sola**, usata
     * dalle due pagine e dal calendario.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function elencoDiUtente(int $userId): array
    {
        $utente = UserModel::find($userId);

        if ($utente === null || (int) $utente['is_active'] !== 1) {
            return [];
        }

        $ruolo = (string) ($utente['role'] ?? 'studente');

        if ($ruolo === 'admin') {
            return array_values(LiveSessionModel::all());
        }

        // Il tutor vede gli incontri dei suoi gruppi, e solo quelli (26/10,
        // Alessandro, conflitto 2): non quelli del gruppo di un'altra classe
        // dello stesso corso, e nemmeno quelli di tutto il corso, che sono
        // dell'admin. L'assistente vede gli stessi dei tutor che affianca, in
        // sola lettura (conflitto 6): ci entra, non li gestisce.
        if ($ruolo === 'tutor' || $ruolo === 'assistente') {
            // L'assistente solo con l'interruttore «Incontri» acceso (26/10).
            // Si legge da `Ruoli` e non da `Auth::can`: qui puo' non esserci
            // una sessione (il calendario sottoscritto).
            if ($ruolo === 'assistente' && !Ruoli::acceso('ROLE_ASSISTENTE_INCONTRI')) {
                return [];
            }

            $tutor = $ruolo === 'tutor' ? [$userId] : UserModel::tutorIdsForAssistant($userId);
            $gruppi = array_map(static fn (array $g): int => (int) $g['id'], GroupModel::forTutors($tutor));

            return LiveSessionModel::forGroups($gruppi);
        }

        // Gli studenti: gli incontri di cui sono destinatari, compresi
        // quelli di un modulo non ancora aperto **per loro** (06/12,
        // Alessandro): si vedono in Agenda e in «Sessioni live», ma segnati
        // `modulo_chiuso`, senza pagina, senza «Entra» e senza link. Prima
        // non c'erano affatto, e lo studente scopriva l'incontro solo il
        // giorno in cui il modulo si apriva. Aprirli resta vietato: lo dice
        // `soloVisibili()`, che li scarta.
        //
        // Il blocco si chiede con l'identificativo esplicito, non con
        // quello in sessione, per lo stesso motivo di tutto il resto qui
        // dentro. I moduli chiusi si calcolano una volta per corso, non per
        // incontro.
        $chiusi = [];

        return array_map(
            static function (array $s) use ($userId, &$chiusi): array {
                $s['modulo_chiuso'] = false;
                $s['modulo_apertura'] = null;

                if (empty($s['module_id']) || empty($s['course_id'])) {
                    return $s;
                }

                $corso = (int) $s['course_id'];
                $chiusi[$corso] ??= CourseAccess::locks($userId, $corso);
                $blocco = $chiusi[$corso][(int) $s['module_id']] ?? null;

                if ($blocco !== null) {
                    $s['modulo_chiuso'] = true;
                    // La data c'e' solo per i moduli chiusi per data: uno
                    // chiuso perche' manca un quiz non ha un giorno.
                    $s['modulo_apertura'] = $blocco['available_from'];
                }

                return $s;
            },
            LiveSessionModel::forUser($userId)
        );
    }
}
