<?php
// v8.3.1: Meldungen (reports) — standardisierte Melde-Gründe wie bei
// Facebook/Reels, Ziel-Vorschau fürs Admin-Panel und direkte Aktionen
// aus der Meldung heraus (Ausblenden/Einblenden, Inhalt löschen,
// Verwarnen, Geprüft/Ablehnen). Genutzt von melden.php, clips.php
// (Kategorien) und admin/moderation.php + admin/meldungen.php
// (Vorschau-Karten + Aktionen).
declare(strict_types=1);

require_once __DIR__ . '/report_reasons.php'; // Melde-Grund-Kategorien
require_once __DIR__ . '/community.php'; // deleteWallPostCompletely()
require_once __DIR__ . '/forum.php';     // deleteForumTopic/PostCompletely()
require_once __DIR__ . '/apk.php';       // apkGet/apkSetStatus/apkDelete()
require_once __DIR__ . '/notifications.php'; // notifyMember() für Verwarnungen
require_once __DIR__ . '/gallery.php'; // v8.9.0: Galerie-Foto/-Kommentar melden

/** Alle meldbaren Ziel-Typen (Schlüssel => Label). */
function reportTypeLabels(): array
{
    return [
        'profil' => 'Profil',
        'gaestebuch' => 'Gästebuch-Eintrag',
        'wall' => 'Wall-Beitrag',
        'clip' => 'Clip',
        'feedback' => 'Feedback',
        'frage' => 'AMA-Frage',
        'forum_thema' => 'Forum-Thema',
        'forum_antwort' => 'Forum-Antwort',
        'gruppe' => 'Gruppe',
        'gruppenbeitrag' => 'Gruppenbeitrag',
        'nachricht' => 'Private Nachricht',
        'chat_nachricht' => 'Chat-Nachricht',
        'apk' => 'APK',
        'galerie_foto' => 'Galerie-Foto',
        'galerie_kommentar' => 'Galerie-Kommentar',
    ];
}

function reportTypeLabel(string $type, string $kind = ''): string
{
    $label = reportTypeLabels()[$type] ?? $type;
    if ($type === 'chat_nachricht' && $kind !== '') {
        $label .= ' (' . (in_array($kind, ['group', 'room'], true) ? 'Raum' : 'privat') . ')';
    }
    return $label;
}

/**
 * Meldung speichern (Kategorie + optionale Details). Der Grund-Text
 * (reports.reason) bleibt immer gefüllt: Details, sonst Kategorie-Label —
 * so zeigen auch alte Ansichten etwas Sinnvolles. Fällt die Spalte
 * reason_category (Migration noch nicht gelaufen), wird ohne sie
 * gespeichert, statt die Meldung zu verlieren.
 */
function reportCreate(int $reporterId, string $type, string $kind, int $targetId, string $category, string $details): bool
{
    $details = trim($details);
    $reason = $details !== '' ? $details : reportReasonCategoryLabel($category);
    if ($reason === '') {
        $reason = 'Sonstiges';
    }
    $pdo = getPDO();
    try {
        $pdo->prepare("INSERT INTO {reports} (reporter_id, target_type, target_kind, target_id, reason_category, reason, status) VALUES (:r, :t, :k, :id, :cat, :reason, 'open')")
            ->execute([':r' => $reporterId, ':t' => $type, ':k' => $kind, ':id' => $targetId, ':cat' => $category, ':reason' => $reason]);
        return true;
    } catch (Throwable $ex) {
        try {
            $pdo->prepare("INSERT INTO {reports} (reporter_id, target_type, target_kind, target_id, reason, status) VALUES (:r, :t, :k, :id, :reason, 'open')")
                ->execute([':r' => $reporterId, ':t' => $type, ':k' => $kind, ':id' => $targetId, ':reason' => $reason]);
            return true;
        } catch (Throwable $ex2) {
            return false;
        }
    }
}

/** Offene Meldungen zum selben Ziel als geprüft schließen. Anzahl zurück. */
function reportCloseRelated(string $type, int $targetId): int
{
    try {
        $stmt = getPDO()->prepare("UPDATE {reports} SET status = 'reviewed' WHERE target_type = :t AND target_id = :id AND status = 'open'");
        $stmt->execute([':t' => $type, ':id' => $targetId]);
        return $stmt->rowCount();
    } catch (Throwable $ex) {
        return 0;
    }
}

/**
 * Ziel-Vorschau fürs Admin-Panel: Titel, Text, Autor, Datum, Status,
 * Frontend-Link („Ansehen“), Thumbnail und welche Aktionen möglich sind.
 * exists=false, wenn das Ziel schon gelöscht wurde.
 */
function reportTargetPreview(string $type, int $targetId, string $kind = ''): array
{
    $p = [
        'exists' => false, 'title' => '', 'text' => '', 'author_id' => 0,
        'author_name' => '', 'author_username' => '', 'created_at' => '',
        'status_label' => '', 'url' => '', 'thumb' => '',
        'can_hide' => false, 'hidden' => false, 'can_delete' => false,
    ];
    if ($targetId <= 0) {
        return $p;
    }
    $pdo = getPDO();
    $one = static function (string $sql, array $params) use ($pdo): ?array {
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch();
            return is_array($row) ? $row : null;
        } catch (Throwable $ex) {
            return null;
        }
    };
    $author = static function (array $row) use (&$p): void {
        $p['author_id'] = (int) ($row['author_id'] ?? $row['member_id'] ?? 0);
        $p['author_name'] = (string) ($row['author_display'] ?? $row['display_name'] ?? '');
        $p['author_username'] = (string) ($row['author_username'] ?? $row['username'] ?? '');
        $p['created_at'] = (string) ($row['created_at'] ?? '');
    };

    switch ($type) {
        case 'profil':
            $row = $one('SELECT id, username, display_name, bio, avatar_url, status, created_at FROM {members} WHERE id = :id LIMIT 1', [':id' => $targetId]);
            if ($row === null) break;
            $p['exists'] = true;
            $author(['author_id' => $row['id'], 'author_display' => $row['display_name'], 'author_username' => $row['username'], 'created_at' => $row['created_at']]);
            $p['title'] = (string) $row['display_name'] . ' (@' . (string) $row['username'] . ')';
            $p['text'] = (string) ($row['bio'] ?? '');
            $p['thumb'] = (string) ($row['avatar_url'] ?? '');
            $p['status_label'] = (string) $row['status'] === 'banned' ? 'Gesperrt' : 'Aktiv';
            $p['url'] = 'profil.php?user=' . urlencode((string) $row['username']);
            break;
        case 'gaestebuch':
            $row = $one('SELECT g.*, m.username AS author_username, m.display_name AS author_display FROM {guestbook} g LEFT JOIN {members} m ON m.id = g.member_id WHERE g.id = :id LIMIT 1', [':id' => $targetId]);
            if ($row === null) break;
            $p['exists'] = true;
            $author(['author_id' => $row['member_id'] ?? 0, 'author_display' => $row['author_display'] ?? $row['name'], 'author_username' => $row['author_username'] ?? '', 'created_at' => $row['created_at']]);
            $p['title'] = 'Gästebuch-Eintrag von ' . (string) $row['name'];
            $p['text'] = (string) $row['message'];
            $p['status_label'] = !empty($row['approved']) ? 'Freigegeben' : 'Ausgeblendet/ausstehend';
            $p['hidden'] = empty($row['approved']);
            $p['can_hide'] = true;
            $p['can_delete'] = true;
            $p['url'] = 'gaestebuch.php';
            break;
        case 'wall':
            $row = $one('SELECT w.*, m.username AS author_username, m.display_name AS author_display FROM {wall_posts} w JOIN {members} m ON m.id = w.member_id WHERE w.id = :id LIMIT 1', [':id' => $targetId]);
            if ($row === null) break;
            $p['exists'] = true;
            $author($row);
            $p['title'] = 'Wall-Beitrag #' . $targetId;
            $p['text'] = (string) $row['content'];
            $p['thumb'] = (string) (($row['image_path'] ?? '') !== '' ? $row['image_path'] : ($row['image_url'] ?? ''));
            if (!empty($row['clip_id'])) {
                $p['text'] = trim($p['text'] . ' 🎬 (Clip-Karte #' . (int) $row['clip_id'] . ')');
            }
            $p['status_label'] = (string) $row['status'] === 'hidden' ? 'Ausgeblendet' : 'Sichtbar';
            $p['hidden'] = (string) $row['status'] === 'hidden';
            $p['can_hide'] = true;
            $p['can_delete'] = true;
            $p['url'] = 'wall.php?id=' . $targetId;
            break;
        case 'clip':
            $row = $one('SELECT c.*, m.username AS author_username, m.display_name AS author_display FROM {clips} c JOIN {members} m ON m.id = c.member_id WHERE c.id = :id LIMIT 1', [':id' => $targetId]);
            if ($row === null) break;
            $p['exists'] = true;
            $author($row);
            $p['title'] = (string) $row['title'];
            $p['text'] = trim((string) ($row['caption'] ?? '') . ' ' . (string) ($row['hashtags'] ?? ''));
            $p['thumb'] = (string) ($row['cover_path'] ?? '');
            $p['status_label'] = !empty($row['visible']) ? 'Sichtbar' : 'Ausgeblendet';
            $p['hidden'] = empty($row['visible']);
            $p['can_hide'] = true;
            $p['can_delete'] = true;
            $p['url'] = 'clips.php?clip=' . $targetId;
            break;
        case 'feedback':
            $row = $one('SELECT f.*, m.username AS author_username, m.display_name AS author_display FROM {feedback_posts} f JOIN {members} m ON m.id = f.member_id WHERE f.id = :id LIMIT 1', [':id' => $targetId]);
            if ($row === null) break;
            $p['exists'] = true;
            $author($row);
            $p['title'] = (string) $row['title'];
            $p['text'] = (string) $row['content'];
            $p['status_label'] = function_exists('feedbackStatusLabel') ? feedbackStatusLabel((string) $row['status']) : (string) $row['status'];
            $p['can_delete'] = true;
            $p['url'] = 'feedback.php';
            break;
        case 'frage':
            $row = $one('SELECT q.*, a.username AS author_username, a.display_name AS author_display, pr.username AS profile_username, pr.display_name AS profile_display FROM {profile_questions} q JOIN {members} a ON a.id = q.asker_member_id JOIN {members} pr ON pr.id = q.profile_member_id WHERE q.id = :id LIMIT 1', [':id' => $targetId]);
            if ($row === null) break;
            $p['exists'] = true;
            $author(['author_id' => $row['asker_member_id'], 'author_display' => $row['author_display'], 'author_username' => $row['author_username'], 'created_at' => $row['created_at']]);
            $p['title'] = 'AMA-Frage an ' . (string) $row['profile_display'];
            $p['text'] = (string) $row['question'] . (!empty($row['answer']) ? "\nAntwort: " . (string) $row['answer'] : '');
            $p['status_label'] = (string) $row['status'] === 'hidden' ? 'Ausgeblendet' : ((string) $row['status'] === 'answered' ? 'Beantwortet' : 'Offen');
            $p['hidden'] = (string) $row['status'] === 'hidden';
            $p['can_hide'] = true;
            $p['can_delete'] = true;
            $p['url'] = 'profil.php?user=' . urlencode((string) $row['profile_username']);
            break;
        case 'forum_thema':
            $row = $one('SELECT t.*, m.username AS author_username, m.display_name AS author_display, (SELECT content FROM {forum_posts} WHERE topic_id = t.id ORDER BY id ASC LIMIT 1) AS first_content FROM {forum_topics} t JOIN {members} m ON m.id = t.member_id WHERE t.id = :id LIMIT 1', [':id' => $targetId]);
            if ($row === null) break;
            $p['exists'] = true;
            $author($row);
            $p['title'] = (string) $row['title'];
            $p['text'] = (string) ($row['first_content'] ?? '');
            $p['status_label'] = (string) $row['status'] === 'hidden' ? 'Ausgeblendet' : 'Sichtbar';
            $p['hidden'] = (string) $row['status'] === 'hidden';
            $p['can_hide'] = true;
            $p['can_delete'] = true;
            $p['url'] = 'forum-thema.php?id=' . $targetId;
            break;
        case 'forum_antwort':
            $row = $one('SELECT fp.*, m.username AS author_username, m.display_name AS author_display, t.title AS topic_title FROM {forum_posts} fp JOIN {members} m ON m.id = fp.member_id JOIN {forum_topics} t ON t.id = fp.topic_id WHERE fp.id = :id LIMIT 1', [':id' => $targetId]);
            if ($row === null) break;
            $p['exists'] = true;
            $author($row);
            $p['title'] = 'Antwort in „' . (string) $row['topic_title'] . '“';
            $p['text'] = (string) $row['content'];
            $p['status_label'] = (string) $row['status'] === 'hidden' ? 'Ausgeblendet' : 'Sichtbar';
            $p['hidden'] = (string) $row['status'] === 'hidden';
            $p['can_hide'] = true;
            $p['can_delete'] = true;
            $p['url'] = 'forum-thema.php?id=' . (int) $row['topic_id'] . '#post-' . $targetId;
            break;
        case 'gruppe':
            $row = $one('SELECT s.*, m.username AS author_username, m.display_name AS author_display FROM {squads} s JOIN {members} m ON m.id = s.created_by WHERE s.id = :id LIMIT 1', [':id' => $targetId]);
            if ($row === null) break;
            $p['exists'] = true;
            $author(['author_id' => $row['created_by'], 'author_display' => $row['author_display'], 'author_username' => $row['author_username'], 'created_at' => $row['created_at']]);
            $p['title'] = (string) $row['name'] . ((string) ($row['game'] ?? '') !== '' ? ' · ' . (string) $row['game'] : '');
            $p['text'] = (string) $row['description'];
            $p['status_label'] = 'Gruppe';
            $p['can_delete'] = true;
            $p['url'] = 'gruppe.php?id=' . $targetId;
            break;
        case 'gruppenbeitrag':
            $row=$one('SELECT sp.*,s.name AS group_name,m.username AS author_username,m.display_name AS author_display FROM {squad_posts} sp JOIN {squads} s ON s.id=sp.squad_id JOIN {members} m ON m.id=sp.member_id WHERE sp.id=:id LIMIT 1',[':id'=>$targetId]);
            if($row===null)break;$p['exists']=true;$author($row);$p['title']='Beitrag in „'.$row['group_name'].'“';$p['text']=(string)$row['content'];$p['thumb']=(string)($row['image_path']??'');$p['status_label']=(string)($row['status']??'visible')==='hidden'?'Ausgeblendet':'Sichtbar';$p['hidden']=(string)($row['status']??'')==='hidden';$p['can_hide']=true;$p['can_delete']=true;$p['url']='gruppe.php?id='.(int)$row['squad_id'];break;
        case 'nachricht':
        case 'chat_nachricht':
            $row = $one('SELECT cm.*, m.username AS author_username, m.display_name AS author_display FROM {chat_messages} cm JOIN {members} m ON m.id = cm.sender_id WHERE cm.id = :id LIMIT 1', [':id' => $targetId]);
            if ($row === null) break;
            $p['exists'] = true;
            $author(['author_id' => $row['sender_id'], 'author_display' => $row['author_display'], 'author_username' => $row['author_username'], 'created_at' => $row['created_at']]);
            $p['title'] = reportTypeLabel($type, $kind) . ' #' . $targetId;
            $p['text'] = (string) ($row['body'] ?? '');
            if ($p['text'] === '' && !empty($row['image_path'])) $p['text'] = '🖼 Bild';
            if ($p['text'] === '' && !empty($row['voice_path'])) $p['text'] = '🎤 Sprachnachricht';
            $p['thumb'] = (string) ($row['image_path'] ?? '');
            $p['status_label'] = !empty($row['is_deleted']) ? 'Gelöscht' : 'Sichtbar';
            $p['hidden'] = !empty($row['is_deleted']);
            $p['can_delete'] = empty($row['is_deleted']);
            $p['url'] = 'chat.php';
            break;
        case 'galerie_foto':
            $row = $one('SELECT p.*, a.title AS album_title, m.username AS author_username, m.display_name AS author_display FROM {gallery_photos} p JOIN {gallery_albums} a ON a.id = p.album_id JOIN {members} m ON m.id = p.member_id WHERE p.id = :id LIMIT 1', [':id' => $targetId]);
            if ($row === null) break;
            $p['exists'] = true; $author($row);
            $p['title'] = 'Galerie-Foto in „' . (string) $row['album_title'] . '“';
            $p['text'] = (string) ($row['caption'] ?? '');
            $p['thumb'] = (string) (($row['thumb_path'] ?? '') !== '' ? $row['thumb_path'] : $row['file_path']);
            $p['status_label'] = (string) $row['status'] === 'hidden' ? 'Ausgeblendet' : 'Sichtbar';
            $p['hidden'] = (string) $row['status'] === 'hidden';
            $p['can_hide'] = true; $p['can_delete'] = true;
            $p['url'] = 'galerie.php?album=' . (int) $row['album_id'] . '&foto=' . $targetId;
            break;
        case 'galerie_kommentar':
            $row = $one('SELECT c.*, p.album_id, m.username AS author_username, m.display_name AS author_display FROM {gallery_comments} c JOIN {gallery_photos} p ON p.id = c.photo_id JOIN {members} m ON m.id = c.member_id WHERE c.id = :id LIMIT 1', [':id' => $targetId]);
            if ($row === null) break;
            $p['exists'] = true; $author($row);
            $p['title'] = 'Galerie-Kommentar #' . $targetId;
            $p['text'] = (string) $row['body'];
            $p['status_label'] = (string) $row['status'] === 'hidden' ? 'Ausgeblendet' : 'Sichtbar';
            $p['hidden'] = (string) $row['status'] === 'hidden';
            $p['can_hide'] = true; $p['can_delete'] = true;
            $p['url'] = 'galerie.php?album=' . (int) $row['album_id'] . '&foto=' . (int) $row['photo_id'];
            break;
        case 'apk':
            $row = function_exists('apkGet') ? apkGet($targetId) : null;
            if ($row === null) break;
            $p['exists'] = true;
            $author($row);
            $p['title'] = (string) $row['name'] . ' v' . (string) $row['version'];
            $p['text'] = (string) ($row['description'] ?? '');
            $p['thumb'] = (string) ($row['icon_path'] ?? '');
            $p['status_label'] = (string) $row['status'] === 'approved' ? 'Freigegeben' : ((string) $row['status'] === 'waiting' ? 'Wartet' : 'Abgelehnt');
            $p['hidden'] = (string) $row['status'] !== 'approved';
            $p['can_hide'] = true;
            $p['can_delete'] = true;
            $p['url'] = 'apk-detail.php?id=' . $targetId;
            break;
    }
    return $p;
}

/** Ziel ausblenden (true) bzw. wieder einblenden (false). */
function reportSetTargetHidden(string $type, int $targetId, bool $hide): bool
{
    $pdo = getPDO();
    try {
        switch ($type) {
            case 'wall':
                $pdo->prepare('UPDATE {wall_posts} SET status = :s WHERE id = :id')->execute([':s' => $hide ? 'hidden' : 'visible', ':id' => $targetId]);
                return true;
            case 'clip':
                $pdo->prepare('UPDATE {clips} SET visible = :v WHERE id = :id')->execute([':v' => $hide ? 0 : 1, ':id' => $targetId]);
                return true;
            case 'gaestebuch':
                $pdo->prepare('UPDATE {guestbook} SET approved = :v WHERE id = :id')->execute([':v' => $hide ? 0 : 1, ':id' => $targetId]);
                return true;
            case 'frage':
                if ($hide) {
                    $pdo->prepare("UPDATE {profile_questions} SET status = 'hidden' WHERE id = :id")->execute([':id' => $targetId]);
                } else {
                    $pdo->prepare("UPDATE {profile_questions} SET status = IF(answer IS NULL OR answer = '', 'open', 'answered') WHERE id = :id")->execute([':id' => $targetId]);
                }
                return true;
            case 'forum_thema':
                $pdo->prepare('UPDATE {forum_topics} SET status = :s WHERE id = :id')->execute([':s' => $hide ? 'hidden' : 'open', ':id' => $targetId]);
                return true;
            case 'forum_antwort':
                $pdo->prepare('UPDATE {forum_posts} SET status = :s WHERE id = :id')->execute([':s' => $hide ? 'hidden' : 'visible', ':id' => $targetId]);
                $post = function_exists('getForumPost') ? getForumPost($targetId) : null;
                if ($post !== null && function_exists('refreshForumTopicStats')) {
                    refreshForumTopicStats((int) $post['topic_id']);
                }
                return true;
            case 'galerie_foto':
                $pdo->prepare('UPDATE {gallery_photos} SET status = :s WHERE id = :id')->execute([':s' => $hide ? 'hidden' : 'visible', ':id' => $targetId]);
                return true;
            case 'galerie_kommentar':
                $pdo->prepare('UPDATE {gallery_comments} SET status = :s WHERE id = :id')->execute([':s' => $hide ? 'hidden' : 'visible', ':id' => $targetId]);
                return true;
            case 'gruppenbeitrag':
                $pdo->prepare('UPDATE {squad_posts} SET status=:s WHERE id=:id')->execute([':s'=>$hide?'hidden':'visible',':id'=>$targetId]);return true;
            case 'apk':
                return function_exists('apkSetStatus') && apkSetStatus($targetId, $hide ? 'rejected' : 'approved');
        }
    } catch (Throwable $ex) {
        return false;
    }
    return false;
}

/**
 * Ziel-Inhalt endgültig löschen (Dateien + Relationen über die
 * bestehenden Lösch-Helfer). Profil wird nie gelöscht (dafür gibt es
 * Sperren in der Mitglieder-Verwaltung).
 */
function reportDeleteTarget(string $type, int $targetId): bool
{
    $pdo = getPDO();
    try {
        switch ($type) {
            case 'wall':
                deleteWallPostCompletely($targetId);
                return true;
            case 'clip':
                $stmt = $pdo->prepare('SELECT file_path, cover_path FROM {clips} WHERE id = :id LIMIT 1');
                $stmt->execute([':id' => $targetId]);
                $row = $stmt->fetch();
                if ($row !== false) {
                    foreach (['file_path', 'cover_path'] as $col) {
                        $path = (string) ($row[$col] ?? '');
                        if ($path !== '' && !str_contains($path, '..') && is_file(__DIR__ . '/../' . $path)) {
                            @unlink(__DIR__ . '/../' . $path);
                        }
                    }
                }
                try { $pdo->prepare('DELETE FROM {clip_comment_likes} WHERE comment_id IN (SELECT id FROM {clip_comments} WHERE clip_id = :id)')->execute([':id' => $targetId]); } catch (Throwable $ex) {}
                foreach (['clip_likes', 'clip_comments', 'clip_saves', 'clip_views'] as $t) {
                    try { $pdo->prepare('DELETE FROM {' . $t . '} WHERE clip_id = :id')->execute([':id' => $targetId]); } catch (Throwable $ex) {}
                }
                try { $pdo->prepare('UPDATE {wall_posts} SET clip_id = NULL WHERE clip_id = :id')->execute([':id' => $targetId]); } catch (Throwable $ex) {}
                $pdo->prepare('DELETE FROM {clips} WHERE id = :id')->execute([':id' => $targetId]);
                return true;
            case 'gaestebuch':
                $pdo->prepare('DELETE FROM {guestbook} WHERE id = :id')->execute([':id' => $targetId]);
                return true;
            case 'feedback':
                $pdo->prepare('DELETE FROM {feedback_likes} WHERE feedback_id = :id')->execute([':id' => $targetId]);
                $pdo->prepare('DELETE FROM {feedback_posts} WHERE id = :id')->execute([':id' => $targetId]);
                return true;
            case 'frage':
                $pdo->prepare('DELETE FROM {profile_questions} WHERE id = :id')->execute([':id' => $targetId]);
                return true;
            case 'forum_thema':
                deleteForumTopicCompletely($targetId);
                return true;
            case 'forum_antwort':
                deleteForumPostCompletely($targetId);
                return true;
            case 'gruppe':
                if(function_exists('groupDelete'))groupDelete($targetId);else{$pdo->prepare('DELETE FROM {squad_posts} WHERE squad_id=:id')->execute([':id'=>$targetId]);$pdo->prepare('DELETE FROM {squad_memberships} WHERE squad_id=:id')->execute([':id'=>$targetId]);$pdo->prepare('DELETE FROM {squads} WHERE id=:id')->execute([':id'=>$targetId]);}
                return true;
            case 'gruppenbeitrag':
            $row=$one('SELECT sp.*,s.name AS group_name,m.username AS author_username,m.display_name AS author_display FROM {squad_posts} sp JOIN {squads} s ON s.id=sp.squad_id JOIN {members} m ON m.id=sp.member_id WHERE sp.id=:id LIMIT 1',[':id'=>$targetId]);
            if($row===null)break;$p['exists']=true;$author($row);$p['title']='Beitrag in „'.$row['group_name'].'“';$p['text']=(string)$row['content'];$p['thumb']=(string)($row['image_path']??'');$p['status_label']=(string)($row['status']??'visible')==='hidden'?'Ausgeblendet':'Sichtbar';$p['hidden']=(string)($row['status']??'')==='hidden';$p['can_hide']=true;$p['can_delete']=true;$p['url']='gruppe.php?id='.(int)$row['squad_id'];break;
        case 'nachricht':
            case 'chat_nachricht':
                $pdo->prepare('UPDATE {chat_messages} SET is_deleted = 1 WHERE id = :id')->execute([':id' => $targetId]);
                try { $pdo->prepare("UPDATE {chat_reports} SET status = 'reviewed' WHERE message_id = :id AND status = 'open'")->execute([':id' => $targetId]); } catch (Throwable $ex) {}
                return true;
            case 'galerie_foto':
                $photo = galleryPhoto($targetId);
                if ($photo === null) return false;
                galleryDeletePhotoRow($photo);
                return true;
            case 'galerie_kommentar':
                $pdo->prepare('DELETE FROM {gallery_comments} WHERE id = :id')->execute([':id' => $targetId]);
                return true;
            case 'apk':
                return function_exists('apkDelete') && apkDelete($targetId);
        }
    } catch (Throwable $ex) {
        return false;
    }
    return false;
}

/**
 * Eine Admin-Aktion auf eine Meldung ausführen. Rückgabe: Meldetext
 * fürs Panel. Ausblenden/Löschen/Verwarnen schließen alle offenen
 * Meldungen zum selben Ziel als geprüft; alles landet im Audit-Log.
 */
function reportHandleAdminAction(string $action, int $reportId): string
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT * FROM {reports} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $reportId]);
    $rep = $stmt->fetch();
    if ($rep === false) {
        return 'Meldung nicht gefunden.';
    }
    $type = (string) $rep['target_type'];
    $targetId = (int) $rep['target_id'];
    $kind = (string) ($rep['target_kind'] ?? '');
    $label = reportTypeLabel($type, $kind) . ' #' . $targetId;

    if ($action === 'geprueft' || $action === 'erledigt') {
        $pdo->prepare("UPDATE {reports} SET status = 'reviewed' WHERE id = :id")->execute([':id' => $reportId]);
        auditLog('moderation', 'Meldung #' . $reportId . ' (' . $label . ') als geprüft markiert.');
        return 'Meldung als geprüft markiert.';
    }
    if ($action === 'ablehnen') {
        $pdo->prepare("UPDATE {reports} SET status = 'dismissed' WHERE id = :id")->execute([':id' => $reportId]);
        auditLog('moderation', 'Meldung #' . $reportId . ' (' . $label . ') abgelehnt.');
        return 'Meldung abgelehnt.';
    }
    if ($action === 'meldung_loeschen' || $action === 'loeschen') {
        $pdo->prepare('DELETE FROM {reports} WHERE id = :id')->execute([':id' => $reportId]);
        auditLog('moderation', 'Meldung #' . $reportId . ' (' . $label . ') gelöscht.');
        return 'Meldung gelöscht.';
    }
    if (in_array($action, ['ziel_ausblenden', 'ziel_einblenden', 'ziel_loeschen'], true)
        && !reportTargetPreview($type, $targetId, $kind)['exists']) {
        reportCloseRelated($type, $targetId);
        return $label . ' existiert nicht mehr — Meldung(en) als geprüft markiert.';
    }
    if ($action === 'ziel_ausblenden' || $action === 'ziel_einblenden') {
        $hide = $action === 'ziel_ausblenden';
        if (!reportSetTargetHidden($type, $targetId, $hide)) {
            return $label . ' kann nicht ' . ($hide ? 'ausgeblendet' : 'eingeblendet') . ' werden.';
        }
        $closed = $hide ? reportCloseRelated($type, $targetId) : 0;
        auditLog('moderation', $label . ' ' . ($hide ? 'ausgeblendet' : 'wieder eingeblendet') . ' (Meldung #' . $reportId . ($closed > 0 ? ', ' . $closed . ' Meldung(en) geprüft' : '') . ').');
        return $label . ' ' . ($hide ? 'ausgeblendet, Meldung(en) als geprüft markiert.' : 'wieder eingeblendet.');
    }
    if ($action === 'ziel_loeschen') {
        if (!reportDeleteTarget($type, $targetId)) {
            return $label . ' konnte nicht gelöscht werden.';
        }
        $closed = reportCloseRelated($type, $targetId);
        auditLog('moderation', $label . ' gelöscht (Meldung #' . $reportId . ', ' . $closed . ' Meldung(en) geprüft).');
        return $label . ' gelöscht, Meldung(en) als geprüft markiert.';
    }
    if ($action === 'verwarnen') {
        $preview = reportTargetPreview($type, $targetId, $kind);
        $authorId = (int) $preview['author_id'];
        if ($authorId <= 0) {
            return 'Kein Mitglied zum Verwarnen gefunden.';
        }
        $catLabel = reportReasonCategoryLabel((string) ($rep['reason_category'] ?? ''));
        notifyMember($authorId, 'moderation_warning', null, $targetId,
            '⚠️ Verwarnung: Ein Inhalt von dir (' . reportTypeLabel($type, $kind) . ($catLabel !== '' ? ', Grund: ' . $catLabel : '') . ') wurde gemeldet und von der Moderation geprüft. Bitte halte dich an die Community-Regeln.',
            '');
        $closed = reportCloseRelated($type, $targetId);
        auditLog('moderation', 'Mitglied #' . $authorId . ' verwarnt wegen ' . $label . ' (Meldung #' . $reportId . ', ' . $closed . ' Meldung(en) geprüft).');
        return 'Verwarnung an ' . ($preview['author_name'] !== '' ? $preview['author_name'] : 'das Mitglied') . ' geschickt, Meldung(en) als geprüft markiert.';
    }
    return 'Unbekannte Aktion.';
}

/**
 * Eine Meldung als mobile Karte rendern (Vorschau + Aktionen).
 * $formAction = Ziel-URL der POST-Formulare (moderation.php/meldungen.php),
 * $keepQuery = Query-String für Filter-Erhalt (ohne führendes ?).
 */
function reportCardHtml(array $r, string $formAction, string $keepQuery = ''): string
{
    $type = (string) $r['target_type'];
    $kind = (string) ($r['target_kind'] ?? '');
    $targetId = (int) $r['target_id'];
    $preview = reportTargetPreview($type, $targetId, $kind);
    $category = (string) ($r['reason_category'] ?? '');
    $catLabel = reportReasonCategoryLabel($category);
    $status = (string) $r['status'];
    $actionUrl = $formAction . ($keepQuery !== '' ? '?' . $keepQuery : '');
    $btn = static function (string $action, string $label, string $class = '', string $confirm = '') use ($actionUrl, $r): string {
        return '<form method="post" action="' . e($actionUrl) . '" class="inline-form"'
            . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
            . '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">'
            . '<input type="hidden" name="kind" value="meldung">'
            . '<input type="hidden" name="action" value="' . e($action) . '">'
            . '<input type="hidden" name="id" value="' . (int) $r['id'] . '">'
            . '<button class="btn btn-small' . ($class !== '' ? ' ' . $class : '') . '" type="submit">' . e($label) . '</button></form>';
    };

    $html = '<article class="card report-card">';
    $html .= '<div class="report-card-head">';
    $html .= '<strong>⚑ ' . e(reportTypeLabel($type, $kind)) . ' #' . $targetId . '</strong>';
    if ($catLabel !== '') {
        $html .= ' ' . admin_badge($catLabel, 'warn');
    }
    $html .= ' ' . ($status === 'open' ? admin_badge('Offen', 'warn') : ($status === 'reviewed' ? admin_badge('Geprüft', 'ok') : admin_badge('Abgelehnt', 'muted')));
    $html .= '<span class="muted small"> ' . e(formatDate((string) $r['created_at']))
        . ' · gemeldet von ' . e((string) ($r['reporter_display'] ?? '—'))
        . (($r['reporter_name'] ?? '') !== '' ? ' (@' . e((string) $r['reporter_name']) . ')' : '') . '</span>';
    $html .= '</div>';
    $html .= '<p class="report-reason"><strong>Grund:</strong> ' . e((string) $r['reason']) . '</p>';

    if (!$preview['exists']) {
        $html .= '<p class="muted">Der gemeldete Inhalt existiert nicht mehr (bereits gelöscht).</p>';
    } else {
        $html .= '<div class="report-preview">';
        if ($preview['thumb'] !== '') {
            $thumb = $preview['thumb'];
            $src = preg_match('#^https?://#i', $thumb) === 1 ? $thumb : '../' . ltrim($thumb, '/');
            $html .= '<img class="report-thumb" src="' . e($src) . '" alt="" loading="lazy">';
        }
        $html .= '<div class="report-preview-body">';
        if ($preview['title'] !== '') {
            $html .= '<strong>' . e($preview['title']) . '</strong><br>';
        }
        if ($preview['text'] !== '') {
            $text = mb_strlen($preview['text']) > 300 ? mb_substr($preview['text'], 0, 297) . '…' : $preview['text'];
            $html .= '<span class="report-preview-text">' . nl2br(e($text)) . '</span><br>';
        }
        $html .= '<span class="muted small">';
        if ($preview['author_name'] !== '') {
            $html .= 'von ' . e($preview['author_name'])
                . ($preview['author_username'] !== '' ? ' (@' . e($preview['author_username']) . ')' : '');
        }
        if ($preview['created_at'] !== '') {
            $html .= ' · ' . e(formatDate($preview['created_at']));
        }
        if ($preview['status_label'] !== '') {
            $html .= ' · ' . e($preview['status_label']);
        }
        $html .= '</span></div></div>';
    }

    $html .= '<div class="report-actions">';
    if ($preview['exists'] && $preview['url'] !== '') {
        $html .= '<a class="btn btn-small btn-ghost" href="../' . e($preview['url']) . '" target="_blank" rel="noopener">👁 Ansehen</a>';
    }
    if ($preview['author_id'] > 0) {
        $html .= '<a class="btn btn-small btn-ghost" href="mitglied-bearbeiten.php?id=' . (int) $preview['author_id'] . '">Mitglied bearbeiten / sperren →</a>';
    }
    if ($status === 'open' && $preview['exists']) {
        if ($preview['can_hide']) {
            $html .= $preview['hidden']
                ? $btn('ziel_einblenden', 'Einblenden')
                : $btn('ziel_ausblenden', 'Ausblenden', 'btn-secondary');
        }
        if ($preview['can_delete']) {
            $html .= $btn('ziel_loeschen', 'Inhalt löschen', 'btn-danger', reportTypeLabel($type, $kind) . ' #' . $targetId . ' wirklich endgültig löschen?');
        }
        if ($preview['author_id'] > 0) {
            $html .= $btn('verwarnen', '⚠️ Verwarnen', 'btn-secondary', 'Verwarnung an das Mitglied schicken?');
        }
    }
    if ($status === 'open') {
        $html .= $btn('geprueft', 'Geprüft');
        $html .= $btn('ablehnen', 'Ablehnen', 'btn-secondary');
    }
    $html .= $btn('meldung_loeschen', 'Meldung löschen', 'btn-danger', 'Diese Meldung wirklich löschen?');
    $html .= '</div></article>';
    return $html;
}
