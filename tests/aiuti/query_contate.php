<?php

declare(strict_types=1);

/**
 * Conta le query del database fatte da un pezzo di codice, per i test che
 * controllano che una pagina non ne faccia una per riga.
 *
 *   require __DIR__ . '/aiuti/query_contate.php';
 *   $n = contaQuery(fn () => LiveScope::elencoDiUtente($id));
 */

use App\Core\Database;
use App\Core\Env;

/** Connessione che conta le query. */
final class PdoContato extends PDO
{
    public int $query = 0;

    /** Le sole letture (SELECT): le scritture crescono con le risposte salvate. */
    public int $letture = 0;

    /** @var list<string> il testo delle query, per contare quelle di un tipo */
    public array $testi = [];

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->query++;
        $this->letture += preg_match('/^\s*SELECT/i', $query);
        $this->testi[] = $query;

        return parent::prepare($query, $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        $this->query++;
        $this->letture += preg_match('/^\s*SELECT/i', $query);
        $this->testi[] = $query;

        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args);
    }
}

/**
 * Le query fatte da $codice. Due esecuzioni di fila, contata la seconda:
 * le memorie di classe (impostazioni, sessione) sono piene in tutte le
 * misure. Quelle di Auth riguardano l'utente e si svuotano prima.
 */
function contaQuery(callable $codice): int
{
    $contata = installaContatore();

    $auth = new ReflectionClass(App\Auth\Auth::class);
    foreach ($auth->getDefaultProperties() as $nome => $valore) {
        if ($auth->getProperty($nome)->isStatic()) {
            $auth->setStaticPropertyValue($nome, $valore);
        }
    }

    $istanza = new ReflectionProperty(Database::class, 'instance');
    $prima = $istanza->getValue();
    $istanza->setValue(null, $contata);
    try {
        for ($volta = 0; $volta < 2; $volta++) {
            $contata->query = 0;
            $contata->letture = 0;
            $contata->testi = [];
            $codice();
        }
    } finally {
        $istanza->setValue(null, $prima);
    }

    return $contata->query;
}

/**
 * La connessione che conta, una per processo. Senza argomenti la crea e
 * basta; `installaContatore(true)` la mette anche al posto di quella di
 * Database, per il codice che finisce con un exit (un redirect).
 */
function installaContatore(bool $alPosto = false): PdoContato
{
    static $contata = null;
    if ($contata === null) {
        $contata = new PdoContato(
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', Env::get('DB_HOST', '127.0.0.1'), Env::get('DB_NAME', 'lms')),
            Env::get('DB_USER', 'root'),
            Env::get('DB_PASS', ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
        $contata->exec("SET time_zone = '" . date('P') . "'");
        $contata->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    }
    if ($alPosto) {
        (new ReflectionProperty(Database::class, 'instance'))->setValue(null, $contata);
    }

    return $contata;
}
