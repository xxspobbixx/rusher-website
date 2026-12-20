<?php
// Gemeinsamer Kopfbereich (Frontend). Erwartet $pageTitle und $active vor dem Include.
// SEO: $pageDescription überschreibt die Standard-Beschreibung aus den Settings.
// v6.3: Navigation entschlackt und gruppiert — Desktop nur 5–6 Top-Level-Einträge
// (Start, Inhalte, Community, Über mich, Suche, Mein Bereich), der Rest steckt in
// Dropdowns (Hover + Klick, Tastatur erreichbar). Auf dem Handy sind die Gruppen
// Akkordeons (nur eine gleichzeitig offen). Gäste sehen Community/Mein Bereich
// serverseitig gar nicht (PHP, nicht nur CSS); der Admin-Link erscheint nur,
// wenn der Panel-Admin eingeloggt ist — normale Mitglieder sehen ihn nicht.
declare(strict_types=1);
require_once __DIR__ . '/member_auth.php';
require_once __DIR__ . '/seo.php'; // v7.4: zentrales SEO-Modul (Core).
touchMemberActivity();
// v6.8: Besucher-Statistik (einmal je Sitzung und Tag).
recordVisit();
$siteTitle = setting('site_title', 'rusher2510');
// v7.4: SEO — langer, keyword-reicher Titel (Ziel 50–60 Zeichen) und
// seiten-spezifische Meta-Description (max. ~155 Zeichen).
$title = seoFullTitle((string) ($pageTitle ?? ''));
$description = seoCleanText((string) ($pageDescription ?? seoDefaultDescription()));
$active = $active ?? '';
$headerMember = currentMember();
// v7.0: Regel-Bestätigung — hat der Admin die Regeln aktualisiert, muss
// ein Mitglied sie vor dem Community-Zugang erneut bestätigen (regeln.php).
// Gilt nicht für regeln.php selbst, Logout und Daten-Export.
if ($headerMember !== null && !in_array(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')), ['regeln.php', 'logout.php', 'daten-export.php'], true)) {
    try {
        if (function_exists('memberColumnExists') && memberColumnExists('rules_accepted_version')) {
            require_once __DIR__ . '/gamification.php';
            if (v70MemberNeedsRules($headerMember)) {
                header('Location: ' . (str_contains((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/admin/') ? '../regeln.php' : 'regeln.php'));
                exit;
            }
        }
    } catch (Throwable $ex) {
    }
}
$headerLoggedIn = $headerMember !== null;
$headerIsPanelAdmin = isPanelAdmin();
// Aktive Gruppe aus der aktuellen Datei ableiten (robust gegen $active-Werte
// der einzelnen Seiten): 'home' | 'content' | 'community' | 'account' | 'about' | 'search' | ''.
$navScript = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$navGroup = match ($navScript) {
    'index.php' => 'home',
    'ueber-mich.php' => 'about',
    'suche.php' => 'search',
    'projekte.php', 'artikel.php', 'artikel-detail.php', 'news.php', 'streams.php',
    'quiz.php', 'events.php', 'faq.php' => 'content',
    'wall.php', 'forum.php', 'forum-kategorie.php', 'forum-thema.php', 'forum-suche.php', 'mitglieder.php', 'profil.php', 'freunde.php', 'shoutbox.php',
    'punkte.php', 'squad.php', 'squad-suche.php', 'squads.php', 'squad-detail.php',
    'gaestebuch.php', 'feedback.php', 'nachrichten.php', 'neuigkeiten.php',
    'clips.php', 'melden.php', 'shop.php', 'pets.php', 'rad.php', 'games.php', 'badges.php',
    'umfragen.php', 'wettbewerbe.php', 'neu.php', 'regeln.php' => 'community',
    'mein-profil.php', 'profil-bearbeiten.php', 'login.php', 'registrieren.php',
    'passwort-vergessen.php', 'passwort-zuruecksetzen.php', 'email-bestaetigen.php', 'notifications.php' => 'account',
    default => '',
};
?>
<!DOCTYPE html>
<html lang="de" class="<?php echo e(themeClass()); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo e($title); ?></title>
<?php echo seoHeadTags($title, $description, $seoOgType ?? 'website', $seoJsonLd ?? ''); ?>
<link rel="stylesheet" href="<?php echo e(themeCssUrl('frontend')); ?>">
<?php if ($headerLoggedIn): ?><link rel="stylesheet" href="<?php echo e(asset('assets/css/chatbar.css')); ?>"><?php endif; ?>
<?php // v7.8: Seiten-spezifisches CSS (z. B. wall.css nur auf der Wall) — die Seite setzt $pageCss vor dem Include, Cache-Busting über asset(). ?>
<?php foreach ((array) ($pageCss ?? []) as $pageCssFile): ?><link rel="stylesheet" href="<?php echo e(asset((string) $pageCssFile)); ?>"><?php endforeach; ?>
<?php
// v7.3: Emoji-Pack aus dem Shop — Flag für assets/js/emoji-picker.js.
if ($headerMember !== null) {
    try {
        require_once __DIR__ . '/gamification.php';
        if (v70ShopDisplay((int) $headerMember['id'])['emoji_pack']) {
            echo '<script>window.R2510_EMOJI_PACK = true;</script>' . "\n";
        }
    } catch (Throwable $ex) {
    }
}
// v7.4: Das SEO-Plugin (v7.3) liefert keine Meta-Tags mehr — die Core-
// Funktion seoHeadTags() oben deckt Description, Canonical, Robots,
// Open Graph und Twitter Cards ab (keine doppelten Tags). Das Plugin
// bleibt als Extra bestehen, seine Sitemap-/Robots-Helfer sind in
// includes/seo.php übernommen.
?>
<?php echo customCssHtml(); ?>
</head>
<body>
<header class="site-header">
  <div class="container header-inner">
    <a class="logo" href="index.php"><span class="logo-mark">&lt;/&gt;</span> rusher<span>2510</span><span class="logo-dot">_</span></a>
    <button class="menu-toggle" id="menuToggle" aria-label="Menü öffnen" aria-expanded="false" aria-controls="mainNav">☰</button>
    <nav class="main-nav" id="mainNav" aria-label="Hauptmenü">
      <ul class="main-nav-list">
        <li class="nav-item<?php echo $navGroup === 'home' ? ' active' : ''; ?>">
          <a href="index.php">Start</a>
        </li>
        <li class="nav-item nav-group<?php echo $navGroup === 'content' ? ' active' : ''; ?>">
          <button type="button" class="nav-group-btn" aria-expanded="false" aria-haspopup="true" aria-controls="navSubInhalte">Inhalte <span class="nav-caret" aria-hidden="true">▾</span></button>
          <ul class="nav-sub" id="navSubInhalte">
            <li><a href="projekte.php"<?php echo $navScript === 'projekte.php' ? ' class="active"' : ''; ?>>Projekte</a></li>
            <li><a href="artikel.php"<?php echo in_array($navScript, ['artikel.php', 'artikel-detail.php'], true) ? ' class="active"' : ''; ?>>Artikel</a></li>
            <li><a href="news.php"<?php echo $navScript === 'news.php' ? ' class="active"' : ''; ?>>News</a></li>
            <li><a href="streams.php"<?php echo $navScript === 'streams.php' ? ' class="active"' : ''; ?>>Streams</a></li>
            <li><a href="quiz.php"<?php echo $navScript === 'quiz.php' ? ' class="active"' : ''; ?>>Quiz</a></li>
            <li><a href="events.php"<?php echo $navScript === 'events.php' ? ' class="active"' : ''; ?>>Events</a></li>
            <li><a href="faq.php"<?php echo $navScript === 'faq.php' ? ' class="active"' : ''; ?>>FAQ</a></li>
          </ul>
        </li>
        <?php if ($headerLoggedIn): ?>
        <li class="nav-item nav-group<?php echo $navGroup === 'community' ? ' active' : ''; ?>">
          <button type="button" class="nav-group-btn" aria-expanded="false" aria-haspopup="true" aria-controls="navSubCommunity">Community <span class="nav-caret" aria-hidden="true">▾</span></button>
          <ul class="nav-sub" id="navSubCommunity">
            <li><a href="wall.php"<?php echo $navScript === 'wall.php' ? ' class="active"' : ''; ?>>Wall</a></li>
            <li><a href="forum.php"<?php echo in_array($navScript, ['forum.php', 'forum-kategorie.php', 'forum-thema.php', 'forum-suche.php'], true) ? ' class="active"' : ''; ?>>Forum</a></li>
            <li><a href="mitglieder.php"<?php echo $navScript === 'mitglieder.php' ? ' class="active"' : ''; ?>>Mitglieder</a></li>
            <li><a href="shoutbox.php"<?php echo $navScript === 'shoutbox.php' ? ' class="active"' : ''; ?>>Shoutbox</a></li>
            <li><a href="freunde.php"<?php echo $navScript === 'freunde.php' ? ' class="active"' : ''; ?>>Freunde</a></li>
            <li><a href="squad.php"<?php echo $navScript === 'squad.php' ? ' class="active"' : ''; ?>>Squad</a></li>
            <li><a href="squad-suche.php"<?php echo $navScript === 'squad-suche.php' ? ' class="active"' : ''; ?>>Squad-Suche</a></li>
            <li><a href="squads.php"<?php echo in_array($navScript, ['squads.php', 'squad-detail.php'], true) ? ' class="active"' : ''; ?>>Squads</a></li>
            <li><a href="nachrichten.php"<?php echo $navScript === 'nachrichten.php' ? ' class="active"' : ''; ?>>Nachrichten<?php $hdrUnreadMsg = unreadMessageCount((int) $headerMember['id']); if ($hdrUnreadMsg > 0): ?> (<?php echo $hdrUnreadMsg; ?> neu)<?php endif; ?></a></li>
            <li><a href="neuigkeiten.php"<?php echo $navScript === 'neuigkeiten.php' ? ' class="active"' : ''; ?>>Was ist neu</a></li>
            <li><a href="punkte.php"<?php echo $navScript === 'punkte.php' ? ' class="active"' : ''; ?>>Top-Punkte</a></li>
            <li><a href="gaestebuch.php"<?php echo $navScript === 'gaestebuch.php' ? ' class="active"' : ''; ?>>Gästebuch</a></li>
            <li><a href="feedback.php"<?php echo $navScript === 'feedback.php' ? ' class="active"' : ''; ?>>Feedback</a></li>
            <li><a href="apk.php"<?php echo in_array($navScript, ['apk.php', 'apk-detail.php', 'apk-hochladen.php'], true) ? ' class="active"' : ''; ?>>APK-Downloads</a></li>
            <li><a href="clips.php"<?php echo $navScript === 'clips.php' ? ' class="active"' : ''; ?>>Clips</a></li>
            <li><a href="shop.php"<?php echo $navScript === 'shop.php' ? ' class="active"' : ''; ?>>Punkte-Shop</a></li>
            <li><a href="pets.php"<?php echo $navScript === 'pets.php' ? ' class="active"' : ''; ?>>Haustiere</a></li>
            <li><a href="rad.php"<?php echo $navScript === 'rad.php' ? ' class="active"' : ''; ?>>Glücksrad</a></li>
            <li><a href="games.php"<?php echo $navScript === 'games.php' ? ' class="active"' : ''; ?>>Mini-Spiele</a></li>
            <li><a href="badges.php"<?php echo $navScript === 'badges.php' ? ' class="active"' : ''; ?>>Badges</a></li>
            <li><a href="umfragen.php"<?php echo $navScript === 'umfragen.php' ? ' class="active"' : ''; ?>>Umfragen</a></li>
            <li><a href="wettbewerbe.php"<?php echo $navScript === 'wettbewerbe.php' ? ' class="active"' : ''; ?>>Wettbewerbe</a></li>
            <?php if (isPluginActive('adventskalender')): ?><li><a href="advent.php"<?php echo $navScript === 'advent.php' ? ' class="active"' : ''; ?>>Adventskalender</a></li><?php endif; ?>
            <?php if (isPluginActive('frage-des-tages')): ?><li><a href="frage.php"<?php echo $navScript === 'frage.php' ? ' class="active"' : ''; ?>>Frage des Tages</a></li><?php endif; ?>
            <?php if (isPluginActive('tickets')): ?><li><a href="tickets.php"<?php echo $navScript === 'tickets.php' ? ' class="active"' : ''; ?>>Tickets</a></li><?php endif; ?>
            <?php if (isPluginActive('quiz-editor')): ?><li><a href="quiz-erstellen.php"<?php echo $navScript === 'quiz-erstellen.php' ? ' class="active"' : ''; ?>>Mitglieder-Quizze</a></li><?php endif; ?>
            <?php if (isPluginActive('wochen-statistik')): ?><li><a href="wochenstatistik.php"<?php echo $navScript === 'wochenstatistik.php' ? ' class="active"' : ''; ?>>Wochenstatistik</a></li><?php endif; ?>
            <li><a href="neu.php"<?php echo $navScript === 'neu.php' ? ' class="active"' : ''; ?>>Was ist neu?</a></li>
          </ul>
        </li>
        <?php endif; ?>
        <li class="nav-item<?php echo $navGroup === 'about' ? ' active' : ''; ?>">
          <a href="ueber-mich.php">Über mich</a>
        </li>
        <li class="nav-item<?php echo $navGroup === 'search' ? ' active' : ''; ?>">
          <a href="suche.php" aria-label="Suche">⌕ Suche</a>
        </li>
        <?php if ($headerLoggedIn): ?>
        <li class="nav-item nav-group<?php echo $navGroup === 'account' ? ' active' : ''; ?>">
          <button type="button" class="nav-group-btn" aria-expanded="false" aria-haspopup="true" aria-controls="navSubAccount">Mein Bereich <span class="nav-caret" aria-hidden="true">▾</span></button>
          <ul class="nav-sub" id="navSubAccount">
            <li><a href="mein-profil.php"<?php echo $navScript === 'mein-profil.php' ? ' class="active"' : ''; ?>>Mein Profil</a></li>
            <li><a href="notifications.php"<?php echo $navScript === 'notifications.php' ? ' class="active"' : ''; ?>>Benachrichtigungen</a></li>
            <li><a href="nachrichten.php"<?php echo $navScript === 'nachrichten.php' ? ' class="active"' : ''; ?>>Nachrichten</a></li>
            <li><a href="neuigkeiten.php"<?php echo $navScript === 'neuigkeiten.php' ? ' class="active"' : ''; ?>>Was ist neu</a></li>
            <li><a href="mein-profil.php#merkliste">Favoriten</a></li>
            <li><a href="wall.php?gemerkt=1">Gemerkte Beiträge</a></li>
            <li><a href="regeln.php">Regeln</a></li>
            <li><a href="daten-export.php">Meine Daten exportieren (JSON)</a></li>
            <li><a href="profil-bearbeiten.php"<?php echo $navScript === 'profil-bearbeiten.php' ? ' class="active"' : ''; ?>>Profil bearbeiten</a></li>
            <li><a href="logout.php">Logout (<?php echo e($headerMember['username']); ?>)</a></li>
          </ul>
        </li>
        <?php else: ?>
        <li class="nav-item">
          <a href="login.php" class="nav-login">Login</a>
        </li>
        <li class="nav-item">
          <a href="registrieren.php">Registrieren</a>
        </li>
        <?php endif; ?>
        <?php if ($headerIsPanelAdmin): ?>
        <li class="nav-item">
          <a href="admin/" class="nav-admin">Admin</a>
        </li>
        <?php endif; ?>
      </ul>
    </nav>
    <?php if ($headerLoggedIn): ?>
    <?php $headerUnread = unreadNotificationCount((int) $headerMember['id']); $headerNotes = getNotifications((int) $headerMember['id'], 5); ?>
    <div class="notif-bell-wrap">
      <button class="notif-bell" id="notifBell" type="button" aria-label="Benachrichtigungen" aria-expanded="false" aria-controls="notifDropdown" title="Benachrichtigungen">🔔<?php if ($headerUnread > 0): ?><span class="notif-count" id="notifCount"><?php echo $headerUnread; ?></span><?php endif; ?></button>
      <div class="notif-dropdown" id="notifDropdown" hidden>
        <div class="notif-dropdown-head"><strong>Benachrichtigungen</strong> <a href="notifications.php">Alle ansehen →</a></div>
        <?php if ($headerNotes === []): ?>
          <p class="muted small notif-empty">Keine Benachrichtigungen.</p>
        <?php else: ?>
          <ul class="notif-list">
            <?php foreach ($headerNotes as $n): ?>
            <li class="<?php echo (int) $n['is_read'] === 0 ? 'notif-unread' : ''; ?>"><a href="<?php echo e((string) $n['link']); ?>"><?php echo e((string) $n['message']); ?></a><br><span class="muted small"><?php echo e(formatDate((string) $n['created_at'])); ?></span></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <form method="post" action="notifications.php" class="notif-mark-all">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="alle_gelesen">
          <button class="btn btn-small btn-ghost" type="submit">Alle als gelesen markieren</button>
        </form>
      </div>
    </div>
    <?php endif; ?>
    <span class="status-pill">● ONLINE</span>
  </div>
</header>
<?php echo announcementBannerHtml(activeAnnouncement($headerLoggedIn)); ?>
<main>
