-- rusher-website v8.1.1 — Direkt-Update von v7.9.4: erst neues
-- Chat-System (v8.1.0-Migration, unverändert), dann v8.1.1-Hotfix
-- (Changelog + Version). Idempotent. Eigene includes/config.php
-- NICHT überschreiben, Demo-Inhalte NICHT anhaken, Backup machen
-- (Shoutbox-Verlauf wird verworfen).

-- rusher-website v8.1.0 — Neues Chat-System (ein System statt Shoutbox +
-- private_messages + chat_groups). Gleicher Inhalt für Direkt-Updates von
-- v8.0.2 / v8.0.1 / v8.0 / v7.9.4 (Dateiname je nach Ausgangsversion).
-- Eigene includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.
--
-- WICHTIG — Daten: Gruppen-Chats werden Räume (ID, Mitglieder, Verlauf,
-- Reaktionen, Lesezeiger bleiben), private Chats bleiben (Verlauf,
-- Reaktionen, Ungelesen-Stand). Die SHOUTBOX wird entfernt, ihr Verlauf
-- wird NICHT übernommen — vor dem Update Backup machen (der Updater legt
-- automatisch eins an). Tipp-Anzeige (chat_typing) startet leer.
-- Keine Standard-Räume per Migration: Admin legt sie per Ein-Klick in
-- Admin → Community → Chat-Räume an (bestehende Räume bleiben).
--
-- Idempotent + sicher bei erneutem Lauf (Repair): Der Updater führt nur
-- SQL aus (kein PHP-Hook) und sammelt Statement-Fehler. Darum:
-- 1) Neue Tabellen CREATE IF NOT EXISTS, alte chat_typing vorher droppen
--    (nur flüchtige Tipp-Daten, neues Schema).
-- 2) Alte Tabellen als leere Stubs CREATE IF NOT EXISTS anlegen, falls sie
--    schon gedroppt wurden (2. Lauf) oder in der Ausgangsversion fehlten
--    (z. B. chat_group_message_reactions erst ab v8.0.1) — die Kopier-
--    Statements laufen dann fehlerfrei ins Leere. Fehlende Spalten alter
--    Versionen (voice_path, Raum-Beschreibung usw.) per ADD COLUMN
--    IF NOT EXISTS ergänzen.
-- 3) Datenkopie nur, solange der Marker settings.chat_v81_migrated fehlt;
--    zusätzlich deterministische IDs (Raum-ID bleibt, private Nachrichten
--    behalten ihre ID, Gruppen-Nachrichten ID + 1000000000), damit
--    Antworten/Reaktionen/Lesezeiger exakt zugeordnet werden und ein
--    abgebrochener Lauf per INSERT IGNORE ohne Duplikate weiterläuft.
-- 4) Marker setzen, Menü/Berechtigungen aufräumen, alte Tabellen droppen,
--    Changelog, Version als LETZTE Anweisung (Lehre aus v7.3.1).
-- Tabellen: 120 - 12 alte + 10 neue = 118.

-- Benachrichtigungs-Typ für Erwähnungen (alle bisherigen Werte + chat_mention).
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review','chat_mention') NOT NULL DEFAULT 'wall_like';

-- Alte Tipp-Tabelle (altes Schema) weg, wird unten neu angelegt.
DROP TABLE IF EXISTS chat_typing;

-- Neue Chat-Tabellen (10).
CREATE TABLE IF NOT EXISTS chat_rooms (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  slug VARCHAR(120) NOT NULL,
  icon VARCHAR(16) NOT NULL DEFAULT '💬',
  description VARCHAR(255) NOT NULL DEFAULT '',
  is_public TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  slowmode_seconds INT UNSIGNED NOT NULL DEFAULT 0,
  is_locked TINYINT(1) NOT NULL DEFAULT 0,
  created_by_admin TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_chat_room_slug (slug),
  INDEX idx_chat_rooms_public (is_public, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_room_members (
  room_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  role ENUM('member', 'moderator', 'owner') NOT NULL DEFAULT 'member',
  joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (room_id, member_id),
  INDEX idx_chat_room_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_id INT UNSIGNED NULL DEFAULT NULL,
  recipient_id INT UNSIGNED NULL DEFAULT NULL,
  sender_id INT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  image_path VARCHAR(500) NOT NULL DEFAULT '',
  voice_path VARCHAR(500) NOT NULL DEFAULT '',
  reply_to INT UNSIGNED NULL DEFAULT NULL,
  is_edited TINYINT(1) NOT NULL DEFAULT 0,
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  deleted_by INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  edited_at DATETIME NULL DEFAULT NULL,
  INDEX idx_chat_msg_room (room_id, created_at, id),
  INDEX idx_chat_msg_recipient (recipient_id, id),
  INDEX idx_chat_msg_sender (sender_id, id),
  INDEX idx_chat_msg_private (sender_id, recipient_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- utf8mb4_bin: unter unicode_ci wären verschiedene Emojis "gleich".
CREATE TABLE IF NOT EXISTS chat_reactions (
  message_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  reaction VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (message_id, member_id, reaction),
  INDEX idx_chat_reaction_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_reads (
  member_id INT UNSIGNED NOT NULL,
  conv_key VARCHAR(32) NOT NULL,
  last_read_message_id INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, conv_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_typing (
  member_id INT UNSIGNED NOT NULL,
  conv_key VARCHAR(32) NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, conv_key),
  INDEX idx_chat_typing_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_sanctions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  room_id INT UNSIGNED NULL DEFAULT NULL,
  kind ENUM('mute', 'ban') NOT NULL DEFAULT 'mute',
  reason VARCHAR(255) NOT NULL DEFAULT '',
  expires_at DATETIME NULL DEFAULT NULL,
  created_by INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_chat_sanction_member (member_id, room_id),
  INDEX idx_chat_sanction_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id INT UNSIGNED NOT NULL,
  reporter_id INT UNSIGNED NOT NULL,
  reason VARCHAR(500) NOT NULL DEFAULT '',
  status ENUM('open', 'reviewed', 'dismissed') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_chat_report_status (status, created_at),
  INDEX idx_chat_report_message (message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_bot_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  action VARCHAR(50) NOT NULL DEFAULT '',
  member_id INT UNSIGNED NULL DEFAULT NULL,
  room_id INT UNSIGNED NULL DEFAULT NULL,
  detail VARCHAR(500) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_chat_bot_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_prefs (
  member_id INT UNSIGNED NOT NULL,
  conv_key VARCHAR(32) NOT NULL,
  muted TINYINT(1) NOT NULL DEFAULT 0,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  hidden_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (member_id, conv_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Alte Tabellen als Stubs (siehe Kopf, Punkt 2). Existieren sie mit Daten,
-- ändert CREATE IF NOT EXISTS nichts; die ALTERs ergänzen fehlende Spalten
-- älterer Ausgangsversionen (v7.9.4/v8.0 ohne voice_path/Raum-Spalten).
CREATE TABLE IF NOT EXISTS private_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sender_id INT UNSIGNED NOT NULL,
  recipient_id INT UNSIGNED NOT NULL,
  message VARCHAR(2000) NOT NULL DEFAULT '',
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  reply_to INT UNSIGNED NULL DEFAULT NULL,
  edited_at DATETIME NULL DEFAULT NULL,
  read_at DATETIME NULL DEFAULT NULL,
  image_path VARCHAR(500) NOT NULL DEFAULT '',
  voice_path VARCHAR(500) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_groups (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL DEFAULT '',
  image_path VARCHAR(500) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NOT NULL DEFAULT 0,
  description VARCHAR(255) NOT NULL DEFAULT '',
  icon VARCHAR(16) NOT NULL DEFAULT '💬',
  is_public TINYINT(1) NOT NULL DEFAULT 0,
  created_by_admin TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_group_members (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  role ENUM('member', 'admin') NOT NULL DEFAULT 'member',
  joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_group_member (group_id, member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_group_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id INT UNSIGNED NOT NULL,
  sender_id INT UNSIGNED NOT NULL,
  message VARCHAR(2000) NOT NULL DEFAULT '',
  image_path VARCHAR(500) NOT NULL DEFAULT '',
  voice_path VARCHAR(500) NOT NULL DEFAULT '',
  reply_to INT UNSIGNED NULL DEFAULT NULL,
  edited_at DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_group_reads (
  member_id INT UNSIGNED NOT NULL,
  group_id INT UNSIGNED NOT NULL,
  last_read_message_id INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_hidden_conversations (
  member_id INT UNSIGNED NOT NULL,
  partner_id INT UNSIGNED NOT NULL,
  hidden_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, partner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS message_reactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  reaction ENUM('like', 'liebe', 'haha', 'wow', 'traurig', 'wuetend') NOT NULL DEFAULT 'like',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_message_member (message_id, member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_group_message_reactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  reaction ENUM('like', 'liebe', 'haha', 'wow', 'traurig', 'wuetend') NOT NULL DEFAULT 'like',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_group_message_member (message_id, member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_mutes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  partner_id INT UNSIGNED NULL DEFAULT NULL,
  group_id INT UNSIGNED NULL DEFAULT NULL,
  muted TINYINT(1) NOT NULL DEFAULT 0,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_member_partner (member_id, partner_id),
  UNIQUE KEY uk_member_group (member_id, group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE chat_groups ADD COLUMN IF NOT EXISTS description VARCHAR(255) NOT NULL DEFAULT '';
ALTER TABLE chat_groups ADD COLUMN IF NOT EXISTS icon VARCHAR(16) NOT NULL DEFAULT '💬';
ALTER TABLE chat_groups ADD COLUMN IF NOT EXISTS is_public TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE chat_groups ADD COLUMN IF NOT EXISTS created_by_admin TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE private_messages ADD COLUMN IF NOT EXISTS reply_to INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE private_messages ADD COLUMN IF NOT EXISTS edited_at DATETIME NULL DEFAULT NULL;
ALTER TABLE private_messages ADD COLUMN IF NOT EXISTS read_at DATETIME NULL DEFAULT NULL;
ALTER TABLE private_messages ADD COLUMN IF NOT EXISTS image_path VARCHAR(500) NOT NULL DEFAULT '';
ALTER TABLE private_messages ADD COLUMN IF NOT EXISTS voice_path VARCHAR(500) NOT NULL DEFAULT '';
ALTER TABLE chat_group_messages ADD COLUMN IF NOT EXISTS image_path VARCHAR(500) NOT NULL DEFAULT '';
ALTER TABLE chat_group_messages ADD COLUMN IF NOT EXISTS voice_path VARCHAR(500) NOT NULL DEFAULT '';
ALTER TABLE chat_group_messages ADD COLUMN IF NOT EXISTS reply_to INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE chat_group_messages ADD COLUMN IF NOT EXISTS edited_at DATETIME NULL DEFAULT NULL;

-- ===== Datenkopie (nur solange der Marker fehlt) =====

-- Gruppen -> Räume (ID bleibt, Slug aus Name + ID, öffentlich/Admin-Flag bleibt).
INSERT IGNORE INTO chat_rooms (id, name, slug, icon, description, is_public, sort_order, slowmode_seconds, is_locked, created_by_admin, created_at, updated_at)
SELECT g.id, LEFT(g.name, 100), CASE WHEN TRIM(BOTH '-' FROM REGEXP_REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(g.name), 'ä', 'ae'), 'ö', 'oe'), 'ü', 'ue'), 'ß', 'ss'), '[^a-z0-9]+', '-')) = ''
       THEN CONCAT('raum-', g.id)
       ELSE CONCAT(LEFT(TRIM(BOTH '-' FROM REGEXP_REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(g.name), 'ä', 'ae'), 'ö', 'oe'), 'ü', 'ue'), 'ß', 'ss'), '[^a-z0-9]+', '-')), 100), '-', g.id)
     END,
       COALESCE(NULLIF(g.icon, ''), '💬'), LEFT(g.description, 255), g.is_public, 0, 0, 0,
       g.created_by_admin, g.created_at, g.created_at
FROM chat_groups g
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_v81_migrated');

-- Raum-Mitglieder (Ersteller = Owner, alter Gruppen-Admin = Moderator).
INSERT IGNORE INTO chat_room_members (room_id, member_id, role, joined_at)
SELECT gm.group_id, gm.member_id,
       CASE WHEN gm.member_id = g.created_by THEN 'owner' WHEN gm.role = 'admin' THEN 'moderator' ELSE 'member' END,
       gm.joined_at
FROM chat_group_members gm
JOIN chat_groups g ON g.id = gm.group_id
JOIN members m ON m.id = gm.member_id
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_v81_migrated');

-- Ersteller sicher als Owner-Mitglied (falls er nicht in der Mitgliederliste stand).
INSERT IGNORE INTO chat_room_members (room_id, member_id, role, joined_at)
SELECT g.id, g.created_by, 'owner', g.created_at
FROM chat_groups g
JOIN members m ON m.id = g.created_by
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_v81_migrated');

-- Private Nachrichten (ID bleibt, Antworten bleiben zugeordnet).
INSERT IGNORE INTO chat_messages (id, room_id, recipient_id, sender_id, body, image_path, voice_path, reply_to, is_edited, created_at, edited_at)
SELECT pm.id, NULL, pm.recipient_id, pm.sender_id, pm.message, pm.image_path, pm.voice_path,
       CASE WHEN pm.reply_to IS NOT NULL AND EXISTS (SELECT 1 FROM private_messages rp WHERE rp.id = pm.reply_to) THEN pm.reply_to ELSE NULL END,
       CASE WHEN pm.edited_at IS NOT NULL THEN 1 ELSE 0 END,
       pm.created_at, pm.edited_at
FROM private_messages pm
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_v81_migrated');

-- Gruppen-Nachrichten (neue ID = alte ID + 1000000000, Antworten ebenso).
INSERT IGNORE INTO chat_messages (id, room_id, recipient_id, sender_id, body, image_path, voice_path, reply_to, is_edited, created_at, edited_at)
SELECT gm.id + 1000000000, gm.group_id, NULL, gm.sender_id, gm.message, gm.image_path, gm.voice_path,
       CASE WHEN gm.reply_to IS NOT NULL AND EXISTS (SELECT 1 FROM chat_group_messages rp WHERE rp.id = gm.reply_to AND rp.group_id = gm.group_id) THEN gm.reply_to + 1000000000 ELSE NULL END,
       CASE WHEN gm.edited_at IS NOT NULL THEN 1 ELSE 0 END,
       gm.created_at, gm.edited_at
FROM chat_group_messages gm
JOIN chat_rooms r ON r.id = gm.group_id
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_v81_migrated');

-- Reaktionen privat (Enum-Name -> Emoji).
INSERT IGNORE INTO chat_reactions (message_id, member_id, reaction)
SELECT mr.message_id, mr.member_id, CASE mr.reaction WHEN 'like' THEN '👍' WHEN 'liebe' THEN '❤️' WHEN 'haha' THEN '😂' WHEN 'wow' THEN '😮' WHEN 'traurig' THEN '😢' WHEN 'wuetend' THEN '😡' ELSE '👍' END
FROM message_reactions mr
JOIN chat_messages cm ON cm.id = mr.message_id AND cm.room_id IS NULL
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_v81_migrated');

-- Reaktionen Gruppe (Enum-Name -> Emoji, ID-Offset wie Nachrichten).
INSERT IGNORE INTO chat_reactions (message_id, member_id, reaction)
SELECT gr.message_id + 1000000000, gr.member_id, CASE gr.reaction WHEN 'like' THEN '👍' WHEN 'liebe' THEN '❤️' WHEN 'haha' THEN '😂' WHEN 'wow' THEN '😮' WHEN 'traurig' THEN '😢' WHEN 'wuetend' THEN '😡' ELSE '👍' END
FROM chat_group_message_reactions gr
JOIN chat_messages cm ON cm.id = gr.message_id + 1000000000 AND cm.room_id IS NOT NULL
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_v81_migrated');

-- Lesezeiger Räume (auf die neue Nachrichten-ID abgebildet).
INSERT IGNORE INTO chat_reads (member_id, conv_key, last_read_message_id, updated_at)
SELECT gr.member_id, CONCAT('room:', gr.group_id),
       COALESCE((SELECT MAX(cm.id) FROM chat_messages cm WHERE cm.room_id = gr.group_id AND cm.id <= 1000000000 + gr.last_read_message_id), 0),
       gr.updated_at
FROM chat_group_reads gr
JOIN chat_rooms r ON r.id = gr.group_id
JOIN members m ON m.id = gr.member_id
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_v81_migrated');

-- Lesezeiger privat (aus is_read: letzte gelesene Nachricht je Partner).
INSERT IGNORE INTO chat_reads (member_id, conv_key, last_read_message_id, updated_at)
SELECT pm.recipient_id, CONCAT('user:', pm.sender_id), MAX(pm.id), NOW()
FROM private_messages pm
WHERE pm.is_read = 1 AND NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_v81_migrated')
GROUP BY pm.recipient_id, pm.sender_id;

-- Stumm/Archiviert -> chat_prefs.
INSERT IGNORE INTO chat_prefs (member_id, conv_key, muted, archived, hidden_at)
SELECT cm.member_id,
       CASE WHEN cm.partner_id IS NOT NULL THEN CONCAT('user:', cm.partner_id) ELSE CONCAT('room:', cm.group_id) END,
       cm.muted, cm.archived, NULL
FROM chat_mutes cm
JOIN members m ON m.id = cm.member_id
WHERE (cm.partner_id IS NOT NULL OR EXISTS (SELECT 1 FROM chat_rooms r WHERE r.id = cm.group_id))
  AND NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_v81_migrated');

-- Ausgeblendete private Chats -> chat_prefs.hidden_at.
INSERT INTO chat_prefs (member_id, conv_key, muted, archived, hidden_at)
SELECT hc.member_id, CONCAT('user:', hc.partner_id), 0, 0, hc.hidden_at
FROM chat_hidden_conversations hc
JOIN members m ON m.id = hc.member_id
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_v81_migrated')
ON DUPLICATE KEY UPDATE hidden_at = VALUES(hidden_at);

-- Chat-Meldungen aus der allgemeinen Moderations-Queue übernehmen.
INSERT INTO chat_reports (message_id, reporter_id, reason, status, created_at)
SELECT CASE WHEN r.target_kind = 'group' THEN r.target_id + 1000000000 ELSE r.target_id END,
       r.reporter_id, LEFT(r.reason, 500), r.status, r.created_at
FROM reports r
WHERE r.target_type = 'chat_nachricht'
  AND EXISTS (SELECT 1 FROM chat_messages cm WHERE cm.id = CASE WHEN r.target_kind = 'group' THEN r.target_id + 1000000000 ELSE r.target_id END)
  AND NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'chat_v81_migrated');

-- Marker: Datenkopie fertig — erneuter Lauf kopiert nichts mehr.
INSERT IGNORE INTO settings (`key`, `value`) VALUES ('chat_v81_migrated', '1');

-- ===== Aufräumen =====

-- Menü: Chat-Punkt sicherstellen, Shoutbox + alte Nachrichten-Punkte raus.
INSERT IGNORE INTO menu_items (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom) VALUES
  ('chat', 'Chat', 'chat.php', '💬', 'community', 95, 'members', 1, 0, 0);
DELETE FROM menu_items WHERE item_key IN ('shoutbox', 'nachrichten', 'nachrichten-konto');

-- Shoutbox-Einstellung + Shoutbox-/Gruppen-Berechtigungen entfernen
-- (moderate.chat bleibt).
DELETE FROM settings WHERE `key` = 'shoutbox_enabled';
DELETE FROM group_permissions WHERE permission_key IN ('shoutbox_post', 'shoutbox_delete_other', 'chat_gruppen');
DELETE FROM permission_meta WHERE permission_key IN ('shoutbox_post', 'shoutbox_delete_other', 'chat_gruppen');
UPDATE permission_meta SET description_de = 'Darf Chat-Sperren (Mute/Ban) verhängen.' WHERE permission_key = 'moderate.chat';

-- Alte Benachrichtigungs-Links auf neue Chat-URLs umschreiben.
UPDATE notifications SET link = REPLACE(link, 'chat.php?chat=group:', 'chat.php?chat=room:') WHERE link LIKE 'chat.php?chat=group:%';
UPDATE notifications SET link = REPLACE(link, 'nachrichten.php', 'chat.php') WHERE link LIKE 'nachrichten.php%';

-- Alte Chat-/Shoutbox-Tabellen entfernen (Verlauf ist oben übernommen,
-- Shoutbox-Verlauf bewusst nicht — Backup des Updaters beachten).
DROP TABLE IF EXISTS shoutbox;
DROP TABLE IF EXISTS private_messages;
DROP TABLE IF EXISTS chat_groups;
DROP TABLE IF EXISTS chat_group_members;
DROP TABLE IF EXISTS chat_group_messages;
DROP TABLE IF EXISTS chat_group_reads;
DROP TABLE IF EXISTS chat_channel_reads;
DROP TABLE IF EXISTS chat_hidden_conversations;
DROP TABLE IF EXISTS message_reactions;
DROP TABLE IF EXISTS chat_group_message_reactions;
DROP TABLE IF EXISTS chat_mutes;

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.1 — Hotfix: Chat-Leiste lädt wieder, keine Raum-Duplikate', 'Die Chat-Leiste zeigte „Chats konnten nicht geladen werden: convs.forEach is not a function“ und leere Raum-Listen, weil die API die Unterhaltungen als Objekt statt als Liste lieferte. Chat-Leiste und Chat-Seite normalisieren API-Listen jetzt robust, die API liefert zusätzlich eine flache Liste. Standard-Räume werden jetzt auch übersprungen, wenn ein Raum mit gleichem Namen schon existiert (keine Duplikate mehr), und das Löschen von Räumen im Admin-Panel nutzt eine Zwei-Schritt-Bestätigung in der Seite statt eines Browser-Dialogs.', '8.1.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.1');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.1.1')
  ON DUPLICATE KEY UPDATE `value` = '8.1.1';
