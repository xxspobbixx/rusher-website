<?php
// v8.1.0 Admin: Chat-Räume + Chat-Moderation (neues Chat-System).
// Nur der Panel-Admin legt Räume an/bearbeitet/löscht sie hier;
// Mitglieder und Moderatoren können nirgends Räume erstellen.
// Öffentliche Räume kann jedes Mitglied in der Chat-App betreten,
// private nur per Einladung (Mitglieder-Auswahl hier). Der
// Hilfe-Chatbot wird automatisch Mitglied (Moderation im Raum).
// Dazu: Standard-Räume per Klick, Statistik, gemeldete Nachrichten,
// Sanktionen (Mute/Ban) aufheben, Nachrichtensuche + Löschen.
// Kern-Funktionen (includes/chat.php) werden bevorzugt genutzt,
// Zusatzfelder (Slug/Slowmode/Sperre/Sortierung/Rollen) per SQL.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/chat.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';
$editId = (int) ($_GET['bearbeiten'] ?? 0);
$searchQ = trim((string) ($_GET['q'] ?? ''));
$searchRoom = (int) ($_GET['raum'] ?? 0);

/** Slug aus Name ableiten (deutsche Umlaute, nur a-z0-9-). */
function adminChatSlugify(string $name): string
{
    $slug = mb_strtolower(trim($name), 'UTF-8');
    $slug = strtr($slug, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');
    return $slug !== '' ? mb_substr($slug, 0, 80) : 'raum';
}

/** Freien Slug finden (Basis, sonst Basis-2, Basis-3 …). */
function adminChatFreeSlug(PDO $pdo, string $base, int $excludeId = 0): string
{
    $slug = $base;
    for ($i = 2; $i < 200; $i++) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM {chat_rooms} WHERE slug = :s AND id <> :id');
        $stmt->execute([':s' => $slug, ':id' => $excludeId]);
        if ((int) $stmt->fetchColumn() === 0) {
            return $slug;
        }
        $slug = $base . '-' . $i;
    }
    return $base . '-' . time();
}

/** Bot als Raum-Moderator sicherstellen (falls Bot-Konto existiert). */
function adminChatEnsureBot(PDO $pdo, int $roomId): void
{
    try {
        $botId = function_exists('chatBotMemberId') ? chatBotMemberId() : 0;
        if ($botId > 0 && $roomId > 0) {
            $pdo->prepare("INSERT INTO {chat_room_members} (room_id, member_id, role) VALUES (:r, :m, 'moderator') ON DUPLICATE KEY UPDATE role = IF(role = 'owner', 'owner', 'moderator')")
                ->execute([':r' => $roomId, ':m' => $botId]);
        }
    } catch (Throwable $ex) {
    }
}

/** Mitglieder/Rollen eines Raums exakt setzen (Bot bleibt immer drin). */
function adminChatSyncMembers(PDO $pdo, int $roomId, array $roles): void
{
    $botId = function_exists('chatBotMemberId') ? chatBotMemberId() : 0;
    $keep = [];
    foreach ($roles as $memberId => $role) {
        $memberId = (int) $memberId;
        if ($memberId <= 0 || !in_array($role, ['member', 'moderator', 'owner'], true)) {
            continue;
        }
        $keep[] = $memberId;
        $pdo->prepare('INSERT INTO {chat_room_members} (room_id, member_id, role) VALUES (:r, :m, :role) ON DUPLICATE KEY UPDATE role = VALUES(role)')
            ->execute([':r' => $roomId, ':m' => $memberId, ':role' => $role]);
    }
    if ($botId > 0) {
        $keep[] = $botId;
    }
    if ($keep === []) {
        $pdo->prepare('DELETE FROM {chat_room_members} WHERE room_id = :r')->execute([':r' => $roomId]);
    } else {
        $in = implode(',', array_map('intval', array_unique($keep)));
        $pdo->prepare("DELETE FROM {chat_room_members} WHERE room_id = :r AND member_id NOT IN ($in)")->execute([':r' => $roomId]);
    }
    adminChatEnsureBot($pdo, $roomId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'anlegen' || $action === 'speichern') {
            $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 100);
            if ($name === '') {
                throw new RuntimeException('Bitte einen Raum-Namen eingeben.');
            }
            $description = mb_substr(trim((string) ($_POST['beschreibung'] ?? '')), 0, 255);
            $icon = mb_substr(trim((string) ($_POST['icon'] ?? '💬')) ?: '💬', 0, 16);
            $isPublic = isset($_POST['oeffentlich']) && $_POST['oeffentlich'] === '1';
            $isLocked = isset($_POST['gesperrt']) && $_POST['gesperrt'] === '1';
            $slowmode = max(0, min(3600, (int) ($_POST['slowmode'] ?? 0)));
            $sortOrder = max(0, min(9999, (int) ($_POST['sortierung'] ?? 0)));
            $slugInput = trim((string) ($_POST['slug'] ?? ''));
            $roles = [];
            foreach ((array) ($_POST['rollen'] ?? []) as $mid => $role) {
                if (in_array((string) $role, ['member', 'moderator', 'owner'], true)) {
                    $roles[(int) $mid] = (string) $role;
                }
            }
            $memberIds = array_keys($roles);
            $ownerId = 0;
            foreach ($roles as $mid => $role) {
                if ($role === 'owner') {
                    $ownerId = (int) $mid;
                    break;
                }
            }
            if ($action === 'anlegen') {
                $roomId = 0;
                if (function_exists('chatAdminCreateRoom')) {
                    $res = chatAdminCreateRoom($name, $description, $icon, $isPublic, $memberIds, $ownerId, ['slug' => $slugInput, 'sort_order' => $sortOrder, 'slowmode_seconds' => $slowmode, 'is_locked' => $isLocked]);
                    if (empty($res['ok'])) {
                        throw new RuntimeException((string) ($res['error'] ?? 'Raum konnte nicht angelegt werden.'));
                    }
                    $roomId = (int) ($res['id'] ?? 0);
                    $msg = (string) ($res['msg'] ?? 'Raum angelegt.');
                }
                if ($roomId <= 0) {
                    $slug = adminChatFreeSlug($pdo, adminChatSlugify($slugInput !== '' ? $slugInput : $name));
                    $pdo->prepare('INSERT INTO {chat_rooms} (name, slug, icon, description, is_public, sort_order, slowmode_seconds, is_locked, created_by_admin) VALUES (:n, :s, :i, :d, :p, :sort, :slow, :lock, 1)')
                        ->execute([':n' => $name, ':s' => $slug, ':i' => $icon, ':d' => $description, ':p' => $isPublic ? 1 : 0, ':sort' => $sortOrder, ':slow' => $slowmode, ':lock' => $isLocked ? 1 : 0]);
                    $roomId = (int) $pdo->lastInsertId();
                    $msg = 'Raum „' . $name . '“ angelegt.';
                }
                // Zusatzfelder + Rollen exakt setzen (Kern legt ggf. nur Basis an).
                $slug = adminChatFreeSlug($pdo, adminChatSlugify($slugInput !== '' ? $slugInput : $name), $roomId);
                $pdo->prepare('UPDATE {chat_rooms} SET slug = :s, sort_order = :sort, slowmode_seconds = :slow, is_locked = :lock, created_by_admin = 1, updated_at = NOW() WHERE id = :id')
                    ->execute([':s' => $slug, ':sort' => $sortOrder, ':slow' => $slowmode, ':lock' => $isLocked ? 1 : 0, ':id' => $roomId]);
                adminChatSyncMembers($pdo, $roomId, $roles);
                auditLog('chat_raum_angelegt', 'Chat-Raum „' . $name . '“ (ID ' . $roomId . ', Slug ' . $slug . ', ' . ($isPublic ? 'öffentlich' : 'privat') . ') im Admin-Panel angelegt.');
            } else {
                $roomId = (int) ($_POST['id'] ?? 0);
                if ($roomId <= 0) {
                    throw new RuntimeException('Kein Raum ausgewählt.');
                }
                if (function_exists('chatAdminUpdateRoom')) {
                    $moderatorIds = array_keys(array_filter($roles, static fn(string $r): bool => $r === 'moderator'));
                    $res = chatAdminUpdateRoom($roomId, $name, $description, $icon, $isPublic, $memberIds, ['slug' => $slugInput, 'sort_order' => $sortOrder, 'slowmode_seconds' => $slowmode, 'is_locked' => $isLocked, 'owner_id' => $ownerId, 'moderator_ids' => $moderatorIds]);
                    if (empty($res['ok'])) {
                        throw new RuntimeException((string) ($res['error'] ?? 'Raum konnte nicht gespeichert werden.'));
                    }
                    $msg = (string) ($res['msg'] ?? 'Raum gespeichert.');
                } else {
                    $msg = 'Raum „' . $name . '“ gespeichert.';
                }
                $slug = adminChatFreeSlug($pdo, adminChatSlugify($slugInput !== '' ? $slugInput : $name), $roomId);
                $pdo->prepare('UPDATE {chat_rooms} SET name = :n, slug = :s, icon = :i, description = :d, is_public = :p, sort_order = :sort, slowmode_seconds = :slow, is_locked = :lock, updated_at = NOW() WHERE id = :id')
                    ->execute([':n' => $name, ':s' => $slug, ':i' => $icon, ':d' => $description, ':p' => $isPublic ? 1 : 0, ':sort' => $sortOrder, ':slow' => $slowmode, ':lock' => $isLocked ? 1 : 0, ':id' => $roomId]);
                adminChatSyncMembers($pdo, $roomId, $roles);
                $editId = $roomId;
                auditLog('chat_raum_bearbeitet', 'Chat-Raum „' . $name . '“ (ID ' . $roomId . ') im Admin-Panel bearbeitet.');
            }
        } elseif ($action === 'loeschen') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT name FROM {chat_rooms} WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $id]);
            $roomName = (string) ($stmt->fetchColumn() ?: ('#' . $id));
            if (function_exists('chatAdminDeleteRoom')) {
                $res = chatAdminDeleteRoom($id);
                if (empty($res['ok'])) {
                    throw new RuntimeException((string) ($res['error'] ?? 'Raum konnte nicht gelöscht werden.'));
                }
                $msg = (string) ($res['msg'] ?? 'Raum gelöscht.');
            } else {
                foreach (['chat_reactions', 'chat_reports'] as $t) {
                    try {
                        $pdo->prepare("DELETE x FROM {{$t}} x JOIN {chat_messages} m ON m.id = x.message_id WHERE m.room_id = :id")->execute([':id' => $id]);
                    } catch (Throwable $ex) {
                    }
                }
                $pdo->prepare('DELETE FROM {chat_messages} WHERE room_id = :id')->execute([':id' => $id]);
                $pdo->prepare('DELETE FROM {chat_room_members} WHERE room_id = :id')->execute([':id' => $id]);
                $pdo->prepare('DELETE FROM {chat_sanctions} WHERE room_id = :id')->execute([':id' => $id]);
                $pdo->prepare('DELETE FROM {chat_rooms} WHERE id = :id')->execute([':id' => $id]);
                $msg = 'Raum „' . $roomName . '“ gelöscht.';
            }
            $editId = 0;
            auditLog('chat_raum_geloescht', 'Chat-Raum „' . $roomName . '“ (ID ' . $id . ') im Admin-Panel gelöscht (inkl. Nachrichten).');
        } elseif ($action === 'standard_raeume') {
            if (function_exists('chatAdminCreateDefaultRooms')) {
                $res = chatAdminCreateDefaultRooms();
                if (empty($res['ok'])) {
                    throw new RuntimeException((string) ($res['error'] ?? 'Standard-Räume konnten nicht angelegt werden.'));
                }
                $msg = (string) ($res['msg'] ?? 'Standard-Räume angelegt.');
                // Bot in allen Standard-Räumen als Moderator sicherstellen.
                try {
                    foreach ($pdo->query("SELECT id FROM {chat_rooms} WHERE slug IN ('allgemein','gaming-talk','stream-chat','memes-clips','hilfe-support') OR LOWER(TRIM(name)) IN ('allgemein','gaming-talk','stream-chat','memes & clips','hilfe & support')")->fetchAll() as $row) {
                        adminChatEnsureBot($pdo, (int) $row['id']);
                    }
                } catch (Throwable $ex) {
                }
            } else {
                $standard = [
                    ['Allgemein', 'allgemein', '💬', 'Allgemeiner Austausch für alle Mitglieder.'],
                    ['Gaming-Talk', 'gaming-talk', '🎮', 'Alles rund ums Zocken.'],
                    ['Stream-Chat', 'stream-chat', '📺', 'Chat rund um die Streams.'],
                    ['Memes & Clips', 'memes-clips', '😂', 'Memes, Clips und lustige Momente.'],
                    ['Hilfe & Support', 'hilfe-support', '🆘', 'Fragen und Hilfe — der Hilfe-Bot antwortet hier auch auf Befehle wie !hilfe.'],
                ];
                $created = [];
                $skipped = [];
                foreach ($standard as $i => [$name, $slug, $icon, $desc]) {
                    // v8.1.1: auch hier Namens-Dedupe (case-insensitiv).
                    $stmt = $pdo->prepare('SELECT COUNT(*) FROM {chat_rooms} WHERE slug = :s OR LOWER(TRIM(name)) = LOWER(TRIM(:n))');
                    $stmt->execute([':s' => $slug, ':n' => $name]);
                    if ((int) $stmt->fetchColumn() > 0) {
                        $skipped[] = $name;
                        continue;
                    }
                    $pdo->prepare('INSERT INTO {chat_rooms} (name, slug, icon, description, is_public, sort_order, slowmode_seconds, is_locked, created_by_admin) VALUES (:n, :s, :i, :d, 1, :sort, 0, 0, 1)')
                        ->execute([':n' => $name, ':s' => $slug, ':i' => $icon, ':d' => $desc, ':sort' => ($i + 1) * 10]);
                    adminChatEnsureBot($pdo, (int) $pdo->lastInsertId());
                    $created[] = $name;
                }
                $msg = 'Standard-Räume: ' . ($created !== [] ? count($created) . ' angelegt (' . implode(', ', $created) . ')' : 'keine neuen angelegt')
                    . ($skipped !== [] ? '; übersprungen, weil schon vorhanden: ' . implode(', ', $skipped) : '') . '.';
            }
            auditLog('chat_standard_raeume', $msg);
        } elseif ($action === 'meldung_pruefen' || $action === 'meldung_ablehnen' || $action === 'meldung_nachricht_loeschen') {
            $reportId = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT message_id FROM {chat_reports} WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $reportId]);
            $messageId = (int) ($stmt->fetchColumn() ?: 0);
            if ($messageId <= 0) {
                throw new RuntimeException('Meldung nicht gefunden.');
            }
            if ($action === 'meldung_nachricht_loeschen') {
                if (function_exists('chatAdminResolveReport')) {
                    chatAdminResolveReport($reportId, 'reviewed', true);
                } else {
                    $pdo->prepare('UPDATE {chat_messages} SET is_deleted = 1 WHERE id = :id')->execute([':id' => $messageId]);
                    $pdo->prepare("UPDATE {chat_reports} SET status = 'reviewed' WHERE id = :id")->execute([':id' => $reportId]);
                }
                $msg = 'Gemeldete Nachricht gelöscht, Meldung als geprüft markiert.';
                auditLog('chat_meldung', 'Gemeldete Chat-Nachricht #' . $messageId . ' gelöscht, Meldung #' . $reportId . ' geprüft (Chat-Räume-Panel).');
            } elseif ($action === 'meldung_pruefen') {
                if (function_exists('chatAdminResolveReport')) {
                    chatAdminResolveReport($reportId, 'reviewed', false);
                } else {
                    $pdo->prepare("UPDATE {chat_reports} SET status = 'reviewed' WHERE id = :id")->execute([':id' => $reportId]);
                }
                $msg = 'Meldung als geprüft markiert — die Nachricht bleibt sichtbar.';
                auditLog('chat_meldung', 'Chat-Meldung #' . $reportId . ' als geprüft markiert (Nachricht bleibt).');
            } else {
                if (function_exists('chatAdminResolveReport')) {
                    chatAdminResolveReport($reportId, 'dismissed', false);
                } else {
                    $pdo->prepare("UPDATE {chat_reports} SET status = 'dismissed' WHERE id = :id")->execute([':id' => $reportId]);
                }
                $msg = 'Meldung abgelehnt.';
                auditLog('chat_meldung', 'Chat-Meldung #' . $reportId . ' abgelehnt.');
            }
        } elseif ($action === 'sanktion_aufheben') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('DELETE FROM {chat_sanctions} WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $msg = $stmt->rowCount() > 0 ? 'Sanktion aufgehoben.' : 'Sanktion nicht gefunden (evtl. schon aufgehoben).';
            auditLog('chat_sanktion_aufgehoben', 'Chat-Sanktion #' . $id . ' im Admin-Panel aufgehoben.');
        } elseif ($action === 'sanktion_anlegen') {
            $memberId = (int) ($_POST['mitglied'] ?? 0);
            $kind = (string) ($_POST['art'] ?? 'mute') === 'ban' ? 'ban' : 'mute';
            $roomId = (int) ($_POST['raum'] ?? 0);
            $minutes = max(0, min(525600, (int) ($_POST['minuten'] ?? 0)));
            $reason = mb_substr(trim((string) ($_POST['grund'] ?? '')), 0, 255);
            if ($memberId <= 0) {
                throw new RuntimeException('Bitte ein Mitglied auswählen.');
            }
            $expires = $minutes > 0 ? date('Y-m-d H:i:s', time() + $minutes * 60) : null;
            $pdo->prepare('INSERT INTO {chat_sanctions} (member_id, room_id, kind, reason, expires_at, created_by) VALUES (:m, :r, :k, :reason, :exp, :by)')
                ->execute([':m' => $memberId, ':r' => $roomId > 0 ? $roomId : null, ':k' => $kind, ':reason' => $reason, ':exp' => $expires, ':by' => (int) ($_SESSION['admin_id'] ?? 0)]);
            $msg = 'Sanktion angelegt (' . ($kind === 'ban' ? 'Ban' : 'Mute') . ($roomId > 0 ? ', nur dieser Raum' : ', alle Räume') . ($minutes > 0 ? ', ' . $minutes . ' Minuten' : ', ohne Ablauf') . ').';
            auditLog('chat_sanktion', 'Chat-Sanktion (' . $kind . ') für Mitglied #' . $memberId . ($roomId > 0 ? ' in Raum #' . $roomId : ' (alle Räume)') . ' angelegt' . ($reason !== '' ? ': ' . $reason : '') . '.');
        } elseif ($action === 'nachricht_loeschen') {
            $id = (int) ($_POST['id'] ?? 0);
            if (function_exists('chatDeleteMessage')) {
                $res = chatDeleteMessage(0, $id, true);
                $msg = !empty($res['ok']) ? 'Nachricht gelöscht.' : (string) ($res['error'] ?? 'Nachricht nicht gefunden oder schon gelöscht.');
            } else {
                $stmt = $pdo->prepare('UPDATE {chat_messages} SET is_deleted = 1 WHERE id = :id AND is_deleted = 0');
                $stmt->execute([':id' => $id]);
                $msg = $stmt->rowCount() > 0 ? 'Nachricht gelöscht.' : 'Nachricht nicht gefunden oder schon gelöscht.';
            }
            auditLog('chat_nachricht_geloescht', 'Chat-Nachricht #' . $id . ' im Admin-Panel gelöscht (Suche).');
        }
    } catch (Throwable $ex) {
        $err = $ex->getMessage();
    }
}

// Räume laden (Kern bevorzugt, Zusatzfelder/Statistik per SQL ergänzt).
$rooms = [];
try {
    if (function_exists('chatAdminRooms')) {
        $rooms = chatAdminRooms();
    }
} catch (Throwable $ex) {
    $rooms = [];
}
$roomExtra = [];
try {
    $sql = 'SELECT r.*, (SELECT COUNT(*) FROM {chat_room_members} rm WHERE rm.room_id = r.id) AS member_count,'
        . ' (SELECT COUNT(*) FROM {chat_messages} m WHERE m.room_id = r.id AND m.is_deleted = 0) AS message_count,'
        . " (SELECT mb.display_name FROM {chat_room_members} rm2 JOIN {members} mb ON mb.id = rm2.member_id WHERE rm2.room_id = r.id AND rm2.role = 'owner' ORDER BY rm2.joined_at ASC LIMIT 1) AS owner_name,"
        . " (SELECT mb.username FROM {chat_room_members} rm3 JOIN {members} mb ON mb.id = rm3.member_id WHERE rm3.room_id = r.id AND rm3.role = 'owner' ORDER BY rm3.joined_at ASC LIMIT 1) AS owner_username"
        . ' FROM {chat_rooms} r ORDER BY r.sort_order ASC, r.name ASC';
    foreach ($pdo->query($sql)->fetchAll() as $row) {
        $roomExtra[(int) $row['id']] = $row;
    }
} catch (Throwable $ex) {
}
if ($rooms === []) {
    $rooms = array_values($roomExtra);
} else {
    foreach ($rooms as &$room) {
        $extra = $roomExtra[(int) ($room['id'] ?? 0)] ?? [];
        $room = array_merge($extra, $room, array_intersect_key($extra, array_flip(['slug', 'sort_order', 'slowmode_seconds', 'is_locked', 'member_count', 'message_count', 'owner_name', 'owner_username'])));
    }
    unset($room);
    usort($rooms, static fn(array $a, array $b): int => [(int) ($a['sort_order'] ?? 0), (string) ($a['name'] ?? '')] <=> [(int) ($b['sort_order'] ?? 0), (string) ($b['name'] ?? '')]);
}

$members = [];
try {
    $members = $pdo->query("SELECT id, username, display_name, role FROM {members} WHERE status = 'active' AND bio NOT LIKE 'Hilfe-Chatbot%' ORDER BY display_name ASC")->fetchAll();
} catch (Throwable $ex) {
}
$botId = function_exists('chatBotMemberId') ? chatBotMemberId() : 0;
$editRoom = null;
$editRoles = [];
foreach ($rooms as $room) {
    if ((int) $room['id'] === $editId) {
        $editRoom = $room;
        try {
            $stmt = $pdo->prepare('SELECT member_id, role FROM {chat_room_members} WHERE room_id = :r');
            $stmt->execute([':r' => $editId]);
            foreach ($stmt->fetchAll() as $row) {
                $editRoles[(int) $row['member_id']] = (string) $row['role'];
            }
        } catch (Throwable $ex) {
        }
        break;
    }
}

// Statistik
$stats = ['rooms' => count($rooms), 'public' => 0, 'messages_today' => 0, 'messages_total' => 0, 'open_reports' => 0, 'sanctions' => 0];
foreach ($rooms as $room) {
    if (!empty($room['is_public'])) {
        $stats['public']++;
    }
}
try {
    if (function_exists('chatAdminStats')) {
        $coreStats = chatAdminStats();
        $stats['rooms'] = (int) ($coreStats['rooms'] ?? $stats['rooms']);
        $stats['public'] = (int) ($coreStats['public_rooms'] ?? $stats['public']);
        $stats['messages_today'] = (int) ($coreStats['messages_today'] ?? 0);
        $stats['messages_total'] = (int) ($coreStats['messages'] ?? 0);
        $stats['open_reports'] = (int) ($coreStats['open_reports'] ?? 0);
        $stats['sanctions'] = (int) ($coreStats['active_sanctions'] ?? 0);
    }
    $stats['messages_today'] = $stats['messages_today'] ?: (int) $pdo->query('SELECT COUNT(*) FROM {chat_messages} WHERE DATE(created_at) = CURDATE() AND is_deleted = 0')->fetchColumn();
    $stats['messages_total'] = (int) $pdo->query('SELECT COUNT(*) FROM {chat_messages} WHERE is_deleted = 0')->fetchColumn();
    $stats['open_reports'] = (int) $pdo->query("SELECT COUNT(*) FROM {chat_reports} WHERE status = 'open'")->fetchColumn();
    $stats['sanctions'] = (int) $pdo->query('SELECT COUNT(*) FROM {chat_sanctions} WHERE expires_at IS NULL OR expires_at > NOW()')->fetchColumn();
} catch (Throwable $ex) {
}

// Offene Meldungen
$reports = [];
try {
    $reports = $pdo->query("SELECT cr.id, cr.message_id, cr.reason, cr.created_at, rep.display_name AS reporter_name, rep.username AS reporter_username,"
        . ' m.body, m.is_deleted, m.room_id, m.recipient_id, s.display_name AS sender_name, s.username AS sender_username, r.name AS room_name'
        . ' FROM {chat_reports} cr JOIN {chat_messages} m ON m.id = cr.message_id'
        . ' LEFT JOIN {members} rep ON rep.id = cr.reporter_id LEFT JOIN {members} s ON s.id = m.sender_id'
        . " LEFT JOIN {chat_rooms} r ON r.id = m.room_id WHERE cr.status = 'open' ORDER BY cr.created_at DESC LIMIT 50")->fetchAll();
} catch (Throwable $ex) {
}

// Aktive Sanktionen
$sanctions = [];
try {
    $sanctions = $pdo->query('SELECT cs.*, m.display_name, m.username, r.name AS room_name FROM {chat_sanctions} cs'
        . ' LEFT JOIN {members} m ON m.id = cs.member_id LEFT JOIN {chat_rooms} r ON r.id = cs.room_id'
        . ' WHERE cs.expires_at IS NULL OR cs.expires_at > NOW() ORDER BY cs.created_at DESC LIMIT 100')->fetchAll();
} catch (Throwable $ex) {
}

// Nachrichtensuche
$foundMessages = [];
if ($searchQ !== '') {
    try {
        $sql = 'SELECT m.id, m.body, m.is_deleted, m.created_at, m.room_id, s.display_name AS sender_name, s.username AS sender_username, r.name AS room_name'
            . ' FROM {chat_messages} m LEFT JOIN {members} s ON s.id = m.sender_id LEFT JOIN {chat_rooms} r ON r.id = m.room_id'
            . ' WHERE m.body LIKE :q' . ($searchRoom > 0 ? ' AND m.room_id = :room' : '') . ' ORDER BY m.created_at DESC, m.id DESC LIMIT 50';
        $stmt = $pdo->prepare($sql);
        $params = [':q' => '%' . $searchQ . '%'];
        if ($searchRoom > 0) {
            $params[':room'] = $searchRoom;
        }
        $stmt->execute($params);
        $foundMessages = $stmt->fetchAll();
    } catch (Throwable $ex) {
    }
}

admin_page_start('Chat-Räume', 'chat-raeume', [
    'subtitle' => 'Nur du legst hier Räume an — Mitglieder und Moderatoren können keine Räume erstellen.',
    'actions' => '<a class="btn btn-secondary" href="plugin.php?plugin=hilfe-chatbot">🤖 Bot-Einstellungen</a>',
]);
?>
<p class="muted">Nur du legst hier Räume an — Mitglieder und Moderatoren können keine Räume erstellen (auch nicht über die Chat-App oder die Chat-Leiste). Öffentliche Räume kann jedes Mitglied in der Chat-App betreten, private nur die hier eingeladenen Mitglieder.<?php echo $botId > 0 ? ' Der Hilfe-Chatbot wird automatisch Mitglied (Moderator) und moderiert im Raum mit.' : ' Hinweis: Es wurde kein Hilfe-Chatbot-Konto gefunden — der Bot wird erst Mitglied, wenn das Plugin einmal gelaufen ist.'; ?> Bot-Befehle, AutoMod und Timer stellst du in den <a href="plugin.php?plugin=hilfe-chatbot">Bot-Einstellungen (Plugin Manager → Hilfe-Chatbot)</a> ein.</p>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>

<div class="card">
  <h2>Statistik</h2>
  <p>Räume: <strong><?php echo (int) $stats['rooms']; ?></strong> (davon öffentlich: <?php echo (int) $stats['public']; ?>) ·
  Nachrichten heute: <strong><?php echo (int) $stats['messages_today']; ?></strong> · gesamt: <?php echo (int) $stats['messages_total']; ?> ·
  Offene Meldungen: <strong><?php echo (int) $stats['open_reports']; ?></strong> ·
  Aktive Sanktionen: <strong><?php echo (int) $stats['sanctions']; ?></strong></p>
  <form method="post" action="chat-raeume.php" class="inline-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="standard_raeume">
    <button class="btn" type="submit">Standard-Räume anlegen (Allgemein, Gaming-Talk, Stream-Chat, Memes &amp; Clips, Hilfe &amp; Support)</button>
  </form>
  <p class="muted small">Legt die 5 öffentlichen Standard-Räume an; bereits vorhandene (gleicher Name oder Slug) werden übersprungen, nichts wird doppelt angelegt oder überschrieben.</p>
</div>

<h2><?php echo $editRoom !== null ? 'Raum bearbeiten' : 'Neuen Raum anlegen'; ?></h2>
<form method="post" action="chat-raeume.php<?php echo $editRoom !== null ? '?bearbeiten=' . (int) $editRoom['id'] : ''; ?>" class="form-block">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="<?php echo $editRoom !== null ? 'speichern' : 'anlegen'; ?>">
  <?php if ($editRoom !== null): ?><input type="hidden" name="id" value="<?php echo (int) $editRoom['id']; ?>"><?php endif; ?>
  <label>Raum-Name (max. 100 Zeichen)
    <input type="text" name="name" maxlength="100" required placeholder="z. B. Allgemein, Zocker-Runde, Ankündigungen" value="<?php echo e((string) ($editRoom['name'] ?? '')); ?>">
  </label>
  <label>Slug (URL-Kürzel, leer = automatisch aus dem Namen)
    <input type="text" name="slug" maxlength="80" placeholder="z. B. allgemein" value="<?php echo e((string) ($editRoom['slug'] ?? '')); ?>">
  </label>
  <label>Beschreibung / Thema (optional, max. 255 Zeichen)
    <input type="text" name="beschreibung" maxlength="255" placeholder="Worum geht es in diesem Raum?" value="<?php echo e((string) ($editRoom['description'] ?? '')); ?>">
  </label>
  <label>Symbol (Emoji)
    <input type="text" name="icon" maxlength="16" placeholder="💬" value="<?php echo e((string) ($editRoom['icon'] ?? '💬')); ?>" style="max-width:120px;">
  </label>
  <label>Sortierung (kleiner = weiter oben)
    <input type="number" name="sortierung" min="0" max="9999" value="<?php echo (int) ($editRoom['sort_order'] ?? 0); ?>" style="max-width:140px;">
  </label>
  <label>Slowmode in Sekunden (0 = aus; Moderatoren/Admins sind ausgenommen)
    <input type="number" name="slowmode" min="0" max="3600" value="<?php echo (int) ($editRoom['slowmode_seconds'] ?? 0); ?>" style="max-width:140px;">
  </label>
  <label style="display:block;">
    <input type="checkbox" name="oeffentlich" value="1"<?php echo !empty($editRoom['is_public']) ? ' checked' : ''; ?> style="width:auto;">
    Öffentlich — jedes Mitglied kann in der Chat-App beitreten (sonst nur eingeladene Mitglieder)
  </label>
  <label style="display:block;">
    <input type="checkbox" name="gesperrt" value="1"<?php echo !empty($editRoom['is_locked']) ? ' checked' : ''; ?> style="width:auto;">
    🔒 Gesperrt — nur Moderatoren, Admins und der Bot dürfen schreiben
  </label>
  <label>Mitglieder &amp; Rollen (Suche filtert die Liste; „—“ = nicht im Raum)
    <input type="search" id="raumMitgliederSuche" placeholder="Name oder Benutzername …" autocomplete="off">
  </label>
  <div id="raumMitgliederListe" style="max-height:300px;overflow:auto;border:1px solid var(--line,#ddd);border-radius:12px;padding:10px;">
    <?php if ($members === []): ?>
    <p class="muted">Keine aktiven Mitglieder gefunden.</p>
    <?php endif; ?>
    <?php foreach ($members as $m): $role = $editRoles[(int) $m['id']] ?? ''; ?>
    <label class="raum-mitglied" data-suche="<?php echo e(mb_strtolower((string) $m['display_name'] . ' ' . (string) $m['username'])); ?>" style="display:flex;gap:8px;align-items:center;padding:3px 0;">
      <select name="rollen[<?php echo (int) $m['id']; ?>]" style="width:auto;">
        <option value=""<?php echo $role === '' ? ' selected' : ''; ?>>—</option>
        <option value="member"<?php echo $role === 'member' ? ' selected' : ''; ?>>Mitglied</option>
        <option value="moderator"<?php echo $role === 'moderator' ? ' selected' : ''; ?>>Moderator</option>
        <option value="owner"<?php echo $role === 'owner' ? ' selected' : ''; ?>>Besitzer</option>
      </select>
      <span><?php echo e((string) $m['display_name']); ?> <span class="muted small">@<?php echo e((string) $m['username']); ?><?php echo ($m['role'] ?? '') !== 'member' ? ' · ' . e((string) $m['role']) : ''; ?></span></span>
    </label>
    <?php endforeach; ?>
  </div>
  <p class="muted small">Der Hilfe-Chatbot wird automatisch als Moderator hinzugefügt und kann hier nicht entfernt werden.</p>
  <p>
    <button class="btn" type="submit"><?php echo $editRoom !== null ? 'Raum speichern' : 'Raum anlegen'; ?></button>
    <?php if ($editRoom !== null): ?><a class="btn btn-ghost" href="chat-raeume.php">Abbrechen</a><?php endif; ?>
  </p>
</form>
<script>
(function () {
  var suche = document.getElementById('raumMitgliederSuche');
  if (!suche) return;
  suche.addEventListener('input', function () {
    var q = suche.value.trim().toLowerCase();
    document.querySelectorAll('.raum-mitglied').forEach(function (el) {
      el.style.display = (!q || el.dataset.suche.indexOf(q) !== -1) ? 'flex' : 'none';
    });
  });
})();
</script>

<h2>Alle Räume (<?php echo count($rooms); ?>)</h2>
<?php if ($rooms === []): ?>
<p class="muted">Noch keine Räume — lege oben den ersten an oder nutze „Standard-Räume anlegen“.</p>
<?php else: ?>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Raum</th><th>Mitglieder</th><th>Nachrichten</th><th>Besitzer</th><th>Angelegt</th><th>Sichtbarkeit</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rooms as $r): ?>
<tr>
  <td><strong><?php echo e((string) ($r['icon'] ?? '💬')); ?> <?php echo e((string) $r['name']); ?></strong>
    <?php if (!empty($r['slug'])): ?><br><span class="muted small">/<?php echo e((string) $r['slug']); ?></span><?php endif; ?>
    <?php if (!empty($r['description'])): ?><br><span class="muted small"><?php echo e((string) $r['description']); ?></span><?php endif; ?>
    <?php if (!empty($r['is_locked'])): ?><br><?php echo admin_badge('🔒 Gesperrt', 'warn'); ?><?php endif; ?>
    <?php if ((int) ($r['slowmode_seconds'] ?? 0) > 0): ?><br><span class="muted small">🐌 Slowmode <?php echo (int) $r['slowmode_seconds']; ?> s</span><?php endif; ?>
    <?php if (!empty($r['created_by_admin'])): ?><br><span class="muted small">vom Admin angelegt</span><?php endif; ?></td>
  <td><?php echo (int) ($r['member_count'] ?? 0); ?></td>
  <td><?php echo (int) ($r['message_count'] ?? 0); ?></td>
  <td><?php echo !empty($r['owner_name']) ? e((string) $r['owner_name']) . ' <span class="muted small">@' . e((string) ($r['owner_username'] ?? '')) . '</span>' : '<span class="muted">—</span>'; ?></td>
  <td><?php echo e(formatDate((string) ($r['created_at'] ?? ''))); ?></td>
  <td><?php echo !empty($r['is_public']) ? '🌍 Öffentlich (beitretbar)' : '🔒 Privat (Einladung)'; ?></td>
  <td>
    <a class="btn btn-small btn-ghost" href="../chat.php?chat=room:<?php echo (int) $r['id']; ?>" target="_blank" rel="noopener">Öffnen</a>
    <a class="btn btn-small btn-ghost" href="chat-raeume.php?bearbeiten=<?php echo (int) $r['id']; ?>">Bearbeiten</a>
    <?php // v8.1.1: Zwei-Schritt-Bestätigung inline statt Browser-Bestätigungsdialog
          // (der Dialog wird in automatisierten/mobilen Sitzungen abgebrochen). ?>
    <details class="inline-form">
      <summary class="btn btn-small btn-danger" style="cursor:pointer;list-style:none;">Löschen</summary>
      <form method="post" action="chat-raeume.php" class="inline-form">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
        <span class="small">Raum „<?php echo e((string) $r['name']); ?>“ inkl. aller Nachrichten löschen?</span>
        <button class="btn btn-small btn-danger" type="submit">Ja, endgültig löschen</button>
      </form>
    </details>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php endif; ?>

<h2>Gemeldete Nachrichten (<?php echo count($reports); ?> offen)</h2>
<?php if ($reports === []): ?>
<p class="muted">Keine offenen Meldungen. 🎉</p>
<?php else: ?>
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Gemeldet</th><th>Nachricht</th><th>Grund</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($reports as $rep): ?>
<tr>
  <td><?php echo e(formatDate((string) $rep['created_at'])); ?><br><span class="muted small">von <?php echo e((string) ($rep['reporter_name'] ?? '—')); ?></span></td>
  <td><strong><?php echo e((string) ($rep['sender_name'] ?? '—')); ?></strong> <span class="muted small">@<?php echo e((string) ($rep['sender_username'] ?? '')); ?> · <?php echo $rep['room_id'] !== null ? 'Raum „' . e((string) ($rep['room_name'] ?? '')) . '“' : 'privater Chat'; ?></span>
    <br><?php echo !empty($rep['is_deleted']) ? '<span class="muted">(bereits gelöscht)</span>' : '„' . e(mb_strlen((string) $rep['body']) > 200 ? mb_substr((string) $rep['body'], 0, 197) . '…' : (string) $rep['body']) . '“'; ?></td>
  <td><?php echo e((string) ($rep['reason'] ?? '')); ?></td>
  <td>
    <details class="inline-form"><summary class="btn btn-small btn-danger" style="cursor:pointer;list-style:none;">Nachricht löschen</summary><form method="post" action="chat-raeume.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="meldung_nachricht_loeschen"><input type="hidden" name="id" value="<?php echo (int) $rep['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Ja, endgültig löschen</button>
    </form></details>
    <form method="post" action="chat-raeume.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="meldung_pruefen"><input type="hidden" name="id" value="<?php echo (int) $rep['id']; ?>">
      <button class="btn btn-small" type="submit">Geprüft (bleibt)</button>
    </form>
    <form method="post" action="chat-raeume.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="meldung_ablehnen"><input type="hidden" name="id" value="<?php echo (int) $rep['id']; ?>">
      <button class="btn btn-small btn-ghost" type="submit">Ablehnen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php endif; ?>

<h2>Sanktionen (Mute / Ban)</h2>
<form method="post" action="chat-raeume.php" class="form-block">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="sanktion_anlegen">
  <label>Mitglied
    <select name="mitglied" required>
      <option value="0">— auswählen —</option>
      <?php foreach ($members as $m): ?>
      <option value="<?php echo (int) $m['id']; ?>"><?php echo e((string) $m['display_name']); ?> (@<?php echo e((string) $m['username']); ?>)</option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Art
    <select name="art">
      <option value="mute">Mute (kann nicht schreiben)</option>
      <option value="ban">Ban (Chat-Sperre)</option>
    </select>
  </label>
  <label>Geltungsbereich
    <select name="raum">
      <option value="0">Alle Räume + private Chats</option>
      <?php foreach ($rooms as $r): ?>
      <option value="<?php echo (int) $r['id']; ?>">Nur Raum „<?php echo e((string) $r['name']); ?>“</option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Dauer in Minuten (0 = ohne Ablauf, bis du sie aufhebst)
    <input type="number" name="minuten" min="0" max="525600" value="60" style="max-width:160px;">
  </label>
  <label>Grund (optional)
    <input type="text" name="grund" maxlength="255" placeholder="z. B. Spam trotz Verwarnung">
  </label>
  <p><button class="btn" type="submit">Sanktion anlegen</button></p>
</form>
<?php if ($sanctions === []): ?>
<p class="muted">Keine aktiven Sanktionen.</p>
<?php else: ?>
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Mitglied</th><th>Art</th><th>Bereich</th><th>Grund</th><th>Läuft ab</th><th>Seit</th><th>Aktion</th></tr></thead>
<tbody>
<?php foreach ($sanctions as $s): ?>
<tr>
  <td><strong><?php echo e((string) ($s['display_name'] ?? '—')); ?></strong> <span class="muted small">@<?php echo e((string) ($s['username'] ?? '')); ?></span></td>
  <td><?php echo $s['kind'] === 'ban' ? admin_badge('🚫 Ban', 'danger') : admin_badge('🔇 Mute', 'warn'); ?></td>
  <td><?php echo $s['room_id'] !== null ? 'Raum „' . e((string) ($s['room_name'] ?? '')) . '“' : 'Alle Räume'; ?></td>
  <td><?php echo e((string) ($s['reason'] ?? '')); ?></td>
  <td><?php echo $s['expires_at'] !== null ? e(formatDate((string) $s['expires_at'])) : 'ohne Ablauf'; ?></td>
  <td><?php echo e(formatDate((string) $s['created_at'])); ?></td>
  <td>
    <form method="post" action="chat-raeume.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="sanktion_aufheben"><input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
      <button class="btn btn-small" type="submit">Aufheben</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php endif; ?>

<h2>Nachrichten suchen &amp; löschen</h2>
<form method="get" action="chat-raeume.php" class="form-block">
  <label>Suchbegriff im Nachrichtentext
    <input type="search" name="q" value="<?php echo e($searchQ); ?>" placeholder="z. B. ein Wort oder eine Phrase …">
  </label>
  <label>Raum (optional)
    <select name="raum">
      <option value="0">Alle Räume + private Chats</option>
      <?php foreach ($rooms as $r): ?>
      <option value="<?php echo (int) $r['id']; ?>"<?php echo $searchRoom === (int) $r['id'] ? ' selected' : ''; ?>>„<?php echo e((string) $r['name']); ?>“</option>
      <?php endforeach; ?>
    </select>
  </label>
  <p><button class="btn" type="submit">Suchen</button></p>
</form>
<?php if ($searchQ !== ''): ?>
<?php if ($foundMessages === []): ?>
<p class="muted">Keine Nachrichten zu „<?php echo e($searchQ); ?>“ gefunden.</p>
<?php else: ?>
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Datum</th><th>Von / Wo</th><th>Nachricht</th><th>Aktion</th></tr></thead>
<tbody>
<?php foreach ($foundMessages as $fm): ?>
<tr>
  <td><?php echo e(formatDate((string) $fm['created_at'])); ?></td>
  <td><strong><?php echo e((string) ($fm['sender_name'] ?? '—')); ?></strong><br><span class="muted small"><?php echo $fm['room_id'] !== null ? 'Raum „' . e((string) ($fm['room_name'] ?? '')) . '“' : 'privater Chat'; ?></span></td>
  <td><?php echo !empty($fm['is_deleted']) ? '<span class="muted">(gelöscht)</span> ' : ''; ?>„<?php echo e(mb_strlen((string) $fm['body']) > 200 ? mb_substr((string) $fm['body'], 0, 197) . '…' : (string) $fm['body']); ?>“</td>
  <td>
    <?php if (empty($fm['is_deleted'])): ?>
    <details class="inline-form"><summary class="btn btn-small btn-danger" style="cursor:pointer;list-style:none;">Löschen</summary><form method="post" action="chat-raeume.php?q=<?php echo e(urlencode($searchQ)); ?>&amp;raum=<?php echo $searchRoom; ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="nachricht_loeschen"><input type="hidden" name="id" value="<?php echo (int) $fm['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Ja, endgültig löschen</button>
    </form></details>
    <?php endif; ?>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php endif; ?>
<?php endif; ?>
<?php admin_page_end(); ?>
