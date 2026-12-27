<?php
// v7.3: Forum-Anhang-Download — nur für Mitglieder, die das Thema lesen
// dürfen (public_read bzw. Login). Datei ist per .htaccess nicht direkt
// abrufbar.
declare(strict_types=1);
require_once __DIR__ . '/includes/forum.php';
$me = currentMember();
$id = (int) ($_GET['id'] ?? 0);
if (!forumAttachmentsTableExists()) {
    header('Location: forum.php');
    exit;
}
$stmt = getPDO()->prepare('SELECT a.*, t.member_id AS topic_member_id, t.category_id, t.is_archived, t.deleted_at AS topic_deleted_at FROM {forum_attachments} a JOIN {forum_topics} t ON t.id = a.topic_id WHERE a.id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$a = $stmt->fetch();
if ($a === false) {
    header('Location: forum.php');
    exit;
}
// v9.2.0: Anhänge archivierter Themen nur für Admin/Mod.
if (!empty($a['is_archived']) && !forumCanSeeArchived($me)) {
    http_response_code(404);
    header('Location: forum.php');
    exit;
}
if($me!==null&&!forumIsModerator($me)&&!canViewAuthorContent($me,(int)$a['topic_member_id'])){http_response_code(404);header('Location: forum.php');exit;}
$category = getForumCategory((int) $a['category_id']);
if ($category === null || !forumCanReadCategory($me, $category)) {
    if($me===null)requireMemberLogin('Bitte einloggen, um diesen Anhang zu sehen.');
    http_response_code(404);header('Location: forum.php');exit;
}
$root = realpath(__DIR__);
$real = realpath($root . '/' . (string) $a['filename']);
if ($real === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'forum' . DIRECTORY_SEPARATOR) || !is_file($real)) {
    header('Location: forum-thema.php?id=' . (int) $a['topic_id']);
    exit;
}
$mime = (string) ($a['mime'] ?? 'application/octet-stream');
if ($mime === '') {
    $mime = 'application/octet-stream';
}
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._\-]/', '_', (string) $a['original_name']) . '"');
header('Content-Length: ' . filesize($real));
header('Cache-Control: private, max-age=0, must-revalidate');
readfile($real);
exit;
