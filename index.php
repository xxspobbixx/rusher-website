<?php
// Startseite v2: Hero, Stories-Leiste, 3 Karten, neueste Projekte, neueste Artikel, nächstes Event, neueste News.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
$pageTitle = 'Start';
$active = 'home';
$projects = getProjects();
$latestProjects = array_slice($projects, 0, 3);
$newsPosts = getNewsPosts(3);
$stories = getStories(8);
$latestArticles = getArticles(3);
$nextEvent = getNextEvent();
// v3: Neueste Mitglieder + Mitglieder-Statistik (falls die v3-Tabellen fehlen,
// z. B. Migration noch nicht gelaufen, bleibt der Bereich einfach leer).
$newestMembers = [];
$memberStats = null;
$communityStats = null;
$indexLoggedIn = false;
try {
    $indexLoggedIn = isMemberLoggedIn();
    $communityStats = getCommunityStats();
    // Neueste Mitglieder NUR eingeloggt (show_new_members_home = 0, Standard).
    if ($indexLoggedIn || settingBool('show_new_members_home', false)) {
        $newestMembers = getNewestMembers(4);
    }
    $memberStats = getMemberStats();
} catch (Throwable $ex) {
    $newestMembers = [];
    $memberStats = null;
    $communityStats = null;
}
$heroTitle = setting('hero_title', 'Hey, ich bin rusher2510.');
$heroText = setting('hero_text', 'Gamer aus Leidenschaft, Entwickler aus Neugier. Hier findest du mehr über mich, meine Projekte und meine Streams.');
include __DIR__ . '/includes/header.php';
?>
<section class="hero">
  <div class="container">
    <p class="eyebrow">Gaming · Coding · Streaming</p>
    <h1><?php echo e($heroTitle); ?></h1>
    <p class="hero-text"><?php echo e($heroText); ?></p>
    <p class="hero-tags"><span>⌘ Programmieren</span><span>◉ Gaming</span><span>◌ Live &amp; Community</span></p>
    <div class="hero-actions">
      <a class="btn" href="ueber-mich.php">Lern mich kennen ↗</a>
      <a class="btn btn-ghost" href="projekte.php">Meine Projekte</a>
    </div>
    <?php if ($communityStats !== null): ?><p class="hero-members">👥 <?php echo (int) $communityStats['members_total']; ?>+ Mitglieder</p><?php endif; ?>
    <p class="hero-status"><code>R2510ONLINE / CREATIVE MODE</code><br><code class="accent">SYSTEM READY_ BUILD · PLAY · REPEAT</code></p>
  </div>
</section>

<?php // v7.3: Plugin Countdown — Countdown bis zum nächsten Event. ?>
<?php if (function_exists('countdownHtml')): echo countdownHtml(); endif; ?>

<?php if ($stories !== []): ?>
<section class="stories-bar">
  <div class="container">
    <div class="stories-row">
      <?php foreach ($stories as $s): ?>
        <a class="story-chip" href="<?php echo e($s['link'] !== '' ? $s['link'] : 'artikel.php'); ?>">
          <span class="story-dot">●</span>
          <strong><?php echo e($s['title']); ?></strong>
          <span class="muted small"><?php echo e($s['text']); ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="container">
    <p class="eyebrow">Was dich erwartet</p>
    <h2>Ein bisschen von allem.</h2>
    <p class="muted">Meine digitale Ecke für alles, was mich begeistert.</p>
    <div class="cards">
      <article class="card">
        <div class="card-icon">◎</div>
        <h3>Über mich</h3>
        <p>Wer hinter rusher2510 steckt und was mich antreibt.</p>
        <a href="ueber-mich.php">Mehr erfahren ↗</a>
      </article>
      <article class="card">
        <div class="card-icon">◉</div>
        <h3>Gaming &amp; Streams</h3>
        <p>Gaming, Livestreams und die Plattformen, auf denen du mich findest.</p>
        <?php // v7.3: Plugin Twitch-Status — Live-Badge. ?>
        <?php if (function_exists('twitchStatusBadge')): echo twitchStatusBadge(); endif; ?>
        <a href="streams.php">Zu den Streams ↗</a>
      </article>
      <article class="card">
        <div class="card-icon">⌘</div>
        <h3>Projekte &amp; Code</h3>
        <p>Webseiten, Tools und Experimente aus meiner Entwickler-Ecke.</p>
        <a href="projekte.php">Projekte ansehen ↗</a>
      </article>
      <article class="card">
        <div class="card-icon">✎</div>
        <h3>Artikel &amp; Blog</h3>
        <p>Tutorials, Gedanken und Updates rund um Coding und Gaming.</p>
        <a href="artikel.php">Artikel lesen ↗</a>
      </article>
      <article class="card">
        <div class="card-icon">?</div>
        <h3>Quiz</h3>
        <p>Teste dein Wissen über Gaming, PHP und Streaming.</p>
        <a href="quiz.php">Quiz spielen ↗</a>
      </article>
      <article class="card">
        <div class="card-icon">◉</div>
        <h3>Squad</h3>
        <p>Die Leute, mit denen ich zocke und baue.</p>
        <?php if ($indexLoggedIn || isAreaPublic('squad_public')): ?>
          <a href="squad.php">Squad ansehen ↗</a>
        <?php else: ?>
          <span class="muted small">Nur für Mitglieder — <a href="login.php">einloggen</a>.</span>
        <?php endif; ?>
      </article>
      <?php if ($indexLoggedIn): ?>
      <article class="card">
        <div class="card-icon">✎</div>
        <h3>Community-Wall</h3>
        <p>Kurze Beiträge, Hashtags und Reposts aus der Community.</p>
        <a href="wall.php">Zur Wall ↗</a>
      </article>
      <article class="card">
        <div class="card-icon">♥</div>
        <h3>Feedback</h3>
        <p>Ideen und Wünsche für die Seite — liken, was dir gefällt.</p>
        <a href="feedback.php">Feedback geben ↗</a>
      </article>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="section section-alt">
  <div class="container">
    <h2>Neueste Projekte</h2>
    <?php if ($latestProjects === []): ?>
      <div class="empty-state"><p>Noch keine Projekte eingetragen.</p></div>
    <?php else: ?>
      <div class="cards">
        <?php foreach ($latestProjects as $p): ?>
          <article class="card">
            <p class="eyebrow"><?php echo e($p['category']); ?></p>
            <h3><?php echo e($p['title']); ?></h3>
            <p><?php echo e($p['description']); ?></p>
            <?php if (!empty($p['tags'])): ?><p class="tags"><?php echo e($p['tags']); ?></p><?php endif; ?>
            <?php if (!empty($p['url'])): ?><a href="<?php echo e($p['url']); ?>" target="_blank" rel="noopener">Ansehen ↗</a><?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <p><a class="btn btn-ghost" href="projekte.php">Alle Projekte</a></p>
  </div>
</section>

<section class="section">
  <div class="container">
    <h2>Neueste Artikel</h2>
    <?php if ($latestArticles === []): ?>
      <div class="empty-state"><p>Noch keine Artikel vorhanden.</p></div>
    <?php else: ?>
      <div class="cards">
        <?php foreach ($latestArticles as $a): ?>
          <article class="card">
            <p class="eyebrow"><?php echo e($a['category']); ?> · <?php echo e(formatDate($a['published_at'])); ?></p>
            <h3><?php echo e($a['title']); ?></h3>
            <p><?php echo e($a['excerpt']); ?></p>
            <a href="artikel-detail.php?slug=<?php echo e($a['slug']); ?>">Lesen ↗</a>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <p><a class="btn btn-ghost" href="artikel.php">Alle Artikel</a></p>
  </div>
</section>

<?php if ($nextEvent !== null): ?>
<section class="section section-alt">
  <div class="container">
    <p class="eyebrow">Nächstes Event</p>
    <h2><?php echo e($nextEvent['title']); ?></h2>
    <p class="muted"><?php echo e(formatDate($nextEvent['event_date'])); ?> · <?php echo e($nextEvent['location']); ?></p>
    <p><?php echo e($nextEvent['description']); ?></p>
    <?php if (featureEnabled('countdown')): ?><p class="countdown" data-countdown="<?php echo e($nextEvent['event_date']); ?>">Noch … bis zum Event (<?php echo e(formatDate($nextEvent['event_date'])); ?>).</p><?php endif; ?>
    <p><a class="btn" href="events.php">Alle Events ↗</a></p>
  </div>
</section>
<?php endif; ?>

<?php if ($communityStats !== null): ?>
<section class="section section-alt">
  <div class="container">
    <p class="eyebrow">Community</p>
    <h2>Community in Zahlen</h2>
    <ul class="facts">
      <li><span>Mitglieder gesamt</span><strong><?php echo (int) $communityStats['members_total']; ?></strong></li>
      <li><span>Beiträge heute</span><strong><?php echo (int) $communityStats['posts_today']; ?></strong></li>
      <?php if (featureEnabled('online_zaehler')): ?><li><span>Jetzt online</span><strong><?php echo (int) $communityStats['online']; ?></strong></li><?php endif; ?>
      <li><span>Top-Punkte</span><strong><?php echo (int) $communityStats['top_points']; ?></strong></li>
    </ul>
    <?php if (featureEnabled('wochen_statistik')): $weekStats = weeklyStats(); ?>
    <h3>Diese Woche</h3>
    <ul class="facts">
      <li><span>Neue Mitglieder</span><strong><?php echo (int) $weekStats['members_new']; ?></strong></li>
      <li><span>Wall-Beiträge</span><strong><?php echo (int) $weekStats['wall_posts']; ?></strong></li>
      <li><span>Gästebuch-Einträge</span><strong><?php echo (int) $weekStats['guestbook']; ?></strong></li>
    </ul>
    <?php endif; ?>
    <p class="muted small">Nur Zahlen — keine Namen für Gäste. Wer die Top-Punkte-Liste sehen will, muss eingeloggt sein.</p>
    <?php if ($indexLoggedIn): ?>
      <?php
      // v6.5: „Was ist neu"-Block für eingeloggte Mitglieder.
      $indexWhatsNew = ['total' => 0, 'messages' => [], 'wall_friends' => [], 'squad_posts' => [], 'feedback_answers' => [], 'articles' => [], 'members' => [], 'events' => [], 'changelog' => [], 'forum_topics' => []];
      try {
          $indexMe = currentMember();
          if ($indexMe !== null) {
              $indexWhatsNew = getWhatsNew((int) $indexMe['id'], whatsNewSince($indexMe));
          }
      } catch (Throwable $ex) {}
      ?>
      <h2>Was ist neu</h2>
      <?php if ($indexWhatsNew['total'] === 0): ?>
        <p class="muted">Nichts Neues seit deinem letzten Login — du bist auf dem Laufenden! <a href="neuigkeiten.php">Zur Übersicht →</a></p>
      <?php else: ?>
        <p><?php echo (int) $indexWhatsNew['total']; ?> neue Einträge seit deinem letzten Login: <?php echo count($indexWhatsNew['messages']); ?> Nachrichten, <?php echo count($indexWhatsNew['wall_friends']); ?> Wall-Beiträge von Freunden, <?php echo count($indexWhatsNew['squad_posts']); ?> Squad-Beiträge, <?php echo count($indexWhatsNew['feedback_answers']); ?> Feedback-Antworten, <?php echo count($indexWhatsNew['articles']); ?> Artikel, <?php echo count($indexWhatsNew['members']); ?> neue Mitglieder, <?php echo count($indexWhatsNew['events']); ?> Events, <?php echo count($indexWhatsNew['changelog']); ?> Changelog-Einträge, <?php echo count($indexWhatsNew['forum_topics']); ?> Forum-Themen. <a class="btn btn-small" href="neuigkeiten.php">Alles ansehen →</a></p>
      <?php endif; ?>
      <h2>Neueste Mitglieder</h2>
      <?php if ($newestMembers === []): ?>
        <p class="muted">Noch keine sichtbaren Mitglieder — <a href="registrieren.php">werde der Erste!</a></p>
      <?php else: ?>
        <div class="cards member-grid">
          <?php foreach ($newestMembers as $m): ?>
            <article class="card member-card">
              <a class="member-head" href="profil.php?user=<?php echo urlencode((string) $m['username']); ?>">
                <?php if (!empty($m['avatar_url'])): ?>
                  <img class="avatar avatar-lg" src="<?php echo e($m['avatar_url']); ?>" alt="Avatar von <?php echo e($m['display_name']); ?>">
                <?php else: ?>
                  <span class="avatar avatar-lg" aria-hidden="true"><?php echo e(memberInitials($m)); ?></span>
                <?php endif; ?>
                <span>
                  <strong><?php echo e($m['display_name']); ?></strong>
                  <span class="muted small">@<?php echo e($m['username']); ?></span>
                </span>
              </a>
              <p><span class="role-badge role-<?php echo e($m['role']); ?>"><?php echo e(memberRoleLabel((string) $m['role'])); ?></span>
              <span class="muted small">dabei seit <?php echo e(formatDate($m['created_at'])); ?></span></p>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <p><a class="btn btn-ghost" href="mitglieder.php">Alle Mitglieder</a> <a class="btn btn-ghost" href="punkte.php">Top-Punkte</a></p>
    <?php else: ?>
      <p class="alert"><?php echo (int) $communityStats['members_total']; ?> Mitglieder — <a href="login.php">einloggen</a>, um die neuesten Mitglieder und die Top-Punkte-Liste zu sehen.</p>
      <p><a class="btn btn-ghost" href="registrieren.php">Mitglied werden</a></p>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="container">
    <p class="eyebrow">Stay curious</p>
    <h2>Was gibt’s Neues?</h2>
    <?php if ($newsPosts === []): ?>
      <div class="empty-state"><p>Noch keine News-Beiträge. Schau bei den Projekten vorbei oder entdecke News aus dem RSS-Feed.</p></div>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($newsPosts as $n): ?>
          <li>
            <strong><?php echo e($n['title']); ?></strong>
            <span class="muted small"><?php echo e(formatDate($n['published_at'])); ?></span>
            <p><?php echo e($n['excerpt']); ?></p>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <p><a class="btn" href="news.php">News entdecken ↗</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
