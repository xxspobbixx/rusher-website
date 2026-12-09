-- rusher-website v6.2 — Migration von v6.1 auf v6.2
-- Nur für bestehende v6.1-Datenbanken. v6.2 legt KEINE neuen Tabellen an:
-- neu ist nur der gefixte Installer (install/): Er prüft vor dem Import,
-- ob database.sql vollständig vorhanden ist (fehlende/leere Datei war
-- die Ursache für "0/32 Tabellen angelegt" ohne Fehlermeldung), führt
-- Statements ohne Kommentar-Header aus, testet in Schritt 3 die
-- CREATE TABLE-Rechte des DB-Benutzers, legt nach dem Import alle
-- Tabellen noch einmal per CREATE TABLE IF NOT EXISTS an und prüft
-- sie über INFORMATION_SCHEMA. Vorhandene Daten bleiben erhalten.
-- Hinweis: Für ein Update ist diese Datei NICHT nötig — v6.2-Dateien
-- über die alten kopieren (eigene includes/config.php NICHT
-- überschreiben) und install/?repair=1 aufrufen; der Installer
-- aktualisiert die Version selbst.
-- Diese Datei liegt nur bei, falls sie doch gebraucht wird.

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '6.2')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
