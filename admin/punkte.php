<?php
// v6.5: Punkte & Level — Level-Schwellen konfigurieren (Standard: L2 ab 100,
// L3 ab 250, L4 ab 500, L5 ab 1000) und Top-Mitglieder mit Level ansehen.
// Punktevergabe: Registrierung +10, Wall-Beitrag +5, Kommentar +2,
// Like erhalten +1, Gästebuch +5, Feedback +2, Quiz +2 je richtiger Antwort,
// Shoutbox +1. Keine Negativpunkte.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/member_auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $t2 = max(1, (int) ($_POST['level_2'] ?? 100));
    $t3 = max($t2 + 1, (int) ($_POST['level_3'] ?? 250));
    $t4 = max($t3 + 1, (int) ($_POST['level_4'] ?? 500));
    $t5 = max($t4 + 1, (int) ($_POST['level_5'] ?? 1000));
    $stmt = $pdo->prepare('INSERT INTO {settings} (`key`, `value`) VALUES (:k, :v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
    foreach (['level_threshold_2' => $t2, 'level_threshold_3' => $t3, 'level_threshold_4' => $t4, 'level_threshold_5' => $t5] as $k => $v) {
        $stmt->execute([':k' => $k, ':v' => (string) $v]);
    }
    $msg = 'Level-Schwellen gespeichert (L2 ab ' . $t2 . ', L3 ab ' . $t3 . ', L4 ab ' . $t4 . ', L5 ab ' . $t5 . ').';
    auditLog('punkte_schwellen_geaendert', $msg);
}
$thresholds = levelThresholds();
$top = getTopMembers(20);
admin_page_start('Punkte & Level', 'punkte', [
    'subtitle' => 'Level-Schwellen aus den Punkten — Level 1 gilt ab 0 Punkten. Die Punktevergabe selbst ist fest verdrahtet (s. unten).',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="punkte.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <label>Level 2 (<?php echo e(levelName(2)); ?>) ab Punkten
    <input type="number" name="level_2" min="1" value="<?php echo (int) $thresholds[2]; ?>" required>
  </label>
  <label>Level 3 (<?php echo e(levelName(3)); ?>) ab Punkten
    <input type="number" name="level_3" min="1" value="<?php echo (int) $thresholds[3]; ?>" required>
  </label>
  <label>Level 4 (<?php echo e(levelName(4)); ?>) ab Punkten
    <input type="number" name="level_4" min="1" value="<?php echo (int) $thresholds[4]; ?>" required>
  </label>
  <label>Level 5 (<?php echo e(levelName(5)); ?>) ab Punkten
    <input type="number" name="level_5" min="1" value="<?php echo (int) $thresholds[5]; ?>" required>
  </label>
  <p class="muted small">Level 1 (Neuling) gilt immer ab 0 Punkten. Die Schwellen müssen aufsteigend sein — kleinere Eingaben werden automatisch nach oben korrigiert.</p>
  <button class="btn" type="submit">Schwellen speichern</button>
</form>
</div>
<h2>Punktevergabe (fest)</h2>
<ul class="muted">
  <li>Registrierung +10, Wall-Beitrag +5, Kommentar +2, Like erhalten +1, Gästebuch-Eintrag +5, Feedback +2, Quiz +2 je richtiger Antwort, Shoutbox +1.</li>
  <li>Keine Negativpunkte. Punkte gibt es nur einmal pro Aktion (Einmal-Schutz über points_log) — ein Like zurückzunehmen zieht keine Punkte ab.</li>
</ul>
<h2>Top-Mitglieder (<?php echo count($top); ?>)</h2>
<?php if ($top === []): ?>
  <p class="muted">Noch keine Punkte vergeben.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Rang</th><th>Mitglied</th><th>Punkte</th><th>Level</th></tr></thead>
<tbody>
<?php $rank = 0; foreach ($top as $m): $rank++; ?>
<tr>
  <td>#<?php echo $rank; ?></td>
  <td><?php echo e($m['display_name']); ?> <span class="muted small">@<?php echo e($m['username']); ?></span></td>
  <td><?php echo (int) $m['points']; ?></td>
  <td>Level <?php echo memberLevel((int) $m['points']); ?> (<?php echo e(levelName(memberLevel((int) $m['points']))); ?>)</td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php admin_page_end(); ?>
