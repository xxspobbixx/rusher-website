-- rusher-website v8.0.2 — Update von v8.0.1.
-- Eigene includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.

-- v8.0.2: Chat-Räume nur über das Admin-Panel. Neue Spalten an
-- chat_groups: Beschreibung/Thema, Emoji-Symbol, öffentlich
-- (beitretbar) vs. privat (nur Einladung), vom Admin angelegt.
-- Bestehende Räume bleiben unverändert (privat, nicht öffentlich).
-- Mitglieder/Moderatoren können ab jetzt nirgends Räume erstellen
-- (nur Code: chat.php, Chat-Leiste, nachrichten.php, chat-api.php
-- lehnen serverseitig ab; Admin → Community → Chat-Räume legt an).
-- Idempotent, keine neuen Tabellen (120 bleiben), keine ENUM-Änderung.

ALTER TABLE chat_groups ADD COLUMN IF NOT EXISTS description VARCHAR(255) NOT NULL DEFAULT '';
ALTER TABLE chat_groups ADD COLUMN IF NOT EXISTS icon VARCHAR(16) NOT NULL DEFAULT '💬';
ALTER TABLE chat_groups ADD COLUMN IF NOT EXISTS is_public TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE chat_groups ADD COLUMN IF NOT EXISTS created_by_admin TINYINT(1) NOT NULL DEFAULT 0;

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.0.2 — Chat-Räume nur über das Admin-Panel', 'Chat-Räume (Gruppen-Chats) kann ab jetzt nur noch der Admin anlegen, und zwar im Admin-Panel unter Community → Chat-Räume: Name, Beschreibung, Symbol, öffentliche Räume zum Beitreten oder private nur per Einladung, Mitglieder auswählen, bearbeiten und löschen. Der Hilfe-Chatbot wird automatisch Mitglied und moderiert im Raum mit. Mitglieder und Moderatoren können keine Räume mehr erstellen — private 1:1-Chats gehen weiterhin wie gewohnt, bestehende Räume bleiben bestehen.', '8.0.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.0.2');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.0.2')
  ON DUPLICATE KEY UPDATE `value` = '8.0.2';
