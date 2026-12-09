<?php
// v6.6: Update-Manager — GitHub-Releases prüfen, Backup anlegen,
// Update per Button installieren, Backup wiederherstellen.
// Nur Panel-Admins. Jeder Schritt per POST + CSRF-Token (kein Update
// über GET-Links). Ablauf: Schritt 1 Backup, 2 Download, 3 Entpacken,
// 4 Wartungsmodus + Dateien kopieren, 5 DB-Migration, 6 Prüfung +
// Cache leeren + Wartungsmodus aus. Bei einem Fehler: Abbruch,
// Wartungsmodus aus, Wiederherstellen aus dem Backup anbieten.
// Repo öffentlich ODER privat: Die Prüfung versucht es zuerst OHNE
// Token; erst bei 401/403/404 weist sie auf den Token hin (nur nötig,
// wenn das Repo privat ist). Der Token wird in der DB (settings:
// github_token) gespeichert und nie im Klartext angezeigt.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/update.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
updateEnsureDirs();

$msg = '';
$msgKind = 'info'; // info | ok | warn | error
$run = $_SESSION['update_run'] ?? null;
if (!is_array($run)) {
    $run = null;
}

/** Update-Lauf abbrechen: Wartungsmodus aus, Lauf verwerfen. */
function updateAbortRun(string $reason = ''): void
{
    updateSetMaintenance(false);
    unset($_SESSION['update_run']);
    if ($reason !== '') {
        auditLog('update_abgebrochen', $reason);
    }
}

$steps = [
    1 => 'Backup anlegen (Datenbank + Dateien)',
    2 => 'Release-ZIP von GitHub herunterladen',
    3 => 'ZIP entpacken & Paket prüfen',
    4 => 'Wartungsmodus an + Dateien kopieren',
    5 => 'Datenbank-Migration ausführen',
    6 => 'Prüfen, Cache leeren, Wartungsmodus aus',
];

// ---------- GET: Backup herunterladen (nur Admin, Dateiname geprüft) ----------
if (isset($_GET['download'])) {
    $file = basename((string) $_GET['download']);
    if (!preg_match('/^backup-v[0-9A-Za-z.\-]+\.(sql|zip)$/', $file)) {
        http_response_code(400);
        exit('Ungültiger Dateiname.');
    }
    $path = updateBackupsDir() . '/' . $file;
    if (!is_file($path)) {
        http_response_code(404);
        exit('Backup nicht gefunden.');
    }
    $mime = str_ends_with($file, '.sql') ? 'application/sql' : 'application/zip';
    header('Content-Type: ' . $mime . '; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

// ---------- POST-Aktionen ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_token') {
        $token = trim((string) ($_POST['github_token'] ?? ''));
        if (!empty($_POST['delete_token'])) {
            setSetting('github_token', '');
            $msg = 'GitHub-Token gelöscht. Bei einem öffentlichen Repo ist das kein Problem — die Prüfung läuft dann ohne Token. Bei einem privaten Repo ist danach keine Prüfung mehr möglich.';
            $msgKind = 'warn';
            auditLog('github_token_geloescht', 'GitHub-Token für den Update-Manager gelöscht.');
        } elseif ($token !== '') {
            if (strlen($token) < 20 || !preg_match('/^[A-Za-z0-9_]+$/', $token)) {
                $msg = 'Der Token sieht ungültig aus (ein GitHub-Token ist mindestens 20 Zeichen lang und enthält nur Buchstaben, Zahlen und Unterstriche). Bitte prüfen.';
                $msgKind = 'error';
            } else {
                setSetting('github_token', $token);
                // Cache zurücksetzen, damit die nächste Prüfung den neuen Token nutzt.
                setSetting('update_last_check', '0');
                $msg = 'GitHub-Token gespeichert (endet auf ' . e(substr($token, -4)) . '). Er wird nur für GitHub-Anfragen genutzt und nie angezeigt oder geloggt.';
                $msgKind = 'ok';
                auditLog('github_token_gespeichert', 'GitHub-Token für den Update-Manager gespeichert (endet auf …' . substr($token, -4) . ').');
            }
        } else {
            $msg = 'Kein Token eingegeben — der bisherige Token (falls vorhanden) bleibt gespeichert. Feld leer lassen heißt: nichts ändern.';
            $msgKind = 'info';
        }
    } elseif ($action === 'check') {
        $check = updateCheckLatest(true);
        if ($check['ok']) {
            $_SESSION['update_latest_release'] = $check['release'];
            $tag = (string) $check['release']['tag_name'];
            $msg = updateVersionNewer($tag, SITE_VERSION)
                ? 'Neue Version gefunden: ' . $tag . ' (aktuell v' . SITE_VERSION . ').'
                : 'Du bist auf dem neuesten Stand (v' . SITE_VERSION . '). Neueste Version: ' . $tag . '.';
            $msgKind = updateVersionNewer($tag, SITE_VERSION) ? 'warn' : 'ok';
        } else {
            $msg = 'Update-Prüfung fehlgeschlagen: ' . $check['error'];
            $msgKind = 'error';
        }
    } elseif ($action === 'backup') {
        @set_time_limit(300);
        $backup = updateCreateFullBackup($pdo);
        if ($backup['ok']) {
            $msg = 'Backup angelegt: ' . e($backup['base']) . '.sql (' . updateFormatBytes($backup['db']['bytes']) . ') + ' . e($backup['base']) . '.zip (' . updateFormatBytes($backup['files']['bytes']) . ', ' . (int) $backup['files']['files'] . ' Dateien). Die Backups liegen in storage/backups/ (kein Web-Zugriff) und können unten heruntergeladen oder wiederhergestellt werden.';
            $msgKind = 'ok';
        } else {
            $msg = 'Backup fehlgeschlagen: ' . $backup['error'];
            $msgKind = 'error';
        }
    } elseif ($action === 'backup_delete') {
        $base = basename((string) ($_POST['base'] ?? ''));
        if (!preg_match('/^backup-v[0-9A-Za-z.\-]+$/', $base)) {
            $msg = 'Ungültiger Backup-Name.';
            $msgKind = 'error';
        } else {
            $deleted = [];
            foreach (['.sql', '.zip'] as $ext) {
                $path = updateBackupsDir() . '/' . $base . $ext;
                if (is_file($path) && @unlink($path)) {
                    $deleted[] = $base . $ext;
                }
            }
            if ($deleted !== []) {
                $msg = 'Backup gelöscht: ' . implode(', ', $deleted) . '.';
                $msgKind = 'ok';
                auditLog('update_backup_geloescht', 'Backup gelöscht: ' . implode(', ', $deleted) . '.');
            } else {
                $msg = 'Backup nicht gefunden oder konnte nicht gelöscht werden.';
                $msgKind = 'error';
            }
        }
    } elseif ($action === 'install_start') {
        $release = $_SESSION['update_latest_release'] ?? null;
        if (!is_array($release) || empty($release['tag_name'])) {
            $msg = 'Kein Release bekannt — bitte zuerst „Nach Updates suchen".';
            $msgKind = 'error';
        } elseif (!updateVersionNewer((string) $release['tag_name'], SITE_VERSION)) {
            $msg = 'Kein Update nötig — du bist schon auf dem neuesten Stand (v' . SITE_VERSION . ').';
            $msgKind = 'ok';
        } else {
            $asset = updateFindReleaseAsset($release);
            if ($asset === null) {
                $msg = 'Im Release ' . e((string) $release['tag_name']) . ' wurde kein ZIP-Asset (rusher-website-vX.Y.zip) gefunden — Update abgebrochen.';
                $msgKind = 'error';
            } else {
                $_SESSION['update_run'] = [
                    'tag' => (string) $release['tag_name'],
                    'version' => updateReleaseVersion((string) $release['tag_name']),
                    'release' => $release,
                    'asset_url' => (string) ($asset['url'] ?? $asset['browser_download_url'] ?? ''),
                    'asset_name' => (string) ($asset['name'] ?? ''),
                    'step' => 1,
                    'backup_base' => '',
                    'zip_path' => '',
                    'extract_dir' => '',
                    'package_root' => '',
                    'started_at' => time(),
                    'log' => [],
                ];
                $run = $_SESSION['update_run'];
                auditLog('update_gestartet', 'Update auf ' . $run['tag'] . ' gestartet.');
            }
        }
    } elseif ($action === 'install_step' && $run !== null) {
        $step = (int) ($_POST['step'] ?? 0);
        if ($step !== (int) ($run['step'] ?? 0)) {
            $msg = 'Ungültiger Schritt — bitte den Ablauf von vorne starten.';
            $msgKind = 'error';
        } else {
            @set_time_limit(300);
            $target = $run['version'];
            $fail = static function (string $error) use (&$run, &$msg, &$msgKind): void {
                updateAbortRun('Update auf ' . $run['tag'] . ' fehlgeschlagen in Schritt ' . $run['step'] . ': ' . $error);
                auditLog('update_fehlgeschlagen', 'Update auf ' . $run['tag'] . ' fehlgeschlagen in Schritt ' . $run['step'] . ': ' . $error);
                $msg = 'Update abgebrochen in Schritt ' . (int) $run['step'] . ' (' . $error . '). Der Wartungsmodus wurde wieder ausgeschaltet. Das Backup vom Anfang des Updates liegt in storage/backups/ — unten kannst du es wiederherstellen.';
                $msgKind = 'error';
                $run = null;
            };
            if ($step === 1) {
                $backup = updateCreateFullBackup($pdo);
                if (!$backup['ok']) {
                    $fail($backup['error']);
                } else {
                    $run['backup_base'] = $backup['base'];
                    $run['log'][] = 'Backup angelegt: ' . $backup['base'] . '.sql + .zip';
                    $run['step'] = 2;
                    $_SESSION['update_run'] = $run;
                    $msg = 'Schritt 1 fertig: Backup ' . e($backup['base']) . ' angelegt.';
                    $msgKind = 'ok';
                }
            } elseif ($step === 2) {
                $zipName = 'rusher-website-' . $target . '.zip';
                $dest = updateUpdatesDir() . '/' . $zipName;
                $dl = updateDownloadAsset($run['asset_url'], updateGithubToken(), $dest);
                if (!$dl['ok']) {
                    $fail($dl['error']);
                } else {
                    $run['zip_path'] = $dest;
                    $run['log'][] = 'Release-ZIP heruntergeladen (' . updateFormatBytes($dl['bytes']) . ')';
                    $run['step'] = 3;
                    $_SESSION['update_run'] = $run;
                    $msg = 'Schritt 2 fertig: ' . e($zipName) . ' heruntergeladen (' . updateFormatBytes($dl['bytes']) . ').';
                    $msgKind = 'ok';
                }
            } elseif ($step === 3) {
                $extractDir = updateUpdatesDir() . '/v' . $target;
                updateRemoveDir($extractDir);
                $ex = updateExtractZip($run['zip_path'], $extractDir);
                if (!$ex['ok']) {
                    $fail($ex['error']);
                } else {
                    $packageRoot = updatePackageRoot($extractDir);
                    $pkgVersion = updateReadPackageVersion($packageRoot);
                    if ($pkgVersion === '') {
                        $fail('Im entpackten Paket wurde keine Versionsnummer gefunden (includes/config.php fehlt oder ohne SITE_VERSION).');
                    } elseif ($pkgVersion !== $target) {
                        $fail('Das Paket enthält Version ' . $pkgVersion . ', erwartet wurde v' . $target . ' — Abbruch, damit keine falsche Version installiert wird.');
                    } else {
                        $run['extract_dir'] = $extractDir;
                        $run['package_root'] = $packageRoot;
                        $run['log'][] = 'ZIP entpackt (' . $ex['files'] . ' Dateien), Paket-Version v' . $pkgVersion . ' geprüft';
                        $run['step'] = 4;
                        $_SESSION['update_run'] = $run;
                        $msg = 'Schritt 3 fertig: ZIP entpackt (' . $ex['files'] . ' Dateien), Paket-Version v' . $pkgVersion . ' stimmt.';
                        $msgKind = 'ok';
                    }
                }
            } elseif ($step === 4) {
                updateSetMaintenance(true);
                $copy = updateCopyPackageFiles($run['package_root'], updateRootDir());
                if (!$copy['ok']) {
                    $fail($copy['error']);
                } else {
                    // Dateiliste des Updates merken — damit eine spätere
                    // Wiederherstellung auch Dateien löschen kann, die
                    // erst durch das Update neu hinzugekommen sind.
                    @file_put_contents(updateUpdatesDir() . '/last-update-files.json', json_encode($copy['files'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    $patch = updatePatchConfigVersion($target);
                    if (!$patch['ok']) {
                        $fail($patch['error']);
                    } else {
                        $run['log'][] = 'Dateien kopiert (' . $copy['copied'] . ' Dateien), config.php-Version auf v' . $target . ' angepasst';
                        $run['step'] = 5;
                        $_SESSION['update_run'] = $run;
                        $msg = 'Schritt 4 fertig: ' . $copy['copied'] . ' Dateien kopiert (config.php, uploads/, storage/backups/ und storage/updates/ wurden NICHT überschrieben). Wartungsmodus ist an.';
                        $msgKind = 'ok';
                    }
                }
            } elseif ($step === 5) {
                $migration = null;
                $candidates = [
                    $run['package_root'] . '/migrate-v' . updateReleaseVersion(SITE_VERSION) . '-to-v' . $target . '.sql',
                    $run['package_root'] . '/migrate-v' . SITE_VERSION . '-to-v' . $target . '.sql',
                ];
                foreach ($candidates as $cand) {
                    if (is_file($cand)) {
                        $migration = $cand;
                        break;
                    }
                }
                if ($migration === null) {
                    foreach (glob($run['package_root'] . '/migrate-*-to-v' . $target . '.sql') ?: [] as $cand) {
                        $migration = $cand;
                        break;
                    }
                }
                if ($migration === null) {
                    setSetting('site_version', $target);
                    $run['log'][] = 'Keine Migrations-Datei im Paket — site_version direkt auf v' . $target . ' gesetzt';
                    $run['step'] = 6;
                    $_SESSION['update_run'] = $run;
                    $msg = 'Schritt 5: Keine Migrations-Datei im Paket gefunden — site_version wurde direkt auf v' . $target . ' gesetzt.';
                    $msgKind = 'ok';
                } else {
                    $mig = updateRunSqlFile($migration, $pdo);
                    if (!$mig['ok']) {
                        $fail('Migration ' . basename($migration) . ' fehlgeschlagen: ' . $mig['error']);
                    } else {
                        $run['log'][] = 'Migration ' . basename($migration) . ' ausgeführt (' . $mig['executed'] . ' Anweisungen)';
                        $run['step'] = 6;
                        $_SESSION['update_run'] = $run;
                        $msg = 'Schritt 5 fertig: Migration ' . e(basename($migration)) . ' ausgeführt (' . $mig['executed'] . ' Anweisungen).';
                        $msgKind = 'ok';
                    }
                }
            } elseif ($step === 6) {
                $dbVersion = setting('site_version', '');
                $note = '';
                if ($dbVersion !== $target) {
                    setSetting('site_version', $target);
                    $note = ' (site_version stand noch auf v' . $dbVersion . ' und wurde auf v' . $target . ' gesetzt)';
                }
                $cleared = updateClearCache();
                updateSetMaintenance(false);
                updateRemoveDir($run['extract_dir']);
                @unlink($run['zip_path']);
                $finishedTag = $run['tag'];
                $finishedLog = $run['log'];
                unset($_SESSION['update_run']);
                $run = null;
                auditLog('update_erfolgreich', 'Update auf ' . $finishedTag . ' erfolgreich.' . $note);
                $msg = 'Update auf ' . e($finishedTag) . ' erfolgreich!' . $note . ' Cache geleert (' . $cleared . ' Datei(en)), Wartungsmodus aus. ' . implode(' · ', array_map('e', $finishedLog)) . '.';
                $msgKind = 'ok';
            } else {
                $msg = 'Unbekannter Schritt.';
                $msgKind = 'error';
            }
        }
    } elseif ($action === 'cancel_run' && $run !== null) {
        updateAbortRun('Update auf ' . $run['tag'] . ' vom Admin abgebrochen (Schritt ' . $run['step'] . ').');
        $run = null;
        $msg = 'Update abgebrochen. Der Wartungsmodus wurde ausgeschaltet. Bereits kopierte Dateien bleiben wie sie sind — bei Bedarf das Backup unten wiederherstellen.';
        $msgKind = 'warn';
    } elseif ($action === 'restore') {
        $base = basename((string) ($_POST['base'] ?? ''));
        if (!preg_match('/^backup-v[0-9A-Za-z.\-]+$/', $base)) {
            $msg = 'Ungültiger Backup-Name.';
            $msgKind = 'error';
        } else {
            $pair = updateBackupPair($base);
            if ($pair['sql'] === null && $pair['zip'] === null) {
                $msg = 'Backup ' . e($base) . ' nicht gefunden.';
                $msgKind = 'error';
            } else {
                @set_time_limit(300);
                updateSetMaintenance(true);
                $done = [];
                $restoreError = '';
                if ($pair['zip'] !== null) {
                    $tmpDir = updateUpdatesDir() . '/restore-' . time();
                    $ex = updateExtractZip(updateBackupsDir() . '/' . $pair['zip'], $tmpDir);
                    if (!$ex['ok']) {
                        $restoreError = 'Datei-Backup konnte nicht entpackt werden: ' . $ex['error'];
                    } else {
                        // Dateien aus dem Backup zurückspielen — inkl.
                        // config.php (kommt aus dem Backup, Zugangsdaten
                        // sind dieselben, Version ist die alte).
                        $copy = updateCopyPackageFiles($tmpDir, updateRootDir(), false);
                        updateRemoveDir($tmpDir);
                        if (!$copy['ok']) {
                            $restoreError = 'Dateien konnten nicht zurückgespielt werden: ' . $copy['error'];
                        } else {
                            $done[] = $copy['copied'] . ' Dateien zurückgespielt';
                            // Dateien löschen, die erst durch das Update
                            // neu hinzugekommen sind (stehen in
                            // last-update-files.json, aber nicht im Backup).
                            $removed = updateRemoveFilesAddedByUpdate(updateBackupsDir() . '/' . $pair['zip']);
                            if ($removed > 0) {
                                $done[] = $removed . ' Datei(en) entfernt, die erst durch das Update hinzugekommen waren';
                            }
                        }
                    }
                }
                if ($restoreError === '' && $pair['sql'] !== null) {
                    $sql = updateRunSqlFile(updateBackupsDir() . '/' . $pair['sql'], $pdo);
                    if (!$sql['ok']) {
                        $restoreError = 'Datenbank konnte nicht zurückgespielt werden: ' . $sql['error'];
                    } else {
                        $done[] = 'Datenbank zurückgespielt (' . $sql['executed'] . ' Anweisungen)';
                    }
                }
                // Versionsnummer aus dem Backup-Namen ableiten (backup-v6.5-...).
                // Nur als Sicherheitsnetz, wenn bisher kein Fehler auftrat —
                // sonst würde ein Patch-Fehler den eigentlichen Fehler verdecken.
                if ($restoreError === '' && preg_match('/^backup-v([0-9]+(?:\.[0-9]+)*)-/', $base, $m) === 1) {
                    $restoreVersion = $m[1];
                    if (setting('site_version', '') !== $restoreVersion) {
                        setSetting('site_version', $restoreVersion);
                    }
                    $patch = updatePatchConfigVersion($restoreVersion);
                    if (!$patch['ok']) {
                        $restoreError = $patch['error'];
                    }
                }
                updateClearCache();
                updateSetMaintenance(false);
                if ($restoreError !== '') {
                    $msg = 'Wiederherstellung fehlgeschlagen: ' . $restoreError . ' Der Wartungsmodus wurde wieder ausgeschaltet.';
                    $msgKind = 'error';
                    auditLog('update_wiederherstellung_fehlgeschlagen', 'Backup ' . $base . ': ' . $restoreError);
                } else {
                    $msg = 'Backup ' . e($base) . ' wiederhergestellt: ' . implode(', ', $done) . '. Wartungsmodus aus, Cache geleert.';
                    $msgKind = 'ok';
                    auditLog('update_wiederhergestellt', 'Backup ' . $base . ' wiederhergestellt: ' . implode(', ', $done) . '.');
                }
            }
        }
    }
}

// ---------- Aktueller Prüfstand (automatisch beim Öffnen, max. 1×/Stunde API) ----------
$check = updateCheckLatest(false);
$release = $check['release'];
if ($check['ok'] && is_array($release)) {
    $_SESSION['update_latest_release'] = $release;
}
$hasToken = updateGithubToken() !== '';
$zipOk = class_exists('ZipArchive');
$curlOk = function_exists('curl_init');
$latestTag = is_array($release) ? (string) ($release['tag_name'] ?? '') : '';
$updateAvailable = $latestTag !== '' && updateVersionNewer($latestTag, SITE_VERSION);
$backups = updateListBackups();
$backupPairs = [];
foreach ($backups as $b) {
    $base = preg_replace('/\.(sql|zip)$/', '', $b['file']);
    $backupPairs[$base]['files'][$b['kind']] = $b;
    $backupPairs[$base]['mtime'] = $b['mtime'];
}
uksort($backupPairs, static fn(string $a, string $b): int => ($backupPairs[$b]['mtime'] ?? 0) <=> ($backupPairs[$a]['mtime'] ?? 0));

admin_page_start('Update', 'update', [
    'subtitle' => 'GitHub-Releases prüfen, Backup anlegen und Updates per Button installieren — ohne Dateien hochzuladen.',
]);
if ($msg !== '') {
    $cls = $msgKind === 'ok' ? 'alert' : ($msgKind === 'error' ? 'alert alert-error' : 'alert alert-warn');
    echo '<p class="' . $cls . '">' . $msg . '</p>';
}
if (!$zipOk || !$curlOk) {
    echo '<p class="alert alert-error"><strong>Fehlende PHP-Erweiterung:</strong> ';
    if (!$zipOk) {
        echo '„zip" (ZipArchive) fehlt — ohne sie geht weder Backup noch Update. ';
    }
    if (!$curlOk) {
        echo '„curl" fehlt — ohne sie kann kein Release-ZIP heruntergeladen werden. ';
    }
    echo 'Bitte in der php.ini aktivieren bzw. das Paket installieren (z. B. php-zip / php-curl) und den Webserver neu starten.</p>';
}
?>
<div class="card">
  <h2>Version</h2>
  <ul class="kv-list">
    <li><span class="kv-key">Installiert</span><span class="kv-val">v<?php echo e(SITE_VERSION); ?></span></li>
    <li><span class="kv-key">Neueste Version (GitHub)</span><span class="kv-val"><?php echo $latestTag !== '' ? e($latestTag) : '— (noch keine Prüfung möglich)'; ?></span></li>
    <li><span class="kv-key">Letzte Prüfung</span><span class="kv-val"><?php echo (int) ($check['checked_at'] ?? 0) > 0 ? date('d.m.Y H:i', (int) $check['checked_at']) . ' Uhr' . (!empty($check['cached']) ? ' (aus dem Cache, max. 1 Stunde alt)' : '') : 'noch nie'; ?></span></li>
    <li><span class="kv-key">GitHub-Token</span><span class="kv-val"><?php echo $hasToken ? 'Hinterlegt (endet auf ' . e(substr(updateGithubToken(), -4)) . ')' : 'Nicht hinterlegt — nur nötig, wenn das Repo privat ist'; ?></span></li>
  </ul>
  <form method="post" action="update.php" class="inline-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="check">
    <button class="btn" type="submit">Nach Updates suchen</button>
  </form>
  <?php if (!$check['ok']): ?>
    <p class="alert alert-error"><strong>Prüfung fehlgeschlagen:</strong> <?php echo e($check['error']); ?></p>
    <?php if (($check['code'] ?? '') === 'token_noetig'): ?>
      <p>Das Repo <code>xxspobbixx/rusher-website</code> ist vermutlich <strong>privat</strong>. Ohne Token verrät GitHub nicht einmal, ob es ein Release gibt. Trage unten einen Token ein (oder stelle das Repo auf öffentlich — dann geht die Prüfung ohne Token).</p>
    <?php endif; ?>
  <?php elseif ($updateAvailable): ?>
    <p class="alert alert-warn"><strong>Neue Version verfügbar: <?php echo e($latestTag); ?></strong> (installiert: v<?php echo e(SITE_VERSION); ?>) — <a href="#update-installieren">zum Update ↓</a></p>
  <?php else: ?>
    <p class="alert">Du bist auf dem neuesten Stand (v<?php echo e(SITE_VERSION); ?>).</p>
  <?php endif; ?>
</div>

<?php if ($updateAvailable && is_array($release)): ?>
<div class="card" id="update-installieren">
  <h2>Update auf <?php echo e($latestTag); ?> verfügbar</h2>
  <ul class="kv-list">
    <li><span class="kv-key">Release</span><span class="kv-val"><?php echo e((string) ($release['name'] ?? $release['tag_name'])); ?></span></li>
    <li><span class="kv-key">Veröffentlicht</span><span class="kv-val"><?php echo e(date('d.m.Y H:i', strtotime((string) ($release['published_at'] ?? '')))); ?> Uhr</span></li>
    <?php if (!empty($release['html_url'])): ?><li><span class="kv-key">Release-Seite</span><span class="kv-val"><a href="<?php echo e((string) $release['html_url']); ?>" target="_blank" rel="noopener">Auf GitHub ansehen ↗</a></span></li><?php endif; ?>
  </ul>
  <?php if (!empty($release['body'])): ?>
    <h3>Release-Notizen</h3>
    <div class="release-notes"><?php echo nl2br(e((string) $release['body'])); ?></div>
  <?php endif; ?>
  <?php if ($run === null): ?>
    <p class="muted">Der Ablauf legt <strong>zuerst automatisch ein Backup</strong> (Datenbank + Dateien) an, lädt dann das Release-ZIP von GitHub, kopiert die Dateien (ohne <code>includes/config.php</code>, <code>uploads/</code> und die Backup-Ordner) und führt die Datenbank-Migration aus. Währenddessen ist der Wartungsmodus an — nur Admins kommen rein.</p>
    <form method="post" action="update.php">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="install_start">
      <button class="btn" type="submit"<?php echo (!$zipOk || !$curlOk) ? ' disabled' : ''; ?>>Update auf <?php echo e($latestTag); ?> herunterladen &amp; installieren</button>
    </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($run !== null): ?>
<div class="card">
  <h2>Update läuft: <?php echo e($run['tag']); ?></h2>
  <ol class="update-steps">
    <?php foreach ($steps as $n => $label): ?>
      <li class="<?php echo $n < (int) $run['step'] ? 'step-done' : ($n === (int) $run['step'] ? 'step-current' : 'step-pending'); ?>">
        <?php echo $n < (int) $run['step'] ? '✓' : ($n === (int) $run['step'] ? '→' : '·'); ?> Schritt <?php echo $n; ?>: <?php echo e($label); ?>
      </li>
    <?php endforeach; ?>
  </ol>
  <?php if (!empty($run['log'])): ?>
    <ul class="muted small">
      <?php foreach ($run['log'] as $line): ?><li><?php echo e($line); ?></li><?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <form method="post" action="update.php" class="inline-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="install_step">
    <input type="hidden" name="step" value="<?php echo (int) $run['step']; ?>">
    <button class="btn" type="submit">Weiter mit Schritt <?php echo (int) $run['step']; ?>: <?php echo e($steps[(int) $run['step']]); ?></button>
  </form>
  <form method="post" action="update.php" class="inline-form" onsubmit="return confirm('Update wirklich abbrechen? Der Wartungsmodus wird ausgeschaltet. Bereits kopierte Dateien bleiben wie sie sind — bei Bedarf unten das Backup wiederherstellen.');">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="cancel_run">
    <button class="btn btn-ghost" type="submit">Abbrechen (Wartungsmodus aus)</button>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2>Backup</h2>
  <p class="muted">Ein Backup besteht aus zwei Dateien: <code>.sql</code> (Datenbank — Struktur + Daten, <strong>enthält die Passwort-Hashes</strong>, sicher aufbewahren) und <code>.zip</code> (alle Dateien der Installation, inkl. <code>uploads/</code>, ohne <code>cache/</code>). Backups liegen in <code>storage/backups/</code> und sind per Web nicht erreichbar (<code>.htaccess</code>).</p>
  <form method="post" action="update.php" class="inline-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="backup">
    <button class="btn" type="submit"<?php echo !$zipOk ? ' disabled' : ''; ?>>Backup anlegen (Datenbank + Dateien)</button>
  </form>
  <p class="muted small">Auch über <a href="export.php">Export &amp; Backup →</a> erreichbar. Vor jedem Update wird automatisch ein Backup angelegt.</p>
  <?php if ($backupPairs === []): ?>
    <p class="empty">Noch keine Backups vorhanden.</p>
  <?php else: ?>
    <table class="admin-table">
      <thead><tr><th>Backup</th><th>Datum</th><th>Dateien</th><th>Aktionen</th></tr></thead>
      <tbody>
        <?php foreach ($backupPairs as $base => $pair): ?>
          <tr>
            <td><code><?php echo e($base); ?></code></td>
            <td><?php echo date('d.m.Y H:i', (int) $pair['mtime']); ?> Uhr</td>
            <td>
              <?php foreach (['sql' => '.sql (Datenbank)', 'zip' => '.zip (Dateien)'] as $kind => $label): ?>
                <?php if (!empty($pair['files'][$kind])): ?>
                  <a href="update.php?download=<?php echo urlencode((string) $pair['files'][$kind]['file']); ?>"><?php echo $label; ?> (<?php echo updateFormatBytes((int) $pair['files'][$kind]['size']); ?>) ↓</a><br>
                <?php endif; ?>
              <?php endforeach; ?>
            </td>
            <td>
              <form method="post" action="update.php" class="inline-form" onsubmit="return confirm('Backup <?php echo e($base); ?> wirklich wiederherstellen? Die aktuellen Dateien und die Datenbank werden durch das Backup ersetzt. Vorher wird der Wartungsmodus eingeschaltet.');">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="restore">
                <input type="hidden" name="base" value="<?php echo e($base); ?>">
                <button class="btn btn-small" type="submit">Wiederherstellen</button>
              </form>
              <form method="post" action="update.php" class="inline-form" onsubmit="return confirm('Backup <?php echo e($base); ?> wirklich löschen?');">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="backup_delete">
                <input type="hidden" name="base" value="<?php echo e($base); ?>">
                <button class="btn btn-small btn-ghost" type="submit">Löschen</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<div class="card">
  <h2>GitHub-Token (optional)</h2>
  <p class="muted"><strong>Nur nötig, wenn das Repo privat ist — bei öffentlichem Repo leer lassen.</strong> Die Prüfung versucht es zuerst ohne Token. Erst wenn GitHub ohne Token 401/403/404 meldet, ist ein Token nötig. Der Token braucht nur Lese-Zugriff auf das Repo (<em>classic</em> Personal Access Token mit <code>repo</code>-Zugriff oder <em>fine-grained</em> mit <code>Contents: Read</code>).</p>
  <p class="muted">So legst du einen Token an: GitHub → Profilbild → <strong>Settings</strong> → <strong>Developer settings</strong> → <strong>Personal access tokens</strong> → <strong>Tokens (classic)</strong> → <strong>Generate new token</strong> → Haken bei <code>repo</code> → Token kopieren und hier einfügen. Der Token wird in der Datenbank gespeichert (<code>settings.github_token</code>), nie in einer Datei im Repo und nie im Klartext angezeigt — hier siehst du nur die letzten 4 Zeichen.</p>
  <form method="post" action="update.php">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_token">
    <label>GitHub-Token (optional — nur bei privatem Repo)
      <input type="password" name="github_token" value="" placeholder="<?php echo $hasToken ? 'Token hinterlegt (endet auf ' . e(substr(updateGithubToken(), -4)) . ') — leer lassen = behalten' : 'ghp_… (leer lassen bei öffentlichem Repo)'; ?>" autocomplete="off">
    </label>
    <?php if ($hasToken): ?>
      <label class="check"><input type="checkbox" name="delete_token" value="1"> Token löschen</label>
    <?php endif; ?>
    <button class="btn" type="submit">Token speichern</button>
  </form>
  <p class="muted small">Das Feld gibt es auch unter <a href="einstellungen.php">System → Einstellungen</a>.</p>
</div>

<div class="card">
  <h2>Was ein Update (nicht) überschreibt</h2>
  <ul>
    <li><strong>Bleibt erhalten:</strong> <code>includes/config.php</code> (Zugangsdaten — nur die Versionsnummer wird angepasst), <code>storage/installed.lock</code>, <code>storage/backups/</code>, <code>storage/updates/</code>, <code>uploads/</code> (Nutzer-Uploads).</li>
    <li><strong>Wird übernommen:</strong> alle anderen Dateien aus dem Release-ZIP, inkl. <code>.htaccess</code> aus dem Paket.</li>
    <li><strong>Datenbank:</strong> Die Migrations-Datei aus dem Paket (<code>migrate-vA-to-vB.sql</code>) wird ausgeführt. Alle alten Daten bleiben erhalten.</li>
    <li><strong>Bei einem Fehler</strong> bricht das Update ab, der Wartungsmodus wird ausgeschaltet und das Backup vom Anfang des Updates kann hier wiederhergestellt werden.</li>
    <li><strong>Audit-Log:</strong> Prüfung, Backup, Update-Start/Erfolg/Fehler und Wiederherstellung stehen im <a href="audit-log.php">Audit-Log</a>.</li>
  </ul>
</div>
<?php admin_page_end(); ?>
