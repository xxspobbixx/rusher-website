<?php
// v4 Admin: Meldungen prüfen (reports) — annehmen (erledigt) / ablehnen / löschen.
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
    if ($action === 'erledigt') {
        $pdo->prepare("UPDATE {reports} SET status = 'reviewed' WHERE id = :id")->execute([':id' => $id]);
        $msg = 'Meldung als geprüft markiert.';
    } elseif ($action === 'ablehnen') {
        $pdo->prepare("UPDATE {reports} SET status = 'dismissed' WHERE id = :id")->execute([':id' => $id]);
        $msg = 'Meldung abgelehnt.';
    } elseif ($action === 'loeschen') {
        $pdo->prepare('DELETE FROM {reports} WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Meldung gelöscht.';
    }
}
$rows = $pdo->query("SELECT r.*, m.username AS reporter_name, m.display_name AS reporter_display FROM {reports} r LEFT JOIN {members} m ON m.id = r.reporter_id ORDER BY r.created_at DESC, r.id DESC")->fetchAll();
$open = 0;
foreach ($rows as $r) {
    if (($r['status'] ?? '') === 'open') {
        $open++;
    }
}
?>
<?php admin_page_start(('Meldungen (' . $open . ' offen)'), 'meldungen', [
    'subtitle' => 'Mitglieder melden Gästebuch-Einträge, Profile, Wall-Beiträge, Feedback und AMA-Fragen. Der Melder bleibt anonym — nur der Admin sieht, wer gemeldet hat.',
]); ?>
<p class="muted">Mitglieder melden Gästebuch-Einträge und Profile. Der Melder bleibt anonym — nur der Admin sieht, wer gemeldet hat.</p>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($rows === []): ?><p class="muted">Keine Meldungen.</p>
<?php else: ?>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Datum</th><th>Melder</th><th>Ziel</th><th>Grund</th><th>Status</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo e(formatDate($r['created_at'])); ?></td>
  <td><?php echo e((string) ($r['reporter_display'] ?? '—')); ?> <span class="muted small">@<?php echo e((string) ($r['reporter_name'] ?? '')); ?></span></td>
  <td><?php echo e(match ((string) $r['target_type']) { 'profil' => 'Profil', 'gaestebuch' => 'Gästebuch', 'wall' => 'Wall-Beitrag', 'feedback' => 'Feedback', 'frage' => 'AMA-Frage', 'clip' => 'Clip', default => (string) $r['target_type'] }); ?> #<?php echo (int) $r['target_id']; ?>
    <?php if ($r['target_type'] === 'profil'): ?><br><a href="../mitglieder.php" target="_blank" rel="noopener">Mitgliederliste ansehen</a><?php endif; ?>
    <?php if ($r['target_type'] === 'gaestebuch'): ?><br><a href="gaestebuch.php">Gästebuch moderieren →</a><?php endif; ?>
    <?php if ($r['target_type'] === 'wall'): ?><br><a href="wall.php">Wall moderieren →</a><?php endif; ?>
    <?php if ($r['target_type'] === 'feedback'): ?><br><a href="feedback.php">Feedback ansehen →</a><?php endif; ?>
    <?php if ($r['target_type'] === 'frage'): ?><br><span class="muted small">AMA-Frage (Profil des Mitglieds prüfen)</span><?php endif; ?>
  </td>
  <td><?php echo e($r['reason']); ?></td>
  <td><?php echo $r['status'] === 'open' ? admin_badge('Offen', 'warn') : ($r['status'] === 'reviewed' ? admin_badge('Geprüft', 'ok') : admin_badge('Abgelehnt', 'muted')); ?></td>
  <td>
    <?php if ($r['status'] === 'open'): ?>
    <form method="post" action="meldungen.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="erledigt"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small" type="submit">Geprüft</button>
    </form>
    <form method="post" action="meldungen.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="ablehnen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-secondary" type="submit">Ablehnen</button>
    </form>
    <?php endif; ?>
    <form method="post" action="meldungen.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php endif; ?>
<?php admin_page_end(); ?>
