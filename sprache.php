<?php
// v10.3.0: Sprache umschalten (DE/EN). Mitglieder: Profil-Einstellung
// "language" wird gespeichert; Gäste: Cookie r2510_lang (1 Jahr).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/i18n.php';

$lang = i18nNormalize((string) ($_GET['lang'] ?? $_POST['lang'] ?? 'de'));
i18nRemember($lang);
$member = currentMember();
if ($member !== null && function_exists('profileSettingsSave')) {
    try { profileSettingsSave((int) $member['id'], ['language' => $lang]); } catch (Throwable $ex) {}
}
// Nur interne Rücksprung-Ziele (kein Open Redirect).
$back = (string) ($_GET['back'] ?? $_POST['back'] ?? 'index.php');
if (!preg_match('~^[a-z0-9\-]+\.php(\?[a-zA-Z0-9\-_=&%+./]*)?(#[a-zA-Z0-9\-_]+)?$~', $back)) {
    $back = $member !== null ? 'wall.php' : 'index.php';
}
$sep=str_contains($back,'?')?'&':'?'; $back.=$sep.'lang='.$lang; header('Cache-Control: no-store, private'); header('Location: ' . $back);
exit;
