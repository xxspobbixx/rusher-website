-- rusher-website v8.0.2 — Update von v7.9.4 (Direkt-Update).
-- Eigene includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.


-- Discord-Profile, Chat-App, Store groß (Bewertungen, Entwickler).
-- Idempotent, keine ENUM-Verkürzungen (notifications.type wird nur
-- erweitert, alle bisherigen Werte bleiben). Eigene
-- includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.
-- Neue Tabellen: member_profile_extras, store_reviews, store_follows,
-- store_downloads_log (115 -> 119 Tabellen).

-- Punkt 2: Dark Mode je Mitglied (auto = Handy-Einstellung).
ALTER TABLE members ADD COLUMN IF NOT EXISTS color_mode ENUM('auto','light','dark') NOT NULL DEFAULT 'auto';

-- Punkt 3: Discord-Profil (Banner, Rahmen, Abzeichen, Spiele, Stream).
CREATE TABLE IF NOT EXISTS member_profile_extras (
  member_id INT UNSIGNED PRIMARY KEY,
  banner_url VARCHAR(500) NOT NULL DEFAULT '',
  banner_preset VARCHAR(30) NOT NULL DEFAULT 'verlauf',
  avatar_frame VARCHAR(30) NOT NULL DEFAULT 'none',
  pinned_badges TEXT NULL,
  favorite_games TEXT NULL,
  stream_status_text VARCHAR(120) NOT NULL DEFAULT '',
  stream_live TINYINT(1) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Punkt 5: Sprachnachrichten im Chat.
ALTER TABLE private_messages ADD COLUMN IF NOT EXISTS voice_path VARCHAR(500) NOT NULL DEFAULT '';
ALTER TABLE chat_group_messages ADD COLUMN IF NOT EXISTS voice_path VARCHAR(500) NOT NULL DEFAULT '';

-- Punkt 13: Store groß.
ALTER TABLE store_items ADD COLUMN IF NOT EXISTS developer_id INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE store_items ADD COLUMN IF NOT EXISTS rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0;
ALTER TABLE store_items ADD COLUMN IF NOT EXISTS rating_count INT UNSIGNED NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS store_reviews (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
  title VARCHAR(120) NOT NULL DEFAULT '',
  body TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_store_review (item_id, member_id),
  INDEX idx_store_review_item (item_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS store_follows (
  item_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (item_id, member_id),
  INDEX idx_store_follow_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS store_downloads_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id INT UNSIGNED NOT NULL,
  file_id INT UNSIGNED NULL DEFAULT NULL,
  member_id INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_store_dl_member (member_id, created_at),
  INDEX idx_store_dl_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Entwickler aus APK-Besitzern übernehmen (nur wo noch leer).
UPDATE store_items i JOIN apks a ON a.id = i.apk_id
SET i.developer_id = a.member_id
WHERE i.developer_id IS NULL AND i.apk_id IS NOT NULL;

-- Benachrichtigungs-Typen erweitern (ALLE bisherigen Werte + 2 neue).
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review') NOT NULL DEFAULT 'wall_like';

-- Chat-App im Menü (Menü-Manager, INSERT IGNORE = eigene Einstellungen bleiben).
INSERT IGNORE INTO menu_items (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom) VALUES
  ('chat', 'Chat', 'chat.php', '💬', 'community', 95, 'members', 1, 0, 0),
  ('meine-downloads', 'Meine Downloads', 'meine-downloads.php', '⬇️', 'mein-bereich', 85, 'members', 1, 0, 0);

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.0 — Großes Update: neues Design, Dark Mode, Discord-Profile, Chat-App, Store groß', 'Die ganze Seite hat ein einheitliches neues Design im Stil von Wall und Store. Neu: Dark Mode (Hell/Dunkel/Automatisch nach Handy-Einstellung) für Mitglieder und Gäste. Profile wie bei Discord mit Banner, Avatar-Rahmen, Abzeichen-Vitrine, Lieblingsspielen und Stream-Status. Neue Chat-App-Seite wie WhatsApp mit privaten und Gruppen-Chats, Bildern und Sprachnachrichten. Der Store kann jetzt Bewertungen und Kommentare, Folgen mit Update-Hinweisen, Entwickler-Seiten und eine eigene Download-Übersicht.', '8.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.0')
  ON DUPLICATE KEY UPDATE `value` = '8.0';

-- v8.0.1: Chat-Konsolidierung — nur noch zwei Chat-Systeme:
-- moderne Chat-Leiste + Chat-Seite (chat.php), synchron über dieselbe
-- API (chat-api.php) und dieselben Tabellen (private_messages,
-- chat_groups/chat_group_messages). Die Shoutbox wird ausgeschaltet
-- (Seite leitet auf chat.php um, Kanal-Tabs + Menüpunkt weg), ihre
-- Daten bleiben erhalten und Admin -> System -> Einstellungen ->
-- „Shoutbox aktiv" stellt sie wieder her. Dazu: Reaktionen auch in
-- Gruppen-Chats, Bot-Hooks für Hilfe-Chatbot v1.2.0 (nur Code),
-- Discord-Karte im Dark Mode lesbar (nur CSS). Idempotent; der
-- Marker chat_consolidation_v801 sorgt dafür, dass ein erneuter Lauf
-- (Repair) eine spätere Admin-Entscheidung nicht zurücksetzt.
-- Neue Tabelle: chat_group_message_reactions (119 -> 120 Tabellen).

CREATE TABLE IF NOT EXISTS chat_group_message_reactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  reaction ENUM('like', 'liebe', 'haha', 'wow', 'traurig', 'wuetend') NOT NULL DEFAULT 'like',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_group_message_member (message_id, member_id),
  INDEX idx_group_message (message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Shoutbox AUS (Standard). Nur beim ersten Lauf erzwingen: Existiert
-- der Marker schon, bleibt die Admin-Einstellung unangetastet.
INSERT INTO settings (`key`, `value`)
SELECT 'shoutbox_enabled', '0' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_consolidation_v801')
ON DUPLICATE KEY UPDATE `value` = '0';
INSERT IGNORE INTO settings (`key`, `value`) VALUES ('shoutbox_enabled', '0');

-- Menü: Chat-Punkt sicherstellen; Shoutbox + alte Nachrichten-Punkte
-- beim ersten Lauf deaktivieren (nachrichten.php bleibt erreichbar,
-- der Chat-Punkt ist der eine Einstieg; eigene Menü-Einstellungen
-- sonst unverändert, nichts wird wiederbelebt).
INSERT IGNORE INTO menu_items (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom) VALUES
  ('chat', 'Chat', 'chat.php', '💬', 'community', 95, 'members', 1, 0, 0);
UPDATE menu_items SET enabled = 0
WHERE item_key IN ('shoutbox', 'nachrichten', 'nachrichten-konto')
  AND NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_consolidation_v801');
INSERT IGNORE INTO settings (`key`, `value`) VALUES ('chat_consolidation_v801', '1');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.0.1 — Nur noch zwei Chat-Systeme: Chat-Leiste + Chat-Seite synchron, Shoutbox aus', 'Ab jetzt gibt es nur noch zwei Chat-Systeme, die immer synchron sind: die moderne Chat-Leiste unten und die Chat-Seite (chat.php) — gleiche private und Gruppen-Chats, gleiche Ungelesen-Zähler und Lesebestätigung, mit Bildern, Sprachnachrichten, Zitaten und Reaktionen (jetzt auch in Gruppen). Die alte Shoutbox ist ausgeschaltet (Seite leitet auf den Chat um, Kanal-Tabs und Menüpunkt sind weg, Daten bleiben erhalten und lassen sich in den Einstellungen wieder einschalten). Der Hilfe-Chatbot (Plugin v1.2.0) arbeitet jetzt auch in Gruppen- und privaten Chats. Die Discord-Karte ist im Dark Mode wieder lesbar.', '8.0.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.0.1');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
-- (Version wird am Ende auf 8.0.2 gesetzt.)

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
