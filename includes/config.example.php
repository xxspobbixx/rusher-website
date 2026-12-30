<?php
// rusher-website v11.0.1 — zentrale Konfiguration
// VORLAGE für die manuelle Installation (ohne Installer):
// 1. Diese Datei als includes/config.php kopieren.
// 2. DB_HOST / DB_NAME / DB_USER / DB_PASS unten eintragen.
// 3. INSTALLED auf true setzen, Installer ausführen (Schema ist eingebettet), Admin anlegen
//    (siehe README, Abschnitt "Manuelle Installation").
// 4. storage/installed.lock anlegen (leere Datei), install/ löschen.
// VORLAGE für die manuelle Installation (ohne Installer):
// 1. Diese Datei als includes/config.php kopieren.
// 2. DB_HOST / DB_NAME / DB_USER / DB_PASS unten eintragen.
// 3. INSTALLED auf true setzen, Installer ausführen (Schema ist eingebettet), Admin anlegen
//    (siehe README, Abschnitt "Manuelle Installation").
// 4. storage/installed.lock anlegen (leere Datei), install/ löschen.
declare(strict_types=1);

define('DB_HOST', 'localhost');
define('DB_NAME', 'rusher_website');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');
// Tabellen-Präfix (Standard leer). Der Installer kann z. B. "r2510_"
// setzen; der Code löst {tabelle} dann zu r2510_tabelle auf.
define('DB_PREFIX', '');

// false = Seite ist noch nicht installiert -> Weiterleitung zum Installer.
// Der Installer schreibt hier true und legt storage/installed.lock an.
define('INSTALLED', false);

define('SITE_NAME', 'rusher2510');

// BASE_URL / ASSET_URL — leitet sich automatisch aus dem Script-Pfad ab,
// damit CSS/JS auch dann laden, wenn die Seite in einem Unterordner liegt
// (z. B. /rusher-website/ oder /rusher-website/admin/).
// Leer ('') = Seite liegt direkt im Web-Root.
if (!defined('BASE_URL')) {
    $v4Script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $v4Dir = str_replace('\\', '/', dirname($v4Script));
    if (basename($v4Dir) === 'admin') {
        $v4Dir = dirname($v4Dir); // admin/ -> Wurzel der Seite
    }
    if (basename($v4Dir) === 'install') {
        $v4Dir = dirname($v4Dir); // install/ -> Wurzel der Seite
    }
    $v4Dir = rtrim($v4Dir, '/');
    define('BASE_URL', $v4Dir === '/' || $v4Dir === '.' ? '' : $v4Dir);
}
// ASSET_URL = Basis für alle statischen Dateien (CSS/JS).
if (!defined('ASSET_URL')) {
    define('ASSET_URL', BASE_URL);
}
// Versionsnummer für Cache-Busting: style.css?v=6 usw. — Handy-Chrome
// nimmt so keine alte, kaputte CSS aus dem Cache.
define('ASSET_VERSION', '11.0.1');
define('SITE_VERSION', '11.0.1');

// Fehleranzeige: im Produktivbetrieb auf 0 setzen (der Installer tut das).
error_reporting(E_ALL);
ini_set('display_errors', '0');

// Sichere Session-Cookies
ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// v6: Ist die Seite installiert? Zwei Signale: das INSTALLED-Flag in
// dieser Datei und die Sperrdatei storage/installed.lock (legt der
// Installer nach erfolgreicher Installation an).
function r2510_is_installed(): bool
{
    if (defined('INSTALLED') && INSTALLED === true) {
        return true;
    }
    return is_file(__DIR__ . '/../storage/installed.lock');
}

// Nicht installiert -> zum Installer (wie bei WordPress). Nicht im
// Installer selbst, nicht in der CLI (php -l, Tests) und nicht bei
// direkten Aufrufen unter install/.
if (!r2510_is_installed() && PHP_SAPI !== 'cli') {
    $r2510Script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    if (!str_contains($r2510Script, '/install/')) {
        $r2510Target = (defined('BASE_URL') ? (string) BASE_URL : '') . '/install/';
        header('Location: ' . $r2510Target);
        exit;
    }
}

// v6.4: Security-Header (X-Content-Type-Options, X-Frame-Options,
// Referrer-Policy, Permissions-Policy, CSP-Basis) — siehe
// includes/security.php. Die Datei wird hier geladen, damit die Header
// auf jeder Seite (Frontend + Admin) gesetzt werden.
require_once __DIR__ . '/security.php';
sendSecurityHeaders();

// v6.5: Wartungsmodus (settings: maintenance_mode = 1, maintenance_message).
// Panel-Admins (users-Session) kommen trotzdem rein, alle anderen sehen nur
// wartung.php. Erreichbar bleiben: die Wartungsseite selbst, der Admin-Login
// (admin/login.php, admin/login-2fa.php, admin/logout.php), der Theme-Wechsel
// und der Installer. CLI (php -l, Tests) und nicht installierte Seiten sind
// ausgenommen. Mitglieder-Login ist im Wartungsmodus gesperrt.
if (r2510_is_installed() && PHP_SAPI !== 'cli') {
    $r2510Script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $r2510Base = basename($r2510Script);
    $r2510MaintenanceOk = $r2510Base === 'wartung.php'
            || str_contains($r2510Script, '/admin/login')
        || str_contains($r2510Script, '/admin/logout')
        || str_contains($r2510Script, '/install/');
    if (!$r2510MaintenanceOk && empty($_SESSION['admin_id'])) {
        try {
            if (settingBool('maintenance_mode', false)) {
                header('Location: ' . (defined('BASE_URL') ? (string) BASE_URL : '') . '/wartung.php');
                exit;
            }
        } catch (Throwable $ex) {
            // Wartungsprüfung darf die Seite nie brechen (z. B. DB noch alt).
        }
    }
}
