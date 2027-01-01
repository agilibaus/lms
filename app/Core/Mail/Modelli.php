<?php

declare(strict_types=1);

namespace App\Core\Mail;

use App\Core\Database;
use App\Core\Marchio;
use App\Core\Privacy;
use App\Core\Settings;

/**
 * Le email della piattaforma, in un elenco solo (12/10, Alessandro).
 *
 * Nessun testo e' scritto nel codice delle pagine: ogni email e' una voce di
 * `elenco()`, con il testo predefinito, i segnaposto che puo' usare e quelli
 * che non possono mancare. Da qui escono sia i messaggi sia la pagina del
 * pannello Impostazioni › Messaggi email, che si costruisce da sola: un'email nuova e'
 * una voce in piu'.
 *
 * LE REGOLE
 *   - Oggetto e testo stanno in `settings`; **un campo vuoto vale il testo
 *     predefinito**, come per gli incontri dal vivo (le cui chiavi `LIVE_*`
 *     restano quelle di prima, con i testi gia' salvati).
 *   - **Segnaposto comuni** a tutte: `{nome}` (il solo nome di chi riceve),
 *     `{organizzazione}`, `{piattaforma}`, `{contatto}`.
 *   - **`{piattaforma}` e' il nome mostrato** in Impostazioni › Aspetto
 *     (`Marchio::nome()`, «Pistacchio LMS» finche' e' vuoto, 06/12). Resta
 *     disponibile, ma i testi predefiniti non lo usano piu': nominano
 *     l'organizzazione, che si imposta dal pannello e nel codice non c'e'
 *     (un test lo controlla).
 *   - In fondo a ogni email si aggiunge la **chiusura**, una per tutte.
 *   - Un segnaposto sconosciuto resta scritto com'e': un errore di battitura
 *     si vede nella prova invece di sparire. Il pannello lo segnala.
 *   - **I segnaposto obbligatori** non possono mancare nel testo salvato: un
 *     invito senza `{password}` lascerebbe una persona senza modo di entrare.
 *   - I testi sono senza genere: la piattaforma non sa se chi legge e' donna
 *     o uomo (come il saluto dopo l'accesso).
 */
final class Modelli
{
    /** Il nome del programma, dove si parla del programma (la prova di invio). */
    public const PIATTAFORMA = 'Pistacchio LMS';

    /** Quanto puo' essere lungo il testo di un'email, segnaposto compresi. */
    public const MAX_TESTO = 1000;

    /** Quanto puo' essere lunga la chiusura comune. */
    public const MAX_CHIUSURA = 500;

    /** Le chiavi dei dati comuni, nella pagina Messaggi email. */
    public const ORGANIZZAZIONE = 'ORGANIZZAZIONE_NOME';
    public const RISPONDI_A = 'MAIL_REPLY_TO';
    public const CHIUSURA = 'EMAIL_CHIUSURA';

    public const CHIUSURA_PREDEFINITA = "A presto,\n{organizzazione}\n\n"
        . "Messaggio automatico: per qualsiasi domanda scrivi a {contatto}.";

    /** I gruppi della pagina, nell'ordine in cui compaiono. */
    public const GRUPPI = [
        'account' => 'Account e accesso',
        'iscrizioni' => 'Iscrizioni',
        'corso' => 'Corso',
        'incontri' => 'Incontri dal vivo',
    ];

    /** @var array<string, string> nome di battesimo per indirizzo, letto una volta */
    private static array $nomi = [];

    /**
     * I segnaposto comuni a tutte le email, con la spiegazione del pannello.
     *
     * @return array<string, string>
     */
    public static function segnapostoComuni(): array
    {
        return [
            '{nome}' => 'il nome di chi riceve l’email (solo il nome, non il cognome)',
            '{organizzazione}' => 'il nome dell’organizzazione, impostato qui sopra',
            '{piattaforma}' => 'il nome impostato in Impostazioni › Aspetto, «' . Marchio::nome() . '»',
            '{contatto}' => 'l’indirizzo «Rispondi a» impostato qui sopra',
        ];
    }

    /**
     * L'elenco delle email.
     *
     * @return array<string, array{gruppo: string, titolo: string, quando: string, oggetto: string, testo: string,
     *     predefinito: array{0: string, 1: string}, segnaposto: array<string, string>, obbligatori: list<string>,
     *     esempio: array<string, string>}>
     */
    public static function elenco(): array
    {
        $link = '{link}';
        $esempioLink = 'https://esempio.invalid/…';

        $incontri = LiveSessionMail::placeholders();
        $incontriSenzaCambio = array_filter(
            $incontri,
            static fn (string $s): bool => !str_ends_with($s, '_precedente}'),
            ARRAY_FILTER_USE_KEY
        );
        $esempioIncontro = [
            '{titolo}' => 'Incontro di metà corso', '{descrizione}' => 'Parleremo delle prime settimane.',
            '{data}' => '18/09/2026', '{ora_inizio}' => '18:30', '{ora_fine}' => '20:00',
            '{link_sessione}' => $esempioLink, LiveSessionMail::LINK_MEET => $esempioLink,
            '{corso}' => 'Il corso di esempio', '{modulo}' => 'Primo modulo', '{gruppo}' => 'Gruppo del martedì',
            '{data_precedente}' => '11/09/2026', '{ora_inizio_precedente}' => '17:00', '{ora_fine_precedente}' => '18:30',
        ];

        return [
            'verifica' => [
                'gruppo' => 'account',
                'titolo' => 'Conferma dell’indirizzo email',
                'quando' => 'Alla registrazione dalla pagina pubblica, a chi si registra.',
                'oggetto' => 'EMAIL_VERIFICA_OGGETTO',
                'testo' => 'EMAIL_VERIFICA_TESTO',
                'predefinito' => [
                    'Conferma il tuo indirizzo email',
                    "Ciao {nome},\n\n"
                    . "per completare la registrazione ai corsi online di {organizzazione} conferma il tuo "
                    . "indirizzo email aprendo questo link:\n\n"
                    . "{link}\n\n"
                    . "Il link resta valido 24 ore. Se la registrazione non l'hai chiesta tu, ignora questo "
                    . "messaggio: senza conferma l'account non viene attivato.",
                ],
                'segnaposto' => [$link => 'il collegamento che conferma l’indirizzo'],
                'obbligatori' => [$link],
                'esempio' => [$link => $esempioLink],
            ],
            'reimposta' => [
                'gruppo' => 'account',
                'titolo' => 'Reimposta la password',
                'quando' => 'Da «Password dimenticata», a chi la chiede.',
                'oggetto' => 'EMAIL_REIMPOSTA_OGGETTO',
                'testo' => 'EMAIL_REIMPOSTA_TESTO',
                'predefinito' => [
                    'Reimposta la password',
                    "Ciao {nome},\n\n"
                    . "è arrivata una richiesta di reimpostare la password del tuo account per i corsi online "
                    . "di {organizzazione}.\n"
                    . "Puoi farlo da qui:\n\n"
                    . "{link}\n\n"
                    . "Il link vale un'ora e si può usare una volta sola. Se la richiesta non l'hai fatta tu, "
                    . "non serve fare niente: la password attuale resta valida.",
                ],
                'segnaposto' => [$link => 'il collegamento per scegliere la password nuova'],
                'obbligatori' => [$link],
                'esempio' => [$link => $esempioLink],
            ],
            'password_temporanea' => [
                'gruppo' => 'account',
                'titolo' => 'Password temporanea',
                'quando' => 'Quando chi amministra genera una password temporanea per un account che esiste già.',
                'oggetto' => 'EMAIL_TEMPORANEA_OGGETTO',
                'testo' => 'EMAIL_TEMPORANEA_TESTO',
                'predefinito' => [
                    'Una password temporanea per il tuo account',
                    "Ciao {nome},\n\n"
                    . "chi amministra i corsi online di {organizzazione} ha generato una password temporanea per "
                    . "il tuo account. La password precedente non funziona più, e le sessioni aperte sono state "
                    . "chiuse.\n\n"
                    . "Password temporanea: {password}\n\n"
                    . "Entra da qui:\n"
                    . "{link}\n\n"
                    . "Al primo accesso ti verrà chiesto di sceglierne una tua.",
                ],
                'segnaposto' => ['{password}' => 'la password temporanea', $link => 'la pagina di accesso'],
                'obbligatori' => ['{password}', $link],
                'esempio' => ['{password}' => 'Esempio2345678', $link => $esempioLink],
            ],
            'accesso' => [
                'gruppo' => 'account',
                'titolo' => 'Il tuo accesso',
                'quando' => 'A chi riceve un account nuovo: creato da chi amministra, o importato da un file '
                    . '(in questo caso parte con gli inviti a scaglioni).',
                'oggetto' => 'EMAIL_ACCESSO_OGGETTO',
                'testo' => 'EMAIL_ACCESSO_TESTO',
                'predefinito' => [
                    'Il tuo accesso ai corsi online di {organizzazione}',
                    "Ciao {nome},\n\n"
                    . "{organizzazione} ha creato per te un account sulla piattaforma dei suoi corsi online.\n\n"
                    . "Email con cui entrare: {email}\n"
                    . "Password provvisoria: {password}\n\n"
                    . "Entra da qui:\n"
                    . "{link}\n\n"
                    . "Al primo accesso ti verrà chiesto di scegliere una password nuova.",
                ],
                'segnaposto' => [
                    '{email}' => 'l’indirizzo con cui entrare',
                    '{password}' => 'la password provvisoria',
                    $link => 'la pagina di accesso',
                ],
                'obbligatori' => ['{password}', $link],
                'esempio' => ['{email}' => 'nome@esempio.invalid', '{password}' => 'Esempio2345678', $link => $esempioLink],
            ],
            'password_cambiata' => [
                'gruppo' => 'account',
                'titolo' => 'La password è stata cambiata',
                'quando' => 'Quando una persona cambia la propria password: dal profilo, al primo accesso o da «Password dimenticata».',
                'oggetto' => 'EMAIL_CAMBIATA_OGGETTO',
                'testo' => 'EMAIL_CAMBIATA_TESTO',
                'predefinito' => [
                    'La password del tuo account è stata cambiata',
                    "Ciao {nome},\n\n"
                    . "la password del tuo account per i corsi online di {organizzazione} è appena stata cambiata, "
                    . "e le altre sessioni aperte sono state chiuse.\n\n"
                    . "Se il cambio l'hai fatto tu, non serve fare niente.\n\n"
                    . "Altrimenti qualcuno conosce la tua password: reimpostala subito da «Password dimenticata» "
                    . "nella pagina di accesso, e scrivi a {contatto}.\n\n"
                    . "{link}",
                ],
                'segnaposto' => [$link => 'la pagina di accesso'],
                'obbligatori' => [],
                'esempio' => [$link => $esempioLink],
            ],
            'account_inattivo' => [
                'gruppo' => 'account',
                'titolo' => 'Account inattivo, primo avviso',
                'quando' => 'Allo studente che non accede da quasi 24 mesi, 30 giorni prima della cancellazione dell’account. Solo con la cancellazione automatica accesa in Impostazioni › Privacy.',
                'oggetto' => 'EMAIL_INATTIVO_OGGETTO',
                'testo' => 'EMAIL_INATTIVO_TESTO',
                'predefinito' => [
                    'Il tuo account verrà cancellato il {data}',
                    "Ciao {nome},\n\n"
                    . "al tuo account per i corsi online di {organizzazione} non risultano accessi da quasi 24 mesi. "
                    . "Il {data} verrà cancellato, con i corsi seguiti, i risultati e gli attestati.\n\n"
                    . "Se vuoi conservarlo, basta accedere prima di quella data:\n\n"
                    . "{link}\n\n"
                    . "Se non ricordi la password, puoi sceglierne una nuova da «Password dimenticata».\n\n"
                    . "Se l'account non ti serve più, non devi fare niente.",
                ],
                'segnaposto' => ['{data}' => 'il giorno della cancellazione', $link => 'la pagina di accesso'],
                'obbligatori' => ['{data}', $link],
                'esempio' => ['{data}' => '31/01/2027', $link => $esempioLink],
            ],
            'account_inattivo_ultimo' => [
                'gruppo' => 'account',
                'titolo' => 'Account inattivo, ultimo avviso',
                'quando' => '7 giorni prima della cancellazione dell’account, se dopo il primo avviso lo studente non ha fatto accesso.',
                'oggetto' => 'EMAIL_INATTIVO_ULTIMO_OGGETTO',
                'testo' => 'EMAIL_INATTIVO_ULTIMO_TESTO',
                'predefinito' => [
                    'Ultimo avviso: il tuo account verrà cancellato il {data}',
                    "Ciao {nome},\n\n"
                    . "il {data} il tuo account per i corsi online di {organizzazione} verrà cancellato, con i corsi "
                    . "seguiti, i risultati e gli attestati. Dopo non sarà possibile recuperarli.\n\n"
                    . "Per conservarlo basta accedere prima di quella data:\n\n"
                    . "{link}\n\n"
                    . "Se non ricordi la password, puoi sceglierne una nuova da «Password dimenticata».\n\n"
                    . "Se l'account non ti serve più, non devi fare niente.",
                ],
                'segnaposto' => ['{data}' => 'il giorno della cancellazione', $link => 'la pagina di accesso'],
                'obbligatori' => ['{data}', $link],
                'esempio' => ['{data}' => '31/01/2027', $link => $esempioLink],
            ],
            'iscrizione_confermata' => [
                'gruppo' => 'iscrizioni',
                'titolo' => 'Iscrizione confermata',
                'quando' => 'A chi si iscrive da solo dal catalogo o vede approvata la sua richiesta, subito. A chi viene iscritto '
                    . 'dallo staff, a mano o con un gruppo, entro un quarto d’ora (a scaglioni). Non a chi aspetta ancora l’invito.',
                'oggetto' => 'EMAIL_ISCRIZIONE_OGGETTO',
                'testo' => 'EMAIL_ISCRIZIONE_TESTO',
                'predefinito' => [
                    'Iscrizione confermata: {corso}',
                    "Ciao {nome},\n\n"
                    . "la tua iscrizione al corso «{corso}» è confermata. Puoi iniziare da qui:\n\n"
                    . "{link}",
                ],
                'segnaposto' => ['{corso}' => 'il titolo del corso', $link => 'la pagina del corso'],
                'obbligatori' => [$link],
                'esempio' => ['{corso}' => 'Il corso di esempio', $link => $esempioLink],
            ],
            'richiesta_iscrizione' => [
                'gruppo' => 'iscrizioni',
                'titolo' => 'Richiesta di iscrizione',
                'quando' => 'Quando uno studente chiede di iscriversi a un corso «su richiesta»: all’Amministratore, '
                    . 'che è chi può approvare.',
                'oggetto' => 'EMAIL_RICHIESTA_OGGETTO',
                'testo' => 'EMAIL_RICHIESTA_TESTO',
                'predefinito' => [
                    'Richiesta di iscrizione: {corso}',
                    "Ciao {nome},\n\n"
                    . "{studente} chiede di iscriversi al corso «{corso}».\n\n"
                    . "{messaggio}\n\n"
                    . "Puoi approvare o rifiutare la richiesta qui:\n"
                    . "{link}",
                ],
                'segnaposto' => [
                    '{studente}' => 'nome e cognome di chi chiede',
                    '{corso}' => 'il titolo del corso',
                    '{messaggio}' => 'quello che lo studente ha scritto, se ha scritto qualcosa (preceduto da «Ha scritto:»)',
                    $link => 'la pagina del corso dove si approva o si rifiuta',
                ],
                'obbligatori' => [$link],
                'esempio' => [
                    '{studente}' => 'Anna Rossi', '{corso}' => 'Il corso di esempio',
                    '{messaggio}' => 'Ha scritto: «Vorrei partecipare insieme a mio marito.»', $link => $esempioLink,
                ],
            ],
            'richiesta_rifiutata' => [
                'gruppo' => 'iscrizioni',
                'titolo' => 'Richiesta non accolta',
                'quando' => 'Allo studente, quando la sua richiesta di iscrizione viene rifiutata.',
                'oggetto' => 'EMAIL_RIFIUTATA_OGGETTO',
                'testo' => 'EMAIL_RIFIUTATA_TESTO',
                'predefinito' => [
                    'Richiesta di iscrizione non accolta: {corso}',
                    "Ciao {nome},\n\n"
                    . "la tua richiesta di iscrizione al corso «{corso}» non è stata accolta. Per saperne di più "
                    . "puoi scrivere a {contatto}.",
                ],
                'segnaposto' => ['{corso}' => 'il titolo del corso'],
                'obbligatori' => [],
                'esempio' => ['{corso}' => 'Il corso di esempio'],
            ],
            'nuovo_modulo' => [
                'gruppo' => 'corso',
                'titolo' => 'Nuovo modulo disponibile',
                'quando' => 'Quando si apre un modulo con una data di apertura (comando pianificato): agli studenti attivi iscritti '
                    . 'prima dell’apertura, non a chi ha il modulo ancora chiuso da un questionario. '
                    . 'A chi è importato da un file arriva dopo «Il tuo accesso».',
                'oggetto' => 'EMAIL_MODULO_OGGETTO',
                'testo' => 'EMAIL_MODULO_TESTO',
                'predefinito' => [
                    'Nuovo modulo disponibile: {modulo}',
                    "Ciao {nome},\n\n"
                    . "nel corso «{corso}» si è aperto il modulo «{modulo}». Puoi cominciarlo da qui:\n\n"
                    . "{link}\n\n"
                    . "Buono studio!",
                ],
                'segnaposto' => ['{corso}' => 'il titolo del corso', '{modulo}' => 'il titolo del modulo', $link => 'il modulo nella pagina del corso'],
                'obbligatori' => [$link],
                'esempio' => ['{corso}' => 'Il corso di esempio', '{modulo}' => 'Secondo modulo', $link => $esempioLink],
            ],
            'corso_completato' => [
                'gruppo' => 'corso',
                'titolo' => 'Corso completato',
                'quando' => 'Quando si emette l’attestato di un corso: da solo, quando lo studente completa '
                    . 'il corso, o a mano dallo staff.',
                'oggetto' => 'EMAIL_COMPLETATO_OGGETTO',
                'testo' => 'EMAIL_COMPLETATO_TESTO',
                'predefinito' => [
                    'Corso completato: {corso}',
                    "Ciao {nome},\n\n"
                    . "hai completato il corso «{corso}». Complimenti per il percorso fatto!\n\n"
                    . "Il tuo attestato è pronto, puoi scaricarlo da qui:\n"
                    . "{link}",
                ],
                'segnaposto' => ['{corso}' => 'il titolo del corso', $link => 'lo scaricamento dell’attestato'],
                'obbligatori' => [$link],
                'esempio' => ['{corso}' => 'Il corso di esempio', $link => $esempioLink],
            ],
            'corso_completato_senza' => [
                'gruppo' => 'corso',
                'titolo' => 'Corso completato, senza attestato',
                'quando' => 'Quando lo studente completa un corso che non rilascia l’attestato.',
                'oggetto' => 'EMAIL_COMPLETATO_SENZA_OGGETTO',
                'testo' => 'EMAIL_COMPLETATO_SENZA_TESTO',
                'predefinito' => [
                    'Corso completato: {corso}',
                    "Ciao {nome},\n\n"
                    . 'hai completato il corso «{corso}». Complimenti per il percorso fatto!',
                ],
                'segnaposto' => ['{corso}' => 'il titolo del corso'],
                'obbligatori' => [],
                'esempio' => ['{corso}' => 'Il corso di esempio'],
            ],
            'risposta_esperto' => [
                'gruppo' => 'corso',
                'titolo' => 'La tua domanda ha una risposta',
                'quando' => 'Allo studente che ha fatto la domanda, quando l’esperto la pubblica con la risposta.',
                'oggetto' => 'EMAIL_RISPOSTA_OGGETTO',
                'testo' => 'EMAIL_RISPOSTA_TESTO',
                'predefinito' => [
                    'La tua domanda ha una risposta: {corso}',
                    "Ciao {nome},\n\n"
                    . "l'esperto ha risposto alla domanda che hai fatto nel corso «{corso}».\n\n"
                    . "La tua domanda:\n"
                    . "{domanda}\n\n"
                    . "La risposta:\n"
                    . "{risposta}\n\n"
                    . "Domanda e risposta sono ora fra le domande e risposte del corso:\n"
                    . "{link}",
                ],
                'segnaposto' => [
                    '{corso}' => 'il titolo del corso',
                    '{domanda}' => 'la domanda, come è stata pubblicata',
                    '{risposta}' => 'la risposta dell’esperto',
                    $link => 'le domande e risposte del corso',
                ],
                'obbligatori' => [$link],
                'esempio' => [
                    '{corso}' => 'Il corso di esempio',
                    '{domanda}' => 'Come si fa la pratica del mattino se i figli sono già svegli?',
                    '{risposta}' => 'Si può spostare alla sera: conta la regolarità, non l’orario.',
                    $link => $esempioLink,
                ],
            ],
            'nuova_domanda' => [
                'gruppo' => 'corso',
                'titolo' => 'Nuova domanda all’esperto',
                'quando' => 'All’Amministratore, quando uno studente fa una domanda all’esperto.',
                'oggetto' => 'EMAIL_DOMANDA_OGGETTO',
                'testo' => 'EMAIL_DOMANDA_TESTO',
                'predefinito' => [
                    'Nuova domanda: {corso}',
                    "Ciao {nome},\n\n"
                    . "{studente} ha fatto una domanda all'esperto nel corso «{corso}» ({modulo}):\n\n"
                    . "{domanda}\n\n"
                    . "Puoi rispondere e pubblicarla, o scartarla, qui:\n"
                    . "{link}",
                ],
                'segnaposto' => [
                    '{studente}' => 'nome e cognome di chi chiede',
                    '{corso}' => 'il titolo del corso',
                    '{modulo}' => 'il titolo del modulo, o «il corso in generale»',
                    '{domanda}' => 'il testo della domanda',
                    $link => 'la pagina «Domande»',
                ],
                'obbligatori' => [$link],
                'esempio' => [
                    '{studente}' => 'Anna Rossi', '{corso}' => 'Il corso di esempio', '{modulo}' => 'Primo modulo',
                    '{domanda}' => 'Come si fa la pratica del mattino se i figli sono già svegli?', $link => $esempioLink,
                ],
            ],
            'bacheca_proposta' => [
                'gruppo' => 'corso',
                'titolo' => 'Nuova proposta per la bacheca',
                'quando' => 'Al tutor del gruppo, quando uno studente propone una risorsa per la bacheca del corso; '
                    . 'se lo studente non ha un tutor nel corso, all’Amministratore.',
                'oggetto' => 'EMAIL_BACHECA_OGGETTO',
                'testo' => 'EMAIL_BACHECA_TESTO',
                'predefinito' => [
                    'Nuova proposta per la bacheca: {corso}',
                    "Ciao {nome},\n\n"
                    . "{studente} ha proposto una risorsa per la bacheca del corso «{corso}»:\n\n"
                    . "{titolo}\n\n"
                    . "Puoi correggerla e pubblicarla, o non pubblicarla, qui:\n"
                    . "{link}",
                ],
                'segnaposto' => [
                    '{studente}' => 'nome e cognome di chi propone',
                    '{corso}' => 'il titolo del corso',
                    '{titolo}' => 'il titolo della risorsa proposta',
                    $link => 'la pagina delle proposte da valutare',
                ],
                'obbligatori' => [$link],
                'esempio' => [
                    '{studente}' => 'Anna Rossi', '{corso}' => 'Il corso di esempio',
                    '{titolo}' => 'Un’app per dividere le faccende di casa', $link => $esempioLink,
                ],
            ],
            // Il passaggio della bozza dal supervisore all'Amministratore (14/11).
            'corso_inviato' => [
                'gruppo' => 'corso',
                'titolo' => 'Corso inviato all’Amministratore',
                'quando' => 'All’Amministratore, quando il supervisore gli invia un corso in bozza: da quel momento '
                    . 'lo modifica l’Amministratore, e il supervisore lo legge soltanto.',
                'oggetto' => 'EMAIL_CORSO_INVIATO_OGGETTO',
                'testo' => 'EMAIL_CORSO_INVIATO_TESTO',
                'predefinito' => [
                    'Corso inviato: {corso}',
                    "Ciao {nome},\n\n"
                    . "{supervisore} ti ha inviato il corso in bozza «{corso}».\n\n"
                    . "Da adesso lo modifichi tu, e lo pubblichi quando è pronto:\n"
                    . "{link}",
                ],
                'segnaposto' => [
                    '{supervisore}' => 'nome e cognome del supervisore',
                    '{corso}' => 'il titolo del corso',
                    $link => 'la scheda del corso',
                ],
                'obbligatori' => [$link],
                'esempio' => ['{supervisore}' => 'Giulia Bianchi', '{corso}' => 'Il corso di esempio', $link => $esempioLink],
            ],
            'corso_ripreso' => [
                'gruppo' => 'corso',
                'titolo' => 'Corso ripreso dall’Amministratore',
                'quando' => 'Al supervisore che ha creato un corso in bozza, quando l’Amministratore lo riprende prima '
                    . 'che glielo invii: da quel momento il supervisore lo legge soltanto.',
                'oggetto' => 'EMAIL_CORSO_RIPRESO_OGGETTO',
                'testo' => 'EMAIL_CORSO_RIPRESO_TESTO',
                'predefinito' => [
                    'Corso ripreso dall’Amministratore: {corso}',
                    "Ciao {nome},\n\n"
                    . "l’Amministratore ha ripreso il corso in bozza «{corso}»: da adesso lo modifica lui, "
                    . "e tu lo puoi leggere.\n\n"
                    . "{link}",
                ],
                'segnaposto' => [
                    '{corso}' => 'il titolo del corso',
                    $link => 'la scheda del corso',
                ],
                'obbligatori' => [],
                'esempio' => ['{corso}' => 'Il corso di esempio', $link => $esempioLink],
            ],
            'pagamento_non_riuscito' => [
                'gruppo' => 'iscrizioni',
                'titolo' => 'Pagamento da controllare',
                'quando' => 'All’Amministratore, quando arriva da Stripe un pagamento che non iscrive nessuno '
                    . '(studente o corso non riconosciuti, importo diverso, iscrizione che c’era già).',
                'oggetto' => 'EMAIL_PAGAMENTO_OGGETTO',
                'testo' => 'EMAIL_PAGAMENTO_TESTO',
                'predefinito' => [
                    'Pagamento da controllare: {corso}',
                    "Ciao {nome},\n\n"
                    . "è arrivato da Stripe un pagamento che non ha iscritto nessuno.\n\n"
                    . "Corso: {corso}\n"
                    . "Chi ha pagato: {studente}\n"
                    . "Importo: {importo}\n"
                    . "Motivo: {motivo}\n\n"
                    . "Lo studente va iscritto a mano, o il pagamento rimborsato su Stripe. I pagamenti ricevuti sono qui:\n"
                    . "{link}",
                ],
                'segnaposto' => [
                    '{corso}' => 'il titolo del corso, o «non riconosciuto»',
                    '{studente}' => 'nome e cognome, o l’email scritta su Stripe',
                    '{importo}' => 'quanto è stato pagato',
                    '{motivo}' => 'perché il pagamento non ha iscritto nessuno',
                    $link => 'la pagina Pagamenti',
                ],
                'obbligatori' => [$link],
                'esempio' => [
                    '{corso}' => 'Il corso di esempio', '{studente}' => 'anna.rossi@esempio.invalid', '{importo}' => '49,00 €',
                    '{motivo}' => 'Studente non riconosciuto: il pagamento non è partito da Pistacchio LMS.', $link => $esempioLink,
                ],
            ],
            'incontro_invito' => [
                'gruppo' => 'incontri',
                'titolo' => 'Invito all’incontro',
                'quando' => 'Quando crei l’incontro, e entro ' . CodaEmail::MINUTI_DEL_GIRO . ' minuti a chi entra nel gruppo o nel corso dopo. '
                    . 'A chi è importato da un file arriva dopo «Il tuo accesso». Ha allegato il file per il calendario.',
                'oggetto' => 'LIVE_INVITE_SUBJECT',
                'testo' => 'LIVE_INVITE_BODY',
                'predefinito' => [LiveSessionMail::DEFAULTS['LIVE_INVITE_SUBJECT'], LiveSessionMail::DEFAULTS['LIVE_INVITE_BODY']],
                'segnaposto' => $incontri,
                'obbligatori' => [],
                'esempio' => $esempioIncontro,
            ],
            'incontro_inviti' => [
                'gruppo' => 'incontri',
                'titolo' => 'Invito a più incontri',
                'quando' => 'Al posto dell’invito singolo, quando gli inviti da mandare a una persona sono più di uno: '
                    . 'un incontro che si ripete, o chi entra nel gruppo o nel corso con più incontri in programma. '
                    . 'A chi è importato da un file arriva dopo «Il tuo accesso». '
                    . 'Ha allegato il file per il calendario con tutte le date.',
                'oggetto' => 'LIVE_INVITES_SUBJECT',
                'testo' => 'LIVE_INVITES_BODY',
                'predefinito' => [LiveSessionMail::DEFAULTS['LIVE_INVITES_SUBJECT'], LiveSessionMail::DEFAULTS['LIVE_INVITES_BODY']],
                'segnaposto' => LiveSessionMail::placeholdersPiuIncontri(),
                'obbligatori' => [],
                'esempio' => [
                    '{titolo}' => 'Incontro del giovedì', '{numero}' => '3', '{data}' => '14/01/2027',
                    '{elenco_date}' => "- giovedì 14/01/2027, dalle 20:30 alle 22:00\n"
                        . "- giovedì 21/01/2027, dalle 20:30 alle 22:00\n"
                        . '- giovedì 28/01/2027, dalle 20:30 alle 22:00',
                    '{descrizione}' => 'Parleremo delle prime settimane.', '{link_sessioni}' => $esempioLink,
                ],
            ],
            'incontro_promemoria' => [
                'gruppo' => 'incontri',
                'titolo' => 'Promemoria dell’incontro',
                'quando' => 'Il giorno dell’incontro, sette ore prima dell’inizio, a chi ha ricevuto l’invito. Senza allegato.',
                'oggetto' => 'EMAIL_PROMEMORIA_OGGETTO',
                'testo' => 'EMAIL_PROMEMORIA_TESTO',
                'predefinito' => [
                    'Oggi alle {ora_inizio}: {titolo}',
                    "Ciao {nome},\n\n"
                    . "oggi c'è l'incontro dal vivo «{titolo}», dalle {ora_inizio} alle {ora_fine}.\n\n"
                    . "Si entra dalla pagina dell'incontro, da 15 minuti prima dell'inizio:\n"
                    . "{link_sessione}",
                ],
                'segnaposto' => $incontriSenzaCambio,
                'obbligatori' => [],
                'esempio' => $esempioIncontro,
            ],
            'incontro_cambio' => [
                'gruppo' => 'incontri',
                'titolo' => 'Cambio di orario',
                'quando' => 'Quando salvi un incontro non concluso con data o ora diverse da prima, '
                    . 'a chi ha ricevuto l’invito. '
                    . 'Ha allegato il file aggiornato per il calendario.',
                'oggetto' => 'LIVE_UPDATE_SUBJECT',
                'testo' => 'LIVE_UPDATE_BODY',
                'predefinito' => [LiveSessionMail::DEFAULTS['LIVE_UPDATE_SUBJECT'], LiveSessionMail::DEFAULTS['LIVE_UPDATE_BODY']],
                'segnaposto' => $incontri,
                'obbligatori' => [],
                'esempio' => $esempioIncontro,
            ],
            'incontro_cambi' => [
                'gruppo' => 'incontri',
                'titolo' => 'Cambio di orario di più incontri',
                'quando' => 'Quando sposti un incontro insieme ai successivi: una sola email con tutte le date, a chi ha ricevuto '
                    . 'gli inviti. Ha allegato il file aggiornato per il calendario.',
                'oggetto' => 'LIVE_UPDATES_SUBJECT',
                'testo' => 'LIVE_UPDATES_BODY',
                'predefinito' => [LiveSessionMail::DEFAULTS['LIVE_UPDATES_SUBJECT'], LiveSessionMail::DEFAULTS['LIVE_UPDATES_BODY']],
                'segnaposto' => LiveSessionMail::placeholdersPiuIncontri(),
                'obbligatori' => [],
                'esempio' => [
                    '{titolo}' => 'Incontro del giovedì', '{numero}' => '2', '{data}' => '15/01/2027',
                    '{elenco_date}' => "- giovedì 14/01/2027 alle 20:30 → venerdì 15/01/2027, dalle 20:30 alle 22:00\n"
                        . '- giovedì 21/01/2027 alle 20:30 → venerdì 22/01/2027, dalle 20:30 alle 22:00',
                    '{descrizione}' => 'Parleremo delle prime settimane.', '{link_sessioni}' => $esempioLink,
                ],
            ],
            'incontro_annullato' => [
                'gruppo' => 'incontri',
                'titolo' => 'Incontro annullato',
                'quando' => 'Quando elimini un incontro non ancora concluso, a chi ha ricevuto l’invito.',
                'oggetto' => 'LIVE_CANCEL_SUBJECT',
                'testo' => 'LIVE_CANCEL_BODY',
                'predefinito' => [LiveSessionMail::DEFAULTS['LIVE_CANCEL_SUBJECT'], LiveSessionMail::DEFAULTS['LIVE_CANCEL_BODY']],
                'segnaposto' => $incontri,
                'obbligatori' => [],
                'esempio' => $esempioIncontro,
            ],
            'incontro_annullati' => [
                'gruppo' => 'incontri',
                'titolo' => 'Più incontri annullati',
                'quando' => 'Quando elimini un incontro insieme ai successivi: una sola email con tutte le date, a chi ha ricevuto '
                    . 'gli inviti. Senza allegato.',
                'oggetto' => 'LIVE_CANCELS_SUBJECT',
                'testo' => 'LIVE_CANCELS_BODY',
                'predefinito' => [LiveSessionMail::DEFAULTS['LIVE_CANCELS_SUBJECT'], LiveSessionMail::DEFAULTS['LIVE_CANCELS_BODY']],
                'segnaposto' => LiveSessionMail::placeholdersPiuIncontri(),
                'obbligatori' => [],
                'esempio' => [
                    '{titolo}' => 'Incontro del giovedì', '{numero}' => '2', '{data}' => '14/01/2027',
                    '{elenco_date}' => "- giovedì 14/01/2027, dalle 20:30 alle 22:00\n"
                        . '- giovedì 21/01/2027, dalle 20:30 alle 22:00',
                    '{descrizione}' => 'Parleremo delle prime settimane.', '{link_sessioni}' => $esempioLink,
                ],
            ],
            'incontro_uscita' => [
                'gruppo' => 'incontri',
                'titolo' => 'Non più fra i partecipanti',
                'quando' => 'Quando togli uno studente da un gruppo o da un corso con un incontro non ancora concluso, se aveva '
                    . 'ricevuto l’invito. Ha allegato il file che toglie l’incontro dal calendario.',
                'oggetto' => 'LIVE_EXIT_SUBJECT',
                'testo' => 'LIVE_EXIT_BODY',
                'predefinito' => [LiveSessionMail::DEFAULTS['LIVE_EXIT_SUBJECT'], LiveSessionMail::DEFAULTS['LIVE_EXIT_BODY']],
                'segnaposto' => $incontri,
                'obbligatori' => [],
                'esempio' => $esempioIncontro,
            ],
            'incontro_uscite' => [
                'gruppo' => 'incontri',
                'titolo' => 'Non più fra i partecipanti di più incontri',
                'quando' => 'Quando togli uno studente da un gruppo o da un corso con più incontri non ancora conclusi: una sola '
                    . 'email con tutte le date. Senza allegato.',
                'oggetto' => 'LIVE_EXITS_SUBJECT',
                'testo' => 'LIVE_EXITS_BODY',
                'predefinito' => [LiveSessionMail::DEFAULTS['LIVE_EXITS_SUBJECT'], LiveSessionMail::DEFAULTS['LIVE_EXITS_BODY']],
                'segnaposto' => LiveSessionMail::placeholdersPiuIncontri(),
                'obbligatori' => [],
                'esempio' => [
                    '{titolo}' => 'Incontro del giovedì', '{numero}' => '2', '{data}' => '14/01/2027',
                    '{elenco_date}' => "- giovedì 14/01/2027, dalle 20:30 alle 22:00\n"
                        . '- giovedì 21/01/2027, dalle 20:30 alle 22:00',
                    '{descrizione}' => 'Parleremo delle prime settimane.', '{link_sessioni}' => $esempioLink,
                ],
            ],
        ];
    }

    /**
     * Le chiavi di `settings` che la pagina Messaggi email scrive: i dati comuni e
     * oggetto e testo di ogni email.
     *
     * @return list<string>
     */
    public static function chiaviSettings(): array
    {
        $chiavi = [self::ORGANIZZAZIONE, self::RISPONDI_A, self::CHIUSURA];

        foreach (self::elenco() as $voce) {
            $chiavi[] = $voce['oggetto'];
            $chiavi[] = $voce['testo'];
        }

        return $chiavi;
    }

    /**
     * Il nome dell'organizzazione impostato nel pannello; finche' non c'e',
     * il nome della piattaforma.
     */
    public static function organizzazione(): string
    {
        $nome = trim((string) Settings::get(self::ORGANIZZAZIONE, ''));

        return $nome !== '' ? $nome : self::PIATTAFORMA;
    }

    /** L'indirizzo per le risposte; finche' non c'e', quello del mittente. */
    public static function contatto(): string
    {
        $indirizzo = trim((string) Settings::get(self::RISPONDI_A, ''));

        return $indirizzo !== '' ? $indirizzo : (string) Settings::get('MAIL_FROM_ADDRESS', '');
    }

    /** Il testo in vigore: quello salvato dal pannello, o il predefinito. */
    public static function testoInVigore(string $chiaveSettings, string $predefinito): string
    {
        $salvato = Settings::get($chiaveSettings, '');

        return $salvato !== null && trim($salvato) !== '' ? $salvato : $predefinito;
    }

    /**
     * Sostituisce i segnaposto e ripulisce i vuoti lasciati dai campi
     * assenti: un `{messaggio}` vuoto non lascia tre righe bianche di fila.
     *
     * @param array<string, string> $variabili
     */
    public static function rendi(string $testo, array $variabili): string
    {
        $testo = strtr($testo, $variabili);
        $testo = preg_replace("/\n{3,}/", "\n\n", str_replace(["\r\n", "\r"], "\n", $testo)) ?? $testo;

        return trim($testo) . "\n";
    }

    /**
     * Il nome di battesimo di chi riceve: quello che arriva con il
     * destinatario, o quello del suo account letto dall'indirizzo, o in
     * mancanza il nome come e' stato passato.
     */
    public static function nomeDi(string $email, string $nomeCompleto, ?string $nome = null): string
    {
        if ($nome !== null && trim($nome) !== '') {
            return trim($nome);
        }

        if (!array_key_exists($email, self::$nomi)) {
            $stmt = Database::connection()->prepare('SELECT first_name FROM users WHERE email = :e LIMIT 1');
            $stmt->execute(['e' => $email]);
            self::$nomi[$email] = trim((string) ($stmt->fetchColumn() ?: ''));
        }

        return self::$nomi[$email] !== '' ? self::$nomi[$email] : trim($nomeCompleto);
    }

    /**
     * Compone un'email dell'elenco per un destinatario.
     *
     * @param array<string, string> $variabili i segnaposto propri di quell'email
     * @param array<int, array{filename: string, mimeType: string, content: string}> $allegati
     */
    public static function messaggio(
        string $chiave,
        string $email,
        string $nomeCompleto,
        array $variabili,
        array $allegati = [],
        ?string $nome = null,
        string $coda = ''
    ): Message {
        $voce = self::voce($chiave);

        return self::componi(
            $voce,
            self::testoInVigore($voce['oggetto'], $voce['predefinito'][0]),
            self::testoInVigore($voce['testo'], $voce['predefinito'][1]),
            $email,
            $nomeCompleto,
            $variabili,
            $allegati,
            $nome,
            $coda
        );
    }

    /**
     * La prova dal pannello: oggetto e testo come sono scritti nei campi,
     * anche non salvati (vuoti valgono il predefinito), con i valori di
     * esempio al posto dei segnaposto. L'oggetto comincia con «[Prova]».
     */
    public static function prova(string $chiave, string $email, string $nomeCompleto, string $oggetto, string $testo): Message
    {
        $voce = self::voce($chiave);
        $messaggio = self::componi(
            $voce,
            trim($oggetto) !== '' ? $oggetto : $voce['predefinito'][0],
            trim($testo) !== '' ? $testo : $voce['predefinito'][1],
            $email,
            $nomeCompleto,
            $voce['esempio'],
            [],
            null,
            // La prova mostra anche la riga fissa dell'informativa (18/11).
            $chiave === 'accesso' ? Privacy::rigaEmail(Privacy::inVigore()) : ''
        );
        $messaggio->subject = '[Prova] ' . $messaggio->subject;

        return $messaggio;
    }

    /**
     * @return array{gruppo: string, titolo: string, quando: string, oggetto: string, testo: string,
     *     predefinito: array{0: string, 1: string}, segnaposto: array<string, string>, obbligatori: list<string>,
     *     esempio: array<string, string>}
     */
    public static function voce(string $chiave): array
    {
        $voce = self::elenco()[$chiave] ?? null;

        if ($voce === null) {
            throw new \InvalidArgumentException('Email sconosciuta: ' . $chiave);
        }

        return $voce;
    }

    /**
     * @param array{oggetto: string, testo: string} $voce
     * @param array<string, string> $variabili
     * @param array<int, array{filename: string, mimeType: string, content: string}> $allegati
     */
    private static function componi(
        array $voce,
        string $oggetto,
        string $testo,
        string $email,
        string $nomeCompleto,
        array $variabili,
        array $allegati,
        ?string $nome,
        string $coda = ''
    ): Message {
        $tutte = $variabili + self::variabiliComuni(self::nomeDi($email, $nomeCompleto, $nome));

        // L'oggetto sta su una riga sola: un a capo lasciato in un segnaposto
        // spezzerebbe l'intestazione in due.
        $oggetto = trim(str_replace(["\r", "\n"], ' ', self::rendi($oggetto, $tutte)));

        // `$coda`: righe fisse che Pistacchio aggiunge dopo il testo
        // modificabile, come il collegamento all'informativa privacy nell'email
        // «Il tuo accesso» (18/11): un testo riscritto dal pannello non puo'
        // toglierle.
        $corpo = self::rendi($testo, $tutte)
            . ($coda !== '' ? "\n\n" . rtrim($coda) : '')
            . "\n"
            . self::rendi(self::testoInVigore(self::CHIUSURA, self::CHIUSURA_PREDEFINITA), $tutte);

        $messaggio = new Message($email, $nomeCompleto, $oggetto, $corpo, $allegati);
        $rispondiA = trim((string) Settings::get(self::RISPONDI_A, ''));
        $messaggio->replyTo = $rispondiA !== '' ? $rispondiA : null;

        return $messaggio;
    }

    /**
     * Il nome con cui partono le email: quello impostato, o in mancanza il
     * nome dell'organizzazione.
     */
    public static function nomeMittente(): string
    {
        $nome = trim((string) Settings::get('MAIL_FROM_NAME', ''));

        return $nome !== '' ? $nome : self::organizzazione();
    }

    /**
     * I valori dei segnaposto comuni.
     *
     * @return array<string, string>
     */
    public static function variabiliComuni(string $nome): array
    {
        return [
            '{nome}' => $nome,
            '{organizzazione}' => self::organizzazione(),
            '{piattaforma}' => Marchio::nome(),
            '{contatto}' => self::contatto(),
        ];
    }

    /**
     * Cosa non va in un testo prima di salvarlo: i segnaposto obbligatori
     * che mancano (bloccano il salvataggio) e quelli che non esistono (solo
     * un avviso). Un testo vuoto vale il predefinito, che va sempre bene.
     *
     * @param list<string> $ammessi
     * @param list<string> $obbligatori
     * @return array{mancanti: list<string>, sconosciuti: list<string>}
     */
    public static function controlla(string $testo, array $ammessi, array $obbligatori): array
    {
        if (trim($testo) === '') {
            return ['mancanti' => [], 'sconosciuti' => []];
        }

        $mancanti = array_values(array_filter($obbligatori, static fn (string $s): bool => !str_contains($testo, $s)));
        preg_match_all('/\{[a-z_]+\}/', $testo, $trovati);
        $sconosciuti = array_values(array_unique(array_filter(
            $trovati[0],
            static fn (string $s): bool => !in_array($s, $ammessi, true)
        )));

        return ['mancanti' => $mancanti, 'sconosciuti' => $sconosciuti];
    }

    /**
     * I segnaposto ammessi in un'email: i comuni e i suoi.
     *
     * @return list<string>
     */
    public static function ammessi(string $chiave): array
    {
        $voce = self::voce($chiave);

        // {link_meet} non e' piu' nell'elenco (06/12) ma nei testi degli
        // incontri vale ancora: la pagina dell'incontro.
        return array_merge(
            array_keys(self::segnapostoComuni()),
            array_keys($voce['segnaposto']),
            $voce['gruppo'] === 'incontri' ? [LiveSessionMail::LINK_MEET] : []
        );
    }
}
