<?php
// v6.7: Forum-Kategorien verwalten — anlegen/bearbeiten/löschen,
// Reihenfolge (sort_order), öffentlich lesbar (public_read) oder nur
// Mitglieder, sichtbar/unsichtbar. Eine Kategorie mit Themen kann
// nicht gelöscht werden (erst Themen löschen/verschieben).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/forum.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/seo.php'; // v7.4.1: seoWriteStaticSitemap()
requireLogin();
$pdo = getPDO();
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'speichern') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $icon = trim((string) ($_POST['icon'] ?? '💬'));
        if (mb_strlen($icon) > 10) { $icon = '💬'; }
        $description = trim($_POST['description'] ?? '');
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $publicRead = isset($_POST['public_read']) ? 1 : 0;
        $visible = isset($_POST['visible']) ? 1 : 0;
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $error = 'Der Name braucht 2–100 Zeichen.';
        } elseif (mb_strlen($description) > 500) {
            $error = 'Die Beschreibung darf max. 500 Zeichen haben.';
        } elseif ($id > 0) {
            $pdo->prepare('UPDATE {forum_categories} SET name = :n, description = :d, sort_order = :s, public_read = :p, visible = :v, icon = :ic WHERE id = :id')
                ->execute([':n' => $name, ':d' => $description, ':s' => $sortOrder, ':p' => $publicRead, ':v' => $visible, ':ic' => $icon, ':id' => $id]);
            $msg = 'Kategorie gespeichert.';
            // v7.4.1: Statische Sitemap neu erzeugen (nginx) — darf nie fehlschlagen.
            if (function_exists('seoWriteStaticSitemap')) { seoWriteStaticSitemap(); }
            auditLog('forum_kategorie_bearbeitet', 'Forum-Kategorie #' . $id . ' („' . $name . '") bearbeitet.');
        } else {
            $pdo->prepare('INSERT INTO {forum_categories} (name, description, sort_order, public_read, visible, icon) VALUES (:n, :d, :s, :p, :v, :ic)')
                ->execute([':n' => $name, ':d' => $description, ':s' => $sortOrder, ':p' => $publicRead, ':v' => $visible, ':ic' => $icon]);
            $msg = 'Kategorie angelegt.';
            // v7.4.1: Statische Sitemap neu erzeugen (nginx) — darf nie fehlschlagen.
            if (function_exists('seoWriteStaticSitemap')) { seoWriteStaticSitemap(); }
            auditLog('forum_kategorie_angelegt', 'Forum-Kategorie „' . $name . '" angelegt.');
        }
    } elseif ($action === 'loeschen') {
        $id = (int) ($_POST['id'] ?? 0);
        $count = 0;
        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM {forum_topics} WHERE category_id = :id');
            $stmt->execute([':id' => $id]);
            $count = (int) $stmt->fetchColumn();
        }
        if ($id <= 0) {
            $error = 'Keine Kategorie gewählt.';
        } elseif ($count > 0) {
            $error = 'Diese Kategorie enthält noch ' . $count . ' ' . ($count === 1 ? 'Thema' : 'Themen') . ' und kann nicht gelöscht werden. Bitte erst die Themen löschen oder in eine andere Kategorie verschieben.';
        } else {
            $pdo->prepare('DELETE FROM {forum_categories} WHERE id = :id')->execute([':id' => $id]);
            $msg = 'Kategorie gelöscht.';
            // v7.4.1: Statische Sitemap neu erzeugen (nginx) — darf nie fehlschlagen.
            if (function_exists('seoWriteStaticSitemap')) { seoWriteStaticSitemap(); }
            auditLog('forum_kategorie_geloescht', 'Forum-Kategorie #' . $id . ' gelöscht.');
        }
    }
}
$editId = (int) ($_GET['bearbeiten'] ?? 0);
$edit = $editId > 0 ? getForumCategory($editId) : null;
$rows = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM {forum_topics} t WHERE t.category_id = c.id) AS topics FROM {forum_categories} c ORDER BY c.sort_order ASC, c.id ASC')->fetchAll();
?>
<?php admin_page_start('Forum-Verwaltung', 'forum', [
    'subtitle' => 'Kategorien anlegen, sortieren und festlegen, ob Gäste sie lesen dürfen. Schreiben dürfen im Forum immer nur Mitglieder.',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
<div class="card">
<h2><?php echo $edit !== null ? 'Kategorie bearbeiten' : 'Neue Kategorie'; ?></h2>
<form method="post" action="forum.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="speichern">
  <input type="hidden" name="id" value="<?php echo $edit !== null ? (int) $edit['id'] : 0; ?>">
  <label>Name *
    <input type="text" name="name" required minlength="2" maxlength="100" value="<?php echo e((string) ($edit['name'] ?? '')); ?>">
  </label>
  <label>Beschreibung (max. 500 Zeichen)
    <textarea name="description" rows="2" maxlength="500"><?php echo e((string) ($edit['description'] ?? '')); ?></textarea>
  </label>
  <label>Icon (Emoji, z. B. 💬 🎮 💡)
    <input type="text" name="icon" maxlength="10" value="<?php echo e((string) ($edit['icon'] ?? '💬')); ?>">
  </label>
  <label>Reihenfolge
    <input type="number" name="sort_order" value="<?php echo (int) ($edit['sort_order'] ?? 0); ?>">
  </label>
  <label class="check"><input type="checkbox" name="public_read" value="1"<?php echo !empty($edit['public_read']) ? ' checked' : ''; ?>> Öffentlich lesbar (auch Gäste können die Themen lesen — schreiben dürfen nur Mitglieder)</label>
  <label class="check"><input type="checkbox" name="visible" value="1"<?php echo $edit === null || !empty($edit['visible']) ? ' checked' : ''; ?>> Sichtbar</label>
  <button class="btn" type="submit"><?php echo $edit !== null ? 'Speichern' : 'Kategorie anlegen'; ?></button>
  <?php if ($edit !== null): ?><a class="btn btn-ghost" href="forum.php">Abbrechen</a><?php endif; ?>
</form>
</div>
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Reihenfolge</th><th>Name</th><th>Themen</th><th>Öffentlich lesbar</th><th>Sichtbar</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo (int) $r['sort_order']; ?></td>
  <td><strong><?php echo e($r['name']); ?></strong><?php if (trim((string) $r['description']) !== ''): ?><br><span class="muted small"><?php echo e((string) $r['description']); ?></span><?php endif; ?></td>
  <td><?php echo (int) $r['topics']; ?></td>
  <td><?php echo !empty($r['public_read']) ? admin_badge('Ja', 'ok') : admin_badge('Nur Mitglieder', 'muted'); ?></td>
  <td><?php echo !empty($r['visible']) ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td>
  <td>
    <a class="btn btn-small" href="forum.php?bearbeiten=<?php echo (int) $r['id']; ?>">Bearbeiten</a>
    <a class="btn btn-small btn-ghost" href="../forum-kategorie.php?id=<?php echo (int) $r['id']; ?>" target="_blank" rel="noopener">Ansehen ↗</a>
    <form method="post" action="forum.php" class="inline-form" data-confirm="Kategorie wirklich löschen? Nur möglich, wenn sie keine Themen enthält.">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="loeschen">
      <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button type="submit" class="btn btn-small btn-danger">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php if ($rows === []): ?><p class="muted">Noch keine Kategorien — lege oben die erste an.</p><?php endif; ?>
<?php admin_page_end(); ?>
