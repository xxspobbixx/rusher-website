<?php
// v7.0: Badges/Erfolge — 24 Badges mit Punkte-Belohnung, Status
// Abgeschlossen/Offen, Fortschritt. Automatische Vergabe (Login, Punkte,
// Beiträge …) läuft bei Login, Spiel- und Rad-Aktionen. Nur Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
requireMemberLogin('Bitte einloggen, um die Badges zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Badges';
$active = 'members';
$newBadges = v70CheckBadges((int) $me['id']);
$all = v70AllBadges();
$mine = v70MyBadges((int) $me['id']);
$mineById = [];
foreach ($mine as $b) {
    $mineById[(int) $b['id']] = $b;
}
$metrics = v70BadgeMetrics((int) $me['id']);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Gamification · Nur für Mitglieder</p>
    <h1>Badges &amp; Erfolge</h1>
    <p class="muted"><?php echo count($mine); ?> von <?php echo count($all); ?> Badges freigeschaltet. Badges werden automatisch vergeben — für Logins, Punkte, Beiträge, Spiele, Haustiere und mehr. Jede Badge gibt Punkte.</p>
    <?php if ($newBadges !== []): ?><p class="alert">Neu freigeschaltet: <?php echo e(implode(', ', array_column($newBadges, 'name'))); ?> — Glückwunsch!</p><?php endif; ?>
    <div class="cards">
      <?php foreach ($all as $badge): ?>
        <?php $got = isset($mineById[(int) $badge['id']]); $prog = $got ? 100 : (int) floor(min(100, (($metrics[(string) $badge['rule_key']] ?? 0) / max(1, (int) $badge['rule_value'])) * 100)); ?>
        <article class="card<?php echo $got ? ' badge-earned' : ' badge-locked'; ?>">
          <div class="card-icon" style="font-size:2rem"><?php echo e((string) $badge['icon']); ?></div>
          <h3><?php echo e((string) $badge['name']); ?></h3>
          <p class="muted small"><?php echo e((string) $badge['description']); ?></p>
          <p class="muted small">Belohnung: <strong>+<?php echo (int) $badge['points']; ?> Punkte</strong> · Fortschritt: <?php echo (int) ($metrics[(string) $badge['rule_key']] ?? 0); ?> / <?php echo (int) $badge['rule_value']; ?> (<?php echo $prog; ?> %)</p>
          <p><?php echo $got ? '<span class="badge-repost">ABGESCHLOSSEN ✓</span> · ' . e(formatDate((string) $mineById[(int) $badge['id']]['awarded_at'])) : '<span class="muted small">OFFEN</span>'; ?></p>
          <div class="progress"><div class="progress-bar" style="width:<?php echo $prog; ?>%"></div></div>
        </article>
      <?php endforeach; ?>
    </div>
    <p><a href="shop.php">Punkte-Shop →</a> · <a href="games.php">Mini-Spiele →</a> · <a href="rad.php">Glücksrad →</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
