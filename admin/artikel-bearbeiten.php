<?php
// Artikel anlegen / bearbeiten.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/seo.php'; // v7.4.1: seoWriteStaticSitemap()
requireLogin();
$pdo = getPDO();
$id = (int) ($_GET['id'] ?? 0);
$row = ['title' => '', 'slug' => '', 'category' => '', 'excerpt' => '', 'content' => '', 'visible' => 1, 'published_at' => date('Y-m-d H:i:s')];
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM {articles} WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $found = $stmt->fetch();
    if ($found) {
        $row = $found;
    } else {
        $id = 0;
    }
}
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $slugInput = trim($_POST['slug'] ?? '');
    $publishedRaw = trim($_POST['published_at'] ?? '');
    $publishedAt = $publishedRaw !== '' ? str_replace('T', ' ', $publishedRaw) : date('Y-m-d H:i:s');
    if (strlen($publishedAt) === 16) {
        $publishedAt .= ':00';
    }
    $data = [
        ':title' => $title,
        ':category' => trim($_POST['category'] ?? ''),
        ':excerpt' => trim($_POST['excerpt'] ?? ''),
        ':content' => trim($_POST['content'] ?? ''),
        ':visible' => isset($_POST['visible']) ? 1 : 0,
        ':published_at' => $publishedAt,
    ];
    if ($title === '') {
        $msg = 'Titel ist Pflicht.';
    } else {
        // Slug: leer = automatisch aus dem Titel, bei Duplikat Zähler anhängen.
        $base = $slugInput !== '' ? slugify($slugInput) : slugify($title);
        $slug = $base;
        $n = 2;
        while (true) {
            $check = $pdo->prepare('SELECT id FROM {articles} WHERE slug = :slug AND id <> :id');
            $check->execute([':slug' => $slug, ':id' => $id]);
            if ($check->fetch() === false) {
                break;
            }
            $slug = $base . '-' . $n;
            $n++;
        }
        $data[':slug'] = $slug;
        if ($id > 0) {
            $data[':id'] = $id;
            // v7.3: Plugin Versionsverlauf — alten Stand vor dem Speichern sichern.
            if (function_exists('revisionSave')) {
                $old = $pdo->prepare('SELECT title, content FROM {articles} WHERE id = :id');
                $old->execute([':id' => $id]);
                $oldRow = $old->fetch();
                if ($oldRow !== false) {
                    revisionSave('artikel', $id, (string) $oldRow['title'], (string) $oldRow['content']);
                }
            }
            $pdo->prepare('UPDATE {articles} SET title=:title, slug=:slug, category=:category, excerpt=:excerpt, content=:content, visible=:visible, published_at=:published_at WHERE id=:id')->execute($data);
            $msg = 'Artikel gespeichert.';
            // v7.4.1: Statische Sitemap neu erzeugen (nginx) — darf nie fehlschlagen.
            if (function_exists('seoWriteStaticSitemap')) { seoWriteStaticSitemap(); }
        } else {
            $pdo->prepare('INSERT INTO {articles} (title, slug, category, excerpt, content, visible, published_at) VALUES (:title, :slug, :category, :excerpt, :content, :visible, :published_at)')->execute($data);
            $id = (int) $pdo->lastInsertId();
            $msg = 'Artikel angelegt.';
            // v7.4.1: Statische Sitemap neu erzeugen (nginx) — darf nie fehlschlagen.
            if (function_exists('seoWriteStaticSitemap')) { seoWriteStaticSitemap(); }
        }
    }
    $row = array_merge($row, ['title' => $data[':title'], 'slug' => $data[':slug'] ?? (string) $row['slug'], 'category' => $data[':category'], 'excerpt' => $data[':excerpt'], 'content' => $data[':content'], 'visible' => $data[':visible'], 'published_at' => $data[':published_at']]);
}
$publishedValue = $row['published_at'] !== '' && $row['published_at'] !== null ? date('Y-m-d\TH:i', strtotime((string) $row['published_at'])) : date('Y-m-d\TH:i');
?>
<?php admin_page_start(($id > 0 ? 'Artikel bearbeiten' : 'Neuer Artikel'), 'artikel', [
    'actions' => '<a class="btn btn-ghost" href="artikel.php">← Zurück zu Artikel</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="artikel-bearbeiten.php<?php echo $id > 0 ? '?id=' . $id : ''; ?>">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="id" value="<?php echo $id; ?>">
  <label>Titel *<input type="text" name="title" required maxlength="200" value="<?php echo e((string) $row['title']); ?>"></label>
  <label>Slug (leer = automatisch aus dem Titel)<input type="text" name="slug" maxlength="200" value="<?php echo e((string) $row['slug']); ?>"></label>
  <label>Kategorie<input type="text" name="category" maxlength="100" value="<?php echo e((string) $row['category']); ?>"></label>
  <label>Auszug<textarea name="excerpt" rows="3" maxlength="500"><?php echo e((string) $row['excerpt']); ?></textarea></label>
  <label>Inhalt *<textarea name="content" rows="12"><?php echo e((string) $row['content']); ?></textarea></label>
  <label>Veröffentlicht am<input type="datetime-local" name="published_at" value="<?php echo e($publishedValue); ?>"></label>
  <label class="check"><input type="checkbox" name="visible" value="1" <?php echo $row['visible'] ? 'checked' : ''; ?>> Sichtbar</label>
  <button class="btn" type="submit">Speichern</button>
  <a href="artikel.php">Zurück zur Liste</a>
</form>
</div>
<?php admin_page_end(); ?>
