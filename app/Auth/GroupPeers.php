<?php

declare(strict_types=1);

namespace App\Auth;

use App\Core\Database;

/**
 * Chi vede la pagina di un gruppo, e chi vede la foto del profilo di chi.
 *
 * Le due domande stanno nella stessa classe perche' sono la stessa regola
 * guardata da due lati: la pagina del gruppo mostra le foto dei suoi
 * partecipanti, e una foto si vede solo da chi quella pagina la puo' aprire.
 * Scritte in due posti direbbero presto due cose diverse.
 *
 * LA REGOLA, decisa da Elena il 06/10:
 *   - l'amministratore vede tutto;
 *   - i partecipanti di un gruppo vedono la pagina del gruppo e le foto dei
 *     compagni;
 *   - il tutor del gruppo e' parte del gruppo anche se non ne e' membro:
 *     vede la pagina e le foto, e la sua foto sta al centro del cerchio,
 *     quindi la vedono i partecipanti;
 *   - ognuno vede la propria foto, anche senza gruppi: e' quella della barra
 *     laterale e del profilo;
 *   - la foto dell'amministratore la vedono tutti gli utenti che hanno fatto
 *     accesso (17/12, Alessandro: «L'amministratore e' super partes»). Senza,
 *     una domanda del giro del cerchio fatta da un amministratore che non e'
 *     nel gruppo mostrava ai partecipanti un'immagine rotta. Fuori dalla
 *     piattaforma resta invisibile, come tutte le foto.
 *
 * Chi **non** c'e': l'assistente. Affianca il tutor nei report, ma Elena non
 * l'ha incluso fra chi vede le foto, e nessuna pagina dello staff le mostra.
 * Aggiungerlo e' una decisione, non una correzione.
 *
 * La condizione «stare nello stesso gruppo» e' scritta una volta sola, in
 * SQL: un utente fa parte di un gruppo se ne e' membro **oppure** se ne e' il
 * tutor.
 */
final class GroupPeers
{
    /**
     * Gruppi di cui un utente fa parte, come membro o come tutor. E' il
     * frammento che entrambe le domande riusano.
     */
    private const PARTE_DI = "SELECT gm.group_id FROM group_members gm WHERE gm.user_id = %s
                              UNION
                              SELECT g.id FROM `groups` g WHERE g.tutor_id = %s";

    public static function canViewGroup(int $viewerId, int $groupId): bool
    {
        if (Auth::hasRole('admin')) {
            return true;
        }

        $sql = 'SELECT 1 FROM (' . sprintf(self::PARTE_DI, ':v1', ':v2') . ') parte
                WHERE parte.group_id = :g LIMIT 1';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute(['v1' => $viewerId, 'v2' => $viewerId, 'g' => $groupId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Dei gruppi dati, quelli che chi guarda puo' aprire: la stessa regola
     * di canViewGroup(), in una query per tutto l'elenco.
     *
     * @param int[] $groupIds
     * @return int[]
     */
    public static function viewableGroups(int $viewerId, array $groupIds): array
    {
        $groupIds = array_values(array_unique(array_map('intval', $groupIds)));

        if ($groupIds === [] || Auth::hasRole('admin')) {
            return $groupIds;
        }

        $parte = Database::connection()->prepare(sprintf(self::PARTE_DI, ':v1', ':v2'));
        $parte->execute(['v1' => $viewerId, 'v2' => $viewerId]);
        $suoi = array_map('intval', $parte->fetchAll(\PDO::FETCH_COLUMN));

        return array_values(array_intersect($groupIds, $suoi));
    }

    public static function canSeeAvatar(int $viewerId, int $ownerId): bool
    {
        return in_array($ownerId, self::fotoVisibili($viewerId, [$ownerId]), true);
    }

    /**
     * Di un elenco di persone, quelle di cui chi guarda vede la foto: la
     * regola di canSeeAvatar(), in una query per tutto l'elenco (18/12). La
     * pagina del gruppo la usa per non mostrare una foto che il server poi
     * rifiuta (l'immagine rotta): per esempio quella di chi ha posto una
     * domanda al gruppo e del gruppo non fa piu' parte.
     *
     * @param int[] $ownerIds
     * @return int[]
     */
    public static function fotoVisibili(int $viewerId, array $ownerIds): array
    {
        $ownerIds = array_values(array_unique(array_filter(array_map('intval', $ownerIds), static fn (int $id): bool => $id > 0)));

        if ($ownerIds === [] || Auth::hasRole('admin')) {
            return $ownerIds;
        }

        $segnaposti = [];
        $valori = ['v0' => $viewerId, 'v1' => $viewerId, 'v2' => $viewerId, 'v3' => $viewerId, 'v4' => $viewerId];

        foreach ($ownerIds as $i => $id) {
            $segnaposti[] = ':o' . $i;
            $valori['o' . $i] = $id;
        }

        $suoiGruppi = sprintf(self::PARTE_DI, ':v1', ':v2');
        $suoiGruppi2 = sprintf(self::PARTE_DI, ':v3', ':v4');
        $stmt = Database::connection()->prepare(
            'SELECT u.id FROM users u
              WHERE u.id IN (' . implode(', ', $segnaposti) . ')
                AND (u.id = :v0
                     OR u.role = \'admin\'
                     OR u.id IN (SELECT gm.user_id FROM group_members gm WHERE gm.group_id IN (' . $suoiGruppi . '))
                     OR u.id IN (SELECT g.tutor_id FROM `groups` g WHERE g.id IN (' . $suoiGruppi2 . ')))'
        );
        $stmt->execute($valori);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }
}
