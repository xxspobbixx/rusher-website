<?php
// PDO-Datenbankverbindung (Singleton). Nur Prepared Statements verwenden.
// v6: Tabellen-Präfix — der Code schreibt Tabellennamen als {tabelle}
// (z. B. FROM {members}). Diese PDO-Unterklasse ersetzt die Platzhalter
// beim Ausführen durch DB_PREFIX + Tabellenname. Mit leerem Präfix
// (Standard) ändert sich nichts; mit z. B. "r2510_" greift der Installer
// auf Tabellen wie r2510_members zu, ohne dass jede Abfrage angefasst
// werden muss. Direkte Tabellennamen ohne {} (z. B. information_schema)
// werden nicht umgeschrieben.
declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (!defined('DB_PREFIX')) {
    define('DB_PREFIX', '');
}

class R2510PDO extends PDO
{
    /** Ersetzt {tabellenname} durch Präfix + Tabellenname. */
    public static function rewriteSql(string $sql): string
    {
        $prefix = (string) DB_PREFIX;
        if ($prefix === '') {
            return str_replace(['{', '}'], '', $sql);
        }
        return (string) preg_replace_callback(
            '/\{([a-z_]+)\}/',
            static fn(array $m): string => $prefix . $m[1],
            $sql
        );
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(self::rewriteSql($query), $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return parent::query(self::rewriteSql($query), $fetchMode, ...$fetchModeArgs);
    }

    public function exec(string $statement): int|false
    {
        return parent::exec(self::rewriteSql($statement));
    }
}

function getPDO(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new R2510PDO($dsn, DB_USER, DB_PASS, $options);
    return $pdo;
}
