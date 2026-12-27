-- v9.3.3 -> v10.0.0: Gruppen (bisher Squads) + Benutzer-Features.
-- Idempotent, Version bewusst als LETZTE Anweisung. Tabellen-/URL-Namen
-- bleiben aus Kompatibilitaet squad*, sichtbar heisst es Gruppen.

ALTER TABLE squads ADD COLUMN IF NOT EXISTS slug VARCHAR(120) NOT NULL DEFAULT '';
ALTER TABLE squads ADD COLUMN IF NOT EXISTS owner_id INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE squads ADD COLUMN IF NOT EXISTS avatar_path VARCHAR(500) NOT NULL DEFAULT '';
ALTER TABLE squads ADD COLUMN IF NOT EXISTS cover_path VARCHAR(500) NOT NULL DEFAULT '';
ALTER TABLE squads ADD COLUMN IF NOT EXISTS rules TEXT NULL;
ALTER TABLE squads ADD COLUMN IF NOT EXISTS category VARCHAR(80) NOT NULL DEFAULT '';
ALTER TABLE squads ADD COLUMN IF NOT EXISTS tags VARCHAR(255) NOT NULL DEFAULT '';
ALTER TABLE squads ADD COLUMN IF NOT EXISTS visibility ENUM('public','private','hidden') NOT NULL DEFAULT 'public';
ALTER TABLE squads ADD COLUMN IF NOT EXISTS join_mode ENUM('open','request','invite') NOT NULL DEFAULT 'open';
ALTER TABLE squads ADD COLUMN IF NOT EXISTS post_approval TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE squads ADD COLUMN IF NOT EXISTS chat_room_id INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE squads ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
UPDATE squads SET owner_id = created_by WHERE owner_id IS NULL OR owner_id = 0;
UPDATE squads SET slug = CONCAT('gruppe-', id) WHERE slug = '';

ALTER TABLE squad_memberships MODIFY role ENUM('leader','owner','admin','moderator','member') NOT NULL DEFAULT 'member';
UPDATE squad_memberships sm JOIN squads s ON s.id = sm.squad_id SET sm.role = 'owner' WHERE sm.member_id = s.owner_id;
UPDATE squad_memberships SET role = 'admin' WHERE role = 'leader';
ALTER TABLE squad_memberships ADD COLUMN IF NOT EXISTS status ENUM('active','banned') NOT NULL DEFAULT 'active';
ALTER TABLE squad_memberships ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE squad_posts MODIFY content VARCHAR(2000) NOT NULL DEFAULT '';
ALTER TABLE squad_posts ADD COLUMN IF NOT EXISTS image_path VARCHAR(500) NOT NULL DEFAULT '';
ALTER TABLE squad_posts ADD COLUMN IF NOT EXISTS video_url VARCHAR(500) NOT NULL DEFAULT '';
ALTER TABLE squad_posts ADD COLUMN IF NOT EXISTS link_url VARCHAR(500) NOT NULL DEFAULT '';
ALTER TABLE squad_posts ADD COLUMN IF NOT EXISTS file_path VARCHAR(500) NOT NULL DEFAULT '';
ALTER TABLE squad_posts ADD COLUMN IF NOT EXISTS file_name VARCHAR(255) NOT NULL DEFAULT '';
ALTER TABLE squad_posts ADD COLUMN IF NOT EXISTS poll_question VARCHAR(255) NOT NULL DEFAULT '';
ALTER TABLE squad_posts ADD COLUMN IF NOT EXISTS poll_options TEXT NULL;
ALTER TABLE squad_posts ADD COLUMN IF NOT EXISTS status ENUM('visible','pending','hidden') NOT NULL DEFAULT 'visible';
ALTER TABLE squad_posts ADD COLUMN IF NOT EXISTS is_pinned TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE squad_posts ADD COLUMN IF NOT EXISTS edited_at DATETIME NULL DEFAULT NULL;
ALTER TABLE squad_posts ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

CREATE TABLE IF NOT EXISTS squad_join_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  squad_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  message VARCHAR(500) NOT NULL DEFAULT '',
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  decided_by INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  decided_at DATETIME NULL DEFAULT NULL,
  UNIQUE KEY uk_squad_request (squad_id, member_id),
  INDEX idx_squad_request_status (squad_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS squad_invites (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  squad_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  invited_by INT UNSIGNED NOT NULL,
  status ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_squad_invite (squad_id, member_id),
  INDEX idx_squad_invite_member (member_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS squad_post_comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  post_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  content VARCHAR(1000) NOT NULL,
  status ENUM('visible','hidden') NOT NULL DEFAULT 'visible',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  edited_at DATETIME NULL DEFAULT NULL,
  INDEX idx_squad_comment_post (post_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS squad_post_reactions (
  post_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  reaction VARCHAR(20) NOT NULL DEFAULT 'like',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (post_id, member_id),
  INDEX idx_squad_reaction_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS squad_poll_votes (
  post_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  option_index TINYINT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (post_id, member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS member_email_2fa_codes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  code_hash CHAR(64) NOT NULL,
  purpose ENUM('login','setup') NOT NULL DEFAULT 'login',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_email2fa_member (member_id, purpose, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE members ADD COLUMN IF NOT EXISTS current_activity VARCHAR(120) NOT NULL DEFAULT '';
ALTER TABLE members ADD COLUMN IF NOT EXISTS activity_updated_at DATETIME NULL DEFAULT NULL;
ALTER TABLE members ADD COLUMN IF NOT EXISTS email_2fa_enabled TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE members ADD COLUMN IF NOT EXISTS color_mode ENUM('auto','light','dark') NOT NULL DEFAULT 'auto';
ALTER TABLE wall_posts MODIFY status ENUM('visible','hidden','scheduled') NOT NULL DEFAULT 'visible';
ALTER TABLE wall_posts ADD COLUMN IF NOT EXISTS publish_at DATETIME NULL DEFAULT NULL;
ALTER TABLE events ADD COLUMN IF NOT EXISTS squad_id INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE event_registrations ADD COLUMN IF NOT EXISTS reminder_hours INT UNSIGNED NOT NULL DEFAULT 24;
ALTER TABLE event_registrations ADD COLUMN IF NOT EXISTS reminder_sent_at DATETIME NULL DEFAULT NULL;
ALTER TABLE chat_rooms ADD COLUMN IF NOT EXISTS squad_id INT UNSIGNED NULL DEFAULT NULL;

ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review','chat_mention','moderation_warning','shop_gift','gallery_like','gallery_comment','forum_mention','forum_group_mention','group_invite','group_request','group_post','group_comment','group_role') NOT NULL DEFAULT 'wall_like';

UPDATE menu_items SET label = 'Lesezeichen', url = 'lesezeichen.php' WHERE item_key IN ('gemerkt','lesezeichen');
UPDATE menu_items SET label = 'Gruppen', url = 'gruppen.php', icon = '👥' WHERE item_key = 'squads';
INSERT INTO menu_items (item_key, label, url, icon, menu_group, visibility, sort_order, enabled)
SELECT 'lesezeichen', 'Lesezeichen', 'lesezeichen.php', '🔖', 'mein-bereich', 'members', 86, 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE item_key = 'lesezeichen');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v10.0.0 — Gruppen und neue Benutzer-Features', 'Squads heissen jetzt Gruppen und bekommen Cover, Regeln, Sichtbarkeit, Beitrittsanfragen, Einladungen, Moderatoren/Admins, Besitzer-Uebertragung, reiche Gruppen-Wall mit Bildern, Videos, Links, Dateien, Umfragen, Kommentaren und Reaktionen, Gruppenchat, Events, Fotos und Dateien. Dazu Freunde mit Aktivitaet, Sprachnachrichten-Wellenform, geplante Wall-Beitraege, Lesezeichen, Event-Kalender und Erinnerungen, Farbmodus pro Konto, E-Mail-2FA und Geraete-Sitzungen. 157 Tabellen.', '10.0.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '10.0.0');

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '10.0.0')
  ON DUPLICATE KEY UPDATE `value` = '10.0.0';
