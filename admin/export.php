<?php
// v6.5: Export & Backup — CSV-Export für Mitglieder (OHNE Passwort-Hashes,
// ohne TOTP-Secrets/Backup-Codes), Newsletter-Abonnenten und News/Artikel;
// Datenbank-Backup als SQL-Dump-Download (Tabellen-Struktur + Daten, per PHP
// erzeugt — kein mysqldump-Binary, kein externes Tool).
// WICHTIG: Das Backup enthält die Mitglieder-Passwort-Hashes (bcrypt) — die
// Datei sicher aufbewahren (nicht öffentlich ablegen, nicht per E-Mail
// verschicken) und nach dem Herunterladen ggf. löschen. Nur Panel-Admins.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/update.php'; // v6.6: SQL-Dump-Logik (geteilt mit dem Update-Manager)
requireLogin();
$pdo = getPDO();

/** CSV-Download (Semikolon, UTF-8-BOM für Excel). */
function exportCsv(string $filename, array $header, array $rows): void
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'wb');
    if ($out !== false) {
        fwrite($out, "\xEF\xBB\xBF"); // BOM, damit Excel Umlaute richtig zeigt
        fputcsv($out, $header, ';');
        foreach ($rows as $r) {
            fputcsv($out, $r, ';');
        }
        fclose($out);
    }
    exit;
}

$kind = (string) ($_GET['export'] ?? '');
if ($kind === 'mitglieder') {
    // KEINE password_hash, KEINE totp_secret, KEINE totp_backup_codes.
    $rows = $pdo->query('SELECT id, username, display_name, email, role, status, points, created_at FROM {members} ORDER BY created_at DESC, id DESC')->fetchAll();
    $data = [];
    foreach ($rows as $r) {
        $data[] = [(int) $r['id'], (string) $r['username'], (string) $r['display_name'], (string) $r['email'], (string) $r['role'], (string) $r['status'], (int) $r['points'], (string) $r['created_at']];
    }
    auditLog('export_mitglieder', count($data) . ' Mitglieder als CSV exportiert (ohne Passwort-Hashes).');
    exportCsv('mitglieder.csv', ['id', 'username', 'display_name', 'email', 'role', 'status', 'points', 'created_at'], $data);
} elseif ($kind === 'newsletter') {
    $rows = $pdo->query('SELECT email, name, subscribed_at FROM {newsletter_subscribers} WHERE active = 1 ORDER BY subscribed_at DESC, id DESC')->fetchAll();
    $data = [];
    foreach ($rows as $r) {
        $data[] = [(string) $r['email'], (string) $r['name'], (string) $r['subscribed_at']];
    }
    auditLog('export_newsletter', count($data) . ' Newsletter-Abonnenten als CSV exportiert.');
    exportCsv('newsletter-abonnenten.csv', ['email', 'name', 'subscribed_at'], $data);
} elseif ($kind === 'news') {
    $rows = $pdo->query('SELECT id, title, excerpt, published_at, visible FROM {news_posts} ORDER BY published_at DESC, id DESC')->fetchAll();
    $data = [];
    foreach ($rows as $r) {
        $data[] = [(int) $r['id'], (string) $r['title'], (string) $r['excerpt'], (string) $r['published_at'], (int) $r['visible']];
    }
    exportCsv('news.csv', ['id', 'title', 'excerpt', 'published_at', 'visible'], $data);
} elseif ($kind === 'artikel') {
    $rows = $pdo->query('SELECT id, title, slug, category, published_at, visible FROM {articles} ORDER BY published_at DESC, id DESC')->fetchAll();
    $data = [];
    foreach ($rows as $r) {
        $data[] = [(int) $r['id'], (string) $r['title'], (string) $r['slug'], (string) $r['category'], (string) $r['published_at'], (int) $r['visible']];
    }
    exportCsv('artikel.csv', ['id', 'title', 'slug', 'category', 'published_at', 'visible'], $data);
} elseif ($kind === 'backup') {
    // SQL-Dump: Struktur (SHOW CREATE TABLE) + Daten als INSERTs.
    // v6.6: Die Dump-Logik liegt in includes/update.php (updateGenerateSqlDump),
    // damit der Export-Download und das Backup des Update-Managers
    // denselben Dump erzeugen.
    $sql = updateGenerateSqlDump($pdo);
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM);
    $tableCount = count($tables);
    $rowCount = substr_count($sql, "\nINSERT INTO ");
    header('Content-Type: application/sql; charset=UTF-8');
    header('Content-Disposition: attachment; filename="rusher-website-backup-' . date('Y-m-d-His') . '.sql"');
    echo $sql;
    auditLog('backup_erstellt', 'Datenbank-Backup heruntergeladen (' . $tableCount . ' Tabellen, ' . $rowCount . ' Datensätze).');
    exit;
}

require_once __DIR__ . '/../includes/admin_layout.php';
$memberCount = (int) $pdo->query('SELECT COUNT(*) FROM {members}')->fetchColumn();
$newsCount = (int) $pdo->query('SELECT COUNT(*) FROM {newsletter_subscribers} WHERE active = 1')->fetchColumn();
admin_page_start('Export & Backup', 'export', [
    'subtitle' => 'CSV-Exporte und Datenbank-Backup als Download — nur für Panel-Admins.',
]);
?>
<div class="card">
  <h2>CSV-Export</h2>
  <p class="muted">Die Mitglieder-CSV enthält <strong>keine Passwort-Hashes</strong> und keine 2FA-Secrets/Backup-Codes — nur ID, Benutzername, Anzeige-Name, E-Mail, Rolle, Status, Punkte und Beitrittsdatum.</p>
  <p>
    <a class="btn" href="export.php?export=mitglieder">Mitglieder als CSV (<?php echo $memberCount; ?>) ↓</a>
    <a class="btn" href="export.php?export=newsletter">Newsletter-Abonnenten als CSV (<?php echo $newsCount; ?>) ↓</a>
    <a class="btn" href="export.php?export=news">News als CSV ↓</a>
    <a class="btn" href="export.php?export=artikel">Artikel als CSV ↓</a>
  </p>
  <h2>Datenbank-Backup (SQL-Dump)</h2>
  <p class="muted">Alle Tabellen mit Struktur + Daten als <code>.sql</code>-Datei — erzeugt per PHP (SELECT + INSERT-Statements), kein mysqldump nötig. Zum Wiederherstellen die Datei einfach in der Datenbank importieren.</p>
  <p class="alert alert-warn"><strong>Achtung:</strong> Das Backup enthält die Mitglieder-Passwort-Hashes (bcrypt). Die Datei sicher aufbewahren — nicht öffentlich ablegen, nicht per E-Mail verschicken — und nach dem Herunterladen ggf. vom Rechner löschen.</p>
  <p><a class="btn" href="export.php?export=backup">Datenbank-Backup herunterladen (.sql) ↓</a></p>
  <h2>Vollständiges Backup (Datenbank + Dateien)</h2>
  <p class="muted">Das Datei-Backup (alle Dateien der Installation als ZIP, inkl. <code>uploads/</code>) gibt es im <a href="update.php">Update-Manager (System → Update)</a> — dort auch als Wiederherstellungspunkt vor einem Update, mit Download, Löschen und Wiederherstellen.</p>
  <p><a class="btn" href="update.php">Zum Update-Manager (Backup &amp; Wiederherstellung) →</a></p>
</div>
<?php admin_page_end(); ?>
