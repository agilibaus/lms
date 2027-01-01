<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Le date dei moduli per gruppo (26/10, Alessandro, conflitto 3): tabella
 * `group_module_dates`. Una riga = il gruppo ha la sua data per quel
 * modulo; nessuna riga = segue la data del corso. Quale data vale per lo
 * studente lo dice `ModuleModel::dataPer`.
 */
final class GroupModuleDateModel
{
    /**
     * Le date del gruppo per i moduli di un corso.
     *
     * @return array<int, string> chiave: id del modulo
     */
    public static function forGroupCourse(int $groupId, int $courseId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT d.module_id, d.available_from
             FROM group_module_dates d
             INNER JOIN modules m ON m.id = d.module_id
             WHERE d.group_id = :g AND m.course_id = :c'
        );
        $stmt->execute(['g' => $groupId, 'c' => $courseId]);
        $out = [];

        foreach ($stmt->fetchAll() as $r) {
            $out[(int) $r['module_id']] = (string) $r['available_from'];
        }

        return $out;
    }

    /**
     * Quanti moduli di ogni corso del gruppo sono gia' aperti per una data
     * del corso pensata per altri (26/12, Alessandro): passata, senza una
     * data del gruppo, e gia' passata quando il corso e' stato assegnato. E'
     * il gruppo di una nuova edizione che eredita le date della precedente.
     * Un gruppo che segue le date del corso mentre arrivano non conta: i
     * suoi moduli si aprono quando devono. Fuori la verifica finale, che si
     * apre a moduli completati.
     *
     * @return array<int, int> chiave: id del corso; solo quelli con almeno uno
     */
    public static function giaAperti(int $groupId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.course_id, COUNT(*) AS quanti
             FROM group_course_access gca
             INNER JOIN modules m ON m.course_id = gca.course_id AND m.is_final = 0
             LEFT JOIN group_module_dates d ON d.module_id = m.id AND d.group_id = gca.group_id
             WHERE gca.group_id = :g AND d.module_id IS NULL
               AND m.available_from <= NOW() AND m.available_from <= gca.granted_at
             GROUP BY m.course_id'
        );
        $stmt->execute(['g' => $groupId]);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    /**
     * Salva le date del gruppo per i moduli del corso: quelle date si
     * scrivono, quelle vuote (null) si tolgono, e il gruppo torna a seguire
     * il corso. Un id che non e' un modulo del corso si ignora.
     *
     * @param array<int, ?string> $date chiave: id del modulo
     */
    public static function save(int $groupId, int $courseId, array $date): void
    {
        $db = Database::connection();
        $moduli = array_map(static fn (array $m): int => (int) $m['id'], ModuleModel::forCourse($courseId));
        $scrivi = $db->prepare(
            'INSERT INTO group_module_dates (group_id, module_id, available_from) VALUES (:g, :m, :d)
             ON DUPLICATE KEY UPDATE available_from = VALUES(available_from)'
        );
        $togli = $db->prepare('DELETE FROM group_module_dates WHERE group_id = :g AND module_id = :m');

        $db->beginTransaction();

        foreach ($moduli as $moduleId) {
            $data = $date[$moduleId] ?? null;

            if ($data === null) {
                $togli->execute(['g' => $groupId, 'm' => $moduleId]);
            } else {
                $scrivi->execute(['g' => $groupId, 'm' => $moduleId, 'd' => $data]);
            }
        }

        $db->commit();
    }

    /**
     * Quando si aprono, per ogni studente, i moduli che hanno la data di
     * questo gruppo (01/01/2027, `App\Core\DateDelGruppo`): gli iscritti del
     * gruppo che non hanno finito il corso, o uno solo, in tutti i corsi del
     * gruppo o in uno.
     *
     * @return array<string, array{utente: int, modulo: int, data: ?string, aperto: bool}>
     */
    public static function aperture(int $groupId, ?int $userId = null, ?int $courseId = null): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT gm.user_id AS utente, m.id AS modulo
               FROM group_module_dates d
              INNER JOIN modules m ON m.id = d.module_id
              INNER JOIN courses c ON c.id = m.course_id AND c.is_published = 1
              INNER JOIN group_course_access gca ON gca.group_id = d.group_id AND gca.course_id = m.course_id
              INNER JOIN group_members gm ON gm.group_id = d.group_id
              INNER JOIN enrollments e ON e.user_id = gm.user_id AND e.course_id = m.course_id AND e.completed_at IS NULL
              WHERE d.group_id = :g'
            . ($userId === null ? '' : ' AND gm.user_id = :u')
            . ($courseId === null ? '' : ' AND m.course_id = :c')
        );
        $stmt->execute(['g' => $groupId] + ($userId === null ? [] : ['u' => $userId]) + ($courseId === null ? [] : ['c' => $courseId]));

        $chi = [];

        foreach ($stmt->fetchAll() as $r) {
            $chi[$r['utente'] . '-' . $r['modulo']] = ['utente' => (int) $r['utente'], 'modulo' => (int) $r['modulo']];
        }

        return self::apertureDi($chi);
    }

    /**
     * Le aperture di adesso per gli stessi studenti e moduli.
     *
     * @param array<string, array{utente: int, modulo: int}> $chi con chiave «utente-modulo»
     * @return array<string, array{utente: int, modulo: int, data: ?string, aperto: bool}>
     */
    public static function apertureDi(array $chi): array
    {
        if ($chi === []) {
            return [];
        }

        $data = ModuleModel::dataPer('u.id');
        $righe = Database::connection()->query(
            "SELECT u.id AS utente, m.id AS modulo, {$data} AS apre, ({$data} IS NULL OR {$data} <= NOW()) AS aperto
               FROM users u CROSS JOIN modules m
              WHERE u.id IN (" . implode(', ', array_unique(array_column($chi, 'utente'))) . ')
                AND m.id IN (' . implode(', ', array_unique(array_column($chi, 'modulo'))) . ')'
        )->fetchAll();

        $aperture = [];

        foreach ($righe as $r) {
            $chiave = $r['utente'] . '-' . $r['modulo'];

            if (isset($chi[$chiave])) {
                $aperture[$chiave] = [
                    'utente' => (int) $r['utente'],
                    'modulo' => (int) $r['modulo'],
                    'data' => $r['apre'] === null ? null : (string) $r['apre'],
                    'aperto' => (int) $r['aperto'] === 1,
                ];
            }
        }

        return $aperture;
    }
}
