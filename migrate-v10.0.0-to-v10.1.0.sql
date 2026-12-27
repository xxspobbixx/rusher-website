-- v10.0.0 -> v10.1.0: Ausfuehrliche Profil-Einstellungen.
-- Idempotent, Version zuletzt. Mitglied-Inhalte bleiben hinter Login.
CREATE TABLE IF NOT EXISTS member_settings (member_id INT UNSIGNED PRIMARY KEY, settings_json LONGTEXT NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS member_profile_details (member_id INT UNSIGNED PRIMARY KEY, location VARCHAR(120) NOT NULL DEFAULT '', website_url VARCHAR(500) NOT NULL DEFAULT '', birthday DATE NULL, gender VARCHAR(60) NOT NULL DEFAULT '', pronouns VARCHAR(60) NOT NULL DEFAULT '', interests VARCHAR(500) NOT NULL DEFAULT '', platforms VARCHAR(255) NOT NULL DEFAULT '', kick_url VARCHAR(500) NOT NULL DEFAULT '', updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS member_mutes (muter_id INT UNSIGNED NOT NULL, muted_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(muter_id,muted_id), INDEX idx_muted(muted_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS member_tag_reviews (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, actor_id INT UNSIGNED NOT NULL, kind ENUM('tag','mention') NOT NULL, context VARCHAR(80) NOT NULL DEFAULT '', related_id INT UNSIGNED NOT NULL DEFAULT 0, excerpt VARCHAR(255) NOT NULL DEFAULT '', status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, decided_at DATETIME NULL, INDEX idx_tag_member(member_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS member_username_history (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, old_username VARCHAR(20) NOT NULL, new_username VARCHAR(20) NOT NULL, changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_username_member(member_id,changed_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE member_notify_prefs ADD COLUMN IF NOT EXISTS email_enabled TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE member_notify_prefs ADD COLUMN IF NOT EXISTS push_enabled TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE wall_posts ADD COLUMN IF NOT EXISTS audience ENUM('members','friends','only_me') NOT NULL DEFAULT 'members';
ALTER TABLE members MODIFY status ENUM('active','banned','deactivated') NOT NULL DEFAULT 'active';
INSERT INTO menu_items (item_key,label,url,icon,menu_group,visibility,sort_order,enabled)
SELECT 'einstellungen','Einstellungen','einstellungen.php','⚙️','mein-bereich','members',91,1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE item_key='einstellungen');
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review','chat_mention','moderation_warning','shop_gift','gallery_like','gallery_comment','forum_mention','forum_group_mention','group_invite','group_request','group_post','group_comment','group_role','follow','story_reaction','system') NOT NULL DEFAULT 'wall_like';
ALTER TABLE notifications ADD COLUMN IF NOT EXISTS bell_visible TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE notifications ADD COLUMN IF NOT EXISTS email_dispatched_at DATETIME NULL DEFAULT NULL;
ALTER TABLE notifications ADD COLUMN IF NOT EXISTS push_dispatched_at DATETIME NULL DEFAULT NULL;
ALTER TABLE notifications ADD COLUMN IF NOT EXISTS email_wanted TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE notifications ADD COLUMN IF NOT EXISTS push_wanted TINYINT(1) NOT NULL DEFAULT 0;
INSERT INTO settings (`key`,`value`) VALUES ('notify_email_owner','plugin_if_active'),('notify_push_owner','plugin_if_active') ON DUPLICATE KEY UPDATE `value`=VALUES(`value`);
INSERT INTO changelog (title,`text`,version,`public`,created_at)
SELECT 'v10.1.0 — Ausfuehrliche Profil-Einstellungen','Neues Einstellungszentrum mit Profilfeldern, verbundenen Konten, granularer Privatsphaere, Blockieren/Stummschalten, Markierungspruefung, Benachrichtigungen pro Typ und Kanal, Sicherheit, Darstellung, Medien, Beitrags-Standards, Datenexport, Deaktivierung und Konto-Anonymisierung. 162 Tabellen.','10.1.0',1,NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.1.0');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.1.0') ON DUPLICATE KEY UPDATE `value`='10.1.0';
