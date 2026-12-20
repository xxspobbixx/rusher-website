-- rusher-website v8.1.4 — Hotfix: Chat-Mobil-Layout.
-- Nur Changelog + Version, idempotent. Kein Schema-Wechsel.
-- Eigene includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.4 — Hotfix: Chat-Mobil-Layout', 'Auf dem Handy war die Chat-Eingabezeile zusammengequetscht (vier Knöpfe, Textfeld und Senden in einer Reihe, Platzhalter abgeschnitten) und die Sprachnachricht nur eine schmale senkrechte Pille. Jetzt: Composer zweizeilig (oben Textfeld + Senden, darunter 📎 🎤 GIF 😊 als 44px-Knöpfe), Sprachnachricht als breite horizontale Blase mit Player in voller Breite (mind. 240px) in Chat-Leiste und Chat-Seite, Bild-/GIF-Nachrichten begrenzt statt riesig, und in der Kopfzeile steht wieder der echte Raumname statt nur „Raum“. Kein Schema-Wechsel.', '8.1.4', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.4');


-- Direkt-Update von v8.1.2: v8.1.3-Anteile nachholen (idempotent).
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS file_path VARCHAR(500) NOT NULL DEFAULT '' AFTER voice_path;
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS file_name VARCHAR(190) NOT NULL DEFAULT '' AFTER file_path;
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS file_size INT UNSIGNED NOT NULL DEFAULT 0 AFTER file_name;
INSERT IGNORE INTO settings (`key`, `value`) VALUES ('giphy_api_key', '');
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.3 — Direkte Sprachnachrichten + GIFs', 'Ein Mikrofon-Knopf in Chat-Leiste und Chat-Seite: Tippen fragt direkt den Browser um Mikrofon-Zugriff und nimmt in der Seite auf — keine App-Auswahl mehr. Neu: GIF-Knopf mit Giphy-Suche und Trending (API-Key im Admin-Panel unter Einstellungen).', '8.1.3', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.3');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.1.4')
  ON DUPLICATE KEY UPDATE `value` = '8.1.4';
