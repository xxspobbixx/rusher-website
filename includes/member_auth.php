<?php
// Mitglieder-Auth (v3) — getrennt vom Admin-Login in includes/auth.php.
// Admins stehen in der Tabelle `users`, Mitglieder in `members`.
// Ein Admin kann sich hier NICHT einloggen (und umgekehrt), außer er hat
// zusätzlich einen eigenen Member-Account.
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/security.php'; // v6.4: 2FA, Sitzungen, Flood-Schutz
require_once __DIR__ . '/security.php'; // v6.4: 2FA, Sitzungen, Flood-Schutz
require_once __DIR__ . '/ip_bans.php'; // visitorIp() / isIpBanned() / ipBanCheck()
require_once __DIR__ . '/permissions.php'; // Gruppen & Berechtigungen (v6.3)
require_once __DIR__ . '/notifications.php'; // Benachrichtigungs-Glocke (v6.3)
require_once __DIR__ . '/email_confirmation.php'; // v7.6: E-Mail-Bestätigung
require_once __DIR__ . '/email_2fa.php'; // v10.0.0
require_once __DIR__ . '/welcome.php'; // v7.6: Willkommens-Ablauf

/** Aktuell eingeloggtes Mitglied (oder null). Lädt frisch aus der DB. */
function currentMember(): ?array
{
    if (empty($_SESSION['member_id'])) {
        return null;
    }
    // v6.4: Wurde diese Sitzung widerrufen („Alle anderen Sitzungen
    // abmelden“ auf einem anderen Gerät), gilt sie als ausgeloggt.
    if (!sessionRecordStillValid('member')) {
        unset($_SESSION['member_id'], $_SESSION['member_username'], $_SESSION['member_role'], $_SESSION['member_activity_updated']);
        return null;
    }
    // v6.4: Wurde diese Sitzung widerrufen („Alle anderen Sitzungen
    // abmelden“ auf einem anderen Gerät), gilt sie als ausgeloggt.
    if (!sessionRecordStillValid('member')) {
        unset($_SESSION['member_id'], $_SESSION['member_username'], $_SESSION['member_role'], $_SESSION['member_activity_updated']);
        return null;
    }
    $stmt = getPDO()->prepare('SELECT * FROM {members} WHERE id = :id AND status = \'active\' LIMIT 1');
    $stmt->execute([':id' => (int) $_SESSION['member_id']]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function isMemberLoggedIn(): bool
{
    return currentMember() !== null;
}

/** Umleitung auf die Mitglieder-Loginseite, wenn nicht eingeloggt. */
function requireMemberLogin(string $notice = ''): void
{
    if (!isMemberLoggedIn()) {
        if ($notice !== '') {
            $_SESSION['login_notice'] = $notice;
        }
        $next = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $url = 'login.php';
        if ($next !== '') {
            $path = parse_url($next, PHP_URL_PATH) ?? '';
            $file = basename($path);
            if ($file !== '' && str_ends_with($file, '.php')) {
                $url .= '?next=' . urlencode($file . (parse_url($next, PHP_URL_QUERY) ? '?' . parse_url($next, PHP_URL_QUERY) : ''));
            }
        }
        header('Location: ' . $url);
        exit;
    }
}


/** v7.9: Startseite nach dem Mitglieder-Login (Einstellung
 *  login_landing, Admin → System → Einstellungen): 'wall' ist der
 *  Standard (Florian: „die Wall-Seite nach dem Login als
 *  Startseite“), alternativ 'index' (Startseite) oder 'profil'.
 *  Ein ausdrückliches ?next=… hat immer Vorrang (login.php). */
function loginLandingPage(): string
{
    return match (setting('login_landing', 'wall')) {
        'index' => 'index.php',
        'profil' => 'mein-profil.php',
        default => 'wall.php',
    };
}

/** v4: Ist ein Bereich für Gäste öffentlich geschaltet (Admin-Einstellung)? */
function isAreaPublic(string $key): bool
{
    return settingBool($key, false);
}

/** v4: Login-Pflicht für einen Bereich prüfen. */
function requireMemberArea(string $key, string $label): void
{
    if (isAreaPublic($key)) {
        return;
    }
    requireMemberLogin('Bitte einloggen, um ' . $label . ' zu sehen.');
}

/** v4: Ist der Panel-Admin (Tabelle users) gerade eingeloggt? */
function isPanelAdmin(): bool
{
    return !empty($_SESSION['admin_id']);
}

/** v4: Freundschafts-Status ('none'/'pending_sent'/'pending_received'/'friends'). */
function getFriendStatus(int $me, int $other): string
{
    if ($me <= 0 || $other <= 0 || $me === $other) {
        return 'none';
    }
    // Hinweis: PDO ohne emulierte Prepares erlaubt einen benannten
    // Platzhalter nicht zweimal — deshalb :a1/:b1 und :a2/:b2.
    $stmt = getPDO()->prepare('SELECT requester_id, status FROM {friends} WHERE ((requester_id = :a1 AND addressee_id = :b1) OR (requester_id = :a2 AND addressee_id = :b2)) LIMIT 1');
    $stmt->execute([':a1' => $me, ':b1' => $other, ':a2' => $other, ':b2' => $me]);
    $row = $stmt->fetch();
    if ($row === false) {
        return 'none';
    }
    if (($row['status'] ?? '') === 'accepted') {
        return 'friends';
    }
    return (int) $row['requester_id'] === $me ? 'pending_sent' : 'pending_received';
}

function isFriend(int $me, int $other): bool
{
    return getFriendStatus($me, $other) === 'friends';
}

/** v4: Hat $a den $b blockiert (oder umgekehrt)? */
function isBlockedBetween(int $a, int $b): bool
{
    if ($a <= 0 || $b <= 0) {
        return false;
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {blocks} WHERE (blocker_id = :a1 AND blocked_id = :b1) OR (blocker_id = :a2 AND blocked_id = :b2)');
        $stmt->execute([':a1' => $a, ':b1' => $b, ':a2' => $b, ':b2' => $a]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/** v4: Darf $viewer das Profil von $target sehen? */
function canViewMemberProfile(?array $viewer, array $target): bool
{
    if (($target['status'] ?? 'active') !== 'active' && !($viewer !== null && (int)$viewer['id']===(int)$target['id'])) return false;
    if (function_exists('privacyAllows')) { try { return privacyAllows($viewer,$target,'privacy_profile'); } catch(Throwable $e) {} }
    if ($viewer !== null && (int) $viewer['id'] === (int) $target['id']) {
        return true;
    }
    if ($viewer === null) {
        // Gäste (nur wenn der Admin members_public eingeschaltet hat):
        // nur Profile mit Sichtbarkeit 'members' — nie 'friends'/'private'.
        $vis0 = (string) ($target['profile_visibility'] ?? 'members');
        return ($vis0 === '' || $vis0 === 'members') && (int) ($target['is_public'] ?? 1) === 1;
    }
    if (isBlockedBetween((int) $viewer['id'], (int) $target['id'])) {
        return false;
    }
    $vis = (string) ($target['profile_visibility'] ?? 'members');
    if ($vis === '' || $vis === 'members') {
        return (int) ($target['is_public'] ?? 1) === 1;
    }
    if ($vis === 'private') {
        return false;
    }
    if ($vis === 'friends') {
        return isFriend((int) $viewer['id'], (int) $target['id']);
    }
    return false;
}

/** v4: Sichtbarkeits-Label für die Anzeige (Dashboard / Admin). */
function profileVisibilityLabel(array $member): string
{
    $vis = (string) ($member['profile_visibility'] ?? 'members');
    if ((int) ($member['is_public'] ?? 1) === 0) {
        $vis = 'private';
    }
    return match ($vis) {
        'friends' => 'Nur Freunde',
        'private' => 'Nur für mich (versteckt)',
        default => 'Für eingeloggte Mitglieder',
    };
}

/** v4: Rahmen-Auswahl (nur diese Werte sind erlaubt). */
function validFrameStyles(): array
{
    return ['none', 'gold', 'neon', 'minimal'];
}

function isValidFrameStyle(string $frame): bool
{
    return in_array($frame, validFrameStyles(), true);
}

/** v4: Cover-Farbe prüfen (#rrggbb oder leer). */
function isValidCoverColor(string $color): bool
{
    $color = trim($color);
    return $color === '' || (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $color);
}

/** Mitglied einloggen: Session-Regenerierung + last_login setzen. */
function memberLogin(array $member): void
{
    session_regenerate_id(true);
    $_SESSION['member_id'] = (int) $member['id'];
    $_SESSION['member_username'] = (string) $member['username'];
    $_SESSION['member_role'] = (string) $member['role'];
    $_SESSION['demo_member'] = !empty($member['is_demo']);
    $_SESSION['member_activity_updated'] = time();
    // v6.5: Vorheriges last_login merken (für „Was ist neu" — sonst wäre
    // „seit letztem Login" nach dem Update von last_login immer leer).
    $_SESSION['member_prev_login'] = (string) ($member['last_login'] ?? '');
    // v6.4: Sitzung in user_sessions anlegen (Login-Verlauf/Sitzungen).
    createSessionRecord('member', (int) $member['id']);
    $stmt = getPDO()->prepare('UPDATE {members} SET last_login = NOW(), last_activity = NOW() WHERE id = :id');
    $stmt->execute([':id' => (int) $member['id']]);
    // v7.0: Tagesbonus + Login-Streak + Badges — nur wenn die v7.0-Spalten
    // da sind (alte DB ohne Migration). Darf den Login nie brechen.
    try {
        if (function_exists('memberColumnExists') && memberColumnExists('login_streak')) {
            require_once __DIR__ . '/gamification.php';
            $streakInfo = v70ProcessDailyLogin($member);
            if (!empty($streakInfo['bonus'])) {
                $_SESSION['r2510_daily_bonus'] = $streakInfo;
            }
        }
    } catch (Throwable $ex) {
    }
}

/** Mitglieder-Logout: nur die Member-Session entfernen (Admin-Session bleibt). */
function memberLogout(): void
{
    // v6.4: Sitzungs-Datensatz löschen.
    deleteSessionRecord('member');
    unset($_SESSION['member_id'], $_SESSION['member_username'], $_SESSION['member_role'], $_SESSION['member_activity_updated'], $_SESSION['demo_member']);
}

/** Rolle des eingeloggten Mitglieds (member/moderator/admin) oder ''. */
function memberRole(): string
{
    $m = currentMember();
    return $m ? (string) $m['role'] : '';
}

function memberHasRole(string $role): bool
{
    return memberRole() === $role;
}

/** Moderator-Rechte: Rolle moderator oder admin (Mitglieder-Rolle!). */
function isMemberModerator(): bool
{
    // v6.3: Gruppe Mod/Admin zählt (group_id führend, role als Fallback).
    return isGroupModerator(currentMember());
}

/**
 * last_activity aktualisieren (max. alle 5 Minuten, damit nicht jeder
 * Seitenaufruf einen DB-Write auslöst). Wird aus dem Header aufgerufen.
 */
function touchMemberActivity(): void
{
    if (empty($_SESSION['member_id'])) {
        return;
    }
    $last = (int) ($_SESSION['member_activity_updated'] ?? 0);
    if (time() - $last < 60) {
        return;
    }
    $_SESSION['member_activity_updated'] = time();
    try {
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $labels = ['wall.php'=>'auf der Wall','gruppen.php'=>'bei den Gruppen','gruppe.php'=>'in einer Gruppe','chat.php'=>'im Chat','forum.php'=>'im Forum','forum-thema.php'=>'im Forum','clips.php'=>'bei den Clips','events.php'=>'bei den Events','freunde.php'=>'bei den Freunden','profil.php'=>'auf einem Profil','shop.php'=>'im Punkte-Shop','games.php'=>'bei den Spielen','index.php'=>'auf der Startseite'];
        $activity = $labels[$script] ?? 'in der Community';
        try { $stmt = getPDO()->prepare('UPDATE {members} SET last_activity = NOW(), current_activity = IF(invisible_mode=1,\'\',:a), activity_updated_at = NOW() WHERE id = :id'); $stmt->execute([':a'=>$activity,':id'=>(int)$_SESSION['member_id']]); }
        catch (Throwable $ex2) { $stmt = getPDO()->prepare('UPDATE {members} SET last_activity = NOW() WHERE id = :id'); $stmt->execute([':id' => (int) $_SESSION['member_id']]); }
    } catch (Throwable $ex) {
        // Aktivitäts-Update darf die Seite nie brechen.
    }
    // v6.4: auch die Sitzungs-Aktivität aktualisieren (gedrosselt).
    touchSessionRecord('member');
    // v6.4: auch die Sitzungs-Aktivität aktualisieren (gedrosselt).
    touchSessionRecord('member');
}

/** Mitglied per Benutzername laden (nur aktive, für Login/Profil). */
function getMemberByUsername(string $username, bool $onlyActive = true): ?array
{
    $sql = 'SELECT * FROM {members} WHERE username = :u';
    if ($onlyActive) {
        $sql .= ' AND status = \'active\'';
    }
    $sql .= ' LIMIT 1';
    $stmt = getPDO()->prepare($sql);
    $stmt->execute([':u' => $username]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** Öffentlich sichtbares Mitglied per Benutzername (Liste/Profil). */
function getMemberForProfile(string $username): ?array
{
    // v4: Profil-Ziel laden (Sichtbarkeit prüft canViewMemberProfile() danach).
    $stmt = getPDO()->prepare("SELECT * FROM {members} WHERE username = :u AND status = 'active' LIMIT 1");
    $stmt->execute([':u' => $username]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function getPublicMemberByUsername(string $username): ?array
{
    $stmt = getPDO()->prepare("SELECT * FROM {members} WHERE username = :u AND status = 'active' AND is_public = 1 LIMIT 1");
    $stmt->execute([':u' => $username]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** Initialen für den CSS-Avatar (z. B. "PP" für PixelPal). */
function memberInitials(array $member): string
{
    $name = trim((string) ($member['display_name'] ?? $member['username'] ?? ''));
    if ($name === '') {
        return '?';
    }
    $parts = preg_split('/[\s\-_]+/', $name) ?: [];
    $initials = '';
    foreach ($parts as $p) {
        if ($p !== '') {
            $initials .= mb_strtoupper(mb_substr($p, 0, 1, 'UTF-8'), 'UTF-8');
        }
        if (mb_strlen($initials, 'UTF-8') >= 2) {
            break;
        }
    }
    return $initials !== '' ? $initials : '?';
}

/** Avatar-URL prüfen: leer oder http(s) + Bild-Endung (kein Upload in v3). */
function isValidAvatarUrl(string $url): bool
{
    $url = trim($url);
    if ($url === '') {
        return true;
    }
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return false;
    }
    $path = (string) parse_url($url, PHP_URL_PATH);
    return (bool) preg_match('/\.(jpe?g|png|gif|webp)$/i', $path);
}

/** Optionale Profil-Links prüfen (leer oder http(s)-URL). */
function isValidProfileUrl(string $url): bool
{
    $url = trim($url);
    if ($url === '') {
        return true;
    }
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true);
}

/** Deutschen Rollen-Namen für die Anzeige. */
function memberRoleLabel(string $role): string
{
    return match ($role) {
        'admin' => 'Admin',
        'moderator' => 'Moderator',
        default => 'Mitglied',
    };
}

/** Benutzername-Regel: 3–20 Zeichen, nur Buchstaben/Zahlen/_/-. */
function isValidMemberUsername(string $username): bool
{
    return (bool) preg_match('/^[A-Za-z0-9_-]{3,20}$/', $username);
}

/** "Zuletzt online"-Text aus last_login/last_activity. */
function memberLastSeen(?string $lastActivity, ?string $lastLogin, bool $invisible = false): string
{
    // v4: unsichtbar geschaltete Mitglieder verraten keine "Zuletzt online"-Zeit.
    if ($invisible) {
        return 'unsichtbar';
    }
    $when = $lastActivity ?: $lastLogin;
    if (!$when) {
        return 'noch nie';
    }
    $ts = strtotime($when);
    if ($ts === false) {
        return '';
    }
    $diff = time() - $ts;
    if ($diff < 900) {
        return 'jetzt online';
    }
    if ($diff < 3600) {
        return 'vor ' . max(1, (int) floor($diff / 60)) . ' Min.';
    }
    if ($diff < 86400) {
        return 'vor ' . max(1, (int) floor($diff / 3600)) . ' Std.';
    }
    return formatDate($when);
}

/** Ist das Mitglied gerade online (Aktivität in den letzten 15 Min.)? */
function memberIsOnline(?string $lastActivity, bool $invisible = false): bool
{
    if ($invisible) {
        return false;
    }
    if (!$lastActivity) {
        return false;
    }
    $ts = strtotime($lastActivity);
    return $ts !== false && (time() - $ts) < 900;
}
