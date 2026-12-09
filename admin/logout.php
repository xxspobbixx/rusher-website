<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
auditLog('admin_logout', 'Admin-Logout.');
logoutUser();
header('Location: login.php');
exit;
