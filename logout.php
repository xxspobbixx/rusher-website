<?php
// Mitglieder-Logout (v3). Loggt nur das Mitglied aus, nicht den Admin.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
memberLogout();
header('Location: index.php');
exit;
