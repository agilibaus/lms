<?php

declare(strict_types=1);

namespace App\Core\Mail;

use App\Core\Ics;
use App\Core\Settings;
use App\Core\Url;

/**
 * I tre messaggi delle sessioni live: invito, cambio di orario, annullamento.
 *
 * Dal 12/10 sono tre voci dell'elenco delle email (`Modelli`): oggetto e testo
 * si modificano da Impostazioni › Messaggi email, con le chiavi `LIVE_*` di prima (i
 * testi gia' salvati restano), e un campo vuoto vale il predefinito qui
 * sotto. Da `Modelli` arrivano anche i segnaposto comuni (`{nome}`, solo il
 * nome di battesimo; `{piattaforma}`, il nome mostrato in Aspetto) e la chiusura.
 * Qui restano i segnaposto propri degli incontri e il file per il calendario.
 *
 * I segnaposto sconosciuti restano scritti come sono: un {tiotlo} sbagliato si
 * vede nel messaggio di prova invece di sparire in silenzio.
 */
class LiveSessionMail
{
    /**
     * Il segnaposto del link Meet, tolto dall'elenco il 06/12: nei testi
     * personalizzati che lo hanno ancora vale l'indirizzo della pagina
     * dell'incontro, e salvarli non da' l'avviso di segnaposto sconosciuto.
     */
    public const LINK_MEET = '{link_meet}';

    /** @var array<string, string> */
    public const DEFAULTS = [
        'LIVE_INVITE_SUBJECT' => 'Invito: {titolo} — {data} alle {ora_inizio}',
        'LIVE_INVITE_BODY' => <<<'TESTO'
            Ciao {nome},

            ti aspettiamo all'incontro dal vivo "{titolo}".

            Quando: {data}, dalle {ora_inizio} alle {ora_fine}

            {descrizione}

            Si entra dalla pagina dell'incontro, da 15 minuti prima dell'inizio:
            {link_sessione}

            In allegato trovi il file per aggiungere l'incontro al tuo calendario.
            TESTO,

        'LIVE_UPDATE_SUBJECT' => 'Cambio di orario: {titolo}',
        'LIVE_UPDATE_BODY' => <<<'TESTO'
            Ciao {nome},

            l'incontro "{titolo}" è stato spostato.

            Prima era: {data_precedente}, dalle {ora_inizio_precedente} alle {ora_fine_precedente}
            Adesso è: {data}, dalle {ora_inizio} alle {ora_fine}

            Si entra sempre dalla pagina dell'incontro:
            {link_sessione}

            In allegato il file aggiornato per il calendario.
            TESTO,

        'LIVE_CANCEL_SUBJECT' => 'Annullato: {titolo} del {data}',
        'LIVE_CANCEL_BODY' => <<<'TESTO'
            Ciao {nome},

            l'incontro "{titolo}", previsto per il {data} alle {ora_inizio}, è stato annullato.

            Ci scusiamo per il cambiamento.
            TESTO,
    ];

    /**
     * I segnaposto propri degli incontri, con la spiegazione mostrata nel
     * pannello. Quelli comuni a tutte le email stanno in `Modelli`.
     *
     * @return array<string, string>
     */
    public static function placeholders(): array
    {
        return [
            '{titolo}' => 'titolo dell’incontro',
            '{descrizione}' => 'descrizione dell’incontro, se c’è',
            '{data}' => 'data dell’incontro (18/09/2026)',
            '{ora_inizio}' => 'ora di inizio (18:30)',
            '{ora_fine}' => 'ora di fine (20:00)',
            '{link_sessione}' => 'indirizzo della pagina dell’incontro sulla piattaforma',
            '{corso}' => 'titolo del corso, se l’incontro è legato a un modulo',
            '{modulo}' => 'titolo del modulo, se c’è',
            '{gruppo}' => 'nome del gruppo, se c’è',
            '{data_precedente}' => 'solo nel cambio di orario: la data di prima',
            '{ora_inizio_precedente}' => 'solo nel cambio di orario: l’ora di inizio di prima',
            '{ora_fine_precedente}' => 'solo nel cambio di orario: l’ora di fine di prima',
        ];
    }

    /**
     * Il testo in vigore per una chiave: quello del pannello, o il predefinito.
     */
    public static function template(string $key): string
    {
        return Modelli::testoInVigore($key, self::DEFAULTS[$key] ?? '');
    }

    /**
     * Sostituisce i segnaposto e ripulisce i vuoti lasciati dai campi assenti:
     * senza descrizione il testo predefinito avrebbe tre righe bianche di fila.
     *
     * @param array<string, string> $variables
     */
    public static function render(string $template, array $variables): string
    {
        return Modelli::rendi($template, $variables);
    }

    /**
     * I valori dei segnaposto propri di una sessione. Quelli comuni (`{nome}`,
     * `{piattaforma}`…) li aggiunge `Modelli::messaggio()`.
     *
     * @param array<string, mixed> $session
     * @param array{starts_at?: string, ends_at?: string}|null $previous orari di prima, nel cambio di orario
     * @return array<string, string>
     */
    public static function variables(array $session, ?array $previous = null): array
    {
        $starts = new \DateTimeImmutable((string) $session['starts_at']);
        $ends = new \DateTimeImmutable((string) $session['ends_at']);

        $variables = [
            '{titolo}' => (string) $session['title'],
            '{descrizione}' => (string) ($session['description'] ?? ''),
            '{data}' => $starts->format('d/m/Y'),
            '{ora_inizio}' => $starts->format('H:i'),
            '{ora_fine}' => $ends->format('H:i'),
            '{link_sessione}' => Url::to('/live/' . (int) $session['id']),
            // Il link Meet non esce piu' da Pistacchio (06/12, Alessandro): si
            // entra dalla pagina dell'incontro, che segna la presenza e per lo
            // studente si apre con il suo modulo. Un testo personalizzato che
            // ha ancora {link_meet} riceve l'indirizzo della pagina.
            self::LINK_MEET => Url::to('/live/' . (int) $session['id']),
            '{corso}' => (string) ($session['course_title'] ?? ''),
            '{modulo}' => (string) ($session['module_title'] ?? ''),
            '{gruppo}' => (string) ($session['group_name'] ?? ''),
        ];

        if ($previous !== null && isset($previous['starts_at'], $previous['ends_at'])) {
            $before = new \DateTimeImmutable((string) $previous['starts_at']);
            $beforeEnd = new \DateTimeImmutable((string) $previous['ends_at']);

            $variables['{data_precedente}'] = $before->format('d/m/Y');
            $variables['{ora_inizio_precedente}'] = $before->format('H:i');
            $variables['{ora_fine_precedente}'] = $beforeEnd->format('H:i');
        }

        return $variables;
    }

    // ---------------------------------------------------------------
    // I tre messaggi
    // ---------------------------------------------------------------

    /**
     * @param array<string, mixed> $session
     * @param array{full_name?: string, email: string} $recipient
     */
    public static function invite(array $session, array $recipient): Message
    {
        return self::compose($session, $recipient, 'incontro_invito', null, false);
    }

    /**
     * @param array<string, mixed> $session
     * @param array{full_name?: string, email: string} $recipient
     * @param array{starts_at: string, ends_at: string} $previous
     */
    public static function change(array $session, array $recipient, array $previous): Message
    {
        return self::compose($session, $recipient, 'incontro_cambio', $previous, false);
    }

    /**
     * @param array<string, mixed> $session
     * @param array{full_name?: string, email: string} $recipient
     */
    public static function cancellation(array $session, array $recipient): Message
    {
        return self::compose($session, $recipient, 'incontro_annullato', null, true);
    }

    /**
     * Il promemoria del giorno, sette ore prima (12/10): lo manda
     * `bin/avvisi`. Senza allegato: il calendario l'ha gia' avuto con
     * l'invito.
     *
     * @param array<string, mixed> $session
     * @param array{full_name?: string, email: string} $recipient
     */
    public static function reminder(array $session, array $recipient): Message
    {
        return self::compose($session, $recipient, 'incontro_promemoria', null, false, false);
    }

    // ---------------------------------------------------------------

    /**
     * @param array<string, mixed> $session
     * @param array{full_name?: string, email: string} $recipient
     * @param array{starts_at: string, ends_at: string}|null $previous
     */
    private static function compose(
        array $session,
        array $recipient,
        string $chiave,
        ?array $previous,
        bool $cancelled,
        bool $allegato = true,
    ): Message {
        return Modelli::messaggio(
            $chiave,
            (string) $recipient['email'],
            (string) ($recipient['full_name'] ?? ''),
            self::variables($session, $previous),
            $allegato ? [self::calendarAttachment($session, $recipient, $cancelled)] : [],
            isset($recipient['first_name']) ? (string) $recipient['first_name'] : null
        );
    }

    /**
     * @param array<string, mixed> $session
     * @param array{full_name?: string, email: string} $recipient
     * @return array{filename: string, mimeType: string, content: string}
     */
    private static function calendarAttachment(array $session, array $recipient, bool $cancelled): array
    {
        $uid = Ics::uid((int) $session['id']);
        $sequence = Ics::sequence();
        $starts = new \DateTimeImmutable((string) $session['starts_at']);
        $ends = new \DateTimeImmutable((string) $session['ends_at']);
        $organizer = (string) Settings::get('MAIL_FROM_ADDRESS', 'no-reply@localhost');
        $organizerName = Modelli::nomeMittente();
        $method = $cancelled ? 'CANCEL' : 'REQUEST';
        // Nel calendario la pagina dell'incontro, non il link Meet (06/12).
        $pagina = Url::to('/live/' . (int) $session['id']);

        $content = $cancelled
            ? Ics::cancel(
                $uid,
                $sequence,
                (string) $session['title'],
                $session['description'] !== null ? (string) $session['description'] : null,
                $pagina,
                $starts,
                $ends,
                $organizer,
                $organizerName,
                (string) $recipient['email'],
                (string) ($recipient['full_name'] ?? '')
            )
            : Ics::request(
                $uid,
                $sequence,
                (string) $session['title'],
                $session['description'] !== null ? (string) $session['description'] : null,
                $pagina,
                $starts,
                $ends,
                $organizer,
                $organizerName,
                (string) $recipient['email'],
                (string) ($recipient['full_name'] ?? '')
            );

        return [
            'filename' => $cancelled ? 'annullamento.ics' : 'invito.ics',
            'mimeType' => 'text/calendar; charset=UTF-8; method=' . $method,
            'content' => $content,
        ];
    }
}
