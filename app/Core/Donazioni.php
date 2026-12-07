<?php

declare(strict_types=1);

namespace App\Core;

use App\Auth\Auth;
use App\Core\Mail\Modelli;

/**
 * «Dona» (07/12, Alessandro): le donazioni all'organizzazione che eroga
 * i corsi, con un link di pagamento di Stripe.
 *
 * COSA FA PISTACCHIO. Solo mostrare il link: in fondo al menu laterale e in
 * fondo al corso completato, e solo agli studenti. La pagina di pagamento,
 * l'importo scelto da chi dona, le ricevute e i rimborsi sono di Stripe.
 * Per questo non servono ne' la chiave ne' gli avvisi dei corsi a
 * pagamento, e Pistacchio non sa chi ha donato ne' quanto.
 *
 * Una classe sola perche' le domande («si mostra?», «a chi?», «con quale
 * testo?») servono in tre posti: il menu, la pagina del corso e la pagina
 * Pagamenti delle impostazioni.
 */
class Donazioni
{
    public const KEY_ATTIVE = 'DONAZIONI_ATTIVE';
    public const KEY_LINK = 'DONAZIONI_LINK';
    public const KEY_TITOLO = 'DONAZIONI_TITOLO';
    public const KEY_TESTO = 'DONAZIONI_TESTO';

    public const KEYS = [self::KEY_ATTIVE, self::KEY_LINK, self::KEY_TITOLO, self::KEY_TESTO];

    public const TITOLO_PREDEFINITO = 'Ti è stato utile questo corso?';
    public const TESTO_PREDEFINITO = '{organizzazione} è un’associazione senza scopo di lucro: con una donazione puoi aiutarla a proporre altri corsi.';

    public const MAX_LINK = 500;
    public const MAX_TITOLO = 120;
    public const MAX_TESTO = 300;

    /** L'interruttore, com'e' salvato. */
    public static function accese(): bool
    {
        return Settings::get(self::KEY_ATTIVE, '0') === '1';
    }

    public static function link(): string
    {
        return trim((string) Settings::get(self::KEY_LINK, ''));
    }

    /** Un link si accetta solo se e' un indirizzo «https://» intero. */
    public static function linkValido(string $link): bool
    {
        return str_starts_with($link, 'https://')
            && filter_var($link, FILTER_VALIDATE_URL) !== false
            && mb_strlen($link) <= self::MAX_LINK;
    }

    /** «Dona» si vede: interruttore acceso, link valido, chi guarda e' uno studente. */
    public static function perChiGuarda(): bool
    {
        return self::accese()
            && self::linkValido(self::link())
            && Auth::check()
            && Auth::hasRole('studente');
    }

    public static function titolo(): string
    {
        $salvato = trim((string) Settings::get(self::KEY_TITOLO, ''));

        return $salvato !== '' ? $salvato : self::TITOLO_PREDEFINITO;
    }

    /** Il testo com'e' scritto nelle impostazioni, con `{organizzazione}`. */
    public static function testo(): string
    {
        $salvato = trim((string) Settings::get(self::KEY_TESTO, ''));

        return $salvato !== '' ? $salvato : self::TESTO_PREDEFINITO;
    }

    /** Il testo che legge lo studente: `{organizzazione}` diventa il nome. */
    public static function testoMostrato(): string
    {
        return str_replace('{organizzazione}', Modelli::organizzazione(), self::testo());
    }
}
