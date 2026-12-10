<?php
// Wochen-Statistik (Plugin, v7.3) — nur Mitglieder. Auswertung der
// letzten 7 Tage aus echten Daten.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/plugins/wochen-statistik/plugin.php'; // v7.3: Plugin-Funktionen auch bei inaktivem Plugin verfügbar (nur Funktions-Definitionen).
require_once __DIR__ . '/includes/theme.php';
requireMemberLogin('Bitte einloggen, um die Wochenstatistik zu sehen.');
$me = currentMember();
$stats = isPluginActive('wochen-statistik') ? weeklyStats() : ['top_points' => [], 'top_wall' => [], 'top_forum' => [], 'new_members' => [], 'active_topics' => []];
$pageTitle = 'Wochenstatistik';
$active = 'members';
$pdo = getPDO();
include __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <p class="kicker">📊 WOCHE · MITGLIEDER</p>
  <h1>Wochenstatistik</h1>
  <p class="lead">Die letzten 7 Tage im Überblick — Punkte, Wall, Forum und neue Mitglieder.</p>
</div>
<?php if (!isPluginActive('wochen-statistik')): ?>
  <div class="card"><p>Die Wochenstatistik ist deaktiviert.</p></div>
<?php else: ?>
  <div class="card">
    <h2>🏆 Top 5 Punkte der Woche</h2>
    <?php if ($stats['top_points'] === []): ?><p class="muted">Noch keine Punkte diese Woche.</p>
    <?php else: ?><ol><?php foreach ($stats['top_points'] as $r): ?><li><?php echo e((string) $r['display_name']); ?> — <?php echo (int) $r['pts']; ?> Punkte</li><?php endforeach; ?></ol><?php endif; ?>
  </div>
  <div class="card">
    <h2>📝 Top 5 Wall-Beiträge der Woche</h2>
    <?php if ($stats['top_wall'] === []): ?><p class="muted">Noch keine Wall-Beiträge diese Woche.</p>
    <?php else: ?><ol><?php foreach ($stats['top_wall'] as $r): ?><li><?php echo e((string) $r['display_name']); ?> — <?php echo (int) $r['c']; ?> Beiträge</li><?php endforeach; ?></ol><?php endif; ?>
  </div>
  <div class="card">
    <h2>💬 Top 5 Forum-Antworten der Woche</h2>
    <?php if ($stats['top_forum'] === []): ?><p class="muted">Noch keine Forum-Antworten diese Woche.</p>
    <?php else: ?><ol><?php foreach ($stats['top_forum'] as $r): ?><li><?php echo e((string) $r['display_name']); ?> — <?php echo (int) $r['c']; ?> Antworten</li><?php endforeach; ?></ol><?php endif; ?>
  </div>
  <div class="card">
    <h2>🆕 Neue Mitglieder der Woche (<?php echo count($stats['new_members']); ?>)</h2>
    <?php if ($stats['new_members'] === []): ?><p class="muted">Keine neuen Mitglieder diese Woche.</p>
    <?php else: ?><ul class="news-list"><?php foreach ($stats['new_members'] as $r): ?><li><?php echo e((string) $r['display_name']); ?> — seit <?php echo e(formatDate((string) $r['created_at'])); ?></li><?php endforeach; ?></ul><?php endif; ?>
  </div>
  <div class="card">
    <h2>🔥 Aktivste Themen der Woche</h2>
    <?php if ($stats['active_topics'] === []): ?><p class="muted">Keine aktiven Themen diese Woche.</p>
    <?php else: ?><ol><?php foreach ($stats['active_topics'] as $r): ?><li><a href="forum-thema.php?id=<?php echo (int) $r['id']; ?>"><?php echo e((string) $r['title']); ?></a> — <?php echo (int) $r['c']; ?> Antworten</li><?php endforeach; ?></ol><?php endif; ?>
  </div>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
