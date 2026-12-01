<?php

declare(strict_types=1);

/**
 * La struttura del database (01/12): una installazione nuova da
 * database/schema.sql e' uguale al database con tutte le migrazioni
 * (tabelle, colonne, tipi, valori predefiniti, ordinamento, indici, chiavi
 * esterne); ogni tabella ha l'ordinamento utf8mb4_unicode_ci scritto, non
 * lasciato al server; la connessione fissa la modalita' rigorosa.
 *
 * Crea un database di prova (<DB_NAME>_schema_prova) e lo toglie alla fine.
 *
 * Esecuzione:  php tests/database_struttura_test.php
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';
define('LMS_INSTALLER', true);
require __DIR__ . '/../public/install/Installer.php';

use App\Core\Database;
use App\Core\Env;

$ok = 0;
$fail = 0;

function check(string $label, bool $condition, string $dettaglio = ''): void
{
    global $ok, $fail;
    $condition ? $ok++ : $fail++;
    echo ($condition ? '  OK   ' : '  FAIL ') . $label . PHP_EOL;

    if (!$condition && $dettaglio !== '') {
        echo '         · ' . $dettaglio . PHP_EOL;
    }
}

$radice = dirname(__DIR__);

// L'ordinamento scritto in ogni CREATE TABLE (commenti esclusi).
$senza = [];
foreach (array_merge([$radice . '/database/schema.sql'], glob($radice . '/database/migrations/*.sql') ?: []) as $file) {
    $sql = (string) preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($file));
    preg_match_all('/CREATE TABLE.*?\)\s*ENGINE[^;]*;/s', $sql, $m);
    foreach ($m[0] as $create) {
        if (!str_contains($create, 'COLLATE=utf8mb4_unicode_ci')) {
            preg_match('/CREATE TABLE (?:IF NOT EXISTS )?`?(\w+)/', $create, $t);
            $senza[] = basename($file) . ': ' . ($t[1] ?? '?');
        }
    }
}
check('ogni CREATE TABLE fissa COLLATE=utf8mb4_unicode_ci', $senza === [], implode(', ', array_slice($senza, 0, 8)));

$pdo = Database::connection();
$modo = (string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
check('la connessione e\' in modalita\' rigorosa', str_contains($modo, 'STRICT_TRANS_TABLES'), $modo);

// Ogni colonna intera …_id ha la sua chiave esterna (01/12): quelle di testo
// sono identificativi di servizi esterni (Stripe, Google).
$senzaChiave = $pdo->query("SELECT CONCAT(c.table_name, '.', c.column_name) FROM information_schema.columns c
    LEFT JOIN information_schema.key_column_usage k ON k.table_schema = c.table_schema AND k.table_name = c.table_name
        AND k.column_name = c.column_name AND k.referenced_table_name IS NOT NULL
    WHERE c.table_schema = DATABASE() AND c.column_name LIKE '%\\_id' AND c.data_type IN ('int', 'bigint', 'smallint', 'mediumint')
        AND k.column_name IS NULL")->fetchAll(PDO::FETCH_COLUMN);
check('ogni colonna intera …_id ha la sua chiave esterna', $senzaChiave === [], implode(', ', $senzaChiave));

// Installazione nuova contro database migrato.
$vero = Env::get('DB_NAME', 'lms');
$prova = $vero . '_schema_prova';
$pdo->exec("DROP DATABASE IF EXISTS `{$prova}`");
$pdo->exec("CREATE DATABASE `{$prova}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
    $nuovo = new PDO(sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', Env::get('DB_HOST', '127.0.0.1'), $prova),
        Env::get('DB_USER', 'root'), Env::get('DB_PASS', ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    (new Installer($radice))->importSchema($nuovo);

    $foto = static function (string $db) use ($pdo): array {
        $righe = [];
        $q = static fn (string $sql) => $pdo->query($sql)->fetchAll(PDO::FETCH_NUM);
        foreach ($q("SELECT table_name, engine, table_collation FROM information_schema.tables WHERE table_schema = '{$db}'") as $r) {
            $righe[] = 'tabella ' . $r[0] . ': ' . $r[1] . ' ' . $r[2];
        }
        foreach ($q("SELECT table_name, column_name, column_type, is_nullable, IFNULL(column_default, '-'), extra, IFNULL(collation_name, '') FROM information_schema.columns WHERE table_schema = '{$db}'") as $r) {
            $righe[] = 'colonna ' . $r[0] . '.' . $r[1] . ': ' . implode(' ', array_slice($r, 2));
        }
        foreach ($q("SELECT table_name, index_name, non_unique, GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema = '{$db}' GROUP BY table_name, index_name, non_unique") as $r) {
            $righe[] = 'indice ' . $r[0] . ' (' . $r[3] . ')' . ($r[2] === '0' || $r[2] === 0 ? ' unico' : '');
        }
        foreach ($q("SELECT k.table_name, k.column_name, k.referenced_table_name, r.delete_rule FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name WHERE k.table_schema = '{$db}'") as $r) {
            $righe[] = 'chiave ' . $r[0] . '.' . $r[1] . ' -> ' . $r[2] . ' ' . $r[3];
        }
        sort($righe);

        return $righe;
    };
    $a = $foto($prova);
    $b = $foto($vero);
    $soloSchema = array_values(array_diff($a, $b));
    $soloMigrato = array_values(array_diff($b, $a));
    check('schema.sql e il database migrato hanno la stessa struttura', $soloSchema === [] && $soloMigrato === [],
        'solo in schema.sql: ' . implode(' | ', array_slice($soloSchema, 0, 4)) . ' — solo nel migrato: ' . implode(' | ', array_slice($soloMigrato, 0, 4)));
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS `{$prova}`");
}

echo PHP_EOL . "Totale: {$ok} superati, {$fail} falliti" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
