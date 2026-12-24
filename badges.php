<?php
// v8.7.0: Badges & Erfolge — 101 Badges (98 verdienbar) in 13 Kategorien
// mit Stufe (Bronze/Silber/Gold/Diamant), Seltenheit, Fortschritt
// (aktuell/Ziel), Filtern + Suche. Vergabe automatisch bei Aktionen
// plus Nachprüfung hier und beim Login. Nur Mitglieder.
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
$pageCss = ['assets/css/badges.css', 'assets/css/profile-shop.css'];
$bodyClass = 'badges-page';
$newBadges = v70CheckBadges((int) $me['id']); // Backfill
$all = v70AllBadges();
$mine = v70MyBadges((int) $me['id']);
$mineById = [];
foreach ($mine as $b) {
    $mineById[(int) $b['id']] = $b;
}
$metrics = v70BadgeMetrics((int) $me['id']);
$categories = badgeCategories();
$tiers = badgeTiers();
$rarities = badgeRarities();
$byCategory = [];
foreach ($all as $badge) {
    $cat = (string) ($badge['category'] ?? 'start');
    if (!isset($categories[$cat])) {
        $cat = 'start';
    }
    $byCategory[$cat][] = $badge;
}
$total = count($all);
$earned = count($mine);
$pct = $total > 0 ? (int) floor($earned / $total * 100) : 0;
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Gamification · Nur für Mitglieder</p>
    <h1>🏅 Badges &amp; Erfolge</h1>
    <div class="badge-hero">
      <div>
        <h2>Deine Sammlung</h2>
        <p class="muted">Badges werden automatisch vergeben — für Wall, Forum, Chat, Clips, Quests, Shop, Events und mehr. Jede Badge gibt Punkte und zeigt sich in deinem Profil.</p>
        <div class="badge-progress" role="progressbar" aria-valuenow="<?php echo $pct; ?>" aria-valuemin="0" aria-valuemax="100"><div style="width:<?php echo $pct; ?>%"></div></div>
      </div>
      <div><div class="badge-hero-count"><?php echo $earned; ?> / <?php echo $total; ?></div><p class="muted"><?php echo $pct; ?> % freigeschaltet</p></div>
    </div>
    <?php if ($newBadges !== []): ?><p class="alert">🎉 Neu freigeschaltet: <?php echo e(implode(', ', array_column($newBadges, 'name'))); ?> — Glückwunsch!</p><?php endif; ?>
    <div class="badge-filters" role="group" aria-label="Kategorie-Filter">
      <button class="badge-filter" type="button" data-badge-filter="alle" aria-pressed="true">Alle (<?php echo $total; ?>)</button>
      <button class="badge-filter" type="button" data-badge-filter="verdient" aria-pressed="false">✅ Verdient (<?php echo $earned; ?>)</button>
      <button class="badge-filter" type="button" data-badge-filter="offen" aria-pressed="false">🔒 Offen (<?php echo $total - $earned; ?>)</button>
      <?php foreach ($categories as $key => [$label, $icon]): if (empty($byCategory[$key])) continue; ?>
      <button class="badge-filter" type="button" data-badge-filter="<?php echo e($key); ?>" aria-pressed="false"><?php echo e($icon . ' ' . $label); ?> (<?php echo count($byCategory[$key]); ?>)</button>
      <?php endforeach; ?>
    </div>
    <div class="badge-tools">
      <input type="search" id="badgeSearch" placeholder="Badge suchen …" aria-label="Badge suchen">
      <select id="badgeSort" aria-label="Sortierung">
        <option value="standard">Sortierung: Kategorie</option>
        <option value="fortschritt">Fast geschafft zuerst</option>
        <option value="punkte">Belohnung absteigend</option>
        <option value="name">Name A–Z</option>
      </select>
    </div>
    <?php foreach ($categories as $key => [$label, $icon]): if (empty($byCategory[$key])) continue; ?>
    <section data-badge-section="<?php echo e($key); ?>">
      <h2 class="badge-cat-title"><?php echo e($icon . ' ' . $label); ?></h2>
      <div class="badge-grid">
      <?php foreach ($byCategory[$key] as $badge):
        $got = isset($mineById[(int) $badge['id']]);
        $ruleKey = (string) ($badge['rule_key'] ?? '');
        $target = max(1, (int) ($badge['rule_value'] ?? 1));
        $current = $ruleKey !== '' ? (int) ($metrics[$ruleKey] ?? 0) : ($got ? $target : 0);
        $prog = $got ? 100 : (int) floor(min(100, $current / $target * 100));
        $tier = (string) ($badge['tier'] ?? 'bronze');
        $rarity = (string) ($badge['rarity'] ?? 'gewoehnlich');
      ?>
        <article class="badge-card <?php echo $got ? 'is-earned' : 'is-locked'; ?>"
          style="--badge-tier:<?php echo e($tiers[$tier][1] ?? '#b45309'); ?>"
          data-badge-card data-category="<?php echo e($key); ?>" data-state="<?php echo $got ? 'verdient' : 'offen'; ?>"
          data-name="<?php echo e(mb_strtolower((string) $badge['name'] . ' ' . (string) $badge['description'])); ?>"
          data-progress="<?php echo $prog; ?>" data-points="<?php echo (int) $badge['points']; ?>">
          <div class="badge-icon" aria-hidden="true"><?php echo e((string) $badge['icon']); ?></div>
          <h3><?php echo e((string) $badge['name']); ?></h3>
          <p class="muted small"><?php echo e((string) $badge['description']); ?></p>
          <div class="badge-meta">
            <span class="badge-pill" style="--pill:<?php echo e($tiers[$tier][1] ?? '#b45309'); ?>"><?php echo e($tiers[$tier][0] ?? 'Bronze'); ?></span>
            <span class="badge-pill" style="--pill:<?php echo e($rarities[$rarity][1] ?? '#6b7280'); ?>"><?php echo e($rarities[$rarity][0] ?? 'Gewöhnlich'); ?></span>
            <span class="badge-pill" style="--pill:#7C3AED">+<?php echo (int) $badge['points']; ?> Punkte</span>
          </div>
          <?php if ($got): ?>
            <p class="badge-done">✅ Freigeschaltet · <?php echo e(formatDate((string) $mineById[(int) $badge['id']]['awarded_at'])); ?></p>
          <?php elseif ($ruleKey !== ''): ?>
            <div class="badge-bar"><div style="width:<?php echo $prog; ?>%"></div></div>
            <p class="muted small">Fortschritt: <?php echo number_format($current, 0, ',', '.'); ?> / <?php echo number_format($target, 0, ',', '.'); ?> (<?php echo $prog; ?> %)</p>
          <?php else: ?>
            <p class="muted small">🔒 Spezial-Badge — im Shop oder bei Aktionen erhältlich.</p>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
      </div>
    </section>
    <?php endforeach; ?>
    <p class="muted" id="badgeEmpty" hidden>Keine Badges gefunden — versuch einen anderen Filter oder eine andere Suche.</p>
    <p><a href="inventar.php">🎒 Inventar &amp; Showcase →</a> · <a href="shop.php">Punkte-Shop →</a> · <a href="quests.php">Quests &amp; Rangliste →</a></p>
  </div>
</section>
<script src="<?php echo e(asset('assets/js/badges.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
