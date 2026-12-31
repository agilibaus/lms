<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Gli incontri dal vivo nel completamento di un corso (27/12,
 * Alessandro). Se il corso lo chiede (`courses.incontri_contano`), lo
 * studente deve essere presente a tutti quelli in calendario; se no, gli
 * incontri non contano e tutto resta come prima.
 *
 * QUALI. Gli incontri su un modulo del corso: quelli dei suoi gruppi e
 * quelli di tutto il corso. Un incontro del solo gruppo non ha un corso, e
 * non conta.
 *
 * QUANTI. Quelli in calendario: metterceli tutti all'inizio e' compito del
 * tutor (`CalendarioIncontri` gli dice quando e' l'ultimo). Almeno uno: finche'
 * il calendario e' vuoto il corso non si completa, o chi finisce le lezioni
 * prima che il tutor cominci a programmare avrebbe subito l'attestato. Il
 * numero previsto, scritto nel corso, e' durato un giorno: andava
 * confrontato con il calendario, e complicava tutto.
 *
 * QUANDO E' FATTO. A incontro finito, se lo studente risulta presente: chi
 * preme «Entra» non ha ancora partecipato, e l'attestato non parte prima
 * della fine. Quelli finiti prima che lo studente si iscrivesse, o entrasse
 * nel gruppo, valgono come fatti: non poteva esserci.
 *
 * Sono espressioni SQL sull'iscrizione `$e` (`enrollments`), come
 * `EnrollmentModel::requisiti`.
 */
final class IncontriCorsoModel
{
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

    /** Vero (1) se nel corso gli incontri contano. */
    public static function contano(string $e = 'e'): string
    {
        return "(SELECT c_i.incontri_contano FROM courses c_i WHERE c_i.id = {$e}.course_id)";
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

    /** Quanti ne servono, almeno uno; NULL se gli incontri non contano. */
    public static function totale(string $e = 'e'): string
    {
        return self::su($e, 'IF(' . self::contano($e) . ', GREATEST(1, (SELECT COUNT(*) ' . self::DELL_ISCRITTO . ')), NULL)');
    }

    /**
     * Che cosa manca a uno studente, per l'avviso nella pagina del corso:
     * gli incontri persi, quelli da fare, e se in calendario non ce n'e'
     * ancora nessuno. null se nel corso gli incontri non contano.
     *
     * @return array{persi: list<array<string, mixed>>, futuri: list<array<string, mixed>>, nessuno: bool}|null
     */
    public static function mancanti(int $userId, int $courseId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::contano() . ' AS contano FROM enrollments e WHERE e.user_id = :u AND e.course_id = :c'
        );
        $stmt->execute(['u' => $userId, 'c' => $courseId]);

        if ((int) $stmt->fetchColumn() === 0) {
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
            'nessuno' => $tutti === [],
        ];
    }

    /**
     * I corsi di un gruppo in cui gli incontri contano, con quanti ne ha in
     * calendario (suoi e di tutto il corso, fatti e da fare) e la fine
     * dell'ultimo.
     *
     * @return array<int, array{quanti: int, ultimo: string|null, questionari: bool, attestato: bool}> chiave: id del corso
     */
    public static function delGruppo(int $groupId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT c.id, c.completato_con, c.rilascia_attestato, COUNT(ls.id) AS quanti, MAX(ls.ends_at) AS ultimo
             FROM group_course_access gca
             INNER JOIN courses c ON c.id = gca.course_id AND c.incontri_contano = 1
             LEFT JOIN modules m ON m.course_id = c.id
             LEFT JOIN live_sessions ls ON ls.module_id = m.id AND (ls.group_id IS NULL OR ls.group_id = gca.group_id)
             WHERE gca.group_id = :g
             GROUP BY c.id, c.completato_con, c.rilascia_attestato"
        );
        $stmt->execute(['g' => $groupId]);
        $corsi = [];

        foreach ($stmt->fetchAll() as $r) {
            $corsi[(int) $r['id']] = [
                'quanti' => (int) $r['quanti'],
                'ultimo' => $r['ultimo'] === null ? null : (string) $r['ultimo'],
                'questionari' => $r['completato_con'] === 'questionari',
                'attestato' => (int) $r['rilascia_attestato'] === 1,
            ];
        }

        return $corsi;
    }

    private static function su(string $e, string $sql): string
    {
        return str_replace('%e', $e, $sql);
    }
}
