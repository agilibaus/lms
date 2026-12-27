<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Gli incontri dal vivo che servono per completare un corso (27/12,
 * Alessandro). Un corso dice quanti ne prevede
 * (`courses.incontri_previsti`); se non lo dice, gli incontri non contano e
 * tutto resta come prima. Se lo dice, lo studente deve essere presente a
 * tutti.
 *
 * QUALI. Gli incontri su un modulo del corso: quelli dei suoi gruppi e
 * quelli di tutto il corso. Un incontro del solo gruppo non ha un corso, e
 * non conta.
 *
 * QUANTI. Quelli previsti, o quelli in calendario se sono di piu'. Finche'
 * in calendario sono meno, il corso aspetta gli altri: senza il numero, chi
 * finisce le lezioni prima che il tutor programmi l'ultimo incontro
 * risulterebbe presente a tutti.
 *
 * QUANDO E' FATTO. A incontro finito, se lo studente risulta presente: chi
 * preme «Entra» non ha ancora partecipato, e l'attestato non parte prima
 * della fine. Quelli finiti prima che lo studente si iscrivesse, o entrasse
 * nel gruppo, valgono come fatti: non poteva esserci.
 *
 * Sono espressioni SQL sull'iscrizione `$e` (`enrollments`), come
 * `EnrollmentModel::requisiti`.
 */
final class IncontriPrevistiModel
{
    /** Il numero piu' alto che si puo' indicare in un corso. */
    public const MAX = 99;

    private const PRIMA_DI_LUI = '(ls_i.ends_at <= %e.enrolled_at OR COALESCE(gm_i.joined_at >= ls_i.ends_at, 0))';
    private const FATTO = '(' . self::PRIMA_DI_LUI . ' OR (ls_i.ends_at <= NOW() AND a_i.joined_at IS NOT NULL))';
    private const PERSO = '(NOT ' . self::PRIMA_DI_LUI . ' AND ls_i.ends_at <= NOW() AND a_i.joined_at IS NULL)';

    private const UNIONI =
        'INNER JOIN modules m_i ON m_i.id = ls_i.module_id
         LEFT JOIN group_members gm_i ON gm_i.group_id = ls_i.group_id AND gm_i.user_id = %e.user_id
         LEFT JOIN live_session_attendance a_i ON a_i.session_id = ls_i.id AND a_i.user_id = %e.user_id
         WHERE m_i.course_id = %e.course_id AND (ls_i.group_id IS NULL OR gm_i.user_id IS NOT NULL)';

    /** Gli incontri del corso che riguardano lo studente dell'iscrizione. */
    private const DELL_ISCRITTO = 'FROM live_sessions ls_i ' . self::UNIONI;

    /** Il numero previsto dal corso, o NULL se gli incontri non contano. */
    public static function previsti(string $e = 'e'): string
    {
        return "(SELECT c_i.incontri_previsti FROM courses c_i WHERE c_i.id = {$e}.course_id)";
    }

    public static function fatti(string $e = 'e'): string
    {
        return self::su($e, '(SELECT COUNT(*) ' . self::DELL_ISCRITTO . ' AND ' . self::FATTO . ')');
    }

    /** Quelli finiti in cui risulta assente. */
    public static function persi(string $e = 'e'): string
    {
        return self::su($e, '(SELECT COUNT(*) ' . self::DELL_ISCRITTO . ' AND ' . self::PERSO . ')');
    }

    /** Quanti ne servono; NULL se gli incontri non contano. */
    public static function totale(string $e = 'e'): string
    {
        return self::su($e, 'GREATEST(' . self::previsti($e) . ', (SELECT COUNT(*) ' . self::DELL_ISCRITTO . '))');
    }

    /**
     * Che cosa manca a uno studente, per l'avviso nella pagina del corso:
     * gli incontri persi, quelli da fare e quanti non sono ancora in
     * calendario. null se il corso non ne prevede.
     *
     * @return array{persi: list<array<string, mixed>>, futuri: list<array<string, mixed>>, senza_data: int}|null
     */
    public static function mancanti(int $userId, int $courseId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::previsti() . ' AS previsti FROM enrollments e WHERE e.user_id = :u AND e.course_id = :c'
        );
        $stmt->execute(['u' => $userId, 'c' => $courseId]);
        $previsti = $stmt->fetchColumn();

        if ($previsti === false || $previsti === null) {
            return null;
        }

        $stmt = Database::connection()->prepare(
            self::su('e', 'SELECT ls_i.title, ls_i.starts_at, ls_i.ends_at, ' . self::FATTO . ' AS fatto, ' . self::PERSO . ' AS perso
             FROM enrollments e
             INNER JOIN live_sessions ls_i
             ' . self::UNIONI . ' AND e.user_id = :u AND e.course_id = :c
             ORDER BY ls_i.starts_at, ls_i.id')
        );
        $stmt->execute(['u' => $userId, 'c' => $courseId]);
        $tutti = $stmt->fetchAll();

        return [
            'persi' => array_values(array_filter($tutti, static fn (array $i): bool => (int) $i['perso'] === 1)),
            'futuri' => array_values(array_filter($tutti, static fn (array $i): bool => (int) $i['perso'] === 0 && (int) $i['fatto'] === 0)),
            'senza_data' => max(0, (int) $previsti - count($tutti)),
        ];
    }

    /**
     * Per ogni corso del gruppo che prevede incontri, quanti ne prevede e
     * quanti sono in calendario (`deiGruppi`).
     *
     * @return array<int, array{previsti: int, in_calendario: int, corso: string}> chiave: id del corso
     */
    public static function delGruppo(int $groupId): array
    {
        $conti = [];

        foreach (self::deiGruppi([$groupId])[$groupId] ?? [] as $courseId => $c) {
            if ($c['previsti'] !== null) {
                $conti[$courseId] = ['previsti' => $c['previsti']] + $c;
            }
        }

        return $conti;
    }

    /**
     * Per ogni gruppo i suoi corsi, con gli incontri previsti (null: non
     * contano) e quelli in calendario: del gruppo e di tutto il corso, fatti
     * e da fare (`ContoIncontri`).
     *
     * @param list<int> $groupIds
     * @return array<int, array<int, array{previsti: int|null, in_calendario: int, corso: string}>> chiavi: gruppo, corso
     */
    public static function deiGruppi(array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }

        $righe = Database::connection()->query(
            'SELECT gca.group_id, c.id, c.title, c.incontri_previsti,
                    (SELECT COUNT(*) FROM live_sessions ls
                     INNER JOIN modules m ON m.id = ls.module_id
                     WHERE m.course_id = c.id AND (ls.group_id IS NULL OR ls.group_id = gca.group_id)) AS in_calendario
             FROM group_course_access gca
             INNER JOIN courses c ON c.id = gca.course_id
             WHERE gca.group_id IN (' . implode(',', array_map('intval', $groupIds)) . ')'
        )->fetchAll();
        $conti = [];

        foreach ($righe as $r) {
            $conti[(int) $r['group_id']][(int) $r['id']] = [
                'previsti' => $r['incontri_previsti'] === null ? null : (int) $r['incontri_previsti'],
                'in_calendario' => (int) $r['in_calendario'],
                'corso' => (string) $r['title'],
            ];
        }

        return $conti;
    }

    private static function su(string $e, string $sql): string
    {
        return str_replace('%e', $e, $sql);
    }
}
