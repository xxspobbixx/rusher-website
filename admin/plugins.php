<?php
// v7.3 Admin: Plugin Manager — eine Oberfläche für Kern-Funktionen
// (Feature-Schalter + Kern-Systeme) und hochgeladene Plugins.
// Vorbild: test.srv-src.de (dort „Integrationen"), frischer Code,
// nichts von dort kopiert.
// Upload: ZIP (max. 5 MB) mit plugin.json (Hauptformat, plugins/<slug>/)
// oder integration.json (mit deploy-Mapping). Nach dem Upload werden
// die Dateien installiert.
// WARNUNG: Plugins führen PHP-Code auf dem Server aus — Upload nur
// für Panel-Admins.
// v7.5: Plugin-Updates über das offizielle Plugin-Repository auf GitHub
// (Standard xxspobbixx/rusher-website-plugins, öffentlich, kein Token).
// Wie beim Update-Manager der Seite: Prüfung mit 1-Stunden-Cache +
// Button „Nach Plugin-Updates suchen", Badge „Update auf vX verfügbar"
// und EIN KLICK PRO PLUGIN startet sein Update mit sichtbaren
// Schritten (Backup → Download → Entpacken → Prüfen → Ersetzen →
// Fertig, per fetch + Fortschrittsbalken; ohne JavaScript läuft alles
// in einem Durchlauf). Nicht installierte Plugins aus dem Repository
// können per Klick installiert werden. Logik: includes/plugin_updates.php.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/member_auth.php'; // featureEnabled(), integrationen.php (intern)
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/plugin_updates.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';
$pluginUpdateStepLog = []; // Schritt-Details des letzten Updates (ohne JS)

// AJAX-Antwort für das Ein-Klick-Plugin-Update (wie admin/update.php):
// Das JS ruft die Schritte per fetch mit ajax=1 auf und bekommt JSON
// zurück (ok / nächster Schritt / fertig / Fehler). CSRF + POST-only
// gelten unverändert, weil der normale POST-Block unten durchläuft.
$isAjax = ($_SERVER['REQUEST_METHOD'] === 'POST') && (($_POST['ajax'] ?? '') === '1');
$pluginAjaxReply = static function (array $data): void {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id = normalizeIntegrationId((string) ($_POST['integration'] ?? ''));
    if ($action === 'aktivieren' && $id !== '') {
        if (integrationSetStatus($id, true)) {
            $msg = 'Plugin „' . $id . '" aktiviert.';
            auditLog('plugin_aktiviert', 'Plugin „' . $id . '" aktiviert.');
        } else {
            $err = 'Plugin „' . $id . '" konnte nicht aktiviert werden (Kernfunktion oder nicht gefunden).';
        }
    } elseif ($action === 'deaktivieren' && $id !== '') {
        if (integrationSetStatus($id, false)) {
            $msg = 'Plugin „' . $id . '" deaktiviert.';
            auditLog('plugin_deaktiviert', 'Plugin „' . $id . '" deaktiviert.');
        } else {
            $err = 'Plugin „' . $id . '" konnte nicht deaktiviert werden (Kernfunktion oder nicht gefunden).';
        }
    } elseif ($action === 'alle_aktivieren') {
        $n = integrationActivateAll();
        $msg = $n . ' Plugin(en) aktiviert (alle schaltbaren).';
        auditLog('plugin_alle_aktiviert', $n . ' Plugins aktiviert (Alle aktivieren & deployen).');
    } elseif ($action === 'loeschen' && $id !== '') {
        if (integrationDelete($id)) {
            $msg = 'Plugin „' . $id . '" gelöscht. Hinweis: Dateien, die per deploy-Mapping nach includes/ oder admin/ kopiert wurden, bleiben aus Sicherheitsgründen erhalten — bitte ggf. von Hand entfernen.';
            auditLog('plugin_geloescht', 'Plugin „' . $id . '" gelöscht.');
        } else {
            $err = 'Plugin „' . $id . '" konnte nicht gelöscht werden (Kern-Plugins können nicht gelöscht werden).';
        }
    } elseif ($action === 'upload') {
        $file = $_FILES['integration_zip'] ?? null;
        if ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $err = 'Keine ZIP-Datei hochgeladen oder Upload fehlgeschlagen (Fehler-Code ' . (int) ($file['error'] ?? 0) . ').';
        } elseif ((int) $file['size'] > 5 * 1024 * 1024) {
            $err = 'Die ZIP-Datei ist größer als 5 MB.';
        } else {
            $check = validateIntegrationZip((string) $file['tmp_name']);
            if (!$check['ok']) {
                $err = (string) $check['error'];
            } else {
                $result = installIntegrationZip((string) $file['tmp_name'], $check);
                if ($result['ok']) {
                    $msg = (string) $result['message'];
                    $newId = ($check['format'] ?? '') === 'plugin' ? (string) $check['slug'] : (string) $check['id'];
                    auditLog('plugin_hochgeladen', 'Plugin „' . $newId . '" hochgeladen (' . ($check['format'] ?? 'plugin') . ').');
                } else {
                    $err = (string) $result['error'];
                }
            }
        }
    } elseif ($action === 'plugin_update_check') {
        // v7.5: Frische Prüfung gegen das Plugin-Repository (Cache ignorieren).
        $check = pluginUpdateCheck(true);
        if ($check['ok']) {
            $updates = pluginUpdateAvailable($check['plugins']);
            $msg = $updates === []
                ? 'Plugin-Update-Prüfung fertig: Alle Plugins sind auf dem neuesten Stand (' . count($check['plugins']) . ' Plugins im Repository ' . pluginUpdateRepo() . ').'
                : 'Plugin-Update-Prüfung fertig: ' . count($updates) . ' Update(s) verfügbar — siehe unten, jedes Plugin einzeln per Klick.';
        } else {
            $err = 'Plugin-Update-Prüfung fehlgeschlagen: ' . $check['error'];
        }
    } elseif ($action === 'plugin_update_repo') {
        $repo = trim((string) ($_POST['plugin_update_repo'] ?? ''));
        if (!pluginUpdateRepoValid($repo)) {
            $err = 'Ungültiges Repository — bitte im Format „owner/name" eintragen (z. B. xxspobbixx/rusher-website-plugins).';
        } else {
            setSetting('plugin_update_repo', $repo);
            // Cache leeren, damit die nächste Prüfung das neue Repo liest.
            setSetting('plugin_update_last_check', '0');
            setSetting('plugin_update_manifest', '');
            setSetting('plugin_update_last_error', '');
            $msg = 'Plugin-Repository gespeichert: ' . $repo . '. Bitte jetzt „Nach Plugin-Updates suchen" klicken.';
            auditLog('plugin_update_repo', 'Plugin-Repository geändert auf ' . $repo . '.');
        }
    } elseif ($action === 'plugin_update_start') {
        // v7.5: Ein Klick startet das Update DIESES Plugins (oder die
        // Installation, wenn es noch nicht installiert ist).
        $slug = normalizePluginSlug((string) ($_POST['plugin'] ?? ''));
        $manifest = pluginUpdateCachedManifest();
        if ($slug === '' || !isset($manifest[$slug])) {
            $message = 'Plugin nicht im Repository gefunden — bitte zuerst „Nach Plugin-Updates suchen" klicken.';
            if ($isAjax) {
                $pluginAjaxReply(['ok' => false, 'error' => $message]);
            }
            $err = $message;
        } elseif ($isAjax) {
            $installed = readPluginMeta($slug);
            $_SESSION['plugin_update_run'] = [
                'slug' => $slug,
                'name' => (string) ($manifest[$slug]['name'] ?? $slug),
                'from_version' => $installed !== null ? (string) $installed['version'] : '',
                'to_version' => (string) $manifest[$slug]['version'],
                'backup' => '',
                'zip' => '',
                'tmp' => '',
                'step' => 1,
            ];
            $pluginAjaxReply(['ok' => true, 'step' => 1, 'done' => false, 'slug' => $slug,
                'message' => 'Update für „' . (string) ($manifest[$slug]['name'] ?? $slug) . '" auf v' . (string) $manifest[$slug]['version'] . ' gestartet.']);
        } else {
            // Ohne JavaScript: alle 6 Schritte in einem Durchlauf.
            @set_time_limit(300);
            $result = pluginUpdateInstall($slug);
            $pluginUpdateStepLog = $result['steps'];
            if ($result['ok']) {
                $msg = (string) ($result['steps'][6] ?? 'Plugin-Update fertig.');
            } else {
                $err = 'Plugin-Update fehlgeschlagen in Schritt ' . (int) ($result['failed_step'] ?? 0) . ': ' . $result['error'];
            }
        }
    } elseif ($action === 'plugin_update_step') {
        // v7.5: Einen Schritt des laufenden Plugin-Updates ausführen (AJAX).
        $run = $_SESSION['plugin_update_run'] ?? null;
        $step = (int) ($_POST['step'] ?? 0);
        if (!is_array($run) || $step !== (int) ($run['step'] ?? 0)) {
            $pluginAjaxReply(['ok' => false, 'error' => 'Ungültiger Schritt — bitte das Plugin-Update neu starten.']);
        }
        @set_time_limit(300);
        $result = pluginUpdateRunStep($run, $step);
        if (!$result['ok']) {
            pluginUpdateCleanupRun($run);
            auditLog('plugin_update_fehlgeschlagen', 'Plugin-Update „' . (string) $run['slug'] . '" fehlgeschlagen in Schritt ' . $step . ': ' . $result['error']);
            unset($_SESSION['plugin_update_run']);
            $pluginAjaxReply(['ok' => false, 'step' => $step, 'error' => 'Schritt ' . $step . ' fehlgeschlagen: ' . $result['error']]);
        }
        if ($step >= 6) {
            unset($_SESSION['plugin_update_run']);
            $pluginAjaxReply(['ok' => true, 'step' => 6, 'done' => true, 'message' => (string) $result['detail']]);
        }
        $run['step'] = $step + 1;
        $_SESSION['plugin_update_run'] = $run;
        $pluginAjaxReply(['ok' => true, 'step' => $step + 1, 'done' => false, 'message' => (string) $result['detail']]);
    } elseif ($action === 'plugin_update_all') {
        // v7.5: Zusatz-Button — alle verfügbaren Updates nacheinander.
        // Die Einzel-Buttons pro Plugin bleiben der Hauptweg.
        @set_time_limit(600);
        $check = pluginUpdateCheck(false);
        $updates = $check['ok'] ? pluginUpdateAvailable($check['plugins']) : [];
        if ($updates === []) {
            $msg = 'Keine Plugin-Updates verfügbar.';
        } else {
            $doneNames = [];
            $failures = [];
            foreach (array_keys($updates) as $slug) {
                $result = pluginUpdateInstall((string) $slug);
                if ($result['ok']) {
                    $doneNames[] = (string) $updates[$slug]['name'] . ' v' . (string) $updates[$slug]['available'];
                } else {
                    $failures[] = (string) $updates[$slug]['name'] . ' (' . $result['error'] . ')';
                }
            }
            if ($doneNames !== []) {
                $msg = count($doneNames) . ' Plugin(s) aktualisiert: ' . implode(', ', $doneNames) . '.';
            }
            if ($failures !== []) {
                $err = 'Fehlgeschlagen: ' . implode('; ', $failures);
            }
        }
    }
}

// v7.5: Automatische Plugin-Update-Prüfung (höchstens 1× pro Stunde,
// gecacht — wie beim Seiten-Update-Manager). Fehler brechen die Seite
// nie ab, sie werden unten in der Update-Karte angezeigt.
$pluginUpdateState = pluginUpdateCheck(false);
$pluginManifest = $pluginUpdateState['ok'] ? $pluginUpdateState['plugins'] : pluginUpdateCachedManifest();
$pluginUpdates = pluginUpdateAvailable($pluginManifest);
$pluginNotInstalled = pluginUpdateNotInstalled($pluginManifest);
$pluginUpdateLastCheck = (int) setting('plugin_update_last_check', '0');
$pluginUpdateLastError = setting('plugin_update_last_error', '');

// Filter (GET): Suche, Status, Kategorie.
$q = trim((string) ($_GET['q'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? 'alle');
if (!in_array($statusFilter, ['alle', 'aktiv', 'inaktiv', 'vorbereitung'], true)) {
    $statusFilter = 'alle';
}
$katFilter = (string) ($_GET['kat'] ?? 'alle');
$cats = integrationCategories();
if ($katFilter !== 'alle' && !isset($cats[$katFilter])) {
    $katFilter = 'alle';
}
$all = integrationList();
$filtered = [];
foreach ($all as $id => $entry) {
    if ($statusFilter !== 'alle' && $entry['status'] !== $statusFilter) {
        continue;
    }
    if ($katFilter !== 'alle' && $entry['category'] !== $katFilter) {
        continue;
    }
    if ($q !== '') {
        $hay = mb_strtolower($entry['name'] . ' ' . $id . ' ' . $entry['description'], 'UTF-8');
        if (!str_contains($hay, mb_strtolower($q, 'UTF-8'))) {
            continue;
        }
    }
    $filtered[$id] = $entry;
}
ksort($filtered);
$activeCount = count(array_filter($all, static fn(array $e): bool => $e['status'] === 'aktiv'));

admin_page_start('Plugin Manager', 'plugins', [
    'subtitle' => 'Kern-Funktionen und hochgeladene Plugins an einer Stelle — wie bei WordPress, nur für diese Seite.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>

<div class="card">
  <h2>⚠️ Sicherheitshinweis</h2>
  <p><strong>Plugins führen PHP-Code auf dem Server aus.</strong> Installiere nur Plugins aus Quellen, denen du vertraust — ein bösartiges Plugin kann Daten lesen, ändern oder löschen. Ein Plugin kann außerdem nur dann eine eigene Admin-Seite öffnen, wenn es hier aktiviert wurde.</p>
</div>

<div class="card">
  <h2>🔄 Plugin-Updates (GitHub-Repository)</h2>
  <p class="muted">Der Plugin Manager prüft das offizielle Plugin-Repository <code><?php echo e(pluginUpdateRepo()); ?></code> auf neue Plugin-Versionen — wie der Update-Manager der Seite, nur pro Plugin: Jedes Plugin wird <strong>einzeln</strong> per Klick aktualisiert (Backup → Download → Entpacken → Prüfen → Ersetzen → Fertig). Einstellungen und Aktiv-Status bleiben erhalten, bei einem Fehler bleibt die alte Version unverändert. Das Repository ist öffentlich, es wird kein GitHub-Token gebraucht. Die automatische Prüfung läuft höchstens 1× pro Stunde.</p>
  <?php if ($pluginUpdateLastCheck > 0): ?>
  <p class="muted small">Letzte Prüfung: <?php echo e(date('d.m.Y H:i', $pluginUpdateLastCheck)); ?> Uhr<?php echo !empty($pluginUpdateState['cached']) ? ' (aus dem Cache)' : ''; ?> · <?php echo count($pluginManifest); ?> Plugin(s) im Repository · <?php echo count($pluginUpdates); ?> Update(s) verfügbar</p>
  <?php endif; ?>
  <?php if ($pluginUpdateLastError !== ''): ?>
  <p class="alert alert-error">Letzte Prüfung fehlgeschlagen: <?php echo e($pluginUpdateLastError); ?></p>
  <?php endif; ?>
  <form method="post" action="plugins.php" class="inline-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="plugin_update_check">
    <button class="btn" type="submit">Nach Plugin-Updates suchen</button>
  </form>
  <?php if (count($pluginUpdates) > 1): ?>
  <form method="post" action="plugins.php" class="inline-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="plugin_update_all">
    <button class="btn btn-ghost" type="submit">Alle Plugins aktualisieren (<?php echo count($pluginUpdates); ?>)</button>
  </form>
  <?php endif; ?>

  <?php if ($pluginUpdateStepLog !== []): ?>
  <ol>
    <?php foreach ($pluginUpdateStepLog as $stepNr => $detail): ?>
    <li>✅ <?php echo e(pluginUpdateSteps()[$stepNr] ?? ('Schritt ' . $stepNr)); ?> — <?php echo e($detail); ?></li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>

  <div id="plugin-update-progress" hidden>
    <h3 id="plugin-update-progress-title">Plugin-Update läuft …</h3>
    <div style="background:#e5e7eb;border-radius:999px;height:14px;overflow:hidden;margin:8px 0">
      <div id="plugin-update-progress-fill" style="background:linear-gradient(90deg,#7c3aed,#2563eb,#06b6d4);height:100%;width:0%"></div>
    </div>
    <ol id="plugin-update-progress-steps">
      <?php foreach (pluginUpdateSteps() as $stepNr => $label): ?>
      <li data-step="<?php echo $stepNr; ?>">⏳ <?php echo e($label); ?></li>
      <?php endforeach; ?>
    </ol>
    <p id="plugin-update-progress-status" class="muted small"></p>
    <p id="plugin-update-progress-error" class="alert alert-error" hidden></p>
    <p id="plugin-update-progress-done" class="alert" hidden></p>
  </div>

  <?php if ($pluginUpdates !== []): ?>
  <h3>Verfügbare Updates (<?php echo count($pluginUpdates); ?>)</h3>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Plugin</th><th>Installiert</th><th>Verfügbar</th><th>Aktion</th></tr></thead>
    <tbody>
    <?php foreach ($pluginUpdates as $slug => $upd): ?>
      <tr>
        <td><strong><?php echo e($upd['name']); ?></strong><br><span class="muted small">ID: <code><?php echo e($slug); ?></code></span></td>
        <td>v<?php echo e($upd['installed']); ?></td>
        <td><?php echo admin_badge('Update auf v' . $upd['available'] . ' verfügbar', 'warn'); ?></td>
        <td>
          <form method="post" action="plugins.php" class="inline-form plugin-update-form">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="plugin_update_start">
            <input type="hidden" name="plugin" value="<?php echo e($slug); ?>">
            <button class="btn btn-small" type="submit" data-plugin-name="<?php echo e($upd['name']); ?>" data-plugin-version="<?php echo e($upd['available']); ?>">Auf v<?php echo e($upd['available']); ?> aktualisieren (ein Klick)</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php elseif ($pluginManifest !== []): ?>
  <p class="muted">Alle installierten Plugins sind auf dem neuesten Stand.</p>
  <?php endif; ?>

  <?php if ($pluginNotInstalled !== []): ?>
  <h3>Im Repository, aber noch nicht installiert (<?php echo count($pluginNotInstalled); ?>)</h3>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Plugin</th><th>Version</th><th>Aktion</th></tr></thead>
    <tbody>
    <?php foreach ($pluginNotInstalled as $slug => $entry): ?>
      <tr>
        <td><strong><?php echo e($entry['name']); ?></strong><br><span class="muted small"><?php echo e($entry['description']); ?></span><br><span class="muted small">ID: <code><?php echo e($slug); ?></code></span></td>
        <td>v<?php echo e($entry['version']); ?></td>
        <td>
          <form method="post" action="plugins.php" class="inline-form plugin-update-form">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="plugin_update_start">
            <input type="hidden" name="plugin" value="<?php echo e($slug); ?>">
            <button class="btn btn-small" type="submit" data-plugin-name="<?php echo e($entry['name']); ?>" data-plugin-version="<?php echo e($entry['version']); ?>">Installieren (ein Klick)</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>

  <form method="post" action="plugins.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="plugin_update_repo">
    <label>Plugin-Repository (GitHub, Format owner/name — öffentlich, kein Token)
      <input type="text" name="plugin_update_repo" value="<?php echo e(pluginUpdateRepo()); ?>">
    </label>
    <button class="btn btn-small btn-ghost" type="submit">Repository speichern</button>
  </form>
</div>

<div class="card">
  <h2>Plugin hochladen (ZIP, max. 5 MB)</h2>
  <p class="muted">Die ZIP-Datei muss im Stammverzeichnis eine <code>plugin.json</code> (mit <code>name</code>, <code>slug</code>, <code>version</code>, <code>description</code>) und eine <code>plugin.php</code> als Einstieg enthalten. Optional zusätzlich Assets (<code>.css</code>, <code>.js</code>, <code>.png</code>, <code>.jpg</code>, <code>.webp</code>, <code>.svg</code>). Alternativ wird auch ein Paket mit <code>integration.json</code> akzeptiert (mit <code>id</code>, <code>name</code>, <code>version</code>, <code>description</code>; optional <code>category</code>, <code>autoload</code>, <code>admin_nav</code>, <code>deploy</code>). Kein Pfad-Traversal (<code>../</code>), keine versteckten Dateien, <code>includes/config.php</code> kann nicht überschrieben werden.</p>
  <p class="muted"><strong>Nach dem Upload werden die Dateien installiert.</strong> Ein Paket mit <code>integration.json</code> wird direkt aktiviert; ein Plugin im <code>plugin.json</code>-Format bitte unten aktivieren.</p>
  <form method="post" action="plugins.php" enctype="multipart/form-data" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="upload">
    <label>Plugin-ZIP
      <input type="file" name="integration_zip" accept=".zip" required>
    </label>
    <button class="btn" type="submit">Hochladen &amp; installieren</button>
  </form>
</div>

<div class="card">
  <h2>Installierte Plugins (<?php echo count($all); ?>, <?php echo $activeCount; ?> aktiv)</h2>
  <form method="get" action="plugins.php" class="form-block">
    <label>Suche
      <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Name, ID oder Beschreibung …">
    </label>
    <label>Status
      <select name="status">
        <?php foreach (['alle' => 'Alle', 'aktiv' => 'Aktiv', 'inaktiv' => 'Inaktiv', 'vorbereitung' => 'In Vorbereitung'] as $v => $label): ?>
          <option value="<?php echo e($v); ?>"<?php echo $statusFilter === $v ? ' selected' : ''; ?>><?php echo e($label); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Kategorie
      <select name="kat">
        <option value="alle"<?php echo $katFilter === 'alle' ? ' selected' : ''; ?>>Alle Kategorien</option>
        <?php foreach ($cats as $k => $label): ?>
          <option value="<?php echo e($k); ?>"<?php echo $katFilter === $k ? ' selected' : ''; ?>><?php echo e($label); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <button class="btn btn-small" type="submit">Filtern</button>
    <?php if ($q !== '' || $statusFilter !== 'alle' || $katFilter !== 'alle'): ?><a class="btn btn-small btn-ghost" href="plugins.php">Filter zurücksetzen</a><?php endif; ?>
  </form>
  <form method="post" action="plugins.php" class="inline-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="alle_aktivieren">
    <button class="btn" type="submit">Alle aktivieren &amp; deployen</button>
  </form>
  <p class="muted small">Fehlen Menüeinträge eines Plugins? Klicke oben auf „Alle aktivieren &amp; deployen" oder prüfe, ob die Dateien unter <code>admin/</code> bzw. im Seiten-Root liegen.</p>
  <?php if ($filtered === []): ?>
    <p class="muted">Keine Plugins für diesen Filter gefunden.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Plugin</th><th>Kategorie</th><th>Status</th><th>Aktionen</th></tr></thead>
    <tbody>
    <?php foreach ($filtered as $id => $entry): ?>
      <tr>
        <td><strong><?php echo e($entry['name']); ?></strong><br><span class="muted small"><?php echo e($entry['description']); ?></span><br><span class="muted small">ID: <code><?php echo e($id); ?></code> · v<?php echo e($entry['version']); ?><?php echo $entry['source'] === 'upload' ? ' · hochgeladen' : ' · Kern'; ?></span><?php if (isset($pluginUpdates[$id])): ?><br><?php echo admin_badge('Update auf v' . $pluginUpdates[$id]['available'] . ' verfügbar', 'warn'); ?><?php endif; ?><?php if ($entry['note'] !== ''): ?><br><span class="muted small"><?php echo e($entry['note']); ?></span><?php endif; ?></td>
        <td><?php echo e($entry['category_label']); ?></td>
        <td>
          <?php if ($entry['status'] === 'aktiv'): ?><?php echo admin_badge('Aktiv', 'ok'); ?>
          <?php elseif ($entry['status'] === 'vorbereitung'): ?><?php echo admin_badge('In Vorbereitung', 'info'); ?>
          <?php else: ?><?php echo admin_badge('Inaktiv', 'muted'); ?><?php endif; ?>
        </td>
        <td>
          <?php if (isset($pluginUpdates[$id])): ?>
            <form method="post" action="plugins.php" class="inline-form plugin-update-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="plugin_update_start">
              <input type="hidden" name="plugin" value="<?php echo e($id); ?>">
              <button class="btn btn-small" type="submit" data-plugin-name="<?php echo e($entry['name']); ?>" data-plugin-version="<?php echo e($pluginUpdates[$id]['available']); ?>">Auf v<?php echo e($pluginUpdates[$id]['available']); ?> aktualisieren</button>
            </form>
          <?php endif; ?>
          <?php if ($entry['kind'] === 'link'): ?><a class="btn btn-small" href="einstellungen.php">Einstellungen öffnen →</a>
          <?php elseif ($entry['admin_url'] !== null): ?><a class="btn btn-small" href="<?php echo e($entry['admin_url']); ?>">Admin-Seite öffnen →</a>
          <?php endif; ?>
          <?php if ($entry['can_activate']): ?>
            <form method="post" action="plugins.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="aktivieren">
              <input type="hidden" name="integration" value="<?php echo e($id); ?>">
              <button class="btn btn-small" type="submit">Aktivieren</button>
            </form>
          <?php endif; ?>
          <?php if ($entry['can_deactivate']): ?>
            <form method="post" action="plugins.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="deaktivieren">
              <input type="hidden" name="integration" value="<?php echo e($id); ?>">
              <button class="btn btn-small btn-ghost" type="submit">Deaktivieren</button>
            </form>
          <?php endif; ?>
          <?php if ($entry['can_delete']): ?>
            <form method="post" action="plugins.php" class="inline-form" onsubmit="return confirm('Plugin „<?php echo e(addslashes($id)); ?>“ wirklich löschen?');">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="loeschen">
              <input type="hidden" name="integration" value="<?php echo e($id); ?>">
              <button class="btn btn-small btn-danger" type="submit">Löschen</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Paket-Format (plugin.json)</h2>
  <p class="muted">Ein Plugin ist eine ZIP-Datei mit einer <code>plugin.json</code> und einer <code>plugin.php</code> im Stammverzeichnis. Beispiel (Tickets):</p>
  <pre>{
  "name": "Tickets",
  "slug": "tickets",
  "version": "1.0.0",
  "author": "Rusher-Website",
  "description": "Support-Tickets für Mitglieder.",
  "category": "community"
}</pre>
  <p class="muted"><code>plugin.php</code> ist der Einstieg des Plugins: Sie definiert die Funktionen des Plugins und — wenn vorhanden — die Admin-Seite liegt in <code>admin.php</code> im Plugin-Ordner und wird über <code>admin/plugin.php?plugin=&lt;slug&gt;</code> geöffnet. Alternativ wird auch ein Paket mit <code>integration.json</code> akzeptiert (mit <code>deploy</code>-Mapping und <code>autoload</code>-Dateien).</p>
</div>
<script>
// v7.5: Ein-Klick-Plugin-Update — ein Klick pro Plugin startet seine
// 6 Schritte automatisch nacheinander (wie beim Seiten-Update-Manager),
// mit Fortschrittsbalken und Schritt-Status. Ohne JavaScript läuft das
// Update als normaler Formular-POST in einem Durchlauf.
(function () {
  var progress = document.getElementById('plugin-update-progress');
  if (!progress || !window.fetch) return;
  var fill = document.getElementById('plugin-update-progress-fill');
  var title = document.getElementById('plugin-update-progress-title');
  var statusEl = document.getElementById('plugin-update-progress-status');
  var errorEl = document.getElementById('plugin-update-progress-error');
  var doneEl = document.getElementById('plugin-update-progress-done');
  var stepItems = {};
  progress.querySelectorAll('#plugin-update-progress-steps li[data-step]').forEach(function (li) {
    stepItems[li.getAttribute('data-step')] = li;
  });
  var running = false;

  function setStep(step, icon) {
    var li = stepItems[String(step)];
    if (li) li.textContent = icon + ' ' + li.textContent.replace(/^\S+\s/, '');
  }
  function setProgress(step) {
    fill.style.width = Math.round((step / 6) * 100) + '%';
  }
  function post(fields) {
    var fd = new FormData();
    Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
    fd.append('ajax', '1');
    return fetch('plugins.php', { method: 'POST', credentials: 'same-origin', body: fd })
      .then(function (r) { return r.json(); });
  }
  function runStep(csrf, step) {
    setStep(step, '🔄');
    setProgress(step - 1);
    statusEl.textContent = 'Schritt ' + step + ' von 6 läuft …';
    return post({ csrf_token: csrf, action: 'plugin_update_step', step: String(step) })
      .then(function (data) {
        if (!data.ok) throw new Error(data.error || 'Unbekannter Fehler.');
        setStep(step, '✅');
        setProgress(step);
        statusEl.textContent = data.message || '';
        if (data.done) {
          doneEl.hidden = false;
          doneEl.textContent = '✅ ' + (data.message || 'Fertig.');
          statusEl.textContent = 'Die Seite wird neu geladen …';
          setTimeout(function () { window.location.reload(); }, 1500);
          return null;
        }
        return runStep(csrf, data.step);
      });
  }

  document.querySelectorAll('form.plugin-update-form').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (running) { ev.preventDefault(); return; }
      ev.preventDefault();
      running = true;
      var btn = form.querySelector('button[type="submit"]');
      var name = btn ? btn.getAttribute('data-plugin-name') : 'Plugin';
      var version = btn ? btn.getAttribute('data-plugin-version') : '';
      var csrf = form.querySelector('input[name="csrf_token"]').value;
      var slug = form.querySelector('input[name="plugin"]').value;
      progress.hidden = false;
      errorEl.hidden = true;
      doneEl.hidden = true;
      title.textContent = 'Plugin-Update: ' + name + (version ? ' auf v' + version : '');
      Object.keys(stepItems).forEach(function (s) { setStep(s, '⏳'); });
      setProgress(0);
      progress.scrollIntoView({ behavior: 'smooth', block: 'center' });
      post({ csrf_token: csrf, action: 'plugin_update_start', plugin: slug })
        .then(function (data) {
          if (!data.ok) throw new Error(data.error || 'Start fehlgeschlagen.');
          return runStep(csrf, data.step);
        })
        .catch(function (err) {
          running = false;
          errorEl.hidden = false;
          errorEl.textContent = '❌ ' + err.message + ' Das Plugin bleibt unverändert (Backup in storage/backups/).';
          statusEl.textContent = '';
        });
    });
  });
})();
</script>
<?php admin_page_end(); ?>
