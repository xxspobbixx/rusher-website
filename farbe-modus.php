<?php
// v8.0: Farbmodus speichern (Dark Mode, Punkte 1+2).
// POST mode=auto|light|dark + CSRF. Setzt immer das Cookie (1 Jahr,
// Gäste + Mitglieder), speichert bei eingeloggten Mitgliedern zusätzlich
// in members.color_mode — aber nur, wenn die Spalte existiert (halbes
// Update / Migration noch nicht gelaufen = kein Fehler, nur Cookie).
// Antwort: JSON für fetch (Accept: application/json, X-Requested-With
// oder ajax=1), sonst sicherer Redirect zurück auf die eigene Seite
// (No-JS-Fallback des Header-Buttons).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';

$wantsJson = (string) ($_POST['ajax'] ?? '') === '1'
    || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
    || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    if ($wantsJson) {
        http_response_code(405);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Nur POST erlaubt.']);
        exit;
    }
    header('Location: index.php');
    exit;
}

csrf_check();

$mode = normalizeColorMode((string) ($_POST['mode'] ?? ''));
if ($mode === null) {
    if ($wantsJson) {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Ungültiger Farbmodus.']);
        exit;
    }
    header('Location: index.php');
    exit;
}

setColorModeCookie($mode);

$savedToMember = false;
$member = currentMember();
if ($member !== null) {
    try {
        if (function_exists('memberColumnExists') && memberColumnExists('color_mode')) {
            getPDO()->prepare('UPDATE {members} SET color_mode = :mode WHERE id = :id')
                ->execute([':mode' => $mode, ':id' => (int) $member['id']]);
            $savedToMember = true;
        }
    } catch (Throwable $ex) {
        // Spalte fehlt / DB kurz weg: Cookie gilt trotzdem, kein Abbruch.
        $savedToMember = false;
    }
}

if ($wantsJson) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'mode' => $mode, 'saved_to_member' => $savedToMember]);
    exit;
}

// Rücksprung nur auf eigene Seiten (kein Open Redirect).
$return = (string) ($_POST['return'] ?? '');
if (!preg_match('/^[a-z0-9\-]+\.php(\?[a-zA-Z0-9\-_=&%+.\/]*)?$/', $return)) {
    $return = 'index.php';
    $refererPath = (string) (parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH) ?? '');
    $refererFile = basename($refererPath);
    if (preg_match('/^[a-z0-9\-]+\.php$/', $refererFile) && $refererFile !== 'farbe-modus.php') {
        $return = $refererFile;
    }
}
header('Location: ' . $return);
exit;
