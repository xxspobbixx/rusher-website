-- rusher-website v7.1 — Migration von v7.0 auf v7.1 (REINES DESIGN-UPDATE)
-- Keine Tabellenänderung nötig, außer der Nachbesserung aus dem
-- Live-Befund (Shoutbox-Kanalfilter):
--   * shoutbox.channel fehlte auf Live-DBs, deren v7.0-Migration nie lief
--     (Dateien kopiert, Repair nicht ausgeführt). Der alte Fallback in
--     chatChannelMessages() lieferte dann UNGEFILTERT dieselben
--     Nachrichten in jedem Kanal. Diese Datei legt die Spalte (idempotent)
--     an, damit der Filter wieder greift.
--   * chat_channel_reads (Lese-Zeit je Kanal) wird ebenfalls idempotent
--     angelegt.
--   * Neue Kanäle 'hilfe' + 'suche-spieler' (Live-Seite) brauchen keine
--     DB-Änderung (reine PHP-Liste in chatChannels()).
-- Idempotent (IF NOT EXISTS): Repair-Läufe und mehrfaches Importieren
-- sind ungefährlich. Keine bestehenden Daten werden geändert oder
-- gelöscht. Für ein Update ist diese Datei NICHT nötig — v7.1-Dateien
-- über die alten kopieren (eigene includes/config.php NICHT
-- überschreiben) und install/?repair=1 aufrufen; der Installer legt
-- fehlende Tabellen/Spalten selbst an und setzt site_version = '7.1'.
-- Alternativ diese Datei importieren. Danach im Browser einmal hart
-- neu laden (Strg+F5) — alle CSS/JS-Links tragen jetzt ?v=7.1.

-- v7.1: Shoutbox-Kanal-Spalte (Bugfix Live-Befund: Kanal-Tabs zeigten
-- in jedem Kanal dieselbe Nachricht, weil die Spalte fehlte).
ALTER TABLE shoutbox ADD COLUMN IF NOT EXISTS channel VARCHAR(20) NOT NULL DEFAULT 'allgemein' AFTER message;

-- v7.1: Lese-Zeit je Shoutbox-Kanal (für ungelesene Zähler in der Leiste).
CREATE TABLE IF NOT EXISTS chat_channel_reads (
  member_id INT UNSIGNED NOT NULL,
  channel VARCHAR(20) NOT NULL,
  last_read_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (member_id, channel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v7.1: Version setzen (setzt kein Demo zurück, ändert keine Daten).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.1')
  ON DUPLICATE KEY UPDATE `value` = '7.1';
