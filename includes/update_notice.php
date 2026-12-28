<?php
// v8.9.2: Kleine Update-Hinweise im Admin-Panel (Website + Plugins).
// Anzeige nur aus dem Cache; eine fällige Prüfung läuft gedrosselt erst
// nach der Antwort (Shutdown), damit Admin-Seiten nicht langsam werden.
// Wegklicken gilt pro Version bzw. pro Plugin-Update-Stand: Die nächste
// neuere Version zeigt den Hinweis wieder. Gespeichert in Settings +
// Session, zusätzlich localStorage im Browser (admin.js).
declare(strict_types=1);

require_once __DIR__ . '/update.php';
require_once __DIR__ . '/plugin_updates.php';

function updateNoticeDismissedVersion(): string
{
    return (string) ($_SESSION['update_notice_dismissed'] ?? ''); // v10.2.2: nur Session, nächster Login zeigt wieder
}

function pluginUpdateNoticeKey(array $updates): string
{
    $parts = [];
    foreach ($updates as $slug => $u) {
        $parts[] = $slug . ':' . (string) ($u['available'] ?? '');
    }
    sort($parts);
    return $parts === [] ? '' : hash('sha256', implode('|', $parts));
}

function pluginUpdateNoticeDismissedKey(): string
{
    return (string) ($_SESSION['plugin_update_notice_dismissed'] ?? ''); // v10.2.2: nur Session
}

/** Aktuelle Hinweise aus dem Cache (kein API-Aufruf). */
function updateNotices(): array
{
    static $notices = null;
    if ($notices !== null) {
        return $notices;
    }
    $notices = ['website' => null, 'plugins' => [], 'plugin_key' => ''];
    try {
        $tag = updateCachedLatestNewer();
        if ($tag !== null && updateNoticeDismissedVersion() !== $tag) {
            $releaseUrl = '';
            $cacheFile = updateUpdatesDir() . '/latest.json';
            if (is_file($cacheFile)) {
                $cached = json_decode((string) file_get_contents($cacheFile), true);
                $url = is_array($cached) ? (string) ($cached['html_url'] ?? '') : '';
                if (str_starts_with($url, 'https://github.com/')) {
                    $releaseUrl = $url;
                }
            }
            $notices['website'] = ['version' => $tag, 'release_url' => $releaseUrl];
        }
    } catch (Throwable $ex) {
    }
    try {
        $updates = pluginUpdateAvailable();
        $key = pluginUpdateNoticeKey($updates);
        if ($updates !== [] && pluginUpdateNoticeDismissedKey() !== $key) {
            $notices['plugins'] = $updates;
            $notices['plugin_key'] = $key;
        }
    } catch (Throwable $ex) {
    }
    return $notices;
}

/** v10.2.2: Nach Admin-Login auf Dashboard frisch prüfen. */
function updateNoticeForceCheckAfterLogin(): void
{
    if (empty($_SESSION['update_notice_force_check'])) return;
    unset($_SESSION['update_notice_force_check'], $_SESSION['update_notice_dismissed'], $_SESSION['plugin_update_notice_dismissed']);
    try { updateCheckLatest(true); } catch (Throwable $ex) {}
    try { pluginUpdateCheck(true); } catch (Throwable $ex) {}
    $_SESSION['update_notice_checked_at'] = time();
    $_SESSION['update_notice_show_again'] = true;
}

/**
 * Fällige Prüfung gedrosselt nach der Antwort ausführen (max. 1×/Stunde
 * über die bestehenden Cache-TTLs, Session-Sperre gegen Parallel-Läufe).
 */
function updateNoticeScheduleCheck(): void
{
    static $scheduled = false;
    if ($scheduled) {
        return;
    }
    $scheduled = true;
    $now = time();
    $websiteDue = ($now - (int) setting('update_last_check', '0')) >= UPDATE_CHECK_TTL;
    $pluginDue = ($now - (int) setting('plugin_update_last_check', '0')) >= PLUGIN_UPDATE_CHECK_TTL;
    if (!$websiteDue && !$pluginDue) {
        return;
    }
    if (($now - (int) ($_SESSION['update_notice_check_at'] ?? 0)) < 3600) {
        return;
    }
    $_SESSION['update_notice_check_at'] = $now;
    register_shutdown_function(static function () use ($websiteDue, $pluginDue): void {
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        try {
            if ($websiteDue) {
                updateCheckLatest(false);
            }
        } catch (Throwable $ex) {
        }
        try {
            if ($pluginDue) {
                pluginUpdateCheck(false);
            }
        } catch (Throwable $ex) {
        }
    });
}

/** Wegklick-POST verarbeiten (vor jeder Ausgabe, nur Admin-Seiten). */
function updateNoticeHandlePost(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }
    $action = (string) ($_POST['action'] ?? '');
    if (!in_array($action, ['update_notice_dismiss', 'plugin_update_notice_dismiss', 'update_notice_show_again'], true)) {
        return;
    }
    csrf_check();
    if ($action === 'update_notice_dismiss') {
        $version = trim((string) ($_POST['version'] ?? ''));
        if ($version !== '') {
            setSetting('update_notice_dismissed_version', '');
            $_SESSION['update_notice_dismissed'] = $version;
        }
    } elseif ($action === 'plugin_update_notice_dismiss') {
        $key = trim((string) ($_POST['key'] ?? ''));
        if (preg_match('/^[a-f0-9]{64}$/', $key) === 1) {
            setSetting('plugin_update_notice_dismissed_key', '');
            $_SESSION['plugin_update_notice_dismissed'] = $key;
        }
    } else {
        setSetting('update_notice_dismissed_version', '');
        setSetting('plugin_update_notice_dismissed_key', '');
        unset($_SESSION['update_notice_dismissed'], $_SESSION['plugin_update_notice_dismissed']);
        $_SESSION['update_notice_show_again'] = true;
    }
    if (($_POST['ajax'] ?? '') === '1') {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => true]);
        exit;
    }
    $target = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
    if ($target === '' || !str_ends_with($target, '.php')) {
        $target = 'index.php';
    }
    header('Location: ' . $target);
    exit;
}

/** Hinweis-Banner oben im Admin-Inhalt (nicht auf der Zielseite selbst). */
function updateNoticeHtml(string $active): string
{
    updateNoticeScheduleCheck();
    $notices = updateNotices();
    $html = '';
    if ($notices['website'] !== null && $active !== 'update') {
        $tag = (string) $notices['website']['version'];
        $html .= '<section class="update-notice update-notice-prominent" data-update-notice="website" data-version="' . e($tag) . '" role="status">'
            . '<div class="update-notice-main"><strong>⬆️ Neue Version verfügbar: ' . e($tag) . '</strong>'
            . '<span class="muted">Installiert: v' . e(SITE_VERSION) . '</span></div>'
            . '<div class="update-notice-actions">'
            . '<a class="btn btn-small btn-ghost" href="' . e($notices['website']['release_url'] !== '' ? $notices['website']['release_url'] : 'https://github.com/' . UPDATE_GITHUB_REPO . '/releases/tag/' . $tag) . '" target="_blank" rel="noopener">Release-Notizen ↗</a>'
            . '<a class="btn" href="update.php">Jetzt updaten</a>'
            . '<form method="post" class="update-notice-dismiss"><input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">'
            . '<input type="hidden" name="action" value="update_notice_dismiss"><input type="hidden" name="version" value="' . e($tag) . '">'
            . '<button type="submit" class="update-notice-x" aria-label="Update-Hinweis für ' . e($tag) . ' ausblenden" title="Ausblenden">×</button></form>'
            . '</div></section>';
    }
    if ($notices['plugins'] !== [] && $active !== 'plugins') {
        $count = count($notices['plugins']);
        $names = [];
        foreach ($notices['plugins'] as $u) {
            $names[] = (string) $u['name'] . ' ' . (string) $u['available'];
        }
        $html .= '<section class="update-notice update-notice-prominent" data-update-notice="plugins" data-key="' . e($notices['plugin_key']) . '" role="status">'
            . '<div class="update-notice-main"><strong>🧩 ' . $count . ' Plugin-Update' . ($count === 1 ? '' : 's') . ' verfügbar</strong>'
            . '<span class="muted">' . e(implode(', ', array_slice($names, 0, 3))) . ($count > 3 ? ' …' : '') . '</span></div>'
            . '<div class="update-notice-actions"><a class="btn btn-small" href="plugins.php">Plugin Manager</a>'
            . '<form method="post" class="update-notice-dismiss"><input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">'
            . '<input type="hidden" name="action" value="plugin_update_notice_dismiss"><input type="hidden" name="key" value="' . e($notices['plugin_key']) . '">'
            . '<button type="submit" class="update-notice-x" aria-label="Plugin-Update-Hinweis ausblenden" title="Ausblenden">×</button></form>'
            . '</div></section>';
    }
    if (!empty($_SESSION['update_notice_show_again'])) {
        unset($_SESSION['update_notice_show_again']);
        $html .= '<span hidden data-update-notice-reset="1"></span>';
    }
    return $html;
}

/** Kleines Badge in der Topbar (zusätzlich zum Banner). */
function updateNoticeBadgeHtml(): string
{
    $notices = updateNotices();
    $html = '';
    if ($notices['website'] !== null) {
        $html .= '<a class="update-badge" href="update.php" title="Neue Version ' . e((string) $notices['website']['version']) . ' verfügbar">⬆️ ' . e((string) $notices['website']['version']) . '</a>';
    }
    if ($notices['plugins'] !== []) {
        $html .= '<a class="update-badge" href="plugins.php" title="Plugin-Updates verfügbar">🧩 ' . count($notices['plugins']) . '</a>';
    }
    return $html;
}
