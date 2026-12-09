-- rusher-website v6.5 — Migration von v6.4 auf v6.5
-- Neue Tabellen: private_messages (private Nachrichten),
-- squads / squad_memberships / squad_posts (Community-Squads),
-- announcements (Ankündigungs-Leiste). Neue Berechtigung 'nachrichten'
-- (Admin/Mod/VIP/Member: ja, Gast: nein). Benachrichtigungs-Typ
-- 'private_message', Link-Log-Quelle 'nachrichten'. Neue Einstellungen:
-- Level-Schwellen (100/250/500/1000) + Wartungsmodus (aus).
-- Keine bestehenden Daten werden geändert oder gelöscht.
-- Hinweis: Für ein Update ist diese Datei NICHT nötig — v6.5-Dateien über
-- die alten kopieren (eigene includes/config.php NICHT überschreiben) und
-- install/?repair=1 aufrufen; der Installer legt fehlende Tabellen/Spalten
-- selbst an und setzt site_version = '6.5'. Alternativ diese Datei importieren.

-- Private Nachrichten zwischen Mitgliedern (nachrichten.php).
CREATE TABLE IF NOT EXISTS private_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sender_id INT UNSIGNED NOT NULL,
  recipient_id INT UNSIGNED NOT NULL,
  message VARCHAR(2000) NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_recipient (recipient_id, is_read),
  INDEX idx_sender (sender_id),
  INDEX idx_conversation (sender_id, recipient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Community-Squads (eigene Squads der Mitglieder — NICHT die Team-Seite
-- `squad_members`, die der Admin pflegt).
CREATE TABLE IF NOT EXISTS squads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  game VARCHAR(100) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  created_by INT UNSIGNED NOT NULL,
  max_members INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_creator (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS squad_memberships (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  squad_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  role ENUM('leader', 'member') NOT NULL DEFAULT 'member',
  joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_squad_member (squad_id, member_id),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Squad-Wall: eigene Tabelle statt wall_posts.squad_id (s. database.sql).
CREATE TABLE IF NOT EXISTS squad_posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  squad_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  content VARCHAR(500) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_squad (squad_id),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ankündigungs-Leiste (admin/ankuendigungen.php): immer nur eine aktiv.
CREATE TABLE IF NOT EXISTS announcements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  text VARCHAR(200) NOT NULL,
  link VARCHAR(500) NOT NULL DEFAULT '',
  color VARCHAR(7) NOT NULL DEFAULT '#16a34a',
  members_only TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 0,
  starts_at DATETIME NULL DEFAULT NULL,
  ends_at DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_active (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Benachrichtigungs-Typ für private Nachrichten + Link-Log-Quelle 'nachrichten'.
ALTER TABLE notifications MODIFY type ENUM('friend_request', 'friend_accepted', 'wall_like', 'wall_repost', 'wall_comment', 'comment_like', 'profile_answer', 'feedback_status', 'private_message') NOT NULL DEFAULT 'wall_like';
ALTER TABLE link_blocks MODIFY source ENUM('wall', 'clips', 'feedback', 'gaestebuch', 'nachrichten') NOT NULL DEFAULT 'wall';

-- Neue Berechtigung 'nachrichten' (Admin/Mod/VIP/Member: ja, Gast: nein).
INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(1, 'nachrichten', 1), (2, 'nachrichten', 1), (3, 'nachrichten', 1), (4, 'nachrichten', 1);

-- Level-Schwellen + Wartungsmodus (Standard: aus).
INSERT INTO settings (`key`, `value`) VALUES
('level_threshold_2', '100'),
('level_threshold_3', '250'),
('level_threshold_4', '500'),
('level_threshold_5', '1000'),
('maintenance_mode', '0'),
('maintenance_message', 'Wir arbeiten gerade an der Seite — bitte in Kürze wieder vorbeischauen.')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '6.5')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
