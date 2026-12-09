-- rusher-website v4 — Migration von v3 auf v4
-- Nur für bestehende v3-Datenbanken: legt nur die neuen v4-Tabellen/Spalten
-- an und setzt die neuen Privatsphäre-Einstellungen (Standard: nur eingeloggt).
-- Vorhandene Daten (Projekte, Artikel, Mitglieder, Gästebuch usw.) bleiben erhalten.
-- Import: mysql -u root -p rusher_website < migrate-v3-to-v4.sql
-- Danach: die v4-Dateien über die v3-Dateien kopieren (admin/, includes/,
-- neue Frontend-Seiten, assets/).

USE rusher_website;

-- v4: Privatsphäre-Schalter (Standard 0 = nur eingeloggt)
INSERT INTO settings (`key`, `value`) VALUES
('members_public', '0'),
('guestbook_public', '0'),
('squad_public', '0'),
('show_new_members_home', '0')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

-- v4: Mitglieder — Sichtbarkeit, Profil-Anpassung, Unsichtbar-Modus, Punkte
-- (IF NOT EXISTS gibt es für Spalten erst ab MySQL 8.0.?? / MariaDB 10.?? —
-- die ADD COLUMN ... IF NOT EXISTS-Syntax unten läuft auf MariaDB 10.2+
-- und MySQL 8.0.29+. Auf älteren MySQL-Versionen die Zeilen einzeln ohne
-- "IF NOT EXISTS" ausführen, falls die Spalte noch fehlt.)
ALTER TABLE members ADD COLUMN IF NOT EXISTS profile_visibility ENUM('members', 'friends', 'private') NOT NULL DEFAULT 'members' AFTER is_public;
ALTER TABLE members ADD COLUMN IF NOT EXISTS cover_color VARCHAR(7) NOT NULL DEFAULT '' AFTER profile_visibility;
ALTER TABLE members ADD COLUMN IF NOT EXISTS profile_title VARCHAR(50) NOT NULL DEFAULT '' AFTER cover_color;
ALTER TABLE members ADD COLUMN IF NOT EXISTS frame_style ENUM('none', 'gold', 'neon', 'minimal') NOT NULL DEFAULT 'none' AFTER profile_title;
ALTER TABLE members ADD COLUMN IF NOT EXISTS invisible_mode TINYINT(1) NOT NULL DEFAULT 0 AFTER frame_style;
ALTER TABLE members ADD COLUMN IF NOT EXISTS points INT NOT NULL DEFAULT 0 AFTER invisible_mode;

-- Bestehende Mitglieder: is_public = 0 (versteckt) -> profile_visibility = 'private',
-- sonst 'members'. Damit ändert die Migration kein bestehendes Profil.
UPDATE members SET profile_visibility = 'private' WHERE is_public = 0;
UPDATE members SET profile_visibility = 'members' WHERE is_public = 1 AND (profile_visibility IS NULL OR profile_visibility = 'members');
-- Startpunkte für bestehende Mitglieder (wie eine Registrierung = +10).
UPDATE members SET points = 10 WHERE points = 0;

-- v4: Freunde
CREATE TABLE IF NOT EXISTS friends (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  requester_id INT UNSIGNED NOT NULL,
  addressee_id INT UNSIGNED NOT NULL,
  status ENUM('pending', 'accepted') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_friend_pair (requester_id, addressee_id),
  INDEX idx_addressee (addressee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v4: Blockierungen
CREATE TABLE IF NOT EXISTS blocks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blocker_id INT UNSIGNED NOT NULL,
  blocked_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_block_pair (blocker_id, blocked_id),
  INDEX idx_blocked (blocked_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v4: Meldungen
CREATE TABLE IF NOT EXISTS reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reporter_id INT UNSIGNED NOT NULL,
  target_type ENUM('profil', 'gaestebuch') NOT NULL,
  target_id INT UNSIGNED NOT NULL,
  reason VARCHAR(500) NOT NULL,
  status ENUM('open', 'reviewed', 'dismissed') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v4: Shoutbox
CREATE TABLE IF NOT EXISTS shoutbox (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  message VARCHAR(200) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v4: Punkte-Log
CREATE TABLE IF NOT EXISTS points_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  action VARCHAR(50) NOT NULL,
  points INT NOT NULL,
  ref_key VARCHAR(100) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_ref (ref_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v4: Squad-Suche
CREATE TABLE IF NOT EXISTS squad_search (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  game VARCHAR(100) NOT NULL,
  mode ENUM('ranked', 'casual') NOT NULL DEFAULT 'casual',
  note VARCHAR(200) NOT NULL DEFAULT '',
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v4: Konkrete Links statt Startseiten (Live-Prüfung): GitHub-Profil und
-- Twitch-Kanal Rusher2510_ statt allgemeiner Startseiten.
UPDATE settings SET `value` = 'https://github.com/rusher2510' WHERE `key` = 'github_url' AND `value` IN ('https://github.com/', 'https://github.com');
UPDATE settings SET `value` = 'https://www.twitch.tv/Rusher2510_' WHERE `key` = 'twitch_url' AND `value` IN ('https://www.twitch.tv/', 'https://www.twitch.tv');
UPDATE links SET url = 'https://github.com/rusher2510' WHERE title = 'GitHub' AND url IN ('https://github.com/', 'https://github.com');
UPDATE links SET url = 'https://www.twitch.tv/Rusher2510_' WHERE title = 'Twitch' AND url IN ('https://www.twitch.tv/', 'https://www.twitch.tv');
UPDATE projects SET url = 'https://github.com/rusher2510' WHERE url IN ('https://github.com/', 'https://github.com');
