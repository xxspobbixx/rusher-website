<?php
// v10.0.0: Gruppen (intern weiter squad*-Tabellen/URLs fuer Kompatibilitaet).
declare(strict_types=1);

function groupRoleLabel(string $role): string {
    return match ($role) { 'owner','leader' => 'Besitzer', 'admin' => 'Admin', 'moderator' => 'Moderator', default => 'Mitglied' };
}
function groupRoleRank(string $role): int {
    return match ($role) { 'owner','leader' => 4, 'admin' => 3, 'moderator' => 2, 'member' => 1, default => 0 };
}
function groupVisibilityLabel(string $v): string {
    return match ($v) { 'private' => 'Privat', 'hidden' => 'Versteckt', default => 'Öffentlich' };
}
function groupJoinLabel(string $v): string {
    return match ($v) { 'request' => 'Beitritt mit Freigabe', 'invite' => 'Nur auf Einladung', default => 'Offener Beitritt' };
}
function groupSlug(string $name, int $id): string {
    $s = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name), '-'));
    return ($s !== '' ? substr($s, 0, 90) : 'gruppe') . '-' . $id;
}
function communityGroupById(int $id): ?array {
    try {
        $st = getPDO()->prepare('SELECT s.*, o.username AS owner_username, o.display_name AS owner_display, (SELECT COUNT(*) FROM {squad_memberships} sm WHERE sm.squad_id=s.id AND sm.status=\'active\') AS member_count FROM {squads} s JOIN {members} o ON o.id=COALESCE(NULLIF(s.owner_id,0),s.created_by) WHERE s.id=:id LIMIT 1');
        $st->execute([':id' => $id]); $r = $st->fetch(); return $r === false ? null : $r;
    } catch (Throwable $ex) { return null; }
}
function groupMembership(int $groupId, int $memberId): ?array {
    try {
        $st = getPDO()->prepare('SELECT * FROM {squad_memberships} WHERE squad_id=:g AND member_id=:m LIMIT 1');
        $st->execute([':g' => $groupId, ':m' => $memberId]); $r = $st->fetch(); return $r === false ? null : $r;
    } catch (Throwable $ex) { return null; }
}
function groupIsMember(?array $membership): bool { return $membership !== null && (($membership['status'] ?? 'active') === 'active'); }
function groupCanModerate(?array $membership, ?array $member = null): bool {
    if ($member !== null && function_exists('isGroupModerator') && isGroupModerator($member)) return true;
    return groupIsMember($membership) && groupRoleRank((string) $membership['role']) >= 2;
}
function groupCanAdmin(?array $membership, ?array $member = null): bool {
    if ($member !== null && function_exists('isGroupModerator') && isGroupModerator($member)) return true;
    return groupIsMember($membership) && groupRoleRank((string) $membership['role']) >= 3;
}
function groupIsOwner(array $group, ?array $membership, int $memberId): bool {
    return (int) ($group['owner_id'] ?: $group['created_by']) === $memberId || (groupIsMember($membership) && in_array((string) $membership['role'], ['owner','leader'], true));
}
function groupCanView(array $group, ?array $membership, ?array $member = null): bool {
    if (groupIsMember($membership)) return true;
    if ($member !== null && function_exists('isGroupModerator') && isGroupModerator($member)) return true;
    return (($group['visibility'] ?? 'public') !== 'hidden');
}
function groupCanSeeContent(array $group, ?array $membership, ?array $member = null): bool {
    if (groupIsMember($membership)) return true;
    if ($member !== null && function_exists('isGroupModerator') && isGroupModerator($member)) return true;
    return (($group['visibility'] ?? 'public') === 'public');
}
function groupNotify(int $recipient, string $type, int $actor, int $groupId, string $message): void {
    if (function_exists('notifyMember')) notifyMember($recipient, $type, $actor, $groupId, $message, 'gruppe.php?id=' . $groupId);
}
function groupNotifyTeam(int $groupId, string $type, int $actor, string $message, int $minRank = 2): void {
    try {
        $st = getPDO()->prepare("SELECT member_id, role FROM {squad_memberships} WHERE squad_id=:g AND status='active'");
        $st->execute([':g' => $groupId]);
        foreach ($st->fetchAll() as $r) if (groupRoleRank((string) $r['role']) >= $minRank) groupNotify((int) $r['member_id'], $type, $actor, $groupId, $message);
    } catch (Throwable $ex) {}
}
function groupNotifyMembers(int $groupId, string $type, int $actor, string $message): void {
    try {
        $st = getPDO()->prepare("SELECT member_id FROM {squad_memberships} WHERE squad_id=:g AND status='active'");
        $st->execute([':g' => $groupId]);
        foreach ($st->fetchAll() as $r) groupNotify((int) $r['member_id'], $type, $actor, $groupId, $message);
    } catch (Throwable $ex) {}
}
function groupUploadImage(array $file, int $memberId, string $kind): array {
    if (empty($file['name'])) return ['ok' => true, 'path' => ''];
    if (!function_exists('handleWallImageUpload')) return ['ok' => false, 'error' => 'Upload nicht verfügbar.'];
    return handleWallImageUpload($file, $memberId);
}
function groupUploadFile(array $file, int $memberId): array {
    if (empty($file['name'])) return ['ok' => true, 'path' => '', 'name' => ''];
    $allowed = ['pdf','txt','md','zip','png','jpg','jpeg','gif','webp','mp3','mp4','webm','docx','xlsx','pptx'];
    $name = basename((string) $file['name']); $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !in_array($ext, $allowed, true) || (int) ($file['size'] ?? 0) > 20 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Datei nicht erlaubt oder größer als 20 MB.'];
    }
    $dir = dirname(__DIR__) . '/uploads/gruppen'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $stored = 'gruppe_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!@move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $stored)) return ['ok' => false, 'error' => 'Datei konnte nicht gespeichert werden.'];
    return ['ok' => true, 'path' => 'uploads/gruppen/' . $stored, 'name' => $name];
}
function groupSyncChatMembers(int $groupId): void {
    $g = communityGroupById($groupId); if (!$g || empty($g['chat_room_id'])) return;
    $room = (int) $g['chat_room_id']; $pdo = getPDO();
    try {
        $pdo->prepare('DELETE FROM {chat_room_members} WHERE room_id=:r')->execute([':r' => $room]);
        $st = $pdo->prepare("SELECT member_id, role FROM {squad_memberships} WHERE squad_id=:g AND status='active'");
        $st->execute([':g' => $groupId]);
        $ins = $pdo->prepare('INSERT IGNORE INTO {chat_room_members} (room_id,member_id,role) VALUES (:r,:m,:role)');
        foreach ($st->fetchAll() as $r) {
            $role = in_array((string) $r['role'], ['owner','leader'], true) ? 'owner' : (in_array((string) $r['role'], ['admin','moderator'], true) ? 'moderator' : 'member');
            $ins->execute([':r' => $room, ':m' => (int) $r['member_id'], ':role' => $role]);
        }
    } catch (Throwable $ex) {}
}
/** Nur aus dem Admin-Panel (admin/squad.php, Team & Gruppen) aufrufen: Chaträume legt ausschließlich der Panel-Admin an. */
function groupAdminEnsureChat(array $group): array {
    $pdo = getPDO();
    if (!empty($group['chat_room_id'])) { groupSyncChatMembers((int) $group['id']); return ['ok' => true, 'room_id' => (int) $group['chat_room_id']]; }
    try {
        $slug = 'gruppe-' . (int) $group['id'] . '-' . bin2hex(random_bytes(3));
        $pdo->prepare('INSERT INTO {chat_rooms} (name,slug,icon,description,is_public,sort_order,slowmode_seconds,is_locked,created_by_admin,squad_id) VALUES (:n,:s,:i,:d,0,999,0,0,1,:g)')
            ->execute([':n' => mb_substr((string) $group['name'], 0, 100), ':s' => $slug, ':i' => '👥', ':d' => 'Gruppenchat: ' . (string) $group['name'], ':g' => (int) $group['id']]);
        $room = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE {squads} SET chat_room_id=:r WHERE id=:g')->execute([':r' => $room, ':g' => (int) $group['id']]);
        groupSyncChatMembers((int) $group['id']);
        return ['ok' => true, 'room_id' => $room];
    } catch (Throwable $ex) { return ['ok' => false, 'error' => 'Gruppenchat konnte nicht erstellt werden.']; }
}
function groupDelete(int $groupId): void {
    $pdo = getPDO();
    $g = communityGroupById($groupId);
    try {
        $ids = $pdo->prepare('SELECT id FROM {squad_posts} WHERE squad_id=:g'); $ids->execute([':g' => $groupId]);
        $postIds = array_map('intval', array_column($ids->fetchAll(), 'id'));
        if ($postIds) { $in = implode(',', $postIds); $pdo->exec("DELETE FROM {squad_post_comments} WHERE post_id IN ($in)"); $pdo->exec("DELETE FROM {squad_post_reactions} WHERE post_id IN ($in)"); $pdo->exec("DELETE FROM {squad_poll_votes} WHERE post_id IN ($in)"); }
    } catch (Throwable $ex) {}
    foreach (['squad_posts','squad_memberships','squad_join_requests','squad_invites'] as $t) {
        try { $pdo->prepare("DELETE FROM {{$t}} WHERE squad_id=:g")->execute([':g' => $groupId]); } catch (Throwable $ex) {}
    }
    try { $pdo->prepare('UPDATE {events} SET squad_id=NULL WHERE squad_id=:g')->execute([':g' => $groupId]); } catch (Throwable $ex) {}
    if ($g && !empty($g['chat_room_id'])) {
        try { $pdo->prepare('DELETE FROM {chat_room_members} WHERE room_id=:r')->execute([':r' => (int) $g['chat_room_id']]); $pdo->prepare('DELETE FROM {chat_rooms} WHERE id=:r AND squad_id=:g')->execute([':r' => (int) $g['chat_room_id'], ':g' => $groupId]); } catch (Throwable $ex) {}
    }
    $pdo->prepare('DELETE FROM {squads} WHERE id=:g')->execute([':g' => $groupId]);
}
