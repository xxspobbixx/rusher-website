-- rusher-website v6.1 — Migration von v6 auf v6.1
-- Nur für bestehende v6-Datenbanken. v6.1 legt KEINE neuen Tabellen an:
-- neu ist nur der gefixte Installer (install/): Er führt CREATE DATABASE /
-- USE aus database.sql nicht mehr aus, legt Tabellen immer in der im
-- Installer eingetragenen Datenbank an, funktioniert auch ohne
-- CREATE DATABASE-Recht (z. B. wenn die DB "muse" schon vom Hoster
-- angelegt wurde), prüft nach dem Import alle Tabellen und bietet einen
-- Reparatur-Modus für abgebrochene Installationen. Vorhandene Daten
-- bleiben erhalten.
-- Import: mysql -u <user> -p <datenbankname> < migrate-v6-to-v6.1.sql
-- (z. B. mysql -u root -p muse < migrate-v6-to-v6.1.sql — den Namen
-- der eigenen Datenbank einsetzen, NICHT "rusher_website", wenn die
-- Datenbank anders heißt.)
-- Danach: die v6.1-Dateien über die v6-Dateien kopieren. WICHTIG: die
-- bestehende includes/config.php NICHT überschreiben (sie enthält die
-- Zugangsdaten) — die v6.1-config.php ist nur ein Platzhalter für
-- Neuinstallationen. Eine bereits installierte Seite ist fertig, der
-- Installer ist durch storage/installed.lock gesperrt.

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '6.1')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
