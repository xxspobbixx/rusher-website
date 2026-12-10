<?php
// v7.4.2 Admin: Einsprüche gegen Sperren — Liste der Einsprüche aus dem
// öffentlichen Formular (einspruch.php). Status setzen (offen /
// in Prüfung / angenommen / abgelehnt) und löschen. KEIN automatisches
// Entsperren: Bei „angenommen" muss der Admin das Mitglied selbst unter
// Mitglieder entsperren (Link in der Zeile, falls der Benutzername existiert).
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
    if (in_array($action, ['offen', 'in_pruefung', 'angenommen', 'abgelehnt'], true)) {
        $pdo->prepare('UPDATE {ban_appeals} SET status = :st, decided_by = :by, decided_at = NOW() WHERE id = :id')
            ->execute([':st' => $action, ':by' => (int) ($_SESSION['admin_id'] ?? 0), ':id' => $id]);
        $msg = 'Status gesetzt: ' . $action . '.';
        auditLog('einspruch_status', 'Einspruch #' . $id . ' Status → ' . $action . '.');
    } elseif ($action === 'loeschen') {
        $pdo->prepare('DELETE FROM {ban_appeals} WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Einspruch gelöscht.';
        auditLog('einspruch_geloescht', 'Einspruch #' . $id . ' gelöscht.');
    }
}
$filter = (string) ($_GET['status'] ?? '');
if (!in_array($filter, ['offen', 'in_pruefung', 'angenommen', 'abgelehnt'], true)) {
    $filter = '';
}
$params = [];
$where = '1 = 1';
if ($filter !== '') {
    $where = 'status = :st';
    $params[':st'] = $filter;
}
$stmt = $pdo->prepare('SELECT * FROM {ban_appeals} WHERE ' . $where . ' ORDER BY created_at DESC, id DESC');
$stmt->execute($params);
$rows = $stmt->fetchAll();
$counts = [];
foreach ($pdo->query("SELECT status, COUNT(*) AS c FROM {ban_appeals} GROUP BY status")->fetchAll() as $r) {
    $counts[$r['status']] = (int) $r['c'];
}
// Benutzernamen, die als Mitglied existieren (Link zur Mitglieder-Suche).
$existing = [];
if ($rows !== []) {
    $names = array_values(array_unique(array_map(static fn(array $r): string => (string) $r['username'], $rows)));
    $placeholders = implode(',', array_fill(0, count($names), '?'));
    $stmt = $pdo->prepare('SELECT username FROM {members} WHERE username IN (' . $placeholders . ')');
    $stmt->execute($names);
    foreach ($stmt->fetchAll() as $m) {
        $existing[(string) $m['username']] = true;
    }
}
admin_page_start('Einsprüche', 'einsprueche', [
    'subtitle' => 'Einsprüche gegen Sperren aus dem öffentlichen Formular — Status setzen oder löschen. Ein angenommener Einspruch entsperrt NICHT automatisch: Mitglied bitte unter Mitglieder selbst entsperren.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<form method="get" action="einsprueche.php" class="filter-bar">
  <select name="status" aria-label="Nach Status filtern">
    <option value="">Alle Status (<?php echo array_sum($counts); ?>)</option>
    <?php foreach (['offen' => 'Offen', 'in_pruefung' => 'In Prüfung', 'angenommen' => 'Angenommen', 'abgelehnt' => 'Abgelehnt'] as $s => $label): ?>
      <option value="<?php echo $s; ?>"<?php echo $filter === $s ? ' selected' : ''; ?>><?php echo $label; ?> (<?php echo $counts[$s] ?? 0; ?>)</option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-small" type="submit">Filtern</button>
</form>
<div class="card">
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>Datum</th><th>Benutzername</th><th>Begründung</th><th>Status</th><th>Aktionen</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><?php echo e(formatDate($r['created_at'])); ?></td>
          <td><strong><?php echo e($r['username']); ?></strong><br><span class="muted small"><a href="mailto:<?php echo e($r['email']); ?>"><?php echo e($r['email']); ?></a></span>
          <?php if (isset($existing[(string) $r['username']])): ?><br><a class="muted small" href="mitglieder.php?q=<?php echo urlencode((string) $r['username']); ?>">Mitglied ansehen →</a><?php endif; ?></td>
          <td><span><?php echo nl2br(e($r['reason'])); ?></span></td>
          <td><?php echo $r['status'] === 'offen' ? admin_badge('Offen', 'warn') : ($r['status'] === 'in_pruefung' ? admin_badge('In Prüfung', 'info') : ($r['status'] === 'angenommen' ? admin_badge('Angenommen', 'ok') : admin_badge('Abgelehnt', 'muted'))); ?></td>
          <td>
            <div class="table-actions">
              <form method="post" action="einsprueche.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <select name="action" aria-label="Status wählen" onchange="this.form.submit()">
                  <option value="">Status …</option>
                  <option value="offen">Offen</option>
                  <option value="in_pruefung">In Prüfung</option>
                  <option value="angenommen">Angenommen</option>
                  <option value="abgelehnt">Abgelehnt</option>
                </select>
                <button class="btn btn-small btn-secondary" type="submit">Setzen</button>
              </form>
              <form method="post" action="einsprueche.php" class="inline-form" data-confirm="Einspruch wirklich löschen?">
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
    <?php if ($rows === []): ?><p class="muted">Keine Einsprüche gefunden.</p><?php endif; ?>
  </div>
</div>
<?php admin_page_end(); ?>
