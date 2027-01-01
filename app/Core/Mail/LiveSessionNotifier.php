<?php

declare(strict_types=1);

namespace App\Core\Mail;

use App\Models\LiveSessionModel;

/**
 * Mette in coda i messaggi di una sessione live che parte dalla pagina: il
 * cambio di orario, l'annullamento e l'uscita di uno studente.
 *
 * Dal 30/10 (strada C) non si manda niente dalla pagina: le email vanno nella
 * coda (`CodaEmail`) e partono al giro della posta, cosi' la pagina non resta
 * ferma con un gruppo grande o un server di posta lento. Il conteggio torna a
 * chi ha salvato. Gli inviti partono da soli dal 06/12: `Avvisi::inviti()`.
 */
class LiveSessionNotifier
{
    /**
     * Avviso di cambio di orario.
     *
     * @param array<string, mixed> $session
     * @param array{starts_at: string, ends_at: string} $previous
     * @param array<int, array{email: string, full_name?: string}>|null $recipients
     * @return array{recipients: int, queued: int, already: int, failed: int}
     */
    public static function change(array $session, array $previous, ?array $recipients = null): array
    {
        return self::dispatch(
            $recipients ?? self::participants($session),
            static fn (array $person): Message => LiveSessionMail::change($session, $person, $previous)
        );
    }

    /**
     * Avviso di annullamento.
     *
     * I destinatari vanno letti prima di eliminare la sessione: dopo la
     * cancellazione la riga non c'e' piu' e la lista tornerebbe vuota.
     *
     * @param array<string, mixed> $session
     * @param array<int, array{email: string, full_name?: string}>|null $recipients
     * @return array{recipients: int, queued: int, already: int, failed: int}
     */
    public static function cancellation(array $session, ?array $recipients = null): array
    {
        return self::dispatch(
            $recipients ?? self::participants($session),
            static fn (array $person): Message => LiveSessionMail::cancellation($session, $person)
        );
    }

    /**
     * Piu' incontri spostati insieme (29/12, Alessandro): una email a testa,
     * con quelli a cui la persona era stata invitata. Se e' uno solo, quella
     * di sempre.
     *
     * @param list<array<string, mixed>> $sessions gli orari nuovi, in ordine di data
     * @param array<int, array{starts_at: string, ends_at: string}> $previous per incontro
     * @return array{recipients: int, queued: int, already: int, failed: int}
     */
    public static function changes(array $sessions, array $previous): array
    {
        return self::insieme(
            self::perPersona($sessions),
            static fn (array $suoi, array $persona): Message => count($suoi) === 1
                ? LiveSessionMail::change($suoi[0], $persona, $previous[(int) $suoi[0]['id']])
                : LiveSessionMail::changes($suoi, $persona, $previous)
        );
    }

    /**
     * Piu' incontri eliminati insieme. Le persone vanno lette prima, con
     * `perPersona()`: dopo la cancellazione gli inviti non ci sono piu'.
     *
     * @param array<int, array{persona: array{id: int, full_name: string, email: string}, incontri: non-empty-list<array<string, mixed>>}> $persone
     * @return array{recipients: int, queued: int, already: int, failed: int}
     */
    public static function cancellations(array $persone): array
    {
        return self::insieme($persone, static fn (array $suoi, array $persona): Message => count($suoi) === 1
            ? LiveSessionMail::cancellation($suoi[0], $persona)
            : LiveSessionMail::cancellations($suoi, $persona));
    }

    /**
     * Una persona che non e' piu' fra i partecipanti di uno o piu' incontri
     * (01/01/2027): un'email sola. Per gli altri l'incontro si fa, quindi non
     * e' l'annullamento.
     *
     * @param non-empty-list<array<string, mixed>> $sessions in ordine di data
     * @param array<string, mixed> $persona
     * @return array{recipients: int, queued: int, already: int, failed: int}
     */
    public static function uscita(array $sessions, array $persona): array
    {
        $chi = [
            'id' => (int) $persona['id'],
            'full_name' => (string) $persona['full_name'],
            'email' => (string) $persona['email'],
        ];

        return self::dispatch(
            [$chi],
            static fn (array $p): Message => count($sessions) === 1
                ? LiveSessionMail::exit($sessions[0], $p)
                : LiveSessionMail::exits($sessions, $p)
        );
    }

    /**
     * Chi ha ricevuto l'invito, con i suoi incontri fra quelli dati.
     *
     * @param list<array<string, mixed>> $sessions in ordine di data
     * @return array<int, array{persona: array{id: int, full_name: string, email: string}, incontri: non-empty-list<array<string, mixed>>}>
     */
    public static function perPersona(array $sessions): array
    {
        $persone = [];

        foreach ($sessions as $s) {
            foreach (LiveSessionModel::invitati((int) $s['id']) as $persona) {
                $persone[(int) $persona['id']]['persona'] = $persona;
                $persone[(int) $persona['id']]['incontri'][] = $s;
            }
        }

        return $persone;
    }

    /**
     * @param array<int, array{persona: array{id: int, full_name: string, email: string}, incontri: non-empty-list<array<string, mixed>>}> $persone
     * @param callable(non-empty-list<array<string, mixed>>, array{id: int, full_name: string, email: string}): Message $build
     * @return array{recipients: int, queued: int, already: int, failed: int}
     */
    private static function insieme(array $persone, callable $build): array
    {
        return self::dispatch(
            array_column($persone, 'persona'),
            static fn (array $persona): Message => $build($persone[(int) $persona['id']]['incontri'], $persona)
        );
    }

    /**
     * La domanda prima di eliminare un incontro (06/12, Alessandro), uguale
     * nella pagina dell'incontro e in «Sessioni live». L'avviso parte solo
     * per un incontro non ancora concluso, e solo li' la domanda lo dice.
     */
    public static function confermaElimina(bool $concluso): string
    {
        return 'Eliminare questa sessione e le presenze registrate?'
            // L'apostrofo tipografico: quello dritto chiuderebbe la stringa
            // JavaScript di `confirm()` nell'attributo.
            . ($concluso ? '' : ' Gli invitati riceveranno l’avviso di annullamento.');
    }

    /**
     * Frase pronta per il messaggio di conferma nel pannello.
     *
     * @param array{recipients: int, queued: int, already: int, failed: int} $outcome
     */
    public static function summary(array $outcome, string $what = 'Inviti'): string
    {
        if ($outcome['recipients'] === 0) {
            return 'Nessun partecipante da avvisare: il modulo o il gruppo collegati non hanno iscritti.';
        }

        $giro = 'partono al prossimo giro della posta, entro ' . CodaEmail::MINUTI_DEL_GIRO . ' minuti.';

        if ($outcome['queued'] === 0 && $outcome['already'] > 0) {
            // Ripremuto con gli inviti ancora tutti in coda (30/10).
            $message = sprintf(
                'Gli inviti per questo incontro sono già in coda per %s %d %s: %s Non li ho rimessi in coda una seconda volta.',
                $outcome['already'] === 1 ? 'il' : 'tutti i',
                $outcome['already'],
                self::people($outcome['already']),
                $giro
            );
        } else {
            $message = sprintf('%s in coda per %d %s: %s', $what, $outcome['queued'], self::people($outcome['queued']), $giro);

            if ($outcome['already'] > 0) {
                $message .= sprintf(
                    ' Per %s %d erano già in coda, e non li ho rimessi.',
                    $outcome['already'] === 1 ? "l'altro" : 'gli altri',
                    $outcome['already']
                );
            }
        }

        if ($outcome['failed'] > 0) {
            $message .= sprintf(' %d non messi in coda (il motivo è nel log del server).', $outcome['failed']);
        }

        if ($outcome['queued'] > 0 && Mailer::isLogTransport()) {
            $message .= ' In modalità registro i messaggi restano in storage/mail: non esce niente dal server.';
        }

        return $message;
    }

    // ---------------------------------------------------------------

    /**
     * @param array<int, array{email: string, full_name?: string}> $recipients
     * @param callable(array): Message $build
     * @param (callable(string): string)|null $chiave la chiave che impedisce i doppioni in coda
     * @return array{recipients: int, queued: int, already: int, failed: int}
     */
    private static function dispatch(array $recipients, callable $build, ?callable $chiave = null): array
    {
        $queued = 0;
        $already = 0;
        $failed = 0;

        foreach ($recipients as $person) {
            $email = trim($person['email']);

            // Un indirizzo malformato in tabella non deve interrompere il giro
            // degli altri: si conta come non partito e si tira avanti.
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $failed++;
                continue;
            }

            $esito = CodaEmail::aggiungi($build($person), $chiave === null ? null : $chiave($email));

            match ($esito) {
                CodaEmail::IN_CODA => $queued++,
                CodaEmail::GIA_IN_CODA => $already++,
                default => $failed++,
            };
        }

        return ['recipients' => count($recipients), 'queued' => $queued, 'already' => $already, 'failed' => $failed];
    }

    /**
     * @param array<string, mixed> $session
     * @return array<int, array{email: string, full_name?: string}>
     */
    private static function participants(array $session): array
    {
        // A chi ha ricevuto l'invito (06/12).
        return LiveSessionModel::invitati((int) $session['id']);
    }

    private static function people(int $count): string
    {
        return $count === 1 ? 'partecipante' : 'partecipanti';
    }
}
