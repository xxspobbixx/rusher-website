<?php
// v8.2.1: Quests & Rangliste — eigene Seite für Tägliche Quests und
// Top-Mitglieder, die vorher als Sidebar-Karten auf der Wall standen
// (Wall war zu voll). Nur für Mitglieder, Gäste werden zum Login geleitet.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
requireMemberLogin('Bitte einloggen, um Quests und Rangliste zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Quests & Rangliste';
$active = 'quests';
$pageCss = ['assets/css/quests.css'];
$quests = v70TodaysQuests((int) $me['id']);
$questsDone = count(array_filter($quests, static fn(array $q): bool => !empty($q['done'])));
$questsXp = array_sum(array_map(static fn(array $q): int => (int) $q['points'], $quests));
$top = v70WeeklyTop(10);
$myPoints = (int) ($me['points'] ?? 0);
$myLevel = memberLevel($myPoints);
$myProgress = levelProgress($myPoints);
$myStreak = (int) ($me['login_streak'] ?? 0);
$myRank = null;
foreach ($top as $i => $t) {
    if ((int) ($t['id'] ?? 0) === (int) $me['id']) {
        $myRank = $i + 1;
        break;
    }
}
$questLinks = [
    'login' => 'wall.php',
    'wall' => 'wall.php',
    'kommentar' => 'wall.php',
    'reaktion' => 'wall.php',
    'spiel' => 'games.php',
];
include __DIR__ . '/includes/header.php';
?>
<section class="section quests-section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>🎯 Quests &amp; Rangliste</h1>
    <p class="muted">Deine täglichen Aufgaben und die aktivsten Mitglieder der letzten 7 Tage — früher auf der Wall, jetzt hier gesammelt.</p>

    <div class="quests-summary">
      <article class="card quests-stat">
        <span class="quests-stat-icon">⭐</span>
        <strong><?php echo $myPoints; ?> XP</strong>
        <span class="muted small">Level <?php echo $myLevel; ?> (<?php echo e(levelName($myLevel)); ?>)</span>
        <?php if ($myProgress['next_at'] !== null): ?>
          <span class="quests-progress"><span class="quests-bar" style="width: <?php echo (int) $myProgress['percent']; ?>%"></span></span>
          <span class="muted small">Noch <?php echo (int) $myProgress['points_to_next']; ?> XP bis Level <?php echo $myLevel + 1; ?></span>
        <?php else: ?>
          <span class="muted small">Höchstes Level erreicht!</span>
        <?php endif; ?>
      </article>
      <article class="card quests-stat">
        <span class="quests-stat-icon">🔥</span>
        <strong><?php echo $myStreak; ?> <?php echo $myStreak === 1 ? 'Tag' : 'Tage'; ?></strong>
        <span class="muted small">Login-Streak in Folge</span>
      </article>
      <article class="card quests-stat">
        <span class="quests-stat-icon">🏆</span>
        <strong><?php echo $myRank !== null ? 'Platz ' . $myRank : '—'; ?></strong>
        <span class="muted small">Dein Platz diese Woche<?php echo $myRank === null ? ' (noch keine Punkte)' : ''; ?></span>
      </article>
      <article class="card quests-stat">
        <span class="quests-stat-icon">✅</span>
        <strong><?php echo $questsDone; ?>/<?php echo count($quests); ?></strong>
        <span class="muted small">Quests heute erledigt</span>
      </article>
    </div>

    <article class="card quests-card">
      <h2>🎯 Tägliche Quests</h2>
      <ul class="quests-list">
        <?php foreach ($quests as $q): ?>
          <li class="quests-item<?php echo $q['done'] ? ' quests-done' : ''; ?>">
            <span class="quests-row">
              <span><?php echo $q['done'] ? '✅' : '⬜'; ?>
                <?php if (!$q['done'] && isset($questLinks[$q['key']])): ?>
                  <a href="<?php echo e($questLinks[$q['key']]); ?>"><?php echo e($q['label']); ?></a>
                <?php else: ?>
                  <?php echo e($q['label']); ?>
                <?php endif; ?>
              </span>
              <span class="quests-xp">+<?php echo (int) $q['points']; ?> XP</span>
            </span>
            <span class="quests-progress"><span class="quests-bar" style="width: <?php echo $q['done'] ? '100' : '0'; ?>%"></span></span>
            <span class="muted small"><?php echo $q['done'] ? '1' : '0'; ?>/1</span>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="muted small">Reset jeden Tag um 0 Uhr. Heute gibt es insgesamt <?php echo (int) $questsXp; ?> XP für alle Quests.</p>
    </article>

    <article class="card quests-card">
      <h2>🏆 Top 10 Mitglieder</h2>
      <?php if ($top === []): ?>
        <p class="muted small">Noch keine Punkte diese Woche.</p>
      <?php else: ?>
        <ol class="quests-top-list">
          <?php foreach ($top as $i => $t): ?>
            <li<?php echo (int) ($t['id'] ?? 0) === (int) $me['id'] ? ' class="quests-top-me"' : ''; ?>>
              <span class="quests-top-rank"><?php echo $i + 1; ?></span>
              <?php if (!empty($t['avatar_url'])): ?>
                <img class="quests-top-avatar" src="<?php echo e((string) $t['avatar_url']); ?>" alt="" loading="lazy">
              <?php else: ?>
                <span class="quests-top-avatar quests-top-initials" aria-hidden="true"><?php echo e(memberInitials($t)); ?></span>
              <?php endif; ?>
              <a class="quests-top-name" href="profil.php?user=<?php echo urlencode((string) $t['username']); ?>"><?php echo e((string) $t['display_name']); ?></a>
              <span class="muted small">Lvl <?php echo memberLevel((int) ($t['points'] ?? 0)); ?></span>
              <span class="quests-top-xp"><?php echo (int) $t['wpoints']; ?> XP</span>
            </li>
          <?php endforeach; ?>
        </ol>
        <p class="muted small">Punkte der letzten 7 Tage. <a href="punkte.php">Gesamt-Rangliste ansehen →</a></p>
      <?php endif; ?>
    </article>

    <article class="card quests-card">
      <h2>💡 So sammelst du XP</h2>
      <ul class="quests-earn-list">
        <li><span>Heute einloggen (Tagesbonus + Streak)</span><strong>+5 XP</strong></li>
        <li><span>Wall-Beitrag schreiben</span><strong>+10 XP</strong></li>
        <li><span>Kommentar schreiben</span><strong>+5 XP</strong></li>
        <li><span>Auf einen Beitrag reagieren</span><strong>+5 XP</strong></li>
        <li><span>Mini-Spiel spielen</span><strong>+10 XP</strong></li>
        <li><span>Badges freischalten</span><strong>je nach Badge</strong></li>
      </ul>
      <p class="muted small">
        <a href="wall.php">Zur Wall →</a> ·
        <a href="games.php">Mini-Spiele →</a> ·
        <a href="badges.php">Badges →</a> ·
        <a href="shop.php">Punkte-Shop →</a>
      </p>
    </article>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
