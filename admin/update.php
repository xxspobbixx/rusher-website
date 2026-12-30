<?php
// v6.6: Update-Manager — GitHub-Releases prüfen, Backup anlegen,
// Update per Button installieren, Backup wiederherstellen.
// Nur Panel-Admins. Jeder Schritt per POST + CSRF-Token (kein Update
// über GET-Links). Ablauf: Schritt 1 Backup, 2 Download, 3 Entpacken,
// 4 Wartungsmodus + Dateien kopieren, 5 DB-Migration, 6 Prüfung +
// Cache leeren + Wartungsmodus aus. Bei einem Fehler: Abbruch,
// Wartungsmodus aus, Wiederherstellen aus dem Backup anbieten.
// v6.7: Das Repo ist ÖFFENTLICH — Prüfung und Download laufen IMMER
// ohne GitHub-Token. Es gibt kein Token-Feld mehr auf dieser Seite
// (und auch nicht unter System → Einstellungen).
// v6.9: EIN-KLICK-UPDATE — ein Button startet alle 6 Schritte
// automatisch nacheinander (assets/js/admin.js ruft die Schritte per
// fetch auf, mit Fortschrittsbalken und Schritt-Status). Die Seite
// antwortet dafür auf POST mit ajax=1 im JSON-Format (ok/step/done/
// error). Die Schritt-für-Schritt-Logik mit dem Weiter-Button bleibt
// als Fallback, falls JavaScript aus ist oder ein fetch fehlschlägt.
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
// v6.9-Fix (B1): Nur Schritt 6 setzt dieses Flag — damit meldet die
// AJAX-Antwort NICHT fälschlich „fertig", wenn install_step ohne
// aktiven Lauf aufgerufen wurde (vorher: run===null => done:true).
$installStepCompleted = false;
// v6.9-Fix (B8): install_start, obwohl schon aktuell — kein Update,
// aber auch kein „Erfolg" (das JS zeigt sonst „Update erfolgreich!").
$installStartNoUpdate = false;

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

// v6.9: AJAX-Antwort für das Ein-Klick-Update — das JS ruft die
// Schritte per fetch mit ajax=1 auf und bekommt JSON statt einer
// kompletten HTML-Seite zurück (ok / nächster Schritt / fertig /
// Fehler). CSRF-Prüfung und POST-only gelten unverändert, weil der
// normale POST-Block oben schon durchlaufen wurde.
$isAjax = ($_SERVER['REQUEST_METHOD'] === 'POST') && (($_POST['ajax'] ?? '') === '1');
$ajaxAction = $isAjax ? (string) ($_POST['action'] ?? '') : '';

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

    if ($action === 'check') {
        $check = updateCheckLatest(true);
        if ($check['ok']) {
            $_SESSION['update_latest_release'] = $check['release'];
            $tag = (string) $check['release']['tag_name'];
            $effective = updateEffectiveInstalledVersion();
            $msg = updateVersionNewer($tag, $effective)
                ? 'Neue Version gefunden: ' . $tag . ' (aktuell v' . $effective . ').'
                : 'Du bist auf dem neuesten Stand (v' . $effective . '). Neueste Version: ' . $tag . '.';
            $msgKind = updateVersionNewer($tag, $effective) ? 'warn' : 'ok';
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
        // v6.9-Fix (B2): Ein bereits laufendes Update NICHT zurücksetzen —
        // ein zweiter Klick / Neuladen würde sonst den Lauf auf Schritt 1
        // zurückwerfen und das erste Backup überschreiben.
        if ($run !== null) {
            $msg = 'Das Update auf ' . e((string) ($run['tag'] ?? '')) . ' läuft bereits (Schritt ' . (int) ($run['step'] ?? 1) . ' von 6) — es wird fortgesetzt.';
            $msgKind = 'info';
        } else {
            $release = $_SESSION['update_latest_release'] ?? null;
        if (!is_array($release) || empty($release['tag_name'])) {
            $msg = 'Kein Release bekannt — bitte zuerst „Nach Updates suchen".';
            $msgKind = 'error';
        } elseif (!updateVersionNewer((string) $release['tag_name'], updateEffectiveInstalledVersion())) {
            $msg = 'Kein Update nötig — du bist schon auf dem neuesten Stand (v' . updateEffectiveInstalledVersion() . ').';
            $msgKind = 'ok';
            $installStartNoUpdate = true; // v6.9-Fix (B8): kein „Erfolg" melden.
        } else {
            $asset = updateFindReleaseAsset($release);
            if ($asset === null) {
                $msg = 'Im Release ' . e((string) $release['tag_name']) . ' wurde kein ZIP-Asset (rusher-website-vX.Y.zip) gefunden — Update abgebrochen.';
                $msgKind = 'error';
            } else {
                $_SESSION['update_run'] = [
                    'tag' => (string) $release['tag_name'],
                    'version' => updateReleaseVersion((string) $release['tag_name']),
                    // v6.9-Fix (B3): Von-Version merken — nach Schritt 4 ist
                    // SITE_VERSION schon die Ziel-Version, die Migration
                    // muss aber von der ALTEN Version aus gesucht werden.
                    'from_version' => updateEffectiveInstalledVersion(),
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
                $dl = updateDownloadAsset($run['asset_url'], $dest); // v6.7: ohne Token (Repo öffentlich).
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
                    // v6.9-Fix (B5): OPcache für die ersetzten PHP-Dateien
                    // invalidieren, sonst laufen Schritt 5+6 evtl. noch mit
                    // den alten Dateien (validate_timestamps=0).
                    // function_exists-Guard: Beim Update VON v6.8 aus (nur
                    // admin/update.php + admin.js aus v6.9 kopiert) gibt es
                    // die Funktion in includes/update.php noch nicht — dann
                    // einfach überspringen (OPcache prüft dort per Timestamp).
                    if (function_exists('updateInvalidateOpcache')) {
                        updateInvalidateOpcache(array_merge($copy['files'], ['admin/update.php', 'includes/update.php', 'includes/functions.php', 'includes/config.php']));
                    }
                    // v7.3.1-Fix: config.php wird hier NICHT mehr auf die
                    // Ziel-Version gepatcht. Vorher stand nach Schritt 4
                    // schon vZIEL in der Anzeige, obwohl die Migration
                    // (Schritt 5) noch gar nicht gelaufen war — nach einem
                    // Abbruch in Schritt 5 log die Versionsanzeige (live
                    // v7.2 → v7.3: Anzeige v7.3, DB nie migriert). Der
                    // Patch passiert erst in Schritt 5 nach erfolgreicher
                    // Migration; Schritt 6 prüft ihn danach nach.
                    $run['log'][] = 'Dateien kopiert (' . $copy['copied'] . ' Dateien), config.php-Version bleibt bis nach der Migration auf der alten Version';
                    $run['step'] = 5;
                    $_SESSION['update_run'] = $run;
                    $msg = 'Schritt 4 fertig: ' . $copy['copied'] . ' Dateien kopiert (config.php, uploads/, storage/backups/ und storage/updates/ wurden NICHT überschrieben). Wartungsmodus ist an.';
                    $msgKind = 'ok';
                }
            } elseif ($step === 5) {
                // v10.2.1-Fix: Migrations-KETTE statt nur einer Datei.
                // Ausgangspunkt ist die DATENBANK-Version (settings.
                // site_version), nicht die Datei-Version: Beim direkten
                // Sprung v10.0.0 -> v10.2.0 lief frueher nur die letzte
                // Migration, die v10.1-Tabellen fehlten, DB blieb v10.0.0
                // bei Dateien v10.2.0 (halb aktualisiert). Die Kette
                // faehrt alle Zwischenschritte in Reihenfolge; gibt es
                // keine Kette, greift die kumulative Direkt-Datei
                // migrate-*-to-v{target} (v10.2.1 enthaelt v10.1 +
                // v10.2 + v10.2.1 in einer Datei, idempotent).
                // v11.0.1: alte .sql-Dateien auf dem Server entfernen
                // (Migrationen sind jetzt eingebettet).
                if (function_exists('updateRemoveObsoleteSqlFiles')) {
                    $removedSql = updateRemoveObsoleteSqlFiles();
                    if ($removedSql > 0) {
                        $run['log'][] = $removedSql . ' veraltete SQL-Datei(en) entfernt (Migrationen eingebettet)';
                    }
                }
                $fromVersion = (string) ($run['from_version'] ?? SITE_VERSION);
                $dbVersion = updateReleaseVersion((string) setting('site_version', ''));
                if ($dbVersion !== '' && preg_match('/^[0-9]+(\.[0-9]+)*$/', $dbVersion) === 1
                    && version_compare($dbVersion, $fromVersion, '<')) {
                    $fromVersion = $dbVersion;
                }
                $migrations = function_exists('updateMigrationChain')
                    ? updateMigrationChain((string) $run['package_root'], $fromVersion, $target)
                    : [];
                if ($migrations === []) {
                    // v11.0.1: kumulative Direkt-Migration eingebettet …
                    $directName = 'migrate-v' . updateReleaseVersion($fromVersion) . '-to-v' . $target . '.sql';
                    $directSql = function_exists('updateEmbeddedMigrationSql')
                        ? updateEmbeddedMigrationSql((string) $run['package_root'], $directName) : null;
                    if ($directSql !== null) {
                        $migrations = [['name' => $directName, 'sql' => $directSql, 'path' => null]];
                    } elseif (function_exists('updateEmbeddedSqlMap')) {
                        foreach (updateEmbeddedSqlMap((string) $run['package_root']) as $candName => $candSql) {
                            if (str_ends_with($candName, '-to-v' . $target . '.sql')) {
                                $migrations = [['name' => $candName, 'sql' => $candSql, 'path' => null]];
                                break;
                            }
                        }
                    }
                    // … Alt-Pakete mit .sql-Dateien als Fallback.
                    if ($migrations === []) {
                        $direct = $run['package_root'] . '/' . $directName;
                        if (is_file($direct)) {
                            $migrations = [$direct];
                        } else {
                            foreach (glob($run['package_root'] . '/migrate-*-to-v' . $target . '.sql') ?: [] as $cand) {
                                $migrations = [$cand];
                                break;
                            }
                        }
                    }
                }
                if ($migrations === []) {
                    setSetting('site_version', $target);
                    $patch = updatePatchConfigVersion($target);
                    if (!$patch['ok']) {
                        $fail('Keine Migration, aber ' . $patch['error']);
                    } else {
                        $run['log'][] = 'Keine Migration im Paket — site_version direkt auf v' . $target . ' gesetzt';
                        $run['step'] = 6;
                        $_SESSION['update_run'] = $run;
                        $msg = 'Schritt 5: Keine Migration im Paket gefunden — site_version wurde direkt auf v' . $target . ' gesetzt.';
                        $msgKind = 'ok';
                    }
                } else {
                    $executedTotal = 0;
                    $migError = '';
                    foreach ($migrations as $migration) {
                        // v11.0.1: Eintrag ist eingebettete Migration
                        // (Array) oder Alt-Paket-Datei (Pfad-String).
                        if (is_array($migration)) {
                            $migName = (string) ($migration['name'] ?? 'Migration');
                            $mig = !empty($migration['sql'])
                                ? updateRunSqlString((string) $migration['sql'], $pdo, $migName)
                                : updateRunSqlFile((string) ($migration['path'] ?? ''), $pdo);
                        } else {
                            $migName = basename((string) $migration);
                            $mig = updateRunSqlFile((string) $migration, $pdo);
                        }
                        $executedTotal += (int) ($mig['executed'] ?? 0);
                        if (!$mig['ok']) {
                            $migError = 'Migration ' . $migName . ' fehlgeschlagen: ' . $mig['error'];
                            break;
                        }
                        $run['log'][] = 'Migration ' . $migName . ' ausgeführt (' . $mig['executed'] . ' Anweisungen)';
                    }
                    if ($migError !== '') {
                        $fail($migError);
                    } else {
                        // Version erst nach erfolgreicher Kette setzen.
                        if (setting('site_version', '') !== $target) {
                            setSetting('site_version', $target);
                        }
                        $patch = updatePatchConfigVersion($target);
                        if (!$patch['ok']) {
                            $fail('Migration lief, aber ' . $patch['error']);
                        } else {
                            $run['log'][] = 'Migrations-Kette ab v' . $fromVersion . ' fertig (' . count($migrations) . ' Migration(en), ' . $executedTotal . ' Anweisungen); Version auf v' . $target . ' gesetzt';
                            $run['step'] = 6;
                            $_SESSION['update_run'] = $run;
                            $msg = 'Schritt 5 fertig: ' . count($migrations) . ' Migration(en) ab v' . e($fromVersion) . ' ausgeführt (' . $executedTotal . ' Anweisungen).';
                            $msgKind = 'ok';
                        }
                    }
                }
            } elseif ($step === 6) {
                // v7.3.1-Fix: Schritt 6 PRÜFT, statt zu schönen — DB UND
                // config.php müssen die Ziel-Version zeigen. Stimmt etwas
                // nicht (z. B. Migration ohne Versions-Setzen, Patch
                // fehlgeschlagen), ist das Update FEHLGESCHLAGEN und wird
                // als solches gemeldet; die Version wird hier NICHT mehr
                // stillschweigend auf das Ziel gesetzt (vorher: „site_version
                // stand noch auf vX und wurde auf vZIEL gesetzt" — genau
                // diese Stelle hat den Fehler von Schritt 5 vertuscht).
                $verify = updateVerifyInstalledVersion($target);
                if (!$verify['ok']) {
                    $fail('Prüfung nach der Migration fehlgeschlagen: ' . $verify['error']);
                } else {
                    $cleared = updateClearCache();
                    updateSetMaintenance(false);
                    updateRemoveDir($run['extract_dir']);
                    @unlink($run['zip_path']);
                    $finishedTag = $run['tag'];
                    $finishedLog = $run['log'];
                    unset($_SESSION['update_run']);
                    $run = null;
                    $installStepCompleted = true; // v6.9-Fix (B1): nur hier ist der Lauf wirklich fertig.
                    auditLog('update_erfolgreich', 'Update auf ' . $finishedTag . ' erfolgreich (DB- und config.php-Version geprüft: v' . $target . ').');
                    $msg = 'Update auf ' . e($finishedTag) . ' erfolgreich! Version geprüft (Datenbank und config.php: v' . $target . '). Cache geleert (' . $cleared . ' Datei(en)), Wartungsmodus aus. ' . implode(' · ', array_map('e', $finishedLog)) . '.';
                    $msgKind = 'ok';
                }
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

// ---------- v6.9: JSON-Antwort für das Ein-Klick-Update ----------
if ($isAjax) {
    header('Content-Type: application/json; charset=UTF-8');
    // $msg enthält HTML-escapten Text (e()) — für JSON zurück in
    // Klartext wandeln, damit das JS ihn direkt anzeigen kann.
    $plainMsg = html_entity_decode(strip_tags($msg), ENT_QUOTES, 'UTF-8');
    if ($msgKind === 'error') {
        // Bei einem Fehler hat der POST-Block den Lauf schon abgebrochen
        // (Wartungsmodus aus, Session-Lauf gelöscht) — das JS zeigt den
        // Fehler und bietet die Wiederherstellung aus dem Backup an.
        echo json_encode([
            'ok' => false,
            'error' => $plainMsg !== '' ? $plainMsg : 'Unbekannter Fehler.',
            'step' => (int) ($_POST['step'] ?? 0),
            'done' => false,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($ajaxAction === 'install_step' && $run === null) {
        if ($installStepCompleted) {
            // Schritt 6 war erfolgreich: Lauf ist fertig und gelöscht.
            echo json_encode([
                'ok' => true,
                'done' => true,
                'step' => 0,
                'message' => $plainMsg,
                'log' => [],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        // v6.9-Fix (B1): install_step ohne aktiven Lauf (z. B. Sitzung
        // weg, Lauf abgebrochen, falscher Schritt) darf NICHT als
        // „fertig" gemeldet werden — vorher stand hier done:true.
        echo json_encode([
            'ok' => false,
            'error' => 'Kein Update-Lauf aktiv — bitte das Update neu starten (System → Update → Nach Updates suchen).',
            'step' => (int) ($_POST['step'] ?? 0),
            'done' => false,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($ajaxAction === 'install_start' && $run === null) {
        // Kein Update nötig (schon aktuell) — nichts zu tun.
        echo json_encode([
            'ok' => true,
            'done' => true,
            'step' => 0,
            // v6.9-Fix (B8): Das JS darf das nicht als „Update
            // erfolgreich!" anzeigen — es wurde gar nichts installiert.
            'no_update' => $installStartNoUpdate,
            'message' => $plainMsg,
            'log' => [],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    echo json_encode([
        'ok' => true,
        'done' => false,
        'step' => is_array($run) ? (int) ($run['step'] ?? 0) : 0,
        'tag' => is_array($run) ? (string) ($run['tag'] ?? '') : '',
        'message' => $plainMsg,
        'log' => is_array($run) ? array_values((array) ($run['log'] ?? [])) : [],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ---------- Aktueller Prüfstand (automatisch beim Öffnen, max. 1×/Stunde API) ----------
// v6.9-Fix (B4): Die automatische Prüfung läuft nur bei GET — bei POST
// (Schritt-Antwort) würde eine fehlschlagende Prüfung sonst als
// .alert-error auf der Seite stehen und vom JS (HTML-Modus) als
// Schritt-Fehler gelesen. Bei POST kommt die Version aus der Session.
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $check = updateCheckLatest(false);
    $release = $check['release'];
    if ($check['ok'] && is_array($release)) {
        $_SESSION['update_latest_release'] = $release;
    }
} else {
    $release = $_SESSION['update_latest_release'] ?? null;
    $check = ['ok' => true, 'error' => '', 'code' => '', 'release' => $release, 'cached' => true, 'checked_at' => (int) setting('update_last_check', '0')];
}
$zipOk = class_exists('ZipArchive');
$curlOk = function_exists('curl_init');
$latestTag = is_array($release) ? (string) ($release['tag_name'] ?? '') : '';
$effectiveVersion = updateEffectiveInstalledVersion();
$updateAvailable = $latestTag !== '' && updateVersionNewer($latestTag, $effectiveVersion);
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
    // v6.9-Fix (B4): id für das JS — die Schritt-Meldung ist damit eindeutig
    // von anderen .alert-error-Elementen (z. B. Prüfungs-Fehler) zu unterscheiden.
    echo '<p class="' . $cls . '" id="update-step-message">' . $msg . '</p>';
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
<style>
/* v6.9: Ein-Klick-Update — Fortschrittsbalken + Schritt-Status. */
.update-progress-bar { height: 14px; background: var(--card-border, #ddd); border-radius: 7px; overflow: hidden; margin: 8px 0; }
#update-progress-fill { height: 100%; width: 0; background: #22c55e; border-radius: 7px; transition: width .4s ease; }
.update-steps { list-style: none; padding: 0; margin: 12px 0; }
.update-steps li { padding: 4px 0; }
.update-steps li.step-done { color: #16a34a; }
.update-steps li.step-done::before { content: "✓ "; }
.update-steps li.step-current { font-weight: bold; }
.update-steps li.step-current::before { content: "→ "; }
.update-steps li.step-pending { opacity: .6; }
.update-steps li.step-pending::before { content: "· "; }
.update-steps li.step-error { color: #dc2626; font-weight: bold; }
.update-steps li.step-error::before { content: "✗ "; }
</style>

<?php if ($updateAvailable || $run !== null): ?>
<div class="card" id="update-progress" hidden>
  <h2>Update läuft…</h2>
  <div class="update-progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="update-progress-bar"><div id="update-progress-fill"></div></div>
  <p id="update-progress-status" class="muted" aria-live="polite">Wird gestartet…</p>
  <ol class="update-steps" id="update-progress-steps">
    <?php foreach ($steps as $n => $label): ?>
      <li data-step="<?php echo $n; ?>" class="step-pending">Schritt <?php echo $n; ?>: <?php echo e($label); ?></li>
    <?php endforeach; ?>
  </ol>
  <ul class="muted small" id="update-progress-log"></ul>
  <p class="alert alert-error" id="update-progress-error" hidden></p>
  <p id="update-progress-done" hidden><strong>Update erfolgreich!</strong> Bitte einmal hart neu laden (Strg+F5), damit die neue Version überall sichtbar ist. <a href="index.php">Zum Dashboard →</a></p>
  <p id="update-progress-restore-hint" hidden>Das Backup vom Anfang des Updates liegt in <code>storage/backups/</code> — es kann unten auf dieser Seite wiederhergestellt werden.</p>
</div>
<?php endif; ?>

<div class="card">
  <h2>Version</h2>
  <ul class="kv-list">
    <li><span class="kv-key">Installiert (Dateien)</span><span class="kv-val">v<?php echo e(SITE_VERSION); ?></span></li>
    <li><span class="kv-key">Datenbank-Version</span><span class="kv-val">v<?php echo e(setting('site_version', '(leer)')); ?><?php echo $effectiveVersion !== SITE_VERSION ? ' — halb aktualisiert, Update repariert die Datenbank' : ''; ?></span></li>
    <li><span class="kv-key">Neueste Version (GitHub)</span><span class="kv-val"><?php echo $latestTag !== '' ? e($latestTag) : '— (noch keine Prüfung möglich)'; ?></span></li>
    <li><span class="kv-key">Letzte Prüfung</span><span class="kv-val"><?php echo (int) ($check['checked_at'] ?? 0) > 0 ? date('d.m.Y H:i', (int) $check['checked_at']) . ' Uhr' . (!empty($check['cached']) ? ' (aus dem Cache, max. 1 Stunde alt)' : '') : 'noch nie'; ?></span></li>
  </ul>
  <form method="post" action="update.php" class="inline-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="check">
    <button class="btn" type="submit">Nach Updates suchen</button>
  </form>
  <form method="post" action="update.php" class="inline-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="update_notice_show_again">
    <button class="btn btn-ghost" type="submit">Update-Hinweis wieder anzeigen</button>
  </form>
  <p class="muted small">Der kleine Hinweis oben im Admin-Panel lässt sich mit × pro Version ausblenden. Bei der nächsten neueren Version erscheint er wieder; hier kannst du ihn jederzeit wieder einblenden.</p>
  <?php if (!$check['ok']): ?>
    <p class="alert alert-error"><strong>Prüfung fehlgeschlagen:</strong> <?php echo e($check['error']); ?></p>
  <?php elseif ($updateAvailable): ?>
    <p class="alert alert-warn"><strong>Neue Version verfügbar: <?php echo e($latestTag); ?></strong> (installiert: v<?php echo e($effectiveVersion); ?>) — <a href="#update-installieren">zum Update ↓</a></p>
  <?php else: ?>
    <p class="alert">Du bist auf dem neuesten Stand (v<?php echo e($effectiveVersion); ?>).</p>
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
    <p class="muted"><strong>Ein Klick genügt:</strong> Der Ablauf legt <strong>zuerst automatisch ein Backup</strong> (Datenbank + Dateien) an, lädt dann das Release-ZIP von GitHub, kopiert die Dateien (ohne <code>includes/config.php</code>, <code>uploads/</code> und die Backup-Ordner) und führt die Datenbank-Migration aus — alle Schritte laufen nacheinander automatisch durch, mit Fortschrittsbalken oben auf dieser Seite. Währenddessen ist der Wartungsmodus an — nur Admins kommen rein. <noscript>Ohne JavaScript läuft das Update Schritt für Schritt: Nach dem Start erscheint ein „Weiter"-Button für jeden Schritt.</noscript></p>
    <form method="post" action="update.php" id="one-click-install-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="install_start">
      <button class="btn" type="submit" id="one-click-update-btn"<?php echo (!$zipOk || !$curlOk) ? ' disabled' : ''; ?>>Update auf <?php echo e($latestTag); ?> installieren (ein Klick)</button>
    </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($run !== null): ?>
<div class="card" id="update-run-card" data-step="<?php echo (int) $run['step']; ?>" data-tag="<?php echo e($run['tag']); ?>" data-csrf="<?php echo e(csrf_token()); ?>">
  <h2>Update läuft: <?php echo e($run['tag']); ?></h2>
  <p class="muted" id="update-auto-note">Mit JavaScript läuft das Update hier automatisch weiter — bitte diese Seite nicht schließen, bis alle 6 Schritte fertig sind. Ohne JavaScript: bitte unten mit dem „Weiter"-Button Schritt für Schritt fortfahren.</p>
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
  <form method="post" action="update.php" class="inline-form" id="update-manual-step-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="install_step">
    <input type="hidden" name="step" value="<?php echo (int) $run['step']; ?>">
    <button class="btn" type="submit" id="update-manual-step-btn">Weiter mit Schritt <?php echo (int) $run['step']; ?>: <?php echo e($steps[(int) $run['step']]); ?></button>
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
  <h2>Kein Token nötig</h2>
  <p class="muted">Das Repo <code>xxspobbixx/rusher-website</code> ist <strong>öffentlich</strong> — die Update-Prüfung und der ZIP-Download laufen immer ohne GitHub-Token. Es gibt kein Token-Feld mehr (weder hier noch unter System → Einstellungen). Ein früher hinterlegter Token wird beim Update auf v6.7 automatisch aus den Einstellungen gelöscht.</p>
</div>

<div class="card">
  <h2>Was ein Update (nicht) überschreibt</h2>
  <ul>
    <li><strong>Bleibt erhalten:</strong> <code>includes/config.php</code> (Zugangsdaten — nur die Versionsnummer wird angepasst, und erst nach erfolgreicher Datenbank-Migration in Schritt 5), <code>storage/installed.lock</code>, <code>storage/backups/</code>, <code>storage/updates/</code>, <code>uploads/</code> (Nutzer-Uploads).</li>
    <li><strong>Wird übernommen:</strong> alle anderen Dateien aus dem Release-ZIP, inkl. <code>.htaccess</code> aus dem Paket.</li>
    <li><strong>Datenbank:</strong> Die im PHP-Code eingebetteten Migrationen aus dem Paket werden ausgeführt (keine .sql-Dateien mehr im Paket). Alle alten Daten bleiben erhalten.</li>
    <li><strong>Ein Klick genügt (v6.9):</strong> „Update installieren (ein Klick)" lässt alle 6 Schritte automatisch nacheinander durchlaufen, mit Fortschrittsbalken. Ohne JavaScript oder bei einem abgebrochenen Schritt bleibt der manuelle „Weiter"-Button als Fallback.</li>
    <li><strong>Bei einem Fehler</strong> bricht das Update ab, der Wartungsmodus wird ausgeschaltet und das Backup vom Anfang des Updates kann hier wiederhergestellt werden.</li>
    <li><strong>Audit-Log:</strong> Prüfung, Backup, Update-Start/Erfolg/Fehler und Wiederherstellung stehen im <a href="audit-log.php">Audit-Log</a>.</li>
  </ul>
</div>
<?php admin_page_end(); ?>
