<?php
// v9.0.0 Admin: Automatische Backups, Liste, Download, Wiederherstellung.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/update.php';
require_once __DIR__ . '/../includes/v90.php';
require_once __DIR__ . '/../includes/cloud_backup.php';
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
    } elseif ($action === 'cloud_settings') {
        setSetting('cloud_backup_provider', in_array($_POST['cloud_backup_provider']??'none',['none','dropbox','gdrive','webdav','sftp'],true)?$_POST['cloud_backup_provider']:'none');
        setSetting('cloud_backup_enabled', !empty($_POST['cloud_backup_enabled'])?'1':'0');
        setSetting('cloud_backup_folder', trim((string)($_POST['cloud_backup_folder']??'Rusher-Backups'),'/ '));
        setSetting('cloud_backup_retention', (string)max(1,min(60,(int)($_POST['cloud_backup_retention']??7))));
        foreach(['cloud_dropbox_access_token','cloud_dropbox_refresh_token','cloud_dropbox_app_key','cloud_dropbox_app_secret','cloud_gdrive_client_id','cloud_gdrive_client_secret','cloud_gdrive_refresh_token','cloud_gdrive_folder_id','cloud_webdav_url','cloud_webdav_user','cloud_webdav_pass','cloud_sftp_host','cloud_sftp_port','cloud_sftp_user','cloud_sftp_pass','cloud_sftp_key_path'] as $k){
            $v=trim((string)($_POST[$k]??'')); if($v!=='') setSetting($k,$v);
        }
        unset($GLOBALS['__r2510_settings_cache']); $msg='Cloud-Backup-Einstellungen gespeichert (Secrets nur bei neuer Eingabe ersetzt).';
        auditLog('cloud_backup_einstellungen','Anbieter: '.setting('cloud_backup_provider').', Auto-Upload: '.setting('cloud_backup_enabled').'.');
    } elseif ($action === 'cloud_test') {
        $res=cloudBackupTest(); if($res['ok']){$msg='Cloud-Verbindung OK ('.cloudBackupSettings()['provider'].').'; cloudBackupLog('✅ Verbindungstest OK.');} else $err='Cloud-Test fehlgeschlagen: '.$res['error'];
    } elseif ($action === 'cloud_upload_latest') {
        $list=updateListBackups(); $base=$list!==[]?preg_replace('/\.(sql|zip)$/','',$list[0]['file']):'';
        $res=$base!==''?cloudBackupUploadBase($base,'manuell'):['ok'=>false,'error'=>'Kein lokales Backup vorhanden.'];
        if($res['ok'])$msg='Neuestes Backup in Cloud hochgeladen.'; else $err='Cloud-Upload fehlgeschlagen: '.$res['error'];
    } elseif ($action === 'cloud_download') {
        $res=cloudBackupDownload(basename((string)($_POST['file']??'')));
        if($res['ok'])$msg='Cloud-Backup lokal geladen — unten bei Vorhandene Backups wiederherstellen.'; else $err='Cloud-Download fehlgeschlagen: '.$res['error'];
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
  <h2>☁️ Cloud-Backup</h2>
  <?php $cs=cloudBackupSettings(); $secretSet=static fn($k)=>setting($k,'')!==''?'•••••••• (gesetzt, leer lassen = behalten)':''; ?>
  <p>Status: <strong><?php echo e($cs['provider'])?></strong> · Auto-Upload <?php echo $cs['enabled']?'✅ an':'aus'?> · Ordner <code><?php echo e($cs['folder'])?></code> · Cloud-Aufbewahrung <?php echo (int)$cs['retention']?><br>
  Letzter Status: <?php echo e($cs['last_status']!==''?$cs['last_status']:'noch keiner')?></p>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token())?>"><input type="hidden" name="action" value="cloud_settings">
    <label>Anbieter <select name="cloud_backup_provider">
      <?php foreach(['none'=>'Aus','dropbox'=>'Dropbox','gdrive'=>'Google Drive','webdav'=>'WebDAV / Nextcloud','sftp'=>'SFTP'] as $k=>$label):?><option value="<?php echo $k?>"<?php echo $cs['provider']===$k?' selected':''?>><?php echo $label?></option><?php endforeach;?>
    </select></label>
    <label class="check"><input type="checkbox" name="cloud_backup_enabled" value="1"<?php echo $cs['enabled']?' checked':''?>> Nach jedem Backup (manuell/automatisch) in Cloud hochladen</label>
    <label>Cloud-Ordner <input type="text" name="cloud_backup_folder" value="<?php echo e($cs['folder'])?>"></label>
    <label>Cloud-Aufbewahrung (Anzahl Backup-Paare) <input type="number" name="cloud_backup_retention" min="1" max="60" value="<?php echo (int)$cs['retention']?>"></label>
    <details><summary>Dropbox (App in dropbox.com/developers erstellen, Files/Content-Zugriff; Access-Token oder Refresh-Token + App-Key/Secret)</summary>
      <label>Access-Token <input type="password" name="cloud_dropbox_access_token" placeholder="<?php echo e($secretSet('cloud_dropbox_access_token'))?>" autocomplete="off"></label>
      <label>Refresh-Token <input type="password" name="cloud_dropbox_refresh_token" placeholder="<?php echo e($secretSet('cloud_dropbox_refresh_token'))?>" autocomplete="off"></label>
      <label>App-Key <input type="password" name="cloud_dropbox_app_key" placeholder="<?php echo e($secretSet('cloud_dropbox_app_key'))?>" autocomplete="off"></label>
      <label>App-Secret <input type="password" name="cloud_dropbox_app_secret" placeholder="<?php echo e($secretSet('cloud_dropbox_app_secret'))?>" autocomplete="off"></label></details>
    <details><summary>Google Drive (Google Cloud OAuth-Client, Drive-API aktivieren, Refresh-Token mit drive.file-Scope erzeugen)</summary>
      <label>Client-ID <input type="password" name="cloud_gdrive_client_id" placeholder="<?php echo e($secretSet('cloud_gdrive_client_id'))?>" autocomplete="off"></label>
      <label>Client-Secret <input type="password" name="cloud_gdrive_client_secret" placeholder="<?php echo e($secretSet('cloud_gdrive_client_secret'))?>" autocomplete="off"></label>
      <label>Refresh-Token <input type="password" name="cloud_gdrive_refresh_token" placeholder="<?php echo e($secretSet('cloud_gdrive_refresh_token'))?>" autocomplete="off"></label>
      <label>Ordner-ID optional (leer = Ordnername oben suchen/erstellen) <input type="text" name="cloud_gdrive_folder_id" placeholder="<?php echo e($secretSet('cloud_gdrive_folder_id'))?>"></label></details>
    <details><summary>WebDAV / Nextcloud (Nextcloud: Einstellungen → Sicherheit → App-Passwort; URL z. B. https://cloud.example.de/remote.php/dav/files/BENUTZER)</summary>
      <label>WebDAV-URL <input type="url" name="cloud_webdav_url" value="<?php echo e(setting('cloud_webdav_url',''))?>"></label>
      <label>Benutzer <input type="text" name="cloud_webdav_user" value="<?php echo e(setting('cloud_webdav_user',''))?>"></label>
      <label>Passwort / App-Passwort <input type="password" name="cloud_webdav_pass" placeholder="<?php echo e($secretSet('cloud_webdav_pass'))?>" autocomplete="off"></label></details>
    <details><summary>SFTP (nur wenn cURL auf dem Webspace SFTP/libssh unterstützt; Passwort oder Key-Datei auf dem Server)</summary>
      <label>Host <input type="text" name="cloud_sftp_host" value="<?php echo e(setting('cloud_sftp_host',''))?>"></label>
      <label>Port <input type="number" name="cloud_sftp_port" value="<?php echo e(setting('cloud_sftp_port','22'))?>"></label>
      <label>Benutzer <input type="text" name="cloud_sftp_user" value="<?php echo e(setting('cloud_sftp_user',''))?>"></label>
      <label>Passwort <input type="password" name="cloud_sftp_pass" placeholder="<?php echo e($secretSet('cloud_sftp_pass'))?>" autocomplete="off"></label>
      <label>Private-Key-Pfad auf Server optional <input type="text" name="cloud_sftp_key_path" value="<?php echo e(setting('cloud_sftp_key_path',''))?>"></label></details>
    <button class="btn" type="submit">Cloud-Einstellungen speichern</button>
  </form>
  <form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token())?>"><input type="hidden" name="action" value="cloud_test"><button class="btn btn-ghost">Verbindung testen</button></form>
  <form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token())?>"><input type="hidden" name="action" value="cloud_upload_latest"><button class="btn">Neuestes Backup hochladen</button></form>
  <?php if($cs['provider']!=='none'): $cloudList=[]; try{$cloudList=cloudBackupList();}catch(Throwable $ex){} ?>
    <h3>Cloud-Backups (<?php echo count($cloudList)?>)</h3>
    <?php if($cloudList===[]):?><p class="muted">Keine Cloud-Backups gefunden oder Verbindung noch nicht eingerichtet.</p><?php else:?><ul>
    <?php foreach(array_slice($cloudList,0,20) as $ci):?><li><code><?php echo e($ci['name'])?></code>
      <form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token())?>"><input type="hidden" name="action" value="cloud_download"><input type="hidden" name="file" value="<?php echo e($ci['name'])?>"><button class="btn btn-small btn-ghost">Lokal laden für Restore</button></form></li><?php endforeach;?></ul><?php endif;?>
  <?php endif;?>
  <p class="muted">Restore: Cloud-SQL oben „Lokal laden“, dann unten bei Vorhandene Backups mit WIEDERHERSTELLEN wiederherstellen. ZIP-Dateien per FTP entpacken. Secrets werden maskiert angezeigt und nur ersetzt, wenn du neue eingibst.</p>
  <?php if($cs['log']!==''):?><details><summary>Cloud-Log</summary><pre style="white-space:pre-wrap"><?php echo e($cs['log'])?></pre></details><?php endif;?>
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
