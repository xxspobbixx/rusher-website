<?php
// v7.4.2 Admin: Kontaktanfragen — Liste der Nachrichten aus dem
// öffentlichen Kontaktformular (kontakt.php). Status setzen
// (neu / gelesen / beantwortet) und löschen. Kein Mail-Versand.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if (in_array($action, ['neu', 'gelesen', 'beantwortet'], true)) {
        $pdo->prepare('UPDATE {contact_messages} SET status = :st WHERE id = :id')->execute([':st' => $action, ':id' => $id]);
        $msg = 'Status gesetzt: ' . $action . '.';
        auditLog('kontakt_status', 'Kontaktanfrage #' . $id . ' Status → ' . $action . '.');
    } elseif ($action === 'loeschen') {
        $pdo->prepare('DELETE FROM {contact_messages} WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Kontaktanfrage gelöscht.';
        auditLog('kontakt_geloescht', 'Kontaktanfrage #' . $id . ' gelöscht.');
    }
}
$filter = (string) ($_GET['status'] ?? '');
if (!in_array($filter, ['neu', 'gelesen', 'beantwortet'], true)) {
    $filter = '';
}
$params = [];
$where = '1 = 1';
if ($filter !== '') {
    $where = 'status = :st';
    $params[':st'] = $filter;
}
$stmt = $pdo->prepare('SELECT * FROM {contact_messages} WHERE ' . $where . ' ORDER BY created_at DESC, id DESC');
$stmt->execute($params);
$rows = $stmt->fetchAll();
$counts = [];
foreach ($pdo->query("SELECT status, COUNT(*) AS c FROM {contact_messages} GROUP BY status")->fetchAll() as $r) {
    $counts[$r['status']] = (int) $r['c'];
}
admin_page_start('Kontaktanfragen', 'kontakt', [
    'subtitle' => 'Nachrichten aus dem öffentlichen Kontaktformular — Status setzen oder löschen. Antworten per E-Mail (kein Mail-Versand aus der Seite).',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<form method="get" action="kontakt.php" class="filter-bar">
  <select name="status" aria-label="Nach Status filtern">
    <option value="">Alle Status (<?php echo array_sum($counts); ?>)</option>
    <?php foreach (['neu' => 'Neu', 'gelesen' => 'Gelesen', 'beantwortet' => 'Beantwortet'] as $s => $label): ?>
      <option value="<?php echo $s; ?>"<?php echo $filter === $s ? ' selected' : ''; ?>><?php echo $label; ?> (<?php echo $counts[$s] ?? 0; ?>)</option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-small" type="submit">Filtern</button>
</form>
<div class="card">
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>Datum</th><th>Von</th><th>Betreff / Nachricht</th><th>Status</th><th>Aktionen</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><?php echo e(formatDate($r['created_at'])); ?></td>
          <td><strong><?php echo e($r['name']); ?></strong><br><span class="muted small"><a href="mailto:<?php echo e($r['email']); ?>"><?php echo e($r['email']); ?></a></span><br><span class="muted small">IP: <?php echo e($r['ip']); ?></span></td>
          <td><?php if (trim((string) $r['subject']) !== ''): ?><strong><?php echo e($r['subject']); ?></strong><br><?php endif; ?><span><?php echo nl2br(e($r['message'])); ?></span></td>
          <td><?php echo $r['status'] === 'neu' ? admin_badge('Neu', 'warn') : ($r['status'] === 'gelesen' ? admin_badge('Gelesen', 'info') : admin_badge('Beantwortet', 'ok')); ?></td>
          <td>
            <div class="table-actions">
              <form method="post" action="kontakt.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <select name="action" aria-label="Status wählen" onchange="this.form.submit()">
                  <option value="">Status …</option>
                  <option value="neu">Neu</option>
                  <option value="gelesen">Gelesen</option>
                  <option value="beantwortet">Beantwortet</option>
                </select>
                <button class="btn btn-small btn-secondary" type="submit">Setzen</button>
              </form>
              <form method="post" action="kontakt.php" class="inline-form" data-confirm="Kontaktanfrage wirklich löschen?">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button class="btn btn-small btn-danger" type="submit">Löschen</button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php if ($rows === []): ?><p class="muted">Keine Kontaktanfragen gefunden.</p><?php endif; ?>
  </div>
</div>
<?php admin_page_end(); ?>
