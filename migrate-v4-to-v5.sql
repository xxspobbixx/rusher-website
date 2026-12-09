-- rusher-website v5 — Migration von v4 auf v5
-- Nur für bestehende v4-Datenbanken: legt nur die neuen v5-Tabellen/Spalten
-- an und erweitert die Meldungs-Typen. Vorhandene Daten (Projekte, Artikel,
-- Mitglieder, Gästebuch, Wall gibt es noch nicht usw.) bleiben erhalten.
-- Import: mysql -u root -p rusher_website < migrate-v4-to-v5.sql
-- Danach: die v5-Dateien über die v4-Dateien kopieren (admin/, includes/,
-- neue Frontend-Seiten wall.php, feedback.php, clips.php, assets/).
-- Hinweis: v5 legt KEINE neuen Admin-Tabellen an — das Admin-Panel wurde
-- nur neu gestaltet (Layout/CSS/JS), die Daten bleiben wie in v4.

USE rusher_website;

-- v5: Wall / Pinnwand (nur eingeloggte Mitglieder, Text max. 500 Zeichen,
-- optional Bild-URL, kein Upload). repost_of = Repost eines anderen Beitrags.
CREATE TABLE IF NOT EXISTS wall_posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  content VARCHAR(500) NOT NULL DEFAULT '',
  image_url VARCHAR(500) NOT NULL DEFAULT '',
  repost_of INT UNSIGNED NULL DEFAULT NULL,
  status ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_repost (repost_of),
  INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v5: Wall-Likes (ein Like je Mitglied und Beitrag).
CREATE TABLE IF NOT EXISTS wall_likes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  post_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_post_member (post_id, member_id),
  INDEX idx_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v5: Wall-Reposts (ein Repost je Mitglied und Beitrag; der Feed-Eintrag
-- selbst ist eine Zeile in wall_posts mit repost_of).
CREATE TABLE IF NOT EXISTS wall_reposts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  post_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_post_member (post_id, member_id),
  INDEX idx_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v5: Feedback-Board (Ideen/Feedback, Status setzt der Admin).
CREATE TABLE IF NOT EXISTS feedback_posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  content TEXT NOT NULL,
  status ENUM('open', 'in_progress', 'done', 'declined') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_status (status),
  INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v5: Feedback-Likes (ein Like je Mitglied und Feedback).
CREATE TABLE IF NOT EXISTS feedback_likes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  feedback_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_feedback_member (feedback_id, member_id),
  INDEX idx_feedback (feedback_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v5: Profil-AMA (Fragen an ein Mitglied, beantwortet vom Profil-Inhaber).
CREATE TABLE IF NOT EXISTS profile_questions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  profile_member_id INT UNSIGNED NOT NULL,
  asker_member_id INT UNSIGNED NOT NULL,
  question VARCHAR(500) NOT NULL,
  answer TEXT NULL,
  status ENUM('open', 'answered', 'hidden') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  answered_at DATETIME NULL DEFAULT NULL,
  INDEX idx_profile (profile_member_id),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v5: Profilbesucher (ein Eintrag je Besucher + Profil).
CREATE TABLE IF NOT EXISTS profile_visitors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  profile_member_id INT UNSIGNED NOT NULL,
  visitor_member_id INT UNSIGNED NOT NULL,
  visited_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_profile_visitor (profile_member_id, visitor_member_id),
  INDEX idx_profile (profile_member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v5: Clips-Feed (nur Link-Liste, kein Upload).
CREATE TABLE IF NOT EXISTS clips (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  url VARCHAR(500) NOT NULL,
  platform VARCHAR(50) NOT NULL DEFAULT '',
  visible TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v5: Meldungen auch für Wall-Beiträge, Feedback und AMA-Fragen.
ALTER TABLE reports MODIFY target_type ENUM('profil', 'gaestebuch', 'wall', 'feedback', 'frage') NOT NULL;

-- v5: Versions-Einstellung (Admin-Dashboard zeigt sie an).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '5')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
