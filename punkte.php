<?php
// v4: Top-Punkte — Rangliste, NUR für eingeloggte Mitglieder.
// Keine E-Mails, nur sichtbare Profile (versteckte Profile sind raus).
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
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Top-Punkte</h1>
    <p class="muted">Punkte gibt es für: Registrierung +10, Gästebuch-Eintrag +5, Quiz +2 je richtiger Antwort, Shoutbox +1. Deine Punkte: <strong><?php echo (int) ($me['points'] ?? 0); ?></strong></p>
    <?php if ($top === []): ?>
      <p class="muted">Noch keine Punkte vergeben.</p>
    <?php else: ?>
      <ol class="news-list">
        <?php $rank = 0; foreach ($top as $m): $rank++; ?>
          <li>
            <strong>#<?php echo $rank; ?> <a href="profil.php?user=<?php echo urlencode((string) $m['username']); ?>"><?php echo e($m['display_name']); ?></a></strong>
            <?php if (!empty($m['profile_title'])): ?><span class="muted small"><?php echo e($m['profile_title']); ?></span><?php endif; ?>
            <span class="muted small"><?php echo (int) $m['points']; ?> Punkte</span>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
