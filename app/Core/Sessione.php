<?php

declare(strict_types=1);

namespace App\Core;

/**
 * L'avvio della sessione, con il cookie protetto (13/10, verifica di
 * sicurezza). Prima si usavano le impostazioni predefinite di PHP, che non
 * proteggono il cookie in nessuno dei tre modi:
 *
 *   - **HttpOnly**: il cookie non si legge da JavaScript. Se un giorno un
 *     testo riuscisse a far girare codice nella pagina, non potrebbe
 *     portarsi via la sessione;
 *   - **Secure** quando la piattaforma e' in https (la richiesta lo e', o
 *     APP_URL comincia con https): il cookie non viaggia mai in chiaro. In
 *     locale, in http, resta spento, o non si entrerebbe;
 *   - **SameSite=Lax**: un altro sito non manda il cookie con le sue
 *     richieste nascoste. Lax e non Strict: con Strict chi apre un link da
 *     un'email arriverebbe senza sessione e si troverebbe davanti
 *     l'accesso.
 *
 * E la modalita' rigida: PHP non accetta un identificativo di sessione che
 * non ha creato lui, cosi' nessuno puo' imporne uno scelto in anticipo.
 *
 * **Quanto dura una sessione inattiva** (09/12, Alessandro): 2 ore e mezza
 * senza richieste. Prima lo decideva il PHP del server, 24 minuti su
 * SupportHost: durante un Meet di 75 minuti la pagina di Pistacchio, ferma
 * nell'altra scheda, alla fine era tornata all'accesso. Chiudendo il
 * browser la sessione finisce comunque (il cookie non ha scadenza).
 *
 * Le sessioni stanno in `storage/sessions`, non nella cartella del server:
 * li' le puo' cancellare un comando del server con la sua durata, che non
 * e' la nostra. In una cartella propria le pulisce solo PHP, con la durata
 * di Pistacchio, una volta ogni cento richieste. Se la cartella non si puo'
 * scrivere resta quella del server: meglio una sessione corta che nessuna.
 */
final class Sessione
{
    /** 2 ore e mezza, in secondi. */
    public const DURATA = 9000;

    public const CARTELLA = __DIR__ . '/../../storage/sessions';

    public static function avvia(): void
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) self::DURATA);

        if (is_dir(self::CARTELLA) && is_writable(self::CARTELLA)) {
            session_save_path(realpath(self::CARTELLA));
            // Alcuni server spengono la pulizia di PHP (probabilita' 0)
            // perche' la fa un loro comando: nella nostra cartella quel
            // comando non passa, quindi la accendiamo noi.
            ini_set('session.gc_probability', '1');
            ini_set('session.gc_divisor', '100');
        }

        session_set_cookie_params(self::parametri(self::inHttps()));
        session_start();
    }

    /**
     * @return array{lifetime: int, path: string, secure: bool, httponly: bool, samesite: string}
     */
    public static function parametri(bool $https): array
    {
        return [
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    public static function inHttps(): bool
    {
        return ($_SERVER['HTTPS'] ?? '') === 'on'
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
            || str_starts_with(strtolower(trim((string) Env::get('APP_URL', ''))), 'https://');
    }
}
