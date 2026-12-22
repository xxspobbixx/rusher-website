-- v8.3.0 Clips TikTok-Style + Video-Stories: Schema, Changelog, Version zuletzt.
-- v8.3.0: Clips TikTok-Style + Video-Stories + Wall-Verknüpfung.
ALTER TABLE clips ADD COLUMN IF NOT EXISTS caption VARCHAR(500) NOT NULL DEFAULT '' AFTER title;
ALTER TABLE clips ADD COLUMN IF NOT EXISTS hashtags VARCHAR(500) NOT NULL DEFAULT '' AFTER caption;
ALTER TABLE clips ADD COLUMN IF NOT EXISTS game VARCHAR(80) NOT NULL DEFAULT '' AFTER hashtags;
ALTER TABLE clips ADD COLUMN IF NOT EXISTS cover_path VARCHAR(500) NOT NULL DEFAULT '' AFTER file_path;
ALTER TABLE clips ADD COLUMN IF NOT EXISTS duration INT UNSIGNED NOT NULL DEFAULT 0 AFTER cover_path;
ALTER TABLE clips ADD COLUMN IF NOT EXISTS visibility ENUM('members','public') NOT NULL DEFAULT 'members' AFTER duration;
ALTER TABLE clips ADD COLUMN IF NOT EXISTS wall_post_id INT UNSIGNED NULL DEFAULT NULL AFTER visibility;
ALTER TABLE wall_posts ADD COLUMN IF NOT EXISTS clip_id INT UNSIGNED NULL DEFAULT NULL AFTER repost_of;
ALTER TABLE wall_stories ADD COLUMN IF NOT EXISTS media_path VARCHAR(500) NOT NULL DEFAULT '' AFTER image_path;
ALTER TABLE wall_stories ADD COLUMN IF NOT EXISTS media_type ENUM('text','image','video') NOT NULL DEFAULT 'text' AFTER media_path;
ALTER TABLE wall_stories ADD COLUMN IF NOT EXISTS duration INT UNSIGNED NOT NULL DEFAULT 0 AFTER media_type;
CREATE TABLE IF NOT EXISTS member_follows (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  follower_id INT UNSIGNED NOT NULL,
  followed_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_follow_pair (follower_id, followed_id),
  INDEX idx_followed (followed_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS clip_saves (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clip_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_clip_save (clip_id, member_id),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS clip_views (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clip_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_clip_view (clip_id, member_id),
  INDEX idx_clip (clip_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS clip_comment_likes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  comment_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_comment_like (comment_id, member_id),
  INDEX idx_comment (comment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS story_views (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  story_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_story_view (story_id, member_id),
  INDEX idx_story (story_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS story_reactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  story_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  emoji VARCHAR(16) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_story_reaction (story_id, member_id),
  INDEX idx_story (story_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE reports MODIFY target_type ENUM('profil','gaestebuch','wall','feedback','frage','forum_thema','forum_antwort','gruppe','nachricht','chat_nachricht','apk','clip') NOT NULL;

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.3.0 — Clips im TikTok-Style + Video-Stories', 'Neuer Clips-Feed im Vollbild: Autoplay stumm, Tippen für Pause/Ton, Doppel-Tipp für Like, Fortschrittsbalken, unscharfer Hintergrund statt schwarzer Balken, Aktionen rechts (Folgen, Like, Kommentare, Repost auf die Wall, Merken, Teilen, Melden), Tabs Für dich/Folge ich/Neu, Suche und Hashtags, Upload mit Vorschau, Cover und Fortschritt (MP4/WebM/MOV bis 100 MB). Neue Clips erscheinen auf Wunsch auch als schöne Vorschau-Karte auf der Wall. Stories unterstützen jetzt Videos mit Viewer, Fortschritts-Segmenten, Reaktionen und Antwort per Chat. 6 neue Tabellen (128 gesamt).', '8.3.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.3.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.3.0')
  ON DUPLICATE KEY UPDATE `value` = '8.3.0';
-- v8.3.1 Meldungen verbessert: Melde-Grund-Kategorien (wie Facebook/Reels),
-- Ziel-Vorschau + direkte Aktionen im Admin-Panel, Verwarnungen.
ALTER TABLE reports ADD COLUMN IF NOT EXISTS reason_category VARCHAR(40) NOT NULL DEFAULT '' AFTER target_kind;
ALTER TABLE reports ADD INDEX IF NOT EXISTS idx_reason_category (reason_category, status);
ALTER TABLE chat_reports ADD COLUMN IF NOT EXISTS reason_category VARCHAR(40) NOT NULL DEFAULT '' AFTER reason;
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review','chat_mention','moderation_warning') NOT NULL DEFAULT 'wall_like';

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.3.1 — Meldungen verbessert', 'Melden wie bei Facebook/Reels: standardisierte Gründe (Spam, Betrug/Scam, Hassrede/Diskriminierung, Belästigung/Mobbing, Gewalt, Nacktheit/sexuelle Inhalte, Falschinformationen, Urheberrechtsverletzung, Gefährliche Inhalte/Selbstverletzung, Illegale Inhalte, Sonstiges) plus optionale Details — auf der Melden-Seite, bei Clips und im Chat. Im Admin-Panel zeigen Meldungen jetzt eine Vorschau des gemeldeten Inhalts mit Autor, Kategorie und Ansehen-Link, dazu direkte Aktionen: Ausblenden/Einblenden, Inhalt löschen, Mitglied verwarnen oder sperren, Geprüft/Ablehnen. Filter nach Typ, Status und Melde-Grund mit Zählern, Suche und mobile Karten statt breiter Tabelle.', '8.3.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.3.1');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.3.1')
  ON DUPLICATE KEY UPDATE `value` = '8.3.1';
