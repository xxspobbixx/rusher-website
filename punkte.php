<?php
// v6.5: Top-Punkte mit Level-Anzeige — Rangliste, NUR für eingeloggte Mitglieder.
// Keine E-Mails, nur sichtbare Profile (versteckte Profile sind raus).
// Level aus den Punkten (Schwellen in admin/punkte.php konfigurierbar,
// Standard: L1 ab 0, L2 ab 100, L3 ab 250, L4 ab 500, L5 ab 1000).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
requireMemberLogin('Bitte einloggen, um die Top-Punkte zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Top-Punkte';
$active = 'members';
$top = getTopMembers(20);
$myLevel = memberLevel((int) ($me['points'] ?? 0));
$myProgress = levelProgress((int) ($me['points'] ?? 0));
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Top-Punkte</h1>
    <p class="muted">Punkte gibt es für: Registrierung +10, Wall-Beitrag +5, Kommentar +2, Like erhalten +1, Gästebuch-Eintrag +5, Feedback +2, Quiz +2 je richtiger Antwort, Shoutbox +1.</p>
    <p>Deine Punkte: <strong><?php echo (int) ($me['points'] ?? 0); ?></strong> <?php echo levelBadgeHtml((int) ($me['points'] ?? 0)); ?></p>
    <?php if ($myProgress['next_at'] !== null): ?>
      <p class="muted small">Noch <?php echo (int) $myProgress['points_to_next']; ?> Punkte bis Level <?php echo $myLevel + 1; ?> (<?php echo e(levelName($myLevel + 1)); ?>, ab <?php echo (int) $myProgress['next_at']; ?> Punkten) — <?php echo (int) $myProgress['percent']; ?> % geschafft.</p>
      <div class="level-bar"><div class="level-bar-fill" style="width:<?php echo (int) $myProgress['percent']; ?>%"></div></div>
    <?php else: ?>
      <p class="muted small">Du hast das höchste Level erreicht — <?php echo e(levelName(5)); ?>!</p>
    <?php endif; ?>
    <h2>Level-Stufen</h2>
    <ul class="muted">
      <?php foreach (levelThresholds() as $lvl => $min): ?>
        <li>Level <?php echo $lvl; ?> (<?php echo e(levelName($lvl)); ?>) — ab <?php echo (int) $min; ?> Punkten</li>
      <?php endforeach; ?>
    </ul>
    <?php if ($top === []): ?>
      <p class="muted">Noch keine Punkte vergeben.</p>
    <?php else: ?>
      <ol class="news-list">
        <?php $rank = 0; foreach ($top as $m): $rank++; ?>
          <li>
            <strong>#<?php echo $rank; ?> <a href="profil.php?user=<?php echo urlencode((string) $m['username']); ?>"><?php echo e($m['display_name']); ?></a></strong>
            <?php echo groupBadgeHtml($m); ?> <?php echo levelBadgeHtml((int) ($m['points'] ?? 0)); ?>
            <?php if (!empty($m['profile_title'])): ?><span class="muted small"><?php echo e($m['profile_title']); ?></span><?php endif; ?>
            <span class="muted small"><?php echo (int) $m['points']; ?> Punkte</span>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
