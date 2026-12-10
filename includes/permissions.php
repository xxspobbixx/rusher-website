<?php
// v6.3: Gruppen & Berechtigungen — Matrix in der DB (Tabellen
// `member_groups` / `group_permissions`, Verwaltung: admin/gruppen.php,
// admin/berechtigungen.php). members.group_id ist führend, die alte
// role-Spalte bleibt Fallback. Die Admin-Gruppe hat immer alle Rechte.
// Mod bekommt KEINEN Admin-Panel-Zugang (nur Moderation im Frontend).
// Fallback: Fehlen die Tabellen (alte DB ohne Migration) oder ist eine
// Gruppe leer, gelten die eingebauten Standard-Gruppen/Rechte nach role.
declare(strict_types=1);

/** Alle Berechtigungen: key => [Bereich, Label]. */
function permissionList(): array
{
    return [
        'wall_post' => ['Wall', 'Beiträge schreiben'],
        'wall_video' => ['Wall', 'Beiträge mit Video-Link'],
        'wall_delete_own' => ['Wall', 'Eigene Beiträge löschen'],
        'wall_delete_other' => ['Wall', 'Fremde Beiträge löschen'],
        'wall_like' => ['Wall', 'Beiträge liken'],
        'wall_repost' => ['Wall', 'Beiträge reposten'],
        'wall_comment' => ['Wall', 'Beiträge kommentieren'],
        'wall_comment_delete' => ['Wall', 'Fremde Kommentare löschen'],
        'wall_comment_like' => ['Wall', 'Kommentare liken'],
        'shoutbox_post' => ['Shoutbox', 'Schreiben'],
        'shoutbox_delete_other' => ['Shoutbox', 'Fremde Einträge löschen'],
        'guestbook_post' => ['Gästebuch', 'Schreiben'],
        'guestbook_approve' => ['Gästebuch', 'Einträge freigeben'],
        'feedback_post' => ['Feedback', 'Posten'],
        'feedback_like' => ['Feedback', 'Liken'],
        'feedback_set_status' => ['Feedback', 'Status setzen'],
        'clips_share' => ['Clips', 'Teilen'],
        'clips_hide_other' => ['Clips', 'Fremde ausblenden'],
        'friends_request' => ['Freunde', 'Anfragen senden'],
        'nachrichten' => ['Nachrichten', 'Private Nachrichten schreiben'],
        'chat_gruppen' => ['Community', 'Gruppen-Chats erstellen'], // v7.0
        'friends_accept' => ['Freunde', 'Anfragen annehmen'],
        'squad_create' => ['Squad', 'Squad erstellen'],
        'squad_join' => ['Squad', 'Squad beitreten'],
        'squad_search_post' => ['Squad', 'Squad-Suche posten'],
        'profile_customize' => ['Profil', 'Profil anpassen (Cover/Titel/Rahmen)'],
        'profile_questions_ask' => ['Profil', 'Profil-Fragen stellen'],
        'profile_questions_answer' => ['Profil', 'Profil-Fragen beantworten'],
        'links_share' => ['Links', 'Links in Posts teilen'],
        'members_list_view' => ['Mitglieder', 'Mitgliederliste sehen'],
        'members_profiles_view' => ['Mitglieder', 'Profile sehen'],
        'admin_panel' => ['Admin-Panel', 'Zugang zum Admin-Panel (nur Admin)'],
        'forum_read' => ['Forum', 'Forum lesen'],
        // v6.8: feinere Berechtigungsschlüssel (Matrix in admin/berechtigungen.php).
        'admin.settings' => ['Admin-Panel', 'Einstellungen ändern'],
        'admin.users' => ['Admin-Panel', 'Admin-Benutzer verwalten'],
        'moderate.reports' => ['Moderation', 'Meldungen bearbeiten'],
        'moderate.ban' => ['Moderation', 'Mitglieder sperren'],
        'moderate.chat' => ['Moderation', 'Chat-Sperre verhängen'],
        'moderate.delete' => ['Moderation', 'Beiträge löschen'],
        'content.post' => ['Inhalte', 'Beiträge posten (Wall/Forum)'],
        'content.comment' => ['Inhalte', 'Kommentieren'],
        'content.upload' => ['Inhalte', 'Bilder hochladen'],
        'content.groups' => ['Inhalte', 'Squads/Gruppen erstellen'],
        'content.forum' => ['Inhalte', 'Forum nutzen'],
        'special.vip_badge' => ['Spezial', 'VIP-Badge anzeigen'],
        'special.bypass_slowmode' => ['Spezial', 'Flood-Schutz umgehen'],
        'forum_post' => ['Forum', 'Themen & Antworten schreiben'],
        'forum_moderate' => ['Forum', 'Forum moderieren (anpinnen/schließen/ausblenden)'],
        'events_participate' => ['Sonstiges', 'Events/Gewinnspiel teilnehmen'],
        // v7.0: Gamification + Community (Shop, Clips-Upload, Spiele, Umfragen, Wettbewerbe, LFG).
        'shop_kaufen' => ['Gamification', 'Im Punkte-Shop kaufen'],
        'clips_upload' => ['Clips', 'Videos hochladen'],
        'games_play' => ['Gamification', 'Mini-Spiele spielen'],
        'polls_vote' => ['Community', 'Bei Umfragen abstimmen'],
        'competitions_join' => ['Community', 'An Wettbewerben teilnehmen'],
        'lfg_post' => ['Squad', 'LFG-Einträge posten'],
        'quiz_play' => ['Sonstiges', 'Quiz spielen'],
        'newsletter' => ['Sonstiges', 'Newsletter'],
    ];
}

/** Eingebaute Standard-Gruppen (Fallback, wenn die DB-Tabellen fehlen). */
function defaultGroups(): array
{
    return [
        'admin' => ['id' => 1, 'name' => 'Admin', 'slug' => 'admin', 'color' => '#dc2626', 'badge_text' => 'ADMIN', 'badge_color' => '#ffffff', 'description' => 'Alle Rechte, Zugang zum Admin-Panel.', 'is_default' => 0, 'is_system' => 0, 'sort_order' => 1],
        'moderator' => ['id' => 2, 'name' => 'Moderator', 'slug' => 'moderator', 'color' => '#2563eb', 'badge_text' => 'MOD', 'badge_color' => '#ffffff', 'description' => 'Moderation im Frontend, kein Admin-Panel.', 'is_default' => 0, 'is_system' => 0, 'sort_order' => 2],
        'vip' => ['id' => 3, 'name' => 'VIP', 'slug' => 'vip', 'color' => '#9333ea', 'badge_text' => 'VIP', 'badge_color' => '#ffffff', 'description' => 'Besondere Mitglieder.', 'is_default' => 0, 'is_system' => 0, 'sort_order' => 3],
        'member' => ['id' => 4, 'name' => 'Member', 'slug' => 'member', 'color' => '#16a34a', 'badge_text' => 'MEMBER', 'badge_color' => '#ffffff', 'description' => 'Standardgruppe für neue Registrierungen.', 'is_default' => 1, 'is_system' => 0, 'sort_order' => 4],
        'guest' => ['id' => 5, 'name' => 'Gast', 'slug' => 'guest', 'color' => '#6b7280', 'badge_text' => 'GAST', 'badge_color' => '#ffffff', 'description' => 'Systemgruppe, nicht zuweisbar.', 'is_default' => 0, 'is_system' => 1, 'sort_order' => 5],
        'banned' => ['id' => 6, 'name' => 'Gesperrt', 'slug' => 'banned', 'color' => '#111827', 'badge_text' => 'GESPERRT', 'badge_color' => '#ffffff', 'description' => 'Systemgruppe ohne Rechte.', 'is_default' => 0, 'is_system' => 1, 'sort_order' => 6],
    ];
}

/** Eingebaute Standard-Rechte je Gruppen-Slug (Fallback). */
function defaultPermissions(string $slug): array
{
    // v6.8: neue Schlüssel — Mod darf moderieren, aber keine Admin-Einstellungen;
    // VIP/Member dürfen keine Moderation und keine Admin-Einstellungen; Member
    // bekommt kein VIP-Badge, niemand außer Admin/Mod umgeht den Flood-Schutz.
    $deny = [
        'moderator' => ['feedback_set_status', 'admin_panel', 'admin.settings', 'admin.users', 'special.bypass_slowmode'],
        'vip' => ['wall_delete_other', 'wall_comment_delete', 'shoutbox_delete_other', 'guestbook_approve', 'feedback_set_status', 'clips_hide_other', 'forum_moderate', 'admin_panel', 'admin.settings', 'admin.users', 'moderate.reports', 'moderate.ban', 'moderate.chat', 'moderate.delete', 'special.bypass_slowmode'],
        'member' => ['wall_delete_other', 'wall_comment_delete', 'shoutbox_delete_other', 'guestbook_approve', 'feedback_set_status', 'clips_hide_other', 'forum_moderate', 'admin_panel', 'admin.settings', 'admin.users', 'moderate.reports', 'moderate.ban', 'moderate.chat', 'moderate.delete', 'special.vip_badge', 'special.bypass_slowmode'],
        'guest' => null, // nur quiz_play + newsletter
        'banned' => 'none',
    ];
    if ($slug === 'admin') {
        return array_fill_keys(array_keys(permissionList()), true);
    }
    if ($slug === 'guest') {
        $out = array_fill_keys(array_keys(permissionList()), false);
        $out['quiz_play'] = true;
        $out['newsletter'] = true;
        return $out;
    }
    if ($slug === 'banned') {
        return array_fill_keys(array_keys(permissionList()), false);
    }
    $out = array_fill_keys(array_keys(permissionList()), true);
    foreach ($deny[$slug] ?? [] as $k) {
        $out[$k] = false;
    }
    return $out;
}

/** Alle Gruppen aus der DB (Fallback: Standard-Gruppen), sortiert. */
function allGroups(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    try {
        $rows = getPDO()->query('SELECT * FROM {member_groups} ORDER BY sort_order ASC, id ASC')->fetchAll();
        if ($rows !== []) {
            $cache = $rows;
            return $cache;
        }
    } catch (Throwable $ex) {
        // Tabelle fehlt → Fallback.
    }
    $cache = array_values(defaultGroups());
    return $cache;
}

/** Eine Gruppe nach ID (Fallback: Standard-Gruppe nach ID). */
function groupById(?int $id): ?array
{
    if ($id === null || $id <= 0) {
        return null;
    }
    foreach (allGroups() as $g) {
        if ((int) $g['id'] === $id) {
            return $g;
        }
    }
    return null;
}

/** Eine Gruppe nach Slug. */
function groupBySlug(string $slug): ?array
{
    foreach (allGroups() as $g) {
        if ((string) $g['slug'] === $slug) {
            return $g;
        }
    }
    return null;
}

/** Standardgruppe für neue Registrierungen (DB-Flag, sonst Member). */
function defaultGroup(): array
{
    foreach (allGroups() as $g) {
        if ((int) ($g['is_default'] ?? 0) === 1) {
            return $g;
        }
    }
    return groupBySlug('member') ?? defaultGroups()['member'];
}

/**
 * Gruppe eines Mitglieds: group_id ist führend; ohne group_id wird die
 * alte role gemappt (admin → Admin, moderator → Mod, sonst Member).
 * Gesperrte Mitglieder bekommen die Systemgruppe Gesperrt (keine Rechte).
 */
function memberGroup(?array $member): array
{
    if ($member === null) {
        return groupBySlug('guest') ?? defaultGroups()['guest'];
    }
    if (($member['status'] ?? 'active') === 'banned') {
        return groupBySlug('banned') ?? defaultGroups()['banned'];
    }
    $g = groupById(isset($member['group_id']) ? (int) $member['group_id'] : null);
    if ($g !== null) {
        return $g;
    }
    $role = (string) ($member['role'] ?? 'member');
    $slug = $role === 'admin' ? 'admin' : ($role === 'moderator' ? 'moderator' : 'member');
    return groupBySlug($slug) ?? defaultGroups()[$slug];
}

/** Berechtigungen einer Gruppe als key => bool (DB, sonst Fallback). */
function groupPermissions(array $group): array
{
    $slug = (string) ($group['slug'] ?? 'member');
    if ($slug === 'admin') {
        return array_fill_keys(array_keys(permissionList()), true);
    }
    try {
        $stmt = getPDO()->prepare('SELECT permission_key, allowed FROM {group_permissions} WHERE group_id = :g');
        $stmt->execute([':g' => (int) $group['id']]);
        $rows = $stmt->fetchAll();
        if ($rows !== []) {
            $out = array_fill_keys(array_keys(permissionList()), false);
            foreach ($rows as $r) {
                $out[(string) $r['permission_key']] = (int) $r['allowed'] === 1;
            }
            return $out;
        }
    } catch (Throwable $ex) {
        // Tabelle fehlt → Fallback.
    }
    return defaultPermissions($slug);
}

/** Darf dieses Mitglied (null = Gast) diese Berechtigung? */
function memberCan(?array $member, string $key): bool
{
    if (!array_key_exists($key, permissionList())) {
        return false;
    }
    if ($member !== null && ($member['status'] ?? 'active') === 'banned') {
        return false;
    }
    $perms = groupPermissions(memberGroup($member));
    return $perms[$key] ?? false;
}

/** Namen der Gruppen, die dieses Recht haben (für Fehlermeldungen). */
function permissionGroupsWith(string $key): array
{
    $names = [];
    foreach (allGroups() as $g) {
        if ((int) ($g['is_system'] ?? 0) === 1) {
            continue;
        }
        $perms = groupPermissions($g);
        if ($perms[$key] ?? false) {
            $names[] = (string) $g['name'];
        }
    }
    return $names;
}

/** Fehlermeldung bei fehlendem Recht: "Deine Gruppe darf das nicht." */
function memberCanError(?array $member, string $key): string
{
    $group = memberGroup($member);
    $with = permissionGroupsWith($key);
    $label = permissionList()[$key][1] ?? $key;
    $msg = 'Deine Gruppe „' . $group['name'] . '" darf das nicht (' . $label . ').';
    if ($with !== []) {
        $msg .= ' Das dürfen z.B. die Gruppen: ' . implode(', ', $with) . '.';
    }
    return $msg;
}

/** Badge-HTML für ein Mitglied (Gruppen-Farbe + Badge-Text), escaped. */
function groupBadgeHtml(?array $member): string
{
    $g = memberGroup($member);
    $text = trim((string) ($g['badge_text'] ?? ''));
    if ($text === '') {
        return '';
    }
    $bg = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($g['color'] ?? '')) ? (string) $g['color'] : '#16a34a';
    $fg = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($g['badge_color'] ?? '')) ? (string) $g['badge_color'] : '#ffffff';
    return '<span class="group-badge" style="background:' . e($bg) . ';color:' . e($fg) . '">' . e($text) . '</span>';
}

/** Badge-Vorschau für eine Gruppe (Admin-Seite, ohne Mitglied). */
function groupBadgePreview(array $group): string
{
    return groupBadgeHtml(['group_id' => (int) $group['id'], 'role' => 'member', 'status' => 'active']);
}

/** Ist das Mitglied Moderator (Gruppe Mod/Admin oder alte Rolle)? */
function isGroupModerator(?array $member): bool
{
    if ($member === null) {
        return false;
    }
    $slug = (string) (memberGroup($member)['slug'] ?? '');
    if ($slug === 'admin' || $slug === 'moderator') {
        return true;
    }
    return in_array((string) ($member['role'] ?? ''), ['admin', 'moderator'], true);
}
