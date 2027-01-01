<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Mail\MailException;
use App\Core\Mail\Mailer;
use App\Models\AccountInattiviModel;

/**
 * La cancellazione degli account inattivi (01/01/2027, Alessandro).
 *
 * LA REGOLA, quella dell'informativa: l'account di uno studente si cancella
 * dopo 24 mesi senza accessi, se non ha corsi attivi e non ha ricevuto un
 * attestato negli ultimi 24 mesi. Un corso e' attivo se ha incontri o
 * aperture di moduli ancora da venire (`AccountInattiviModel`).
 *
 * PRIMA, DUE EMAIL, 30 e 7 giorni prima. Se accede, l'account resta e il
 * conto riparte. Senza tutte e due le email non si cancella.
 *
 * GLI AVVISI NON PASSANO DALLA CODA: un'email in coda puo' scadere o essere
 * tolta a mano, e qui «avvisato» deve voler dire che e' partita. Si segna
 * dopo l'invio, al contrario delle altre email di `bin/avvisi`; i doppioni
 * li evita il blocco fra due giri, come negli inviti. Che il server di chi
 * riceve poi la respinga, Pistacchio non lo sa.
 *
 * Con la posta su «Registro» non parte niente, quindi non si cancella.
 *
 * Nasce spenta: si accende in Impostazioni › Privacy.
 */
final class AccountInattivi
{
    public const KEY = 'INACTIVE_ACCOUNTS_DELETE';

    /** @var list<string> */
    public const KEYS = [self::KEY];

    public const MESI = 24;
    public const GIORNI_PRIMO = 30;
    public const GIORNI_SECONDO = 7;

    /** Quante email di ogni tipo, e quante cancellazioni, a ogni giro. */
    public const PER_GIRO = 20;

    private const BLOCCO = 'pistacchio_account_inattivi';

    public static function accesa(): bool
    {
        return Settings::get(self::KEY, '0') === '1';
    }

    /** Spegnerla toglie gli avvisi: riaccesa, si riparte dal primo. */
    public static function imposta(bool $accesa, ?int $userId): void
    {
        Settings::set(self::KEY, $accesa ? '1' : '0', $userId);

        if (!$accesa) {
            AccountInattiviModel::azzeraTutti();
        }
    }

    /**
     * Un giro, da `bin/avvisi`. Con `$prova` elenca soltanto.
     *
     * @return array{avvisi: int, cancellati: int, fallite: list<string>, prova: list<string>}
     */
    public static function giro(bool $prova = false): array
    {
        $niente = ['avvisi' => 0, 'cancellati' => 0, 'fallite' => [], 'prova' => []];

        if (!self::accesa() || Mailer::isLogTransport()) {
            return $niente;
        }

        if ($prova) {
            return ['prova' => self::elenco()] + $niente;
        }

        $db = Database::connection();

        if ((int) $db->query("SELECT GET_LOCK('" . self::BLOCCO . "', 0)")->fetchColumn() !== 1) {
            return $niente;
        }

        try {
            AccountInattiviModel::azzeraRientrati();
            $cancellati = self::cancella();
            $primi = self::avvisa(AccountInattiviModel::daAvvisare(self::PER_GIRO), false);
            $secondi = self::avvisa(AccountInattiviModel::daRicordare(self::PER_GIRO), true);

            return [
                'avvisi' => $primi['mandati'] + $secondi['mandati'],
                'cancellati' => $cancellati,
                'fallite' => array_merge($primi['fallite'], $secondi['fallite']),
                'prova' => [],
            ];
        } finally {
            $db->query("SELECT RELEASE_LOCK('" . self::BLOCCO . "')");
        }
    }

    /**
     * La data del secondo avviso: quella gia' comunicata, o una settimana da
     * oggi se il comando e' rimasto fermo e non ci sta piu'.
     */
    public static function secondaScadenza(string $comunicata, string $oggi): string
    {
        $minima = (new \DateTimeImmutable($oggi))->modify('+' . self::GIORNI_SECONDO . ' days')->format('Y-m-d');

        return max($comunicata, $minima);
    }

    /**
     * @param list<array{id: int, full_name: string, email: string, inactivity_delete_on: ?string, scadenza: string}> $righe
     * @return array{mandati: int, fallite: list<string>}
     */
    private static function avvisa(array $righe, bool $secondo): array
    {
        $mandati = 0;
        $fallite = [];

        foreach ($righe as $r) {
            $scadenza = $secondo
                ? self::secondaScadenza((string) $r['inactivity_delete_on'], date('Y-m-d'))
                : $r['scadenza'];

            try {
                Mailer::send(Mailer::accountInScadenza(
                    $r['email'],
                    $r['full_name'],
                    Quando::data($scadenza),
                    Url::to('/login'),
                    $secondo
                ));
            } catch (MailException $e) {
                error_log('[Account inattivi] ' . $r['email'] . ': ' . $e->getMessage());
                AccountInattiviModel::segnaNonPartito($r['id']);
                $fallite[] = $r['email'];
                continue;
            }

            $secondo
                ? AccountInattiviModel::segnaSecondoAvviso($r['id'], $scadenza)
                : AccountInattiviModel::segnaAvviso($r['id'], $scadenza);
            $mandati++;
        }

        return ['mandati' => $mandati, 'fallite' => $fallite];
    }

    private static function cancella(): int
    {
        $quanti = 0;

        foreach (AccountInattiviModel::daCancellare(self::PER_GIRO) as $r) {
            // Di nuovo, un attimo prima: fra la lettura e qui puo' essere entrato.
            if (AccountInattiviModel::daCancellare(1, $r['id']) === []) {
                continue;
            }

            CancellazioneAccount::esegui($r);
            $quanti++;
        }

        return $quanti;
    }

    /**
     * @return list<string>
     */
    private static function elenco(): array
    {
        $righe = [];

        foreach (AccountInattiviModel::daCancellare(self::PER_GIRO) as $r) {
            $righe[] = 'da cancellare: ' . $r['email'];
        }

        foreach (AccountInattiviModel::daAvvisare(self::PER_GIRO) as $r) {
            $righe[] = 'primo avviso: ' . $r['email'];
        }

        foreach (AccountInattiviModel::daRicordare(self::PER_GIRO) as $r) {
            $righe[] = 'secondo avviso: ' . $r['email'];
        }

        return $righe;
    }
}
