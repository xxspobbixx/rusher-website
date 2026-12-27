<?php
// v8.0: Discord-Style-Profile — Zusatzdaten in member_profile_extras
// (Banner, Avatar-Rahmen, angepinnte Badges, Lieblingsspiele, Stream-Status).
// Die Tabelle legt die v8.0-Migration an; hier wird sie zusätzlich per
// CREATE TABLE IF NOT EXISTS abgesichert und jeder Zugriff in try/catch
// gekapselt, damit Profilseiten auch ohne Migration fehlerfrei laufen
// (dann greifen die Standardwerte bzw. die Legacy-Spalten aus members).
declare(strict_types=1);

/** Avatar-Rahmen: Schlüssel => [Label, Mindest-Level]. Level kommt aus
 *  memberLevel() (includes/points.php, wie auf der Wall) und geht von
 *  1 (Neuling) bis 5 (Legende) — deshalb ist Diamant ab Level 5 frei. */
function profileV8Frames(): array
{
    return [
        'none'       => ['Kein Rahmen', 1],
        'minimal'    => ['Minimal', 1],
        'gold'       => ['Gold', 1],
        'neon'       => ['Neon', 1],
        'violett'    => ['Violett', 2],
        'tuerkis'    => ['Türkis', 3],
        'regenbogen' => ['Regenbogen', 4],
        'diamant'    => ['Diamant', 5],
    ];
}

/** Banner-Verlauf-Presets: Schlüssel => Label (Farben in profile.css). */
function profileV8BannerPresets(): array
{
    return [
        'verlauf' => 'Verlauf (Standard)',
        'violett' => 'Violett',
        'tuerkis' => 'Türkis',
        'sonnenuntergang' => 'Sonnenuntergang',
        'nacht'   => 'Nacht',
        'wald'    => 'Wald',
        'rose'    => 'Rosé',
    ];
}

function profileV8Defaults(string $legacyFrame = 'none'): array
{
    $frames = profileV8Frames();
    return [
        'banner_url' => '',
        'banner_preset' => 'verlauf',
        'avatar_frame' => isset($frames[$legacyFrame]) ? $legacyFrame : 'none',
        'pinned_badges' => '',
        'favorite_games' => '',
        'stream_status_text' => '',
        'stream_live' => 0,
    ];
}

/** Extras eines Mitglieds laden (Standardwerte, wenn Tabelle/Zeile fehlt). */
function profileV8GetExtras(int $memberId, string $legacyFrame = 'none'): array
{
    $extras = profileV8Defaults($legacyFrame);
    try {
        $stmt = getPDO()->prepare('SELECT banner_url, banner_preset, avatar_frame, pinned_badges, favorite_games, stream_status_text, stream_live FROM {member_profile_extras} WHERE member_id = :id LIMIT 1');
        $stmt->execute([':id' => $memberId]);
        $row = $stmt->fetch();
        if (is_array($row)) {
            $extras = array_merge($extras, $row);
        }
    } catch (Throwable $ex) {
        // Tabelle noch nicht migriert — Standardwerte reichen.
    }
    if (!isset(profileV8Frames()[(string) $extras['avatar_frame']])) {
        $extras['avatar_frame'] = 'none';
    }
    if (!isset(profileV8BannerPresets()[(string) $extras['banner_preset']])) {
        $extras['banner_preset'] = 'verlauf';
    }
    $extras['stream_live'] = (int) $extras['stream_live'] === 1 ? 1 : 0;
    return $extras;
}

/** Tabelle bei Bedarf anlegen (Migration bleibt der Hauptweg). */
function profileV8EnsureTable(): bool
{
    try {
        getPDO()->exec(
            'CREATE TABLE IF NOT EXISTS {member_profile_extras} ('
            . 'member_id INT UNSIGNED NOT NULL PRIMARY KEY, '
            . "banner_url VARCHAR(500) NOT NULL DEFAULT '', "
            . "banner_preset VARCHAR(30) NOT NULL DEFAULT 'verlauf', "
            . "avatar_frame VARCHAR(30) NOT NULL DEFAULT 'none', "
            . 'pinned_badges TEXT NULL, '
            . 'favorite_games TEXT NULL, '
            . "stream_status_text VARCHAR(120) NOT NULL DEFAULT '', "
            . 'stream_live TINYINT(1) NOT NULL DEFAULT 0, '
            . 'updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        return true;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Extras speichern (Upsert). false, wenn die Tabelle nicht verfügbar ist. */
function profileV8SaveExtras(int $memberId, array $data): bool
{
    if (!profileV8EnsureTable()) {
        return false;
    }
    try {
        $stmt = getPDO()->prepare(
            'INSERT INTO {member_profile_extras} (member_id, banner_url, banner_preset, avatar_frame, pinned_badges, favorite_games, stream_status_text, stream_live) '
            . 'VALUES (:id, :bu, :bp, :af, :pb, :fg, :st, :sl) '
            . 'ON DUPLICATE KEY UPDATE banner_url = VALUES(banner_url), banner_preset = VALUES(banner_preset), avatar_frame = VALUES(avatar_frame), '
            . 'pinned_badges = VALUES(pinned_badges), favorite_games = VALUES(favorite_games), stream_status_text = VALUES(stream_status_text), stream_live = VALUES(stream_live)'
        );
        $stmt->execute([
            ':id' => $memberId,
            ':bu' => mb_substr((string) ($data['banner_url'] ?? ''), 0, 500),
            ':bp' => (string) ($data['banner_preset'] ?? 'verlauf'),
            ':af' => (string) ($data['avatar_frame'] ?? 'none'),
            ':pb' => (string) ($data['pinned_badges'] ?? ''),
            ':fg' => (string) ($data['favorite_games'] ?? ''),
            ':st' => mb_substr((string) ($data['stream_status_text'] ?? ''), 0, 120),
            ':sl' => (int) ($data['stream_live'] ?? 0) === 1 ? 1 : 0,
        ]);
        return true;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Darf das Mitglied (Punkte → Level wie auf der Wall) diesen Rahmen nutzen? */
function profileV8FrameAllowed(string $frame, int $points): bool
{
    $frames = profileV8Frames();
    if (!isset($frames[$frame])) {
        return false;
    }
    $level = function_exists('memberLevel') ? memberLevel($points) : 1;
    return $level >= (int) $frames[$frame][1];
}

/** JSON-Liste oder Komma-Liste aus einem TEXT-Feld als Array lesen. */
function profileV8ParseList(?string $raw): array
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return [];
    }
    if ($raw[0] === '[') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return array_values($decoded);
        }
    }
    return array_values(array_filter(array_map('trim', explode(',', $raw)), static fn($v) => $v !== ''));
}

/** Lieblingsspiele: favorite_games (JSON), Fallback members.favorite_game. */
function profileV8FavoriteGames(array $extras, array $member): array
{
    $games = [];
    foreach (profileV8ParseList((string) ($extras['favorite_games'] ?? '')) as $game) {
        $game = trim((string) $game);
        if ($game !== '' && !in_array($game, $games, true)) {
            $games[] = mb_substr($game, 0, 50);
        }
        if (count($games) >= 8) {
            break;
        }
    }
    if ($games === [] && trim((string) ($member['favorite_game'] ?? '')) !== '') {
        $games[] = trim((string) $member['favorite_game']);
    }
    return $games;
}

/**
 * Badges sortieren: angepinnte zuerst (max. 6, in Pin-Reihenfolge),
 * danach alle übrigen. Rückgabe: [angepinnt, rest].
 */
function profileV8SortBadges(array $badges, array $extras): array
{
    $pinnedIds = [];
    foreach (profileV8ParseList((string) ($extras['pinned_badges'] ?? '')) as $id) {
        $id = (int) $id;
        if ($id > 0 && !in_array($id, $pinnedIds, true)) {
            $pinnedIds[] = $id;
        }
    }
    $byId = [];
    foreach ($badges as $badge) {
        $byId[(int) ($badge['id'] ?? 0)] = $badge;
    }
    $pinned = [];
    foreach ($pinnedIds as $id) {
        if (isset($byId[$id]) && count($pinned) < 10) { // v8.7.0: 5 + Shop-Slots
            $pinned[] = $byId[$id];
            unset($byId[$id]);
        }
    }
    return [$pinned, array_values($byId)];
}

/** Zähler + Gruppen für die Profil-Statistik (fehlende Tabellen = 0/leer). */
function profileV8Stats(int $memberId): array
{
    $stats = ['wall_posts' => 0, 'friends' => 0, 'squads' => []];
    try {
        $stmt = getPDO()->prepare("SELECT COUNT(*) FROM {wall_posts} WHERE member_id = :id AND status = 'visible'");
        $stmt->execute([':id' => $memberId]);
        $stats['wall_posts'] = (int) $stmt->fetchColumn();
    } catch (Throwable $ex) {
    }
    try {
        $stmt = getPDO()->prepare("SELECT COUNT(*) FROM {friends} WHERE status = 'accepted' AND (requester_id = :id OR addressee_id = :id2)");
        $stmt->execute([':id' => $memberId, ':id2' => $memberId]);
        $stats['friends'] = (int) $stmt->fetchColumn();
    } catch (Throwable $ex) {
    }
    try {
        $stmt = getPDO()->prepare(
            'SELECT s.id, s.name, s.game, sm.role FROM {squad_memberships} sm JOIN {squads} s ON s.id = sm.squad_id '
            . 'WHERE sm.member_id=:id AND sm.status=\'active\' AND COALESCE(s.visibility,\'public\')=\'public\' ORDER BY s.name ASC LIMIT 6'
        );
        $stmt->execute([':id' => $memberId]);
        $stats['squads'] = $stmt->fetchAll() ?: [];
    } catch (Throwable $ex) {
    }
    return $stats;
}

/**
 * Banner-Upload prüfen + speichern (wie handleWallImageUpload, aber
 * uploads/profil/ und max. 5 MB). Rückgabe wie dort: ok/path bzw. ok/error.
 */
function profileV8HandleBannerUpload(array $file, int $memberId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => ''];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Der Banner-Upload ist fehlgeschlagen (Datei evtl. zu groß für den Server).'];
    }
    if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Das Banner-Bild darf höchstens 5 MB groß sein.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Der Banner-Upload ist fehlgeschlagen.'];
    }
    $info = @getimagesize($tmp);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    if ($info === false || !isset($allowed[$info['mime']])) {
        return ['ok' => false, 'error' => 'Nur Banner-Bilder als JPG, PNG, GIF oder WebP sind erlaubt.'];
    }
    $dir = __DIR__ . '/../uploads/profil';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return ['ok' => false, 'error' => 'Der Upload-Ordner konnte nicht angelegt werden.'];
    }
    // Wie bei uploads/wall: keine Skripte aus dem Upload-Ordner ausführen.
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "php_admin_flag engine off\n<FilesMatch \"\\.(php|phtml|phar|cgi|pl|asp|aspx|shtml|html?)$\">\n  Require all denied\n</FilesMatch>\nOptions -ExecCGI\n");
    }
    $name = 'banner_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$info['mime']];
    if (!@move_uploaded_file($tmp, $dir . '/' . $name)) {
        return ['ok' => false, 'error' => 'Das Banner-Bild konnte nicht gespeichert werden.'];
    }
    return ['ok' => true, 'path' => 'uploads/profil/' . $name];
}

/** Stream-Status-Pille (Live-Punkt + Text, optional Twitch-Link) oder ''. */
function profileV8StreamPillHtml(array $member, array $extras): string
{
    $text = trim((string) ($extras['stream_status_text'] ?? ''));
    $live = (int) ($extras['stream_live'] ?? 0) === 1;
    $twitch = trim((string) ($member['twitch_url'] ?? ''));
    if (!$live && $text === '') {
        return '';
    }
    $label = $text !== '' ? $text : 'Live auf Twitch';
    $inner = ($live ? '<span class="profile-live-dot" aria-hidden="true"></span><strong>LIVE</strong> ' : '🎮 ')
        . e($label);
    $class = 'profile-stream-pill' . ($live ? ' is-live' : '');
    if ($twitch !== '' && preg_match('#^https?://#i', $twitch)) {
        return '<a class="' . $class . '" href="' . e($twitch) . '" target="_blank" rel="noopener" title="Zum Twitch-Kanal">' . $inner . ' ↗</a>';
    }
    return '<span class="' . $class . '">' . $inner . '</span>';
}

/** CSS-Klasse für den gewählten Avatar-Rahmen. */
function profileV8FrameClass(array $extras): string
{
    $frame = (string) ($extras['avatar_frame'] ?? 'none');
    return isset(profileV8Frames()[$frame]) ? 'profile-frame-' . $frame : 'profile-frame-none';
}
