<?php
// E2E-Regressionstest für den v7.3.1-Hotfix (CLI, nur PHP + PDO + mysql-CLI).
//
// Was der Test prüft:
//  A) Die ALTE (v7.3) migrate-v7.2-to-v7.3.sql schlägt mit einer v7.2-DB,
//     die Badge-/Streak-/Umfrage-Benachrichtigungen enthält, fehl
//     (Warning 1265) — das ist der Live-Fehler vom 2026-12-10, der Test
//     hätte ihn vor dem Release gefunden.
//  B) Die GEFIXTE migrate-v7.2-to-v7.3.sql (aus dem v7.3.1-Paket) läuft mit
//     denselben Seed-Zeilen durch; die Zeilen behalten ihre Typen.
//  C) Halb aktualisierte DB (alte Migration mit --force ausgeführt, wie der
//     Updater, der nach einem Fehler weiterläuft: alles außer dem ENUM-ALTER
//     ist drin) + migrate-v7.3-to-v7.3.1.sql => vollständig, site_version 7.3.1.
//  D) Updater-Versionsanzeige (echte Funktionen aus includes/update.php):
//     alte Reihenfolge (config.php vor der Migration patchen) lügt nach
//     einer fehlgeschlagenen Migration; neue Reihenfolge patcht erst nach
//     Erfolg, und updateVerifyInstalledVersion() meldet den Fehlerfall.
//  E) Neuinstallation: database.sql aus v7.3.1 importiert 107 Tabellen,
//     site_version 7.3.1, notifications-ENUM mit 22 Typen.
//  F) migrate-v7.3-to-v7.3.1.sql ist idempotent (zweimal ausführbar).
//
// Aufruf (im Paket-Root):
//   php tests/e2e-v7.3.1-hotfix.php [--old-root=../rusher-website-v7.3]
//     [--mysql="mysql -u root"] [--keep]
// Ohne --old-root wird Phase A übersprungen (Hinweis statt Fehler).
// --keep lässt die Test-Datenbanken stehen (sonst werden sie gelöscht).
// Braucht: MariaDB/MySQL lokal, Benutzer root ohne Passwort (Standard-XAMPP
// bzw. diese VM) oder --mysql mit eigenen Zugangsdaten.
// NUR FÜR TESTS — keine Test-DBs auf dem Live-Server anlegen!
declare(strict_types=1);

$root = dirname(__DIR__);
$opts = ['old-root' => null, 'mysql' => 'mysql -u root', 'keep' => false];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--old-root=')) { $opts['old-root'] = substr($arg, 11); }
    elseif (str_starts_with($arg, '--mysql=')) { $opts['mysql'] = substr($arg, 8); }
    elseif ($arg === '--keep') { $opts['keep'] = true; }
}
$oldRoot = ($opts['old-root'] !== null && $opts['old-root'] !== '')
    ? $opts['old-root']
    : (realpath($root . '/../rusher-website-v7.3') ?: null);
if ($oldRoot !== null && !is_dir($oldRoot)) { $oldRoot = null; }

$passed = 0; $failed = 0;
function check(bool $ok, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) { $passed++; echo "  OK   $label" . ($detail !== '' ? " ($detail)" : '') . "\n"; }
    else { $failed++; echo "  FEHLER $label" . ($detail !== '' ? " ($detail)" : '') . "\n"; }
}
function pdo(string $db): PDO
{
    // Unix-Socket: root darf sich lokal ohne Passwort anmelden (wie `mysql -u root`).
    return new PDO('mysql:unix_socket=/var/run/mysqld/mysqld.sock;dbname=' . $db . ';charset=utf8mb4', 'root', '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}
function mysqlImport(string $db, string $file, bool $force = false): array
{
    global $opts;
    $cmd = $opts['mysql'] . ($force ? ' --force' : '') . ' ' . escapeshellarg($db)
        . ' < ' . escapeshellarg($file) . ' 2>&1';
    exec($cmd, $out, $code);
    return ['code' => $code, 'output' => implode("\n", $out)];
}
// database.sql beginnt mit CREATE DATABASE rusher_website + USE — wie
// Installer/Updater (install_import_sql/updateRunSqlFile) werden diese
// Zeilen für Test-Imports entfernt, damit in die Ziel-DB importiert wird.
function stripDbUse(string $file): string
{
    $tmp = sys_get_temp_dir() . '/rusher-e2e-731-' . getmypid() . '-' . basename($file);
    $lines = file($file, FILE_IGNORE_NEW_LINES);
    $kept = [];
    foreach ($lines as $line) {
        if (preg_match('/^\s*CREATE\s+DATABASE\b/i', $line) === 1) { continue; }
        if (preg_match('/^\s*USE\s+`?[a-z0-9_]+`?\s*;/i', $line) === 1) { continue; }
        $kept[] = $line;
    }
    file_put_contents($tmp, implode("\n", $kept) . "\n");
    return $tmp;
}
function freshDb(string $db, string $sqlFile): void
{
    global $opts;
    exec($opts['mysql'] . ' -e ' . escapeshellarg("DROP DATABASE IF EXISTS `$db`; CREATE DATABASE `$db` CHARACTER SET utf8mb4;"), $o, $c);
    if ($c !== 0) { throw new RuntimeException("Datenbank $db konnte nicht angelegt werden."); }
    $r = mysqlImport($db, stripDbUse($sqlFile));
    if ($r['code'] !== 0) { throw new RuntimeException("Import $sqlFile in $db fehlgeschlagen: " . $r['output']); }
}
function seedNotifications(PDO $pdo): void
{
    // v7.2-Typen, die die kaputte v7.3-Migration gestrichen hat (Badge,
    // Streak, Glücksrad, Umfrage, Wettbewerb, Gruppen-Chat) + ein
    // Standard-Typ als Kontrolle. member_id 1 = Demo-Mitglied aus database.sql.
    foreach (['badge', 'streak', 'poll', 'wheel', 'competition', 'group_message', 'wall_like'] as $type) {
        $pdo->prepare("INSERT INTO notifications (member_id, type, message) VALUES (1, ?, ?)")
            ->execute([$type, 'E2E-Seed ' . $type]);
    }
}
function notifTypes(PDO $pdo): array
{
    return $pdo->query("SELECT type, COUNT(*) c FROM notifications GROUP BY type ORDER BY type")
        ->fetchAll(PDO::FETCH_KEY_PAIR);
}
function siteVersion(PDO $pdo): string
{
    $row = $pdo->query("SELECT `value` FROM settings WHERE `key` = 'site_version'")->fetch();
    return $row ? (string) $row['value'] : '';
}
function tableCount(PDO $pdo): int
{
    return (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
}
function notifEnum(PDO $pdo): array
{
    $row = $pdo->query("SHOW COLUMNS FROM notifications LIKE 'type'")->fetch();
    preg_match_all("/'([^']+)'/", (string) ($row['Type'] ?? ''), $m);
    return $m[1];
}
function dropDb(string $db): void
{
    global $opts;
    if (!$opts['keep']) { exec($opts['mysql'] . ' -e ' . escapeshellarg("DROP DATABASE IF EXISTS `$db`;")); }
}

$v72sql = realpath($root . '/../rusher-website-v7.2/database.sql')
    ?: $root . '/../rusher-website-v7.2/database.sql';
$v731sql = $root . '/database.sql';
$migFixed = $root . '/migrate-v7.2-to-v7.3.sql';
$mig731 = $root . '/migrate-v7.3-to-v7.3.1.sql';

echo "== E2E v7.3.1-Hotfix ==\nPaket: $root\n";

// ---------- Phase A: alte Migration muss fehlschlagen ----------
echo "-- Phase A: alte v7.3-Migration mit Badge-/Streak-Zeilen (muss FEHLschlagen) --\n";
if ($oldRoot === null) {
    echo "  HINWEIS übersprungen: kein v7.3-Quellordner gefunden (--old-root setzen).\n";
} else {
    $db = 'rusher_e2e_731_a';
    freshDb($db, $v72sql);
    $pdo = pdo($db);
    // HINWEIS: Eine frisch importierte v7.2-DB meldet site_version 7.0 —
// v7.2-database.sql Zeile 1495 setzt per ON DUPLICATE KEY UPDATE '7.0'
// (Copy-Paste-Fehler aus v7.0, schon in v7.2 drin, nicht Teil des Hotfix;
// die v7.3.1-database.sql setzt korrekt 7.3.1). Entscheidend ist hier,
// dass die Migration fehlschlägt.
    check(siteVersion($pdo) === '7.0', 'v7.2-DB importiert', 'site_version=' . siteVersion($pdo));
    seedNotifications($pdo);
    $r = mysqlImport($db, $oldRoot . '/migrate-v7.2-to-v7.3.sql');
    check($r['code'] !== 0, 'alte Migration schlägt fehl (Regression nachgewiesen)',
        'exit=' . $r['code'] . ', ' . mb_substr(trim($r['output']), 0, 120));
    check(str_contains($r['output'], '1265') || str_contains($r['output'], 'truncated'),
        'Fehler ist Warning 1265 (Data truncated)', mb_substr(trim($r['output']), 0, 120));
    dropDb($db);
}

// ---------- Phase B: gefixte v7.2->v7.3-Migration ----------
echo "-- Phase B: gefixte migrate-v7.2-to-v7.3.sql mit Seed-Zeilen --\n";
$db = 'rusher_e2e_731_b';
freshDb($db, $v72sql);
$pdo = pdo($db);
seedNotifications($pdo);
$r = mysqlImport($db, $migFixed);
check($r['code'] === 0, 'gefixte Migration läuft durch', $r['code'] === 0 ? '' : mb_substr($r['output'], 0, 160));
$types = notifTypes($pdo);
foreach (['badge', 'streak', 'poll', 'wheel', 'competition', 'group_message'] as $t) {
    check(($types[$t] ?? 0) === 1, "Seed-Zeile Typ '$t' behalten", 'Anzahl=' . ($types[$t] ?? 0));
}
check(siteVersion($pdo) === '7.3', 'site_version nach Migration = 7.3', siteVersion($pdo));
check(count(notifEnum($pdo)) === 22, 'notifications-ENUM hat 22 Typen', implode(',', notifEnum($pdo)));
dropDb($db);

// ---------- Phase C: halb aktualisierte DB -> v7.3.1 ----------
echo "-- Phase C: halb aktualisierte DB (alte Migration mit --force) -> v7.3.1 --\n";
$db = 'rusher_e2e_731_c';
freshDb($db, $v72sql);
$pdo = pdo($db);
seedNotifications($pdo);
if ($oldRoot !== null) {
    // Wie der Updater (updateRunSqlFile läuft nach einem Fehler weiter):
    $r = mysqlImport($db, $oldRoot . '/migrate-v7.2-to-v7.3.sql', true);
    // --force: Exit-Code ist 0 trotz Fehler — der Fehler steht im Output.
    check(str_contains($r['output'], '1265'), 'alte Migration bricht (wie live) mit 1265 ab',
        mb_substr(trim($r['output']), 0, 100));
    check(count(notifEnum($pdo)) === 17, 'ENUM nach Abbruch noch v7.2 (17 Typen)', count(notifEnum($pdo)) . ' Typen');
} else {
    echo "  HINWEIS kein v7.3-Quellordner: halber Stand wird nur über die gefixte Migration simuliert.\n";
}
$r = mysqlImport($db, $mig731);
check($r['code'] === 0, 'migrate-v7.3-to-v7.3.1.sql läuft durch', $r['code'] === 0 ? '' : mb_substr($r['output'], 0, 160));
$types = notifTypes($pdo);
foreach (['badge', 'streak', 'poll', 'wheel', 'competition', 'group_message'] as $t) {
    check(($types[$t] ?? 0) === 1, "Seed-Zeile Typ '$t' nach v7.3.1 behalten", 'Anzahl=' . ($types[$t] ?? 0));
}
check(siteVersion($pdo) === '7.3.1', 'site_version nach v7.3.1-Migration = 7.3.1', siteVersion($pdo));
check(tableCount($pdo) === 107, 'Tabellenanzahl = 107', tableCount($pdo) . ' Tabellen');
check(count(notifEnum($pdo)) === 22, 'notifications-ENUM nach v7.3.1 = 22 Typen');
$hasMeta = (int) $pdo->query("SELECT COUNT(*) FROM permission_meta")->fetchColumn();
check($hasMeta === 58, 'permission_meta aus dem wiederholten v7.3-Teil = 58 Einträge', $hasMeta . ' Einträge');
$hasChangelog = (int) $pdo->query("SELECT COUNT(*) FROM changelog WHERE version = '7.3.1'")->fetchColumn();
check($hasChangelog === 1, 'Changelog-Eintrag v7.3.1 angelegt');

// ---------- Phase F: Idempotenz ----------
echo "-- Phase F: migrate-v7.3-to-v7.3.1.sql ein zweites Mal (idempotent) --\n";
$r = mysqlImport($db, $mig731);
check($r['code'] === 0, 'zweite Ausführung läuft durch', $r['code'] === 0 ? '' : mb_substr($r['output'], 0, 160));
check(siteVersion($pdo) === '7.3.1', 'site_version bleibt 7.3.1');
$types = notifTypes($pdo);
check(($types['badge'] ?? 0) === 1 && ($types['streak'] ?? 0) === 1, 'Seed-Zeilen nach zweitem Lauf unverändert');
dropDb($db);

// ---------- Phase E: Neuinstallation v7.3.1 ----------
echo "-- Phase E: Neuinstallation (database.sql v7.3.1) --\n";
$db = 'rusher_e2e_731_e';
freshDb($db, $v731sql);
$pdo = pdo($db);
check(tableCount($pdo) === 107, 'Neuinstallation: 107 Tabellen', tableCount($pdo) . ' Tabellen');
check(siteVersion($pdo) === '7.3.1', 'Neuinstallation: site_version 7.3.1', siteVersion($pdo));
check(count(notifEnum($pdo)) === 22, 'Neuinstallation: notifications-ENUM 22 Typen');
dropDb($db);

// ---------- Phase D: Updater-Versionsanzeige (echte Funktionen) ----------
// Reihenfolge: D3 (Erfolg) zuerst, danach DB per --force-Reimport der
// v7.2-database.sql auf den v7.2-Stand zurücksetzen (ohne DROP DATABASE —
// die getPDO()-Singleton-Verbindung dieses Prozesses würde sonst sterben),
// dann D1 (alte Reihenfolge lügt) und D2 (neue Reihenfolge lügt nicht).
echo "-- Phase D: Updater-Versionsanzeige (includes/update.php, echte Funktionen) --\n";
$db = 'rusher_e2e_731_d';
freshDb($db, $v72sql);
$tmp = sys_get_temp_dir() . '/rusher-e2e-731-' . getmypid();
exec('rm -rf ' . escapeshellarg($tmp));
mkdir($tmp . '/includes', 0755, true);
mkdir($tmp . '/install', 0755, true);
foreach (glob($root . '/includes/*.php') as $f) { copy($f, $tmp . '/includes/' . basename($f)); }
foreach (glob($root . '/install/*.php') as $f) { copy($f, $tmp . '/install/' . basename($f)); }
$writeTestConfig = static function (string $version) use ($tmp, $db): void {
    file_put_contents($tmp . '/includes/config.php', "<?php\ndeclare(strict_types=1);\n"
        . "define('DB_HOST', 'localhost'); define('DB_NAME', '$db'); define('DB_USER', 'root');\n"
        . "define('DB_PASS', ''); define('DB_CHARSET', 'utf8mb4'); define('DB_PREFIX', '');\n"
        . "define('SITE_URL', 'http://localhost/'); define('BASE_URL', ''); define('ASSET_URL', '');\n"
        . "define('SITE_VERSION', '$version'); define('ASSET_VERSION', '$version');\n");
};
$writeTestConfig('7.2');
$pdo = pdo($db);
seedNotifications($pdo);
require $tmp . '/includes/update.php';
// setting() cached in $GLOBALS: [] gilt als "geladen, 0 Einträge" —
// zurücksetzen heißt unset(), nicht = [].
$resetSettingsCache = static function (): void { unset($GLOBALS['__r2510_settings_cache']); };
$readCfg = static fn(): string => (preg_match("/define\\s*\\(\\s*'SITE_VERSION'\\s*,\\s*'([^']+)'/", (string) file_get_contents($tmp . '/includes/config.php'), $m) === 1 ? $m[1] : '');

// D4: Schritt 4 des Updaters (Dateien kopieren, echte Funktion) —
// config.php muss dabei unangetastet bleiben.
$copy = updateCopyPackageFiles($root, $tmp);
check($copy['ok'], 'D4 (neu): Schritt-4-Dateikopie läuft (' . $copy['copied'] . ' Dateien kopiert)', $copy['ok'] ? '' : $copy['error']);
check(is_file($tmp . '/migrate-v7.3-to-v7.3.1.sql'), 'D4 (neu): neue Migrations-Datei liegt nach dem Kopieren im Ziel');
check($readCfg() === '7.2', 'D4 (neu): config.php bleibt beim Kopieren auf v7.2 (geschützt)', 'config=' . $readCfg());

// D3: neue Reihenfolge — erfolgreiche Migration, dann Patch + Prüfung.
$r1 = updateRunSqlFile($migFixed, $pdo);
check($r1['ok'], 'D3 (neu): gefixte v7.2→v7.3-Migration läuft (' . $r1['executed'] . ' Anweisungen)', $r1['ok'] ? '' : $r1['error']);
$r2 = updateRunSqlFile($mig731, $pdo);
check($r2['ok'], 'D3 (neu): v7.3→v7.3.1-Migration läuft (' . $r2['executed'] . ' Anweisungen)', $r2['ok'] ? '' : $r2['error']);
$patch = updatePatchConfigVersion('7.3.1');
check($patch['ok'], 'D3 (neu): config.php wird NACH der Migration auf v7.3.1 gepatcht');
check($readCfg() === '7.3.1', 'D3 (neu): config.php zeigt v7.3.1', 'config=' . $readCfg());
$resetSettingsCache();
$v = updateVerifyInstalledVersion('7.3.1');
check($v['ok'], 'D3 (neu): Schritt-6-Prüfung bestätigt v7.3.1 (DB + config)', $v['ok'] ? '' : $v['error']);
$types = notifTypes($pdo);
check(($types['badge'] ?? 0) === 1 && ($types['streak'] ?? 0) === 1, 'D3 (neu): Seed-Zeilen nach komplettem Update behalten');

// DB auf v7.2 zurücksetzen (Reimport mit --force, kein DROP): ENUM wieder
// 17 Typen, site_version wieder 7.0 (v7.2-Quirk, s. Phase A).
// Erst die Seed-Zeilen löschen: Sonst schlägt das v7.2-ENUM-ALTER im
// Reimport an den Badge-/Streak-Zeilen fehl (derselbe 1265-Fehler).
$pdo->exec("DELETE FROM notifications");
$r = mysqlImport($db, stripDbUse($v72sql), true);
seedNotifications($pdo);
$resetSettingsCache();
check(count(notifEnum($pdo)) === 17, 'D-Reset: ENUM wieder v7.2 (17 Typen)');
check(siteVersion($pdo) === '7.0', 'D-Reset: DB wieder v7.2-Stand (site_version 7.0)');
$writeTestConfig('7.2');

// D1: alte Reihenfolge (Patch VOR der Migration) lügt.
$patch = updatePatchConfigVersion('7.3');
check($patch['ok'], 'D1 (alt): config.php lässt sich auf v7.3 patchen');
if ($oldRoot !== null) {
    $r = updateRunSqlFile($oldRoot . '/migrate-v7.2-to-v7.3.sql', $pdo);
    check(!$r['ok'], 'D1 (alt): alte Migration schlägt fehl', $r['error']);
    check($readCfg() === '7.3' && count(notifEnum($pdo)) === 17,
        'D1 (alt): LÜGE nachgewiesen — Anzeige v7.3, obwohl Migration fehlschlug und ENUM noch v7.2 ist',
        'config=' . $readCfg() . ', ENUM-Typen=' . count(notifEnum($pdo)) . ', DB-site_version=' . siteVersion($pdo) . ' (Tail lief trotz Fehler weiter)');
    // Hinweis: Ein reiner Versionsvergleich (DB + config) erkennt DIESE
    // Lüge nicht — beide stehen auf 7.3, weil der Migrationstail trotz
    // Fehler weiterlief. Deshalb ist das Patch-Timing in Schritt 5 der
    // eigentliche Fix; die Schritt-6-Prüfung fängt nur abweichende
    // Versionen ab (s. D2).
} else {
    echo "  HINWEIS D1 ohne v7.3-Quellordner nur teilweise geprüft.\n";
}
// D2: neue Reihenfolge — fehlgeschlagene Migration patcht nichts.
$writeTestConfig('7.2');
if ($oldRoot !== null) {
    $r = updateRunSqlFile($oldRoot . '/migrate-v7.2-to-v7.3.sql', $pdo);
    check(!$r['ok'], 'D2 (neu): alte Migration schlägt weiterhin fehl');
    check($readCfg() === '7.2', 'D2 (neu): config.php bleibt v7.2 nach Fehlschlag', 'config=' . $readCfg());
    check(count(notifEnum($pdo)) === 17, 'D2 (neu): ENUM bleibt v7.2 (17 Typen) nach Fehlschlag',
        'ENUM-Typen=' . count(notifEnum($pdo)) . ', DB-site_version=' . siteVersion($pdo) . ' (Tail lief weiter)');
    $resetSettingsCache();
    $v = updateVerifyInstalledVersion('7.3');
    check(!$v['ok'], 'D2 (neu): Schritt-6-Prüfung meldet FEHLER statt Erfolg', $v['error']);
}
exec('rm -rf ' . escapeshellarg($tmp));
dropDb($db);

echo "\n== Ergebnis: $passed OK, $failed FEHLER ==\n";
exit($failed === 0 ? 0 : 1);
