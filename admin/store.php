<?php
// v7.9 Admin: Store / Downloads verwalten — Einträge anlegen,
// bearbeiten, löschen, neue Versionen hochladen (APK, ZIP, …),
// Icon + Screenshots, Kategorie, Sichtbarkeit (öffentlich / nur
// Mitglieder / versteckt), Empfohlen-Pin, Download-Zähler
// zurücksetzen, Store-Einstellungen (Kategorien, max. Größe,
// Hotlink-Schutz). Nur Panel-Admins. Die bisherigen APK-Downloads
// erscheinen hier automatisch (storeSyncApks) und bleiben zusätzlich
// unter Community → APK-Downloads moderierbar.
// v8.0: Entwickler-Zuordnung je Eintrag (Mitglied, für entwickler.php)
// und Update-Benachrichtigung an Follower + frühere Downloader, wenn
// eine neue Version hochgeladen wird (storeNotifyItemUpdate).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notifications.php'; // v8.0: notifyMember für Update-Hinweise
require_once __DIR__ . '/../includes/store.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
storeSyncApks();
$msg = '';
$err = '';
$editId = (int) ($_GET['bearbeiten'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'einstellungen') {
            $cats = trim((string) ($_POST['store_categories'] ?? ''));
            setSetting('store_categories', $cats !== '' ? $cats : 'Apps (APK), ZIP / Archive, Tools, Sonstiges');
            setSetting('store_max_mb', (string) max(1, min(2048, (int) ($_POST['store_max_mb'] ?? 200))));
            setSetting('store_hotlink_protection', isset($_POST['store_hotlink_protection']) && $_POST['store_hotlink_protection'] === '1' ? '1' : '0');
            $msg = 'Store-Einstellungen gespeichert.';
            auditLog('store_einstellungen', 'Store-Einstellungen gespeichert (Kategorien, max. Upload-Größe, Hotlink-Schutz).');
        } elseif ($action === 'anlegen' || $action === 'speichern') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $category = trim((string) ($_POST['category'] ?? ''));
            if ($name === '' || $category === '') {
                throw new RuntimeException('Bitte Name und Kategorie angeben.');
            }
            $data = [
                'name' => mb_substr($name, 0, 150),
                'category' => mb_substr($category, 0, 80),
                'short_description' => mb_substr(trim((string) ($_POST['short_description'] ?? '')), 0, 300),
                'description' => trim((string) ($_POST['description'] ?? '')),
                'visibility' => (string) ($_POST['visibility'] ?? 'hidden'),
                'featured' => isset($_POST['featured']) && $_POST['featured'] === '1',
                'icon_path' => '',
            ];
            // v8.0: Entwickler-Zuordnung (nur wenn Feld gesendet wurde,
            // damit Speichern ohne Feld nichts zurücksetzt).
            if (isset($_POST['developer_id'])) {
                $data['developer_id'] = (int) $_POST['developer_id'];
            }
            $itemId = $action === 'speichern' ? (int) ($_POST['id'] ?? 0) : 0;
            $existing = $itemId > 0 ? storeGetItem($itemId) : null;
            if ($action === 'speichern' && $existing === null) {
                throw new RuntimeException('Eintrag nicht gefunden.');
            }
            $data['icon_path'] = (string) ($existing['icon_path'] ?? '');
            // v7.9.2: Datei VOR dem Anlegen prüfen — sonst bleibt bei
            // abgelehntem Upload ein leerer (versteckter) Eintrag zurück
            // und der Store wirkt leer.
            if (!empty($_FILES['datei']['name'])) {
                $preCheck = storeValidateUpload($_FILES['datei']);
                if (!$preCheck['ok']) {
                    throw new RuntimeException('Datei abgelehnt, Eintrag wurde NICHT angelegt: ' . (string) $preCheck['error']);
                }
            }
            if (!empty($_FILES['icon']['name'])) {
                $icon = storeStoreImage($_FILES['icon']);
                if (!$icon['ok']) {
                    throw new RuntimeException((string) $icon['error']);
                }
                $data['icon_path'] = (string) $icon['path'];
            }
            if ($action === 'anlegen') {
                $itemId = storeCreateItem($data);
                $msg = 'Store-Eintrag „' . $data['name'] . '“ angelegt.';
                auditLog('store_angelegt', 'Store-Eintrag „' . $data['name'] . '“ (ID ' . $itemId . ', ' . storeVisibilityLabel($data['visibility']) . ') angelegt.');
            } else {
                storeUpdateItem($itemId, $data);
                $msg = 'Store-Eintrag „' . $data['name'] . '“ gespeichert.';
                auditLog('store_bearbeitet', 'Store-Eintrag „' . $data['name'] . '“ (ID ' . $itemId . ') bearbeitet.');
            }
            // Datei gleich mit hochladen (erste bzw. neue Version).
            if (!empty($_FILES['datei']['name'])) {
                $stored = storeStoreUpload($_FILES['datei']);
                if (!$stored['ok']) {
                    throw new RuntimeException('Eintrag gespeichert, aber Datei abgelehnt: ' . (string) $stored['error']);
                }
                $versionLabel = trim((string) ($_POST['version'] ?? '1.0.0'));
                storeAddFile($itemId, $versionLabel, trim((string) ($_POST['changelog'] ?? '')), $stored);
                $msg .= ' Datei „' . (string) $stored['original_name'] . '“ hochgeladen.'
                    . (!empty($stored['warning']) ? ' ' . (string) $stored['warning'] : '')
                    . ($data['visibility'] === 'hidden' ? ' Achtung: Sichtbarkeit ist „Versteckt“ — der Eintrag erscheint so nicht im Store.' : '');
                // v8.0: Neue Version bei bestehendem Eintrag →
                // Follower + frühere Downloader benachrichtigen.
                if ($action === 'speichern') {
                    $notified = storeNotifyItemUpdate($itemId, $versionLabel !== '' ? $versionLabel : '1.0.0');
                    if ($notified > 0) {
                        $msg .= ' ' . $notified . ' ' . ($notified === 1 ? 'Mitglied wurde' : 'Mitglieder wurden') . ' über die neue Version benachrichtigt.';
                    }
                }
            }
            // Screenshots (mehrere möglich).
            if (!empty($_FILES['screenshots']['name'][0])) {
                foreach ($_FILES['screenshots']['name'] as $i => $shotName) {
                    if ((string) $shotName === '') {
                        continue;
                    }
                    $shot = storeStoreImage([
                        'name' => $shotName,
                        'type' => $_FILES['screenshots']['type'][$i] ?? '',
                        'tmp_name' => $_FILES['screenshots']['tmp_name'][$i] ?? '',
                        'error' => $_FILES['screenshots']['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                        'size' => $_FILES['screenshots']['size'][$i] ?? 0,
                    ]);
                    if (!$shot['ok']) {
                        throw new RuntimeException('Screenshot abgelehnt: ' . (string) $shot['error']);
                    }
                    if ((string) $shot['path'] !== '') {
                        $pdo->prepare('INSERT INTO {store_screenshots} (item_id, path) VALUES (:item, :path)')
                            ->execute([':item' => $itemId, ':path' => (string) $shot['path']]);
                    }
                }
                $msg .= ' Screenshots gespeichert.';
            }
            $editId = $itemId;
        } elseif ($action === 'version_hochladen') {
            $itemId = (int) ($_POST['id'] ?? 0);
            $item = storeGetItem($itemId);
            if ($item === null) {
                throw new RuntimeException('Eintrag nicht gefunden.');
            }
            $stored = storeStoreUpload($_FILES['datei'] ?? []);
            if (!$stored['ok']) {
                throw new RuntimeException((string) $stored['error']);
            }
            $versionLabel = trim((string) ($_POST['version'] ?? '1.0.0'));
            storeAddFile($itemId, $versionLabel, trim((string) ($_POST['changelog'] ?? '')), $stored);
            $msg = 'Neue Version v' . ($versionLabel !== '' ? $versionLabel : '1.0.0') . ' für „' . (string) $item['name'] . '“ hochgeladen.';
            // v8.0: Follower + frühere Downloader benachrichtigen.
            $notified = storeNotifyItemUpdate($itemId, $versionLabel !== '' ? $versionLabel : '1.0.0');
            if ($notified > 0) {
                $msg .= ' ' . $notified . ' ' . ($notified === 1 ? 'Mitglied wurde' : 'Mitglieder wurden') . ' über die neue Version benachrichtigt.';
            }
            auditLog('store_version', 'Store: neue Version für „' . (string) $item['name'] . '“ (ID ' . $itemId . ') hochgeladen.');
            $editId = $itemId;
        } elseif ($action === 'datei_loeschen') {
            $fileId = (int) ($_POST['datei_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM {store_files} WHERE id = :id');
            $stmt->execute([':id' => $fileId]);
            $file = $stmt->fetch();
            if ($file === false) {
                throw new RuntimeException('Datei nicht gefunden.');
            }
            // Dateien aus uploads/apk/ gehören zur APK — nur die
            // Store-Version entfernen, APK-Download bleibt heil.
            if (!str_starts_with((string) $file['file_path'], 'uploads/apk/')) {
                storeDeleteFileFromDisk((string) $file['file_path']);
            }
            $pdo->prepare('DELETE FROM {store_files} WHERE id = :id')->execute([':id' => $fileId]);
            $msg = 'Datei-Version v' . (string) $file['version'] . ' gelöscht.';
            $editId = (int) $file['item_id'];
        } elseif ($action === 'screenshot_loeschen') {
            $shotId = (int) ($_POST['screenshot_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM {store_screenshots} WHERE id = :id');
            $stmt->execute([':id' => $shotId]);
            $shot = $stmt->fetch();
            if ($shot !== false) {
                storeDeleteFileFromDisk((string) $shot['path']);
                $pdo->prepare('DELETE FROM {store_screenshots} WHERE id = :id')->execute([':id' => $shotId]);
                $editId = (int) $shot['item_id'];
            }
            $msg = 'Screenshot gelöscht.';
        } elseif ($action === 'zaehler_reset') {
            $itemId = (int) ($_POST['id'] ?? 0);
            storeResetDownloads($itemId);
            $msg = 'Download-Zähler zurückgesetzt.';
            $editId = $itemId;
        } elseif ($action === 'loeschen') {
            $itemId = (int) ($_POST['id'] ?? 0);
            $item = storeGetItem($itemId);
            if ($item === null) {
                throw new RuntimeException('Store-Eintrag nicht gefunden — er ist bereits gelöscht.');
            }
            if (!storeDeleteItem($itemId)) {
                throw new RuntimeException('Store-Eintrag konnte nicht gelöscht werden. Bitte erneut versuchen.');
            }
            $msg = 'Store-Eintrag „' . (string) $item['name'] . '“ gelöscht (inkl. Dateien).'
                . (!empty($item['apk_id']) ? ' Die APK selbst bleibt unter Community → APK-Downloads bestehen, erscheint aber nicht mehr im Store.' : '');
            auditLog('store_geloescht', 'Store-Eintrag „' . (string) $item['name'] . '“ (ID ' . $itemId . ') gelöscht.');
            $editId = 0;
        }
    } catch (RuntimeException $ex) {
        $err = $ex->getMessage();
    }
}

$items = storeListAll();
$edit = $editId > 0 ? storeGetItem($editId) : null;
// v8.0: Mitglieder für die Entwickler-Zuordnung (nur wenn die
// developer_id-Spalte schon migriert ist).
$devMembers = [];
if (storeDeveloperColumnExists()) {
    try {
        $devMembers = $pdo->query("SELECT id, username, display_name FROM {members} WHERE status = 'active' ORDER BY display_name ASC, username ASC LIMIT 500")->fetchAll();
    } catch (Throwable $ex) {
        $devMembers = [];
    }
}
$editFiles = $edit !== null ? storeItemFiles((int) $edit['id']) : [];
$editShots = $edit !== null ? storeItemScreenshots((int) $edit['id']) : [];
$totalDownloads = array_sum(array_map(static fn(array $i): int => (int) $i['downloads'], $items));
admin_page_start('Store / Downloads', 'store', [
    'title' => 'Store / Downloads',
    'desc' => 'APKs, ZIP-Archive und andere Dateien teilen — wie ein App-Store mit Kategorien, Versionen und Download-Zähler. Öffentliche Seite: store.php.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>
<div class="card">
  <h2>Statistik</h2>
  <p><?php echo count($items); ?> Einträge · <?php echo $totalDownloads; ?> Downloads gesamt · <a href="../store.php" target="_blank" rel="noopener">Store ansehen ↗</a></p>
  <p class="muted small">Downloads zählen einen Zähler, es wird keine IP-Adresse gespeichert. Eingeloggte Mitglieder bekommen seit v8.0 einen eigenen Download-Verlauf („Meine Downloads“) und Update-Hinweise bei neuen Versionen; Gäste werden nicht protokolliert. Bestehende APK-Downloads erscheinen hier automatisch (Sichtbarkeit „Nur Mitglieder“ wie bisher) und bleiben zusätzlich unter APK-Downloads moderierbar. Mitglieder-Uploads landen erst nach Freigabe im Store.</p>
</div>

<div class="card">
  <h2><?php echo $edit !== null ? 'Eintrag bearbeiten: ' . e((string) $edit['name']) : 'Neuen Eintrag anlegen'; ?></h2>
  <form method="post" action="store.php" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="<?php echo $edit !== null ? 'speichern' : 'anlegen'; ?>">
    <?php if ($edit !== null): ?><input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>"><?php endif; ?>
    <label>Name
      <input type="text" name="name" required maxlength="150" value="<?php echo e((string) ($edit['name'] ?? '')); ?>" placeholder="z. B. Meine App">
    </label>
    <label>Kategorie
      <select name="category">
        <?php foreach (storeCategories() as $cat): ?>
        <option value="<?php echo e($cat); ?>"<?php echo ($edit['category'] ?? '') === $cat ? ' selected' : ''; ?>><?php echo e($cat); ?></option>
        <?php endforeach; ?>
        <?php if ($edit !== null && !in_array((string) $edit['category'], storeCategories(), true)): ?>
        <option value="<?php echo e((string) $edit['category']); ?>" selected><?php echo e((string) $edit['category']); ?> (bisherige)</option>
        <?php endif; ?>
      </select>
    </label>
    <label>Kurzbeschreibung (für die Übersicht, max. 300 Zeichen)
      <input type="text" name="short_description" maxlength="300" value="<?php echo e((string) ($edit['short_description'] ?? '')); ?>">
    </label>
    <label>Beschreibung (Detailseite)
      <textarea name="description" rows="6"><?php echo e((string) ($edit['description'] ?? '')); ?></textarea>
    </label>
    <label>Sichtbarkeit
      <select name="visibility">
        <option value="public"<?php echo ($edit === null || ($edit['visibility'] ?? '') === 'public') ? ' selected' : ''; ?>>Öffentlich (auch Gäste)</option>
        <option value="members"<?php echo ($edit['visibility'] ?? '') === 'members' ? ' selected' : ''; ?>>Nur Mitglieder</option>
        <option value="hidden"<?php echo ($edit !== null && ($edit['visibility'] ?? '') === 'hidden') ? ' selected' : ''; ?>>Versteckt (erscheint nicht im Store)</option>
      </select>
    </label>
    <label class="check"><input type="checkbox" name="featured" value="1"<?php echo !empty($edit['featured']) ? ' checked' : ''; ?>> ⭐ Empfohlen (steht im Store oben)</label>
    <?php if (storeDeveloperColumnExists()): ?>
    <label>Entwickler (Mitglied — erscheint als „von …“ mit Entwickler-Seite; leer = bei APKs automatisch der Uploader)
      <select name="developer_id">
        <option value="0">— kein Entwickler / automatisch —</option>
        <?php foreach ($devMembers as $devMember): ?>
        <option value="<?php echo (int) $devMember['id']; ?>"<?php echo (int) ($edit['developer_id'] ?? 0) === (int) $devMember['id'] ? ' selected' : ''; ?>><?php echo e((string) ($devMember['display_name'] !== '' ? $devMember['display_name'] : $devMember['username'])); ?> (@<?php echo e((string) $devMember['username']); ?>)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <label>Icon (JPG/PNG/WebP, max. 4 MB)<?php if (!empty($edit['icon_path'])): ?> <span class="muted small">— aktuelles Icon bleibt, wenn leer</span><?php endif; ?>
      <input type="file" name="icon" accept=".jpg,.jpeg,.png,.webp,image/*">
    </label>
    <label>Screenshots (mehrere möglich, JPG/PNG/WebP, je max. 4 MB)
      <input type="file" name="screenshots[]" accept=".jpg,.jpeg,.png,.webp,image/*" multiple>
    </label>
    <?php if ($editShots !== []): ?>
    <div>
      <?php foreach ($editShots as $shot): ?>
      <span style="display:inline-block;margin:4px;text-align:center">
        <img src="../<?php echo e((string) $shot['path']); ?>" alt="Screenshot" style="max-width:140px;max-height:100px;border-radius:8px;display:block">
        <button class="btn btn-small btn-danger" type="submit" form="shot-del-<?php echo (int) $shot['id']; ?>">Löschen</button>
      </span>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <h3><?php echo $edit !== null ? 'Neue Datei-Version hochladen (optional)' : 'Datei hochladen'; ?></h3>
    <?php $effMb = (int) floor(min(storeMaxUploadMb() * 1024 * 1024, serverUploadLimitBytes()) / 1024 / 1024); ?>
    <p class="muted small">Erlaubt: <?php echo e(implode(', ', array_map(static fn(string $x): string => '.' . $x, storeAllowedExtensions()))); ?> · Store-Limit <?php echo storeMaxUploadMb(); ?> MB · Server-Limit upload_max_filesize <?php echo e((string) ini_get('upload_max_filesize')); ?> / post_max_size <?php echo e((string) ini_get('post_max_size')); ?> → <strong>effektiv max. <?php echo $effMb; ?> MB pro Datei</strong>.<?php if ($effMb < storeMaxUploadMb()): ?> <strong>Achtung:</strong> Größere Dateien lehnt der Server ab — im Hosting upload_max_filesize und post_max_size erhöhen (nginx: auch client_max_body_size).<?php endif; ?></p>
    <label>Datei
      <input type="file" name="datei">
    </label>
    <label>Version
      <input type="text" name="version" maxlength="30" value="1.0.0" placeholder="z. B. 1.2.0">
    </label>
    <label>Änderungen in dieser Version (Changelog)
      <textarea name="changelog" rows="3"></textarea>
    </label>
    <button class="btn" type="submit"><?php echo $edit !== null ? 'Speichern' : 'Eintrag anlegen'; ?></button>
    <?php if ($edit !== null): ?><a class="btn btn-ghost" href="store.php">Neuen Eintrag anlegen</a><?php endif; ?>
  </form>
  <?php foreach ($editShots as $shot): ?>
  <form id="shot-del-<?php echo (int) $shot['id']; ?>" method="post" action="store.php" class="inline-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="screenshot_loeschen">
    <input type="hidden" name="screenshot_id" value="<?php echo (int) $shot['id']; ?>">
  </form>
  <?php endforeach; ?>
</div>

<?php if ($edit !== null && $editFiles !== []): ?>
<div class="card">
  <h2>Versionen von „<?php echo e((string) $edit['name']); ?>“</h2>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Version</th><th>Datei</th><th>Größe</th><th>Downloads</th><th>Datum</th><th>Aktionen</th></tr></thead>
    <tbody>
    <?php foreach ($editFiles as $f): ?>
      <tr>
        <td>v<?php echo e((string) $f['version']); ?></td>
        <td><?php echo e((string) $f['original_name']); ?><br><span class="muted small">SHA-256: <?php echo e(mb_substr((string) $f['sha256'], 0, 16)); ?>…</span></td>
        <td><?php echo storeFormatSize((int) $f['file_size']); ?></td>
        <td><?php echo (int) $f['downloads']; ?></td>
        <td><?php echo e(formatDate((string) $f['created_at'])); ?></td>
        <td>
          <form method="post" action="store.php" class="inline-form" onsubmit="return confirm('Diese Datei-Version wirklich löschen?');">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="datei_loeschen">
            <input type="hidden" name="datei_id" value="<?php echo (int) $f['id']; ?>">
            <button class="btn btn-small btn-danger" type="submit">Löschen</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <form method="post" action="store.php" class="inline-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="zaehler_reset">
    <input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>">
    <button class="btn btn-small btn-ghost" type="submit">Download-Zähler zurücksetzen</button>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2>Alle Einträge (<?php echo count($items); ?>)</h2>
  <?php if ($items === []): ?><p class="muted">Noch keine Einträge — oben den ersten anlegen.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Eintrag</th><th>Kategorie</th><th>Sichtbarkeit</th><th>Versionen</th><th>Downloads</th><th>Aktualisiert</th><th>Aktionen</th></tr></thead>
    <tbody>
    <?php foreach ($items as $item): ?>
      <tr>
        <td><strong><?php echo e((string) $item['name']); ?></strong><?php if (!empty($item['featured'])): ?> ⭐<?php endif; ?><?php if (!empty($item['rating_count'])): ?><br><span class="muted small">★ <?php echo e(number_format((float) $item['rating_avg'], 1, ',', '.')); ?> (<?php echo (int) $item['rating_count']; ?> <?php echo (int) $item['rating_count'] === 1 ? 'Bewertung' : 'Bewertungen'; ?>)</span><?php endif; ?><?php if (!empty($item['apk_id'])): ?><br><span class="muted small">aus APK-Downloads übernommen</span><?php endif; ?></td>
        <td><?php echo e((string) $item['category']); ?></td>
        <td><?php echo e(storeVisibilityLabel((string) $item['visibility'])); ?></td>
        <td><?php echo (int) $item['file_count']; ?></td>
        <td><?php echo (int) $item['downloads']; ?></td>
        <td><?php echo e(formatDate((string) $item['updated_at'])); ?></td>
        <td>
          <a class="btn btn-small" href="store.php?bearbeiten=<?php echo (int) $item['id']; ?>">Bearbeiten</a>
          <a class="btn btn-small btn-ghost" href="../store.php?eintrag=<?php echo e((string) $item['slug']); ?>" target="_blank" rel="noopener">Ansehen</a>
          <form method="post" action="store.php" class="inline-form" onsubmit="return confirm('Eintrag „<?php echo e(addslashes((string) $item['name'])); ?>“ wirklich löschen? Alle Dateien werden ebenfalls gelöscht.');">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="loeschen">
            <input type="hidden" name="id" value="<?php echo (int) $item['id']; ?>">
            <button class="btn btn-small btn-danger" type="submit">Löschen</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Store-Einstellungen</h2>
  <form method="post" action="store.php">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="einstellungen">
    <label>Kategorien (komma-getrennt)
      <input type="text" name="store_categories" value="<?php echo e(setting('store_categories', 'Apps (APK), ZIP / Archive, Tools, Sonstiges')); ?>">
    </label>
    <label>Maximale Upload-Größe in MB (Standard 200 — PHP-Limit des Servers muss mindestens so groß sein)
      <input type="number" name="store_max_mb" min="1" max="2048" value="<?php echo storeMaxUploadMb(); ?>">
    </label>
    <label class="check"><input type="checkbox" name="store_hotlink_protection" value="1"<?php echo settingBool('store_hotlink_protection', true) ? ' checked' : ''; ?>> Hotlink-Schutz: Downloads nur von der eigenen Seite aus (fremde Verlinkung landet auf der Detailseite)</label>
    <button class="btn" type="submit">Einstellungen speichern</button>
  </form>
</div>
<?php admin_page_end(); ?>
