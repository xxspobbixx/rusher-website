<?php
// Installer (v6) — WordPress-artiger Einrichtungs-Assistent in 5 Schritten.
// Läuft bewusst OHNE includes/config.php: Die Seite ist noch nicht
// installiert, und die normale config.php würde hierher weiterleiten.
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

$base = install_base_url();
$step = (int) ($_GET['step'] ?? 1);
if ($step < 1 || $step > 5) {
    $step = 1;
}
$done = isset($_GET['done']) && $_GET['done'] === '1';
$errors = [];
$notice = '';

function install_step_url(int $step): string
{
    return 'index.php?step=' . $step;
}

// ---------------------------------------------------------------------
// Bereits installiert? Dann ist hier Schluss (Sperre).
// v6.1: Abgebrochene Installation (config.php geschrieben, aber keine
// Sperrdatei) bekommt einen Reparatur-Modus: Mit ?repair=1 darf der
// Assistent ab Schritt 3 neu laufen (DB- und Admin-Daten werden erneut
// abgefragt, Tabellen werden per CREATE TABLE IF NOT EXISTS erneut
// angelegt) statt nur "Bereits installiert" zu zeigen.
// ---------------------------------------------------------------------
$repair = isset($_GET['repair']) && $_GET['repair'] === '1';
if ($repair) {
    $_SESSION['install_repair'] = true;
}
$repair = $repair || !empty($_SESSION['install_repair']);
$installState = install_state();
// v6.5-Fix: Der Reparatur-Modus (?repair=1) galt bisher nur für
// abgebrochene Installationen (config geschrieben, keine Sperrdatei) —
// bei einer installierten Seite (Sperrdatei vorhanden) zeigte der
// Installer nur „Bereits installiert", obwohl README und Hinweis den
// Update-Pfad über ?repair=1 beschreiben. Mit ?repair=1 darf der
// Assistent jetzt auch auf einer installierten Seite ab Schritt 3 neu
// laufen (DB- und Admin-Daten werden erneut abgefragt, Tabellen per
// CREATE TABLE IF NOT EXISTS erneut angelegt, vorhandene Daten bleiben).
// Ohne ?repair=1 bleibt die Sperre wie bisher bestehen.
if ($installState === 'installed' && !$done && !$repair) {
    $step = 0;
}
if ($repair && $installState === 'installed' && !isset($_GET['step'])) {
    $step = 3; // Update/Reparatur startet direkt bei der Datenbank.
}
if ($installState === 'aborted' && !$done && !$repair) {
    $step = -1; // Reparatur-Karte anzeigen
}
if ($done && empty($_SESSION['install_done'])) {
    // Fertig-Seite ohne Installationsdaten (z. B. Session abgelaufen):
    // nicht wieder den Assistenten zeigen, sondern die Sperre.
    $step = 0;
}

// ---------------------------------------------------------------------
// POST-Verarbeitung je Schritt
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step !== 0) {
    install_csrf_check();
    $postedStep = (int) ($_POST['step'] ?? 1);

    if ($postedStep === 2) {
        // Schritt 2 -> 3 (System-Check bestanden?)
        $checks = install_checks();
        if (!install_checks_mandatory_ok($checks)) {
            $errors[] = 'Einige Pflicht-Prüfungen sind fehlgeschlagen. Bitte beheben und erneut prüfen.';
            $step = 2;
        } else {
            header('Location: ' . install_step_url(3));
            exit;
        }
    }

    if ($postedStep === 3) {
        // Schritt 3: Datenbank-Zugangsdaten prüfen + speichern
        $db = [
            'host' => trim((string) ($_POST['db_host'] ?? '')),
            'name' => trim((string) ($_POST['db_name'] ?? '')),
            'user' => trim((string) ($_POST['db_user'] ?? '')),
            'pass' => (string) ($_POST['db_pass'] ?? ''),
            'prefix' => trim((string) ($_POST['db_prefix'] ?? '')),
        ];
        if ($db['host'] === '' || $db['name'] === '' || $db['user'] === '') {
            $errors[] = 'Bitte Host, Datenbankname und Benutzername ausfüllen.';
        }
        if (preg_match('/^[A-Za-z0-9_]+$/', $db['name']) !== 1) {
            $errors[] = 'Der Datenbankname darf nur Buchstaben, Zahlen und Unterstriche enthalten.';
        }
        if (!install_valid_prefix($db['prefix'])) {
            $errors[] = 'Der Tabellen-Präfix darf nur Buchstaben, Zahlen und Unterstriche enthalten (z. B. r2510_).';
        }
        if ($errors === []) {
            // v6.2: Rechte-Test schon hier — nicht erst in Schritt 5.
            // Wenn die DB existiert und der Benutzer darin keine
            // Tabellen anlegen darf, geht es hier nicht weiter.
            $access = install_test_db_access($db['host'], $db['user'], $db['pass'], $db['name']);
            if (!$access['connect']) {
                $errors[] = $access['error'];
            } elseif ($access['rights'] === 'denied') {
                $errors[] = $access['error'];
            }
        }
        if ($errors === []) {
            $_SESSION['install']['db'] = $db;
            header('Location: ' . install_step_url(4));
            exit;
        }
        $_SESSION['install']['db'] = $db; // Eingaben bei Fehlern nicht verlieren
        $step = 3;
    }

    if ($postedStep === 4) {
        // Schritt 4: Seiten-Infos + Admin
        $siteTitle = trim((string) ($_POST['site_title'] ?? ''));
        $siteDesc = trim((string) ($_POST['site_description'] ?? ''));
        $adminUser = trim((string) ($_POST['admin_user'] ?? ''));
        $adminEmail = trim((string) ($_POST['admin_email'] ?? ''));
        $adminPass = (string) ($_POST['admin_pass'] ?? '');
        $adminPass2 = (string) ($_POST['admin_pass2'] ?? '');
        $demo = isset($_POST['demo_content']);
        if ($siteTitle === '') {
            $errors[] = 'Bitte einen Seitentitel angeben.';
        }
        if (mb_strlen($siteDesc) > 500) {
            $errors[] = 'Die Seiten-Beschreibung ist zu lang (max. 500 Zeichen).';
        }
        if (preg_match('/^[A-Za-z0-9_-]{3,20}$/', $adminUser) !== 1) {
            $errors[] = 'Der Admin-Benutzername muss 3–20 Zeichen lang sein (Buchstaben, Zahlen, _ und -).';
        }
        if (filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Bitte eine gültige Admin-E-Mail-Adresse angeben.';
        }
        if (mb_strlen($adminPass) < 8) {
            $errors[] = 'Das Admin-Passwort muss mindestens 8 Zeichen lang sein.';
        } elseif (preg_match('/[A-Za-z]/', $adminPass) !== 1 || preg_match('/[0-9]/', $adminPass) !== 1) {
            // v6.5: gleiche Passwort-Regel wie bei der Registrierung
            // (mind. 1 Buchstabe + 1 Zahl) — die Demo-Passwörter aus der
            // README (Buchstaben + Zahlen, 9 Zeichen) erfüllen sie weiterhin.
            $errors[] = 'Das Admin-Passwort muss mindestens 1 Buchstaben und 1 Zahl enthalten.';
        }
        if ($adminPass !== $adminPass2) {
            $errors[] = 'Die beiden Passwörter stimmen nicht überein.';
        }
        if ($errors === []) {
            $_SESSION['install']['site'] = ['title' => $siteTitle, 'description' => $siteDesc, 'demo' => $demo];
            $_SESSION['install']['admin'] = ['user' => $adminUser, 'email' => $adminEmail, 'pass' => $adminPass];
            header('Location: ' . install_step_url(5));
            exit;
        }
        $_SESSION['install']['site'] = ['title' => $siteTitle, 'description' => $siteDesc, 'demo' => $demo];
        $_SESSION['install']['admin'] = ['user' => $adminUser, 'email' => $adminEmail, 'pass' => ''];
        $step = 4;
    }

    if ($postedStep === 5) {
        // Schritt 5: Installation ausführen (v6.2 — robust für Shared-Hosting)
        $db = $_SESSION['install']['db'] ?? null;
        $site = $_SESSION['install']['site'] ?? null;
        $admin = $_SESSION['install']['admin'] ?? null;
        if (!is_array($db) || !is_array($site) || !is_array($admin)) {
            $errors[] = 'Installationsdaten fehlen — bitte ab Schritt 3 neu starten.';
            $step = 3;
        } else {
            $log = [];
            try {
                $dbLabel = 'Datenbank "' . $db['name'] . '" auf ' . $db['host'] . ($db['prefix'] !== '' ? ' (Präfix: ' . $db['prefix'] . ')' : ' (kein Tabellen-Präfix)');
                $pdo0 = new PDO(
                    'mysql:host=' . $db['host'] . ';charset=utf8mb4',
                    $db['user'],
                    $db['pass'],
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
                // v6.1: CREATE DATABASE nur versuchen — auf Shared-Hosting
                // existiert die DB meist schon (z. B. "muse", vom Hoster
                // angelegt) und der DB-User hat kein CREATE DATABASE-Recht.
                // Ein Fehler hier bricht NICHT ab; entscheidend ist, ob
                // die Verbindung zur gewählten DB danach klappt.
                $created = install_try_create_database($pdo0, (string) $db['name']);
                if ($created['created']) {
                    $log[] = 'Datenbank "' . $db['name'] . '" angelegt (oder war schon da).';
                } else {
                    $log[] = 'Datenbank "' . $db['name'] . '" wurde nicht neu angelegt (existiert schon oder kein CREATE DATABASE-Recht) — sie wird wie eingetragen benutzt.';
                }

                // Verbindung zur GEWÄHLTEN DB — schlägt sie fehl, ist die
                // DB falsch geschrieben oder der User hat kein Recht darauf.
                try {
                    $pdo = new PDO(
                        'mysql:host=' . $db['host'] . ';dbname=' . $db['name'] . ';charset=utf8mb4',
                        $db['user'],
                        $db['pass'],
                        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
                    );
                } catch (Throwable $ex) {
                    throw new RuntimeException('Verbindung zur Datenbank "' . $db['name'] . '" fehlgeschlagen (' . $ex->getMessage() . '). Bitte prüfen: Existiert die Datenbank (im Hoster-Panel anlegen, falls nötig) und hat der eingetragene DB-Benutzer Zugriff genau auf diese Datenbank?');
                }
                $sqlFile = install_read_sql_file();
                if (!$sqlFile['ok']) {
                    throw new RuntimeException($sqlFile['error']);
                }
                $sql = $sqlFile['sql'];
                $log[] = 'database.sql gelesen: ' . $sqlFile['bytes'] . ' Bytes, ' . $sqlFile['statements'] . ' Anweisungen, ' . $sqlFile['creates'] . ' CREATE TABLE.';
                // v6.2: Import mit Fehlerprotokoll je Statement. CREATE
                // DATABASE / USE aus database.sql werden nie ausgeführt.
                $import = install_import_sql($pdo, (string) $db['name'], $sql, (string) $db['prefix'], !empty($site['demo']));
                $counts = $import['counts'];
                if ($import['failed'] !== []) {
                    $first = $import['failed'][0];
                    throw new RuntimeException('Der Tabellen-Import ist bei ' . count($import['failed']) . ' von ' . ($counts['schema'] + $counts['core'] + $counts['demo'] + count($import['failed'])) . ' Anweisungen fehlgeschlagen. Erstes fehlerhaftes Statement: "' . $first['statement'] . '" — MySQL-Fehler: ' . $first['error'] . ' (' . $dbLabel . ', ' . $counts['schema'] . ' Struktur-, ' . $counts['core'] . ' Kern- und ' . $counts['demo'] . ' Demo-Anweisungen ausgeführt).');
                }
                if ($counts['schema'] === 0) {
                    // v6.2: 0 ausgeführte Struktur-Anweisungen OHNE
                    // Fehler ist ein Import-Fehler, kein Rechte-Problem —
                    // das darf nicht stillschweigend in die
                    // Tabellen-Prüfung laufen (das war die 0/32-Meldung).
                    throw new RuntimeException('Der Import hat keine einzige Tabellen-Anweisung ausgeführt (database.sql gelesen: ' . $sqlFile['bytes'] . ' Bytes, ' . $import['statements'] . ' Anweisungen, ' . $counts['skipped'] . ' übersprungen, 0 fehlgeschlagen). Bitte das v6.2-Paket erneut VOLLSTÄNDIG hochladen, inkl. der intakten database.sql im Hauptordner — der Installer importiert sie dann selbst, ein manueller Import ist nicht nötig.');
                }
                $log[] = $counts['schema'] . ' Tabellen-/Struktur-Anweisungen ausgeführt.';
                $log[] = $counts['core'] . ' Grundeinstellungen angelegt.';
                $log[] = !empty($site['demo'])
                    ? $counts['demo'] . ' Demo-Inhalte angelegt (Projekte, Artikel, Mitglieder …).'
                    : 'Demo-Inhalte übersprungen — nur leere Tabellen + Admin.';

                // v6.2: Sicherheitsnetz — alle Struktur-Anweisungen aus
                // database.sql noch einmal ausführen (CREATE TABLE IF
                // NOT EXISTS = idempotent). Falls der Import eine
                // Tabelle übersprungen hat, wird sie hier angelegt.
                $ensure = install_ensure_all_tables($pdo, $sql, (string) $db['prefix']);
                if ($ensure['failed'] !== []) {
                    $first = $ensure['failed'][0];
                    throw new RuntimeException('Beim Sicherstellen der Tabellen ist ein Fehler aufgetreten. Erstes fehlerhaftes Statement: "' . $first['statement'] . '" — MySQL-Fehler: ' . $first['error'] . ' (' . $dbLabel . ').');
                }
                $log[] = 'Tabellen-Sicherheitsnetz: ' . $ensure['created'] . ' Struktur-Anweisungen geprüft/angelegt.';

                // v6.2: VERIFIZIEREN, bevor der Admin angelegt wird —
                // alle Tabellen müssen in der GEWÄHLTEN DB existieren
                // (Prüfung über INFORMATION_SCHEMA mit DB-Namen).
                $missing = install_verify_tables($pdo, (string) $db['name'], (string) $db['prefix']);
                $totalTables = count($GLOBALS['INSTALL_TABLES']);
                $madeTables = $totalTables - count($missing);
                $log[] = 'Tabellen-Prüfung: ' . $madeTables . '/' . $totalTables . ' Tabellen in "' . $db['name'] . '" vorhanden.';
                if ($missing !== []) {
                    throw new RuntimeException('Nach dem Import fehlen in der Datenbank "' . $db['name'] . '" noch diese Tabellen: ' . implode(', ', $missing) . ' (' . $madeTables . '/' . $totalTables . ' angelegt, Import: ' . $counts['schema'] . ' Struktur-Anweisungen, 0 fehlgeschlagen). Das passiert nur, wenn der DB-Benutzer in dieser Datenbank keine Tabellen anlegen darf — bitte im Hoster-Panel dem Benutzer das CREATE TABLE-Recht auf "' . $db['name'] . '" geben und die Installation erneut starten. Es muss nichts von Hand importiert werden.');
                }

                // Sicherheitsnetz: users-Tabelle anlegen, falls der Import
                // sie aus irgendeinem Grund übersprungen hat.
                install_ensure_users_table($pdo, (string) $db['prefix']);

                // Admin anlegen (Passwort nur als Hash in der DB).
                $pfx = (string) $db['prefix'];
                $stmt = $pdo->prepare('INSERT INTO `' . $pfx . 'users` (username, password_hash) VALUES (:u, :h) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)');
                $stmt->execute([':u' => $admin['user'], ':h' => password_hash($admin['pass'], PASSWORD_DEFAULT)]);
                $log[] = 'Admin-Benutzer "' . $admin['user'] . '" angelegt.';

                // Seiten-Infos aus Schritt 4 in die Einstellungen schreiben.
                $stmt = $pdo->prepare('INSERT INTO `' . $pfx . 'settings` (`key`, `value`) VALUES (:k, :v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
                foreach (['site_title' => $site['title'], 'site_description' => $site['description'], 'site_version' => '7.4.2'] as $k => $v) {
                    $stmt->execute([':k' => $k, ':v' => $v]);
                }
                // v7.2: Standard-Theme ist jetzt Primetime (hell). Beim Update
                // wird ein noch auf dem alten Standard 'discord-night'
                // stehendes Theme auf 'primetime' umgestellt — ein bewusst
                // gewähltes anderes Theme bleibt, wie es ist.
                $themeStmt = $pdo->prepare("SELECT `value` FROM `" . $pfx . "settings` WHERE `key` = 'active_theme' LIMIT 1");
                $themeStmt->execute();
                if ((string) ($themeStmt->fetchColumn() ?: '') === 'discord-night') {
                    $stmt->execute([':k' => 'active_theme', ':v' => 'primetime']);
                    $log[] = 'Standard-Theme auf „Primetime“ (hell) umgestellt — im Admin-Panel unter System → Themes jederzeit änderbar.';
                }
                $log[] = 'Einstellungen gespeichert (Seitentitel, Beschreibung, Version 7.3).';

                // Erst jetzt config.php schreiben + Sperre anlegen.
                if (!install_write_config($db)) {
                    throw new RuntimeException('includes/config.php konnte nicht geschrieben werden (Schreibrechte prüfen).');
                }
                $log[] = 'includes/config.php geschrieben.';
                if (!is_dir(INSTALL_ROOT . '/storage')) {
                    mkdir(INSTALL_ROOT . '/storage', 0775, true);
                }
                file_put_contents(INSTALL_LOCK, 'Installiert am ' . date('Y-m-d H:i:s') . " — zum Neuinstallieren diese Datei und includes/config.php löschen.\n");
                $log[] = 'Sperrdatei storage/installed.lock angelegt — der Installer ist jetzt gesperrt.';
                // v7.4.1: Statische Sitemap neu erzeugen (nginx — .htaccess
                // greift dort nicht; /sitemap.xml muss als echte Datei
                // existieren). Fehler hier dürfen die Installation nicht
                // abbrechen — die Datei kann auch über System → SEO
                // erzeugt werden.
                try {
                    require_once INSTALL_ROOT . '/includes/functions.php';
                    require_once INSTALL_ROOT . '/includes/seo.php';
                    if (function_exists('seoWriteStaticSitemap') && seoWriteStaticSitemap()) {
                        $log[] = 'Statische Sitemap (sitemap.xml) erzeugt.';
                    } else {
                        $log[] = 'Hinweis: Statische Sitemap konnte nicht geschrieben werden — bitte nach der Installation unter System → SEO einmal „Sitemap neu erzeugen".';
                    }
                } catch (Throwable $ex) {
                    $log[] = 'Hinweis: Statische Sitemap konnte nicht geschrieben werden — bitte nach der Installation unter System → SEO einmal „Sitemap neu erzeugen".';
                }

                $_SESSION['install_done'] = [
                    'log' => $log,
                    'admin_user' => $admin['user'],
                    'demo' => !empty($site['demo']),
                    'db_name' => $db['name'],
                ];
                unset($_SESSION['install']);
                unset($_SESSION['install_repair']);
                header('Location: index.php?done=1');
                exit;
            } catch (Throwable $ex) {
                $errors[] = 'Installation fehlgeschlagen: ' . $ex->getMessage() . ' Es wurde keine Sperrdatei angelegt — bitte prüfen und erneut versuchen.';
                $step = 5;
            }
        }
    }
}

// ---------------------------------------------------------------------
// Anzeige-Daten je Schritt
// ---------------------------------------------------------------------
$cfg = install_config_values();
$dbForm = $_SESSION['install']['db'] ?? ['host' => $cfg['host'], 'name' => $cfg['name'], 'user' => $cfg['user'], 'pass' => $cfg['pass'], 'prefix' => $cfg['prefix']];
$siteForm = $_SESSION['install']['site'] ?? ['title' => 'rusher2510', 'description' => 'Gaming · Coding · Streaming — Persönliche Seite von rusher2510.', 'demo' => true];
$adminForm = $_SESSION['install']['admin'] ?? ['user' => 'admin', 'email' => '', 'pass' => ''];
$checks = $step === 2 ? install_checks() : [];
$checksOk = $step === 2 ? install_checks_mandatory_ok($checks) : true;
$doneData = $done ? ($_SESSION['install_done'] ?? null) : null;

$steps = [1 => 'Willkommen', 2 => 'System-Check', 3 => 'Datenbank', 4 => 'Seite & Admin', 5 => 'Installieren'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Installation · rusher2510</title>
<link rel="stylesheet" href="<?php echo install_e($base); ?>/assets/css/style.css?v=7.4.2">
<link rel="stylesheet" href="<?php echo install_e($base); ?>/install/install.css">
</head>
<body>
<main class="install-wrap">
  <div class="container narrow">
    <p class="eyebrow">rusher2510 · Installation</p>
    <h1>Seite einrichten</h1>

    <?php if ($done && $doneData !== null): ?>
      <div class="install-steps">
        <?php foreach ($steps as $n => $label): ?>
          <span class="install-step done">✓ <?php echo install_e($label); ?></span>
        <?php endforeach; ?>
      </div>
      <div class="card">
        <h2>Fertig! 🎉</h2>
        <p>Die Seite ist installiert. Was gemacht wurde:</p>
        <ul>
          <?php foreach ($doneData['log'] as $line): ?>
            <li><?php echo install_e($line); ?></li>
          <?php endforeach; ?>
        </ul>
        <p>Admin-Benutzer: <strong><?php echo install_e($doneData['admin_user']); ?></strong> (Datenbank: <?php echo install_e($doneData['db_name']); ?>).</p>
        <p class="alert"><strong>Wichtig:</strong> Bitte den Ordner <code>install/</code> jetzt löschen (oder zumindest umbenennen). Er ist zwar durch die Sperrdatei gesperrt, gehört aber nicht auf eine produktive Seite.</p>
        <p>
          <a class="btn" href="<?php echo install_e($base); ?>/index.php">Zur Startseite ↗</a>
          <a class="btn btn-ghost" href="<?php echo install_e($base); ?>/admin/">Zum Admin-Panel ↗</a>
        </p>
      </div>
    <?php elseif ($step === -1): ?>
      <div class="card">
        <h2>Installation abgebrochen — Reparatur möglich</h2>
        <p>Die Datei <code>includes/config.php</code> wurde schon geschrieben, aber es gibt keine Sperrdatei <code>storage/installed.lock</code>: Eine frühere Installation ist mitten in Schritt 5 abgebrochen (z. B. weil die Tabellen in der falschen Datenbank gelandet sind). Die Seite ist also <strong>nicht</strong> fertig installiert.</p>
        <p>Du kannst die Installation jetzt fortsetzen: Der Assistent fragt Datenbank- und Admin-Daten erneut ab und legt alle Tabellen (erneut) an — vorhandene Tabellen bleiben dabei erhalten, nichts wird gelöscht.</p>
        <p><a class="btn" href="index.php?step=3&amp;repair=1">Installation fortsetzen / Tabellen erneut anlegen →</a></p>
        <p class="muted small">Oder ganz von vorn: <code>storage/installed.lock</code> (falls vorhanden) und <code>includes/config.php</code> löschen — dann startet der Installer wieder bei Schritt 1.</p>
      </div>
    <?php elseif ($step === 0): ?>
      <div class="card">
        <h2>Bereits installiert</h2>
        <p>Diese Seite ist bereits eingerichtet. Der Installer ist gesperrt, damit niemand die Installation überschreiben kann.</p>
        <p>Für eine Neuinstallation: <code>storage/installed.lock</code> und <code>includes/config.php</code> auf dem Server löschen (oder <code>config.example.php</code> als neue <code>config.php</code> ablegen) — dann startet der Installer wieder.</p>
      <p>Für ein <strong>Update</strong> auf eine neue Version (z. B. v7.4 → v7.4.2): neue Dateien drüberkopieren (<code>includes/config.php</code> <strong>nicht</strong> überschreiben) und dann <code>install/?repair=1</code> aufrufen — der Installer legt fehlende Tabellen an und aktualisiert die Version. Im Schritt „Seite &amp; Admin" das bisherige Admin-Passwort erneut eingeben und <strong>„Demo-Inhalte" NICHT anhaken</strong> (sonst werden Demo-Inhalte zurückgesetzt).</p>
        <p><a class="btn" href="<?php echo install_e($base); ?>/index.php">Zur Startseite ↗</a></p>
      </div>
    <?php else: ?>
      <?php if ($step >= 1): ?>
      <div class="install-steps">
        <?php foreach ($steps as $n => $label): ?>
          <span class="install-step<?php echo $n === $step ? ' active' : ($n < $step ? ' done' : ''); ?>"><?php echo $n; ?>. <?php echo install_e($label); ?></span>
        <?php endforeach; ?>
      </div>
      <p class="muted">Schritt <?php echo $step; ?> von 5</p>
      <?php endif; ?>

      <?php foreach ($errors as $err): ?>
        <p class="alert"><?php echo install_e($err); ?></p>
      <?php endforeach; ?>

      <?php if ($step === 1): ?>
        <div class="card">
          <h2>Willkommen bei der Einrichtung</h2>
          <p>Dieser Assistent richtet die Seite in 5 Schritten ein — wie bei WordPress, nur für dieses Projekt:</p>
          <ol>
            <li><strong>System-Check</strong> — PHP-Version, Erweiterungen, Schreibrechte.</li>
            <li><strong>Datenbank</strong> — Zugangsdaten, Verbindungstest, Tabellen anlegen.</li>
            <li><strong>Seite &amp; Admin</strong> — Titel, Beschreibung, Admin-Zugang, Demo-Inhalte.</li>
            <li><strong>Installieren</strong> — Tabellen, Einstellungen und Admin werden angelegt.</li>
          </ol>
          <p class="muted">Du brauchst nur: einen Webspace mit PHP 8 und MySQL/MariaDB sowie die Zugangsdaten zur Datenbank (bei XAMPP meist Benutzer <code>root</code> ohne Passwort). Die Zugangsdaten werden nur in <code>includes/config.php</code> auf deinem Server gespeichert, nicht im ZIP.</p>
          <p><a class="btn" href="<?php echo install_e(install_step_url(2)); ?>">Installation starten →</a></p>
          <details class="install-update-hint">
            <summary>Update statt Neuinstallation?</summary>
            <p>Wenn die Seite schon läuft (z. B. v7.2) und du nur auf v7.4.2 aktualisieren willst: <strong>Nicht</strong> neu installieren, sondern die v7.4.2-Dateien über die alten kopieren (die bestehende <code>includes/config.php</code> <strong>nicht</strong> überschreiben) und dann <code>install/?repair=1</code> aufrufen — der Installer legt fehlende Tabellen selbst an und aktualisiert die Version. Es muss nichts von Hand importiert werden. Siehe README, Abschnitt „Update“.</p>
          </details>
        </div>
      <?php elseif ($step === 2): ?>
        <div class="card">
          <h2>System-Check</h2>
          <table class="install-table">
            <thead><tr><th>Prüfung</th><th>Status</th><th>Hinweis</th></tr></thead>
            <tbody>
              <?php foreach ($checks as $c): ?>
                <tr>
                  <td><?php echo install_e($c['label']); ?></td>
                  <td><?php echo $c['ok'] ? '<span class="badge-ok">✓ OK</span>' : ($c['mandatory'] ? '<span class="badge-fail">✗ Fehlt</span>' : '<span class="badge-warn">⚠ Warnung</span>'); ?></td>
                  <td class="muted small"><?php echo install_e($c['detail']); ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php if (!$checksOk): ?>
            <p class="alert">Pflicht-Prüfungen sind fehlgeschlagen. Bitte beheben und die Seite neu laden.</p>
          <?php endif; ?>
          <form method="post" action="<?php echo install_e(install_step_url(3)); ?>">
            <input type="hidden" name="csrf_token" value="<?php echo install_e(install_csrf_token()); ?>">
            <input type="hidden" name="step" value="2">
            <button class="btn" type="submit" <?php echo $checksOk ? '' : 'disabled'; ?>>Weiter zur Datenbank →</button>
            <a class="btn btn-ghost" href="<?php echo install_e(install_step_url(1)); ?>">← Zurück</a>
          </form>
        </div>
      <?php elseif ($step === 3): ?>
        <div class="card">
          <h2>Datenbank</h2>
          <p class="muted">Die Datenbank wird benutzt, wie sie hier eingetragen ist. <strong>Wenn dein Hoster die Datenbank schon angelegt hat (z. B. „muse"), trage genau diesen Namen ein</strong> — der Installer legt dann keine andere Datenbank an und braucht auch kein CREATE DATABASE-Recht. Existiert sie noch nicht, versucht der Installer sie anzulegen. Der Button „Verbindung testen" prüft zusätzlich, ob der Benutzer in dieser Datenbank Tabellen anlegen darf.</p>
          <form method="post" action="<?php echo install_e(install_step_url(3)); ?>" id="dbForm">
            <input type="hidden" name="csrf_token" value="<?php echo install_e(install_csrf_token()); ?>">
            <input type="hidden" name="step" value="3">
            <label>Host
              <input name="db_host" value="<?php echo install_e((string) ($dbForm['host'] ?? 'localhost')); ?>" required>
            </label>
            <label>Datenbankname
              <input name="db_name" value="<?php echo install_e((string) ($dbForm['name'] ?? 'rusher_website')); ?>" required>
            </label>
            <label>Benutzername
              <input name="db_user" value="<?php echo install_e((string) ($dbForm['user'] ?? 'root')); ?>" required>
            </label>
            <label>Passwort
              <input type="password" name="db_pass" value="<?php echo install_e((string) ($dbForm['pass'] ?? '')); ?>" autocomplete="off">
            </label>
            <label>Tabellen-Präfix (optional)
              <input name="db_prefix" value="<?php echo install_e((string) ($dbForm['prefix'] ?? '')); ?>" placeholder="z. B. r2510_ — leer lassen für keinen Präfix">
            </label>
            <p id="dbTestResult" class="muted small"></p>
            <button class="btn" type="submit">Weiter zu Seite &amp; Admin →</button>
            <button class="btn btn-ghost" type="button" id="dbTestBtn">Verbindung testen</button>
            <a class="btn btn-ghost" href="<?php echo install_e(install_step_url(2)); ?>">← Zurück</a>
          </form>
        </div>
      <?php elseif ($step === 4): ?>
        <div class="card">
          <h2>Seite &amp; Admin</h2>
          <form method="post" action="<?php echo install_e(install_step_url(4)); ?>">
            <input type="hidden" name="csrf_token" value="<?php echo install_e(install_csrf_token()); ?>">
            <input type="hidden" name="step" value="4">
            <label>Seitentitel
              <input name="site_title" value="<?php echo install_e((string) ($siteForm['title'] ?? 'rusher2510')); ?>" required maxlength="100">
            </label>
            <label>Seiten-Beschreibung
              <input name="site_description" value="<?php echo install_e((string) ($siteForm['description'] ?? '')); ?>" maxlength="500">
            </label>
            <label>Admin-Benutzername
              <input name="admin_user" value="<?php echo install_e((string) ($adminForm['user'] ?? 'admin')); ?>" required maxlength="20">
            </label>
            <label>Admin-E-Mail
              <input type="email" name="admin_email" value="<?php echo install_e((string) ($adminForm['email'] ?? '')); ?>" required>
            </label>
            <label>Admin-Passwort (mind. 8 Zeichen, mind. 1 Buchstabe + 1 Zahl)
              <input type="password" name="admin_pass" required autocomplete="new-password">
            </label>
            <label>Admin-Passwort wiederholen
              <input type="password" name="admin_pass2" required autocomplete="new-password">
            </label>
            <label class="checkbox-label">
              <input type="checkbox" name="demo_content" <?php echo !empty($siteForm['demo']) ? 'checked' : ''; ?>>
              Demo-Inhalte anlegen (Projekte, Artikel, Quizfragen, Demo-Mitglieder …)
            </label>
            <p class="muted small">Ohne Häkchen: nur leere Tabellen + der Admin-Zugang von oben. Demo-Mitglieder und Beispiel-Inhalte werden dann nicht angelegt.</p>
          <p class="muted small">Hinweis: Alle Tabellen werden in der Datenbank aus Schritt 3 angelegt (<?php echo install_e((string) ($dbForm['name'] ?? '')); ?>) — keine andere Datenbank.</p>
            <button class="btn" type="submit">Weiter zur Installation →</button>
            <a class="btn btn-ghost" href="<?php echo install_e(install_step_url(3)); ?>">← Zurück</a>
          </form>
        </div>
      <?php elseif ($step === 5): ?>
        <div class="card">
          <h2>Installation ausführen</h2>
          <p>Alles bereit:</p>
          <ul>
            <li>Datenbank: <strong><?php echo install_e((string) ($dbForm['name'] ?? '')); ?></strong> auf <?php echo install_e((string) ($dbForm['host'] ?? '')); ?><?php echo !empty($dbForm['prefix']) ? ' (Präfix: ' . install_e((string) $dbForm['prefix']) . ')' : ' (kein Tabellen-Präfix)'; ?></li>
            <li>Seitentitel: <strong><?php echo install_e((string) ($siteForm['title'] ?? '')); ?></strong></li>
            <li>Admin: <strong><?php echo install_e((string) ($adminForm['user'] ?? '')); ?></strong><?php echo !empty($siteForm['demo']) ? ' · mit Demo-Inhalten' : ' · ohne Demo-Inhalte'; ?></li>
          </ul>
          <p class="muted small">Dabei werden die Datenbank (falls nötig) angelegt, alle Tabellen aus <code>database.sql</code> importiert, der Admin angelegt und <code>includes/config.php</code> geschrieben. Danach sperrt sich der Installer selbst.</p>
          <form method="post" action="<?php echo install_e(install_step_url(5)); ?>">
            <input type="hidden" name="csrf_token" value="<?php echo install_e(install_csrf_token()); ?>">
            <input type="hidden" name="step" value="5">
            <button class="btn" type="submit">Jetzt installieren</button>
            <a class="btn btn-ghost" href="<?php echo install_e(install_step_url(4)); ?>">← Zurück</a>
          </form>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</main>
<script src="<?php echo install_e($base); ?>/install/install.js"></script>
</body>
</html>
