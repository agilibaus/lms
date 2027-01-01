<?php

declare(strict_types=1);

namespace App\Core\Mail;

use App\Core\Privacy;
use App\Core\Settings;

/**
 * Punto unico di invio: sceglie il trasporto in base a `MAIL_TRANSPORT`
 * e compone i messaggi della piattaforma.
 *
 * Trasporti: `smtp` (server esterno), `mail` (funzione mail() di PHP),
 * `log` (salva i messaggi in storage/mail — predefinito, così un'installazione
 * appena fatta non tenta invii verso un server che non esiste).
 */
class Mailer
{
    private static ?Transport $transport = null;

    /**
     * Quanto aspetta un invio «subito» (30/10, Alessandro): oltre, l'email
     * va in coda e la pagina prosegue. Il cron e la prova di invio
     * aspettano i 15 secondi di sempre.
     */
    public const ATTESA_SUBITO = 5;

    public static function transport(): Transport
    {
        if (self::$transport !== null) {
            return self::$transport;
        }

        self::$transport = self::nuovoTrasporto(15);

        return self::$transport;
    }

    /**
     * Il trasporto scelto in `MAIL_TRANSPORT`, con l'attesa data per il
     * server SMTP.
     */
    private static function nuovoTrasporto(int $attesa): Transport
    {
        $from = (string) Settings::get('MAIL_FROM_ADDRESS', 'no-reply@localhost');
        // Senza un nome impostato, le email partono con quello
        // dell'organizzazione (12/10).
        $fromName = Modelli::nomeMittente();

        return match (strtolower((string) Settings::get('MAIL_TRANSPORT', 'log'))) {
            'smtp' => new SmtpTransport(
                (string) Settings::get('MAIL_HOST', 'localhost'),
                (int) Settings::get('MAIL_PORT', '587'),
                (string) Settings::get('MAIL_USERNAME', ''),
                (string) Settings::get('MAIL_PASSWORD', ''),
                strtolower((string) Settings::get('MAIL_ENCRYPTION', 'tls')),
                $from,
                $fromName,
                $attesa
            ),
            'mail' => new NativeMailTransport($from, $fromName),
            default => new LogTransport(__DIR__ . '/../../../storage/mail', $from, $fromName),
        };
    }

    /**
     * Un'email a una persona sola (30/10, strada C): parte subito, con
     * l'attesa breve; se non parte va in coda, e si ritenta dal giro della
     * posta. Non fa mai fallire l'operazione che l'ha generata. Torna true
     * se e' partita subito.
     */
    public static function subitoOInCoda(Message $message): bool
    {
        try {
            (self::$transport ?? self::nuovoTrasporto(self::ATTESA_SUBITO))->send($message);

            return true;
        } catch (MailException $e) {
            error_log('[Mail] in coda dopo un invio non riuscito: ' . $e->getMessage());
            CodaEmail::aggiungi($message, null, $e->getMessage());

            return false;
        }
    }

    /**
     * Sostituisce il trasporto (usato dai test).
     */
    public static function setTransport(?Transport $transport): void
    {
        self::$transport = $transport;
    }

    /**
     * @throws MailException
     */
    public static function send(Message $message): void
    {
        self::transport()->send($message);
    }

    public static function isLogTransport(): bool
    {
        return strtolower((string) Settings::get('MAIL_TRANSPORT', 'log')) === 'log';
    }

    // ---------------------------------------------------------------
    // Messaggi della piattaforma
    //
    // Oggetto e testo stanno in `Modelli` (12/10): qui solo i valori dei
    // segnaposto propri di ogni email. Il nome di chi riceve diventa il solo
    // nome di battesimo, letto dal suo account.
    // ---------------------------------------------------------------

    public static function verification(string $email, string $name, string $link): Message
    {
        return Modelli::messaggio('verifica', $email, $name, ['{link}' => $link]);
    }

    public static function passwordReset(string $email, string $name, string $link): Message
    {
        return Modelli::messaggio('reimposta', $email, $name, ['{link}' => $link]);
    }

    /**
     * Password temporanea generata da un amministratore per un account che
     * esiste gia'.
     *
     * L'unica copia della password e' questa: l'admin la genera ma non la
     * vede, e in piattaforma resta solo la sua impronta.
     */
    public static function temporaryPassword(string $email, string $name, string $password, string $link): Message
    {
        return Modelli::messaggio('password_temporanea', $email, $name, ['{password}' => $password, '{link}' => $link]);
    }

    /**
     * «Il tuo accesso»: a chi riceve un account nuovo, creato da chi
     * amministra o importato da un elenco.
     *
     * NON SI RIUSA `temporaryPassword()`, ed e' la terza volta che questo
     * progetto lo scopre (la creazione dal pannello lo faceva fino al 12/10):
     * quel testo dice «la password precedente non funziona piu'» e «le
     * sessioni aperte sono state chiuse», due frasi vere per un account
     * esistente e **false** per uno appena creato, che una password
     * precedente non ce l'ha mai avuta.
     */
    public static function invite(string $email, string $name, string $password, string $link, bool $studente = false): Message
    {
        // Agli studenti, dopo il testo, la riga fissa con l'informativa
        // privacy (18/11): e' il momento in cui ricevono i loro dati.
        return Modelli::messaggio('accesso', $email, $name, [
            '{email}' => $email,
            '{password}' => $password,
            '{link}' => $link,
        ], [], null, $studente ? Privacy::rigaEmail(Privacy::inVigore()) : '');
    }

    /**
     * Avviso all'utente che la sua password e' cambiata. Non contiene la
     * password: serve solo a far accorgere di un cambio non voluto.
     */
    public static function passwordChanged(string $email, string $name, string $link): Message
    {
        return Modelli::messaggio('password_cambiata', $email, $name, ['{link}' => $link]);
    }

    /**
     * I due avvisi di un account inattivo (01/01/2027, `AccountInattivi`).
     */
    public static function accountInScadenza(string $email, string $name, string $data, string $link, bool $ultimo): Message
    {
        return Modelli::messaggio(
            $ultimo ? 'account_inattivo_ultimo' : 'account_inattivo',
            $email,
            $name,
            ['{data}' => $data, '{link}' => $link]
        );
    }

    public static function enrollmentConfirmed(string $email, string $name, string $courseTitle, string $link): Message
    {
        return Modelli::messaggio('iscrizione_confermata', $email, $name, ['{corso}' => $courseTitle, '{link}' => $link]);
    }

    /**
     * Un modulo a rilascio programmato si e' aperto (§8.7).
     *
     * La manda il comando `bin/rilascio-moduli`, non una richiesta web:
     * nessuno ha premuto niente, e' passata una data.
     */
    public static function moduleUnlocked(
        string $email,
        string $name,
        string $moduleTitle,
        string $courseTitle,
        string $link
    ): Message {
        return Modelli::messaggio('nuovo_modulo', $email, $name, [
            '{corso}' => $courseTitle,
            '{modulo}' => $moduleTitle,
            '{link}' => $link,
        ]);
    }

    /**
     * @param string $message quello che lo studente ha scritto nella
     *                        richiesta; vuoto se non ha scritto niente
     */
    public static function enrollmentRequested(
        string $email,
        string $name,
        string $studentName,
        string $courseTitle,
        string $link,
        string $message = ''
    ): Message {
        $message = trim($message);

        return Modelli::messaggio('richiesta_iscrizione', $email, $name, [
            '{studente}' => $studentName,
            '{corso}' => $courseTitle,
            '{messaggio}' => $message !== '' ? 'Ha scritto: «' . $message . '»' : '',
            '{link}' => $link,
        ]);
    }

    /**
     * Una domanda nuova di uno studente (07/10). Con il testo intero, cosi'
     * si capisce dall'email se e' urgente.
     */
    /** Un pagamento di Stripe che non ha iscritto nessuno, all'Amministratore (06/11). */
    public static function pagamentoNonRiuscito(
        string $email,
        string $name,
        string $courseTitle,
        string $chi,
        string $importo,
        string $motivo,
        string $link
    ): Message {
        return Modelli::messaggio('pagamento_non_riuscito', $email, $name, [
            '{corso}' => $courseTitle,
            '{studente}' => $chi,
            '{importo}' => $importo,
            '{motivo}' => $motivo,
            '{link}' => $link,
        ]);
    }

    public static function newQuestion(
        string $email,
        string $name,
        string $studentName,
        string $courseTitle,
        string $moduleTitle,
        string $question,
        string $link
    ): Message {
        return Modelli::messaggio('nuova_domanda', $email, $name, [
            '{studente}' => $studentName,
            '{corso}' => $courseTitle,
            '{modulo}' => $moduleTitle,
            '{domanda}' => $question,
            '{link}' => $link,
        ]);
    }

    /** Una proposta nuova per la bacheca (17/10), al tutor del gruppo dello studente. */
    public static function boardProposal(
        string $email,
        string $name,
        string $studentName,
        string $courseTitle,
        string $title,
        string $link
    ): Message {
        return Modelli::messaggio('bacheca_proposta', $email, $name, [
            '{studente}' => $studentName,
            '{corso}' => $courseTitle,
            '{titolo}' => $title,
            '{link}' => $link,
        ]);
    }

    /** Un corso in bozza inviato dal supervisore, all'Amministratore (14/11). */
    public static function corsoInviato(string $email, string $name, string $supervisore, string $courseTitle, string $link): Message
    {
        return Modelli::messaggio('corso_inviato', $email, $name, [
            '{supervisore}' => $supervisore,
            '{corso}' => $courseTitle,
            '{link}' => $link,
        ]);
    }

    /** Un corso in bozza ripreso dall'Amministratore, al supervisore (14/11). */
    public static function corsoRipreso(string $email, string $name, string $courseTitle, string $link): Message
    {
        return Modelli::messaggio('corso_ripreso', $email, $name, [
            '{corso}' => $courseTitle,
            '{link}' => $link,
        ]);
    }

    /** Il certificato e' stato emesso (12/10). */
    public static function courseCompleted(string $email, string $name, string $courseTitle, string $link): Message
    {
        return Modelli::messaggio('corso_completato', $email, $name, ['{corso}' => $courseTitle, '{link}' => $link]);
    }

    /** Il corso e' completato e non rilascia l'attestato (31/12): niente link. */
    public static function courseCompletedWithoutCertificate(string $email, string $name, string $courseTitle): Message
    {
        return Modelli::messaggio('corso_completato_senza', $email, $name, ['{corso}' => $courseTitle]);
    }

    /** L'esperto ha pubblicato la risposta alla domanda di uno studente (12/10). */
    public static function questionAnswered(
        string $email,
        string $name,
        string $courseTitle,
        string $question,
        string $answer,
        string $link
    ): Message {
        return Modelli::messaggio('risposta_esperto', $email, $name, [
            '{corso}' => $courseTitle,
            '{domanda}' => $question,
            '{risposta}' => $answer,
            '{link}' => $link,
        ]);
    }

    public static function enrollmentRejected(string $email, string $name, string $courseTitle): Message
    {
        return Modelli::messaggio('richiesta_rifiutata', $email, $name, ['{corso}' => $courseTitle]);
    }
}
