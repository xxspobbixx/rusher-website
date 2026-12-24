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
    <?php if (activeThemeSlug() === 'weihnachten'): ?>
    <p class="xmas-hero-ornaments" aria-hidden="true">🎄 ✨ 🎁 ✨ 🎄</p>
    <p class="xmas-merry-hero">Merry Christmas</p>
    <p class="xmas-greeting">Frohe Weihnachten von Rusher2510</p>
    <?php endif; ?>
    <p class="eyebrow">Gaming · Coding · Streaming</p>
    <h1><?php echo e($heroTitle); ?></h1>
    <p class="hero-text"><?php echo e($heroText); ?></p>
    <p class="hero-tags"><span>⌘ Programmieren</span><span>◉ Gaming</span><span>◌ Live &amp; Community</span></p>
    <div class="hero-actions">
      <a class="btn" href="ueber-mich.php">Lern mich kennen ↗</a>
      <a class="btn btn-ghost" href="projekte.php">Meine Projekte</a>
    </div>
    <?php if ($communityStats !== null): ?><p class="hero-members">👥 <?php echo (int) $communityStats['members_total'] < 10 ? (int) $communityStats['members_total'] . ' Mitglieder' : (int) $communityStats['members_total'] . '+ Mitglieder'; ?></p><?php endif; ?>
    <p class="hero-status"><code>R2510ONLINE / CREATIVE MODE</code><br><code class="accent">SYSTEM READY_ BUILD · PLAY · REPEAT</code></p>
  </div>
</section>

<?php // v7.6: Willkommens-Ablauf (nur eingeloggt, neue Konten < 30 Tage). ?>
<?php if ($indexLoggedIn): $indexMeWelcome = currentMember(); if ($indexMeWelcome !== null): ?>
<section class="section"><div class="container"><?php echo welcomeCardHtml($indexMeWelcome, 'index.php'); ?></div></section>
<?php endif; endif; ?>

<?php // v7.3: Plugin Countdown — Countdown bis zum nächsten Event. ?>
<?php if (function_exists('countdownHtml')): echo countdownHtml(); endif; ?>

<?php if ($stories !== []): ?>
<section class="stories-bar">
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
      <li><span>Mitglieder gesamt</span><span style="font-weight:700"><?php echo (int) $communityStats['members_total']; ?></span></li>
      <li><span>Beiträge heute</span><span style="font-weight:700"><?php echo (int) $communityStats['posts_today']; ?></span></li>
      <?php if (featureEnabled('online_zaehler')): ?><li><span>Jetzt online</span><span style="font-weight:700"><?php echo (int) $communityStats['online']; ?></span></li><?php endif; ?>
      <li><span>Top-Punkte</span><span style="font-weight:700"><?php echo (int) $communityStats['top_points']; ?></span></li>
    </ul>
    <?php if (featureEnabled('wochen_statistik')): $weekStats = weeklyStats(); ?>
    <h3>Diese Woche</h3>
    <ul class="facts">
      <li><span>Neue Mitglieder</span><span style="font-weight:700"><?php echo (int) $weekStats['members_new']; ?></span></li>
      <li><span>Wall-Beiträge</span><span style="font-weight:700"><?php echo (int) $weekStats['wall_posts']; ?></span></li>
      <li><span>Gästebuch-Einträge</span><span style="font-weight:700"><?php echo (int) $weekStats['guestbook']; ?></span></li>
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
                  <span style="font-weight:700"><?php echo e($m['display_name']); ?></span>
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
            <span style="font-weight:700"><?php echo e($n['title']); ?></span>
            <span class="muted small"><?php echo e(formatDate($n['published_at'])); ?></span>
            <p><?php echo e($n['excerpt']); ?></p>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <p><a class="btn" href="news.php">News entdecken ↗</a></p>
  </div>
</section>

<section class="section section-alt seo-about">
  <div class="container narrow">
    <p class="eyebrow">Über die Community</p>
    <h2>Über die Community</h2>
    <p>Die rusher2510-Community ist der Treffpunkt rund um Gaming, Coding und Streaming. Was als persönliche Seite mit ein paar Projekten und Stream-Terminen begann, ist heute ein kleiner, aber aktiver Ort für alle, die gerne spielen, programmieren und sich über Technik austauschen. Hier geht es nicht um Reichweite um jeden Preis, sondern um Leute, die wirklich dabei sind: Sie zocken zusammen, helfen sich bei Code-Problemen, schauen Streams und bringen die Seite mit ihren Ideen weiter voran. Wer neu ist, findet schnell Anschluss, und wer schon länger dabei ist, kennt die Gesichter, die Namen und die laufenden Themen.</p>
    <h3>Gaming und gemeinsame Runden</h3>
    <p>Gaming ist der Kern der Community. In den Squads verabreden sich Mitglieder zu festen Runden, suchen Mitspieler über die Squad-Suche oder stellen sich im Forum neue Spiele und Strategien vor. Dazu kommen Mini-Spiele direkt auf der Seite, ein Quiz rund um Gaming und Programmierung, Punkte, Level und Badges für alle, die regelmäßig mitmachen, sowie das Glücksrad und die Tagesquests für alle, die zwischendurch kurz vorbeischauen. Wer lieber zuschaut, findet auf der Streams-Seite die aktuellen Live-Termine und Clips aus der Community. So bleibt immer etwas zu tun, auch wenn gerade keine große Runde ansteht.</p>
    <h3>Coding, Projekte und Wissen teilen</h3>
    <p>Der zweite Schwerpunkt ist das Programmieren. Auf der Projekte-Seite stehen Webseiten, Tools und Bots, die hier entstanden sind — gebaut mit PHP, CSS und JavaScript, von der ersten Idee bis zum laufenden System. In den Artikeln und Tutorials geht es um das, was beim Bauen wirklich passiert: kleine Lösungen für konkrete Probleme, Erfahrungen aus eigenen Projekten und Tipps, die man so in keinem Lehrbuch findet. Im Forum und auf der Wall können Mitglieder Fragen stellen, Code-Schnipsel diskutieren oder eigene Projekte vorstellen. Gerade für alle, die selbst anfangen zu programmieren, ist das ein guter Ort, um Feedback zu bekommen und dranzubleiben.</p>
    <h3>Streaming, Forum, Wall und Events</h3>
    <p>Streaming verbindet beides: Beim Streamen wird gespielt, gebaut und gequatscht, und die Community ist live dabei. Zwischen den Streams läuft der Austausch auf der Wall weiter — kurze Beiträge, Hashtags, Reposts und Kommentare — und im Forum gibt es Platz für längere Diskussionen, Fragen und Ankündigungen. Regelmäßige Events und Gewinnspiele sorgen für Abwechslung, und die Shoutbox ist der schnelle Kanal für zwischendurch. Wer Mitglied wird, kann außerdem private Nachrichten schreiben, Freunde hinzufügen, eigene Squads gründen und sein Profil ganz nach seinem Stil gestalten. Das meiste davon bleibt bewusst hinter dem Login: Die Community soll ein geschützter Raum sein, in dem man sich kennt und in dem nicht jeder Gast alles lesen kann.</p>
    <p>Wer dazugehören will, kann sich kostenlos registrieren und direkt mitmachen: ein Profil anlegen, im Forum vorbeischauen, die Wall entdecken und beim nächsten Event dabei sein. Wer zuerst nur schauen will, findet auf dieser Seite Projekte, Artikel und News — und kann jederzeit Mitglied werden, wenn es passt.</p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
