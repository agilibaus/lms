<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Lo stato di un account nell'elenco Utenti (04/12, Alessandro).
 *
 * Prima l'elenco diceva solo «Attivo» o «Disattivato», cioe' se la casella
 * «Account attivo» era spuntata: un utente appena creato dall'Amministratore
 * risultava «Attivo» anche se non era ancora entrato. Ora gli stati sono tre,
 * con i tre colori fissi delle etichette:
 * - «Attivo» (verde): puo' entrare con la sua password;
 * - «In attesa» (grigio): gli manca ancora un passo per entrare. Si e'
 *   registrato da solo e non ha confermato l'indirizzo, oppure deve entrare
 *   con la password ricevuta per email e sceglierne una sua (account creato
 *   dall'Amministratore o importato, password temporanea appena mandata);
 * - «Disattivato» (rosso): non puo' entrare.
 *
 * La regola guarda i passi che mancano, non l'ultimo accesso: quello si
 * registra solo dal 20/10, e chi era entrato prima risulterebbe «In attesa».
 *
 * Qui solo la regola e le parole, senza database: l'elenco e lo
 * scaricamento la chiedono a `di()`.
 */
final class StatoAccount
{
    public const ATTIVO = 'attivo';
    public const IN_ATTESA = 'in_attesa';
    public const DISATTIVATO = 'disattivato';

    /** Gli stati nell'ordine in cui si leggono e si ordinano. */
    public const ORDINE = [self::ATTIVO, self::IN_ATTESA, self::DISATTIVATO];

    /** Le frasi della legenda sotto la tabella, decise da Alessandro (04/12). */
    public const LEGENDA = [
        self::ATTIVO => 'Può entrare con la sua password.',
        self::IN_ATTESA => 'Non ha ancora fatto il primo accesso: deve confermare l’indirizzo, '
            . 'o entrare con la password ricevuta per email e sceglierne una sua.',
        self::DISATTIVATO => 'Non può entrare, si riattiva dalla sua scheda.',
    ];

    /**
     * Lo stato di una riga di `users`: servono `is_active`,
     * `email_verified_at`, `must_change_password` e `invite_pending`.
     *
     * @param array<string, mixed> $utente
     */
    public static function di(array $utente): string
    {
        if ((int) ($utente['is_active'] ?? 0) !== 1) {
            return self::DISATTIVATO;
        }

        if (($utente['email_verified_at'] ?? null) === null
            || (int) ($utente['must_change_password'] ?? 0) === 1
            || (int) ($utente['invite_pending'] ?? 0) === 1
        ) {
            return self::IN_ATTESA;
        }

        return self::ATTIVO;
    }

    /** Per ordinare la colonna: attivo, in attesa, disattivato. */
    public static function ordine(string $stato): int
    {
        $posto = array_search($stato, self::ORDINE, true);

        return $posto === false ? count(self::ORDINE) : $posto;
    }

    /** L'etichetta, con la maiuscola come tutte le etichette di stato. */
    public static function etichetta(string $stato): string
    {
        return match ($stato) {
            self::ATTIVO => 'Attivo',
            self::IN_ATTESA => 'In attesa',
            default => 'Disattivato',
        };
    }

    /** Le classi dell'etichetta: verde, grigia, rossa. */
    public static function classe(string $stato): string
    {
        return match ($stato) {
            self::ATTIVO => 'badge badge-success',
            self::IN_ATTESA => 'badge',
            default => 'badge badge-danger',
        };
    }
}
