<?php

declare(strict_types=1);

namespace App\Core\Mail;

use App\Core\Ics;
use App\Core\Ricorrenza;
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

        'LIVE_INVITES_SUBJECT' => 'Invito: {titolo} — {numero} incontri dal {data}',
        'LIVE_INVITES_BODY' => <<<'TESTO'
            Ciao {nome},

            ti aspettiamo agli incontri dal vivo "{titolo}".

            Quando:
            {elenco_date}

            {descrizione}

            Il giorno di ogni incontro ricevi un promemoria. Si entra da Sessioni live, da 15 minuti prima dell'inizio:
            {link_sessioni}

            In allegato trovi il file per aggiungere tutti gli incontri al tuo calendario.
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

        'LIVE_UPDATES_SUBJECT' => 'Cambio di orario: {titolo} — {numero} incontri',
        'LIVE_UPDATES_BODY' => <<<'TESTO'
            Ciao {nome},

            {numero} incontri dal vivo "{titolo}" sono stati spostati:

            {elenco_date}

            Si entra sempre da Sessioni live, da 15 minuti prima dell'inizio:
            {link_sessioni}

            In allegato trovi il file con le date nuove per il tuo calendario.
            TESTO,

        'LIVE_CANCELS_SUBJECT' => 'Annullati: {titolo} — {numero} incontri dal {data}',
        'LIVE_CANCELS_BODY' => <<<'TESTO'
            Ciao {nome},

            {numero} incontri dal vivo "{titolo}" sono stati annullati:

            {elenco_date}

            Se li avevi aggiunti al tuo calendario, ricordati di toglierli.

            Ci scusiamo per il cambiamento.
            TESTO,

        'LIVE_CANCEL_SUBJECT' => 'Annullato: {titolo} del {data}',
        'LIVE_CANCEL_BODY' => <<<'TESTO'
            Ciao {nome},

            l'incontro "{titolo}", previsto per il {data} alle {ora_inizio}, è stato annullato.

            Ci scusiamo per il cambiamento.
            TESTO,

        'LIVE_EXIT_SUBJECT' => 'Non sei più fra i partecipanti: {titolo} del {data}',
        'LIVE_EXIT_BODY' => <<<'TESTO'
            Ciao {nome},

            non sei più fra i partecipanti dell'incontro "{titolo}", previsto per il {data} alle {ora_inizio}.

            In allegato trovi il file per toglierlo dal tuo calendario.

            Se pensi che sia un errore, scrivi al tuo tutor.
            TESTO,

        'LIVE_EXITS_SUBJECT' => 'Non sei più fra i partecipanti: {titolo} — {numero} incontri',
        'LIVE_EXITS_BODY' => <<<'TESTO'
            Ciao {nome},

            non sei più fra i partecipanti di questi incontri:

            {elenco_date}

            Se li avevi aggiunti al tuo calendario, ricordati di toglierli.

            Se pensi che sia un errore, scrivi al tuo tutor.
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
     * I segnaposto propri dell'invito a piu' incontri (25/12).
     *
     * @return array<string, string>
     */
    public static function placeholdersPiuIncontri(): array
    {
        return [
            '{titolo}' => 'titolo degli incontri; se sono diversi, i titoli uno dopo l’altro',
            '{numero}' => 'quanti incontri',
            '{data}' => 'data del primo incontro (18/09/2026)',
            '{elenco_date}' => 'le date, una per riga, con gli orari',
            '{descrizione}' => 'descrizione degli incontri, se è la stessa per tutti',
            '{link_sessioni}' => 'la pagina Sessioni live',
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
     * @param array{full_name?: string, first_name?: string, email: string} $recipient
     */
    public static function invite(array $session, array $recipient): Message
    {
        return self::compose($session, $recipient, 'incontro_invito', null, false);
    }

    /**
     * L'invito a piu' incontri in una email sola (25/12, Alessandro): tutte
     * le date, e un file per il calendario che le contiene tutte.
     *
     * @param non-empty-list<array<string, mixed>> $sessions in ordine di data
     * @param array{full_name?: string, first_name?: string, email: string} $recipient
     */
    public static function invites(array $sessions, array $recipient): Message
    {
        return self::piuIncontri('incontro_inviti', $sessions, $recipient, true);
    }

    /**
     * Un incontro spostato insieme ai successivi (29/12, Alessandro): una
     * email sola, per ogni incontro da quando a quando.
     *
     * @param non-empty-list<array<string, mixed>> $sessions gli orari nuovi, in ordine di data
     * @param array{full_name?: string, first_name?: string, email: string} $recipient
     * @param array<int, array{starts_at: string, ends_at: string}> $previous per incontro, gli orari di prima
     */
    public static function changes(array $sessions, array $recipient, array $previous): Message
    {
        return self::piuIncontri('incontro_cambi', $sessions, $recipient, true, $previous);
    }

    /**
     * Un incontro eliminato insieme ai successivi (29/12). Senza allegato: un
     * file di annullamento vale per un evento solo, e uno per data sarebbero
     * fino a sessanta allegati.
     *
     * @param non-empty-list<array<string, mixed>> $sessions in ordine di data
     * @param array{full_name?: string, first_name?: string, email: string} $recipient
     */
    public static function cancellations(array $sessions, array $recipient): Message
    {
        return self::piuIncontri('incontro_annullati', $sessions, $recipient, false);
    }

    /**
     * @param non-empty-list<array<string, mixed>> $sessions
     * @param array{full_name?: string, first_name?: string, email: string} $recipient
     * @param array<int, array{starts_at: string, ends_at: string}> $previous
     */
    private static function piuIncontri(string $chiave, array $sessions, array $recipient, bool $allegato, array $previous = []): Message
    {
        $titoli = array_values(array_unique(array_map(static fn (array $s): string => (string) $s['title'], $sessions)));
        $descrizioni = array_values(array_unique(array_map(static fn (array $s): string => (string) ($s['description'] ?? ''), $sessions)));
        $righe = [];
        $eventi = [];

        foreach ($sessions as $s) {
            $inizio = new \DateTimeImmutable((string) $s['starts_at']);
            $fine = new \DateTimeImmutable((string) $s['ends_at']);
            $prima = $previous[(int) $s['id']]['starts_at'] ?? null;
            $prima = $prima === null ? null : new \DateTimeImmutable($prima);
            $righe[] = '- ' . ($prima === null ? '' : Ricorrenza::nomeGiorno((int) $prima->format('N')) . ' ' . $prima->format('d/m/Y')
                    . ' alle ' . $prima->format('H:i') . ' → ')
                . Ricorrenza::nomeGiorno((int) $inizio->format('N')) . ' ' . $inizio->format('d/m/Y')
                . ', dalle ' . $inizio->format('H:i') . ' alle ' . $fine->format('H:i')
                . (count($titoli) > 1 ? ': ' . $s['title'] : '');
            $eventi[] = [
                // Lo stesso identificativo dell'invito singolo: un cambio di
                // orario aggiorna quell'incontro, non ne aggiunge un altro.
                'uid' => Ics::uid((int) $s['id']),
                'titolo' => (string) $s['title'],
                'inizio' => $inizio,
                'fine' => $fine,
                'descrizione' => (string) ($s['description'] ?? ''),
                'luogo' => Url::to('/live/' . (int) $s['id']),
            ];
        }

        return Modelli::messaggio(
            $chiave,
            (string) $recipient['email'],
            (string) ($recipient['full_name'] ?? ''),
            [
                '{titolo}' => implode(', ', array_slice($titoli, 0, 3)) . (count($titoli) > 3 ? ' e altri' : ''),
                '{numero}' => (string) count($sessions),
                '{data}' => (new \DateTimeImmutable((string) $sessions[0]['starts_at']))->format('d/m/Y'),
                '{elenco_date}' => implode("\n", $righe),
                '{descrizione}' => count($descrizioni) === 1 ? $descrizioni[0] : '',
                '{link_sessioni}' => Url::to('/live'),
            ],
            !$allegato ? [] : [[
                'filename' => 'incontri.ics',
                // PUBLISH e non REQUEST: un invito a cui rispondere vale per
                // un evento solo.
                'mimeType' => 'text/calendar; charset=UTF-8; method=PUBLISH',
                'content' => Ics::publish($eventi, null),
            ]],
            isset($recipient['first_name']) ? (string) $recipient['first_name'] : null
        );
    }

    /**
     * @param array<string, mixed> $session
     * @param array{full_name?: string, first_name?: string, email: string} $recipient
     * @param array{starts_at: string, ends_at: string} $previous
     */
    public static function change(array $session, array $recipient, array $previous): Message
    {
        return self::compose($session, $recipient, 'incontro_cambio', $previous, false);
    }

    /**
     * @param array<string, mixed> $session
     * @param array{full_name?: string, first_name?: string, email: string} $recipient
     */
    public static function cancellation(array $session, array $recipient): Message
    {
        return self::compose($session, $recipient, 'incontro_annullato', null, true);
    }

    /**
     * Lo studente non e' piu' fra i partecipanti (01/01/2027). L'allegato e'
     * quello dell'annullamento: toglie l'incontro dal suo calendario.
     *
     * @param array<string, mixed> $session
     * @param array{full_name?: string, first_name?: string, email: string} $recipient
     */
    public static function exit(array $session, array $recipient): Message
    {
        return self::compose($session, $recipient, 'incontro_uscita', null, true);
    }

    /**
     * Lo stesso per piu' incontri, senza allegato come `cancellations()`.
     *
     * @param non-empty-list<array<string, mixed>> $sessions in ordine di data
     * @param array{full_name?: string, first_name?: string, email: string} $recipient
     */
    public static function exits(array $sessions, array $recipient): Message
    {
        return self::piuIncontri('incontro_uscite', $sessions, $recipient, false);
    }

    /**
     * Il promemoria del giorno, sette ore prima (12/10): lo manda
     * `bin/avvisi`. Senza allegato: il calendario l'ha gia' avuto con
     * l'invito.
     *
     * @param array<string, mixed> $session
     * @param array{full_name?: string, first_name?: string, email: string} $recipient
     */
    public static function reminder(array $session, array $recipient): Message
    {
        return self::compose($session, $recipient, 'incontro_promemoria', null, false, false);
    }

    // ---------------------------------------------------------------

    /**
     * @param array<string, mixed> $session
     * @param array{full_name?: string, first_name?: string, email: string} $recipient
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
     * @param array{full_name?: string, first_name?: string, email: string} $recipient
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
