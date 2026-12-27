<?php
// Startseite v8.5.0: Premium-Redesign — Status-Karten (Minecraft +
// Discord) oben, Hero, Twitch-Live-Banner (nur wenn live), Wall-Vorschau
// (nur Mitglieder, Gäste sehen einen Teaser), neueste Projekte/Artikel,
// nächstes Event mit Countdown, Community-Zahlen + Top 5 der Woche,
// eigene Level/XP/Quest-Übersicht für Mitglieder, News, SEO-Text.
// Alle Bereiche sind in Admin → Einstellungen einzeln abschaltbar
// (home_show_*). Daten kommen aus den bestehenden Helfern/Plugins
// (includes/home.php) — keine doppelten Bereiche: Die injizierten
// Plugin-Widgets (Spielserver-Status/Discord-Widget) werden auf der
// Startseite per home.css ausgeblendet, weil ihre Daten jetzt in den
// Status-Karten stehen; ihre Einstellungen bleiben die Quelle.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/home.php';
require_once __DIR__ . '/includes/partner.php'; // v9.3.0 Partner-Teaser
$pageTitle = 'Start';
$active = 'home';
$pageCss = ['assets/css/home.css', 'assets/css/partner.css'];
$bodyClass = 'home-page';

$indexLoggedIn = false;
$indexMe = null;
$communityStats = null;
$newestMembers = [];
try {
    $indexLoggedIn = isMemberLoggedIn();
    $indexMe = $indexLoggedIn ? currentMember() : null;
    $communityStats = getCommunityStats();
    if ($indexLoggedIn || settingBool('show_new_members_home', false)) {
        $newestMembers = getNewestMembers(4);
    }
} catch (Throwable $ex) {
    $communityStats = null;
    $newestMembers = [];
}
$heroTitle = setting('hero_title', 'Hey, ich bin rusher2510.');
$heroText = setting('hero_text', 'Gamer aus Leidenschaft, Entwickler aus Neugier. Hier findest du mehr über mich, meine Projekte und meine Streams.');
$homeMc = homeSectionEnabled('home_show_status') ? homeMinecraftStatus($indexLoggedIn) : null;
$homeDiscord = homeSectionEnabled('home_show_status') ? homeDiscordStatus($indexLoggedIn) : null;
$homeTwitch = homeSectionEnabled('home_show_twitch') ? homeStreamCard() : null;
$homeWall = ($indexLoggedIn && $indexMe !== null && homeSectionEnabled('home_show_wall'))
    ? homeWallPreview((int) $indexMe['id'], 3) : [];
$latestProjects = homeSectionEnabled('home_show_projects') ? array_slice(getProjects(), 0, 3) : [];
$latestArticles = homeSectionEnabled('home_show_articles') ? getArticles(3) : [];
$nextEvent = homeSectionEnabled('home_show_event') ? getNextEvent() : null;
$newsPosts = homeSectionEnabled('home_show_news') ? getNewsPosts(3) : [];
$stories = getStories(8);
$homeTop = homeSectionEnabled('home_show_community') ? homeTopWeek(5) : [];
$homeGame = ($indexLoggedIn && $indexMe !== null) ? homeGamificationSummary($indexMe) : null;
$homeForum = ($indexLoggedIn && homeSectionEnabled('home_show_forum')) ? homeForumHighlights(4) : [];
$homeShop = homeSectionEnabled('home_show_shop') ? homeShopBadges() : ['items' => [], 'badges_total' => 0, 'badges' => []];
$homePartners = homeSectionEnabled('home_show_partners') ? partnerFeatured(3) : [];
$homeKick = homeSectionEnabled('home_show_kick') ? homeKickCard() : null;
$isChristmasHome = activeThemeSlug() === 'weihnachten';
include __DIR__ . '/includes/header.php';
?>
<div class="home">
<?php if ($homeMc !== null || $homeDiscord !== null): ?>
<section class="home-status" aria-label="Server-Status">
  <div class="container home-status-grid">
    <?php if ($homeMc !== null): ?>
    <article class="home-status-card home-status-mc">
      <div class="home-status-head">
        <span class="home-status-icon" aria-hidden="true">⛏️</span>
        <h2><?php echo e($homeMc['name']); ?></h2>
        <span class="home-badge <?php echo $homeMc['online'] ? 'is-online' : 'is-offline'; ?>"><?php echo $homeMc['online'] ? '● Online' : '● Offline'; ?></span>
      </div>
      <?php if ($homeMc['online']): ?>
      <p class="home-status-meta">
        <?php if ($homeMc['players_online'] !== null): ?>👥 <?php echo (int) $homeMc['players_online']; ?><?php echo $homeMc['players_max'] !== null ? ' / ' . (int) $homeMc['players_max'] : ''; ?> Spieler online<?php endif; ?>
        <?php if ($homeMc['version'] !== ''): ?> · Version <?php echo e($homeMc['version']); ?><?php endif; ?>
        <?php if ($homeMc['latency_ms'] !== null): ?> · <?php echo (int) $homeMc['latency_ms']; ?> ms<?php endif; ?>
      </p>
      <?php if ($homeMc['motd'] !== ''): ?><p class="home-status-motd"><?php echo e($homeMc['motd']); ?></p><?php endif; ?>
      <?php if ($homeMc['players'] !== []): ?><p class="home-status-players"><?php echo e(implode(', ', $homeMc['players'])); ?></p><?php endif; ?>
      <?php else: ?>
      <p class="home-status-meta">Der Server ist gerade nicht erreichbar — versuch es später noch einmal.</p>
      <?php endif; ?>
      <div class="home-status-foot">
        <code class="home-address"><?php echo e($homeMc['address']); ?></code>
        <button type="button" class="btn btn-small home-copy" data-copy="<?php echo e($homeMc['address']); ?>">Adresse kopieren</button>
      </div>
    </article>
    <?php endif; ?>
    <?php if ($homeDiscord !== null): ?>
    <article class="home-status-card home-status-discord">
      <div class="home-status-head">
        <span class="home-status-icon" aria-hidden="true">💬</span>
        <h2><?php echo e($homeDiscord['name']); ?></h2>
        <?php if ($homeDiscord['online'] !== null): ?><span class="home-badge is-online">● <?php echo (int) $homeDiscord['online']; ?> online</span><?php endif; ?>
      </div>
      <?php if ($homeDiscord['members'] !== []): ?>
      <div class="home-discord-members">
        <?php foreach ($homeDiscord['members'] as $dm): ?>
        <span class="home-discord-member" title="<?php echo e($dm['username']); ?>">
          <?php if ($dm['avatar_url'] !== ''): ?><img src="<?php echo e($dm['avatar_url']); ?>" alt="" width="34" height="34" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><span class="home-discord-initial" aria-hidden="true"><?php echo e(mb_strtoupper(mb_substr($dm['username'], 0, 1))); ?></span><?php endif; ?>
          <span><?php echo e($dm['username']); ?></span>
        </span>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <p class="home-status-meta">Unser Discord für Gaming, Coding und Community — komm dazu und sag Hallo!</p>
      <?php endif; ?>
      <?php if ($homeDiscord['invite'] !== ''): ?>
      <div class="home-status-foot"><a class="btn btn-small" href="<?php echo e($homeDiscord['invite']); ?>" target="_blank" rel="noopener">Discord beitreten ↗</a></div>
      <?php endif; ?>
    </article>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php if (homeSectionEnabled('home_show_hero')): ?>
<section class="hero home-hero home-hero-modern">
  <div class="home-hero-orbs" aria-hidden="true"><span></span><span></span><span></span></div>
  <div class="container home-hero-glass reveal">
    <?php if ($isChristmasHome): ?>
    <p class="xmas-hero-ornaments" aria-hidden="true">🎄 ✨ 🎁 ✨ 🎄</p>
    <p class="xmas-merry-hero">Merry Christmas</p>
    <p class="xmas-greeting">Frohe Weihnachten von Rusher2510</p>
    <?php endif; ?>
    <p class="eyebrow">Gaming · Coding · Streaming</p>
    <h1><?php echo e($heroTitle); ?></h1>
    <p class="hero-text"><?php echo e($heroText); ?></p>
    <p class="hero-tags"><span>⌘ Programmieren</span><span>◉ Gaming</span><span>◌ Live &amp; Community</span></p>
    <div class="hero-actions">
      <a class="btn" href="<?php echo $indexLoggedIn ? 'wall.php' : 'registrieren.php'; ?>"><?php echo $indexLoggedIn ? 'Zur Community-Wall ↗' : 'Mitglied werden ↗'; ?></a>
      <a class="btn btn-ghost" href="projekte.php">Meine Projekte</a>
      <a class="btn btn-ghost" href="partner.php">🤝 Partner</a>
    </div>
    <?php if ($communityStats !== null): ?>
    <div class="home-hero-stats" aria-label="Community in Zahlen">
      <span><strong data-countup="<?php echo (int) $communityStats['members_total']; ?>"><?php echo (int) $communityStats['members_total']; ?></strong> Mitglieder</span>
      <span><strong data-countup="<?php echo (int) $communityStats['online']; ?>"><?php echo (int) $communityStats['online']; ?></strong> online</span>
      <span><strong data-countup="<?php echo (int) $communityStats['posts_today']; ?>"><?php echo (int) $communityStats['posts_today']; ?></strong> Beiträge heute</span>
    </div>
    <?php endif; ?>
    <?php if ($communityStats !== null): ?><p class="hero-members">👥 <?php echo (int) $communityStats['members_total'] < 10 ? (int) $communityStats['members_total'] . ' Mitglieder' : (int) $communityStats['members_total'] . '+ Mitglieder'; ?><?php if ((int) $communityStats['online'] > 0): ?> · 🟢 <?php echo (int) $communityStats['online']; ?> online<?php endif; ?></p><?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($indexLoggedIn && $indexMe !== null): ?>
<section class="section home-welcome"><div class="container"><?php echo welcomeCardHtml($indexMe, 'index.php'); ?></div></section>
<?php endif; ?>

<?php if ($homeTwitch !== null): ?>
<section class="home-twitch" aria-label="Stream">
  <div class="container">
    <a class="home-twitch-banner" href="<?php echo e($homeTwitch['url']); ?>" target="_blank" rel="noopener">
      <?php if ($homeTwitch['live']): ?>
      <span class="home-live-dot" aria-hidden="true"></span>
      <strong>🔴 LIVE auf Twitch</strong>
      <span>rusher2510 ist gerade live — jetzt zuschauen ↗</span>
      <?php else: ?>
      <strong>📺 Nächster Stream: <?php echo e($homeTwitch['next']['title']); ?></strong>
      <span><?php echo e(date('d.m.Y H:i', (int) $homeTwitch['next']['ts'])); ?> Uhr · <span data-stream-countdown="<?php echo (int) $homeTwitch['next']['ts']; ?>">Countdown läuft …</span> · Zum Kanal ↗</span>
      <?php endif; ?>
    </a>
  </div>
</section>
<?php endif; ?>


<?php if ($homeKick !== null): ?>
<section class="home-kick reveal" aria-label="Kick">
  <div class="container">
    <a class="home-kick-banner" href="<?php echo e($homeKick['url']); ?>" target="_blank" rel="noopener">
      <span class="home-kick-logo" aria-hidden="true">KICK</span>
      <span><strong>Streams auch auf Kick</strong><br><span>kick.com/<?php echo e($homeKick['channel']); ?> — Kanal ansehen ↗</span></span>
    </a>
  </div>
</section>
<?php endif; ?>

<?php if ($stories !== []): ?>
<section class="stories-bar home-stories">
  <div class="container">
    <div class="stories-row">
      <?php foreach ($stories as $s): ?>
        <a class="story-chip" href="<?php echo e($s['link'] !== '' ? $s['link'] : 'artikel.php'); ?>">
          <span class="story-dot">●</span>
          <span style="font-weight:700"><?php echo e($s['title']); ?></span>
          <span class="muted small"><?php echo e($s['text']); ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if (homeSectionEnabled('home_show_wall')): ?>
<section class="section home-wall reveal">
  <div class="container">
    <div class="home-section-head">
      <div><p class="eyebrow">Community</p><h2>Von der Community-Wall</h2></div>
      <?php if ($indexLoggedIn): ?><a class="btn btn-ghost btn-small" href="wall.php">Zur Wall ↗</a><?php endif; ?>
    </div>
    <?php if (!$indexLoggedIn): ?>
    <article class="home-card home-wall-teaser">
      <p class="home-wall-teaser-icon" aria-hidden="true">🧱</p>
      <h3>Die Wall ist nur für Mitglieder</h3>
      <p class="muted">Kurze Beiträge, Bilder, Clips, Hashtags und Reaktionen aus der Community — bewusst hinter dem Login, damit die Community unter sich bleibt.</p>
      <p class="home-actions"><a class="btn" href="login.php">Einloggen</a> <a class="btn btn-ghost" href="registrieren.php">Mitglied werden</a></p>
    </article>
    <?php elseif ($homeWall === []): ?>
    <article class="home-card"><p class="muted">Noch keine Beiträge auf der Wall — <a href="wall.php">schreib den ersten!</a></p></article>
    <?php else: ?>
    <div class="home-grid home-grid-wall">
      <?php foreach ($homeWall as $post): $orig = $post['original'] ?? null; $shown = $orig ?? $post; ?>
      <article class="home-card home-wall-post">
        <div class="home-wall-author">
          <?php if (!empty($post['avatar_url'])): ?><img class="avatar" src="<?php echo e((string) $post['avatar_url']); ?>" alt="" loading="lazy"><?php else: ?><span class="avatar" aria-hidden="true"><?php echo e(memberInitials($post)); ?></span><?php endif; ?>
          <span><a href="profil.php?user=<?php echo urlencode((string) $post['username']); ?>"><strong><?php echo e((string) $post['display_name']); ?></strong></a>
          <span class="muted small">@<?php echo e((string) $post['username']); ?> · <?php echo e(formatDateTime((string) $post['created_at'])); ?><?php echo $orig !== null ? ' · Repost' : ''; ?></span></span>
        </div>
        <?php if (trim((string) ($shown['content'] ?? '')) !== ''): ?><p class="home-wall-text"><?php echo wallFormatContent(mb_substr((string) $shown['content'], 0, 280)); ?></p><?php endif; ?>
        <?php $wallImg = trim((string) ($shown['image_path'] ?? '')) !== '' ? (string) $shown['image_path'] : trim((string) ($shown['image_url'] ?? '')); ?>
        <?php if ($wallImg !== ''): ?><a href="wall.php"><img class="home-wall-media" src="<?php echo e($wallImg); ?>" alt="" loading="lazy"></a><?php endif; ?>
        <?php if (!empty($post['clip'])): ?>
        <a class="home-wall-clip" href="clips.php">
          <?php if (trim((string) ($post['clip']['cover_path'] ?? '')) !== ''): ?><img class="home-wall-media" src="<?php echo e((string) $post['clip']['cover_path']); ?>" alt="" loading="lazy"><?php endif; ?>
          <span>🎬 <?php echo e((string) $post['clip']['title']); ?> — Clip ansehen ↗</span>
        </a>
        <?php elseif (trim((string) ($shown['video_url'] ?? '')) !== ''): ?>
        <p class="home-wall-video"><a href="wall.php">🎬 Video-Beitrag auf der Wall ansehen ↗</a></p>
        <?php endif; ?>
        <?php if (($post['hashtags'] ?? []) !== []): ?><p class="home-tags"><?php foreach (array_slice($post['hashtags'], 0, 5) as $tag): ?><a href="wall.php?tag=<?php echo urlencode($tag); ?>">#<?php echo e($tag); ?></a> <?php endforeach; ?></p><?php endif; ?>
        <p class="home-wall-reactions muted small">❤️ <?php echo (int) ($post['like_count'] ?? 0) + (int) ($post['reaction_count'] ?? 0); ?> · 💬 <?php echo (int) ($post['comment_count'] ?? 0); ?> · 🔁 <?php echo (int) ($post['repost_count'] ?? 0); ?></p>
      </article>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php if (homeSectionEnabled('home_show_projects')): ?>
<section class="section section-alt home-projects reveal">
  <div class="container">
    <div class="home-section-head"><div><p class="eyebrow">Projekte &amp; Code</p><h2>Neueste Projekte</h2></div><a class="btn btn-ghost btn-small" href="projekte.php">Alle Projekte</a></div>
    <?php if ($latestProjects === []): ?>
      <div class="empty-state"><p>Noch keine Projekte eingetragen.</p></div>
    <?php else: ?>
      <div class="home-grid">
        <?php foreach ($latestProjects as $p): ?>
          <article class="home-card home-project">
            <?php $projImg = trim((string) ($p['image_url'] ?? $p['screenshot'] ?? '')); if ($projImg !== '' && preg_match('#^https?://#', $projImg) === 1): ?><img class="home-project-img" src="<?php echo e($projImg); ?>" alt="" loading="lazy"><?php endif; ?>
            <p class="eyebrow"><?php echo e((string) $p['category']); ?></p>
            <h3><?php echo e((string) $p['title']); ?></h3>
            <p><?php echo e((string) $p['description']); ?></p>
            <?php if (!empty($p['tags'])): ?><p class="home-tags"><?php foreach (array_filter(array_map('trim', explode(',', (string) $p['tags']))) as $tech): ?><span><?php echo e($tech); ?></span><?php endforeach; ?></p><?php endif; ?>
            <?php if (!empty($p['url'])): $isGithub = str_contains((string) $p['url'], 'github.com'); ?><p class="home-actions"><a class="btn btn-small<?php echo $isGithub ? '' : ' btn-ghost'; ?>" href="<?php echo e((string) $p['url']); ?>" target="_blank" rel="noopener"><?php echo $isGithub ? '🐙 Auf GitHub ansehen ↗' : 'Ansehen ↗'; ?></a></p><?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php if (homeSectionEnabled('home_show_articles')): ?>
<section class="section home-articles reveal">
  <div class="container">
    <div class="home-section-head"><div><p class="eyebrow">Artikel &amp; Blog</p><h2>Neueste Artikel</h2></div><a class="btn btn-ghost btn-small" href="artikel.php">Alle Artikel</a></div>
    <?php if ($latestArticles === []): ?>
      <div class="empty-state"><p>Noch keine Artikel vorhanden.</p></div>
    <?php else: ?>
      <div class="home-grid">
        <?php foreach ($latestArticles as $a): ?>
          <article class="home-card home-article">
            <p class="eyebrow"><?php echo e((string) $a['category']); ?> · <?php echo e(formatDate((string) $a['published_at'])); ?></p>
            <h3><?php echo e((string) $a['title']); ?></h3>
            <p><?php echo e((string) $a['excerpt']); ?></p>
            <p class="home-actions"><a href="artikel-detail.php?slug=<?php echo e((string) $a['slug']); ?>">Lesen ↗</a></p>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($nextEvent !== null): $eventTs = strtotime((string) $nextEvent['event_date']); ?>
<section class="section section-alt home-event reveal">
  <div class="container">
    <article class="home-card home-event-card"<?php echo $eventTs !== false ? ' data-countdown="' . e(date('c', $eventTs)) . '"' : ''; ?>>
      <p class="eyebrow">📅 Nächstes Event</p>
      <h2><?php echo e((string) $nextEvent['title']); ?></h2>
      <p class="muted"><?php echo e(formatDateTime((string) $nextEvent['event_date'])); ?><?php echo trim((string) $nextEvent['location']) !== '' ? ' · ' . e((string) $nextEvent['location']) : ''; ?></p>
      <?php if (trim((string) $nextEvent['description']) !== ''): ?><p><?php echo e(mb_substr((string) $nextEvent['description'], 0, 300)); ?></p><?php endif; ?>
      <p class="home-countdown" data-countdown-text>Noch … bis zum Event.</p>
      <p class="home-actions"><a class="btn" href="events.php">Alle Events ↗</a></p>
    </article>
  </div>
</section>
<?php endif; ?>

<?php if (homeSectionEnabled('home_show_community') && $communityStats !== null): ?>
<section class="section home-community reveal">
  <div class="container">
    <div class="home-section-head"><div><p class="eyebrow">Community</p><h2>Community in Zahlen</h2></div></div>
    <div class="home-stats">
      <div class="home-stat"><strong><?php echo (int) $communityStats['members_total']; ?></strong><span>Mitglieder</span></div>
      <div class="home-stat"><strong><?php echo (int) $communityStats['online']; ?></strong><span>Jetzt online</span></div>
      <div class="home-stat"><strong><?php echo (int) $communityStats['posts_today']; ?></strong><span>Beiträge heute</span></div>
      <div class="home-stat"><strong><?php echo (int) $communityStats['top_points']; ?></strong><span>Top-Punkte</span></div>
    </div>
    <div class="home-grid home-grid-2">
      <article class="home-card home-top">
        <h3>🏆 Top 5 der Woche</h3>
        <?php if ($homeTop === []): ?>
          <p class="muted small">Diese Woche wurden noch keine Punkte vergeben.</p>
        <?php elseif ($indexLoggedIn): ?>
          <ol class="home-top-list">
            <?php foreach ($homeTop as $i => $t): ?>
            <li><span class="home-top-rank"><?php echo $i + 1; ?></span>
              <?php if (!empty($t['avatar_url'])): ?><img class="avatar" src="<?php echo e((string) $t['avatar_url']); ?>" alt="" loading="lazy"><?php else: ?><span class="avatar" aria-hidden="true"><?php echo e(memberInitials($t)); ?></span><?php endif; ?>
              <a href="profil.php?user=<?php echo urlencode((string) $t['username']); ?>"><?php echo e((string) $t['display_name']); ?></a>
              <span class="muted small">Lvl <?php echo memberLevel((int) ($t['points'] ?? 0)); ?></span>
              <strong><?php echo (int) $t['wpoints']; ?> XP</strong></li>
            <?php endforeach; ?>
          </ol>
          <p class="muted small"><a href="quests.php">Quests &amp; Rangliste →</a></p>
        <?php else: ?>
          <ol class="home-top-list home-top-guest">
            <?php foreach ($homeTop as $i => $t): ?>
            <li><span class="home-top-rank"><?php echo $i + 1; ?></span><span class="muted">Mitglied</span><strong><?php echo (int) $t['wpoints']; ?> XP</strong></li>
            <?php endforeach; ?>
          </ol>
          <p class="muted small">Namen sehen nur Mitglieder — <a href="login.php">einloggen</a> oder <a href="registrieren.php">Mitglied werden</a>.</p>
        <?php endif; ?>
      </article>
      <?php if ($homeGame !== null): ?>
      <article class="home-card home-game">
        <h3>⭐ Dein Fortschritt</h3>
        <p class="home-game-level"><strong>Level <?php echo (int) $homeGame['level']; ?> · <?php echo e($homeGame['level_name']); ?></strong> <span class="muted"><?php echo (int) $homeGame['points']; ?> XP</span></p>
        <div class="home-progress" role="progressbar" aria-valuenow="<?php echo (int) $homeGame['percent']; ?>" aria-valuemin="0" aria-valuemax="100"><span style="width: <?php echo (int) $homeGame['percent']; ?>%"></span></div>
        <p class="muted small"><?php echo $homeGame['points_to_next'] > 0 ? 'Noch ' . (int) $homeGame['points_to_next'] . ' XP bis zum nächsten Level.' : 'Höchstes Level erreicht!'; ?></p>
        <p>🎯 Tagesquests: <strong><?php echo (int) $homeGame['quests_done']; ?>/<?php echo (int) $homeGame['quests_total']; ?></strong> erledigt</p>
        <p class="home-actions"><a class="btn btn-small" href="quests.php">Zu den Quests ↗</a></p>
      </article>
      <?php else: ?>
      <article class="home-card home-game">
        <h3>⭐ Level, XP &amp; Quests</h3>
        <p class="muted">Mitglieder sammeln XP für Wall-Beiträge, Kommentare, Spiele und tägliche Quests — und steigen vom Neuling bis zur Legende auf.</p>
        <p class="home-actions"><a class="btn btn-small" href="registrieren.php">Mitglied werden</a> <a class="btn btn-ghost btn-small" href="login.php">Einloggen</a></p>
      </article>
      <?php endif; ?>
    </div>
    <?php if ($indexLoggedIn): ?>
      <?php
      $indexWhatsNew = ['total' => 0];
      try {
          if ($indexMe !== null) {
              $indexWhatsNew = getWhatsNew((int) $indexMe['id'], whatsNewSince($indexMe));
          }
      } catch (Throwable $ex) {}
      ?>
      <article class="home-card home-whatsnew">
        <h3>✨ Was ist neu</h3>
        <?php if ((int) ($indexWhatsNew['total'] ?? 0) === 0): ?>
          <p class="muted">Nichts Neues seit deinem letzten Login — du bist auf dem Laufenden! <a href="neuigkeiten.php">Zur Übersicht →</a></p>
        <?php else: ?>
          <p><?php echo (int) $indexWhatsNew['total']; ?> neue Einträge seit deinem letzten Login. <a class="btn btn-small" href="neuigkeiten.php">Alles ansehen →</a></p>
        <?php endif; ?>
      </article>
      <?php if ($newestMembers !== []): ?>
      <h3 class="home-subhead">Neueste Mitglieder</h3>
      <div class="home-grid home-grid-members">
        <?php foreach ($newestMembers as $m): ?>
          <article class="home-card home-member">
            <a class="member-head" href="profil.php?user=<?php echo urlencode((string) $m['username']); ?>">
              <?php if (!empty($m['avatar_url'])): ?><img class="avatar avatar-lg" src="<?php echo e((string) $m['avatar_url']); ?>" alt="Avatar von <?php echo e((string) $m['display_name']); ?>"><?php else: ?><span class="avatar avatar-lg" aria-hidden="true"><?php echo e(memberInitials($m)); ?></span><?php endif; ?>
              <span><span style="font-weight:700"><?php echo e((string) $m['display_name']); ?></span>
              <span class="muted small">@<?php echo e((string) $m['username']); ?></span></span>
            </a>
            <p><span class="role-badge role-<?php echo e((string) $m['role']); ?>"><?php echo e(memberRoleLabel((string) $m['role'])); ?></span>
            <span class="muted small">dabei seit <?php echo e(formatDate((string) $m['created_at'])); ?></span></p>
          </article>
        <?php endforeach; ?>
      </div>
      <p><a class="btn btn-ghost" href="mitglieder.php">Alle Mitglieder</a> <a class="btn btn-ghost" href="punkte.php">Top-Punkte</a></p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php if (homeSectionEnabled('home_show_news')): ?>
<section class="section section-alt home-news reveal">
  <div class="container">
    <div class="home-section-head"><div><p class="eyebrow">Stay curious</p><h2>Was gibt’s Neues?</h2></div><a class="btn btn-ghost btn-small" href="news.php">News entdecken ↗</a></div>
    <?php if ($newsPosts === []): ?>
      <div class="empty-state"><p>Noch keine News-Beiträge. Schau bei den Projekten vorbei oder entdecke News aus dem RSS-Feed.</p></div>
    <?php else: ?>
      <div class="home-grid">
        <?php foreach ($newsPosts as $n): ?>
          <article class="home-card home-news-card">
            <p class="eyebrow"><?php echo e(formatDate((string) $n['published_at'])); ?></p>
            <h3><?php echo e((string) $n['title']); ?></h3>
            <p><?php echo e((string) $n['excerpt']); ?></p>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>


<?php if (homeSectionEnabled('home_show_forum')): ?>
<section class="section home-forum reveal">
  <div class="container">
    <div class="home-section-head"><div><p class="eyebrow">Forum</p><h2>Forum-Highlights</h2></div>
    <?php if ($indexLoggedIn): ?><a class="btn btn-ghost btn-small" href="forum.php">Zum Forum ↗</a><?php endif; ?></div>
    <?php if (!$indexLoggedIn): ?>
    <article class="home-card home-wall-teaser"><p class="home-wall-teaser-icon" aria-hidden="true">💬</p>
      <h3>Diskussionen nur für Mitglieder</h3>
      <p class="muted">Hilfe &amp; Support, Gaming, Coding und Community-Themen — bewusst hinter dem Login.</p>
      <p class="home-actions"><a class="btn" href="login.php">Einloggen</a> <a class="btn btn-ghost" href="registrieren.php">Mitglied werden</a></p></article>
    <?php elseif ($homeForum === []): ?>
    <article class="home-card"><p class="muted">Noch keine Forum-Themen — <a href="forum.php">starte das erste!</a></p></article>
    <?php else: ?>
    <div class="home-grid home-grid-2">
      <?php foreach ($homeForum as $t): ?>
      <article class="home-card home-forum-topic">
        <p class="eyebrow"><?php echo e((string) $t['category_name']); ?><?php echo !empty($t['is_pinned']) ? ' · 📌 Angepinnt' : ''; ?><?php echo !empty($t['is_solved']) ? ' · ✓ Gelöst' : ''; ?></p>
        <h3><a href="forum-thema.php?id=<?php echo (int) $t['id']; ?>"><?php echo e((string) $t['title']); ?></a></h3>
        <p class="muted small">von <?php echo e((string) $t['display_name']); ?> · 💬 <?php echo (int) $t['reply_count']; ?> Antworten</p>
      </article>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php if (homeSectionEnabled('home_show_shop')): ?>
<section class="section section-alt home-shop reveal">
  <div class="container">
    <div class="home-section-head"><div><p class="eyebrow">Punkte-Shop &amp; Badges</p><h2>Sammeln, freischalten, zeigen</h2></div>
    <a class="btn btn-ghost btn-small" href="<?php echo $indexLoggedIn ? 'shop.php' : 'login.php'; ?>">Zum Shop ↗</a></div>
    <div class="home-grid">
      <?php foreach ($homeShop['items'] as $item): ?>
      <article class="home-card home-shop-item rarity-<?php echo e((string) ($item['rarity'] ?? 'common')); ?>">
        <p class="home-shop-icon" aria-hidden="true"><?php echo e((string) ($item['icon'] ?? '') !== '' ? (string) $item['icon'] : '🛒'); ?></p>
        <h3><?php echo e((string) $item['name']); ?></h3>
        <p class="muted small"><?php echo e((string) ($item['category'] ?? '')); ?> · ⭐ <?php echo (int) $item['price']; ?> Punkte</p>
      </article>
      <?php endforeach; ?>
      <article class="home-card home-badges-teaser">
        <p class="home-shop-icon" aria-hidden="true">🏅</p>
        <h3><?php echo (int) $homeShop['badges_total']; ?> Badges</h3>
        <p class="home-badge-row"><?php foreach ($homeShop['badges'] as $b): ?><span title="<?php echo e((string) $b['name']); ?>"><?php echo e((string) ($b['icon'] ?? '🏅')); ?></span><?php endforeach; ?></p>
        <p class="home-actions"><a href="<?php echo $indexLoggedIn ? 'badges.php' : 'login.php'; ?>">Alle Badges ansehen ↗</a></p>
      </article>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if (homeSectionEnabled('home_show_partners')): ?>
<section class="section home-partners reveal">
  <div class="container">
    <div class="home-section-head"><div><p class="eyebrow">🤝 Partner</p><h2>Unsere Partner</h2></div>
    <a class="btn btn-ghost btn-small" href="partner.php">Alle Partner ↗</a></div>
    <?php if ($homePartners === []): ?>
    <article class="home-card home-wall-teaser"><p class="home-wall-teaser-icon" aria-hidden="true">🤝</p>
      <h3>Partner werden?</h3>
      <p class="muted">Community, Server oder Projekt? Stell dich hier vor und werde Teil des Netzwerks.</p>
      <p class="home-actions"><a class="btn" href="partner.php#partner-werden">Jetzt bewerben</a></p></article>
    <?php else: ?>
    <div class="partner-grid"><?php foreach ($homePartners as $partner): echo partnerCardHtml($partner, true); endforeach; ?></div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<section class="section section-alt seo-about">
  <div class="container narrow">
    <p class="eyebrow">Über die Community</p>
    <h2>Über die Community</h2>
    <p>Die rusher2510-Community ist der Treffpunkt rund um Gaming, Coding und Streaming. Was als persönliche Seite mit ein paar Projekten und Stream-Terminen begann, ist heute ein kleiner, aber aktiver Ort für alle, die gerne spielen, programmieren und sich über Technik austauschen. Hier geht es nicht um Reichweite um jeden Preis, sondern um Leute, die wirklich dabei sind: Sie zocken zusammen, helfen sich bei Code-Problemen, schauen Streams und bringen die Seite mit ihren Ideen weiter voran. Wer neu ist, findet schnell Anschluss, und wer schon länger dabei ist, kennt die Gesichter, die Namen und die laufenden Themen.</p>
    <h3>Gaming und gemeinsame Runden</h3>
    <p>Gaming ist der Kern der Community. In den Gruppen verabreden sich Mitglieder zu festen Runden, suchen Mitspieler über die Mitspieler-Suche oder stellen sich im Forum neue Spiele und Strategien vor. Dazu kommen Mini-Spiele direkt auf der Seite, ein Quiz rund um Gaming und Programmierung, Punkte, Level und Badges für alle, die regelmäßig mitmachen, sowie das Glücksrad und die Tagesquests für alle, die zwischendurch kurz vorbeischauen. Wer lieber zuschaut, findet auf der Streams-Seite die aktuellen Live-Termine und Clips aus der Community. So bleibt immer etwas zu tun, auch wenn gerade keine große Runde ansteht.</p>
    <h3>Coding, Projekte und Wissen teilen</h3>
    <p>Der zweite Schwerpunkt ist das Programmieren. Auf der Projekte-Seite stehen Webseiten, Tools und Bots, die hier entstanden sind — gebaut mit PHP, CSS und JavaScript, von der ersten Idee bis zum laufenden System. In den Artikeln und Tutorials geht es um das, was beim Bauen wirklich passiert: kleine Lösungen für konkrete Probleme, Erfahrungen aus eigenen Projekten und Tipps, die man so in keinem Lehrbuch findet. Im Forum und auf der Wall können Mitglieder Fragen stellen, Code-Schnipsel diskutieren oder eigene Projekte vorstellen. Gerade für alle, die selbst anfangen zu programmieren, ist das ein guter Ort, um Feedback zu bekommen und dranzubleiben.</p>
    <h3>Streaming, Forum, Wall und Events</h3>
    <p>Streaming verbindet beides: Beim Streamen wird gespielt, gebaut und gequatscht, und die Community ist live dabei. Zwischen den Streams läuft der Austausch auf der Wall weiter — kurze Beiträge, Hashtags, Reposts und Kommentare — und im Forum gibt es Platz für längere Diskussionen, Fragen und Ankündigungen. Regelmäßige Events und Gewinnspiele sorgen für Abwechslung, und die Shoutbox ist der schnelle Kanal für zwischendurch. Wer Mitglied wird, kann außerdem private Nachrichten schreiben, Freunde hinzufügen, eigene Gruppen gründen und sein Profil ganz nach seinem Stil gestalten. Das meiste davon bleibt bewusst hinter dem Login: Die Community soll ein geschützter Raum sein, in dem man sich kennt und in dem nicht jeder Gast alles lesen kann.</p>
    <p>Wer dazugehören will, kann sich kostenlos registrieren und direkt mitmachen: ein Profil anlegen, im Forum vorbeischauen, die Wall entdecken und beim nächsten Event dabei sein. Wer zuerst nur schauen will, findet auf dieser Seite Projekte, Artikel und News — und kann jederzeit Mitglied werden, wenn es passt.</p>
  </div>
</section>
</div>
<script src="<?php echo e(asset('assets/js/home.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
