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
        'guestbook_post' => ['Gästebuch', 'Schreiben'],
        'guestbook_approve' => ['Gästebuch', 'Einträge freigeben'],
        'feedback_post' => ['Feedback', 'Posten'],
        'feedback_like' => ['Feedback', 'Liken'],
        'feedback_set_status' => ['Feedback', 'Status setzen'],
        'clips_share' => ['Clips', 'Teilen'],
        'clips_hide_other' => ['Clips', 'Fremde ausblenden'],
        'friends_request' => ['Freunde', 'Anfragen senden'],
        'nachrichten' => ['Nachrichten', 'Private Nachrichten schreiben'],
        'chat_gruppen' => ['Community', 'Chat-Räume erstellen (seit v8.0.2 nur Admin-Panel)'], // v7.0, wirkungslos
        'friends_accept' => ['Freunde', 'Anfragen annehmen'],
        'squad_create' => ['Gruppe', 'Gruppe erstellen'],
        'squad_join' => ['Gruppe', 'Gruppe beitreten'],
        'squad_search_post' => ['Gruppe', 'Mitspieler-Suche posten'],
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
        'content.groups' => ['Inhalte', 'Gruppen erstellen'],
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
        'lfg_post' => ['Gruppe', 'LFG-Einträge posten'],
        'quiz_play' => ['Sonstiges', 'Quiz spielen'],
        'newsletter' => ['Sonstiges', 'Newsletter'],
        // v7.3: APK-Downloads.
        'apk_upload' => ['Inhalte', 'APKs hochladen'],
    ];
}

/** Eingebaute Standard-Gruppen (Fallback, wenn die DB-Tabellen fehlen). */
function defaultGroups(): array
{
    return [
        'admin' => ['id' => 1, 'name' => 'Admin', 'slug' => 'admin', 'icon' => '👑', 'nameplate' => '', 'parent_id' => null, 'color' => '#dc2626', 'badge_text' => 'ADMIN', 'badge_color' => '#ffffff', 'description' => 'Alle Rechte, Zugang zum Admin-Panel.', 'is_default' => 0, 'is_system' => 0, 'sort_order' => 1],
        'moderator' => ['id' => 2, 'name' => 'Moderator', 'slug' => 'moderator', 'icon' => '🛡️', 'nameplate' => '', 'parent_id' => null, 'color' => '#2563eb', 'badge_text' => 'MOD', 'badge_color' => '#ffffff', 'description' => 'Moderation im Frontend, kein Admin-Panel.', 'is_default' => 0, 'is_system' => 0, 'sort_order' => 2],
        'vip' => ['id' => 3, 'name' => 'VIP', 'slug' => 'vip', 'icon' => '⭐', 'nameplate' => '', 'parent_id' => null, 'color' => '#9333ea', 'badge_text' => 'VIP', 'badge_color' => '#ffffff', 'description' => 'Besondere Mitglieder.', 'is_default' => 0, 'is_system' => 0, 'sort_order' => 3],
        'member' => ['id' => 4, 'name' => 'Member', 'slug' => 'member', 'icon' => '👤', 'nameplate' => '', 'parent_id' => null, 'color' => '#16a34a', 'badge_text' => 'MEMBER', 'badge_color' => '#ffffff', 'description' => 'Standardgruppe für neue Registrierungen.', 'is_default' => 1, 'is_system' => 0, 'sort_order' => 4],
        'guest' => ['id' => 5, 'name' => 'Gast', 'slug' => 'guest', 'icon' => '👀', 'nameplate' => '', 'parent_id' => null, 'color' => '#6b7280', 'badge_text' => 'GAST', 'badge_color' => '#ffffff', 'description' => 'Systemgruppe, nicht zuweisbar.', 'is_default' => 0, 'is_system' => 1, 'sort_order' => 5],
        'banned' => ['id' => 6, 'name' => 'Gesperrt', 'slug' => 'banned', 'icon' => '⛔', 'nameplate' => '', 'parent_id' => null, 'color' => '#111827', 'badge_text' => 'GESPERRT', 'badge_color' => '#ffffff', 'description' => 'Systemgruppe ohne Rechte.', 'is_default' => 0, 'is_system' => 1, 'sort_order' => 6],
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
        'vip' => ['wall_delete_other', 'wall_comment_delete', 'guestbook_approve', 'feedback_set_status', 'clips_hide_other', 'forum_moderate', 'admin_panel', 'admin.settings', 'admin.users', 'moderate.reports', 'moderate.ban', 'moderate.chat', 'moderate.delete', 'special.bypass_slowmode'],
        'member' => ['wall_delete_other', 'wall_comment_delete', 'guestbook_approve', 'feedback_set_status', 'clips_hide_other', 'forum_moderate', 'admin_panel', 'admin.settings', 'admin.users', 'moderate.reports', 'moderate.ban', 'moderate.chat', 'moderate.delete', 'special.vip_badge', 'special.bypass_slowmode'],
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

/** Gefährliche Rechte: nur Admin-Gruppe, nie an andere vergebbar. */
function permissionDangerousKeys(): array
{
    return ['admin_panel', 'admin.settings', 'admin.users', 'moderate.ban'];
}

/** Rohwerte einer Gruppe: key => 1 erlauben, 0 verbieten, -1 erben. */
function groupPermissionStates(array $group): array
{
    $out = array_fill_keys(array_keys(permissionList()), -1);
    try {
        $stmt = getPDO()->prepare('SELECT permission_key, allowed FROM {group_permissions} WHERE group_id = :g');
        $stmt->execute([':g' => (int) $group['id']]);
        foreach ($stmt->fetchAll() as $r) {
            if (isset($out[(string) $r['permission_key']])) {
                $out[(string) $r['permission_key']] = max(-1, min(1, (int) $r['allowed']));
            }
        }
    } catch (Throwable $ex) {
    }
    return $out;
}

/**
 * Berechtigungen einer Gruppe als key => bool.
 * Tri-State: 1 erlauben, 0 verbieten, -1 von Eltern-Gruppe erben
 * (Kette mit Zyklus-Schutz), sonst Preset-Standard des Slugs.
 * Admin hat immer alles; gefährliche Rechte bleiben Admin-only.
 */
function groupPermissions(array $group, array $seen = []): array
{
    $slug = (string) ($group['slug'] ?? 'member');
    if ($slug === 'admin') {
        return array_fill_keys(array_keys(permissionList()), true);
    }
    $states = groupPermissionStates($group);
    $hasRows = in_array(0, $states, true) || in_array(1, $states, true);
    $parentPerms = null;
    $parentId = (int) ($group['parent_id'] ?? 0);
    if ($parentId > 0 && !isset($seen[$parentId]) && $parentId !== (int) ($group['id'] ?? 0)) {
        $parent = groupById($parentId);
        if ($parent !== null) {
            $seen[(int) ($group['id'] ?? 0)] = true;
            $parentPerms = groupPermissions($parent, $seen);
        }
    }
    if (!$hasRows && $parentPerms === null) {
        $out = defaultPermissions($slug);
    } else {
        $fallback = $parentPerms ?? defaultPermissions($slug);
        $out = [];
        foreach ($states as $key => $state) {
            $out[$key] = $state === 1 ? true : ($state === 0 ? false : !empty($fallback[$key]));
        }
    }
    foreach (permissionDangerousKeys() as $key) {
        if ($key !== 'moderate.ban' || $slug !== 'moderator') {
            // Admin-Panel-Rechte nie für Nicht-Admin; Sperren nur Mod-Preset.
            if ($key !== 'moderate.ban') {
                $out[$key] = false;
            }
        }
    }
    return $out;
}

/** Presets für den Editor: Member/VIP/Mod/Admin als key => bool. */
function permissionPresets(): array
{
    return [
        'member' => ['label' => 'Member', 'perms' => defaultPermissions('member')],
        'vip' => ['label' => 'VIP', 'perms' => defaultPermissions('vip')],
        'moderator' => ['label' => 'Moderator', 'perms' => defaultPermissions('moderator')],
        'admin' => ['label' => 'Admin (alle Rechte)', 'perms' => defaultPermissions('admin')],
    ];
}

/** Effektive Rechte + Quelle je Recht (Gruppe/Eltern/Preset/Admin). */
function memberEffectivePermissionsDetailed(array $member): array
{
    $group = memberGroup($member);
    $perms = groupPermissions($group);
    $states = groupPermissionStates($group);
    $isAdmin = (string) ($group['slug'] ?? '') === 'admin' || isPanelAdminForMember($member);
    $out = [];
    foreach (permissionList() as $key => [$area, $label]) {
        $source = $isAdmin ? 'Admin (alle Rechte)'
            : (($states[$key] ?? -1) === 1 ? 'Gruppe: erlaubt'
            : (($states[$key] ?? -1) === 0 ? 'Gruppe: verboten'
            : ((int) ($group['parent_id'] ?? 0) > 0 ? 'Geerbt von Eltern-Gruppe' : 'Preset-Standard')));
        $out[$key] = ['allowed' => $isAdmin ? true : !empty($perms[$key]), 'source' => $source,
            'area' => $area, 'label' => $label, 'dangerous' => in_array($key, permissionDangerousKeys(), true)];
    }
    return $out;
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
    $icon = trim((string) ($g['icon'] ?? ''));
    $plate = trim((string) ($g['nameplate'] ?? ''));
    $label = ($icon !== '' ? $icon . ' ' : '') . $text . ($plate !== '' ? ' · ' . $plate : '');
    return '<span class="group-badge" style="background:' . e($bg) . ';color:' . e($fg) . '">' . e($label) . '</span>';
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

/** v7.3: Kategorien der Berechtigungs-Matrix (Admin-Seite). */
function permissionCategories(): array
{
    return [
        'admin' => 'Admin',
        'moderation' => 'Moderation',
        'inhalte' => 'Inhalte',
        'community' => 'Community',
        'shop_spiele' => 'Shop & Spiele',
        'system' => 'System',
    ];
}

/**
 * v7.3: Deutsche Namen + Beschreibungen aller Berechtigungsschlüssel
 * (für die Matrix in admin/berechtigungen.php). Wird in der Tabelle
 * permission_meta gespiegelt (Migration v7.3, idempotent).
 * Eintrag: key => [Kategorie, Name, Beschreibung].
 */
function permissionMetaDefaults(): array
{
    return [
        'admin_panel' => ['admin', 'Admin-Panel-Zugang', 'Darf das Admin-Panel öffnen (nur Admin-Gruppe).'],
        'admin.settings' => ['admin', 'Einstellungen ändern', 'Darf System-Einstellungen ändern (nur Admin-Gruppe).'],
        'admin.users' => ['admin', 'Admin-Benutzer verwalten', 'Darf Admin-Benutzer anlegen und verwalten (nur Admin-Gruppe).'],
        'moderate.reports' => ['moderation', 'Meldungen bearbeiten', 'Darf Meldungen in der Moderations-Queue bearbeiten.'],
        'moderate.ban' => ['moderation', 'Mitglieder sperren', 'Darf Mitglieder sperren und entsperren.'],
        'moderate.chat' => ['moderation', 'Chat-Sperre verhängen', 'Darf Chat-Sperren/Mutes im Chat verhängen und fremde Raum-Nachrichten löschen.'],
        'moderate.delete' => ['moderation', 'Beiträge löschen', 'Darf fremde Beiträge und Nachrichten löschen.'],
        'wall_delete_other' => ['moderation', 'Fremde Wall-Beiträge löschen', 'Darf Wall-Beiträge anderer Mitglieder löschen.'],
        'wall_comment_delete' => ['moderation', 'Fremde Wall-Kommentare löschen', 'Darf Kommentare anderer Mitglieder löschen.'],
        'guestbook_approve' => ['moderation', 'Gästebuch-Einträge freigeben', 'Darf Gästebuch-Einträge freigeben oder ablehnen.'],
        'feedback_set_status' => ['moderation', 'Feedback-Status setzen', 'Darf den Status von Feedback-Einträgen ändern.'],
        'clips_hide_other' => ['moderation', 'Fremde Clips ausblenden', 'Darf Clips anderer Mitglieder ausblenden.'],
        'forum_moderate' => ['moderation', 'Forum moderieren', 'Darf Themen anpinnen, schließen und ausblenden.'],
        'wall_post' => ['inhalte', 'Wall-Beiträge schreiben', 'Darf Beiträge auf der Wall schreiben.'],
        'wall_video' => ['inhalte', 'Wall-Beiträge mit Video-Link', 'Darf Video-Links (YouTube/Twitch/Vimeo/Kick) in Wall-Beiträgen teilen.'],
        'wall_delete_own' => ['inhalte', 'Eigene Wall-Beiträge löschen', 'Darf eigene Wall-Beiträge löschen.'],
        'wall_like' => ['inhalte', 'Wall-Beiträge liken', 'Darf Wall-Beiträge liken.'],
        'wall_repost' => ['inhalte', 'Wall-Beiträge reposten', 'Darf Wall-Beiträge reposten.'],
        'wall_comment' => ['inhalte', 'Wall-Beiträge kommentieren', 'Darf Wall-Beiträge kommentieren.'],
        'wall_comment_like' => ['inhalte', 'Wall-Kommentare liken', 'Darf Wall-Kommentare liken.'],
        'guestbook_post' => ['inhalte', 'Gästebuch schreiben', 'Darf Gästebuch-Einträge schreiben.'],
        'feedback_post' => ['inhalte', 'Feedback posten', 'Darf Feedback-Einträge posten.'],
        'feedback_like' => ['inhalte', 'Feedback liken', 'Darf Feedback-Einträge liken.'],
        'content.post' => ['inhalte', 'Beiträge posten (Wall/Forum)', 'Allgemeines Recht zum Posten von Beiträgen.'],
        'content.comment' => ['inhalte', 'Kommentieren', 'Allgemeines Recht zum Kommentieren.'],
        'content.upload' => ['inhalte', 'Bilder hochladen', 'Darf Bilder hochladen (Wall, Profil, Chat).'],
        'content.groups' => ['inhalte', 'Gruppen erstellen', 'Darf Gruppen und Gruppen erstellen.'],
        'content.forum' => ['inhalte', 'Forum nutzen', 'Darf das Forum nutzen.'],
        'forum_read' => ['inhalte', 'Forum lesen', 'Darf das Forum lesen.'],
        'forum_post' => ['inhalte', 'Forum-Themen & Antworten schreiben', 'Darf Forum-Themen erstellen und antworten.'],
        'links_share' => ['inhalte', 'Links in Posts teilen', 'Darf Links in Beiträgen teilen.'],
        'clips_share' => ['inhalte', 'Clips teilen', 'Darf Clips teilen.'],
        'clips_upload' => ['inhalte', 'Clips hochladen', 'Darf Clips (Videos) hochladen.'],
        'apk_upload' => ['inhalte', 'APKs hochladen', 'Darf APK-Dateien hochladen (Freigabe durch Moderation).'],
        'friends_request' => ['community', 'Freundschaftsanfragen senden', 'Darf Freundschaftsanfragen senden.'],
        'friends_accept' => ['community', 'Freundschaftsanfragen annehmen', 'Darf Freundschaftsanfragen annehmen.'],
        'nachrichten' => ['community', 'Private Nachrichten schreiben', 'Darf private Nachrichten schreiben.'],
        'chat_gruppen' => ['community', 'Chat-Räume erstellen (seit v8.0.2 nur Admin-Panel)', 'Seit v8.0.2 legt nur der Panel-Admin Chat-Räume an; diese Berechtigung hat keine Wirkung mehr.'],
        'squad_create' => ['community', 'Gruppe erstellen', 'Darf eine Gruppe erstellen.'],
        'squad_join' => ['community', 'Gruppe beitreten', 'Darf einer Gruppe beitreten.'],
        'squad_search_post' => ['community', 'Mitspieler-Suche posten', 'Darf Mitspieler-Suche-Einträge posten.'],
        'lfg_post' => ['community', 'LFG-Einträge posten', 'Darf „Looking for Group"-Einträge posten.'],
        'profile_customize' => ['community', 'Profil anpassen', 'Darf das eigene Profil anpassen (Cover, Titel, Rahmen).'],
        'profile_questions_ask' => ['community', 'Profil-Fragen stellen', 'Darf anderen Mitgliedern Profil-Fragen stellen.'],
        'profile_questions_answer' => ['community', 'Profil-Fragen beantworten', 'Darf Profil-Fragen auf dem eigenen Profil beantworten.'],
        'members_list_view' => ['community', 'Mitgliederliste sehen', 'Darf die Mitgliederliste sehen.'],
        'members_profiles_view' => ['community', 'Profile sehen', 'Darf Mitglieder-Profile sehen.'],
        'polls_vote' => ['community', 'Bei Umfragen abstimmen', 'Darf bei Umfragen abstimmen.'],
        'competitions_join' => ['community', 'An Wettbewerben teilnehmen', 'Darf an Wettbewerben teilnehmen.'],
        'events_participate' => ['community', 'Events/Gewinnspiel teilnehmen', 'Darf an Events und Gewinnspielen teilnehmen.'],
        'shop_kaufen' => ['shop_spiele', 'Im Punkte-Shop kaufen', 'Darf Items im Punkte-Shop kaufen.'],
        'games_play' => ['shop_spiele', 'Mini-Spiele spielen', 'Darf Mini-Spiele spielen und Punkte sammeln.'],
        'quiz_play' => ['shop_spiele', 'Quiz spielen', 'Darf Quizze spielen.'],
        'newsletter' => ['system', 'Newsletter', 'Darf den Newsletter abonnieren.'],
        'special.vip_badge' => ['system', 'VIP-Badge anzeigen', 'Zeigt das VIP-Badge im Profil an.'],
        'special.bypass_slowmode' => ['system', 'Flood-Schutz umgehen', 'Darf den Flood-Schutz (1 Beitrag/10 s) umgehen.'],
    ];
}

/** Meta aller Schlüssel: aus der DB (permission_meta), Fallback auf Defaults. */
function permissionMeta(): array
{
    $meta = permissionMetaDefaults();
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $stmt->execute([':t' => 'permission_meta']);
        if ((int) $stmt->fetchColumn() > 0) {
            foreach (getPDO()->query('SELECT permission_key, category, name_de, description_de FROM {permission_meta}')->fetchAll() as $r) {
                $key = (string) $r['permission_key'];
                if (isset($meta[$key])) {
                    $meta[$key] = [(string) $r['category'], (string) $r['name_de'], (string) $r['description_de']];
                }
            }
        }
    } catch (Throwable $ex) {
    }
    return $meta;
}

/** Effektive Berechtigungen eines Mitglieds (Gruppe + Admin-Sonderfall). */
function memberEffectivePermissions(array $member): array
{
    $all = array_keys(permissionList());
    $out = [];
    $isAdmin = isPanelAdminForMember($member);
    $groupPerms = [];
    try {
        $gid = (int) ($member['group_id'] ?? 0);
        if ($gid > 0) {
            $stmt = getPDO()->prepare('SELECT * FROM {member_groups} WHERE id = :g LIMIT 1');
            $stmt->execute([':g' => $gid]);
            $group = $stmt->fetch();
            if ($group !== false) {
                $groupPerms = groupPermissions($group);
            }
        }
        if ($groupPerms === []) {
            $groupPerms = defaultPermissions((string) ($member['role'] ?? 'member'));
        }
    } catch (Throwable $ex) {
    }
    foreach ($all as $key) {
        $out[$key] = $isAdmin ? true : !empty($groupPerms[$key]);
    }
    return $out;
}

/** Ist dieses Mitglied ein Panel-Admin (users-Tabelle, verknüpft)? */
function isPanelAdminForMember(array $member): bool
{
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {users} u JOIN {members} m ON m.username = u.username WHERE m.id = :m');
        $stmt->execute([':m' => (int) ($member['id'] ?? 0)]);
        if ((int) $stmt->fetchColumn() > 0) {
            return true;
        }
        $stmt = getPDO()->prepare('SELECT group_id FROM {members} WHERE id = :m LIMIT 1');
        $stmt->execute([':m' => (int) ($member['id'] ?? 0)]);
        $gid = (int) ($stmt->fetchColumn() ?: 0);
        if ($gid > 0) {
            $stmt = getPDO()->prepare("SELECT slug FROM {member_groups} WHERE id = :g LIMIT 1");
            $stmt->execute([':g' => $gid]);
            return (string) ($stmt->fetchColumn() ?: '') === 'admin';
        }
    } catch (Throwable $ex) {
    }
    return false;
}
