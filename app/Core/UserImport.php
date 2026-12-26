<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Legge un elenco di persone da un file CSV e lo prepara all'importazione.
 *
 * QUI NON SI SCRIVE NIENTE. Questa classe legge, interpreta e giudica: dice
 * quali righe sono buone, quali no e perche'. A scrivere nel database ci
 * pensa il controller, dopo che un essere umano ha guardato l'anteprima.
 * La separazione non e' eleganza: e' quello che permette di provare tutta
 * la parte difficile — codifiche, separatori, intestazioni, email storte —
 * senza un database e senza un browser.
 *
 * LE TRE COSE CHE VANNO STORTE, in ordine di frequenza:
 *
 *  1. **La codifica.** Excel su Windows esporta volentieri in Windows-1252,
 *     o in UTF-8 con il BOM davanti. Nel primo caso «Nicolo'» arriva
 *     mangiato, nel secondo la prima intestazione si chiama «\xEF\xBB\xBFemail»
 *     e non viene riconosciuta. Si riconoscono e si sistemano tutti e due.
 *  2. **Il separatore.** Excel in italiano scrive il «CSV» con il punto e
 *     virgola, perche' la virgola la usa per i decimali. Un lettore che
 *     accetta solo la virgola vede una colonna sola e dice che manca
 *     l'email, che e' il messaggio piu' fuorviante possibile.
 *  3. **Le intestazioni.** La gente scrive «E-mail», «Nome e Cognome»,
 *     «Classe». Si riconoscono per sinonimo, ignorando maiuscole e spazi.
 */
class UserImport
{
    /** Quante righe si accettano in un file solo. */
    public const MAX_RIGHE = 1000;

    /**
     * I nomi che riconosciamo per ogni colonna, gia' normalizzati.
     *
     * NOME E COGNOME IN DUE COLONNE, sempre (deciso da Elena il 07/10). Una
     * colonna sola non si accetta: dividerla vorrebbe dire indovinare dove
     * finisce il nome («Maria Grazia Rossi»), e spiegarlo nella pagina
     * confondeva piu' di quanto aiutasse. Le intestazioni di una colonna
     * unica si riconoscono solo per dire che cosa fare (`COLONNA_UNICA`).
     */
    private const INTESTAZIONI = [
        'email' => ['email', 'e-mail', 'mail', 'indirizzo email', 'posta elettronica'],
        'nome_completo' => ['nome completo', 'nome e cognome', 'nominativo'],
        'nome' => ['nome'],
        'cognome' => ['cognome'],
        'gruppo' => ['gruppo', 'classe'],
        // Il codice del gruppo (26/12, Alessandro). «Codice» da solo no: in
        // un elenco di persone puo' essere quello fiscale.
        'codice' => ['codice identificativo'],
        // Telefono e citta' (10/12, Alessandro): facoltativi, come nel profilo.
        'telefono' => ['telefono', 'tel', 'cellulare', 'cell', 'numero di telefono'],
        'citta' => ['città', 'citta', 'comune'],
    ];

    /** Le misure dei campi, come nel profilo e nella scheda. */
    private const MAX_TELEFONO = 40;
    private const MAX_CITTA = 120;

    /**
     * Interpreta il contenuto di un file.
     *
     * @param list<array{id: int|string, name: string, code: ?string}> $gruppiEsistenti
     *        per dire subito quando il file ne nomina uno che non c'e', o un
     *        nome che hanno in piu' d'uno
     * @return array{
     *     colonne: array<string, int>,
     *     righe: list<array{numero: int, email: string, nome: string, first_name: string, last_name: string,
     *                       gruppo: string, gruppo_id: ?int, telefono: string, citta: string, errore: ?string}>,
     *     errore: ?string
     * }
     */
    public static function leggi(string $contenuto, array $gruppiEsistenti = []): array
    {
        $contenuto = self::aUtf8($contenuto);
        $linee = preg_split("/\r\n|\n|\r/", $contenuto) ?: [];
        $linee = array_values(array_filter($linee, static fn (string $l): bool => trim($l) !== ''));

        if ($linee === []) {
            return self::vuoto('Il file è vuoto.');
        }

        $separatore = self::separatore($linee[0]);
        $intestazione = str_getcsv($linee[0], $separatore, '"', '\\');
        $colonne = self::mappaColonne($intestazione);

        if (!isset($colonne['email'])) {
            return self::vuoto(
                'Manca la colonna «email». La prima riga del file deve contenere i nomi '
                . 'delle colonne: email, nome, cognome e gruppo.'
            );
        }

        if (!isset($colonne['nome']) || !isset($colonne['cognome'])) {
            return self::vuoto(isset($colonne['nome_completo'])
                ? 'Nome e cognome devono stare in due colonne separate, «nome» e «cognome».'
                : 'Mancano le colonne «nome» e «cognome»: servono tutte e due.');
        }

        $dati = array_slice($linee, 1);

        if (count($dati) > self::MAX_RIGHE) {
            return self::vuoto(
                'Il file ha ' . count($dati) . ' righe: il massimo è ' . self::MAX_RIGHE
                . '. Spezzalo in più file.'
            );
        }

        // I gruppi si confrontano senza badare a maiuscole e spazi, perche'
        // «Classe A» e «classe a» sono lo stesso gruppo per chiunque tranne
        // che per un confronto fra stringhe.
        $gruppi = [];

        foreach ($gruppiEsistenti as $g) {
            $gruppi[self::normalizza((string) $g['name'])][] = $g;
        }

        $righe = [];
        $visti = [];

        foreach ($dati as $i => $linea) {
            $campi = str_getcsv($linea, $separatore, '"', '\\');
            $email = mb_strtolower(trim(self::campo($campi, $colonne, 'email')));
            [$primo, $cognome] = self::nome($campi, $colonne);
            $nome = trim($primo . ' ' . $cognome);
            [$gruppo, $gruppoId, $erroreGruppo] = self::gruppo(
                trim(self::campo($campi, $colonne, 'gruppo')),
                trim(self::campo($campi, $colonne, 'codice')),
                $gruppi
            );
            $telefono = self::contatto($campi, $colonne, 'telefono', self::MAX_TELEFONO);
            $citta = self::contatto($campi, $colonne, 'citta', self::MAX_CITTA);
            $errore = null;

            if ($email === '') {
                $errore = 'manca l\'email';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errore = 'l\'email non è valida';
            } elseif (isset($visti[$email])) {
                // Due volte nello stesso file: il duplicato va detto qui e
                // non scoperto dal database, che direbbe solo «esiste gia'»
                // senza spiegare che l'hai scritto tu due volte.
                $errore = 'ripetuta nel file (riga ' . $visti[$email] . ')';
            } elseif ($primo === '') {
                $errore = 'manca il nome';
            } elseif ($cognome === '') {
                // Il cognome serve (07/10): da lui si ricavano le iniziali
                // per chi sceglie di comparire cosi'.
                $errore = 'manca il cognome';
            } else {
                $errore = $erroreGruppo;
            }

            if ($errore === null) {
                $visti[$email] = $i + 2;
            }

            $righe[] = [
                // +2: la prima riga di dati e' la seconda del file, e chi
                // guarda l'anteprima ha il file aperto davanti.
                'numero' => $i + 2,
                'email' => $email,
                'nome' => $nome,
                'first_name' => $primo,
                'last_name' => $cognome,
                'gruppo' => $gruppo,
                'gruppo_id' => $gruppoId,
                'telefono' => $telefono,
                'citta' => $citta,
                'errore' => $errore,
            ];
        }

        return ['colonne' => $colonne, 'righe' => $righe, 'errore' => null];
    }

    /**
     * Le righe di chi esiste gia' su Pistacchio (10/12, Alessandro).
     *
     * Chi esiste non si crea: si aggiungono il telefono e la citta' che gli
     * mancano, **senza mai sovrascrivere** quelli che ha. Nome, cognome e
     * gruppo non si toccano. Si salta, con il motivo, chi e' dello staff
     * (il file crea e aggiorna solo studenti) e chi ha chiesto la
     * cancellazione dei dati. Le righe nuove prendono `azione` «crea».
     *
     * @param list<array<string, mixed>> $righe
     * @param array<string, array{role: string, phone: ?string, city: ?string, deletion_requested_at: ?string}> $esistenti
     *        per email (minuscola)
     * @return list<array<string, mixed>>
     */
    public static function confronta(array $righe, array $esistenti): array
    {
        foreach ($righe as $i => $riga) {
            if ($riga['errore'] !== null) {
                continue;
            }

            $utente = $esistenti[$riga['email']] ?? null;

            if ($utente === null) {
                $righe[$i]['azione'] = 'crea';
                continue;
            }

            if ($utente['role'] !== 'studente') {
                $righe[$i]['errore'] = 'esiste già ed è dello staff: la salto';
                continue;
            }

            if ($utente['deletion_requested_at'] !== null) {
                $righe[$i]['errore'] = 'esiste già e ha chiesto la cancellazione dei dati: la salto';
                continue;
            }

            $haTelefono = trim((string) $utente['phone']) !== '';
            $haCitta = trim((string) $utente['city']) !== '';
            $telefono = (string) ($riga['telefono'] ?? '') !== '' && !$haTelefono ? (string) $riga['telefono'] : '';
            $citta = (string) ($riga['citta'] ?? '') !== '' && !$haCitta ? (string) $riga['citta'] : '';

            if ($telefono === '' && $citta === '') {
                $righe[$i]['errore'] = 'esiste già: niente da aggiungere';
                continue;
            }

            $aggiungo = $telefono !== '' && $citta !== ''
                ? 'telefono e città'
                : ($telefono !== '' ? 'il telefono' : 'la città');
            $nota = 'Esiste già: aggiungo ' . $aggiungo . '.';

            if ($telefono === '' && (string) ($riga['telefono'] ?? '') !== '') {
                $nota .= ' Il telefono c\'è già e non lo cambio.';
            }

            if ($citta === '' && (string) ($riga['citta'] ?? '') !== '') {
                $nota .= ' La città c\'è già e non la cambio.';
            }

            $righe[$i]['azione'] = 'aggiorna';
            $righe[$i]['telefono'] = $telefono;
            $righe[$i]['citta'] = $citta;
            $righe[$i]['nota'] = $nota;
        }

        return $righe;
    }

    /**
     * Il separatore: quello che compare di piu' nell'intestazione.
     *
     * Non si indovina dal nome del file ne' si chiede all'utente: si conta.
     * Un'intestazione «email;nome;gruppo» ha due punti e virgola e zero
     * virgole, e non c'e' altro da sapere.
     */
    public static function separatore(string $intestazione): string
    {
        $candidati = [';' => substr_count($intestazione, ';'), ',' => substr_count($intestazione, ','), "\t" => substr_count($intestazione, "\t")];
        arsort($candidati);
        $vincitore = (string) array_key_first($candidati);

        return $candidati[$vincitore] > 0 ? $vincitore : ',';
    }

    /**
     * Porta il contenuto in UTF-8, qualunque cosa sia arrivato.
     *
     * Il BOM va tolto **prima** di qualunque altra cosa: resta attaccato al
     * primo carattere del file, cioe' alla prima intestazione, e la rende
     * irriconoscibile senza che si veda niente di strano guardandola.
     */
    public static function aUtf8(string $contenuto): string
    {
        if (str_starts_with($contenuto, "\xEF\xBB\xBF")) {
            return substr($contenuto, 3);
        }

        if (mb_check_encoding($contenuto, 'UTF-8')) {
            return $contenuto;
        }

        // Non e' UTF-8 valido: quasi sempre e' Windows-1252, che e' quello
        // che Excel produce su Windows quando si salva «CSV (delimitato dal
        // separatore di elenco)».
        return (string) mb_convert_encoding($contenuto, 'UTF-8', 'Windows-1252');
    }

    /**
     * Le righe buone, pronte da scrivere.
     *
     * @param list<array<string, mixed>> $righe
     * @return list<array<string, mixed>>
     */
    public static function buone(array $righe): array
    {
        return array_values(array_filter($righe, static fn (array $r): bool => $r['errore'] === null));
    }

    /**
     * @param list<array<string, mixed>> $righe
     * @return list<array<string, mixed>>
     */
    public static function scartate(array $righe): array
    {
        return array_values(array_filter($righe, static fn (array $r): bool => $r['errore'] !== null));
    }

    /** @param list<string> $intestazione @return array<string, int> */
    private static function mappaColonne(array $intestazione): array
    {
        $colonne = [];

        foreach ($intestazione as $i => $titolo) {
            $t = self::normalizza((string) $titolo);

            foreach (self::INTESTAZIONI as $campo => $sinonimi) {
                if (!isset($colonne[$campo]) && in_array($t, $sinonimi, true)) {
                    $colonne[$campo] = $i;
                    break;
                }
            }
        }

        return $colonne;
    }

    /** @param list<string> $campi @param array<string, int> $colonne */
    private static function campo(array $campi, array $colonne, string $nome): string
    {
        if (!isset($colonne[$nome])) {
            return '';
        }

        return (string) ($campi[$colonne[$nome]] ?? '');
    }

    /**
     * Nome e cognome, dalle loro due colonne, ripuliti dagli spazi in piu'.
     *
     * @param list<string> $campi
     * @param array<string, int> $colonne
     * @return array{0: string, 1: string}
     */
    private static function nome(array $campi, array $colonne): array
    {
        return [
            trim((string) preg_replace('/\s+/u', ' ', self::campo($campi, $colonne, 'nome'))),
            trim((string) preg_replace('/\s+/u', ' ', self::campo($campi, $colonne, 'cognome'))),
        ];
    }

    /**
     * Il gruppo di una riga, dal nome e dal codice identificativo (26/12).
     *
     * Il gruppo non si crea al volo: un refuso creerebbe un gruppo nuovo
     * invece di segnalare l'errore, e nessuno se ne accorgerebbe fino a
     * quando qualcuno non si ritrova solo dentro «Clssse A». Per lo stesso
     * motivo, fra piu' gruppi con quel nome non se ne sceglie uno: senza il
     * codice la riga si ferma.
     *
     * @param array<string, list<array{id: int|string, name: string, code: ?string}>> $gruppi per nome normalizzato
     * @return array{0: string, 1: ?int, 2: ?string} il nome per lo staff, l'id, l'errore
     */
    private static function gruppo(string $nome, string $codice, array $gruppi): array
    {
        if ($nome === '') {
            return ['', null, $codice === '' ? null : 'c\'è il codice identificativo ma manca il gruppo'];
        }

        $scritto = $nome . ($codice === '' ? '' : ' · ' . $codice);
        $trovati = $gruppi[self::normalizza($nome)] ?? [];

        if ($codice !== '') {
            $trovati = array_values(array_filter(
                $trovati,
                static fn (array $g): bool => self::normalizza((string) $g['code']) === self::normalizza($codice)
            ));
        }

        if ($trovati === []) {
            return [$scritto, null, 'il gruppo «' . $scritto . '» non esiste'];
        }

        if (count($trovati) > 1) {
            return [$scritto, null, 'i gruppi «' . $nome . '» sono più di uno: indica il codice identificativo'];
        }

        $g = $trovati[0];

        return [$g['name'] . ((string) $g['code'] === '' ? '' : ' · ' . $g['code']), (int) $g['id'], null];
    }

    /**
     * Telefono o citta': gli spazi in piu' tolti e la misura del campo.
     *
     * @param list<string> $campi
     * @param array<string, int> $colonne
     */
    private static function contatto(array $campi, array $colonne, string $nome, int $massimo): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', self::campo($campi, $colonne, $nome))), 0, $massimo);
    }

    private static function normalizza(string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s) ?? $s));
    }

    /** @return array{colonne: array<string, int>, righe: array{}, errore: string} */
    private static function vuoto(string $errore): array
    {
        return ['colonne' => [], 'righe' => [], 'errore' => $errore];
    }
}
