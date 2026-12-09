-- rusher-website v6.3 — Migration von v6.2 auf v6.3
-- Neue Spalte video_url in wall_posts (Wall-Videos), neue Tabellen
-- link_domains / link_blocks (Link-Sicherheit), email_blocklist /
-- email_blocks_log (E-Mail-Sperrliste), banned_ips / ip_ban_hits
-- (IP-Sperren), member_groups / group_permissions (Gruppen &
-- Berechtigungen), Spalten banned_reason/banned_at/banned_by_admin_id
-- und group_id in members, plus Standard-Listen und link_mode = 'block'. Keine bestehenden Daten werden geändert oder
-- gelöscht. Hinweis: Für ein Update ist diese Datei NICHT nötig —
-- v6.3-Dateien über die alten kopieren (eigene includes/config.php NICHT
-- überschreiben) und install/?repair=1 aufrufen; der Installer legt
-- fehlende Tabellen/Spalten selbst an und setzt site_version = '6.3'.

-- Wall-Videos (v6.3): optionales Video pro Beitrag, nur Embed-Link.
ALTER TABLE wall_posts ADD COLUMN IF NOT EXISTS video_url VARCHAR(500) NOT NULL DEFAULT '' AFTER image_url;

-- Link-Sicherheit (v6.3): erlaubte/verbotene Domains.
CREATE TABLE IF NOT EXISTS link_domains (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('allow', 'block') NOT NULL DEFAULT 'block',
  domain VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_type_domain (type, domain),
  INDEX idx_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS link_blocks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NULL DEFAULT NULL,
  domain VARCHAR(255) NOT NULL DEFAULT '',
  url VARCHAR(500) NOT NULL DEFAULT '',
  source ENUM('wall', 'clips', 'feedback', 'gaestebuch') NOT NULL DEFAULT 'wall',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_created (created_at),
  INDEX idx_domain (domain)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- E-Mail-Sperrliste (v6.3): Wegwerf-Domains / einzelne Adressen.
CREATE TABLE IF NOT EXISTS email_blocklist (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('domain', 'address') NOT NULL DEFAULT 'domain',
  value VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_type_value (type, value),
  INDEX idx_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS email_blocks_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email_domain VARCHAR(255) NOT NULL DEFAULT '',
  email_hash CHAR(64) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_created (created_at),
  INDEX idx_domain (email_domain)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Standard-Listen (nur anlegen, vorhandene Einträge bleiben).
INSERT IGNORE INTO link_domains (type, domain) VALUES
('allow', 'youtube.com'), ('allow', 'youtu.be'), ('allow', 'youtube-nocookie.com'),
('allow', 'twitch.tv'), ('allow', 'clips.twitch.tv'), ('allow', 'player.twitch.tv'),
('allow', 'vimeo.com'), ('allow', 'player.vimeo.com'),
('allow', 'discord.com'), ('allow', 'discord.gg'), ('allow', 'github.com'), ('allow', 'rusher2510.de'),
('block', 'bit.ly'), ('block', 'tinyurl.com'), ('block', 't.co'), ('block', 'goo.gl'),
('block', 'is.gd'), ('block', 'shorturl.at'), ('block', 'rb.gy'), ('block', 'cutt.ly'),
('block', 'ow.ly'), ('block', 'shorte.st'), ('block', 'adf.ly');
INSERT IGNORE INTO email_blocklist (type, value) VALUES
('domain', 'tempmail.com'), ('domain', 'temp-mail.org'), ('domain', 'guerrillamail.com'),
('domain', 'guerrillamail.net'), ('domain', '10minutemail.com'), ('domain', '10minutemail.net'),
('domain', 'mailinator.com'), ('domain', 'mailinator.net'), ('domain', 'trashmail.com'),
('domain', 'trash-mail.com'), ('domain', 'yopmail.com'), ('domain', 'yopmail.net'),
('domain', 'dispostable.com'), ('domain', 'getnada.com'), ('domain', 'sharklasers.com'),
('domain', 'throwawaymail.com'), ('domain', 'maildrop.cc'), ('domain', 'tempail.com'),
('domain', 'tempmailo.com'), ('domain', 'emailondeck.com'), ('domain', 'mohmal.com'),
('domain', 'fakeinbox.com'), ('domain', 'spamgourmet.com'), ('domain', 'mintemail.com');

-- Account-Sperre (v6.3): Grund, Datum, sperrender Admin in members.
ALTER TABLE members ADD COLUMN IF NOT EXISTS banned_reason VARCHAR(255) NOT NULL DEFAULT '' AFTER status;
ALTER TABLE members ADD COLUMN IF NOT EXISTS banned_at DATETIME NULL DEFAULT NULL AFTER banned_reason;
ALTER TABLE members ADD COLUMN IF NOT EXISTS banned_by_admin_id INT UNSIGNED NULL DEFAULT NULL AFTER banned_at;

-- IP-Sperren (v6.3): gesperrte IPs + Treffer-Log.
CREATE TABLE IF NOT EXISTS banned_ips (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  reason VARCHAR(255) NOT NULL DEFAULT '',
  banned_by_admin_id INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_ip (ip),
  INDEX idx_ip (ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ip_ban_hits (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  aktion ENUM('login', 'registrieren', 'posten') NOT NULL DEFAULT 'login',
  member_id INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_created (created_at),
  INDEX idx_ip (ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Gruppen & Berechtigungen (v6.3): Gruppe je Mitglied (group_id in members).
ALTER TABLE members ADD COLUMN IF NOT EXISTS group_id INT UNSIGNED NULL DEFAULT NULL AFTER role;
-- v6.3: Gruppen & Berechtigungen (Verwaltung: admin/gruppen.php,
-- admin/berechtigungen.php). group_id in members ist führend,
-- role bleibt Fallback. Gast/Gesperrt sind Systemgruppen,
-- nicht zuweisbar. Admin hat immer alle Rechte.
CREATE TABLE IF NOT EXISTS member_groups (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL,
  slug VARCHAR(30) NOT NULL,
  color VARCHAR(7) NOT NULL DEFAULT '#16a34a',
  badge_text VARCHAR(20) NOT NULL DEFAULT '',
  badge_color VARCHAR(7) NOT NULL DEFAULT '#ffffff',
  description VARCHAR(255) NOT NULL DEFAULT '',
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  is_system TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_slug (slug),
  INDEX idx_default (is_default)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS group_permissions (
  group_id INT UNSIGNED NOT NULL,
  permission_key VARCHAR(60) NOT NULL,
  allowed TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (group_id, permission_key),
  INDEX idx_group (group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO member_groups (id, name, slug, color, badge_text, badge_color, description, is_default, is_system, sort_order) VALUES
(1, 'Admin', 'admin', '#dc2626', 'ADMIN', '#ffffff', 'Alle Rechte, Zugang zum Admin-Panel.', 0, 0, 1),
(2, 'Moderator', 'moderator', '#2563eb', 'MOD', '#ffffff', 'Moderation im Frontend (Wall, Shoutbox, Gästebuch), kein Admin-Panel.', 0, 0, 2),
(3, 'VIP', 'vip', '#9333ea', 'VIP', '#ffffff', 'Besondere Mitglieder, z.B. mit mehr Profil-Anpassung.', 0, 0, 3),
(4, 'Member', 'member', '#16a34a', 'MEMBER', '#ffffff', 'Standardgruppe für neue Registrierungen.', 1, 0, 4),
(5, 'Gast', 'guest', '#6b7280', 'GAST', '#ffffff', 'Systemgruppe, nur zum Anzeigen — nicht zuweisbar.', 0, 1, 5),
(6, 'Gesperrt', 'banned', '#111827', 'GESPERRT', '#ffffff', 'Systemgruppe ohne Rechte — nicht zuweisbar.', 0, 1, 6);

INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(1, 'admin_panel', 1), (1, 'clips_hide_other', 1), (1, 'clips_share', 1), (1, 'events_participate', 1), (1, 'feedback_like', 1), (1, 'feedback_post', 1), (1, 'feedback_set_status', 1), (1, 'friends_accept', 1), (1, 'friends_request', 1), (1, 'guestbook_approve', 1), (1, 'guestbook_post', 1), (1, 'links_share', 1), (1, 'members_list_view', 1), (1, 'members_profiles_view', 1), (1, 'newsletter', 1), (1, 'profile_customize', 1), (1, 'profile_questions_answer', 1), (1, 'profile_questions_ask', 1), (1, 'quiz_play', 1), (1, 'shoutbox_delete_other', 1), (1, 'shoutbox_post', 1), (1, 'squad_create', 1), (1, 'squad_join', 1), (1, 'squad_search_post', 1), (1, 'wall_comment', 1), (1, 'wall_comment_delete', 1), (1, 'wall_comment_like', 1), (1, 'wall_delete_other', 1), (1, 'wall_delete_own', 1), (1, 'wall_like', 1), (1, 'wall_post', 1), (1, 'wall_repost', 1), (1, 'wall_video', 1);

INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(2, 'clips_hide_other', 1), (2, 'clips_share', 1), (2, 'events_participate', 1), (2, 'feedback_like', 1), (2, 'feedback_post', 1), (2, 'friends_accept', 1), (2, 'friends_request', 1), (2, 'guestbook_approve', 1), (2, 'guestbook_post', 1), (2, 'links_share', 1), (2, 'members_list_view', 1), (2, 'members_profiles_view', 1), (2, 'newsletter', 1), (2, 'profile_customize', 1), (2, 'profile_questions_answer', 1), (2, 'profile_questions_ask', 1), (2, 'quiz_play', 1), (2, 'shoutbox_delete_other', 1), (2, 'shoutbox_post', 1), (2, 'squad_create', 1), (2, 'squad_join', 1), (2, 'squad_search_post', 1), (2, 'wall_comment', 1), (2, 'wall_comment_delete', 1), (2, 'wall_comment_like', 1), (2, 'wall_delete_other', 1), (2, 'wall_delete_own', 1), (2, 'wall_like', 1), (2, 'wall_post', 1), (2, 'wall_repost', 1), (2, 'wall_video', 1);

INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(3, 'clips_share', 1), (3, 'events_participate', 1), (3, 'feedback_like', 1), (3, 'feedback_post', 1), (3, 'friends_accept', 1), (3, 'friends_request', 1), (3, 'guestbook_post', 1), (3, 'links_share', 1), (3, 'members_list_view', 1), (3, 'members_profiles_view', 1), (3, 'newsletter', 1), (3, 'profile_customize', 1), (3, 'profile_questions_answer', 1), (3, 'profile_questions_ask', 1), (3, 'quiz_play', 1), (3, 'shoutbox_post', 1), (3, 'squad_create', 1), (3, 'squad_join', 1), (3, 'squad_search_post', 1), (3, 'wall_comment', 1), (3, 'wall_comment_like', 1), (3, 'wall_delete_own', 1), (3, 'wall_like', 1), (3, 'wall_post', 1), (3, 'wall_repost', 1), (3, 'wall_video', 1);

INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(4, 'clips_share', 1), (4, 'events_participate', 1), (4, 'feedback_like', 1), (4, 'feedback_post', 1), (4, 'friends_accept', 1), (4, 'friends_request', 1), (4, 'guestbook_post', 1), (4, 'links_share', 1), (4, 'members_list_view', 1), (4, 'members_profiles_view', 1), (4, 'newsletter', 1), (4, 'profile_customize', 1), (4, 'profile_questions_answer', 1), (4, 'profile_questions_ask', 1), (4, 'quiz_play', 1), (4, 'shoutbox_post', 1), (4, 'squad_create', 1), (4, 'squad_join', 1), (4, 'squad_search_post', 1), (4, 'wall_comment', 1), (4, 'wall_comment_like', 1), (4, 'wall_delete_own', 1), (4, 'wall_like', 1), (4, 'wall_post', 1), (4, 'wall_repost', 1), (4, 'wall_video', 1);

INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(5, 'newsletter', 1), (5, 'quiz_play', 1);

-- Bestehende Mitglieder auf Gruppen mappen (role -> Gruppe).
UPDATE members SET group_id = CASE role WHEN 'admin' THEN 1 WHEN 'moderator' THEN 2 ELSE 4 END WHERE group_id IS NULL;

-- Wall-Kommentare + Benachrichtigungen (v6.3) + Bild-Upload (image_path).
ALTER TABLE wall_posts ADD COLUMN IF NOT EXISTS image_path VARCHAR(500) NOT NULL DEFAULT '' AFTER video_url;
CREATE TABLE IF NOT EXISTS wall_comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  post_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  content VARCHAR(500) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_post (post_id),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wall_comment_likes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  comment_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_comment_member (comment_id, member_id),
  INDEX idx_comment (comment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  type ENUM('friend_request', 'friend_accepted', 'wall_like', 'wall_repost', 'wall_comment', 'comment_like', 'profile_answer', 'feedback_status') NOT NULL DEFAULT 'wall_like',
  actor_member_id INT UNSIGNED NULL DEFAULT NULL,
  related_id INT UNSIGNED NULL DEFAULT NULL,
  message VARCHAR(255) NOT NULL DEFAULT '',
  link VARCHAR(500) NOT NULL DEFAULT '',
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_unread (member_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO settings (`key`, `value`) VALUES ('link_mode', 'block')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '6.3')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
