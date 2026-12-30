<?php
// v11.0.0: Streamplan + Erinnerungen, Geburtstagskalender,
// Tagesbelohnung/Streak, Umfrage der Woche, Mitspieler-Suche (LFG),
// Profil-Gästebuch, Clip-Playlists. Alles ohne Cronjob: Fälligkeiten
// und Erinnerungen werden lazy beim Seitenaufruf/Login geprüft.
declare(strict_types=1);
require_once __DIR__ . '/pets.php';

function v11Enabled(string $key): bool
{
    return setting('v11_' . $key, '1') !== '0';
}

function v11Ready(string $table): bool
{
    return v70TableExists($table);
}

function v11IsTeam(array $me): bool
{
    return in_array((string) ($me['role'] ?? ''), ['admin', 'moderator', 'mod'], true);
}

/* ================= Streamplan ================= */

/** Nächster Start (wöchentliche Wiederholung wird hochgerechnet). */
function v11StreamNextStart(array $row): int
{
    $ts = (int) strtotime((string) $row['starts_at']);
    if ((int) ($row['repeat_weekly'] ?? 0) === 1) {
        while ($ts < time() - 3 * 3600) {
            $ts += 7 * 86400;
        }
    }
    return $ts;
}

function v11Streams(): array
{
    if (!v11Ready('stream_schedule')) {
        return [];
    }
    try {
        $rows = getPDO()->query('SELECT * FROM {stream_schedule} ORDER BY starts_at ASC')->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
    $out = [];
    foreach ($rows as $r) {
        $r['next_ts'] = v11StreamNextStart($r);
        if ($r['next_ts'] >= time() - 3 * 3600) {
            $out[] = $r;
        }
    }
    usort($out, static fn($a, $b) => $a['next_ts'] <=> $b['next_ts']);
    return $out;
}

function v11StreamSave(array $me, array $in): array
{
    if (!v11IsTeam($me)) {
        return ['ok' => false, 'error' => 'Nur Team-Mitglieder können Streams eintragen.'];
    }
    $title = trim((string) ($in['title'] ?? ''));
    $starts = trim((string) ($in['starts_at'] ?? ''));
    $ts = $starts !== '' ? strtotime($starts) : false;
    if ($title === '' || mb_strlen($title) > 150 || $ts === false) {
        return ['ok' => false, 'error' => 'Bitte Titel und gültige Startzeit angeben.'];
    }
    $url = trim((string) ($in['url'] ?? ''));
    if ($url !== '' && !preg_match('#^https://#i', $url)) {
        return ['ok' => false, 'error' => 'Die URL muss mit https:// beginnen.'];
    }
    getPDO()->prepare('INSERT INTO {stream_schedule} (title, platform, url, description, starts_at, repeat_weekly, created_by) VALUES (:t,:p,:u,:d,:s,:r,:c)')
        ->execute([':t' => $title, ':p' => mb_substr(trim((string) ($in['platform'] ?? 'Twitch')), 0, 50) ?: 'Twitch',
            ':u' => $url, ':d' => mb_substr(trim((string) ($in['description'] ?? '')), 0, 500),
            ':s' => date('Y-m-d H:i:s', $ts), ':r' => !empty($in['repeat_weekly']) ? 1 : 0, ':c' => (int) $me['id']]);
    return ['ok' => true, 'msg' => 'Stream eingetragen: „' . $title . '“.'];
}

function v11StreamDelete(array $me, int $id): array
{
    if (!v11IsTeam($me)) {
        return ['ok' => false, 'error' => 'Nur Team-Mitglieder können Streams löschen.'];
    }
    getPDO()->prepare('DELETE FROM {stream_reminders} WHERE schedule_id = :id')->execute([':id' => $id]);
    getPDO()->prepare('DELETE FROM {stream_schedule} WHERE id = :id')->execute([':id' => $id]);
    return ['ok' => true, 'msg' => 'Stream gelöscht.'];
}

function v11StreamReminderToggle(int $memberId, int $scheduleId, int $minutes): array
{
    $minutes = in_array($minutes, [0, 15, 30, 60, 1440], true) ? $minutes : 30;
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM {stream_reminders} WHERE member_id = :m AND schedule_id = :s');
    $stmt->execute([':m' => $memberId, ':s' => $scheduleId]);
    if ((int) $stmt->fetchColumn() > 0) {
        $pdo->prepare('DELETE FROM {stream_reminders} WHERE member_id = :m AND schedule_id = :s')
            ->execute([':m' => $memberId, ':s' => $scheduleId]);
        return ['ok' => true, 'msg' => 'Erinnerung entfernt.'];
    }
    $pdo->prepare('INSERT INTO {stream_reminders} (member_id, schedule_id, remind_minutes) VALUES (:m,:s,:r)')
        ->execute([':m' => $memberId, ':s' => $scheduleId, ':r' => $minutes]);
    return ['ok' => true, 'msg' => 'Erinnerung gesetzt (' . ($minutes === 0 ? 'zum Start' : $minutes . ' Min. vorher') . ') — sie kommt beim nächsten Seitenbesuch im Zeitfenster.'];
}

/** Lazy: fällige Stream-Erinnerungen des Mitglieds als Benachrichtigung. */
function v11LazyStreamReminders(int $memberId): void
{
    if (!v11Ready('stream_reminders') || !v11Enabled('streamplan')) {
        return;
    }
    try {
        $stmt = getPDO()->prepare('SELECT r.*, s.title, s.starts_at, s.repeat_weekly FROM {stream_reminders} r JOIN {stream_schedule} s ON s.id = r.schedule_id WHERE r.member_id = :m');
        $stmt->execute([':m' => $memberId]);
        foreach ($stmt->fetchAll() as $r) {
            $next = v11StreamNextStart($r);
            $due = $next - (int) $r['remind_minutes'] * 60;
            $last = (string) ($r['last_notified_at'] ?? '');
            if (time() >= $due && time() <= $next + 3600 && ($last === '' || strtotime($last) < $due)) {
                getPDO()->prepare('UPDATE {stream_reminders} SET last_notified_at = NOW() WHERE member_id = :m AND schedule_id = :s')
                    ->execute([':m' => $memberId, ':s' => (int) $r['schedule_id']]);
                require_once __DIR__ . '/notifications.php';
                notifyMember($memberId, 'event_reminder', null, (int) $r['schedule_id'],
                    '📺 Stream-Erinnerung: „' . $r['title'] . '“ startet ' . date('d.m. H:i', $next) . ' Uhr!',
                    'streamplan.php', true);
            }
        }
    } catch (Throwable $ex) {
    }
}

/* ================= Geburtstage ================= */

/** Geburtstage der nächsten $days Tage (nur Monat/Tag, Mitglieder). */
function v11Birthdays(int $days = 30): array
{
    try {
        $rows = getPDO()->query("SELECT m.id, m.username, m.display_name, m.avatar_url, d.birthday FROM {members} m JOIN {member_profile_details} d ON d.member_id = m.id WHERE m.status = 'active' AND d.birthday IS NOT NULL")->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
    $out = [];
    foreach ($rows as $r) {
        $bd = (string) $r['birthday'];
        $md = substr($bd, 5);
        $thisYear = strtotime(date('Y') . '-' . $md);
        $next = $thisYear >= strtotime('today') ? $thisYear : strtotime((date('Y') + 1) . '-' . $md);
        $inDays = (int) floor(($next - strtotime('today')) / 86400);
        if ($inDays <= $days) {
            $r['next_ts'] = $next;
            $r['in_days'] = $inDays;
            $out[] = $r;
        }
    }
    usort($out, static fn($a, $b) => $a['in_days'] <=> $b['in_days']);
    return $out;
}

/** Lazy: Geburtstags-Glückwunsch-Benachrichtigung an Freunde? Nein —
 *  nur Hinweis an das Geburtstagskind selbst (1×/Jahr, Settings-Marker). */
function v11LazyBirthday(int $memberId): void
{
    if (!v11Enabled('birthdays')) {
        return;
    }
    try {
        $stmt = getPDO()->prepare('SELECT birthday FROM {member_profile_details} WHERE member_id = :m');
        $stmt->execute([':m' => $memberId]);
        $bd = (string) ($stmt->fetchColumn() ?: '');
        if ($bd === '' || substr($bd, 5) !== date('m-d')) {
            return;
        }
        $key = 'birthday_wished_' . $memberId . '_' . date('Y');
        if (setting($key, '') !== '') {
            return;
        }
        setSetting($key, '1');
        require_once __DIR__ . '/notifications.php';
        notifyMember($memberId, 'system', null, 0, '🎂 Alles Gute zum Geburtstag! Die Community feiert mit dir.', 'geburtstage.php', true);
        awardPoints($memberId, 'geburtstag', 50, 'birthday-' . date('Y') . '-' . $memberId);
    } catch (Throwable $ex) {
    }
}

/* ================= Tagesbelohnung ================= */

function v11DailyRewardTable(): array
{
    return [1 => 10, 2 => 15, 3 => 20, 4 => 25, 5 => 30, 6 => 40, 7 => 75];
}

function v11DailyRewardState(int $memberId): array
{
    $claimedToday = false;
    $streak = 0;
    if (v11Ready('daily_rewards')) {
        try {
            $stmt = getPDO()->prepare('SELECT reward_date, day_index FROM {daily_rewards} WHERE member_id = :m ORDER BY reward_date DESC LIMIT 14');
            $stmt->execute([':m' => $memberId]);
            $rows = $stmt->fetchAll();
            $claimedToday = $rows !== [] && $rows[0]['reward_date'] === date('Y-m-d');
            $expect = $claimedToday ? strtotime('today') : strtotime('yesterday');
            foreach ($rows as $r) {
                if (strtotime((string) $r['reward_date']) === $expect) {
                    $streak++;
                    $expect -= 86400;
                } else {
                    break;
                }
            }
        } catch (Throwable $ex) {
        }
    }
    $nextDay = $claimedToday ? (($streak - 1) % 7) + 1 : ($streak % 7) + 1;
    return ['claimed_today' => $claimedToday, 'streak' => $streak, 'next_day' => $nextDay,
        'next_points' => v11DailyRewardTable()[$nextDay]];
}

function v11DailyRewardClaim(int $memberId): array
{
    if (!v11Enabled('daily_reward') || !v11Ready('daily_rewards')) {
        return ['ok' => false, 'error' => 'Tagesbelohnung ist deaktiviert.'];
    }
    $state = v11DailyRewardState($memberId);
    if ($state['claimed_today']) {
        return ['ok' => false, 'error' => 'Heute schon abgeholt — morgen gibt es die nächste Belohnung.'];
    }
    $day = $state['next_day'];
    $points = $state['next_points'];
    try {
        getPDO()->prepare('INSERT INTO {daily_rewards} (member_id, reward_date, day_index, points) VALUES (:m, CURDATE(), :d, :p)')
            ->execute([':m' => $memberId, ':d' => $day, ':p' => $points]);
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Heute schon abgeholt.'];
    }
    awardPoints($memberId, 'tagesbelohnung', $points, 'daily-reward-' . date('Y-m-d') . '-' . $memberId);
    return ['ok' => true, 'msg' => '🎁 Tag ' . $day . ': +' . $points . ' Punkte abgeholt!'];
}

/* ================= Umfrage der Woche ================= */

function v11WeekKey(): string
{
    return date('o-\WW');
}

function v11WeeklyPoll(): ?array
{
    if (!v11Ready('weekly_polls')) {
        return null;
    }
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {weekly_polls} WHERE week_key = :w LIMIT 1');
        $stmt->execute([':w' => v11WeekKey()]);
        $poll = $stmt->fetch();
        if ($poll === false) {
            return null;
        }
        $opts = getPDO()->prepare('SELECT o.*, (SELECT COUNT(*) FROM {weekly_poll_votes} v WHERE v.option_id = o.id) AS votes FROM {weekly_poll_options} o WHERE o.poll_id = :p ORDER BY o.sort_order ASC, o.id ASC');
        $opts->execute([':p' => (int) $poll['id']]);
        $poll['options'] = $opts->fetchAll();
        $poll['total'] = array_sum(array_column($poll['options'], 'votes'));
        return $poll;
    } catch (Throwable $ex) {
        return null;
    }
}

function v11WeeklyPollCreate(array $me, string $question, array $options): array
{
    if (!v11IsTeam($me)) {
        return ['ok' => false, 'error' => 'Nur Team-Mitglieder können die Wochenumfrage erstellen.'];
    }
    $options = array_values(array_filter(array_map('trim', $options), static fn($o) => $o !== ''));
    if (trim($question) === '' || count($options) < 2 || count($options) > 8) {
        return ['ok' => false, 'error' => 'Bitte Frage und 2–8 Antworten angeben.'];
    }
    if (v11WeeklyPoll() !== null) {
        return ['ok' => false, 'error' => 'Für diese Woche gibt es schon eine Umfrage.'];
    }
    $pdo = getPDO();
    $ends = date('Y-m-d 23:59:59', strtotime('sunday this week'));
    $pdo->prepare('INSERT INTO {weekly_polls} (week_key, question, created_by, ends_at) VALUES (:w,:q,:c,:e)')
        ->execute([':w' => v11WeekKey(), ':q' => mb_substr(trim($question), 0, 255), ':c' => (int) $me['id'], ':e' => $ends]);
    $pollId = (int) $pdo->lastInsertId();
    foreach ($options as $i => $label) {
        $pdo->prepare('INSERT INTO {weekly_poll_options} (poll_id, label, sort_order) VALUES (:p,:l,:s)')
            ->execute([':p' => $pollId, ':l' => mb_substr($label, 0, 150), ':s' => $i]);
    }
    return ['ok' => true, 'msg' => 'Umfrage der Woche erstellt!'];
}

function v11WeeklyPollVote(int $memberId, int $optionId): array
{
    $poll = v11WeeklyPoll();
    if ($poll === null) {
        return ['ok' => false, 'error' => 'Keine aktive Wochenumfrage.'];
    }
    $valid = array_column($poll['options'], 'id');
    if (!in_array($optionId, array_map('intval', $valid), true)) {
        return ['ok' => false, 'error' => 'Ungültige Antwort.'];
    }
    getPDO()->prepare('INSERT INTO {weekly_poll_votes} (poll_id, option_id, member_id) VALUES (:p,:o,:m) ON DUPLICATE KEY UPDATE option_id = VALUES(option_id)')
        ->execute([':p' => (int) $poll['id'], ':o' => $optionId, ':m' => $memberId]);
    return ['ok' => true, 'msg' => 'Stimme gezählt — du kannst sie bis Sonntag ändern.'];
}

/* ================= Mitspieler-Suche (LFG) ================= */

function v11LfgList(): array
{
    try {
        return getPDO()->query("SELECT l.*, m.username, m.display_name, (SELECT COUNT(*) FROM {lfg_interests} i WHERE i.lfg_id = l.id) AS interested FROM {lfg_posts} l JOIN {members} m ON m.id = l.member_id WHERE l.status = 'open' AND l.expires_at > NOW() ORDER BY l.created_at DESC LIMIT 50")->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function v11LfgCreate(int $memberId, array $in): array
{
    $games = ['Fortnite', 'Valorant', 'Minecraft', 'CS2', 'Rocket League'];
    $game = in_array((string) ($in['game'] ?? ''), $games, true) ? (string) $in['game'] : 'Minecraft';
    $mode = in_array((string) ($in['mode'] ?? ''), ['Ranked', 'Casual', 'Turnier'], true) ? (string) $in['mode'] : 'Casual';
    $size = max(2, min(10, (int) ($in['size'] ?? 2)));
    $hours = max(1, min(72, (int) ($in['hours'] ?? 6)));
    getPDO()->prepare('INSERT INTO {lfg_posts} (member_id, game, mode, `size`, skill, mic, region, note, expires_at) VALUES (:m,:g,:mo,:s,:sk,:mic,:r,:n, DATE_ADD(NOW(), INTERVAL :h HOUR))')
        ->execute([':m' => $memberId, ':g' => $game, ':mo' => $mode, ':s' => $size,
            ':sk' => mb_substr(trim((string) ($in['skill'] ?? '')), 0, 50), ':mic' => !empty($in['mic']) ? 1 : 0,
            ':r' => mb_substr(trim((string) ($in['region'] ?? '')), 0, 50),
            ':n' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 200), ':h' => $hours]);
    return ['ok' => true, 'msg' => 'Mitspieler-Suche veröffentlicht — viel Erfolg!'];
}

function v11LfgInterest(int $memberId, int $lfgId): array
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM {lfg_posts} WHERE id = :id AND status = 'open' AND expires_at > NOW() LIMIT 1");
    $stmt->execute([':id' => $lfgId]);
    $post = $stmt->fetch();
    if ($post === false) {
        return ['ok' => false, 'error' => 'Diese Suche ist nicht mehr offen.'];
    }
    if ((int) $post['member_id'] === $memberId) {
        $pdo->prepare("UPDATE {lfg_posts} SET status = 'closed' WHERE id = :id")->execute([':id' => $lfgId]);
        return ['ok' => true, 'msg' => 'Deine Suche wurde geschlossen.'];
    }
    $pdo->prepare('INSERT IGNORE INTO {lfg_interests} (lfg_id, member_id) VALUES (:l,:m)')
        ->execute([':l' => $lfgId, ':m' => $memberId]);
    require_once __DIR__ . '/notifications.php';
    notifyMember((int) $post['member_id'], 'system', $memberId, $lfgId,
        '🎮 Jemand möchte bei deiner Mitspieler-Suche (' . $post['game'] . ') mitmachen!', 'mitspieler.php');
    return ['ok' => true, 'msg' => 'Interesse gemeldet — der Ersteller wurde benachrichtigt.'];
}

/* ================= Profil-Gästebuch ================= */

function v11GuestbookEntries(int $profileId, int $limit = 30): array
{
    if (!v11Ready('profile_guestbook')) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare('SELECT g.*, m.username, m.display_name FROM {profile_guestbook} g JOIN {members} m ON m.id = g.author_id WHERE g.profile_member_id = :p ORDER BY g.id DESC LIMIT ' . max(1, min(100, $limit)));
        $stmt->execute([':p' => $profileId]);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function v11GuestbookAdd(int $authorId, int $profileId, string $message): array
{
    $message = trim($message);
    if ($message === '' || mb_strlen($message) > 500) {
        return ['ok' => false, 'error' => 'Bitte eine Nachricht mit max. 500 Zeichen schreiben.'];
    }
    if ($authorId === $profileId) {
        return ['ok' => false, 'error' => 'Ins eigene Gästebuch kannst du nicht schreiben.'];
    }
    getPDO()->prepare('INSERT INTO {profile_guestbook} (profile_member_id, author_id, message) VALUES (:p,:a,:m)')
        ->execute([':p' => $profileId, ':a' => $authorId, ':m' => $message]);
    require_once __DIR__ . '/notifications.php';
    notifyMember($profileId, 'profile_answer', $authorId, (int) getPDO()->lastInsertId(),
        '📖 Neuer Eintrag in deinem Profil-Gästebuch!', 'mein-profil.php');
    return ['ok' => true, 'msg' => 'Gästebuch-Eintrag veröffentlicht.'];
}

function v11GuestbookDelete(array $me, int $entryId): array
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT * FROM {profile_guestbook} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $entryId]);
    $row = $stmt->fetch();
    if ($row === false) {
        return ['ok' => false, 'error' => 'Eintrag nicht gefunden.'];
    }
    if ((int) $row['author_id'] !== (int) $me['id'] && (int) $row['profile_member_id'] !== (int) $me['id'] && !v11IsTeam($me)) {
        return ['ok' => false, 'error' => 'Du darfst diesen Eintrag nicht löschen.'];
    }
    $pdo->prepare('DELETE FROM {profile_guestbook} WHERE id = :id')->execute([':id' => $entryId]);
    return ['ok' => true, 'msg' => 'Eintrag gelöscht.'];
}

/* ================= Clip-Playlists ================= */

function v11Playlists(int $memberId): array
{
    if (!v11Ready('clip_playlists')) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare("SELECT p.*, m.username, (SELECT COUNT(*) FROM {clip_playlist_items} i WHERE i.playlist_id = p.id) AS clip_count FROM {clip_playlists} p JOIN {members} m ON m.id = p.member_id WHERE p.member_id = :m OR p.visibility = 'members' ORDER BY p.created_at DESC LIMIT 50");
        $stmt->execute([':m' => $memberId]);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function v11PlaylistCreate(int $memberId, string $title, string $desc, string $visibility): array
{
    $title = trim($title);
    if ($title === '' || mb_strlen($title) > 120) {
        return ['ok' => false, 'error' => 'Bitte einen Titel mit max. 120 Zeichen angeben.'];
    }
    getPDO()->prepare('INSERT INTO {clip_playlists} (member_id, title, description, visibility) VALUES (:m,:t,:d,:v)')
        ->execute([':m' => $memberId, ':t' => $title, ':d' => mb_substr(trim($desc), 0, 300),
            ':v' => $visibility === 'private' ? 'private' : 'members']);
    return ['ok' => true, 'msg' => 'Playlist „' . $title . '“ erstellt.'];
}

function v11PlaylistAddClip(int $memberId, int $playlistId, int $clipId): array
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT id FROM {clip_playlists} WHERE id = :id AND member_id = :m LIMIT 1');
    $stmt->execute([':id' => $playlistId, ':m' => $memberId]);
    if ($stmt->fetch() === false) {
        return ['ok' => false, 'error' => 'Playlist nicht gefunden.'];
    }
    $clip = $pdo->prepare('SELECT id FROM {clips} WHERE id = :id LIMIT 1');
    $clip->execute([':id' => $clipId]);
    if ($clip->fetch() === false) {
        return ['ok' => false, 'error' => 'Clip nicht gefunden.'];
    }
    $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order),0) FROM {clip_playlist_items} WHERE playlist_id = :p');
    $maxStmt->execute([':p' => $playlistId]);
    $pdo->prepare('INSERT IGNORE INTO {clip_playlist_items} (playlist_id, clip_id, sort_order) VALUES (:p,:c,:s)')
        ->execute([':p' => $playlistId, ':c' => $clipId, ':s' => (int) $maxStmt->fetchColumn() + 1]);
    return ['ok' => true, 'msg' => 'Clip zur Playlist hinzugefügt.'];
}

function v11PlaylistClips(int $memberId, int $playlistId): array
{
    try {
        $stmt = getPDO()->prepare("SELECT c.*, m.username FROM {clip_playlist_items} i JOIN {clips} c ON c.id = i.clip_id JOIN {members} m ON m.id = c.member_id JOIN {clip_playlists} p ON p.id = i.playlist_id WHERE i.playlist_id = :p AND (p.member_id = :m OR p.visibility = 'members') ORDER BY i.sort_order ASC, c.id ASC");
        $stmt->execute([':p' => $playlistId, ':m' => $memberId]);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function v11PlaylistDelete(int $memberId, int $playlistId): array
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('DELETE FROM {clip_playlists} WHERE id = :id AND member_id = :m');
    $stmt->execute([':id' => $playlistId, ':m' => $memberId]);
    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'error' => 'Playlist nicht gefunden.'];
    }
    $pdo->prepare('DELETE FROM {clip_playlist_items} WHERE playlist_id = :id')->execute([':id' => $playlistId]);
    return ['ok' => true, 'msg' => 'Playlist gelöscht.'];
}

/** Alle Lazy-Checks für ein eingeloggtes Mitglied (kein Cron nötig). */
function v11LazyChecks(int $memberId): void
{
    static $done = false;
    if ($done || $memberId <= 0) {
        return;
    }
    $done = true;
    v11LazyStreamReminders($memberId);
    v11LazyBirthday($memberId);
}
