-- Direkt-Update v8.1.7 -> v8.2.1: erst v8.2.0-Bridges, dann v8.2.1.
-- v8.2.0 Chat-Bridges: Herkunft/Autor an chat_messages + Bridge-Tabellen.
-- Idempotent (IF NOT EXISTS), Version bewusst als LETZTE Anweisung.
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS source VARCHAR(20) NOT NULL DEFAULT 'web';
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS external_id VARCHAR(64) NULL DEFAULT NULL;
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS author_name VARCHAR(120) NOT NULL DEFAULT '';
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS author_avatar VARCHAR(500) NOT NULL DEFAULT '';
ALTER TABLE chat_messages ADD UNIQUE INDEX IF NOT EXISTS uk_chat_msg_bridge (source, external_id);
CREATE TABLE IF NOT EXISTS chat_bridge_mappings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  platform ENUM('discord','telegram') NOT NULL,
  room_id INT UNSIGNED NOT NULL,
  external_channel_id VARCHAR(64) NOT NULL DEFAULT '',
  webhook_url VARCHAR(500) NOT NULL DEFAULT '',
  direction ENUM('both','out','in') NOT NULL DEFAULT 'both',
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_bridge_mapping (platform, room_id, external_channel_id),
  INDEX idx_bridge_room (room_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_bridge_state (
  state_key VARCHAR(80) NOT NULL PRIMARY KEY,
  state_value VARCHAR(190) NOT NULL DEFAULT '',
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_bridge_queue (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  platform ENUM('discord','telegram') NOT NULL,
  mapping_id INT UNSIGNED NOT NULL DEFAULT 0,
  message_id INT UNSIGNED NOT NULL DEFAULT 0,
  payload MEDIUMTEXT NOT NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  last_error VARCHAR(500) NOT NULL DEFAULT '',
  next_retry_at DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_bridge_queue (status, next_retry_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_bridge_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  platform VARCHAR(20) NOT NULL DEFAULT '',
  level VARCHAR(10) NOT NULL DEFAULT 'info',
  message VARCHAR(1000) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_bridge_log (created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- v8.2.1 Quests & Rangliste: Menüpunkt seeden (idempotent), Changelog, Version zuletzt.
INSERT IGNORE INTO menu_items (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom)
VALUES ('quests', 'Quests', 'quests.php', '🎯', 'community', 115, 'members', 1, 0, 0);

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.2.1 — Quests & Rangliste eigene Seite, Wall schlanker', 'Die Karten „Tägliche Quests“, „Top 5 Mitglieder“ und „Trends“ haben auf der Wall zu viel Platz genommen und sind umgezogen: Es gibt jetzt die eigene Seite „Quests & Rangliste“ (quests.php, nur für Mitglieder) mit Täglichen Quests samt Fortschritt, Top 10 der letzten 7 Tage, eigener XP-/Level-/Streak-Übersicht und XP-Anleitung. Die Wall zeigt nur noch Stories, Composer und Beiträge plus einen schmalen Link „🎯 Tägliche Quests & Rangliste“. Der neue Menüpunkt „Quests“ steht in der Community-Gruppe (Menü-Manager, auch im mobilen Kachel-Menü). Kein Schema-Wechsel (122 Tabellen).', '8.2.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.2.1');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.2.1')
  ON DUPLICATE KEY UPDATE `value` = '8.2.1';
