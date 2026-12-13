<?php
// v7.6: Willkommens-Ablauf dauerhaft ausblenden (nur eingeloggt, CSRF).
// Danach erscheint die Checkliste nie wieder und es gibt keine
// Abschluss-Belohnung (siehe includes/welcome.php).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
requireMemberLogin();
$member = currentMember();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $member !== null) {
    csrf_check();
    welcomeDismiss((int) $member['id']);
}
$return = (string) ($_POST['return'] ?? 'index.php');
if (!in_array($return, ['index.php', 'mein-profil.php', 'wall.php'], true)) {
    $return = 'index.php';
}
header('Location: ' . $return);
exit;
