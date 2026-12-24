<?php
// v9.0.0 Admin: Automatische Backups, Liste, Download, Wiederherstellung.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/update.php';
require_once __DIR__ . '/../includes/v90.php';
requireLogin();
$msg = ''; $err = '';
if (isset($_GET['download'])) {
    $file = basename((string) $_GET['download']);
    if (preg_match('/^backup-[A-Za-z0-9.\-]+\.(sql|zip)$/', $file) === 1) {
        $path = updateBackupsDir() . '/' . $file;
        if (is_file($path)) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $file . '"');
            header('Content-Length: ' . filesize($path));
            readfile($path);
            exit;
        }
    }
    http_response_code(404);
    exit('Backup nicht gefunden.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'settings') {
        setSetting('backup_schedule_enabled', !empty($_POST['backup_schedule_enabled']) ? '1' : '0');
        setSetting('backup_interval', ($_POST['backup_interval'] ?? 'daily') === 'weekly' ? 'weekly' : 'daily');
        setSetting('backup_retention', (string) max(1, min(60, (int) ($_POST['backup_retention'] ?? 7))));
        if (!empty($_POST['cron_key_new'])) {
            setSetting('backup_cron_key', bin2hex(random_bytes(24)));
            $msg = 'Neuer Cron-Schlüssel erzeugt — bitte unten kopieren.';
        }
        unset($GLOBALS['__r2510_settings_cache']);
        $msg = ($msg !== '' ? $msg . ' ' : '') . 'Backup-Einstellungen gespeichert.';
        auditLog('backup_einstellungen', 'Zeitplan: ' . setting('backup_interval') . ', Aufbewahrung: ' . setting('backup_retention') . '.');
    } elseif ($action === 'run') {
        $res = v90RunBackup('manuell');
        if ($res['ok']) $msg = 'Backup erstellt: ' . $res['base'] . ' (SQL + ZIP), ' . (int) ($res['cleaned'] ?? 0) . ' alte Datei(en) entfernt.';
        else $err = 'Backup fehlgeschlagen: ' . $res['error'];
    } elseif ($action === 'restore') {
        if (($_POST['confirm'] ?? '') !== 'WIEDERHERSTELLEN') {
            $err = 'Bitte zur Bestätigung WIEDERHERSTELLEN eintippen.';
        } else {
            $res = v90RestoreSqlBackup(basename((string) ($_POST['file'] ?? '')));
            if ($res['ok']) $msg = 'Datenbank wiederhergestellt. Sicherheits-Backup davor: ' . $res['safety'] . '.';
            else $err = $res['error'];
        }
    } elseif ($action === 'delete') {
        $file = basename((string) ($_POST['file'] ?? ''));
        if (preg_match('/^backup-[A-Za-z0-9.\-]+\.(sql|zip)$/', $file) === 1 && @unlink(updateBackupsDir() . '/' . $file)) {
            $msg = 'Backup ' . $file . ' gelöscht.';
            auditLog('backup_geloescht', $file);
        } else $err = 'Löschen fehlgeschlagen.';
    }
}
$s = v90BackupSettings();
$backups = updateListBackups();
$cronUrl = '';
if ($s['cron_key_set']) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $cronUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? '') . (defined('BASE_URL') ? BASE_URL : '') . '/backup-cron.php?key=' . setting('backup_cron_key', '');
}
admin_page_start('Backups', 'backups', ['subtitle' => 'Automatische Backups, Download und Wiederherstellung.']);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>
<div class="card">
  <h2>Zeitplan</h2>
  <p>Status: <?php echo $s['enabled'] ? '✅ aktiv (' . ($s['interval'] === 'weekly' ? 'wöchentlich' : 'täglich') . ', ' . (int) $s['retention'] . ' Backups aufbewahren)' : '⚠️ aus'; ?><br>
  Letzter Lauf: <?php echo $s['last_run'] !== '' ? e($s['last_run']) . ' — ' . e($s['last_status']) : 'noch keiner'; ?></p>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="settings">
    <label class="check"><input type="checkbox" name="backup_schedule_enabled" value="1"<?php echo $s['enabled'] ? ' checked' : ''; ?>> Automatische Backups einschalten</label>
    <label>Rhythmus
      <select name="backup_interval">
        <option value="daily"<?php echo $s['interval'] === 'daily' ? ' selected' : ''; ?>>Täglich</option>
        <option value="weekly"<?php echo $s['interval'] === 'weekly' ? ' selected' : ''; ?>>Wöchentlich</option>
      </select></label>
    <label>Aufbewahrung (Anzahl Backups, ältere werden gelöscht)
      <input type="number" name="backup_retention" min="1" max="60" value="<?php echo (int) $s['retention']; ?>"></label>
    <label class="check"><input type="checkbox" name="cron_key_new" value="1"> Neuen Cron-Schlüssel erzeugen (alter wird ungültig)</label>
    <button class="btn" type="submit">Speichern</button>
  </form>
  <p class="muted">Für den Zeitplan diese URL stündlich per Cron aufrufen (z. B. cron-job.org, GET) — sie erstellt nur ein Backup, wenn eines fällig ist:</p>
  <?php if ($cronUrl !== ''): ?><p><code style="word-break:break-all"><?php echo e($cronUrl); ?></code></p>
  <?php else: ?><p class="muted">Noch kein Cron-Schlüssel — oben „Neuen Cron-Schlüssel erzeugen“ anhaken und speichern.</p><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="run">
    <button class="btn" type="submit">Jetzt Backup erstellen</button>
  </form>
</div>
<div class="card">
  <h2>Vorhandene Backups (<?php echo count($backups); ?>)</h2>
  <?php if ($backups === []): ?><p class="muted">Noch keine Backups in storage/backups/.</p><?php else: ?>
  <table class="admin-table"><thead><tr><th>Datei</th><th>Größe</th><th>Datum</th><th>Aktionen</th></tr></thead><tbody>
  <?php foreach ($backups as $b): ?>
    <tr><td><?php echo e($b['file']); ?></td>
    <td><?php echo number_format($b['size'] / 1024, 0, ',', '.'); ?> KB</td>
    <td><?php echo e(date('d.m.Y H:i', $b['mtime'])); ?></td>
    <td>
      <a class="btn btn-small" href="backups.php?download=<?php echo urlencode($b['file']); ?>">Herunterladen</a>
      <?php if ($b['kind'] === 'sql'): ?>
      <form method="post" class="inline-form">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="restore">
        <input type="hidden" name="file" value="<?php echo e($b['file']); ?>">
        <input type="text" name="confirm" placeholder="WIEDERHERSTELLEN eintippen" aria-label="Bestätigung">
        <button class="btn btn-small btn-ghost" type="submit">DB wiederherstellen</button>
      </form>
      <?php endif; ?>
      <form method="post" class="inline-form" data-confirm="Backup wirklich löschen?">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="file" value="<?php echo e($b['file']); ?>">
        <button class="btn btn-small btn-ghost" type="submit">Löschen</button>
      </form>
    </td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <p class="muted">Wiederherstellung ersetzt die Datenbank durch den Stand des SQL-Backups. Vorher wird automatisch ein Sicherheits-Backup erstellt. Dateien (Uploads) stellst du aus dem ZIP-Backup per FTP wieder her.</p>
  <?php endif; ?>
</div>
<?php admin_page_end(); ?>
