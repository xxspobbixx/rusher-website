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
require_once __DIR__ . '/menu.php'; // v7.9: Menü-Manager (DB-Menü mit Fallback).
require_once __DIR__ . '/ip_guard.php'; // v9.0.0: Länder-/VPN-Sperre (Standard AUS).
require_once __DIR__ . '/profile_settings.php'; // v10.1.0
ipGuardCheck();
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
// v11.0.0: Lazy-Checks ohne Cron (Stream-Erinnerungen, Geburtstag).
if ($headerMember !== null && is_file(__DIR__ . '/v11.php')) {
    try { require_once __DIR__ . '/v11.php'; v11LazyChecks((int) $headerMember['id']); } catch (Throwable $ex) {}
}
// v10.2.1: Logo-Klick — Mitglieder direkt zur Wall, Gäste zur Startseite.
$logoHref = $headerLoggedIn ? 'wall.php' : 'index.php';
$logoLabel = $headerLoggedIn ? t('nav.to_wall') : t('nav.to_home');
$headerIsPanelAdmin = isPanelAdmin();
// v8.0: Farbmodus (auto/light/dark). Mitgliedswert (members.color_mode,
// Spalte darf noch fehlen) schlägt das Cookie; Cookie wird bei Bedarf
// auf den Mitgliedswert synchronisiert (anderes Gerät / Login).
$colorModeMemberPref = memberColorMode($headerMember);
$colorModePref = currentColorModePreference($headerMember);
if ($colorModeMemberPref !== null
    && normalizeColorMode($_COOKIE[colorModeCookieName()] ?? null) !== $colorModeMemberPref) {
    setColorModeCookie($colorModeMemberPref);
}
// Aktive Gruppe aus der aktuellen Datei ableiten (robust gegen $active-Werte
// der einzelnen Seiten): 'home' | 'content' | 'community' | 'account' | 'about' | 'search' | ''.
$navScript = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
// v8.4.0: Weihnachts-Theme modernisiert — christmas.css/JS, Girlande,
// Merry-Christmas-Schriftzug und Santa-Hat nur bei aktivem Theme.
$isChristmas = activeThemeSlug() === 'weihnachten';
$navGroup = match ($navScript) {
    'index.php' => 'home',
    'ueber-mich.php' => 'about',
    'suche.php' => 'search',
    'projekte.php', 'artikel.php', 'artikel-detail.php', 'news.php', 'streams.php',
    'quiz.php', 'events.php', 'faq.php', 'store.php' => 'content',
    'wall.php', 'forum.php', 'forum-kategorie.php', 'forum-thema.php', 'forum-suche.php', 'mitglieder.php', 'profil.php', 'freunde.php', 'chat.php',
    'punkte.php', 'squad.php', 'gruppen.php', 'gruppe.php', 'lesezeichen.php',
    'gaestebuch.php', 'feedback.php', 'neuigkeiten.php',
    'clips.php', 'melden.php', 'shop.php', 'pets.php', 'rad.php', 'games.php', 'badges.php',
    'umfragen.php', 'wettbewerbe.php', 'neu.php', 'regeln.php' => 'community',
    'mein-profil.php', 'profil-bearbeiten.php', 'einstellungen.php', 'login.php', 'registrieren.php',
    'passwort-vergessen.php', 'passwort-zuruecksetzen.php', 'email-bestaetigen.php', 'notifications.php' => 'account',
    default => '',
};
i18nStartBuffer();
?>
<!DOCTYPE html>
<html lang="<?php echo e(currentLang()); ?>" class="<?php echo e(themeClass()); ?>" data-color-mode="light" data-color-mode-pref="<?php echo e($colorModePref); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="light dark">
<?php // v8.0: Farbmodus VOR dem CSS setzen (kein Hell-Blitz im Dark Mode). ?>
<?php echo colorModeHeadScript($colorModeMemberPref); ?>
<title><?php echo e($title); ?></title>
<?php echo seoHeadTags($title, $description, $seoOgType ?? 'website', $seoJsonLd ?? ''); ?>
<link rel="stylesheet" href="<?php echo e(themeCssUrl('frontend')); ?>">
<?php // v8.1: Chat-Leiste (chatbar.css) nur für Mitglieder; chat.css lädt chat.php über $pageCss. ?>
<?php if ($headerLoggedIn): ?><link rel="stylesheet" href="<?php echo e(asset('assets/css/chatbar.css')); ?>"><?php endif; ?>
<?php // v7.8: Seiten-spezifisches CSS (z. B. wall.css nur auf der Wall) — die Seite setzt $pageCss vor dem Include, Cache-Busting über asset(). ?>
<?php foreach ((array) ($pageCss ?? []) as $pageCssFile): ?><link rel="stylesheet" href="<?php echo e(asset((string) $pageCssFile)); ?>"><?php endforeach; ?>
<?php // v8.0: Einheitliches Design-System + Dark-Palette — bewusst NACH Theme- und Seiten-CSS, damit Buttons/Karten/Felder überall gleich aussehen; Admin-Custom-CSS (customCssHtml) gewinnt weiterhin. ?>
<link rel="stylesheet" href="<?php echo e(asset('assets/css/design.css')); ?>">
<?php if ($isChristmas): ?><link rel="stylesheet" href="<?php echo e(asset('assets/css/christmas.css')); ?>"><?php endif; ?>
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
<?php $pref101=$headerMember?profileSettingsGet((int)$headerMember['id']):profileSettingsDefaults(); $bodyClass101=trim(($bodyClass??'').' font-'.$pref101['font_size'].(!empty($pref101['reduce_motion'])?' reduce-motion':'').(!empty($pref101['high_contrast'])?' high-contrast':'').(!empty($pref101['underline_links'])?' underline-links':'')); ?>
<body class="<?=e($bodyClass101)?>" data-autoplay-videos="<?=!empty($pref101['autoplay_videos'])?'1':'0'?>" data-autoplay-clips="<?=!empty($pref101['autoplay_clips'])?'1':'0'?>" data-media-quality="<?=e($pref101['media_quality'])?>" data-data-saver="<?=!empty($pref101['data_saver'])?'1':'0'?>">
<header class="site-header">
  <?php if ($isChristmas): ?><div class="xmas-garland" aria-hidden="true"><?php for ($xmasBulb = 0; $xmasBulb < 36; $xmasBulb++): ?><i style="left:<?php echo round($xmasBulb * 2.78, 2); ?>%"></i><?php endfor; ?></div><?php endif; ?>
  <div class="container header-inner">
    <a class="logo" href="<?php echo e($logoHref); ?>" aria-label="<?php echo e($logoLabel); ?>" title="<?php echo e($logoLabel); ?>"><span class="logo-mark">&lt;/&gt;<?php if ($isChristmas): ?><span class="xmas-santa-hat" aria-hidden="true"></span><?php endif; ?></span> <span class="logo-name">rusher<span>2510</span><span class="logo-dot">_</span></span><?php if ($isChristmas): ?> <span class="xmas-merry-small">Merry Christmas</span><?php endif; ?></a>
    <button class="menu-toggle" id="menuToggle" aria-label="<?php echo e(t('nav.open_menu')); ?>" aria-expanded="false" aria-controls="mobileMenu">☰</button>
    <?php
    // v7.9: Navigation aus dem Menü-Manager (admin/menue-manager.php).
    $menuGrouped = menuVisibleGrouped($headerLoggedIn, $headerIsPanelAdmin);
    $menuTop = $menuGrouped['top'] ?? [];
    $menuTopBefore = array_values(array_filter($menuTop, static fn(array $i): bool => (string) $i['item_key'] === 'start'));
    $menuTopAfter = array_values(array_filter($menuTop, static fn(array $i): bool => (string) $i['item_key'] !== 'start'));
    $menuDropdowns = ['inhalte' => t('nav.content'), 'community' => t('nav.community'), 'mein-bereich' => t('nav.my_area'), 'konto' => t('nav.account')];
    $menuItemHtml = static function (array $item) use ($navScript, $headerMember): string {
        $label = i18nMenuLabel($item);
        if ((string) $item['item_key'] === 'logout' && $headerMember !== null) {
            $label .= ' (' . (string) $headerMember['username'] . ')';
        }
        if (((string) $item['item_key'] === 'chat' || (string) $item['url'] === 'chat.php') && $headerMember !== null) {
            $unread = unreadMessageCount((int) $headerMember['id']);
            if ($unread > 0) { $label .= ' (' . $unread . ' ' . t('nav.new') . ')'; }
        }
        if ((string) $item['item_key'] === 'suche') { $label = '⌕ ' . $label; }
        $activeCls = $navScript === basename(strtok((string) $item['url'], '?#')) ? ' class="active"' : '';
        $target = !empty($item['new_tab']) ? ' target="_blank" rel="noopener"' : '';
        return '<a href="' . e((string) $item['url']) . '"' . $activeCls . $target . '>' . e($label) . '</a>';
    };
    ?>
    <nav class="main-nav" id="mainNav" aria-label="<?php echo e(t('nav.main_menu')); ?>">
      <ul class="main-nav-list">
        <?php foreach ($menuTopBefore as $item): ?>
        <li class="nav-item<?php echo $navGroup === 'home' ? ' active' : ''; ?>"><?php echo $menuItemHtml($item); ?></li>
        <?php endforeach; ?>
        <?php foreach ($menuDropdowns as $groupKey => $groupLabel): ?>
          <?php if (empty($menuGrouped[$groupKey])) { continue; } ?>
          <?php if ($groupKey === 'konto'): ?>
            <?php foreach ($menuGrouped[$groupKey] as $item): ?>
        <li class="nav-item"><?php echo $menuItemHtml($item); ?></li>
            <?php endforeach; ?>
          <?php else: ?>
        <li class="nav-item nav-group">
          <button type="button" class="nav-group-btn" aria-expanded="false" aria-haspopup="true" aria-controls="navSub<?php echo e($groupKey); ?>"><?php echo e($groupLabel); ?> <span class="nav-caret" aria-hidden="true">▾</span></button>
          <ul class="nav-sub" id="navSub<?php echo e($groupKey); ?>">
            <?php foreach ($menuGrouped[$groupKey] as $item): ?>
            <li><?php echo $menuItemHtml($item); ?></li>
            <?php endforeach; ?>
          </ul>
        </li>
          <?php endif; ?>
        <?php endforeach; ?>
        <?php foreach ($menuTopAfter as $item): ?>
        <li class="nav-item"><?php echo $menuItemHtml($item); ?></li>
        <?php endforeach; ?>
      </ul>
    </nav>
    <?php // v8.0: Farbmodus-Umschalter (Automatisch -> Hell -> Dunkel). Gäste + Mitglieder; JS (app.js) schaltet sofort um und speichert per fetch, ohne JS postet das Formular an farbe-modus.php und lädt neu. ?>
    <form class="color-mode-form" method="post" action="farbe-modus.php">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="mode" id="colorModeNext" value="<?php echo e(nextColorMode($colorModePref)); ?>">
      <input type="hidden" name="return" value="<?php echo e($navScript !== '' ? $navScript : 'index.php'); ?>">
      <button type="submit" class="color-mode-toggle" id="colorModeToggle" data-color-mode-pref="<?php echo e($colorModePref); ?>" aria-label="Farbmodus: <?php echo e(colorModeLabel($colorModePref)); ?>. Klicken zum Wechseln" title="Farbmodus: <?php echo e(colorModeLabel($colorModePref)); ?> (klicken zum Wechseln)"><span id="colorModeIcon" aria-hidden="true"><?php echo e(colorModeIcon($colorModePref)); ?></span></button>
    </form>
    <?php if ($headerLoggedIn): ?>
    <?php $headerUnread = unreadNotificationGroupCount((int) $headerMember['id']); $headerNotes = getGroupedNotifications((int) $headerMember['id'], 5); ?>
    <div class="notif-bell-wrap">
      <button class="notif-bell" id="notifBell" type="button" aria-label="<?php echo e(t('notif.title')); ?>" aria-expanded="false" aria-controls="notifDropdown" title="<?php echo e(t('notif.title')); ?>">🔔<?php if ($headerUnread > 0): ?><span class="notif-count" id="notifCount"><?php echo $headerUnread; ?></span><?php endif; ?></button>
      <div class="notif-dropdown" id="notifDropdown" hidden>
        <div class="notif-dropdown-head"><strong><?php echo e(t('notif.title')); ?></strong> <a href="notifications.php"><?php echo e(t('notif.view_all')); ?></a></div>
        <?php if ($headerNotes === []): ?>
          <p class="muted small notif-empty"><?php echo e(t('notif.none')); ?></p>
        <?php else: ?>
          <ul class="notif-list">
            <?php foreach ($headerNotes as $n): ?>
            <li class="<?php echo (int) $n['is_read'] === 0 ? 'notif-unread' : ''; ?>"><a href="<?php echo e((string) $n['link']); ?>"><?php echo e((string) ($n['summary'] ?? $n['message'])); ?><?php if ((int) ($n['count'] ?? 1) > 1): ?> <span class="notif-group-count"><?php echo (int) $n['count']; ?>×</span><?php endif; ?></a><br><span class="muted small"><?php echo e(formatDate((string) $n['created_at'])); ?></span></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <form method="post" action="notifications.php" class="notif-mark-all">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="alle_gelesen">
          <button class="btn btn-small btn-ghost" type="submit"><?php echo e(t('notif.mark_all_read')); ?></button>
        </form>
      </div>
    </div>
    <?php endif; ?>
    <?php echo i18nSwitcherHtml(); ?>
    <span class="status-pill">● <?php echo e(t('nav.online')); ?></span>
  </div>

</header><?php if (!empty($_SESSION['demo_member'])): ?><div style="background:#7c3aed;color:#fff;text-align:center;padding:8px"><?php echo e(t('demo.member_banner')); ?></div><?php endif; ?>
<?php
// v7.9: Mobiles Menü neu — statt langer Liste ein kompaktes Overlay
// mit Suche, Schnellzugriffen und Icon-Kacheln in Gruppen (kein
// endloses Scrollen mehr). Sichtbarkeit exakt wie bisher: Community
// und Mein Bereich nur für eingeloggte Mitglieder (serverseitig),
// Admin-Link nur für Panel-Admins. Desktop-Navigation unverändert.
// v7.9.1: Overlay steht bewusst AUSSERHALB von <header> — dessen
// backdrop-filter macht den Header sonst zum Bezugsrahmen fuer
// position:fixed, das Overlay waere nur headerhoch und der Rest
// laege transparent ueber der Seite (live gemeldeter Fehler).
$mobileShortcuts = [
    ['index.php', t('nav.home'), '🏠'],
    ['store.php', 'Store', '🛍️'],
];
if ($headerLoggedIn) {
    $mobileShortcuts = [
        ['wall.php', 'Wall', '🧱'],
        ['forum.php', 'Forum', '💬'],
        ['chat.php', 'Chat', '💬'],
        ['store.php', 'Store', '🛍️'],
        ['mein-profil.php', t('menu.profil'), '👤'],
    ];
} else {
    $mobileShortcuts[] = ['streams.php', 'Streams', '🎥'];
    $mobileShortcuts[] = ['events.php', 'Events', '📅'];
    $mobileShortcuts[] = ['login.php', t('common.login'), '🔑'];
}
// Gruppen aus dem Menü-Manager (gleiche Quelle wie Desktop/Footer).
$mobileGroups = [];
foreach (['inhalte' => t('nav.content'), 'community' => t('nav.community'), 'mein-bereich' => t('nav.my_area'), 'konto' => t('nav.account')] as $groupKey => $groupLabel) {
    if (!empty($menuGrouped[$groupKey])) {
        $mobileGroups[$groupLabel] = array_map(
            static fn(array $i): array => [(string) $i['url'], i18nMenuLabel($i) . ((string) $i['item_key'] === 'logout' && $headerMember !== null ? ' (' . (string) $headerMember['username'] . ')' : ''), (string) ($i['icon'] !== '' ? $i['icon'] : '•')],
            $menuGrouped[$groupKey]
        );
    }
}
$mobileAdminItems = array_values(array_filter($menuGrouped['top'] ?? [], static fn(array $i): bool => (string) $i['visibility'] === 'admin'));
if ($mobileAdminItems !== []) {
    $mobileGroups['Admin'] = array_map(static fn(array $i): array => [(string) $i['url'], i18nMenuLabel($i), (string) ($i['icon'] !== '' ? $i['icon'] : '⚙️')], $mobileAdminItems);
}
// Schnellzugriffe nur zeigen, wenn der Punkt im Menü aktiv + sichtbar ist.
$mobileVisibleUrls = [];
foreach ($menuGrouped as $groupItems) {
    foreach ($groupItems as $i) { $mobileVisibleUrls[(string) $i['url']] = true; }
}
$mobileShortcuts = array_values(array_filter($mobileShortcuts, static fn(array $sc): bool => isset($mobileVisibleUrls[$sc[0]])));
$mobileUnreadMsg = $headerLoggedIn ? unreadMessageCount((int) $headerMember['id']) : 0;
$mobileUnreadNotes = $headerLoggedIn ? unreadNotificationGroupCount((int) $headerMember['id']) : 0;
?>
<div class="mobile-menu" id="mobileMenu" hidden role="dialog" aria-modal="true" aria-label="<?php echo e(t('nav.menu')); ?>">
  <div class="mobile-menu-head">
    <span class="mobile-menu-title"><?php echo e(t('nav.menu')); ?></span><?php echo i18nSwitcherHtml(); ?>
    <button type="button" class="mobile-menu-close" id="mobileMenuClose" aria-label="<?php echo e(t('nav.close_menu')); ?>">✕</button>
  </div>
  <?php if ($headerLoggedIn): // v10.3.5: Ein kompaktes Suchfeld, nur Mitglieder. ?>
  <form class="mobile-menu-search" action="suche.php" method="get" role="search">
    <input type="search" name="q" placeholder="<?php echo e(t('search.placeholder')); ?>" aria-label="<?php echo e(t('search.title')); ?>" autocomplete="off">
    <button class="mobile-menu-search-btn" type="submit" aria-label="<?php echo e(t('search.button')); ?>" title="<?php echo e(t('search.button')); ?>">⌕</button>
  </form>
  <?php endif; ?>
  <nav class="mobile-menu-body" aria-label="<?php echo e(t('nav.mobile_menu')); ?>">
    <div class="mobile-shortcuts" data-menu-section>
      <?php foreach ($mobileShortcuts as [$href, $label, $icon]): ?>
      <a class="mobile-tile mobile-tile-shortcut<?php echo $navScript === basename($href) ? ' active' : ''; ?>" href="<?php echo e($href); ?>" data-menu-label="<?php echo e(mb_strtolower($label)); ?>">
        <span class="mobile-tile-icon" aria-hidden="true"><?php echo e($icon); ?></span>
        <span class="mobile-tile-label"><?php echo e($label); ?></span>
        <?php if ($href === 'chat.php' && $mobileUnreadMsg > 0): ?><span class="mobile-tile-badge"><?php echo $mobileUnreadMsg; ?></span><?php endif; ?>
      </a>
      <?php endforeach; ?>
    </div>
    <?php foreach ($mobileGroups as $groupName => $items): ?>
    <section class="mobile-menu-group" data-menu-section>
      <button type="button" class="mobile-menu-group-btn" aria-expanded="true">
        <span><?php echo e($groupName); ?></span><span class="nav-caret" aria-hidden="true">▾</span>
      </button>
      <div class="mobile-tile-grid">
        <?php foreach ($items as [$href, $label, $icon]): ?>
        <a class="mobile-tile<?php echo $navScript === basename(strtok($href, '?#')) ? ' active' : ''; ?>" href="<?php echo e($href); ?>" data-menu-label="<?php echo e(mb_strtolower($label . ' ' . $groupName)); ?>">
          <span class="mobile-tile-icon" aria-hidden="true"><?php echo e($icon); ?></span>
          <span class="mobile-tile-label"><?php echo e($label); ?></span>
          <?php if ($href === 'chat.php' && $mobileUnreadMsg > 0): ?><span class="mobile-tile-badge"><?php echo $mobileUnreadMsg; ?></span><?php endif; ?>
          <?php if ($href === 'notifications.php' && $mobileUnreadNotes > 0): ?><span class="mobile-tile-badge"><?php echo $mobileUnreadNotes; ?></span><?php endif; ?>
        </a>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endforeach; ?>
  </nav>
</div>
<?php echo announcementBannerHtml(activeAnnouncement($headerLoggedIn)); ?>
<main>
