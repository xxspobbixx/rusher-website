-- rusher-website v8.1.3 (Direkt-Update von v8.1.1) — Direkte Sprachnachrichten + GIFs.
-- Datei-Anhang-Spalten + Changelog + Version, idempotent.
-- Eigene includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.3 — Direkte Sprachnachrichten + GIFs', 'Ein Mikrofon-Knopf in Chat-Leiste und Chat-Seite: Tippen fragt direkt den Browser um Mikrofon-Zugriff und nimmt in der Seite auf — keine App-Auswahl mehr. Ursache war die Permissions-Policy microphone=(), die jede Aufnahme blockierte; jetzt microphone=(self). Die Audiodatei-Auswahl gibt es nur noch als kleinen Ersatz-Link, wenn das Mikrofon abgelehnt wird. Neu: GIF-Knopf mit Giphy-Suche und Trending (API-Key im Admin-Panel unter Einstellungen, Key bleibt serverseitig, Rating PG), GIF-Upload über Bild-Anhang bleibt möglich.', '8.1.3', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.3');

-- Datei-Anhänge über die Klammer im Chat.
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS file_path VARCHAR(500) NOT NULL DEFAULT '' AFTER voice_path;
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS file_name VARCHAR(190) NOT NULL DEFAULT '' AFTER file_path;
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS file_size INT UNSIGNED NOT NULL DEFAULT 0 AFTER file_name;

-- Giphy-Key-Einstellung anlegen (leer = GIF-Suche aus, Admin trägt Key ein).
INSERT IGNORE INTO settings (`key`, `value`) VALUES ('giphy_api_key', '');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.1.3')
  ON DUPLICATE KEY UPDATE `value` = '8.1.3';
