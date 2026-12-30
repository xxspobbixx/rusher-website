<?php
// v5: Gemeinsames Admin-Layout — Sidebar (gruppiert, mit Suche + Badges),
// Topbar (Titel, Breadcrumb, "Seite ansehen", Admin, Logout) und
// Seitenkopf (Titel + Aktions-Button). Jede Admin-Seite ruft
// admin_page_start() oben und admin_page_end() unten auf.
// Erwartet: $pdo über getPDO(), Session-Login (requireLogin vorher).
declare(strict_types=1);
require_once __DIR__ . '/update_notice.php'; // v8.9.2: Update-Hinweise

/** Gruppierte Navigation: [Gruppe => [key => [href, Label, Icon]]]. */
function adminNavGroups(): array
{
    return [
        'Übersicht' => [
            'dashboard' => ['index.php', 'Dashboard', '⌂'],
        ],
        'Inhalte' => [
            'artikel'    => ['artikel.php', 'Artikel', '✎'],
            'projekte'   => ['projekte.php', 'Projekte', '◆'],
            'news'       => ['news.php', 'News', '▤'],
            'quiz'       => ['quiz.php', 'Quiz', '?'],
            'faq'        => ['faq.php', 'FAQ', '≡'],
            'events'     => ['events.php', 'Events', '▣'],
            'stories'    => ['stories.php', 'Stories', '◐'],
            'feeds'      => ['feeds.php', 'Feeds', '↻'],
            'links'      => ['links.php', 'Links', '↗'],
            // v7.4.2: Kontaktanfragen aus dem öffentlichen Kontaktformular.
            'kontakt'    => ['kontakt.php', 'Kontaktanfragen', '✉'],
        ],
        'Community' => [
            'mitglieder' => ['mitglieder.php', 'Mitglieder', '◉'],
            // v7.4.2: Einsprüche gegen Sperren (öffentliches Formular).
            'einsprueche' => ['einsprueche.php', 'Einsprüche', '⚖'],
            'wall'       => ['wall.php', 'Wall', '▦'],
            'forum'      => ['forum.php', 'Forum', '☰'],
            'partner'    => ['partner.php', 'Partner', '🤝'],
            'feedback'   => ['feedback.php', 'Feedback', '♥'],
            'clips'      => ['clips.php', 'Clips', '▶'],
            'apk'        => ['apk.php', 'APK-Downloads', '⬇'],
            // v7.9: Store / Downloads + Menü-Manager.
            'store'      => ['store.php', 'Store / Downloads', '🛍'],
            'menue-manager' => ['menue-manager.php', 'Menü-Manager', '☰'],
            'squad'      => ['squad.php', 'Team & Gruppen', '⬢'],
            'gaestebuch' => ['gaestebuch.php', 'Gästebuch', '✉'],
            'moderation' => ['moderation.php', 'Moderation', '⚑'],
            'meldungen'  => ['meldungen.php', 'Meldungen', '⚐'],
            'ankuendigungen' => ['ankuendigungen.php', 'Ankündigungen', '📣'],
            'punkte'     => ['punkte.php', 'Punkte & Level', '★'],
            // v7.0: Shop, Umfragen, Wettbewerbe, Changelog.
            'shop'       => ['shop.php', 'Punkte-Shop', '🛍'],
            'badges'     => ['badges.php', 'Badges', '🏅'], // v8.7.0
            'umfragen'   => ['umfragen.php', 'Umfragen', '📊'],
            'wettbewerbe' => ['wettbewerbe.php', 'Wettbewerbe', '🏆'],
            'changelog'  => ['changelog.php', 'Changelog', '📰'],
            'export'     => ['export.php', 'Export & Backup', '⇩'],
            'backups'    => ['backups.php', 'Backups', '💾'], // v9.0.0
            'mail'       => ['mail.php', 'E-Mail & SMTP', '✉'], // v9.0.0
            // v8.1.0: Neues Chat-System — Räume legt nur der Panel-Admin an.
            'chat-raeume' => ['chat-raeume.php', 'Chat-Räume', '💬'],
            'newsletter' => ['newsletter.php', 'Newsletter', '✉︎'],
            'links-sicherheit' => ['links-sicherheit.php', 'Link-Sicherheit', '⛓'],
            'email-sperrliste' => ['email-sperrliste.php', 'E-Mail-Sperrliste', '⊘'],
            'ip-sperren' => ['ip-sperren.php', 'IP-Sperren', '⊘'],
            'gruppen' => ['gruppen.php', 'Gruppen', '⬢'],
            'berechtigungen' => ['berechtigungen.php', 'Berechtigungen', '⚿'],
        ],
        'System' => [
            'einstellungen' => ['einstellungen.php', 'Einstellungen', '⚙'],
            // v7.4: SEO-Einstellungen (Meta-Description, Titel-Suffix, robots.txt, Sitemap).
            'seo'            => ['seo.php', 'SEO', '⌕'],
            'sprachen'       => ['sprachen.php', 'Sprachen', '🌐'], // v10.3.6
            // v6.6: Update-Manager (GitHub-Releases, Backup, Installation).
            'update'         => ['update.php', 'Update', '⇧'],
            // v6.7: Theme-Manager (nur ein Theme aktiv, Upload per ZIP).
            'themes'         => ['themes.php', 'Themes', '◈'],
            'benutzer'       => ['benutzer.php', 'Benutzer', '◍'],
            // v6.4: Sicherheit (2FA, Login-Sperren, Verlauf) + Audit-Log.
            'sicherheit'     => ['sicherheit.php', 'Sicherheit', '⚿'],
            'audit-log'      => ['audit-log.php', 'Audit-Log', '≣'],
            // v6.8: Diagnose, Feature-Schalter, Plugins, Bereinigung, Mod-Log.
            'diagnose'       => ['diagnose.php', 'Diagnose', '✓'],
            'wochenbericht'  => ['wochenbericht.php', 'Wochenbericht', '📊'], // v11.0.0
            'sicherheit-check' => ['sicherheit-check.php', 'Sicherheits-Check', '🛡️'], // v11.0.0
            'v11'            => ['v11.php', 'v11-Funktionen', '✨'], // v11.0.0
            'features'       => ['features.php', 'Features', '▣'],
            // v7.3: Plugin Manager (ersetzt die alte Plugins-Seite).
            'plugins'        => ['plugins.php', 'Plugin Manager', '🧩'],
            'demo'           => ['demo.php', 'Demo-Konten', '👀'], // v10.2.3
            'bereinigung'    => ['bereinigung.php', 'Bereinigung', '✂'],
            'modlog'         => ['modlog.php', 'Mod-Log', '≣'],
        ],
    ];
}

/** Offene Moderations-Zahlen für die Sidebar-Badges (0 = kein Badge). */
function adminNavBadges(): array
{
    static $badges = null;
    if ($badges !== null) {
        return $badges;
    }
    $badges = ['partner' => 0, 'gaestebuch' => 0, 'meldungen' => 0, 'feedback' => 0, 'moderation' => 0, 'kontakt' => 0, 'einsprueche' => 0, 'chat-raeume' => 0, 'update' => 0, 'plugins' => 0];
    try {
        $pdo = getPDO();
        $badges['gaestebuch'] = (int) $pdo->query('SELECT COUNT(*) FROM {guestbook} WHERE approved = 0')->fetchColumn();
        $badges['meldungen'] = (int) $pdo->query("SELECT COUNT(*) FROM {reports} WHERE status = 'open'")->fetchColumn();
        $badges['feedback'] = (int) $pdo->query("SELECT COUNT(*) FROM {feedback_posts} WHERE status = 'open'")->fetchColumn();
        // v7.4.2: neue Kontaktanfragen + offene Einsprüche.
        $badges['kontakt'] = (int) $pdo->query("SELECT COUNT(*) FROM {contact_messages} WHERE status = 'neu'")->fetchColumn();
        $badges['einsprueche'] = (int) $pdo->query("SELECT COUNT(*) FROM {ban_appeals} WHERE status = 'offen'")->fetchColumn();
        // v8.1.0: Offene Chat-Meldungen als Badge bei Chat-Räume.
        try { $badges['partner'] = (int) $pdo->query("SELECT COUNT(*) FROM {partner_applications} WHERE status = 'offen'")->fetchColumn(); } catch (Throwable $ex) {}
        try { $badges['chat-raeume'] = (int) $pdo->query("SELECT COUNT(*) FROM {chat_reports} WHERE status = 'open'")->fetchColumn(); } catch (Throwable $ex) {}
        // v6.5: Zentrale Moderations-Queue — Summe der offenen Einträge.
        $badges['moderation'] = $badges['gaestebuch'] + $badges['meldungen'] + $badges['feedback'] + $badges['kontakt'] + $badges['einsprueche'];
    } catch (Throwable $ex) {
        // Badges sind nur Komfort — bei fehlender Tabelle einfach ohne Badge.
    }
    try {
        $notices = updateNotices();
        $badges['update'] = $notices['website'] !== null ? 1 : 0;
        $badges['plugins'] = count($notices['plugins']);
    } catch (Throwable $ex) {
    }
    return $badges;
}

/** Gruppenname einer Nav-Seite (für Breadcrumb). */
function adminNavGroupOf(string $active): string
{
    foreach (adminNavGroups() as $group => $items) {
        if (isset($items[$active])) {
            return $group;
        }
    }
    return 'Admin';
}

/**
 * Seitenkopf ausgeben: <head>, Sidebar, Topbar, <main>.
 * $opts: 'subtitle' (kleiner Text unter dem Titel), 'actions' (HTML für
 * Aktions-Buttons oben rechts, z. B. '<a class="btn" href="…">+ Neu</a>').
 */
function admin_page_start(string $title, string $active, array $opts = []): void
{
    $subtitle = (string) ($opts['subtitle'] ?? '');
    $actions = (string) ($opts['actions'] ?? '');
    if ($active === 'dashboard') { updateNoticeForceCheckAfterLogin(); }
    $badges = adminNavBadges();
    $group = adminNavGroupOf($active);
    $adminUser = (string) ($_SESSION['admin_user'] ?? '');
    updateNoticeHandlePost();
    i18nStartBuffer(); if (function_exists('isDemoAdmin') && isDemoAdmin()) { ob_start('demoMaskHtml'); }
    ?>
<!DOCTYPE html>
<html lang="<?php echo e(currentLang()); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo e($title); ?> | Admin · rusher2510</title>
<link rel="stylesheet" href="<?php echo e(themeCssUrl('admin')); ?>">
<link rel="stylesheet" href="<?php echo e(asset('assets/css/admin-mobile.css')); ?>">
<?php echo customCssHtml(); ?>
</head>
<body class="admin-body <?php echo e(themeClass()); ?>">
<div class="admin-shell">
  <aside class="admin-sidebar" id="adminSidebar" aria-label="Admin-Navigation">
    <div class="sidebar-brand">
      <a href="index.php" class="brand-link"><span class="brand-mark">R</span><span class="brand-text"><strong>rusher2510</strong><small>Admin-Panel · v<?php echo e(SITE_VERSION); ?></small></span></a>
    </div>
    <div class="sidebar-search">
      <input type="search" id="adminNavSearch" placeholder="Menü suchen …" aria-label="Menü suchen" autocomplete="off">
    </div>
    <nav class="sidebar-nav">
      <?php foreach (adminNavGroups() as $groupName => $items): ?>
        <div class="nav-group">
          <div class="nav-group-label"><?php echo e($groupName); ?></div>
          <?php foreach ($items as $key => [$href, $label, $icon]): ?>
            <a href="<?php echo e($href); ?>" class="nav-link<?php echo $active === $key ? ' active' : ''; ?>" data-label="<?php echo e(mb_strtolower($label, 'UTF-8')); ?>">
              <span class="nav-icon" aria-hidden="true"><?php echo e($icon); ?></span>
              <span class="nav-label"><?php echo e($label); ?></span>
              <?php if (!empty($badges[$key])): ?>
                <span class="nav-badge" title="<?php echo (int) $badges[$key]; ?> offen"><?php echo (int) $badges[$key]; ?></span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-footer">
      <a href="../index.php" target="_blank" rel="noopener">↗ Website ansehen</a>
      <span class="muted small">v<?php echo e(SITE_VERSION); ?> · PHP <?php echo e(PHP_VERSION); ?></span>
    </div>
  </aside>
  <div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true"></div>

  <div class="admin-content">
    <header class="admin-topbar">
      <button type="button" class="hamburger" id="hamburger" aria-label="Menü öffnen/schließen" aria-expanded="false">☰</button>
      <div class="topbar-title">
        <nav class="breadcrumb" aria-label="Brotkrumen">Admin <span aria-hidden="true">/</span> <?php echo e($group); ?> <span aria-hidden="true">/</span> <strong><?php echo e($title); ?></strong></nav>
      </div>
      <div class="topbar-right">
        <a class="topbar-link" href="../index.php" target="_blank" rel="noopener">↗ Seite ansehen</a>
        <?php echo updateNoticeBadgeHtml(); ?>
        <span class="topbar-user" title="Angemeldet als Admin"><span class="user-dot" aria-hidden="true"></span><?php echo e($adminUser); ?></span>
        <a class="btn btn-ghost btn-small" href="logout.php">Logout</a>
      </div>
    </header>

    <?php echo announcementBannerHtml(activeAnnouncement(true)); ?>
    <main class="admin-main">
      <?php if (function_exists('isDemoAdmin') && isDemoAdmin()): ?><section class="update-notice update-notice-prominent" role="status"><div class="update-notice-main"><strong>👀 Demo-Modus — nur ansehen</strong><span>Änderungen, Export und Backup sind deaktiviert. Sensible Daten sind maskiert.</span></div></section><?php endif; ?>
      <?php echo updateNoticeHtml($active); ?>
      <div class="page-head">
        <div class="page-head-text">
          <h1><?php echo e($title); ?></h1>
          <?php if ($subtitle !== ''): ?><p class="muted page-subtitle"><?php echo $subtitle; ?></p><?php endif; ?>
        </div>
        <?php if ($actions !== ''): ?><div class="page-actions"><?php echo $actions; ?></div><?php endif; ?>
      </div>
<?php
}

/** Seitenfuß: main schließen, admin.js laden, body/html schließen. */
function admin_page_end(): void
{
    ?>
    </main>
    <footer class="admin-footer muted small">rusher2510 · Admin-Panel v<?php echo e(SITE_VERSION); ?> · <a href="../index.php" target="_blank" rel="noopener">Website ansehen</a></footer>
  </div>
</div>
<script src="<?php echo e(asset('assets/js/admin.js')); ?>"></script>
</body>
</html>
<?php
}

/** Status-Badge: 'ok' (grün), 'warn' (gelb), 'danger' (rot), 'info' (cyan), 'muted' (grau). */
function admin_badge(string $text, string $kind = 'muted'): string
{
    $kind = in_array($kind, ['ok', 'warn', 'danger', 'info', 'muted'], true) ? $kind : 'muted';
    return '<span class="badge badge-' . $kind . '">' . e($text) . '</span>';
}
