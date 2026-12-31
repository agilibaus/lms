<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * L'avviso al gruppo (28/12, Alessandro): un messaggio breve in cima a «I
 * miei corsi» dei partecipanti, finche' ciascuno non preme «Ho letto».
 *
 * Uno solo per gruppo (la chiave unica): per scriverne un altro si toglie
 * quello in corso. Cambiandone il testo (31/12) ricompare a tutti come
 * nuovo, se no chi l'ha gia' letto non vedrebbe la correzione. Passata la data di fine non c'e' piu' per nessuno, e il primo
 * avviso nuovo ne prende il posto. Togliendolo se ne vanno anche le letture.
 *
 * Chi puo' scriverlo lo dice `App\Core\GiroDelCerchio::modera()`, come per la
 * domanda del giro: l'Amministratore e il tutor del gruppo.
 */
final class GroupNoticeModel
{
    public const MAX_TESTO = 300;

    /** I giorni proposti nel modulo. */
    public const GIORNI = 7;

    private const IN_CORSO = 'n.visible_until >= CURDATE()';

    /**
     * L'avviso in corso di un gruppo.
     *
     * @return array<string, mixed>|null
     */
    public static function inCorso(int $groupId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT n.id, n.notice, n.visible_until, n.created_at
             FROM group_notices n
             WHERE n.group_id = :g AND ' . self::IN_CORSO
        );
        $stmt->execute(['g' => $groupId]);

        return $stmt->fetch() ?: null;
    }

    /**
     * Gli avvisi dei suoi gruppi che la persona non ha ancora letto, dal piu'
     * recente.
     *
     * @return list<array<string, mixed>>
     */
    public static function daLeggere(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT n.id, n.notice, g.name AS group_name, u.first_name AS author_first_name
             FROM group_members gm
             INNER JOIN group_notices n ON n.group_id = gm.group_id AND ' . self::IN_CORSO . '
             INNER JOIN `groups` g ON g.id = n.group_id
             LEFT JOIN users u ON u.id = n.author_id
             LEFT JOIN group_notice_reads r ON r.notice_id = n.id AND r.user_id = gm.user_id
             WHERE gm.user_id = :u AND r.notice_id IS NULL
             ORDER BY n.created_at DESC, n.id DESC'
        );
        $stmt->execute(['u' => $userId]);

        return array_values($stmt->fetchAll());
    }

    /**
     * I partecipanti di oggi, divisi fra chi ha premuto «Ho letto» e chi no.
     *
     * @return array{si: list<string>, no: list<string>} nomi e cognomi
     */
    public static function letture(int $noticeId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT u.full_name, r.read_at
             FROM group_notices n
             INNER JOIN group_members gm ON gm.group_id = n.group_id
             INNER JOIN users u ON u.id = gm.user_id
             LEFT JOIN group_notice_reads r ON r.notice_id = n.id AND r.user_id = gm.user_id
             WHERE n.id = :n
             ORDER BY u.full_name, u.email'
        );
        $stmt->execute(['n' => $noticeId]);
        $letture = ['si' => [], 'no' => []];

        foreach ($stmt->fetchAll() as $r) {
            $letture[$r['read_at'] !== null ? 'si' : 'no'][] = (string) $r['full_name'];
        }

        return $letture;
    }

    /** Falso se nel frattempo il gruppo ha gia' un avviso in corso. */
    public static function crea(int $groupId, int $authorId, string $testo, string $finoAl): bool
    {
        $pdo = Database::connection();
        $pdo->prepare('DELETE FROM group_notices WHERE group_id = :g AND visible_until < CURDATE()')
            ->execute(['g' => $groupId]);

        // IGNORE: due invii insieme non fanno due avvisi, e il secondo non e' un errore.
        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO group_notices (group_id, author_id, notice, visible_until) VALUES (:g, :a, :t, :f)'
        );
        $stmt->execute(['g' => $groupId, 'a' => $authorId, 't' => $testo, 'f' => $finoAl]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Cambia l'avviso in corso. Un testo diverso e' un avviso nuovo, dello
     * stesso autore: le letture se ne vanno con quello di prima, e un «Ho
     * letto» premuto su una pagina rimasta aperta non vale per questo. Con
     * lo stesso testo cambia solo la data, e le letture restano.
     *
     * @return bool|null vero se ricompare a tutti; null se non c'e' piu' un avviso in corso
     */
    public static function modifica(int $groupId, string $testo, string $finoAl): ?bool
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT n.id, n.author_id, n.notice FROM group_notices n
                 WHERE n.group_id = :g AND ' . self::IN_CORSO . ' FOR UPDATE'
            );
            $stmt->execute(['g' => $groupId]);
            $avviso = $stmt->fetch();
            $nuovo = null;

            if ($avviso !== false) {
                $nuovo = (string) $avviso['notice'] !== $testo;

                if ($nuovo) {
                    $pdo->prepare('DELETE FROM group_notices WHERE id = :id')->execute(['id' => $avviso['id']]);
                    $pdo->prepare('INSERT INTO group_notices (group_id, author_id, notice, visible_until) VALUES (:g, :a, :t, :f)')
                        ->execute(['g' => $groupId, 'a' => $avviso['author_id'], 't' => $testo, 'f' => $finoAl]);
                } else {
                    $pdo->prepare('UPDATE group_notices SET visible_until = :f WHERE id = :id')
                        ->execute(['f' => $finoAl, 'id' => $avviso['id']]);
                }
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();

            throw $e;
        }

        return $nuovo;
    }

    public static function togli(int $groupId): void
    {
        Database::connection()->prepare('DELETE FROM group_notices WHERE group_id = :g')->execute(['g' => $groupId]);
    }

    /** Solo se l'avviso e' di un suo gruppo; premuto due volte resta la prima. */
    public static function segnaLetto(int $noticeId, int $userId): void
    {
        Database::connection()->prepare(
            'INSERT IGNORE INTO group_notice_reads (notice_id, user_id)
             SELECT n.id, gm.user_id
             FROM group_notices n
             INNER JOIN group_members gm ON gm.group_id = n.group_id
             WHERE n.id = :n AND gm.user_id = :u'
        )->execute(['n' => $noticeId, 'u' => $userId]);
    }
}
