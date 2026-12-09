<?php
// AJAX-Endpunkt "Verbindung testen" (Schritt 3) — nur POST + CSRF, nur
// wenn die Seite noch nicht installiert ist. Gibt JSON zurück, kein
// Passwort wird geloggt oder zurückgegeben.
// v6.2: Prüft zusätzlich, ob der DB-Benutzer in der eingetragenen
// Datenbank Tabellen anlegen darf (Test-Tabelle anlegen, schreiben,
// lesen, löschen). Fehlt das Recht, kommt ok:false mit der genauen
// Meldung — der Nutzer muss dann nur das Recht im Hoster-Panel
// setzen, nichts von Hand importieren.
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');
if (install_is_installed()) {
    echo json_encode(['ok' => false, 'error' => 'Die Seite ist bereits installiert.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Nur POST erlaubt.']);
    exit;
}
install_csrf_check();

$host = trim((string) ($_POST['db_host'] ?? ''));
$user = trim((string) ($_POST['db_user'] ?? ''));
$pass = (string) ($_POST['db_pass'] ?? '');
$name = trim((string) ($_POST['db_name'] ?? ''));
if ($host === '' || $user === '') {
    echo json_encode(['ok' => false, 'error' => 'Bitte Host und Benutzername ausfüllen.']);
    exit;
}
if ($name === '') {
    $test = install_test_connection($host, $user, $pass);
    echo json_encode(['ok' => $test['ok'], 'error' => $test['error'], 'version' => $test['version']]);
    exit;
}
$access = install_test_db_access($host, $user, $pass, $name);
if (!$access['connect']) {
    echo json_encode(['ok' => false, 'error' => $access['error'], 'version' => '']);
    exit;
}
if (!$access['db_exists']) {
    echo json_encode(['ok' => true, 'error' => '', 'version' => $access['version'], 'db' => 'missing',
        'db_hint' => 'Datenbank "' . $name . '" existiert noch nicht — der Installer versucht sie anzulegen. Klappt das nicht, lege sie im Hoster-Panel an.']);
    exit;
}
if ($access['rights'] === 'denied') {
    echo json_encode(['ok' => false, 'error' => $access['error'], 'version' => $access['version'], 'db' => 'exists', 'rights' => 'denied']);
    exit;
}
echo json_encode(['ok' => true, 'error' => '', 'version' => $access['version'], 'db' => 'exists', 'rights' => 'ok',
    'db_hint' => 'Datenbank existiert, Tabellen anlegen ist erlaubt.']);
