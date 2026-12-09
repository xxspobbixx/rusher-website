-- rusher-website v3 — Migration von v2 auf v3
-- Nur für bestehende v2-Datenbanken: legt nur die neuen v3-Tabellen an
-- und ergänzt die Gästebuch-Spalte member_id. Vorhandene Daten
-- (Projekte, Artikel, Gästebuch, Einstellungen usw.) bleiben erhalten.
-- Import: mysql -u root -p rusher_website < migrate-v2-to-v3.sql
-- Danach: die v3-Dateien über die v2-Dateien kopieren (admin/, includes/,
-- neue Frontend-Seiten, assets/).

USE rusher_website;

-- v3: Mitglieder (getrennt von der Admin-Tabelle `users`!)
-- role: member / moderator / admin (Mitglieder-Rolle, kein Admin-Panel-Zugang)
-- status: active / banned (gesperrt = kein Login, Profil nicht sichtbar)
-- is_public: 0 = Profil versteckt (nur der Inhaber sieht es)
-- profile_views: Zähler für Profilbesucher (nur Zahl, kein Tracking)
CREATE TABLE IF NOT EXISTS members (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(20) NOT NULL UNIQUE,
  email VARCHAR(255) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  display_name VARCHAR(50) NOT NULL,
  bio VARCHAR(500) NOT NULL DEFAULT '',
  favorite_game VARCHAR(100) NOT NULL DEFAULT '',
  avatar_url VARCHAR(500) NOT NULL DEFAULT '',
  twitch_url VARCHAR(500) NOT NULL DEFAULT '',
  youtube_url VARCHAR(500) NOT NULL DEFAULT '',
  discord_url VARCHAR(500) NOT NULL DEFAULT '',
  github_url VARCHAR(500) NOT NULL DEFAULT '',
  role ENUM('member', 'moderator', 'admin') NOT NULL DEFAULT 'member',
  status ENUM('active', 'banned') NOT NULL DEFAULT 'active',
  is_public TINYINT(1) NOT NULL DEFAULT 1,
  profile_views INT UNSIGNED NOT NULL DEFAULT 0,
  last_login DATETIME NULL DEFAULT NULL,
  last_activity DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v3: Favoriten / Merkliste (Artikel + Projekte)
CREATE TABLE IF NOT EXISTS member_favorites (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  item_type ENUM('artikel', 'projekt') NOT NULL,
  item_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_member_item (member_id, item_type, item_id),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v3: Passwort-Reset-Tokens (nur SHA-256-Hash des Tokens, nie das Token selbst)
-- Ablauf: 1 Stunde. Nach erfolgreichem Reset wird der Token gelöscht.
CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  token_hash VARCHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_hash (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v3: Gästebuch mit Mitglied verknüpfen (NULL = Gast-Eintrag)
ALTER TABLE guestbook ADD COLUMN IF NOT EXISTS member_id INT UNSIGNED NULL DEFAULT NULL AFTER message;
ALTER TABLE guestbook ADD INDEX IF NOT EXISTS idx_member (member_id);

-- Optional: Demo-Mitglieder anlegen (alle Passwort: demo12345 — bitte nach dem
-- Testen ändern/löschen!). Wenn die v3-Seeds aus database.sql schon laufen,
-- diesen Block weglassen, sonst gibt es doppelte E-Mails/Benutzernamen.
-- Zum Aktivieren die Kommentarzeichen der folgenden Zeilen entfernen:
-- INSERT INTO members (username, email, password_hash, display_name, bio, favorite_game, role, created_at) VALUES
-- ('pixelpal', 'pixelpal@beispiel.de', '$2y$10$dCIvA1tcMOmRsqe.7f2DPOJuLWNP8hGbnRvPlVv92hauOhFQlsAQ.', 'PixelPal', 'Co-Streamer und Shooter-Fan.', 'Shooter & Co-op', 'moderator', '2026-12-01 10:00:00'),
-- ('codekatze', 'codekatze@beispiel.de', '$2y$10$dCIvA1tcMOmRsqe.7f2DPOJuLWNP8hGbnRvPlVv92hauOhFQlsAQ.', 'CodeKatze', 'Bot-Entwicklerin und Indie-Games-Fan.', 'Indie-Games', 'member', '2026-12-03 14:30:00'),
-- ('nachtfalke', 'nachtfalke@beispiel.de', '$2y$10$dCIvA1tcMOmRsqe.7f2DPOJuLWNP8hGbnRvPlVv92hauOhFQlsAQ.', 'NachtFalke', 'Zockt am liebsten nachts.', 'Co-op', 'member', '2026-12-05 21:15:00'),
-- ('streamqueen', 'streamqueen@beispiel.de', '$2y$10$dCIvA1tcMOmRsqe.7f2DPOJuLWNP8hGbnRvPlVv92hauOhFQlsAQ.', 'StreamQueen', 'Streamt selbst und schaut gerne vorbei.', 'Alles', 'member', '2026-12-07 18:00:00')
-- ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash);
