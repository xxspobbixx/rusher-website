<?php
// Favorit umschalten (v3): Artikel oder Projekt merken / entmerken.
// Nur per POST + CSRF, nur für eingeloggte Mitglieder. Leitet zurück.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
requireMemberLogin();
$member = currentMember();
if ($member === null) {
    header('Location: login.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: mein-profil.php');
    exit;
}
csrf_check();
$type = (string) ($_POST['item_type'] ?? '');
$itemId = (int) ($_POST['item_id'] ?? 0);
$return = (string) ($_POST['return'] ?? 'mein-profil.php');
// Rücksprung nur auf eigene Seiten (keine externen URLs / kein Open Redirect).
if (!preg_match('/^[a-z0-9\-]+\.php(\?[a-zA-Z0-9\-_=&%+.\/]*)?$/', $return)) {
    $return = 'mein-profil.php';
}
if (!in_array($type, ['artikel', 'projekt'], true) || $itemId <= 0) {
    header('Location: ' . $return);
    exit;
}
$table = $type === 'artikel' ? 'articles' : 'projects';
$pdo = getPDO();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE id = :id AND visible = 1');
$stmt->execute([':id' => $itemId]);
if ((int) $stmt->fetchColumn() === 0) {
    header('Location: ' . $return);
    exit;
}
if (isFavorite((int) $member['id'], $type, $itemId)) {
    $pdo->prepare('DELETE FROM {member_favorites} WHERE member_id = :m AND item_type = :t AND item_id = :i')->execute([
        ':m' => (int) $member['id'], ':t' => $type, ':i' => $itemId,
    ]);
} else {
    $pdo->prepare('INSERT INTO {member_favorites} (member_id, item_type, item_id) VALUES (:m, :t, :i)')->execute([
        ':m' => (int) $member['id'], ':t' => $type, ':i' => $itemId,
    ]);
}
header('Location: ' . $return);
exit;
