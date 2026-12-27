<?php
// v7.0: Daten-Export — eigene Daten als JSON (Profil, Wall-Beiträge,
// Kommentare, Freunde, Punkte-Verlauf, Badges, Inventar, Haustiere,
// Spielstände, Glücksrad, gemerkte Beiträge). OHNE Passwort-Hashes und
// OHNE TOTP-Secrets/Backup-Codes. Nur für das eigene Konto.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
require_once __DIR__ . '/includes/profile_settings.php';
requireMemberLogin('Bitte einloggen, um deine Daten zu exportieren.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$data = v70MemberExportData((int) $me['id']); $data['profile_settings']=profileSettingsGet((int)$me['id']); $data['profile_details']=profileDetailsGet((int)$me['id']);
$filename = 'rusher-datenexport-' . (string) $me['username'] . '-' . date('Y-m-d') . '.json';
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
