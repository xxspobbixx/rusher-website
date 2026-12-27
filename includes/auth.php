<?php
// Session-Login für das Admin-Panel.
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/security.php'; // v6.4: Sitzungen, Login-Verlauf, Audit-Log
require_once __DIR__ . '/security.php'; // v6.4: Sitzungen, Login-Verlauf, Audit-Log

function isLoggedIn(): bool
{
    if (empty($_SESSION['admin_id']) || empty($_SESSION['admin_user'])) {
        return false;
    }
    // v6.4: Wurde diese Sitzung widerrufen („Alle anderen abmelden“ auf
    // einem anderen Gerät), gilt sie als ausgeloggt.
    return sessionRecordStillValid('admin');
}

function requireLogin(): void
{
    if (isLoggedIn() && function_exists('touchSessionRecord')) touchSessionRecord('admin');
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
    // v9.0.0: 2FA-Pflicht (Admin → Sicherheit) — ohne eingerichtete 2FA
    // geht es nur auf die Sicherheits-Seite (Einrichten) und zum Logout.
    if (settingBool('admin_2fa_required', false)) {
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (!in_array($script, ['sicherheit.php', 'logout.php', 'login.php', 'login-2fa.php'], true)) {
            try {
                $stmt = getPDO()->prepare('SELECT totp_enabled, totp_secret FROM {users} WHERE id = :id LIMIT 1');
                $stmt->execute([':id' => (int) $_SESSION['admin_id']]);
                $row = $stmt->fetch();
                if ($row === false || (int) ($row['totp_enabled'] ?? 0) !== 1 || empty($row['totp_secret'])) {
                    header('Location: sicherheit.php?2fa-pflicht=1');
                    exit;
                }
            } catch (Throwable $ex) {
            }
        }
    }
}

function loginUser(int $id, string $username): void
{
    session_regenerate_id(true);
    $_SESSION['admin_id'] = $id;
    $_SESSION['admin_user'] = $username;
    // v6.4: Sitzung in user_sessions anlegen (Login-Verlauf/Sitzungen).
    createSessionRecord('admin', $id);
}

function logoutUser(): void
{
    // v6.4: Sitzungs-Datensatz löschen (vor dem Session-Abriss).
    deleteSessionRecord('admin');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
