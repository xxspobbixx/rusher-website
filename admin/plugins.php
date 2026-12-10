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
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/member_auth.php'; // featureEnabled(), integrationen.php (intern)
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';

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
    }
}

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
        <td><strong><?php echo e($entry['name']); ?></strong><br><span class="muted small"><?php echo e($entry['description']); ?></span><br><span class="muted small">ID: <code><?php echo e($id); ?></code> · v<?php echo e($entry['version']); ?><?php echo $entry['source'] === 'upload' ? ' · hochgeladen' : ' · Kern'; ?></span><?php if ($entry['note'] !== ''): ?><br><span class="muted small"><?php echo e($entry['note']); ?></span><?php endif; ?></td>
        <td><?php echo e($entry['category_label']); ?></td>
        <td>
          <?php if ($entry['status'] === 'aktiv'): ?><?php echo admin_badge('Aktiv', 'ok'); ?>
          <?php elseif ($entry['status'] === 'vorbereitung'): ?><?php echo admin_badge('In Vorbereitung', 'info'); ?>
          <?php else: ?><?php echo admin_badge('Inaktiv', 'muted'); ?><?php endif; ?>
        </td>
        <td>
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
<?php admin_page_end(); ?>
