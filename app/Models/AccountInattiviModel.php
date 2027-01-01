<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\AccountInattivi;
use App\Core\Database;

/**
 * Gli account inattivi nel database (01/01/2027, Alessandro). La regola e'
 * in `App\Core\AccountInattivi`; qui chi la soddisfa, e a che punto e'.
 *
 * Le date si confrontano tutte in SQL, con lo stesso orologio.
 *
 * @phpstan-type Inattivo array{id: int, full_name: string, email: string, avatar_path: ?string, last_seen_at: ?string,
 *     created_at: string, inactivity_notice_at: ?string, inactivity_reminder_at: ?string, inactivity_delete_on: ?string,
 *     inactivity_failed_at: ?string, scadenza: string}
 */
final class AccountInattiviModel
{
    /**
     * Da quando si contano i 24 mesi: la piu' recente fra l'ultimo accesso,
     * la registrazione, l'ultima iscrizione a un corso e l'ultimo attestato.
     * L'iscrizione e l'attestato possono arrivare dallo staff, senza che lo
     * studente entri.
     */
    private const DA_QUANDO = 'GREATEST(u.created_at,
            COALESCE(u.last_seen_at, u.created_at),
            COALESCE((SELECT MAX(e_i.enrolled_at) FROM enrollments e_i WHERE e_i.user_id = u.id), u.created_at),
            COALESCE((SELECT MAX(c_i.issued_at) FROM certificates c_i WHERE c_i.user_id = u.id), u.created_at))';

    /**
     * Gli studenti attivi a cui mancano 30 giorni o meno, senza un corso
     * attivo: un incontro a cui sono attesi, o un modulo di un corso non
     * finito, ancora da venire.
     *
     * Chi e' disattivato non c'e': non puo' accedere, quindi «basta
     * accedere» non sarebbe vero, e lo elimina l'Amministratore da Utenti.
     * Nemmeno chi ha creato corsi o incontri quando era dello staff: il
     * database non lo lascia eliminare.
     */
    private static function dove(): string
    {
        return "u.role = 'studente' AND u.is_active = 1 AND u.deletion_requested_at IS NULL
            AND " . self::DA_QUANDO . ' <= NOW() - INTERVAL ' . AccountInattivi::MESI . ' MONTH + INTERVAL ' . AccountInattivi::GIORNI_PRIMO . ' DAY
            AND NOT EXISTS (SELECT 1 FROM live_sessions ls WHERE ls.ends_at > NOW() AND ' . LiveSessionModel::atteso('u.id') . ')
            AND NOT EXISTS (SELECT 1 FROM enrollments e_m
                              INNER JOIN courses c_m ON c_m.id = e_m.course_id AND c_m.is_published = 1
                              INNER JOIN modules m ON m.course_id = e_m.course_id
                             WHERE e_m.user_id = u.id AND e_m.completed_at IS NULL
                               AND ' . ModuleModel::dataPer('u.id') . ' > NOW())
            AND NOT EXISTS (SELECT 1 FROM courses c_a WHERE c_a.created_by = u.id)
            AND NOT EXISTS (SELECT 1 FROM live_sessions ls_a WHERE ls_a.created_by = u.id)';
    }

    /** L'ultimo avviso non partito si riprova dal giorno dopo. */
    private const DA_RIPROVARE = '(u.inactivity_failed_at IS NULL OR u.inactivity_failed_at <= NOW() - INTERVAL 1 DAY)';

    /**
     * @return list<Inattivo>
     */
    private static function cerca(string $condizione = '', ?int $quanti = null): array
    {
        $righe = Database::connection()->query(
            'SELECT u.id, u.full_name, u.email, u.avatar_path, u.last_seen_at, u.created_at, u.inactivity_notice_at,
                    u.inactivity_reminder_at, u.inactivity_delete_on, u.inactivity_failed_at,
                    GREATEST(CURDATE() + INTERVAL ' . AccountInattivi::GIORNI_PRIMO . ' DAY,
                             DATE(' . self::DA_QUANDO . ' + INTERVAL ' . AccountInattivi::MESI . ' MONTH)) AS scadenza
               FROM users u
              WHERE ' . self::dove() . ($condizione === '' ? '' : ' AND ' . $condizione) . '
              ORDER BY u.inactivity_delete_on IS NULL, u.inactivity_delete_on, scadenza, u.full_name, u.id'
            . ($quanti === null ? '' : ' LIMIT ' . max(1, $quanti))
        )->fetchAll();

        return array_map(self::tipizza(...), array_values($righe));
    }

    /**
     * Tutti, per la pagina Privacy: prima chi ha la data piu' vicina.
     *
     * @return list<Inattivo>
     */
    public static function inScadenza(): array
    {
        return self::cerca();
    }

    /**
     * @return list<Inattivo>
     */
    public static function daAvvisare(int $quanti): array
    {
        return self::cerca('u.inactivity_notice_at IS NULL AND ' . self::DA_RIPROVARE, $quanti);
    }

    /**
     * @return list<Inattivo>
     */
    public static function daRicordare(int $quanti): array
    {
        return self::cerca(
            'u.inactivity_notice_at IS NOT NULL AND u.inactivity_reminder_at IS NULL
             AND u.inactivity_delete_on <= CURDATE() + INTERVAL ' . AccountInattivi::GIORNI_SECONDO . ' DAY AND ' . self::DA_RIPROVARE,
            $quanti
        );
    }

    /**
     * Chi si cancella: i due avvisi partiti, ciascuno con il suo anticipo, il
     * giorno arrivato e i 24 mesi passati davvero. Con `$id` guarda solo lui:
     * si richiede un attimo prima di cancellare, se fosse appena entrato.
     *
     * @return list<Inattivo>
     */
    public static function daCancellare(int $quanti, ?int $id = null): array
    {
        return self::cerca(
            'u.inactivity_delete_on <= CURDATE()
             AND DATE(u.inactivity_notice_at) <= CURDATE() - INTERVAL ' . AccountInattivi::GIORNI_PRIMO . ' DAY
             AND DATE(u.inactivity_reminder_at) <= CURDATE() - INTERVAL ' . AccountInattivi::GIORNI_SECONDO . ' DAY
             AND DATE(' . self::DA_QUANDO . ') <= CURDATE() - INTERVAL ' . AccountInattivi::MESI . ' MONTH'
            . ($id === null ? '' : ' AND u.id = ' . $id),
            $quanti
        );
    }

    /** Il primo avviso e' partito: da qui vale la data scritta nell'email. */
    public static function segnaAvviso(int $id, string $scadenza): void
    {
        Database::connection()->prepare(
            'UPDATE users SET inactivity_notice_at = NOW(), inactivity_delete_on = :s, inactivity_failed_at = NULL, updated_at = updated_at
              WHERE id = :id'
        )->execute(['s' => $scadenza, 'id' => $id]);
    }

    /** Il secondo avviso e' partito, con la data che ha comunicato. */
    public static function segnaSecondoAvviso(int $id, string $scadenza): void
    {
        Database::connection()->prepare(
            'UPDATE users SET inactivity_reminder_at = NOW(), inactivity_delete_on = :s, inactivity_failed_at = NULL, updated_at = updated_at
              WHERE id = :id'
        )->execute(['s' => $scadenza, 'id' => $id]);
    }

    public static function segnaNonPartito(int $id): void
    {
        Database::connection()->prepare(
            'UPDATE users SET inactivity_failed_at = NOW(), updated_at = updated_at WHERE id = :id'
        )->execute(['id' => $id]);
    }

    /**
     * Toglie gli avvisi a chi non e' piu' in scadenza: e' entrato, ha un
     * corso attivo, e' stato disattivato. Se un giorno ci torna, riparte dal
     * primo avviso.
     */
    public static function azzeraRientrati(): void
    {
        $db = Database::connection();
        $avvisati = array_map('intval', $db->query(
            'SELECT id FROM users WHERE inactivity_notice_at IS NOT NULL OR inactivity_failed_at IS NOT NULL'
        )->fetchAll(\PDO::FETCH_COLUMN));

        // In due passi: MySQL non aggiorna una tabella letta nella stessa query.
        $rientrati = array_diff($avvisati, array_column(self::cerca(), 'id'));

        if ($rientrati !== []) {
            $db->exec(self::AZZERA . ' WHERE id IN (' . implode(', ', $rientrati) . ')');
        }
    }

    /** Spenta la cancellazione, gli avvisi mandati non valgono piu'. */
    public static function azzeraTutti(): void
    {
        Database::connection()->exec(self::AZZERA . ' WHERE inactivity_notice_at IS NOT NULL OR inactivity_failed_at IS NOT NULL');
    }

    private const AZZERA = 'UPDATE users SET inactivity_notice_at = NULL, inactivity_reminder_at = NULL,
        inactivity_delete_on = NULL, inactivity_failed_at = NULL, updated_at = updated_at';

    /**
     * @param array<string, mixed> $r
     * @return Inattivo
     */
    private static function tipizza(array $r): array
    {
        $testo = static fn (string $c): ?string => $r[$c] === null ? null : (string) $r[$c];

        return [
            'id' => (int) $r['id'],
            'full_name' => (string) $r['full_name'],
            'email' => (string) $r['email'],
            'avatar_path' => $testo('avatar_path'),
            'last_seen_at' => $testo('last_seen_at'),
            'created_at' => (string) $r['created_at'],
            'inactivity_notice_at' => $testo('inactivity_notice_at'),
            'inactivity_reminder_at' => $testo('inactivity_reminder_at'),
            'inactivity_delete_on' => $testo('inactivity_delete_on'),
            'inactivity_failed_at' => $testo('inactivity_failed_at'),
            'scadenza' => (string) $r['scadenza'],
        ];
    }
}
