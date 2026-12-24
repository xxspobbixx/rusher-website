-- v9.1.0 -> v9.2.0: Forum groß ausgebaut (18 Funktionen) + Anpinnen
-- sichtbar + Archiv nur für Admin/Mod. Idempotent, Version zuletzt.
ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS is_pinned TINYINT(1) NOT NULL DEFAULT 0 AFTER status;
ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS prefix_id INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS topic_type VARCHAR(20) NOT NULL DEFAULT 'diskussion';
ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS merged_into_id INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS approval_status ENUM('approved','pending','rejected') NOT NULL DEFAULT 'approved';
ALTER TABLE forum_posts ADD COLUMN IF NOT EXISTS approval_status ENUM('approved','pending','rejected') NOT NULL DEFAULT 'approved';
ALTER TABLE members ADD COLUMN IF NOT EXISTS forum_posting_banned_until DATETIME NULL DEFAULT NULL;

-- 13: Präfixe (Hilfe/Bug/Idee/Ankündigung, Admin-CRUD)
CREATE TABLE IF NOT EXISTS forum_prefixes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL UNIQUE,
  color VARCHAR(7) NOT NULL DEFAULT '#7C3AED',
  sort_order INT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO forum_prefixes (name, color, sort_order) VALUES
  ('Hilfe', '#2563EB', 1), ('Bug', '#DC2626', 2),
  ('Idee', '#F59E0B', 3), ('Ankündigung', '#7C3AED', 4);

-- 2: Umfragen in Themen
CREATE TABLE IF NOT EXISTS forum_topic_polls (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  topic_id INT UNSIGNED NOT NULL UNIQUE,
  question VARCHAR(200) NOT NULL,
  options TEXT NOT NULL,
  multiple_choice TINYINT(1) NOT NULL DEFAULT 0,
  ends_at DATETIME NULL DEFAULT NULL,
  closed TINYINT(1) NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS forum_poll_votes (
  poll_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  option_index INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (poll_id, member_id, option_index)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3: Beitrags-Bearbeitungsverlauf
CREATE TABLE IF NOT EXISTS forum_post_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  post_id INT UNSIGNED NOT NULL,
  topic_id INT UNSIGNED NOT NULL,
  editor_id INT UNSIGNED NOT NULL DEFAULT 0,
  old_content TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5: Entwürfe (Autosave)
CREATE TABLE IF NOT EXISTS forum_drafts (
  member_id INT UNSIGNED NOT NULL,
  draft_key VARCHAR(100) NOT NULL,
  title VARCHAR(150) NOT NULL DEFAULT '',
  content TEXT NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, draft_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 11: Verwarnungen (Posting-Sperre steht in members)
CREATE TABLE IF NOT EXISTS forum_warnings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  issued_by INT UNSIGNED NOT NULL DEFAULT 0,
  reason VARCHAR(500) NOT NULL DEFAULT '',
  points INT NOT NULL DEFAULT 1,
  expires_at DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 12: Kategorie-Berechtigungen je Gruppe/Team (Squad)/Mitglied
CREATE TABLE IF NOT EXISTS forum_category_permissions (
  category_id INT UNSIGNED NOT NULL,
  subject_type ENUM('group','squad','member') NOT NULL,
  subject_id INT UNSIGNED NOT NULL,
  can_read TINYINT(1) NOT NULL DEFAULT 0,
  can_post TINYINT(1) NOT NULL DEFAULT 0,
  can_create TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (category_id, subject_type, subject_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10: Moderations-Warteschlange Einstellungen (Standard AUS)
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('forum_mod_queue_topics', '0'),
  ('forum_mod_queue_posts', '0'),
  ('forum_mod_queue_new_members_days', '0');

-- Hilfe-/Info-Themen (IDs 2–11) direkt anpinnen, nur bei exaktem Titel.
UPDATE forum_topics SET is_pinned = 1
WHERE status <> 'hidden' AND deleted_at IS NULL AND (
     (id = 2  AND title = 'Willkommen im Hilfe & Support – so bekommst du schnell Hilfe')
  OR (id = 3  AND title = 'Account & Login: Passwort vergessen, E-Mail-Bestätigung und 2FA')
  OR (id = 4  AND title = 'Profil, Galerie und Badges richtig nutzen')
  OR (id = 5  AND title = 'Chat, Wall und Clips: Funktionen und Regeln')
  OR (id = 6  AND title = 'Punkte, Shop, Inventar und Glücksrad erklärt')
  OR (id = 7  AND title = 'Probleme melden: Meldungen, Support-Tickets und Kontakt')
  OR (id = 8  AND title = 'Community-Regeln und freundlicher Umgang')
  OR (id = 9  AND title = 'So sammelst du Punkte und steigst im Level auf')
  OR (id = 10 AND title = 'Minecraft-Server und Discord: So machst du mit')
  OR (id = 11 AND title = 'Sicherheitstipps: Starkes Passwort, 2FA und keine Zugangsdaten teilen')
);

-- Benachrichtigungstyp fuer @Erwaehnungen (volle ENUM-Liste, nie kuerzen).
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review','chat_mention','moderation_warning','shop_gift','gallery_like','gallery_comment','forum_mention') NOT NULL DEFAULT 'wall_like';

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.2.0 — Forum: 18 neue Funktionen + Anpinnen + Archiv nur für Admin/Mod', 'Anpinnen überall sichtbar (Checkbox beim Erstellen, Knopf auf Themen-Seite und in der Kategorie-Liste, Filter Angepinnt, Hilfe-Themen angepinnt). Archivierte Themen sehen nur noch Admins/Moderatoren. Neu: Themen zusammenführen und Beiträge abtrennen, Umfragen in Themen, Bearbeitungsverlauf, @Erwähnungen mit Autocomplete und Benachrichtigung, Entwürfe mit Autosave, Code-Blöcke mit Syntax-Highlighting und Kopieren, Spoiler/Tabellen/Zitat-Boxen mit Editor-Leiste, Frage-/Antwort-Labels mit Gelöst, Moderations-Warteschlange für neue Themen/Beiträge, Verwarnungen und Posting-Sperre, Kategorie-Berechtigungen je Gruppe/Team/Mitglied, Präfixe Hilfe/Bug/Idee/Ankündigung mit Farben (Admin-CRUD), ähnliche Themen, Teilen-Link mit QR-Code, alles als gelesen markieren, Top-Themen und aktivste Mitglieder der Woche, Forum-Statistik im Admin-Panel.', '9.2.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.2.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.2.0')
  ON DUPLICATE KEY UPDATE `value` = '9.2.0';
