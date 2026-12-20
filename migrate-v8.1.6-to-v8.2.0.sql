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

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.2.0 — Chat-Bridges: Discord + Telegram in beide Richtungen', 'Neues Plugin „Chat-Bridges“ verbindet Chat-Räume mit Discord-Channels und Telegram-Gruppen — in beide Richtungen: Website-Nachrichten erscheinen in Discord/Telegram, und wer dort schreibt, landet im Website-Raum (als [Discord] Name bzw. [Telegram] Name, mit Avatar). Einrichtung im Plugin Manager: Discord-Bot-Token + Channel-ID je Raum, Telegram-Bot-Token + Gruppen-ID je Raum, Test-Knöpfe und Anleitung stehen auf der Plugin-Seite. Kein Daemon nötig: Die Synchronisierung läuft gedrosselt beim Chat-Polling, optional per Cron-URL mit Geheimnis. AutoMod-Wortfilter gilt auch für eingehende Bridge-Nachrichten, Schleifen und Dubletten werden verhindert. Bitte danach im Plugin Manager das Plugin „Chat-Bridges“ installieren/aktivieren und die Bots einrichten.', '8.2.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.2.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.2.0')
  ON DUPLICATE KEY UPDATE `value` = '8.2.0';
