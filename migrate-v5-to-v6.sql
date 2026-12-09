-- rusher-website v6 — Migration von v5 auf v6
-- Nur für bestehende v5-Datenbanken. v6 legt KEINE neuen Tabellen an:
-- neu ist nur der Installer (install/), der Tabellen-Präfix-Support
-- ({tabelle} -> Präfix + Tabelle, Standard: kein Präfix) und die
-- Cache-Busting-Version ?v=6. Vorhandene Daten bleiben erhalten.
-- Import: mysql -u root -p rusher_website < migrate-v5-to-v6.sql
-- Danach: die v6-Dateien über die v5-Dateien kopieren. WICHTIG: die
-- bestehende includes/config.php NICHT überschreiben (sie enthält die
-- Zugangsdaten) — die v6-config.php ist nur ein Platzhalter für
-- Neuinstallationen. Eine bereits installierte Seite ist fertig, der
-- Installer ist durch storage/installed.lock gesperrt.
-- Hinweis: Wer einen Tabellen-Präfix nutzen will, muss die Tabellen
-- umbenennen (z. B. RENAME TABLE members TO r2510_members) und
-- DB_PREFIX in includes/config.php setzen.

USE rusher_website;

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '6')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
