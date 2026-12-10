<?php
// v7.0: Admin — Changelog pflegen („Was ist neu?" in neu.php).
// Einträge sind öffentlich oder nur für Mitglieder sichtbar.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/gamification.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'anlegen') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $text = trim((string) ($_POST['text'] ?? ''));
        $version = trim((string) ($_POST['version'] ?? ''));
        $public = isset($_POST['public']) ? 1 : 0;
        if ($title === '' || mb_strlen($title) > 150) {
            $error = 'Bitte einen Titel angeben (max. 150 Zeichen).';
        } elseif ($text === '') {
            $error = 'Bitte einen Text angeben.';
        } else {
            $pdo->prepare('INSERT INTO {changelog} (title, `text`, version, `public`) VALUES (:t, :x, :v, :p)')->execute([':t' => $title, ':x' => $text, ':v' => $version, ':p' => $public]);
            $msg = 'Changelog-Eintrag angelegt.';
            auditLog('changelog_angelegt', 'Changelog-Eintrag "' . $title . '" angelegt.');
        }
    } elseif ($action === 'loeschen') {
        $pdo->prepare('DELETE FROM {changelog} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'Changelog-Eintrag gelöscht.';
        auditLog('changelog_geloescht', 'Changelog-Eintrag #' . (int) ($_POST['id'] ?? 0) . ' gelöscht.');
    }
}
$entries = v70AllChangelog(false);
?>
<?php admin_page_start('Changelog', 'changelog'); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="changelog.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="anlegen">
  <label>Titel
    <input type="text" name="title" maxlength="150" required placeholder="z. B. v7.0 ist da!">
  </label>
  <label>Text
    <textarea name="text" rows="4" required placeholder="Was ist neu? Was hat sich geändert?"></textarea>
  </label>
  <label>Version (optional, z. B. 7.0)
    <input type="text" name="version" maxlength="20" placeholder="7.0">
  </label>
  <label class="check"><input type="checkbox" name="public" value="1" checked> Auch für Gäste sichtbar (sonst nur für Mitglieder)</label>
  <button class="btn" type="submit">Eintrag anlegen</button>
</form>
</div>

<h2>Alle Einträge (<?php echo count($entries); ?>)</h2>
<?php if ($entries === []): ?>
  <p class="muted">Noch keine Einträge.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Datum</th><th>Titel / Text</th><th>Version</th><th>Sichtbar für</th><th>Aktion</th></tr></thead>
<tbody>
<?php foreach ($entries as $en): ?>
<tr>
  <td><?php echo e(formatDate($en['created_at'])); ?></td>
  <td><strong><?php echo e($en['title']); ?></strong><br><span class="muted small"><?php echo nl2br(e($en['text'])); ?></span></td>
  <td><?php echo e((string) $en['version']) !== '' ? 'v' . e((string) $en['version']) : '—'; ?></td>
  <td><?php echo (int) $en['public'] === 1 ? admin_badge('Alle', 'ok') : admin_badge('Nur Mitglieder', 'muted'); ?></td>
  <td>
    <form method="post" action="changelog.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $en['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<p class="muted">Die Einträge erscheinen auf <a href="../neu.php">neu.php</a> („Was ist neu?").</p>
<?php admin_page_end(); ?>
