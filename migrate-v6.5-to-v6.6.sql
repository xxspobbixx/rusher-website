-- rusher-website v6.6 — Migration von v6.5 auf v6.6
-- Neu: Update-Manager (admin/update.php + includes/update.php).
-- Neue Einstellungen (v6.7-Hinweis: der frühere Token-Seed wurde
-- hier entfernt — das Repo ist öffentlich, ab v6.7 gibt es keine
-- Token-Funktion mehr; ein evtl. vorhandener Token wird beim Update
-- auf v6.7 gelöscht): update_last_check (0 = noch nie geprüft),
-- update_latest_version (leer = noch kein Release bekannt).
-- Keine neuen Tabellen, keine bestehenden Daten werden geändert oder
-- gelöscht. Neue Ordner storage/backups/ und storage/updates/ (mit
-- .htaccess: kein Web-Zugriff) legt der Update-Manager selbst an.
-- Hinweis: Für ein Update ist diese Datei NICHT nötig — v6.6-Dateien über
-- die alten kopieren (eigene includes/config.php NICHT überschreiben) und
-- install/?repair=1 aufrufen; der Installer legt die neuen Einstellungen
-- selbst an und setzt site_version = '6.6'. Alternativ diese Datei importieren.
-- Ab v6.6 geht es danach einfacher: Admin-Panel → System → Update
-- prüft GitHub-Releases und installiert Updates per Button (mit Backup).

INSERT INTO settings (`key`, `value`) VALUES
('update_last_check', '0'),
('update_latest_version', '')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '6.6')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
