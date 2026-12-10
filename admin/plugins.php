<?php
// v6.8 Admin: Plugin-System — Liste installierter Plugins (plugins/<slug>/),
// ZIP-Upload (max. 5 MB, plugin.json Pflicht, kein Pfad-Traversal, keine
// gefährlichen Dateien außer plugin.php + Assets), Aktivieren/Deaktivieren/
// Löschen, „Alle aktivieren". Ein Plugin kann eine eigene Admin-Seite unter
// admin/plugin.php?plugin=<slug> öffnen (nur wenn aktiv).
// WARNUNG: Plugins führen PHP-Code aus — Upload nur für Panel-Admins.
// Nur Panel-Admins.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/plugins.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $slug = normalizePluginSlug((string) ($_POST['plugin'] ?? ''));
    if ($action === 'aktivieren' && $slug !== '') {
        $active = activePlugins();
        $active[] = $slug;
        setActivePlugins($active);
        $msg = 'Plugin „' . $slug . '" aktiviert.';
        auditLog('plugin_aktiviert', 'Plugin „' . $slug . '" aktiviert.');
    } elseif ($action === 'deaktivieren' && $slug !== '') {
        setActivePlugins(array_values(array_filter(activePlugins(), static fn(string $s): bool => $s !== $slug)));
        $msg = 'Plugin „' . $slug . '" deaktiviert.';
        auditLog('plugin_deaktiviert', 'Plugin „' . $slug . '" deaktiviert.');
    } elseif ($action === 'alle_aktivieren') {
        setActivePlugins(array_keys(installedPlugins()));
        $msg = 'Alle Plugins aktiviert.';
        auditLog('plugin_alle_aktiviert', 'Alle Plugins aktiviert.');
    } elseif ($action === 'loeschen' && $slug !== '') {
        setActivePlugins(array_values(array_filter(activePlugins(), static fn(string $s): bool => $s !== $slug)));
        if (deletePluginDir($slug)) {
            $msg = 'Plugin „' . $slug . '" gelöscht.';
            auditLog('plugin_geloescht', 'Plugin „' . $slug . '" gelöscht.');
        } else {
            $err = 'Plugin „' . $slug . '" konnte nicht gelöscht werden.';
        }
    } elseif ($action === 'upload') {
        $file = $_FILES['plugin_zip'] ?? null;
        if ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $err = 'Keine ZIP-Datei hochgeladen oder Upload fehlgeschlagen (Fehler-Code ' . (int) ($file['error'] ?? 0) . ').';
        } elseif ((int) $file['size'] > 5 * 1024 * 1024) {
            $err = 'Die ZIP-Datei ist größer als 5 MB.';
        } else {
            $check = validatePluginZip((string) $file['tmp_name']);
            if (!$check['ok']) {
                $err = (string) $check['error'];
            } else {
                $slug = (string) $check['slug'];
                $target = pluginsDir() . '/' . $slug;
                if (is_dir($target)) {
                    $err = 'Ein Plugin mit dem Slug „' . $slug . '" existiert schon. Bitte zuerst das alte Plugin löschen oder den Slug in der plugin.json ändern.';
                } else {
                    $zip = new ZipArchive();
                    if ($zip->open((string) $file['tmp_name']) !== true || !@mkdir($target, 0755, true) || !$zip->extractTo($target)) {
                        $err = 'Die ZIP-Datei konnte nicht entpackt werden.';
                    } else {
                        $zip->close();
                        $msg = 'Plugin „' . $slug . '" hochgeladen (deaktiviert). Bitte unten aktivieren, damit es läuft.';
                        auditLog('plugin_hochgeladen', 'Plugin „' . $slug . '" hochgeladen (deaktiviert).');
                    }
                }
            }
        }
    }
}

$plugins = installedPlugins();
$active = activePlugins();

admin_page_start('Plugins', 'plugins', [
    'subtitle' => 'Plugins erweitern das Admin-Panel um eigene Seiten. Upload nur hier, nur für Panel-Admins.',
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
  <p class="muted">Die ZIP-Datei muss im Stammverzeichnis <code>plugin.json</code> (mit name + slug) und <code>plugin.php</code> enthalten. Erlaubt sind außerdem nur Assets (<code>.css</code>, <code>.js</code>, <code>.png</code>, <code>.jpg</code>, <code>.webp</code>, <code>.svg</code>) — im Stammverzeichnis oder im Ordner <code>assets/</code>. Kein Pfad-Traversal (<code>../</code>), keine weiteren PHP-Dateien, keine versteckten Dateien.</p>
  <form method="post" action="plugins.php" enctype="multipart/form-data" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="upload">
    <label>Plugin-ZIP
      <input type="file" name="plugin_zip" accept=".zip" required>
    </label>
    <button class="btn" type="submit">Plugin hochladen</button>
  </form>
</div>

<div class="card">
  <h2>Installierte Plugins (<?php echo count($plugins); ?>, <?php echo count($active); ?> aktiv)</h2>
  <?php if ($plugins === []): ?><p class="muted">Noch keine Plugins installiert.</p>
  <?php else: ?>
  <form method="post" action="plugins.php" class="inline-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="alle_aktivieren">
    <button class="btn" type="submit">Alle aktivieren</button>
  </form>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Plugin</th><th>Slug</th><th>Version</th><th>Autor</th><th>Status</th><th>Aktionen</th></tr></thead>
    <tbody>
    <?php foreach ($plugins as $slug => $meta): $isActive = in_array($slug, $active, true); ?>
      <tr>
        <td><strong><?php echo e((string) $meta['name']); ?></strong><br><span class="muted small"><?php echo e((string) $meta['description']); ?></span></td>
        <td><code><?php echo e($slug); ?></code></td>
        <td><?php echo e((string) $meta['version']); ?></td>
        <td><?php echo e((string) $meta['author']); ?></td>
        <td><?php echo $isActive ? admin_badge('Aktiv', 'ok') : admin_badge('Aus', 'muted'); ?></td>
        <td>
          <?php if ($isActive): ?>
            <a class="btn btn-small" href="plugin.php?plugin=<?php echo e($slug); ?>">Admin-Seite öffnen →</a>
            <form method="post" action="plugins.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="deaktivieren">
              <input type="hidden" name="plugin" value="<?php echo e($slug); ?>">
              <button class="btn btn-small btn-ghost" type="submit">Deaktivieren</button>
            </form>
          <?php else: ?>
            <form method="post" action="plugins.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="aktivieren">
              <input type="hidden" name="plugin" value="<?php echo e($slug); ?>">
              <button class="btn btn-small" type="submit">Aktivieren</button>
            </form>
          <?php endif; ?>
          <form method="post" action="plugins.php" class="inline-form" onsubmit="return confirm('Plugin „<?php echo e(addslashes($slug)); ?>“ wirklich löschen?');">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="loeschen">
            <input type="hidden" name="plugin" value="<?php echo e($slug); ?>">
            <button class="btn btn-small btn-danger" type="submit">Löschen</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php admin_page_end(); ?>
