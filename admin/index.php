<?php
// v5 Admin-Dashboard: Statistiken (jede nur einmal), Diagramme (eigene
// Canvas-Zeichnung, keine externe Lib), Moderations-Queue, Aktivität,
// System-Übersicht, Schnellaktionen.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/member_auth.php';
require_once __DIR__ . '/../includes/community.php';
require_once __DIR__ . '/../includes/update.php'; // v6.6: Update-Hinweis (Cache only)
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();

// ---------- Zähler (jede Statistik nur einmal) ----------
$memberStats = ['total' => 0, 'new_week' => 0, 'banned' => 0, 'online' => 0];
try { $memberStats = getMemberStats(); } catch (Throwable $ex) {}
$count = static function (string $sql) use ($pdo): int {
    try { return (int) $pdo->query($sql)->fetchColumn(); } catch (Throwable $ex) { return 0; }
};
$stats = [
    ['icon' => '◉', 'num' => $memberStats['total'],    'label' => 'Mitglieder gesamt',        'sub' => $memberStats['new_week'] . ' neu in 7 Tagen', 'link' => 'mitglieder.php'],
    ['icon' => '✚', 'num' => $memberStats['new_week'], 'label' => 'Neue Mitglieder (7 Tage)', 'sub' => 'Registrierungen', 'link' => 'mitglieder.php'],
    ['icon' => '●', 'num' => $memberStats['online'],   'label' => 'Mitglieder online (15 Min.)', 'sub' => 'aktive Mitglieder', 'link' => 'mitglieder.php', 'kind' => 'info'],
    ['icon' => '⊘', 'num' => $memberStats['banned'],   'label' => 'Mitglieder gesperrt', 'sub' => 'Account-Sperre (Admin-Panel → Mitglieder)', 'link' => 'mitglieder.php?status=banned', 'kind' => 'warn'],
    ['icon' => '⊘', 'num' => $count('SELECT COUNT(*) FROM {banned_ips}'), 'label' => 'IPs gesperrt', 'sub' => 'IP-Sperren', 'link' => 'ip-sperren.php', 'kind' => 'warn'],
    ['icon' => '◆', 'num' => $count('SELECT COUNT(*) FROM {projects}'),   'label' => 'Projekte',  'sub' => '', 'link' => 'projekte.php'],
    ['icon' => '✎', 'num' => $count('SELECT COUNT(*) FROM {articles}'),   'label' => 'Artikel',   'sub' => '', 'link' => 'artikel.php'],
    ['icon' => '▤', 'num' => $count('SELECT COUNT(*) FROM {news_posts}'), 'label' => 'News',      'sub' => '', 'link' => 'news.php'],
    ['icon' => '✉', 'num' => $count('SELECT COUNT(*) FROM {guestbook} WHERE approved = 0'), 'label' => 'Gästebuch offen', 'sub' => 'wartet auf Freigabe', 'link' => 'gaestebuch.php', 'kind' => 'warn'],
    ['icon' => '⚑', 'num' => $count("SELECT COUNT(*) FROM {reports} WHERE status = 'open'"), 'label' => 'Meldungen offen', 'sub' => 'zu prüfen', 'link' => 'meldungen.php', 'kind' => 'warn'],
    // v6.5: Zentrale Moderations-Queue (Meldungen + Gästebuch offen + Feedback offen).
    ['icon' => '☰', 'num' => $count("SELECT COUNT(*) FROM {reports} WHERE status = 'open'") + $count('SELECT COUNT(*) FROM {guestbook} WHERE approved = 0') + $count("SELECT COUNT(*) FROM {feedback_posts} WHERE status = 'open'"), 'label' => 'Moderation offen (Queue)', 'sub' => 'Meldungen + Gästebuch + Feedback', 'link' => 'moderation.php', 'kind' => 'warn'],
    ['icon' => '💬', 'num' => $count('SELECT COUNT(*) FROM {chat_messages} WHERE DATE(created_at) = CURDATE() AND is_deleted = 0'), 'label' => 'Chat heute', 'sub' => 'Nachrichten heute (Räume + privat)', 'link' => 'chat-raeume.php'],
    ['icon' => '★', 'num' => $count('SELECT COALESCE(SUM(points), 0) FROM {members}'), 'label' => 'Punkte gesamt', 'sub' => 'alle Mitglieder', 'link' => 'mitglieder.php'],
    ['icon' => '✉︎', 'num' => $count('SELECT COUNT(*) FROM {newsletter_subscribers} WHERE active = 1'), 'label' => 'Newsletter-Abonnenten', 'sub' => 'aktiv', 'link' => 'newsletter.php'],
    ['icon' => '▣', 'num' => $count('SELECT COUNT(*) FROM {events} WHERE visible = 1 AND event_date >= CURDATE()'), 'label' => 'Events kommend', 'sub' => 'ab heute', 'link' => 'events.php'],
    ['icon' => '☰', 'num' => $count('SELECT COUNT(*) FROM {forum_topics}'), 'label' => 'Forum-Themen', 'sub' => $count('SELECT COUNT(*) FROM {forum_posts}') . ' Beiträge gesamt', 'link' => 'forum.php'],
];
$wallStats = getWallStats();
$stats[] = ['icon' => '▦', 'num' => $wallStats['posts_today'], 'label' => 'Wall-Beiträge heute', 'sub' => $wallStats['posts_total'] . ' Beiträge gesamt (ohne Reposts)', 'link' => 'wall.php', 'kind' => 'info'];
$stats[] = ['icon' => '♥', 'num' => $wallStats['feedback_open'], 'label' => 'Feedback offen', 'sub' => 'Ideen warten auf Status', 'link' => 'feedback.php', 'kind' => 'warn'];

// ---------- Diagramm-Daten ----------
// 1) Mitglieder-Wachstum, letzte 14 Tage (Balken).
$days = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $days[$d] = 0;
}
try {
    foreach ($pdo->query("SELECT DATE(created_at) AS d, COUNT(*) AS c FROM {members} WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) GROUP BY d")->fetchAll() as $r) {
        if (isset($days[$r['d']])) { $days[$r['d']] = (int) $r['c']; }
    }
} catch (Throwable $ex) {}
$growthLabels = array_map(static fn(string $d): string => date('d.m.', strtotime($d)), array_keys($days));
$growthValues = array_values($days);

// 2) Inhalte pro Woche, letzte 8 Wochen (gruppierte Balken: Artikel/Projekte/News).
$weeks = [];
for ($i = 7; $i >= 0; $i--) {
    $monday = date('Y-m-d', strtotime("monday -$i weeks"));
    $yw = (int) date('oW', strtotime($monday));
    $weeks[$yw] = ['label' => 'KW ' . date('W', strtotime($monday)), 'artikel' => 0, 'projekte' => 0, 'news' => 0];
}
try {
    foreach ($pdo->query('SELECT YEARWEEK(published_at, 1) AS yw, COUNT(*) AS c FROM {articles} WHERE published_at >= DATE_SUB(CURDATE(), INTERVAL 8 WEEK) GROUP BY yw')->fetchAll() as $r) {
        if (isset($weeks[(int) $r['yw']])) { $weeks[(int) $r['yw']]['artikel'] = (int) $r['c']; }
    }
    foreach ($pdo->query('SELECT YEARWEEK(created_at, 1) AS yw, COUNT(*) AS c FROM {projects} WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 8 WEEK) GROUP BY yw')->fetchAll() as $r) {
        if (isset($weeks[(int) $r['yw']])) { $weeks[(int) $r['yw']]['projekte'] = (int) $r['c']; }
    }
    foreach ($pdo->query('SELECT YEARWEEK(published_at, 1) AS yw, COUNT(*) AS c FROM {news_posts} WHERE published_at >= DATE_SUB(CURDATE(), INTERVAL 8 WEEK) GROUP BY yw')->fetchAll() as $r) {
        if (isset($weeks[(int) $r['yw']])) { $weeks[(int) $r['yw']]['news'] = (int) $r['c']; }
    }
} catch (Throwable $ex) {}
$weekLabels = array_column($weeks, 'label');
$weekArtikel = array_column($weeks, 'artikel');
$weekProjekte = array_column($weeks, 'projekte');
$weekNews = array_column($weeks, 'news');

// 3) Gästebuch + Registrierungen pro Tag, letzte 14 Tage (Linien).
$gbDays = $days;
$regDays = $days;
try {
    foreach ($pdo->query("SELECT DATE(created_at) AS d, COUNT(*) AS c FROM {guestbook} WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) GROUP BY d")->fetchAll() as $r) {
        if (isset($gbDays[$r['d']])) { $gbDays[$r['d']] = (int) $r['c']; }
    }
    foreach ($pdo->query("SELECT DATE(created_at) AS d, COUNT(*) AS c FROM {members} WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) GROUP BY d")->fetchAll() as $r) {
        if (isset($regDays[$r['d']])) { $regDays[$r['d']] = (int) $r['c']; }
    }
} catch (Throwable $ex) {}

// ---------- Moderations-Queue ----------
$pendingGuestbook = $pdo->query('SELECT id, name, message, created_at FROM {guestbook} WHERE approved = 0 ORDER BY created_at DESC LIMIT 5')->fetchAll();
$openReports = [];
try { $openReports = $pdo->query("SELECT id, target_type, target_id, reason, created_at FROM {reports} WHERE status = 'open' ORDER BY created_at DESC LIMIT 5")->fetchAll(); } catch (Throwable $ex) {}
$openFeedback = [];
try { $openFeedback = $pdo->query("SELECT id, title, created_at FROM {feedback_posts} WHERE status = 'open' ORDER BY created_at DESC LIMIT 5")->fetchAll(); } catch (Throwable $ex) {}
$newestMembersQueue = [];
try { $newestMembersQueue = $pdo->query('SELECT id, username, display_name, role, created_at FROM {members} ORDER BY created_at DESC, id DESC LIMIT 3')->fetchAll(); } catch (Throwable $ex) {}

// ---------- Aktivität / Neueste ----------
$latestProjects = $pdo->query('SELECT id, title, created_at FROM {projects} ORDER BY id DESC LIMIT 5')->fetchAll();
$latestArticles = $pdo->query('SELECT slug, title, published_at FROM {articles} ORDER BY id DESC LIMIT 5')->fetchAll();
$latestGuestbook = $pdo->query('SELECT name, message, approved, created_at FROM {guestbook} ORDER BY created_at DESC, id DESC LIMIT 5')->fetchAll();
$latestChat = [];
try { $latestChat = $pdo->query('SELECT cm.body AS message, cm.created_at, m.username, m.display_name, r.name AS room_name FROM {chat_messages} cm JOIN {members} m ON m.id = cm.sender_id LEFT JOIN {chat_rooms} r ON r.id = cm.room_id WHERE cm.room_id IS NOT NULL AND cm.is_deleted = 0 ORDER BY cm.created_at DESC, cm.id DESC LIMIT 5')->fetchAll(); } catch (Throwable $ex) {}
$newestMembers = [];
try { $newestMembers = $pdo->query('SELECT username, display_name, role, created_at FROM {members} ORDER BY created_at DESC, id DESC LIMIT 5')->fetchAll(); } catch (Throwable $ex) {}

// ---------- System-Übersicht ----------
$mysqlVersion = '';
$dbSizeMb = 0.0;
$tableCount = 0;
try {
    $mysqlVersion = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $row = $pdo->query('SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS mb, COUNT(*) AS tables FROM information_schema.tables WHERE table_schema = DATABASE()')->fetch();
    $dbSizeMb = (float) ($row['mb'] ?? 0);
    $tableCount = (int) ($row['tables'] ?? 0);
} catch (Throwable $ex) {}
$cacheDir = __DIR__ . '/../cache';
$cacheFiles = is_dir($cacheDir) ? count(array_diff(scandir($cacheDir) ?: [], ['.', '..'])) : 0;

admin_page_start('Dashboard', 'dashboard', [
    'subtitle' => 'Willkommen zurück, ' . e($_SESSION['admin_user'] ?? '') . ' — alles Wichtige auf einen Blick.',
    'actions' => '<a class="btn btn-secondary" href="../index.php" target="_blank" rel="noopener">↗ Seite ansehen</a>',
]);
// v6.4: Sicherheits-Warnungen (2FA nicht aktiviert / Demo-Passwort) +
// fehlgeschlagene Logins der letzten 24 Stunden.
foreach (adminSecurityWarnings() as $secWarn) {
    echo '<p class="alert alert-error">⚠ ' . e($secWarn) . ' <a href="sicherheit.php">Jetzt einrichten →</a></p>';
}
$failedLogins24h = 0;
try { $failedLogins24h = (int) $pdo->query("SELECT COUNT(*) FROM {login_history} WHERE success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetchColumn(); } catch (Throwable $ex) {}
// v7.4.1: Impressum/Datenschutz noch Platzhalter? Dann warnen.
// v7.4.2: Der Platzhalter [Datenschutz-Kontakt / E-Mail-Adresse] in der
// Datenschutzerklärung zählt NICHT mit, sobald die Impressum-E-Mail
// eingetragen ist — datenschutz.php ersetzt ihn dann zur Anzeige.
try {
    $dsCheckText = str_replace('[Datenschutz-Kontakt / E-Mail-Adresse]', '', (string) setting('datenschutz_text', ''));
    $impMissing = str_contains((string) setting('impressum_name', ''), '[') || str_contains((string) setting('impressum_email', ''), '[') || str_contains($dsCheckText, '[');
} catch (Throwable $ex) {
    $impMissing = false;
}
if ($impMissing) {
    echo '<p class="alert alert-warn">⚠ Impressum und Datenschutz enthalten noch Platzhalter ([Name hier eintragen] usw.) — bitte unter <a href="einstellungen.php">System → Einstellungen</a> mit den echten Angaben ausfüllen.</p>';
}
if ($failedLogins24h > 0) {
    echo '<p class="alert alert-warn">' . $failedLogins24h . ' fehlgeschlagene Login-Versuche in den letzten 24 Stunden — <a href="sicherheit.php">Verlauf ansehen →</a></p>';
}
// v6.6: Update-Hinweis — nur aus dem Cache (max. 1 Stunde alt), das
// Dashboard fragt die GitHub-API NIE selbst an.
$updateLatest = null;
try { $updateLatest = updateCachedLatestNewer(); } catch (Throwable $ex) {}
if ($updateLatest !== null) {
    echo '<p class="alert alert-warn"><strong>Neue Version verfügbar: ' . e($updateLatest) . '</strong> (installiert: v' . e(SITE_VERSION) . ') — <a href="update.php">Update prüfen &amp; installieren →</a></p>';
}
?>
<div class="stat-grid">
  <?php foreach ($stats as $s): ?>
    <div class="stat-card<?php echo isset($s['kind']) ? ' stat-' . $s['kind'] : ''; ?>">
      <span class="stat-icon" aria-hidden="true"><?php echo e($s['icon']); ?></span>
      <span class="stat-body">
        <span class="stat-num"><?php echo (int) $s['num']; ?></span>
        <span class="stat-label"><a href="<?php echo e($s['link']); ?>"><?php echo e($s['label']); ?></a></span>
        <?php if (($s['sub'] ?? '') !== ''): ?><span class="stat-sub"><?php echo e($s['sub']); ?></span><?php endif; ?>
      </span>
    </div>
  <?php endforeach; ?>
</div>

<div class="chart-grid">
  <div class="chart-card">
    <h3>Mitglieder-Wachstum</h3>
    <p class="chart-sub">Neue Registrierungen, letzte 14 Tage</p>
    <canvas class="admin-chart" data-chart="<?php echo e(json_encode(['type' => 'bar', 'labels' => $growthLabels, 'series' => [['label' => 'Neue Mitglieder', 'color' => '#22c55e', 'values' => $growthValues]]], JSON_UNESCAPED_UNICODE)); ?>"></canvas>
    <div class="chart-legend"><span><span class="swatch" style="background:#22c55e"></span>Neue Mitglieder</span></div>
  </div>
  <div class="chart-card">
    <h3>Inhalte pro Woche</h3>
    <p class="chart-sub">Artikel, Projekte und News, letzte 8 Wochen</p>
    <canvas class="admin-chart" data-chart="<?php echo e(json_encode(['type' => 'bar', 'labels' => $weekLabels, 'series' => [['label' => 'Artikel', 'color' => '#22c55e', 'values' => $weekArtikel], ['label' => 'Projekte', 'color' => '#22d3ee', 'values' => $weekProjekte], ['label' => 'News', 'color' => '#f59e0b', 'values' => $weekNews]]], JSON_UNESCAPED_UNICODE)); ?>"></canvas>
    <div class="chart-legend">
      <span><span class="swatch" style="background:#22c55e"></span>Artikel</span>
      <span><span class="swatch" style="background:#22d3ee"></span>Projekte</span>
      <span><span class="swatch" style="background:#f59e0b"></span>News</span>
    </div>
  </div>
  <div class="chart-card">
    <h3>Gästebuch &amp; Registrierungen pro Tag</h3>
    <p class="chart-sub">Letzte 14 Tage</p>
    <canvas class="admin-chart" data-chart="<?php echo e(json_encode(['type' => 'line', 'labels' => $growthLabels, 'series' => [['label' => 'Gästebuch', 'color' => '#f59e0b', 'values' => array_values($gbDays)], ['label' => 'Registrierungen', 'color' => '#22c55e', 'values' => array_values($regDays)]]], JSON_UNESCAPED_UNICODE)); ?>"></canvas>
    <div class="chart-legend">
      <span><span class="swatch" style="background:#f59e0b"></span>Gästebuch-Einträge</span>
      <span><span class="swatch" style="background:#22c55e"></span>Registrierungen</span>
    </div>
  </div>
  <div class="chart-card">
    <h3>Schnellaktionen</h3>
    <p class="chart-sub">Häufige Aufgaben in einem Klick</p>
    <div class="quick-grid">
      <a class="btn" href="artikel-bearbeiten.php">✎ Artikel anlegen</a>
      <a class="btn" href="quiz-fragen.php">? Quizfrage anlegen</a>
      <a class="btn" href="events-bearbeiten.php">▣ Event anlegen</a>
      <a class="btn btn-secondary" href="mitglieder.php">◉ Mitglied suchen</a>
      <a class="btn btn-secondary" href="newsletter-export.php">⇩ Newsletter exportieren</a>
      <a class="btn btn-secondary" href="../index.php" target="_blank" rel="noopener">↗ Seite ansehen</a>
    </div>
    <h3 style="margin-top:22px">System-Übersicht</h3>
    <ul class="kv-list">
      <li><span class="kv-key">Version</span><span class="kv-val">v<?php echo e(SITE_VERSION); ?></span></li>
      <li><span class="kv-key">PHP-Version</span><span class="kv-val"><?php echo e(PHP_VERSION); ?></span></li>
      <li><span class="kv-key">MySQL-Version</span><span class="kv-val"><?php echo e($mysqlVersion); ?></span></li>
      <li><span class="kv-key">Datenbank</span><span class="kv-val"><?php echo e(DB_NAME); ?> · <?php echo $tableCount; ?> Tabellen · <?php echo number_format($dbSizeMb, 2, ',', '.'); ?> MB</span></li>
      <li><span class="kv-key">Feed-Cache</span><span class="kv-val"><?php echo $cacheFiles; ?> Datei(en) im cache/-Ordner</span></li>
    </ul>
    <p><a href="einstellungen.php">Einstellungen öffnen →</a></p>
  </div>
</div>

<div class="grid-2-wrap">
  <div class="card">
    <div class="card-head"><h2>Moderations-Queue</h2><span class="muted"><?php echo count($pendingGuestbook) + count($openReports) + count($openFeedback); ?> offen</span></div>
    <?php if ($pendingGuestbook === [] && $openReports === [] && $openFeedback === []): ?>
      <p class="queue-empty">Alles erledigt — keine offenen Gästebuch-Einträge, Meldungen oder Feedbacks.</p>
    <?php endif; ?>
    <?php foreach ($pendingGuestbook as $row): ?>
      <div class="queue-item">
        <span class="queue-icon q-guestbook" aria-hidden="true">✉</span>
        <div class="queue-main">
          <strong>Gästebuch: <?php echo e($row['name']); ?></strong>
          <p><?php echo e(mb_strlen((string) $row['message']) > 100 ? mb_substr((string) $row['message'], 0, 97) . '…' : (string) $row['message']); ?> · <?php echo e(formatDate($row['created_at'])); ?></p>
        </div>
        <div class="queue-actions">
          <form method="post" action="gaestebuch.php" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
            <button class="btn btn-small" type="submit">Freigeben</button>
          </form>
          <a class="btn btn-small btn-ghost" href="gaestebuch.php">Prüfen</a>
        </div>
      </div>
    <?php endforeach; ?>
    <?php foreach ($openReports as $r): ?>
      <div class="queue-item">
        <span class="queue-icon q-report" aria-hidden="true">⚑</span>
        <div class="queue-main">
          <strong>Meldung: <?php echo e($r['target_type']); ?> #<?php echo (int) $r['target_id']; ?></strong>
          <p><?php echo e(mb_strlen((string) $r['reason']) > 100 ? mb_substr((string) $r['reason'], 0, 97) . '…' : (string) $r['reason']); ?> · <?php echo e(formatDate($r['created_at'])); ?></p>
        </div>
        <div class="queue-actions"><a class="btn btn-small" href="meldungen.php">Prüfen</a></div>
      </div>
    <?php endforeach; ?>
    <?php foreach ($openFeedback as $f): ?>
      <div class="queue-item">
        <span class="queue-icon q-member" aria-hidden="true">♥</span>
        <div class="queue-main">
          <strong>Feedback: <?php echo e($f['title']); ?></strong>
          <p>Offen seit <?php echo e(formatDate($f['created_at'])); ?></p>
        </div>
        <div class="queue-actions"><a class="btn btn-small" href="feedback.php">Status setzen</a></div>
      </div>
    <?php endforeach; ?>
    <?php foreach ($newestMembersQueue as $m): ?>
      <div class="queue-item">
        <span class="queue-icon q-member" aria-hidden="true">◉</span>
        <div class="queue-main">
          <strong>Neues Mitglied: <?php echo e($m['display_name']); ?></strong>
          <p>@<?php echo e($m['username']); ?> · <?php echo e(memberRoleLabel((string) $m['role'])); ?> · <?php echo e(formatDate($m['created_at'])); ?></p>
        </div>
        <div class="queue-actions"><a class="btn btn-small btn-ghost" href="mitglied-bearbeiten.php?id=<?php echo (int) $m['id']; ?>">Prüfen</a></div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="card">
    <div class="card-head"><h2>Neueste Mitglieder</h2><a href="mitglieder.php">Alle →</a></div>
    <?php if ($newestMembers === []): ?>
      <p class="empty">Noch keine Mitglieder.</p>
    <?php else: ?>
      <ul class="activity-list">
        <?php foreach ($newestMembers as $row): ?>
          <li>
            <span class="activity-main"><a href="../profil.php?user=<?php echo urlencode((string) $row['username']); ?>" target="_blank" rel="noopener"><?php echo e($row['display_name']); ?></a> <span class="muted small">@<?php echo e($row['username']); ?> · <?php echo e(memberRoleLabel((string) $row['role'])); ?></span></span>
            <span class="activity-date"><?php echo e(formatDate($row['created_at'])); ?></span>
            <span class="activity-action"><a class="btn btn-small btn-ghost" href="mitglieder.php?q=<?php echo urlencode((string) $row['username']); ?>">Ansehen</a></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <div class="card-head" style="margin-top:22px"><h2>Neueste Chat-Nachrichten (Räume)</h2><a href="chat-raeume.php">Alle →</a></div>
    <?php if ($latestChat === []): ?>
      <p class="empty">Keine Chat-Nachrichten in Räumen.</p>
    <?php else: ?>
      <ul class="activity-list">
        <?php foreach ($latestChat as $row): ?>
          <li>
            <span class="activity-main"><strong><?php echo e($row['display_name']); ?></strong><?php echo !empty($row['room_name']) ? ' <span class="muted small">in „' . e((string) $row['room_name']) . '“</span>' : ''; ?>: <?php echo e(mb_strlen((string) $row['message']) > 80 ? mb_substr((string) $row['message'], 0, 77) . '…' : (string) $row['message']); ?></span>
            <span class="activity-date"><?php echo e(formatDate($row['created_at'])); ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>

<div class="grid-2-wrap">
  <div class="card">
    <div class="card-head"><h2>Neueste Artikel</h2><a href="artikel.php">Alle →</a></div>
    <?php if ($latestArticles === []): ?>
      <p class="empty">Noch keine Artikel. <a href="artikel-bearbeiten.php">Ersten Artikel anlegen →</a></p>
    <?php else: ?>
      <ul class="activity-list">
        <?php foreach ($latestArticles as $row): ?>
          <li>
            <span class="activity-main"><a href="../artikel-detail.php?slug=<?php echo urlencode((string) $row['slug']); ?>" target="_blank" rel="noopener"><?php echo e($row['title']); ?></a></span>
            <span class="activity-date"><?php echo e(formatDate($row['published_at'])); ?></span>
            <span class="activity-action"><a class="btn btn-small btn-ghost" href="artikel.php">Bearbeiten</a></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <div class="card-head" style="margin-top:22px"><h2>Neueste Projekte</h2><a href="projekte.php">Alle →</a></div>
    <?php if ($latestProjects === []): ?>
      <p class="empty">Noch keine Projekte. <a href="projekt-bearbeiten.php">Erstes Projekt anlegen →</a></p>
    <?php else: ?>
      <ul class="activity-list">
        <?php foreach ($latestProjects as $row): ?>
          <li>
            <span class="activity-main"><?php echo e($row['title']); ?></span>
            <span class="activity-date"><?php echo e(formatDate($row['created_at'])); ?></span>
            <span class="activity-action"><a class="btn btn-small btn-ghost" href="projekt-bearbeiten.php?id=<?php echo (int) $row['id']; ?>">Bearbeiten</a></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head"><h2>Neueste Gästebuch-Einträge</h2><a href="gaestebuch.php">Moderieren →</a></div>
    <?php if ($latestGuestbook === []): ?>
      <p class="empty">Noch keine Gästebuch-Einträge.</p>
    <?php else: ?>
      <ul class="activity-list">
        <?php foreach ($latestGuestbook as $row): ?>
          <li>
            <span class="activity-main"><strong><?php echo e($row['name']); ?>:</strong> <?php echo e(mb_strlen((string) $row['message']) > 80 ? mb_substr((string) $row['message'], 0, 77) . '…' : (string) $row['message']); ?></span>
            <span class="activity-date"><?php echo e(formatDate($row['created_at'])); ?></span>
            <span class="activity-action"><?php echo $row['approved'] ? admin_badge('Freigegeben', 'ok') : admin_badge('Offen', 'warn'); ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>
<?php admin_page_end(); ?>
