<?php
// News-Beiträge verwalten (anlegen, bearbeiten, löschen).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/seo.php'; // v7.4.1: seoWriteStaticSitemap()
requireLogin();
$pdo = getPDO();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM {news_posts} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'News-Beitrag gelöscht.';
    } elseif ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $rawDate = str_replace('T', ' ', trim($_POST['published_at'] ?? ''));
        if ($rawDate !== '' && strlen($rawDate) === 16) {
            $rawDate .= ':00';
        }
        $data = [
            ':title' => trim($_POST['title'] ?? ''),
            ':excerpt' => trim($_POST['excerpt'] ?? ''),
            ':content' => trim($_POST['content'] ?? ''),
            ':published_at' => $rawDate !== '' ? $rawDate : date('Y-m-d H:i:s'),
            ':visible' => isset($_POST['visible']) ? 1 : 0,
        ];
        if ($data[':title'] !== '') {
            if ($id > 0) {
                $data[':id'] = $id;
                // v7.3: Plugin Versionsverlauf — alten Stand vor dem Speichern sichern.
                if (function_exists('revisionSave')) {
                    $old = $pdo->prepare('SELECT title, content FROM {news_posts} WHERE id = :id');
                    $old->execute([':id' => $id]);
                    $oldRow = $old->fetch();
                    if ($oldRow !== false) {
                        revisionSave('news', $id, (string) $oldRow['title'], (string) $oldRow['content']);
                    }
                }
                $pdo->prepare('UPDATE {news_posts} SET title=:title, excerpt=:excerpt, content=:content, published_at=:published_at, visible=:visible WHERE id=:id')->execute($data);
            } else {
                $pdo->prepare('INSERT INTO {news_posts} (title, excerpt, content, published_at, visible) VALUES (:title, :excerpt, :content, :published_at, :visible)')->execute($data);
            }
            $msg = 'News-Beitrag gespeichert.';
            // v7.4.1: Statische Sitemap neu erzeugen (nginx) — darf nie fehlschlagen.
            if (function_exists('seoWriteStaticSitemap')) { seoWriteStaticSitemap(); }
        }
    }
}
$editId = (int) ($_GET['edit'] ?? 0);
$edit = ['id' => 0, 'title' => '', 'excerpt' => '', 'content' => '', 'published_at' => date('Y-m-d H:i:s'), 'visible' => 1];
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM {news_posts} WHERE id = :id');
    $stmt->execute([':id' => $editId]);
    $found = $stmt->fetch();
    if ($found) {
        $edit = $found;
    }
}
$rows = $pdo->query('SELECT * FROM {news_posts} ORDER BY published_at DESC, id DESC')->fetchAll();
?>
<?php admin_page_start('News', 'news'); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<h2><?php echo $edit['id'] ? 'Beitrag bearbeiten' : 'Neuer Beitrag'; ?></h2>
<div class="card">
<form method="post" action="news.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>">
  <label>Titel *<input type="text" name="title" required value="<?php echo e((string) $edit['title']); ?>"></label>
  <label>Kurztext<textarea name="excerpt" rows="2"><?php echo e((string) $edit['excerpt']); ?></textarea></label>
  <label>Inhalt<textarea name="content" rows="5"><?php echo e((string) $edit['content']); ?></textarea></label>
  <label>Veröffentlicht am<input type="datetime-local" name="published_at" value="<?php echo e(date('Y-m-d\TH:i', strtotime((string) $edit['published_at']))); ?>"></label>
  <label class="check"><input type="checkbox" name="visible" value="1" <?php echo $edit['visible'] ? 'checked' : ''; ?>> Sichtbar</label>
  <button class="btn" type="submit">Speichern</button>
</form>
</div>
<h2>Alle Beiträge</h2>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Titel</th><th>Datum</th><th>Sichtbar</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo e($r['title']); ?></td><td><?php echo e(formatDate($r['published_at'])); ?></td><td><?php echo $r['visible'] ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td>
  <td><a class="btn btn-small" href="news.php?edit=<?php echo (int) $r['id']; ?>">Bearbeiten</a>
  <form method="post" action="news.php" class="inline-form" data-confirm="News-Beitrag wirklich löschen?">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
    <button type="submit" class="btn btn-small btn-danger">Löschen</button>
  </form></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php admin_page_end(); ?>
