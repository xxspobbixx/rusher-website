-- rusher-website v8.1.1 — Datenbank (MySQL / MariaDB), 118 Tabellen
-- Neuinstallation: NICHT von Hand importieren — der Installer
-- (install/) liest diese Datei selbst ein und legt alle Tabellen
-- in der eingetragenen Datenbank an. Diese Datei muss nur
-- vollständig im Hauptordner der Seite liegen.
-- Datenbank: rusher_website (alle v1/v2/v3/v4-Tabellen + neue v5-Tabellen:
-- wall_posts, wall_likes, wall_reposts, feedback_posts, feedback_likes,
-- profile_questions, profile_visitors, clips)
-- Update von v4: stattdessen migrate-v4-to-v5.sql importieren (legt nur die
-- neuen v5-Tabellen/Spalten an).

CREATE DATABASE IF NOT EXISTS rusher_website CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE rusher_website;

-- Benutzer (Admin-Login)
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  -- v6.4: 2FA (TOTP) — Secret (Base32), aktiviert?, Backup-Codes (JSON mit
  -- password_hash je Code, nur einmal verwendbar).
  totp_secret VARCHAR(64) NULL DEFAULT NULL,
  totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
  totp_backup_codes TEXT NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.4: 2FA-Spalten für bestehende DBs (Repair-Modus / Migration).
ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_secret VARCHAR(64) NULL DEFAULT NULL AFTER password_hash;
ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER totp_secret;
ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_backup_codes TEXT NULL DEFAULT NULL AFTER totp_enabled;

-- Einstellungen (Seitentitel, Hero, Über-mich, URLs, SEO)
CREATE TABLE IF NOT EXISTS settings (
  `key` VARCHAR(100) NOT NULL PRIMARY KEY,
  `value` TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Projekte
CREATE TABLE IF NOT EXISTS projects (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  category VARCHAR(100) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  tags VARCHAR(255) NOT NULL DEFAULT '',
  url VARCHAR(500) NOT NULL DEFAULT '',
  visible TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Eigene News-Beiträge
CREATE TABLE IF NOT EXISTS news_posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  excerpt VARCHAR(500) NOT NULL DEFAULT '',
  content TEXT NOT NULL,
  published_at DATETIME NOT NULL,
  visible TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- RSS-/Atom-Feeds
CREATE TABLE IF NOT EXISTS rss_feeds (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  url VARCHAR(500) NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Links (stream / social / skill)
CREATE TABLE IF NOT EXISTS links (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  url VARCHAR(500) NOT NULL,
  `group` VARCHAR(50) NOT NULL DEFAULT 'social',
  visible TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v2: Artikel / Blog
CREATE TABLE IF NOT EXISTS articles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  slug VARCHAR(200) NOT NULL UNIQUE,
  category VARCHAR(100) NOT NULL DEFAULT '',
  excerpt VARCHAR(500) NOT NULL DEFAULT '',
  content TEXT NOT NULL,
  visible TINYINT(1) NOT NULL DEFAULT 1,
  published_at DATETIME NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v2: Quizfragen (correct = 1..4 für Antwort A..D)
CREATE TABLE IF NOT EXISTS quiz_questions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question TEXT NOT NULL,
  answer_a VARCHAR(255) NOT NULL,
  answer_b VARCHAR(255) NOT NULL,
  answer_c VARCHAR(255) NOT NULL,
  answer_d VARCHAR(255) NOT NULL,
  correct TINYINT NOT NULL DEFAULT 1,
  visible TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v2: Squad / Team
CREATE TABLE IF NOT EXISTS squad_members (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  role VARCHAR(100) NOT NULL DEFAULT '',
  game VARCHAR(100) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  url VARCHAR(500) NOT NULL DEFAULT '',
  visible TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v2: Gästebuch (approved = 0 bis Admin freigibt)
CREATE TABLE IF NOT EXISTS guestbook (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  message TEXT NOT NULL,
  approved TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v2: FAQ
CREATE TABLE IF NOT EXISTS faq (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question VARCHAR(255) NOT NULL,
  answer TEXT NOT NULL,
  visible TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v2: Events / Gewinnspiele (type = 'event' oder 'gewinnspiel')
CREATE TABLE IF NOT EXISTS events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  description TEXT NOT NULL,
  event_date DATETIME NOT NULL,
  location VARCHAR(200) NOT NULL DEFAULT '',
  type VARCHAR(50) NOT NULL DEFAULT 'event',
  visible TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v2: Gewinnspiel-Teilnahmen
CREATE TABLE IF NOT EXISTS giveaway_entries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_event (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v2: Stories für die Startseiten-Leiste
CREATE TABLE IF NOT EXISTS stories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  text VARCHAR(500) NOT NULL DEFAULT '',
  link VARCHAR(500) NOT NULL DEFAULT '',
  visible TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v2: Newsletter-Abonnenten
CREATE TABLE IF NOT EXISTS newsletter_subscribers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(255) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1,
  subscribed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed: Admin-User (Passwort: changeme123 — bitte sofort ändern!)
-- Der Hash unten ist ein bcrypt-Hash von "changeme123".
INSERT INTO users (username, password_hash) VALUES
('admin', '$2b$12$Toh6o/QiP3avPyss2TZKY.XXSM4D3cy/UVE9GGJ1fLrS.NJtKQJ.i')
ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash);

-- Seed: Einstellungen
INSERT INTO settings (`key`, `value`) VALUES
('site_title', 'rusher2510'),
('site_description', 'Gaming · Coding · Streaming — Persönliche Seite von rusher2510: Projekte, Artikel, Quiz, Squad, Events und News.'),
('hero_title', 'Hey, ich bin rusher2510.'),
('hero_text', 'Gamer aus Leidenschaft, Entwickler aus Neugier. Hier findest du mehr über mich, meine Projekte und meine Streams.'),
('about_text', 'Ich bin 31 Jahre alt und begeistere mich für Gaming, Technik und Softwareentwicklung. Ich baue Webseiten, Bots und Tools — von der Idee bis zum laufenden System. Schwerpunkte: Webentwicklung mit PHP, CSS und JavaScript, Automatisierung und Bots sowie Gaming, Community und Livestreams.'),
('github_url', 'https://github.com/xxspobbixx'),
('twitch_url', 'https://twitch.tv/rusher2510_'),
('youtube_url', 'https://m.youtube.com/channel/UCbnfWCsOZWsyabSiM5sQOsw'),
('discord_url', 'https://discord.gg/fq32Umpqvn'),
-- v4: Privatsphäre-Schalter (Standard 0 = nur eingeloggt, Gäste -> Login-Seite)
('members_public', '0'),
('guestbook_public', '0'),
('squad_public', '0'),
('show_new_members_home', '0')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

-- Seed: Projekte (Platzhalter-Kategorien ohne Link — echte Projekt-URLs
-- bitte im Admin unter Inhalte → Projekte eintragen. Vor v7.4.1 zeigten
-- alle drei auf die generische https://github.com/rusher2510, doppelt
-- zum GitHub-Link unter Inhalte → Links; das ist der im Live-Audit
-- 2026-12-10 gefundene doppelte GitHub-Eintrag. Live-Daten werden von
-- der Migration NICHT geändert — den doppelten Link dort bitte im Admin
-- selbst löschen/korrigieren.)
INSERT INTO projects (title, category, description, tags, url, visible, sort_order) VALUES
('Webprojekte', 'Webprojekte', 'Webseiten mit PHP, CSS und JavaScript — vom Portfolio bis zu kleinen Tools.', 'PHP, CSS, JavaScript', '', 1, 1),
('Bots & Automatisierung', 'Bots & Automatisierung', 'Bots und Automatisierungen für Community, Server und Alltag.', 'Node.js, Java', '', 1, 2),
('Desktop & Server', 'Desktop & Server', 'Tools und Server-Projekte auf Windows, Linux und mit Docker.', 'Windows, Linux, Docker', '', 1, 3);

-- Seed: News
INSERT INTO news_posts (title, excerpt, content, published_at, visible) VALUES
('Willkommen auf meiner neuen Seite', 'Die neue Seite ist da: Projekte, Streams und News an einem Ort.', 'Die Seite läuft jetzt auf PHP und MySQL. Projekte, News und Links pflege ich ab sofort über das Admin-Panel.', '2026-12-09 00:00:00', 1),
('Neue Projekte in Arbeit', 'Aktuell arbeite ich an neuen Web-Tools und Bots.', 'Mehr dazu, sobald die ersten Versionen fertig sind — schau regelmäßig bei den Projekten vorbei.', '2026-12-08 00:00:00', 1);

-- Seed: RSS-Feeds (Beispiele — im Admin-Panel anpassbar)
INSERT INTO rss_feeds (title, url, active, sort_order) VALUES
('Heise online', 'https://www.heise.de/rss/heise.rdf', 1, 1),
('Golem.de', 'https://rss.golem.de/rss.php?feed=ATOM1.0', 1, 2);

-- Seed: Links
INSERT INTO links (title, url, `group`, visible, sort_order) VALUES
('Twitch', 'https://twitch.tv/rusher2510_', 'stream', 1, 1),
('YouTube', 'https://m.youtube.com/channel/UCbnfWCsOZWsyabSiM5sQOsw', 'stream', 1, 2),
('GitHub', 'https://github.com/xxspobbixx', 'social', 1, 1),
('Discord', 'https://discord.gg/fq32Umpqvn', 'social', 1, 2),
('PHP', 'https://www.php.net/', 'skill', 1, 1),
('CSS', 'https://developer.mozilla.org/de/docs/Web/CSS', 'skill', 1, 2),
('JavaScript', 'https://developer.mozilla.org/de/docs/Web/JavaScript', 'skill', 1, 3);

-- Seed v2: Artikel
INSERT INTO articles (title, slug, category, excerpt, content, visible, published_at) VALUES
('Warum ich mit PHP, CSS und JavaScript baue', 'warum-ich-mit-php-css-und-javascript-baue', 'Coding', 'PHP, CSS und JS reichen für fast alles — schnell, direkt, ohne Framework-Overhead.', 'Für meine Seite brauche ich kein großes Framework. PHP rendert die Seiten serverseitig, MySQL liefert die Inhalte und ein bisschen JavaScript macht Filter, Menü und Theme-Umschalter. Das hält die Seite schnell, wartbar und gut verständlich — und ich kann jede Funktion genau so bauen, wie ich sie brauche.', 1, '2026-12-09 10:00:00'),
('Mein Setup: Zocken und Coden an einem Platz', 'mein-setup-zocken-und-coden', 'Gaming', 'Ein Schreibtisch für beides: Stream-Setup am Abend, Code-Editor am Tag.', 'Gaming und Coding teilen sich bei mir denselben Platz — und das ist gut so. Abends läuft der Stream, tagsüber entstehen an derselben Tastatur Webseiten, Bots und Tools. Wichtig ist mir: alles soll schnell starten, leise bleiben und im Zweifel auch mal ein ganzes Wochenende durchhalten.', 1, '2026-12-08 18:00:00'),
('Bots, die mir Arbeit abnehmen', 'bots-die-mir-arbeit-abnehmen', 'Coding', 'Kleine Helfer für Community, Server und wiederkehrende Abläufe.', 'Viele Aufgaben wiederholen sich: Willkommensnachrichten, Status-Updates, kleine Erinnerungen. Dafür schreibe ich Bots — klein, gezielt und nur für den einen Job. Der Trick ist nicht, alles zu automatisieren, sondern genau die Dinge, die sonst jeden Tag Zeit fressen.', 1, '2026-12-07 12:00:00');

-- Seed v2: Quizfragen
INSERT INTO quiz_questions (question, answer_a, answer_b, answer_c, answer_d, correct, visible, sort_order) VALUES
('Wofür steht die Abkürzung PHP?', 'Personal Home Page', 'PHP: Hypertext Preprocessor', 'Programming Hypertext Pages', 'Pretty Hypertext Processor', 2, 1, 1),
('Welches Spielgenre beschreibt „Battle Royale“ am besten?', 'Rundenbasierte Strategie', 'Letzter Überlebender auf einer schrumpfenden Karte', 'Rennspiel mit Power-ups', 'Kooperatives Bau-Spiel', 2, 1, 2),
('Was macht die CSS-Eigenschaft „display: flex“?', 'Sie blendet ein Element aus', 'Sie aktiviert das flexible Box-Layout', 'Sie lädt eine Schriftart', 'Sie speichert Daten im Browser', 2, 1, 3),
('Was bedeutet „GG“ im Gaming?', 'Good Game', 'Great Graphics', 'Go Gaming', 'Game Guide', 1, 1, 4),
('Welcher JavaScript-Befehl gibt Text in der Browser-Konsole aus?', 'echo("Hallo")', 'print("Hallo")', 'console.log("Hallo")', 'System.out.println("Hallo")', 3, 1, 5);

-- Seed v2: Squad
INSERT INTO squad_members (name, role, game, description, url, visible, sort_order) VALUES
('rusher2510', 'Gründer · Streamer · Entwickler', 'Alles', 'Spielt, coded und streamt — die Seite hier ist sein Zuhause im Netz.', 'https://forum.rusher2510.de/', 1, 1),
('PixelPal', 'Co-Streamer', 'Shooter & Co-op', 'Dabei, wenn es ernst wird: Callouts, Clutches und gute Laune im Stream.', '', 1, 2),
('CodeKatze', 'Bot-Entwicklerin', 'Indie-Games', 'Baut Bots und kleine Tools mit — und testet jedes neue Feature gnadenlos.', '', 1, 3);

-- Seed v2: Gästebuch (ein freigegebener, ein wartender Eintrag)
INSERT INTO guestbook (name, message, approved) VALUES
('GamerGruß', 'Coole Seite! Das Quiz hat Spaß gemacht — weiter so!', 1),
('Neugierig', 'Bin gespannt auf die nächsten Projekte. Bitte mehr Artikel über Bots!', 0);

-- Seed v2: FAQ
INSERT INTO faq (question, answer, visible, sort_order) VALUES
('Womit streamst du?', 'Aktuell mit einem PC-Setup und OBS. Die genauen Zeiten findest du auf der Streams-Seite.', 1, 1),
('Kann ich dich für ein Projekt anschreiben?', 'Ja, gerne — am besten über Discord oder GitHub. Beschreib kurz, worum es geht.', 1, 2),
('Womit ist diese Seite gebaut?', 'Nur mit PHP, MySQL, CSS und JavaScript — ohne Framework, ohne Baukasten. Alle Inhalte pflege ich über das eigene Admin-Panel.', 1, 3),
('Was ist das Quiz?', 'Ein kleines Wissensspiel mit Fragen aus der Datenbank — Gaming, PHP und Streaming. Neue Fragen kommen regelmäßig dazu.', 1, 4);

-- Seed v2: Events (ein Event + ein Gewinnspiel in der Zukunft, eins vergangen)
INSERT INTO events (title, description, event_date, location, type, visible) VALUES
('Community-Abend: Zocken & Quatschen', 'Offener Community-Abend im Stream: wir zocken zusammen, beantworten Fragen und schauen, was als Nächstes kommt.', '2026-12-19 19:00:00', 'Twitch', 'event', 1),
('Gewinnspiel: Gaming-Maus zu gewinnen', 'Mach mit und gewinne eine Gaming-Maus. Teilnahme über das Formular auf der Events-Seite — Name und E-Mail reichen.', '2026-12-24 23:59:00', 'Online', 'gewinnspiel', 1),
('Stream-Marathon', 'Langer Stream mit Community-Spielen und neuen Projekten im Blick.', '2026-12-05 18:00:00', 'Twitch', 'event', 1);

-- Seed v2: Stories
INSERT INTO stories (title, text, link, visible, sort_order) VALUES
('Neues Quiz live', '5 Fragen — schaffst du alle?', 'quiz.php', 1, 1),
('Gewinnspiel läuft', 'Gaming-Maus gewinnen!', 'events.php', 1, 2),
('Neuer Artikel', 'Warum PHP, CSS und JS reichen', 'artikel.php', 1, 3);

-- Seed v2: Newsletter (Beispiel — echte Anmeldungen laufen über das Formular)
INSERT INTO newsletter_subscribers (email, name, active) VALUES
('beispiel@beispiel.de', 'Beispiel-Abonnent', 1);

-- v3: Mitglieder (getrennt von der Admin-Tabelle `users`!)
-- role: member / moderator / admin (Mitglieder-Rolle, kein Admin-Panel-Zugang)
-- status: active / banned (gesperrt = kein Login, Profil nicht sichtbar)
-- is_public: 0 = Profil versteckt (nur der Inhaber sieht es)
-- profile_views: Zähler für Profilbesucher (nur Zahl, kein Tracking)
CREATE TABLE IF NOT EXISTS members (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(20) NOT NULL UNIQUE,
  email VARCHAR(255) NOT NULL UNIQUE,
  -- v7.6: E-Mail-Bestätigung (NULL = ausstehend, nur Registrierung
  -- schreibt NULL; Standard CURRENT_TIMESTAMP = Bestand/Demo/Admin
  -- automatisch bestätigt) + Willkommens-Ablauf (ausgeblendet/abgeschlossen).
  email_confirmed_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  welcome_dismissed_at DATETIME NULL DEFAULT NULL,
  welcome_completed_at DATETIME NULL DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  -- v6.4: 2FA (TOTP, optional für Mitglieder) — wie bei users.
  totp_secret VARCHAR(64) NULL DEFAULT NULL,
  totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
  totp_backup_codes TEXT NULL DEFAULT NULL,
  display_name VARCHAR(50) NOT NULL,
  bio VARCHAR(500) NOT NULL DEFAULT '',
  favorite_game VARCHAR(100) NOT NULL DEFAULT '',
  avatar_url VARCHAR(500) NOT NULL DEFAULT '',
  twitch_url VARCHAR(500) NOT NULL DEFAULT '',
  youtube_url VARCHAR(500) NOT NULL DEFAULT '',
  discord_url VARCHAR(500) NOT NULL DEFAULT '',
  github_url VARCHAR(500) NOT NULL DEFAULT '',
  role ENUM('member', 'moderator', 'admin') NOT NULL DEFAULT 'member',
  -- v6.3: Gruppe (member_groups) — group_id ist führend, role bleibt Fallback.
  group_id INT UNSIGNED NULL DEFAULT NULL,
  status ENUM('active', 'banned') NOT NULL DEFAULT 'active',
  -- v6.3: Account-Sperre — Grund, Datum, sperrender Admin (NULL = nicht gesperrt).
  banned_reason VARCHAR(255) NOT NULL DEFAULT '',
  banned_at DATETIME NULL DEFAULT NULL,
  banned_by_admin_id INT UNSIGNED NULL DEFAULT NULL,
  is_public TINYINT(1) NOT NULL DEFAULT 1,
  -- v4: profile_visibility members/friends/private (is_public = Legacy-Sync),
  -- cover_color (#rrggbb), profile_title, frame_style, invisible_mode, points
  profile_visibility ENUM('members', 'friends', 'private') NOT NULL DEFAULT 'members',
  cover_color VARCHAR(7) NOT NULL DEFAULT '',
  profile_title VARCHAR(50) NOT NULL DEFAULT '',
  frame_style ENUM('none', 'gold', 'neon', 'minimal') NOT NULL DEFAULT 'none',
  invisible_mode TINYINT(1) NOT NULL DEFAULT 0,
  points INT NOT NULL DEFAULT 0,
  profile_views INT UNSIGNED NOT NULL DEFAULT 0,
  last_login DATETIME NULL DEFAULT NULL,
  last_activity DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.4: 2FA-Spalten für bestehende DBs (Repair-Modus / Migration).
ALTER TABLE members ADD COLUMN IF NOT EXISTS totp_secret VARCHAR(64) NULL DEFAULT NULL AFTER password_hash;
ALTER TABLE members ADD COLUMN IF NOT EXISTS totp_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER totp_secret;
ALTER TABLE members ADD COLUMN IF NOT EXISTS totp_backup_codes TEXT NULL DEFAULT NULL AFTER totp_enabled;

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

-- Seed v3: Demo-Mitglieder — alle mit Passwort: demo12345 (bitte nach dem Testen ändern/löschen!)
-- Hash unten ist ein bcrypt-Hash von "demo12345".
INSERT INTO members (username, email, password_hash, display_name, bio, favorite_game, role, twitch_url, github_url, created_at) VALUES
('pixelpal', 'pixelpal@beispiel.de', '$2y$10$dCIvA1tcMOmRsqe.7f2DPOJuLWNP8hGbnRvPlVv92hauOhFQlsAQ.', 'PixelPal', 'Co-Streamer und Shooter-Fan. Dabei, wenn es ernst wird: Callouts, Clutches und gute Laune.', 'Shooter & Co-op', 'moderator', '', '', '2026-12-01 10:00:00'),
('codekatze', 'codekatze@beispiel.de', '$2y$10$dCIvA1tcMOmRsqe.7f2DPOJuLWNP8hGbnRvPlVv92hauOhFQlsAQ.', 'CodeKatze', 'Bot-Entwicklerin und Indie-Games-Fan. Baut Bots und kleine Tools — und testet jedes neue Feature gnadenlos.', 'Indie-Games', 'member', '', '', '2026-12-03 14:30:00'),
('nachtfalke', 'nachtfalke@beispiel.de', '$2y$10$dCIvA1tcMOmRsqe.7f2DPOJuLWNP8hGbnRvPlVv92hauOhFQlsAQ.', 'NachtFalke', 'Zockt am liebsten nachts. Immer auf der Suche nach dem nächsten guten Co-op-Spiel.', 'Co-op', 'member', '', '', '2026-12-05 21:15:00'),
('streamqueen', 'streamqueen@beispiel.de', '$2y$10$dCIvA1tcMOmRsqe.7f2DPOJuLWNP8hGbnRvPlVv92hauOhFQlsAQ.', 'StreamQueen', 'Streamt selbst und schaut gerne bei rusher2510 vorbei. Community first!', 'Alles', 'member', '', '', '2026-12-07 18:00:00')
ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash);

-- Seed v3: Beispiel-Favoriten (Artikel 1 + Projekt 1 für PixelPal, Artikel 2 für CodeKatze)
INSERT IGNORE INTO member_favorites (member_id, item_type, item_id) VALUES
(1, 'artikel', 1),
(1, 'projekt', 1),
(2, 'artikel', 2);

-- Seed v3: Gästebuch-Eintrag mit Mitglied verknüpft (PixelPal)
INSERT INTO guestbook (name, message, approved, member_id) VALUES
('PixelPal', 'Als Mitglied dabei — die neue Community-Seite ist super geworden!', 1, 1);

-- ================= v4 =================
-- Freunde (Anfrage pending -> accepted; ein Datensatz je Paar)
CREATE TABLE IF NOT EXISTS friends (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  requester_id INT UNSIGNED NOT NULL,
  addressee_id INT UNSIGNED NOT NULL,
  status ENUM('pending', 'accepted') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_friend_pair (requester_id, addressee_id),
  INDEX idx_addressee (addressee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Blockierungen (einseitig; beide Richtungen sperren die Sichtbarkeit)
CREATE TABLE IF NOT EXISTS blocks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blocker_id INT UNSIGNED NOT NULL,
  blocked_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_block_pair (blocker_id, blocked_id),
  INDEX idx_blocked (blocked_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Meldungen (Gästebuch/Profil) — nur Admin sieht sie (admin/meldungen.php)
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

-- Punkte-Log (damit Punkte nachvollziehbar bleiben)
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

-- Squad-Suche (Einträge mit Ablaufdatum; abgelaufene werden nicht angezeigt)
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

-- Demo-Mitglieder bekommen ihre v4-Startpunkte (Registrierung = +10).
UPDATE members SET points = 10 WHERE points = 0;

-- ================= v5 =================
-- Wall / Pinnwand (nur eingeloggte Mitglieder, Text max. 500 Zeichen,
-- optional Bild-URL, kein Upload). repost_of = Repost eines anderen Beitrags.
CREATE TABLE IF NOT EXISTS wall_posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  content VARCHAR(500) NOT NULL DEFAULT '',
  image_url VARCHAR(500) NOT NULL DEFAULT '',
  video_url VARCHAR(500) NOT NULL DEFAULT '',
  -- v6.3: hochgeladenes Bild (uploads/wall/, leer = keins)
  image_path VARCHAR(500) NOT NULL DEFAULT '',
  repost_of INT UNSIGNED NULL DEFAULT NULL,
  status ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_repost (repost_of),
  INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Wall-Likes (ein Like je Mitglied und Beitrag).
CREATE TABLE IF NOT EXISTS wall_likes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  post_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_post_member (post_id, member_id),
  INDEX idx_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Wall-Reposts (ein Repost je Mitglied und Beitrag; der Feed-Eintrag selbst
-- ist eine Zeile in wall_posts mit repost_of).
CREATE TABLE IF NOT EXISTS wall_reposts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  post_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_post_member (post_id, member_id),
  INDEX idx_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Feedback-Board (Ideen/Feedback, Status setzt der Admin).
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

-- v7.4.2: Kontaktanfragen aus dem öffentlichen Kontaktformular
-- (kontakt.php) — kein Mail-Versand, Bearbeitung im Admin-Panel.
CREATE TABLE IF NOT EXISTS contact_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(255) NOT NULL,
  subject VARCHAR(150) NOT NULL DEFAULT '',
  message TEXT NOT NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  status ENUM('neu', 'gelesen', 'beantwortet') NOT NULL DEFAULT 'neu',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_status (status),
  INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v7.4.2: Einsprüche gegen Sperren aus dem öffentlichen Formular
-- (einspruch.php) — kein automatisches Entsperren, der Admin entscheidet.
CREATE TABLE IF NOT EXISTS ban_appeals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL,
  email VARCHAR(255) NOT NULL,
  reason TEXT NOT NULL,
  status ENUM('offen', 'in_pruefung', 'angenommen', 'abgelehnt') NOT NULL DEFAULT 'offen',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  decided_by INT UNSIGNED NULL,
  decided_at TIMESTAMP NULL,
  INDEX idx_status (status),
  INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Feedback-Likes (ein Like je Mitglied und Feedback).
CREATE TABLE IF NOT EXISTS feedback_likes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  feedback_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_feedback_member (feedback_id, member_id),
  INDEX idx_feedback (feedback_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Profil-AMA: Fragen an ein Mitglied, beantwortet vom Profil-Inhaber.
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

-- Profilbesucher (ein Eintrag je Besucher + Profil, visited_at wird bei
-- jedem neuen Besuch aktualisiert; unsichtbare Mitglieder werden nicht erfasst).
CREATE TABLE IF NOT EXISTS profile_visitors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  profile_member_id INT UNSIGNED NOT NULL,
  visitor_member_id INT UNSIGNED NOT NULL,
  visited_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_profile_visitor (profile_member_id, visitor_member_id),
  INDEX idx_profile (profile_member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Clips-Feed (nur Link-Liste, kein Upload): Mitglieder teilen Links zu
-- Twitch-/YouTube-Clips u. ä.; der Admin kann Einträge ausblenden.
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
ALTER TABLE reports MODIFY target_type ENUM('profil', 'gaestebuch', 'wall', 'feedback', 'frage', 'forum_thema', 'forum_antwort', 'gruppe', 'nachricht', 'chat_nachricht', 'apk') NOT NULL;

-- ================= v6.3 =================
-- Link-Sicherheit: erlaubte/verbotene Domains (Verwaltung: admin/links-sicherheit.php).
-- Modus steht in settings (`link_mode`: 'block' = Standard, 'allow' = Allowliste).
CREATE TABLE IF NOT EXISTS link_domains (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('allow', 'block', 'trusted') NOT NULL DEFAULT 'block',
  domain VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_type_domain (type, domain),
  INDEX idx_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Link-Sicherheit: Log abgelehnter Links (nur Domain/URL/Quelle/Mitglied).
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

-- E-Mail-Sperrliste: Wegwerf-Domains / einzelne Adressen (admin/email-sperrliste.php).
CREATE TABLE IF NOT EXISTS email_blocklist (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('domain', 'address') NOT NULL DEFAULT 'domain',
  value VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_type_value (type, value),
  INDEX idx_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- E-Mail-Sperrliste: Log abgelehnter Versuche — nur Domain + SHA-256-Hash,
-- NIE die volle E-Mail im Klartext.
CREATE TABLE IF NOT EXISTS email_blocks_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email_domain VARCHAR(255) NOT NULL DEFAULT '',
  email_hash CHAR(64) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_created (created_at),
  INDEX idx_domain (email_domain)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.3: IP-Sperren (Verwaltung: admin/ip-sperren.php). Gesperrte IPs können
-- sich nicht registrieren, nicht im Mitglieder-Login anmelden und keine
-- Wall-/Shoutbox-Beiträge schreiben. Der Admin-Login ist nicht betroffen.
CREATE TABLE IF NOT EXISTS banned_ips (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  reason VARCHAR(255) NOT NULL DEFAULT '',
  banned_by_admin_id INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_ip (ip),
  INDEX idx_ip (ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.3: IP-Sperren — Log der Treffer (IP, Aktion, Mitglied, Zeit).
CREATE TABLE IF NOT EXISTS ip_ban_hits (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  aktion ENUM('login', 'registrieren', 'posten') NOT NULL DEFAULT 'login',
  member_id INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_created (created_at),
  INDEX idx_ip (ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.3: Standard-Listen (werden nur angelegt, wenn Demo-Inhalte an sind —
-- der Code nutzt dieselben Standards als Fallback, wenn die Tabellen leer sind).
INSERT IGNORE INTO link_domains (type, domain) VALUES
('allow', 'youtube.com'), ('allow', 'youtu.be'), ('allow', 'youtube-nocookie.com'),
('allow', 'twitch.tv'), ('allow', 'clips.twitch.tv'), ('allow', 'player.twitch.tv'),
('allow', 'vimeo.com'), ('allow', 'player.vimeo.com'), ('allow', 'kick.com'), ('allow', 'player.kick.com'),
('allow', 'discord.com'), ('allow', 'discord.gg'), ('allow', 'github.com'), ('allow', 'rusher2510.de'),
('block', 'bit.ly'), ('block', 'tinyurl.com'), ('block', 't.co'), ('block', 'goo.gl'),
('block', 'is.gd'), ('block', 'shorturl.at'), ('block', 'rb.gy'), ('block', 'cutt.ly'),
('block', 'ow.ly'), ('block', 'shorte.st'), ('block', 'adf.ly'),
('trusted', 'rusher2510.de'), ('trusted', 'youtube.com'), ('trusted', 'youtu.be'),
('trusted', 'youtube-nocookie.com'), ('trusted', 'twitch.tv'), ('trusted', 'clips.twitch.tv'),
('trusted', 'player.twitch.tv'), ('trusted', 'kick.com'), ('trusted', 'player.kick.com'),
('trusted', 'discord.com'), ('trusted', 'discord.gg'), ('trusted', 'github.com'),
('trusted', 'epicgames.com'), ('trusted', 'store.epicgames.com');
INSERT IGNORE INTO email_blocklist (type, value) VALUES
('domain', 'tempmail.com'), ('domain', 'temp-mail.org'), ('domain', 'guerrillamail.com'),
('domain', 'guerrillamail.net'), ('domain', '10minutemail.com'), ('domain', '10minutemail.net'),
('domain', 'mailinator.com'), ('domain', 'mailinator.net'), ('domain', 'trashmail.com'),
('domain', 'trash-mail.com'), ('domain', 'yopmail.com'), ('domain', 'yopmail.net'),
('domain', 'dispostable.com'), ('domain', 'getnada.com'), ('domain', 'sharklasers.com'),
('domain', 'throwawaymail.com'), ('domain', 'maildrop.cc'), ('domain', 'tempail.com'),
('domain', 'tempmailo.com'), ('domain', 'emailondeck.com'), ('domain', 'mohmal.com'),
('domain', 'fakeinbox.com'), ('domain', 'spamgourmet.com'), ('domain', 'mintemail.com');
INSERT INTO settings (`key`, `value`) VALUES ('link_mode', 'block')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

-- v6.5: Level-Schwellen (Punkte) + Wartungsmodus (Standard: aus).
INSERT INTO settings (`key`, `value`) VALUES
('level_threshold_2', '100'),
('level_threshold_3', '250'),
('level_threshold_4', '500'),
('level_threshold_5', '1000'),
('maintenance_mode', '0'),
('maintenance_message', 'Wir arbeiten gerade an der Seite — bitte in Kürze wieder vorbeischauen.')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

-- v6.6: Update-Manager — Cache der letzten Update-Prüfung
-- (Zeitstempel + neueste Version, max. 1 Stunde alt).
-- v6.7: KEIN GitHub-Token mehr — das Repo ist öffentlich, Prüfung und
-- Download laufen immer ohne Token (siehe includes/update.php).
INSERT INTO settings (`key`, `value`) VALUES
('update_last_check', '0'),
('update_latest_version', '')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);


-- v6.3: Wall-Kommentare (älteste zuerst) + Kommentar-Likes.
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

-- v6.3: Benachrichtigungen (nur intern, keine E-Mails).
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
(2, 'Moderator', 'moderator', '#2563eb', 'MOD', '#ffffff', 'Moderation im Frontend (Wall, Chat, Gästebuch), kein Admin-Panel.', 0, 0, 2),
(3, 'VIP', 'vip', '#9333ea', 'VIP', '#ffffff', 'Besondere Mitglieder, z.B. mit mehr Profil-Anpassung.', 0, 0, 3),
(4, 'Member', 'member', '#16a34a', 'MEMBER', '#ffffff', 'Standardgruppe für neue Registrierungen.', 1, 0, 4),
(5, 'Gast', 'guest', '#6b7280', 'GAST', '#ffffff', 'Systemgruppe, nur zum Anzeigen — nicht zuweisbar.', 0, 1, 5),
(6, 'Gesperrt', 'banned', '#111827', 'GESPERRT', '#ffffff', 'Systemgruppe ohne Rechte — nicht zuweisbar.', 0, 1, 6);

INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(1, 'admin_panel', 1), (1, 'clips_hide_other', 1), (1, 'clips_share', 1), (1, 'events_participate', 1), (1, 'feedback_like', 1), (1, 'feedback_post', 1), (1, 'feedback_set_status', 1), (1, 'friends_accept', 1), (1, 'friends_request', 1), (1, 'guestbook_approve', 1), (1, 'guestbook_post', 1), (1, 'links_share', 1), (1, 'members_list_view', 1), (1, 'members_profiles_view', 1), (1, 'newsletter', 1), (1, 'profile_customize', 1), (1, 'profile_questions_answer', 1), (1, 'profile_questions_ask', 1), (1, 'quiz_play', 1), (1, 'squad_create', 1), (1, 'squad_join', 1), (1, 'squad_search_post', 1), (1, 'wall_comment', 1), (1, 'wall_comment_delete', 1), (1, 'wall_comment_like', 1), (1, 'wall_delete_other', 1), (1, 'wall_delete_own', 1), (1, 'wall_like', 1), (1, 'wall_post', 1), (1, 'wall_repost', 1), (1, 'wall_video', 1);

INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(2, 'clips_hide_other', 1), (2, 'clips_share', 1), (2, 'events_participate', 1), (2, 'feedback_like', 1), (2, 'feedback_post', 1), (2, 'friends_accept', 1), (2, 'friends_request', 1), (2, 'guestbook_approve', 1), (2, 'guestbook_post', 1), (2, 'links_share', 1), (2, 'members_list_view', 1), (2, 'members_profiles_view', 1), (2, 'newsletter', 1), (2, 'profile_customize', 1), (2, 'profile_questions_answer', 1), (2, 'profile_questions_ask', 1), (2, 'quiz_play', 1), (2, 'squad_create', 1), (2, 'squad_join', 1), (2, 'squad_search_post', 1), (2, 'wall_comment', 1), (2, 'wall_comment_delete', 1), (2, 'wall_comment_like', 1), (2, 'wall_delete_other', 1), (2, 'wall_delete_own', 1), (2, 'wall_like', 1), (2, 'wall_post', 1), (2, 'wall_repost', 1), (2, 'wall_video', 1);

INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(3, 'clips_share', 1), (3, 'events_participate', 1), (3, 'feedback_like', 1), (3, 'feedback_post', 1), (3, 'friends_accept', 1), (3, 'friends_request', 1), (3, 'guestbook_post', 1), (3, 'links_share', 1), (3, 'members_list_view', 1), (3, 'members_profiles_view', 1), (3, 'newsletter', 1), (3, 'profile_customize', 1), (3, 'profile_questions_answer', 1), (3, 'profile_questions_ask', 1), (3, 'quiz_play', 1), (3, 'squad_create', 1), (3, 'squad_join', 1), (3, 'squad_search_post', 1), (3, 'wall_comment', 1), (3, 'wall_comment_like', 1), (3, 'wall_delete_own', 1), (3, 'wall_like', 1), (3, 'wall_post', 1), (3, 'wall_repost', 1), (3, 'wall_video', 1);

INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(4, 'clips_share', 1), (4, 'events_participate', 1), (4, 'feedback_like', 1), (4, 'feedback_post', 1), (4, 'friends_accept', 1), (4, 'friends_request', 1), (4, 'guestbook_post', 1), (4, 'links_share', 1), (4, 'members_list_view', 1), (4, 'members_profiles_view', 1), (4, 'newsletter', 1), (4, 'profile_customize', 1), (4, 'profile_questions_answer', 1), (4, 'profile_questions_ask', 1), (4, 'quiz_play', 1), (4, 'squad_create', 1), (4, 'squad_join', 1), (4, 'squad_search_post', 1), (4, 'wall_comment', 1), (4, 'wall_comment_like', 1), (4, 'wall_delete_own', 1), (4, 'wall_like', 1), (4, 'wall_post', 1), (4, 'wall_repost', 1), (4, 'wall_video', 1);

INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(5, 'newsletter', 1), (5, 'quiz_play', 1);

-- v6.5: Neue Berechtigung 'nachrichten' (private Nachrichten) — Admin,
-- Moderator, VIP und Member dürfen, Gast nicht.
INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(1, 'nachrichten', 1), (2, 'nachrichten', 1), (3, 'nachrichten', 1), (4, 'nachrichten', 1);

-- v5: Versions-Einstellung (Admin-Dashboard zeigt sie an).

-- v6.4: Login-Versuche (Brute-Force-Sperre: 5 Fehlversuche in 15 Min.
-- je Benutzername oder IP => 15 Min. Sperre) + Login-Verlauf.
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  success TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user_time (username, created_at),
  INDEX idx_ip_time (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS login_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_type ENUM('admin', 'member') NOT NULL DEFAULT 'member',
  user_id INT UNSIGNED NULL DEFAULT NULL,
  username VARCHAR(50) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  user_agent VARCHAR(255) NOT NULL DEFAULT '',
  success TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_type_time (user_type, created_at),
  INDEX idx_user (username, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.4: Sitzungen (bei Login angelegt, bei Logout gelöscht, nach 30 Tagen
-- ohne Aktivität bereinigt). session_token = SHA-256 der PHP-Session-ID.
CREATE TABLE IF NOT EXISTS user_sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_type ENUM('admin', 'member') NOT NULL DEFAULT 'member',
  user_id INT UNSIGNED NOT NULL,
  session_token CHAR(64) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  user_agent VARCHAR(255) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_user (user_type, user_id),
  INDEX idx_activity (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.4: Audit-Log für Admin-Aktionen (nur Panel-Admins, admin/audit-log.php).
CREATE TABLE IF NOT EXISTS admin_audit_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id INT UNSIGNED NOT NULL DEFAULT 0,
  admin_username VARCHAR(50) NOT NULL DEFAULT '',
  action VARCHAR(100) NOT NULL DEFAULT '',
  details VARCHAR(500) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_admin_time (admin_username, created_at),
  INDEX idx_action_time (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.4: Flood-Log (Wall/Shoutbox/Feedback/Gästebuch: 1 Beitrag je 10 s
-- je Mitglied; Registrierung: max. 3 je Stunde je IP).
CREATE TABLE IF NOT EXISTS flood_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  scope VARCHAR(30) NOT NULL DEFAULT '',
  actor_key VARCHAR(100) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_scope_key (scope, actor_key, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ================= v6.5 =================
-- Community-Squads (eigene Squads der Mitglieder — NICHT die Team-Seite
-- `squad_members`, die der Admin pflegt). created_by = Squad-Leiter.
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

-- Squad-Mitgliedschaften (role: leader/member, ein Eintrag je Paar).
CREATE TABLE IF NOT EXISTS squad_memberships (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  squad_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  role ENUM('leader', 'member') NOT NULL DEFAULT 'member',
  joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_squad_member (squad_id, member_id),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Squad-Wall: Beiträge nur auf der Squad-Seite (squad-detail.php).
-- Bewusst eigene Tabelle statt wall_posts.squad_id: Squad-Beiträge
-- tauchen nur auf der Squad-Seite + in „Was ist neu" auf und werden
-- beim Löschen eines Squads sauber mitgelöscht.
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

-- v6.5: Benachrichtigungs-Typ für private Nachrichten + Link-Log-Quelle
-- 'nachrichten' (Link-Sicherheit bei Nachrichten).
ALTER TABLE notifications MODIFY type ENUM('friend_request', 'friend_accepted', 'wall_like', 'wall_repost', 'wall_comment', 'comment_like', 'profile_answer', 'feedback_status', 'private_message', 'forum_reply', 'giveaway_win', 'poll', 'competition', 'badge', 'wheel', 'streak', 'group_message', 'event_reminder', 'event_waitlist', 'apk_approved', 'ticket_reply', 'quiz_approved') NOT NULL DEFAULT 'wall_like';
ALTER TABLE link_blocks MODIFY source ENUM('wall', 'clips', 'feedback', 'gaestebuch', 'nachrichten', 'forum') NOT NULL DEFAULT 'wall';


-- ============================================================
-- v6.7: Forum + Events/Gewinnspiele + Theme-Manager
-- ============================================================

-- v6.7: Forum-Kategorien (public_read = 1: auch Gäste dürfen lesen;
-- Standard 0: nur Mitglieder. Schreiben dürfen immer nur Mitglieder).
CREATE TABLE IF NOT EXISTS forum_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(500) NOT NULL DEFAULT '',
  public_read TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  visible TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sort (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.7: Forum-Themen (Status: open = offen, closed = geschlossen,
-- hidden = ausgeblendet; reply_count = Antworten ohne Startbeitrag).
CREATE TABLE IF NOT EXISTS forum_topics (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  status ENUM('open', 'closed', 'hidden') NOT NULL DEFAULT 'open',
  is_pinned TINYINT(1) NOT NULL DEFAULT 0,
  reply_count INT UNSIGNED NOT NULL DEFAULT 0,
  last_post_at DATETIME NULL DEFAULT NULL,
  last_post_member_id INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_cat (category_id),
  INDEX idx_member (member_id),
  INDEX idx_last (last_post_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.7: Forum-Beiträge (Startbeitrag + Antworten; max. 5000 Zeichen
-- prüft PHP; status hidden = von Mod/Admin ausgeblendet).
CREATE TABLE IF NOT EXISTS forum_posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  topic_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  content TEXT NOT NULL,
  status ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
  edited_at DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_topic (topic_id),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.7: Gelesene Forum-Themen je Mitglied (für „ungelesen"-Markierung).
CREATE TABLE IF NOT EXISTS forum_topic_reads (
  member_id INT UNSIGNED NOT NULL,
  topic_id INT UNSIGNED NOT NULL,
  last_read_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, topic_id),
  INDEX idx_topic (topic_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.7: Event-Anmeldungen (Status: registered/cancelled; einmal pro
-- Mitglied je Event — Abmelden setzt den Status, löscht nicht).
CREATE TABLE IF NOT EXISTS event_registrations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  status ENUM('registered', 'cancelled') NOT NULL DEFAULT 'registered',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_event_member (event_id, member_id),
  INDEX idx_event (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.7: Events erweitern — max. Teilnehmer (NULL = unbegrenzt),
-- Anmeldeschluss, Gewinnspiel-Flag + Gewinn, Gewinner + Auslosungszeit.
ALTER TABLE events ADD COLUMN IF NOT EXISTS max_participants INT UNSIGNED NULL DEFAULT NULL AFTER location;
ALTER TABLE events ADD COLUMN IF NOT EXISTS registration_deadline DATETIME NULL DEFAULT NULL AFTER max_participants;
ALTER TABLE events ADD COLUMN IF NOT EXISTS is_giveaway TINYINT(1) NOT NULL DEFAULT 0 AFTER registration_deadline;
ALTER TABLE events ADD COLUMN IF NOT EXISTS prize VARCHAR(255) NOT NULL DEFAULT '' AFTER is_giveaway;
ALTER TABLE events ADD COLUMN IF NOT EXISTS winner_member_id INT UNSIGNED NULL DEFAULT NULL AFTER prize;
ALTER TABLE events ADD COLUMN IF NOT EXISTS giveaway_drawn_at DATETIME NULL DEFAULT NULL AFTER winner_member_id;

-- v6.7: Gewinnspiel-Teilnahmen jetzt mit Mitglied (einmal pro Mitglied).
-- Alte Einträge (nur Name/E-Mail, member_id NULL) bleiben erhalten.
ALTER TABLE giveaway_entries ADD COLUMN IF NOT EXISTS member_id INT UNSIGNED NULL DEFAULT NULL AFTER event_id;
ALTER TABLE giveaway_entries ADD UNIQUE KEY IF NOT EXISTS uq_event_member (event_id, member_id);

-- v6.7: Neue Benachrichtigungs-Typen (Forum-Antwort, Gewinnspiel-Gewinn).
ALTER TABLE notifications MODIFY type ENUM('friend_request', 'friend_accepted', 'wall_like', 'wall_repost', 'wall_comment', 'comment_like', 'profile_answer', 'feedback_status', 'private_message', 'forum_reply', 'giveaway_win', 'poll', 'competition', 'badge', 'wheel', 'streak', 'group_message', 'event_reminder', 'event_waitlist', 'apk_approved', 'ticket_reply', 'quiz_approved') NOT NULL DEFAULT 'wall_like';

-- v6.7: Meldungen auch für Forum-Themen und Forum-Antworten.
ALTER TABLE reports MODIFY target_type ENUM('profil', 'gaestebuch', 'wall', 'feedback', 'frage', 'forum_thema', 'forum_antwort', 'gruppe', 'nachricht', 'chat_nachricht', 'apk') NOT NULL;

-- v6.7: Link-Sicherheit auch im Forum (Quelle 'forum').
ALTER TABLE link_blocks MODIFY source ENUM('wall', 'clips', 'feedback', 'gaestebuch', 'nachrichten', 'forum') NOT NULL DEFAULT 'wall';

-- v6.7: Neue Forum-Berechtigungen — Admin + Mod: alle drei; VIP +
-- Member: lesen + schreiben; Gast: keine; Gesperrt: keine.
INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(1, 'forum_read', 1), (1, 'forum_post', 1), (1, 'forum_moderate', 1),
(2, 'forum_read', 1), (2, 'forum_post', 1), (2, 'forum_moderate', 1),
(3, 'forum_read', 1), (3, 'forum_post', 1),
(4, 'forum_read', 1), (4, 'forum_post', 1);

-- v6.7: Theme-Manager — aktives Theme (Standard: discord-night).
-- Nur EIN Theme ist aktiv (Admin-Panel → System → Themes).
INSERT INTO settings (`key`, `value`) VALUES ('active_theme', 'primetime')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

-- v6.7: GitHub-Token entfernt — das Repo ist öffentlich, Update-Prüfung
-- und Download laufen immer ohne Token. Einen evtl. vorhandenen Token
-- aus v6.6 hier löschen (falls das Setting existiert).
DELETE FROM settings WHERE `key` = 'github_token';

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '6.7')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

-- Seed v5: Beispiel-Wall (Demo-Mitglieder), Beispiel-Feedback, Beispiel-Fragen.
INSERT INTO wall_posts (member_id, content, created_at) VALUES
(1, 'Endlich ist die Wall da! Wer zockt heute Abend mit? #squad #gaming', '2026-12-08 19:00:00'),
(2, 'Neues Tool gebaut: ein kleiner Bot für den Stream-Chat. Feedback gerne! #coding', '2026-12-08 20:15:00'),
(4, 'Danke für die tolle Community — freu mich auf die nächsten Events! #community', '2026-12-09 09:30:00')
ON DUPLICATE KEY UPDATE content = VALUES(content);
INSERT IGNORE INTO wall_likes (post_id, member_id) VALUES (1, 2), (1, 4), (2, 1);
INSERT INTO feedback_posts (member_id, title, content, status) VALUES
(2, 'Dark Mode für die Wall', 'Die Wall sollte den Hell/Dunkel-Umschalter der Seite übernehmen.', 'open'),
(1, 'Wöchentliches Community-Event', 'Ein fester Termin pro Woche, z. B. freitags Squad-Abend.', 'in_progress')
ON DUPLICATE KEY UPDATE title = VALUES(title);
INSERT INTO profile_questions (profile_member_id, asker_member_id, question, answer, status, answered_at) VALUES
(1, 2, 'Welches Spiel spielst du gerade am liebsten?', 'Aktuell viel Co-op — am liebsten mit dem Squad zusammen.', 'answered', '2026-12-08 21:00:00'),
(1, 4, 'Streamst du auch unter der Woche?', NULL, 'open', NULL)
ON DUPLICATE KEY UPDATE question = VALUES(question);
INSERT INTO clips (member_id, title, url, platform) VALUES
(1, 'Bester Clutch der Woche', 'https://www.twitch.tv/Rusher2510_/clip/Beispiel', 'Twitch')
ON DUPLICATE KEY UPDATE title = VALUES(title);


-- ============================================================
-- v6.8: Diagnose, Sicherheit, Moderation, Features & Plugins
-- ============================================================
-- Neu: members.chat_banned / verified / shadow_banned / referred_by;
-- Besucher-Statistik (visitor_stats); Meldungs-Typen 'gruppe' +
-- 'nachricht'; 13 feinere Berechtigungs-Schlüssel (admin.settings,
-- admin.users, moderate.*, content.*, special.*); Feature-Schalter
-- als Settings (feature_*, Standard siehe unten, INSERT IGNORE damit
-- ein Repair-Lauf bestehende Einstellungen NICHT zurücksetzt);
-- Wortfilter-Wörter + Custom-CSS als Settings; aktive Plugins als
-- Setting 'active_plugins' (JSON, Standard leer); site_version 6.9.
-- BUGFIX: Update-Manager — 'release-assets.githubusercontent.com'
-- zur Download-Whitelist in includes/update.php hinzugefügt (GitHubs
-- browser_download_url leitet dorthin weiter; v6.6/v6.7 brachen in
-- Schritt 2 mit „nicht erlaubter Host" ab). Wer von v6.6/v6.7 per
-- Update-Manager auf v6.8 will, braucht VORHER die gepatchte
-- includes/update.php (Whitelist-Fix), weil der Updater der ALTEN
-- Version den Download macht — sonst manuell per ZIP/Repair auf v6.8.
-- Keine bestehenden Daten werden geändert oder gelöscht.

-- v6.8: Mitglieder-Spalten — Chat-Sperre, Verifizierung, Shadow-Ban,
-- Werber (Empfehlungsprogramm, members.referred_by).
ALTER TABLE members ADD COLUMN IF NOT EXISTS chat_banned TINYINT(1) NOT NULL DEFAULT 0 AFTER banned_by_admin_id;
ALTER TABLE members ADD COLUMN IF NOT EXISTS verified TINYINT(1) NOT NULL DEFAULT 0 AFTER chat_banned;
ALTER TABLE members ADD COLUMN IF NOT EXISTS shadow_banned TINYINT(1) NOT NULL DEFAULT 0 AFTER verified;
ALTER TABLE members ADD COLUMN IF NOT EXISTS referred_by INT UNSIGNED NULL DEFAULT NULL AFTER shadow_banned;

-- v6.8: Besucher-Statistik — Besuche je Tag (einmal je Sitzung und Tag).
CREATE TABLE IF NOT EXISTS visitor_stats (
  `date` DATE NOT NULL PRIMARY KEY,
  visits INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.8: Meldungen auch für Gruppen/Squads und Private Nachrichten.
ALTER TABLE reports MODIFY target_type ENUM('profil', 'gaestebuch', 'wall', 'feedback', 'frage', 'forum_thema', 'forum_antwort', 'gruppe', 'nachricht', 'chat_nachricht', 'apk') NOT NULL;

-- v6.8: Feinere Berechtigungs-Schlüssel — Admin + Mod: alle; VIP:
-- content.* + special.vip_badge (keine Moderation, kein Admin);
-- Member: content.* (keine Moderation, kein Admin, kein VIP-Badge);
-- Gast/Gesperrt: keine (wie bisher nur quiz_play + newsletter für Gast).
INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(1, 'admin.settings', 1), (1, 'admin.users', 1),
(1, 'moderate.reports', 1), (1, 'moderate.ban', 1), (1, 'moderate.chat', 1), (1, 'moderate.delete', 1),
(1, 'content.post', 1), (1, 'content.comment', 1), (1, 'content.upload', 1), (1, 'content.groups', 1), (1, 'content.forum', 1),
(1, 'special.vip_badge', 1), (1, 'special.bypass_slowmode', 1),
(2, 'moderate.reports', 1), (2, 'moderate.ban', 1), (2, 'moderate.chat', 1), (2, 'moderate.delete', 1),
(2, 'content.post', 1), (2, 'content.comment', 1), (2, 'content.upload', 1), (2, 'content.groups', 1), (2, 'content.forum', 1),
(2, 'special.vip_badge', 1),
(3, 'content.post', 1), (3, 'content.comment', 1), (3, 'content.upload', 1), (3, 'content.groups', 1), (3, 'content.forum', 1),
(3, 'special.vip_badge', 1),
(4, 'content.post', 1), (4, 'content.comment', 1), (4, 'content.upload', 1), (4, 'content.groups', 1), (4, 'content.forum', 1);

-- v6.8: Feature-Schalter (INSERT IGNORE — ein Repair-Lauf setzt vom
-- Admin geänderte Schalter NICHT zurück). wartungsmodus ist kein
-- feature_*-Setting, sondern das bestehende maintenance_mode.
-- darkmode_toggle + push sind nur „in Vorbereitung" (kein Setting).
INSERT IGNORE INTO settings (`key`, `value`) VALUES
('feature_broadcast_ticker', '1'),
('feature_countdown', '1'),
('feature_online_zaehler', '1'),
('feature_wochen_statistik', '1'),
('feature_wortfilter', '0'),
('feature_rate_limit', '1'),
('feature_auto_mod', '0'),
('feature_empfehlungsprogramm', '1'),
('feature_besucher_statistik', '1'),
('feature_konfetti', '1'),
('feature_custom_css', '0'),
('wortfilter_woerter', ''),
('custom_css', ''),
('active_plugins', '[]');

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '6.9')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

-- ============================================================
-- v7.0: Super-Update (Gamification + Wall & Community)
-- ============================================================
-- Alle neuen Tabellen/Spalten/Einstellungen stehen in
-- migrate-v6.9-to-v7.0.sql (gleicher Inhalt, idempotent).
-- neuen Tabellen/Spalten selbst an und setzt site_version = '7.0'.
-- Alternativ diese Datei importieren. Danach im Browser einmal hart
-- neu laden (Strg+F5) — alle CSS/JS-Links tragen jetzt ?v=7.0.

-- ============================================================
-- v7.0: Mitglieder-Spalten (Streak, Freezer, Profil-Tiefe, Regeln)
-- ============================================================
ALTER TABLE members ADD COLUMN IF NOT EXISTS login_streak INT NOT NULL DEFAULT 0 AFTER points;
ALTER TABLE members ADD COLUMN IF NOT EXISTS streak_last_date DATE NULL DEFAULT NULL AFTER login_streak;
ALTER TABLE members ADD COLUMN IF NOT EXISTS streak_freezer INT NOT NULL DEFAULT 0 AFTER streak_last_date;
ALTER TABLE members ADD COLUMN IF NOT EXISTS cover_image VARCHAR(500) NOT NULL DEFAULT '' AFTER avatar_url;
ALTER TABLE members ADD COLUMN IF NOT EXISTS profile_color VARCHAR(7) NOT NULL DEFAULT '' AFTER cover_image;
ALTER TABLE members ADD COLUMN IF NOT EXISTS profile_song VARCHAR(500) NOT NULL DEFAULT '' AFTER profile_color;
ALTER TABLE members ADD COLUMN IF NOT EXISTS signature VARCHAR(200) NOT NULL DEFAULT '' AFTER profile_song;
ALTER TABLE members ADD COLUMN IF NOT EXISTS rules_accepted_version INT NOT NULL DEFAULT 0 AFTER signature;
ALTER TABLE members ADD COLUMN IF NOT EXISTS onboarding_hidden_until DATE NULL DEFAULT NULL AFTER rules_accepted_version;

-- v7.0: Forum — Beste Antwort je Thema.
ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS best_post_id INT UNSIGNED NULL DEFAULT NULL AFTER last_post_member_id;

-- v7.0: Clips — Upload, Aufrufe, Featured, Typ.
ALTER TABLE clips ADD COLUMN IF NOT EXISTS file_path VARCHAR(500) NOT NULL DEFAULT '' AFTER url;
ALTER TABLE clips ADD COLUMN IF NOT EXISTS views INT UNSIGNED NOT NULL DEFAULT 0 AFTER file_path;
ALTER TABLE clips ADD COLUMN IF NOT EXISTS featured TINYINT(1) NOT NULL DEFAULT 0 AFTER views;
ALTER TABLE clips ADD COLUMN IF NOT EXISTS `type` ENUM('link', 'upload') NOT NULL DEFAULT 'link' AFTER featured;

-- v7.0: Benachrichtigungs-Typen für Forum-Antworten, Umfragen,
-- Wettbewerbe, Badges, Glücksrad und Streak.
ALTER TABLE notifications MODIFY `type` ENUM('friend_request', 'friend_accepted', 'wall_like', 'wall_repost', 'wall_comment', 'comment_like', 'profile_answer', 'feedback_status', 'private_message', 'forum_reply', 'giveaway_win', 'poll', 'competition', 'badge', 'wheel', 'streak', 'group_message', 'event_reminder', 'event_waitlist', 'apk_approved', 'ticket_reply', 'quiz_approved') NOT NULL DEFAULT 'wall_like';

-- ============================================================
-- v7.0: Punkte-Shop
-- ============================================================
CREATE TABLE IF NOT EXISTS shop_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL,
  `type` ENUM('name_color', 'title', 'frame', 'glow', 'freezer') NOT NULL,
  price INT UNSIGNED NOT NULL DEFAULT 0,
  `value` VARCHAR(255) NOT NULL DEFAULT '',
  description VARCHAR(255) NOT NULL DEFAULT '',
  season VARCHAR(50) NOT NULL DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS member_inventory (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  shop_item_id INT UNSIGNED NOT NULL,
  gifted_by INT UNSIGNED NULL DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  bought_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_item (shop_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v7.0: Shop-Sortiment (Farben 100–400, Titel 400–2500, Rahmen 500–4000
-- inkl. Saison-Rahmen, Glow 1500, Streak-Freezer 150).
INSERT IGNORE INTO shop_items (slug, name, `type`, price, `value`, description, season) VALUES
('farbe-rot', 'Namensfarbe Rot', 'name_color', 100, '#e11d48', 'Dein Name leuchtet rot.', ''),
('farbe-blau', 'Namensfarbe Blau', 'name_color', 100, '#2563eb', 'Dein Name leuchtet blau.', ''),
('farbe-gruen', 'Namensfarbe Grün', 'name_color', 150, '#16a34a', 'Dein Name leuchtet grün.', ''),
('farbe-lila', 'Namensfarbe Lila', 'name_color', 200, '#9333ea', 'Dein Name leuchtet lila.', ''),
('farbe-gold', 'Namensfarbe Gold', 'name_color', 250, '#d97706', 'Dein Name leuchtet gold.', ''),
('farbe-regenbogen', 'Namensfarbe Regenbogen', 'name_color', 400, 'rainbow', 'Dein Name in Regenbogenfarben.', ''),
('titel-zocker', 'Titel „Zocker“', 'title', 400, 'Zocker', 'Titel unter deinem Namen.', ''),
('titel-nachteule', 'Titel „Nachteule“', 'title', 600, 'Nachteule', 'Titel unter deinem Namen.', ''),
('titel-profi', 'Titel „Profi“', 'title', 800, 'Profi', 'Titel unter deinem Namen.', ''),
('titel-streamstar', 'Titel „Stream-Star“', 'title', 1200, 'Stream-Star', 'Titel unter deinem Namen.', ''),
('titel-legende', 'Titel „Legende“', 'title', 1500, 'Legende', 'Titel unter deinem Namen.', ''),
('titel-saisonchampion', 'Titel „Saison-Champion“', 'title', 2500, 'Saison-Champion', 'Titel unter deinem Namen.', ''),
('rahmen-gold', 'Profilrahmen Gold', 'frame', 500, 'gold', 'Goldener Rahmen ums Profilbild.', ''),
('rahmen-winter', 'Profilrahmen Winter', 'frame', 800, 'winter', 'Winterlicher Rahmen ums Profilbild.', 'Winter'),
('rahmen-halloween', 'Profilrahmen Halloween', 'frame', 900, 'halloween', 'Gruseliger Rahmen ums Profilbild.', 'Halloween'),
('rahmen-neon', 'Profilrahmen Neon', 'frame', 1200, 'neon', 'Neon-Rahmen ums Profilbild.', ''),
('rahmen-drache', 'Profilrahmen Drache', 'frame', 4000, 'dragon', 'Legendärer Drachen-Rahmen.', ''),
('glow-effekt', 'Glow-Effekt', 'glow', 1500, 'glow', 'Dein Profilbild leuchtet.', ''),
('streak-freezer', 'Streak-Freezer', 'freezer', 150, 'freezer', 'Schützt deinen Login-Streak bei einem verpassten Tag.', '');

-- ============================================================
-- v7.0: Haustiere
-- ============================================================
CREATE TABLE IF NOT EXISTS pets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(50) NOT NULL,
  rarity ENUM('Gewöhnlich', 'Selten', 'Episch', 'Legendär') NOT NULL DEFAULT 'Gewöhnlich',
  emoji VARCHAR(10) NOT NULL DEFAULT '',
  bonus_percent INT NOT NULL DEFAULT 0,
  price INT UNSIGNED NOT NULL DEFAULT 0,
  description VARCHAR(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS member_pets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  pet_id INT UNSIGNED NOT NULL,
  `level` INT UNSIGNED NOT NULL DEFAULT 1,
  xp INT UNSIGNED NOT NULL DEFAULT 0,
  fed_at DATETIME NULL DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  adopted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_member_pet (member_id, pet_id),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO pets (slug, name, rarity, emoji, bonus_percent, price, description) VALUES
('hund', 'Hund', 'Gewöhnlich', '🐶', 2, 0, 'Treu und immer dabei. Dein erstes Haustier — gratis.'),
('katze', 'Katze', 'Gewöhnlich', '🐱', 2, 100, 'Unabhängig, aber herzlich.'),
('hase', 'Hase', 'Selten', '🐰', 5, 200, 'Schnell und neugierig.'),
('fuchs', 'Fuchs', 'Selten', '🦊', 5, 500, 'Schlau und flink.'),
('eule', 'Eule', 'Episch', '🦉', 10, 800, 'Weise und wachsam — sieht alles.'),
('panda', 'Panda', 'Episch', '🐼', 10, 1000, 'Entspannt und beliebt.'),
('einhorn', 'Einhorn', 'Legendär', '🦄', 15, 2500, 'Magisch und selten — ein echter Hingucker.'),
('drache', 'Drache', 'Legendär', '🐲', 15, 5000, 'Der König der Haustiere. Feuerspeiend, aber lieb.');

-- ============================================================
-- v7.0: Glücksrad, Mini-Spiele, Badges, Tagesaufgaben
-- ============================================================
CREATE TABLE IF NOT EXISTS wheel_spins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  prize INT NOT NULL DEFAULT 0,
  segment VARCHAR(50) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member_date (member_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS game_scores (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  game VARCHAR(50) NOT NULL,
  score INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_game_score (game, score),
  INDEX idx_member_game (member_id, game)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS badges (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(255) NOT NULL DEFAULT '',
  icon VARCHAR(10) NOT NULL DEFAULT '',
  points INT UNSIGNED NOT NULL DEFAULT 0,
  rule_key VARCHAR(50) NOT NULL DEFAULT '',
  rule_value INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS member_badges (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  badge_id INT UNSIGNED NOT NULL,
  awarded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_member_badge (member_id, badge_id),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v7.0: 24 Badges (rule_key/rule_value = automatische Vergabe).
INSERT IGNORE INTO badges (slug, name, description, icon, points, rule_key, rule_value) VALUES
('erster-login', 'Erste Schritte', 'Zum ersten Mal eingeloggt.', '👋', 10, 'logins', 1),
('stammgast', 'Stammgast', 'An 7 verschiedenen Tagen eingeloggt.', '📅', 25, 'logins', 7),
('monatsheld', 'Monatsheld', 'An 30 verschiedenen Tagen eingeloggt.', '🏅', 100, 'logins', 30),
('streak-3', 'Dranbleiber', 'Login-Streak von 3 Tagen erreicht.', '🔥', 25, 'streak', 3),
('streak-7', 'Feuer und Flamme', 'Login-Streak von 7 Tagen erreicht.', '🔥', 50, 'streak', 7),
('streak-30', 'Unaufhaltsam', 'Login-Streak von 30 Tagen erreicht.', '🚀', 200, 'streak', 30),
('punkte-100', 'Punkte-Sammler', '100 Punkte erreicht.', '💯', 25, 'points', 100),
('punkte-500', 'Punkte-Profi', '500 Punkte erreicht.', '💎', 50, 'points', 500),
('punkte-1000', 'Punkte-Meister', '1000 Punkte erreicht.', '👑', 100, 'points', 1000),
('punkte-5000', 'Punkte-Legende', '5000 Punkte erreicht.', '🌟', 250, 'points', 5000),
('wall-1', 'Erster Beitrag', 'Den ersten Wall-Beitrag geschrieben.', '📝', 10, 'wall_posts', 1),
('wall-10', 'Plaudertasche', '10 Wall-Beiträge geschrieben.', '💬', 25, 'wall_posts', 10),
('wall-50', 'Wall-Star', '50 Wall-Beiträge geschrieben.', '⭐', 75, 'wall_posts', 50),
('kommentar-10', 'Kommentator', '10 Kommentare geschrieben.', '🗨️', 25, 'comments', 10),
('spiel-1', 'Spieler', 'Das erste Mini-Spiel gespielt.', '🎮', 10, 'games', 1),
('spiel-10', 'Zocker', '10 Mini-Spiele gespielt.', '🕹️', 25, 'games', 10),
('gluecksrad-1', 'Glückspilz', 'Das Glücksrad einmal gedreht.', '🎡', 10, 'wheel', 1),
('haustier-1', 'Tierfreund', 'Das erste Haustier adoptiert.', '🐾', 25, 'pets', 1),
('shop-1', 'Shopping-Queen/King', 'Das erste Item im Punkte-Shop gekauft.', '🛍️', 25, 'shop', 1),
('freund-1', 'Freundschaftsanfang', 'Den ersten Freund gefunden.', '🤝', 25, 'friends', 1),
('freund-5', 'Beliebt', '5 Freunde gefunden.', '👥', 50, 'friends', 5),
('forum-1', 'Diskutant', 'Den ersten Forum-Beitrag geschrieben.', '💭', 25, 'forum_posts', 1),
('forum-10', 'Forums-Profi', '10 Forum-Beiträge geschrieben.', '📚', 50, 'forum_posts', 10),
('squad-1', 'Teamplayer', 'Einem Squad beigetreten.', '🛡️', 25, 'squad', 1);

CREATE TABLE IF NOT EXISTS member_daily_quests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  quest_key VARCHAR(50) NOT NULL,
  quest_date DATE NOT NULL,
  done TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_member_quest_date (member_id, quest_key, quest_date),
  INDEX idx_member_date (member_id, quest_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- v7.0: Wall — Stories (24h), Reaktionen, Entwürfe, Merken
-- ============================================================
CREATE TABLE IF NOT EXISTS wall_stories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  `text` VARCHAR(200) NOT NULL DEFAULT '',
  image_path VARCHAR(500) NOT NULL DEFAULT '',
  expires_at DATETIME NOT NULL,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_expires (expires_at),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wall_reactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  post_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  reaction ENUM('like', 'liebe', 'haha', 'wow', 'traurig', 'wuetend') NOT NULL DEFAULT 'like',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_post_member (post_id, member_id),
  INDEX idx_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wall_drafts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  content VARCHAR(500) NOT NULL DEFAULT '',
  image_url VARCHAR(500) NOT NULL DEFAULT '',
  video_url VARCHAR(500) NOT NULL DEFAULT '',
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wall_saved (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  post_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_member_post (member_id, post_id),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v7.0: Wall-Beiträge — anonym posten (Autor nur für Admins/Mods sichtbar).
ALTER TABLE wall_posts ADD COLUMN IF NOT EXISTS anonymous TINYINT(1) NOT NULL DEFAULT 0 AFTER image_path;

-- ============================================================
-- v7.0: Forum — Voting, Beste Antwort, Abos
-- ============================================================
CREATE TABLE IF NOT EXISTS forum_post_votes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  post_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  vote TINYINT NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_post_member (post_id, member_id),
  INDEX idx_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS forum_subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  topic_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_topic_member (topic_id, member_id),
  INDEX idx_topic (topic_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- v7.0: Squad-LFG, Clip-Likes/Kommentare, Umfragen, Wettbewerbe, Changelog
-- ============================================================
CREATE TABLE IF NOT EXISTS lfg_posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  game ENUM('Fortnite', 'Valorant', 'Minecraft', 'CS2', 'Rocket League') NOT NULL DEFAULT 'Fortnite',
  mode ENUM('Ranked', 'Casual', 'Turnier') NOT NULL DEFAULT 'Casual',
  `size` TINYINT UNSIGNED NOT NULL DEFAULT 2,
  skill VARCHAR(50) NOT NULL DEFAULT '',
  mic TINYINT(1) NOT NULL DEFAULT 0,
  region VARCHAR(50) NOT NULL DEFAULT '',
  note VARCHAR(200) NOT NULL DEFAULT '',
  expires_at DATETIME NOT NULL,
  status ENUM('open', 'closed') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_expires (expires_at),
  INDEX idx_game (game)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS clip_likes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clip_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_clip_member (clip_id, member_id),
  INDEX idx_clip (clip_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS clip_comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clip_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  content VARCHAR(500) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_clip (clip_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS polls (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  question TEXT NOT NULL,
  options TEXT NOT NULL,
  status ENUM('open', 'closed') NOT NULL DEFAULT 'open',
  ends_at DATETIME NULL DEFAULT NULL,
  created_by INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS poll_votes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  poll_id INT UNSIGNED NOT NULL,
  option_index INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_poll_member (poll_id, member_id),
  INDEX idx_poll (poll_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS competitions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  description TEXT NOT NULL,
  prize VARCHAR(200) NOT NULL DEFAULT '',
  ends_at DATETIME NULL DEFAULT NULL,
  winner_member_id INT UNSIGNED NULL DEFAULT NULL,
  status ENUM('open', 'closed') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS competition_entries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  competition_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_comp_member (competition_id, member_id),
  INDEX idx_comp (competition_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS changelog (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  `text` TEXT NOT NULL,
  version VARCHAR(20) NOT NULL DEFAULT '',
  `public` TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO changelog (title, `text`, version, `public`, created_at) VALUES
('v7.0 — Das große Super-Update', 'Gamification: Punkte-Shop, Haustiere, Glücksrad, 12 Mini-Spiele, 24 Badges, Login-Streak mit Tagesbonus. Wall & Community: Stories (24h), Onboarding-Checkliste, tägliche Aufgaben, wöchentliche Top 5, 6 Reaktionen, anonymes Posten, Spoiler, Entwürfe, Merken, Forum-Voting, Beste Antwort, Themen-Abos, Squad-LFG-Board, Clip-Upload, Profil-Tiefe (Cover, Farbe, Song, Signatur, Empfehlungs-Link, Daten-Export), Umfragen, Wettbewerbe, Changelog und Regel-Bestätigung.', '7.0', 1, NOW())
ON DUPLICATE KEY UPDATE title = VALUES(title);

-- ============================================================
-- v7.0: Neue Berechtigungen + Einstellungen
-- ============================================================
INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(1, 'shop_kaufen', 1), (1, 'clips_upload', 1), (1, 'games_play', 1), (1, 'polls_vote', 1), (1, 'competitions_join', 1), (1, 'lfg_post', 1),
(2, 'shop_kaufen', 1), (2, 'clips_upload', 1), (2, 'games_play', 1), (2, 'polls_vote', 1), (2, 'competitions_join', 1), (2, 'lfg_post', 1),
(3, 'shop_kaufen', 1), (3, 'clips_upload', 1), (3, 'games_play', 1), (3, 'polls_vote', 1), (3, 'competitions_join', 1), (3, 'lfg_post', 1),
(4, 'shop_kaufen', 1), (4, 'clips_upload', 1), (4, 'games_play', 1), (4, 'polls_vote', 1), (4, 'competitions_join', 1), (4, 'lfg_post', 1);

INSERT IGNORE INTO settings (`key`, `value`) VALUES
('feature_shop', '1'),
('feature_pets', '1'),
('feature_wheel', '1'),
('feature_games', '1'),
('feature_badges', '1'),
('feature_stories', '1'),
('feature_lfg', '1'),
('feature_polls', '1'),
('feature_competitions', '1'),
('rules_version', '1'),
('rules_text', 'Sei respektvoll zu anderen Mitgliedern. Kein Spam, keine Beleidigungen, keine unerlaubten Inhalte. Wer gegen die Regeln verstößt, kann verwarnt oder gesperrt werden.');

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.4.2')
ON DUPLICATE KEY UPDATE `value` = '7.4.2';

-- v7.4: SEO-Einstellungen (Core, System → SEO).
INSERT INTO settings (`key`, `value`) VALUES
('seo_meta_description', 'Rusher-Website – Gaming, Coding & Streaming Community: Mitglieder, Wall, Squads, Forum, Events und mehr. Jetzt Mitglied werden.'),
('seo_title_suffix', 'rusher2510 – Gaming, Coding & Streaming'),
('site_url', 'https://forum.rusher2510.de')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

-- v7.4.2: Impressum & Datenschutz (öffentliche Seiten, Footer-Links).
-- Name/Adresse/E-Mail bleiben PLATZHALTER ([Name hier eintragen] usw. —
-- keine Daten erfunden, bitte im Admin unter System → Einstellungen
-- ausfüllen; das Dashboard warnt, solange sie stehen).
-- impressum_text: Rechtstexte aus dem Impressum von test.srv-src.de
-- (Haftungsausschluss, Links, Urheberrechte, Rechtsverstöße + Generator-
-- Hinweis), angepasst auf rusher2510. datenschutz_text: vollständige
-- Erklärung (27 Abschnitte, Stand 10.12.2026), angepasst von
-- test.srv-src.de — u. a. kein Social Login, kein Push, kein reCAPTCHA
-- (Mathe-Captcha), Tickets nur sofern Plugin aktiv. Die c/o-Adresse
-- (IP-Management #9149, Hamburg) stammt aus der Vorlage und ist von
-- Florian noch zu prüfen/bestätigen (s. README). INSERT IGNORE, damit
-- ein Repair/Update Florians eigenen Text nie überschreibt.
INSERT IGNORE INTO settings (`key`, `value`) VALUES
('impressum_name', '[Name hier eintragen]'),
('impressum_adresse', '[Straße und Hausnummer, PLZ Ort]'),
('impressum_email', '[E-Mail-Adresse]'),
('impressum_text', 'Haftungsausschluss: Die Inhalte dieses Onlineangebotes wurden sorgfältig und nach unserem aktuellen Kenntnisstand erstellt, dienen jedoch nur der Information und entfalten keine rechtlich bindende Wirkung, sofern es sich nicht um gesetzlich verpflichtende Informationen (z. B. das Impressum, die Datenschutzerklärung, AGB oder verpflichtende Belehrungen von Verbrauchern) handelt. Wir behalten uns vor, die Inhalte vollständig oder teilweise zu ändern oder zu löschen, soweit vertragliche Verpflichtungen unberührt bleiben. Alle Angebote sind freibleibend und unverbindlich.

Links auf fremde Webseiten: Die Inhalte fremder Webseiten, auf die wir direkt oder indirekt verweisen, liegen außerhalb unseres Verantwortungsbereiches und wir machen sie uns nicht zu Eigen. Für alle Inhalte und Nachteile, die aus der Nutzung der in den verlinkten Webseiten aufrufbaren Informationen entstehen, übernehmen wir keine Verantwortung.

Urheberrechte und Markenrechte: Alle auf dieser Website dargestellten Inhalte, wie Texte, Fotografien, Grafiken, Marken und Warenzeichen sind durch die jeweiligen Schutzrechte (Urheberrechte, Markenrechte) geschützt. Die Verwendung, Vervielfältigung usw. unterliegen unseren Rechten oder den Rechten der jeweiligen Urheber bzw. Rechteinhaber.

Hinweise auf Rechtsverstöße: Sollten Sie innerhalb unseres Internetauftritts Rechtsverstöße bemerken, bitten wir Sie uns auf diese hinzuweisen. Wir werden rechtswidrige Inhalte und Links nach Kenntnisnahme unverzüglich entfernen.

Erstellt mit kostenlosem Datenschutz-Generator.de von Dr. Thomas Schwenke'),
('datenschutz_text', 'Datenschutzerklärung — rusher2510 (https://forum.rusher2510.de)

Stand: 10. Dezember 2026

1. Verantwortlicher

Verantwortlich für die Datenverarbeitung auf dieser Webseite ist:

c/o IP-Management #9149
Ludwig-Erhard-Straße 18
20459 Hamburg

E-Mail: [Datenschutz-Kontakt / E-Mail-Adresse]
Webseite: https://forum.rusher2510.de

2. Allgemeine Hinweise zur Datenverarbeitung

Der Schutz deiner persönlichen Daten ist uns wichtig. Wir behandeln personenbezogene Daten vertraulich und entsprechend den geltenden Datenschutzvorschriften, insbesondere der Datenschutz-Grundverordnung (DSGVO), sowie dieser Datenschutzerklärung.

Diese Webseite bietet neben öffentlich zugänglichen Inhalten verschiedene Community-Funktionen. Dazu gehören unter anderem Benutzerkonten, Profile, private Nachrichten, Chats, Foren, Gruppen, Pinnwände und weitere interaktive Funktionen.

Bei der Nutzung dieser Funktionen werden personenbezogene Daten verarbeitet, soweit dies zur Bereitstellung der jeweiligen Dienste erforderlich ist.

3. Hosting und Server-Log-Dateien

Diese Webseite wird auf einem externen Server betrieben.

Beim Aufruf der Webseite können durch den Webserver beziehungsweise den Hosting-Anbieter automatisch Informationen in sogenannten Server-Log-Dateien verarbeitet werden.

Dazu können insbesondere gehören:

- IP-Adresse des zugreifenden Geräts
- Datum und Uhrzeit des Zugriffs
- Aufgerufene Webseite beziehungsweise URL
- Übertragene Datenmenge
- Browsertyp und Browserversion
- Verwendetes Betriebssystem
- Referrer-URL
- HTTP-Statuscode

Die Verarbeitung erfolgt zur technischen Bereitstellung der Webseite, zur Sicherstellung des stabilen Betriebs sowie zur Erkennung und Abwehr von Angriffen.

Rechtsgrundlage: Art. 6 Abs. 1 lit. f DSGVO (berechtigtes Interesse).

Die Speicherung und Löschung dieser Daten richten sich nach den tatsächlichen Speicherfristen des Hosting-Anbieters und den gesetzlichen Aufbewahrungspflichten.

4. Cookies und lokale Speicherung

Unsere Webseite verwendet technisch notwendige Session-Cookies sowie lokale Speicherfunktionen des Browsers.

Diese werden insbesondere für folgende Zwecke verwendet:

- Aufrechterhaltung von Anmeldesitzungen
- Authentifizierung angemeldeter Mitglieder
- Schutz vor Cross-Site-Request-Forgery (CSRF)
- Speicherung bestimmter Einstellungen
- Speicherung der Bestätigung des Cookie-Hinweises
- Speicherung von Empfehlungsinformationen, sofern das Empfehlungsprogramm aktiviert ist

Der Cookie-Hinweis verwendet den lokalen Browserspeicher (Local Storage), um zu speichern, ob der Hinweis bereits bestätigt wurde.

Bei aktiviertem Empfehlungsprogramm kann zusätzlich ein Cookie mit einer Gültigkeit von bis zu 30 Tagen gesetzt werden.

Technisch notwendige Speicherungen erfolgen auf Grundlage der gesetzlichen Ausnahmen gemäß § 25 Abs. 2 TDDDG, soweit deren Voraussetzungen erfüllt sind.

Für nicht notwendige Cookies oder vergleichbare Speicherzugriffe wird eine vorherige Einwilligung eingeholt, sofern dies gesetzlich erforderlich ist.

5. Registrierung und Benutzerkonten

Besucher können sich auf unserer Webseite registrieren, sofern die Registrierung freigeschaltet ist.

Dabei können insbesondere folgende personenbezogene Daten erhoben und gespeichert werden:

- Benutzername
- E-Mail-Adresse
- Passwort (ausschließlich in gehashter Form)
- Anzeigename
- Profilbeschreibung
- Profilfarbe
- Registrierungszeitpunkt
- Weitere freiwillige Profilangaben

Je nach aktivierten Funktionen können zusätzliche Angaben verarbeitet werden, beispielsweise:

- Wohnort
- Geburtstag
- Lieblingsspiel
- Discord-Benutzername
- Persönlicher Webseitenlink
- Profilbild und Titelbild
- Benutzerdefinierte Profilfelder
- Benutzerstatus

Die Daten werden zur Erstellung und Verwaltung des Benutzerkontos sowie zur Bereitstellung der Community-Funktionen verwendet.

Rechtsgrundlage: Art. 6 Abs. 1 lit. b DSGVO.

Die Kontodaten werden grundsätzlich gespeichert, solange das Benutzerkonto besteht. Nach einer Kontolöschung werden personenbezogene Daten gelöscht, soweit keine gesetzlichen Aufbewahrungspflichten oder sonstigen berechtigten Gründe für eine weitere Speicherung bestehen.

6. Anmeldung und Kontosicherheit

Bei der Anmeldung werden die eingegebenen Zugangsdaten überprüft.

Zum Schutz der Benutzerkonten können folgende Sicherheitsfunktionen eingesetzt werden:

- Begrenzung fehlgeschlagener Anmeldeversuche
- Schutz vor automatisierten Anmeldeversuchen
- Zwei-Faktor-Authentifizierung
- Login-Historie, sofern aktiviert
- Erkennung mehrfacher Benutzerkonten, sofern aktiviert

Bei aktivierter Mehrfach-Konten-Erkennung können IP-Adressen beziehungsweise technische Geräteinformationen zur Erkennung möglicher Mehrfachregistrierungen miteinander verglichen werden.

Fehlgeschlagene und erfolgreiche Anmeldeversuche können abhängig von den aktivierten Funktionen protokolliert werden.

Rechtsgrundlage: Art. 6 Abs. 1 lit. f DSGVO (berechtigtes Interesse an der Sicherheit der Benutzerkonten und der Webseite).

7. Benutzerprofile und Community-Funktionen

Angemeldete Mitglieder können eigene Profile erstellen und verwalten.

Dazu gehören unter anderem:

- Profilbilder und Titelbilder
- Persönliche Beschreibungen
- Profilinformationen
- Freundeslisten
- Profilbesuche
- Pinnwandeinträge
- Kommentare und Reaktionen
- Geteilte Bilder und Videos
- Öffentliche Profilinformationen

Je nach persönlichen Sichtbarkeitseinstellungen können bestimmte Informationen anderen Mitgliedern angezeigt werden.

Bei der Nutzung dieser Funktionen werden die eingegebenen Inhalte dem jeweiligen Benutzerkonto zugeordnet.

Bitte beachte, dass Informationen, die du öffentlich in deinem Profil oder in Community-Bereichen veröffentlichst, von anderen Mitgliedern eingesehen und gegebenenfalls gespeichert werden können.

8. Pinnwand, Forum, Gruppen und Beiträge

Unsere Webseite bietet verschiedene Möglichkeiten zur Veröffentlichung und zum Austausch von Inhalten.

Dazu zählen:

- Pinnwandbeiträge
- Kommentare und Reaktionen
- Forenbeiträge und Antworten
- Gruppen und Gruppenbeiträge
- Umfragen
- Geteilte Bilder und Videos
- Hashtags und Beiträge
- Meldungen und Moderationsfunktionen

Bei der Nutzung dieser Funktionen werden die erstellten Inhalte zusammen mit der zugehörigen Benutzerkennung und dem jeweiligen Erstellungszeitpunkt gespeichert.

Die Verarbeitung erfolgt zur Bereitstellung der Community-Funktionen und zur Verwaltung der veröffentlichten Inhalte.

Rechtsgrundlage: Art. 6 Abs. 1 lit. b DSGVO sowie gegebenenfalls Art. 6 Abs. 1 lit. f DSGVO.

9. Private Nachrichten und Chat

Mitglieder können über die Webseite private Nachrichten austauschen und an öffentlichen beziehungsweise geschlossenen Chat-Channels teilnehmen.

Dabei werden insbesondere folgende Daten verarbeitet:

- Absender und Empfänger
- Nachrichteninhalte
- Zeitpunkte der Nachrichten
- Zugehörigkeit zu Chat-Unterhaltungen
- Gelesen- und Ungelesen-Status
- Reaktionen auf Nachrichten
- Anhänge und Medien

Je nach aktivierten Erweiterungen können außerdem Sprachnachrichten, Bilder, GIFs und weitere Dateianhänge übertragen werden.

Private Nachrichten sind für die jeweiligen Gesprächsteilnehmer bestimmt. Administratoren und Moderatoren können im Rahmen ihrer tatsächlichen Berechtigungen und der Moderationsfunktionen Zugriff auf bestimmte Inhalte erhalten.

Rechtsgrundlage: Art. 6 Abs. 1 lit. b DSGVO sowie gegebenenfalls Art. 6 Abs. 1 lit. f DSGVO.

10. Profilbesucher und Online-Status

Sofern die entsprechenden Funktionen aktiviert sind, können Profilaufrufe und Online-Aktivitäten verarbeitet werden.

Dabei können unter anderem folgende Informationen gespeichert werden:

- Aufgerufenes Benutzerprofil
- Kennung des Besuchers
- Zeitpunkt des Profilbesuchs
- Online- beziehungsweise Aktivitätsstatus

Die Profilbesucher-Funktion kann einen Unsichtbar-Modus sowie eine automatische Löschung von Einträgen nach einem festgelegten Zeitraum unterstützen.

11. Ticketsystem und Support

Sofern das Tickets-Plugin aktiviert ist, kann unsere Webseite ein integriertes Ticketsystem zur Bearbeitung von Supportanfragen bereitstellen.

Wenn du ein Support-Ticket erstellst, werden die darin enthaltenen Informationen verarbeitet.

Dazu können gehören:

- Benutzerkennung
- Betreff und Beschreibung
- Nachrichten innerhalb des Tickets
- Anhänge
- Erstellungszeitpunkt
- Bearbeitungsstatus
- Antworten des Support-Teams

Die Daten werden ausschließlich zur Bearbeitung der jeweiligen Anfrage und zur Dokumentation des Vorgangs verwendet.

Rechtsgrundlage: Art. 6 Abs. 1 lit. b DSGVO beziehungsweise Art. 6 Abs. 1 lit. f DSGVO.

12. Hochgeladene Dateien und Medien

Mitglieder können abhängig von den verfügbaren Funktionen Dateien und Medien hochladen.

Hierzu gehören beispielsweise:

- Profilbilder
- Titelbilder
- Pinnwandbilder
- Chat-Anhänge
- Sprachnachrichten
- Videos und Clips
- Weitere unterstützte Mediendateien

Die hochgeladenen Dateien werden auf dem für die Webseite verwendeten Server gespeichert und können abhängig von der jeweiligen Funktion anderen Mitgliedern angezeigt werden.

Die Dateien werden grundsätzlich so lange gespeichert, wie sie für den jeweiligen Zweck benötigt werden oder dem Benutzerkonto zugeordnet sind.

Bei einer Kontolöschung werden zugehörige Dateien gelöscht, soweit keine gesetzlichen oder sonstigen berechtigten Gründe für eine weitere Speicherung bestehen.

13. Social Login und externe Anmeldedienste

Eine Anmeldung über externe Dienste (z. B. Discord, Google, GitHub) wird auf dieser Webseite derzeit nicht angeboten.

14. Twitch, YouTube und Spotify

Auf unserer Webseite können Inhalte externer Medienplattformen eingebunden werden.

Hierzu können insbesondere gehören:

- Twitch-Livestreams und Twitch-Chats
- YouTube-Videos
- Spotify-Musik und Inhalte

Beim Aufruf einer Seite mit entsprechenden Einbindungen kann eine Verbindung zu den Servern der jeweiligen Anbieter hergestellt werden.

Dabei können insbesondere die IP-Adresse, Browserinformationen und weitere technische Informationen übertragen werden.

Die Anbieter können außerdem eigene Cookies oder vergleichbare Technologien einsetzen.

Die Einbindung solcher Inhalte erfolgt nur im Rahmen der jeweils geltenden datenschutzrechtlichen Anforderungen. Soweit eine Einwilligung erforderlich ist, muss diese vor der Übertragung an den Drittanbieter eingeholt werden.

Weitere Informationen findest du in den Datenschutzbestimmungen der jeweiligen Anbieter.

15. GitHub-Projekte und RSS-News

Unsere Webseite kann öffentliche Projektinformationen über die GitHub-API abrufen.

Hierbei können beispielsweise folgende Informationen abgerufen werden:

- Projektname
- Beschreibung
- Programmiersprache
- Sterne und Forks
- Weitere öffentliche Repository-Informationen

Darüber hinaus können externe RSS-Feeds eingebunden werden.

Die RSS-Inhalte werden serverseitig abgerufen und auf unserer Webseite dargestellt.

Beim Abruf externer Inhalte kann eine Verbindung zu den Servern der jeweiligen Anbieter hergestellt werden. Dabei können technische Informationen über den Server unserer Webseite übertragen werden.

Es gelten ergänzend die Datenschutzbestimmungen der jeweiligen Drittanbieter.

16. Discord- und Telegram-Integration

Sofern aktiviert, können bestimmte Funktionen unserer Webseite mit Discord oder Telegram verbunden werden.

Hierbei können beispielsweise folgende Inhalte übertragen werden:

- Community-Beiträge
- Forenbeiträge
- Ticketinformationen
- Benachrichtigungen
- Neuigkeiten
- Weitere vom Administrator konfigurierte Ereignisse

Die Übertragung erfolgt über die jeweils eingerichteten Schnittstellen und Webhooks.

Soweit personenbezogene Daten an Discord oder Telegram übertragen werden, erfolgt dies im Rahmen der jeweiligen Integration und ihrer konkreten Konfiguration.

Es gelten zusätzlich die Datenschutzbestimmungen der jeweiligen Anbieter.

17. Push-Benachrichtigungen

Push-Benachrichtigungen werden derzeit nicht angeboten.

18. Google reCAPTCHA

Google reCAPTCHA wird nicht verwendet. Zum Schutz vor automatisierten Anfragen setzen wir eine Rechenaufgabe (Mathe-Captcha) ein.

19. Besucherstatistik

Sofern das Statistik-Modul aktiviert ist, werden Seitenaufrufe zur Auswertung der Webseiten-Nutzung erfasst.

Dabei wird insbesondere die aufgerufene URL beziehungsweise ein gekürzter Pfad gespeichert.

Die Statistik dient der Auswertung der Nutzung und der Verbesserung unseres Angebots.

Die im Anwendungscode vorhandene Besucherstatistik speichert Seitenaufrufe und entfernt entsprechende Einträge nach 90 Tagen.

Eine weitergehende Verarbeitung, insbesondere die Zusammenführung mit anderen Informationen, erfolgt nur, wenn entsprechende Funktionen tatsächlich aktiviert sind.

Rechtsgrundlage: Art. 6 Abs. 1 lit. f DSGVO, soweit die Voraussetzungen eines berechtigten Interesses vorliegen.

20. Kontaktaufnahme

Du kannst uns über das Kontaktformular auf dieser Webseite (kontakt.php) oder per E-Mail kontaktieren.

Wenn du uns kontaktierst, werden die von dir übermittelten Angaben verarbeitet.

Hierzu gehören insbesondere:

- E-Mail-Adresse
- Name, sofern angegeben
- Inhalt der Nachricht
- Zeitpunkt der Kontaktaufnahme
- Weitere freiwillig übermittelte Informationen

Beim Kontaktformular werden zusätzlich deine IP-Adresse und der Bearbeitungsstatus deiner Anfrage gespeichert.

Die Daten werden ausschließlich zur Bearbeitung deiner Anfrage verwendet.

Rechtsgrundlage: Art. 6 Abs. 1 lit. b DSGVO, sofern die Anfrage mit einem Vertragsverhältnis zusammenhängt, andernfalls Art. 6 Abs. 1 lit. f DSGVO oder Art. 6 Abs. 1 lit. a DSGVO, sofern eine Einwilligung erforderlich ist.

21. Datensicherheit

Wir setzen technische und organisatorische Sicherheitsmaßnahmen ein, um personenbezogene Daten vor unbefugtem Zugriff, Verlust, Manipulation und Missbrauch zu schützen.

Hierzu gehören unter anderem:

- Passwort-Hashing
- Geschützte Anmeldesitzungen
- CSRF-Schutz
- Zugriffsbeschränkungen
- Rollen- und Berechtigungssystem
- Begrenzung von Anmeldeversuchen
- Sicherheits-Header
- Schutz vor unzulässigen Dateiuploads

Die Datenübertragung erfolgt bei Verwendung einer HTTPS-Verbindung verschlüsselt.

22. Empfänger und Weitergabe von Daten

Personenbezogene Daten werden grundsätzlich nicht zu Werbezwecken verkauft.

Eine Weitergabe kann erfolgen, soweit dies zur Bereitstellung unserer Webseite erforderlich ist oder eine gesetzliche Verpflichtung besteht.

Mögliche Empfänger sind:

- Hosting- und Serveranbieter
- Technische Dienstleister
- Datenbank- und Infrastrukturbetreiber
- Medienplattformen
- Discord und Telegram, sofern entsprechende Integrationen aktiviert sind

Eine Übermittlung in Staaten außerhalb der Europäischen Union beziehungsweise des Europäischen Wirtschaftsraums kann bei der Nutzung bestimmter Drittanbieter nicht ausgeschlossen werden.

Eine solche Übermittlung erfolgt nur unter Beachtung der gesetzlichen Voraussetzungen der Art. 44 ff. DSGVO.

23. Speicherdauer und Löschung

Personenbezogene Daten werden nur so lange gespeichert, wie dies für den jeweiligen Verarbeitungszweck erforderlich ist.

Nach Wegfall des jeweiligen Zwecks werden die Daten gelöscht, sofern keine gesetzlichen Aufbewahrungspflichten oder sonstigen rechtlichen Gründe entgegenstehen.

Die konkreten Speicherfristen können je nach Datenart und Funktion unterschiedlich sein.

24. Deine Rechte als betroffene Person

Du hast im Rahmen der gesetzlichen Voraussetzungen folgende Rechte:

- Auskunft (Art. 15 DSGVO): Du kannst Auskunft über deine gespeicherten personenbezogenen Daten verlangen.
- Berichtigung (Art. 16 DSGVO): Du kannst unrichtige Daten berichtigen lassen.
- Löschung (Art. 17 DSGVO): Du kannst die Löschung deiner personenbezogenen Daten verlangen.
- Einschränkung (Art. 18 DSGVO): Du kannst unter bestimmten Voraussetzungen die Verarbeitung einschränken lassen.
- Datenübertragbarkeit (Art. 20 DSGVO): Du kannst deine Daten in einem gängigen maschinenlesbaren Format erhalten.
- Widerspruch (Art. 21 DSGVO): Du kannst einer Verarbeitung widersprechen, sofern die gesetzlichen Voraussetzungen vorliegen.
- Widerruf (Art. 7 Abs. 3 DSGVO): Eine erteilte Einwilligung kannst du jederzeit mit Wirkung für die Zukunft widerrufen.

Zur Ausübung deiner Rechte kannst du dich jederzeit über die oben angegebene Kontaktadresse an uns wenden.

25. Beschwerderecht bei einer Datenschutzaufsichtsbehörde

Du hast das Recht, dich bei einer zuständigen Datenschutzaufsichtsbehörde über die Verarbeitung deiner personenbezogenen Daten zu beschweren.

Eine Übersicht der Datenschutzaufsichtsbehörden findest du unter: https://www.datenschutzkonferenz-online.de/

26. Automatisierte Entscheidungsfindung

Eine ausschließlich automatisierte Entscheidungsfindung einschließlich Profiling im Sinne des Art. 22 DSGVO findet nach dem vorgesehenen Betriebskonzept nicht statt.

Automatisierte technische Sicherheits- und Moderationsfunktionen können jedoch eingesetzt werden, beispielsweise zur Erkennung von Spam, zur Begrenzung von Anmeldeversuchen oder zur Unterstützung der Moderation.

27. Änderungen dieser Datenschutzerklärung

Wir behalten uns vor, diese Datenschutzerklärung anzupassen, wenn sich technische Funktionen, gesetzliche Vorgaben oder die Art der Datenverarbeitung ändern.

Es gilt jeweils die auf dieser Webseite veröffentlichte aktuelle Fassung.

Letzte Aktualisierung: 10. Dezember 2026');

-- ============================================================
-- v7.0 Paket C (historisch): Private Chats & Gruppen-Chats.
-- Die Tabellen (private_messages, chat_groups, chat_group_messages,
-- message_reactions, chat_typing alt, chat_mutes, chat_group_reads,
-- chat_channel_reads, chat_hidden_conversations) wurden in v8.1.0
-- durch das neue Chat-System ersetzt (siehe v8.1.0-Abschnitt unten,
-- chat_rooms/chat_messages/…). Hier bleibt nur die Meldungs-Erweiterung.
ALTER TABLE reports MODIFY target_type ENUM('profil', 'gaestebuch', 'wall', 'feedback', 'frage', 'forum_thema', 'forum_antwort', 'gruppe', 'nachricht', 'chat_nachricht', 'apk') NOT NULL;
ALTER TABLE reports ADD COLUMN IF NOT EXISTS target_kind VARCHAR(20) NOT NULL DEFAULT '' AFTER target_id;

-- ============================================================
-- v7.3: Plugin Manager (Tabelle `integrations`, intern so benannt)
-- Kern-Plugins als Seeds (INSERT IGNORE, damit ein Repair-Lauf
-- bestehende Einstellungen NICHT zurücksetzt). Der Status von
-- Feature-Schaltern wird zur Laufzeit aus den feature_*-Settings gelesen,
-- nicht aus dieser Tabelle — die Seeds dienen der Übersicht im Admin.
-- ============================================================
CREATE TABLE IF NOT EXISTS integrations (
  id VARCHAR(100) NOT NULL PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  version VARCHAR(20) NOT NULL DEFAULT '1.0',
  description VARCHAR(500) NOT NULL DEFAULT '',
  category VARCHAR(50) NOT NULL DEFAULT 'community',
  status ENUM('aktiv', 'inaktiv') NOT NULL DEFAULT 'inaktiv',
  source ENUM('core', 'upload') NOT NULL DEFAULT 'core',
  admin_nav TEXT NULL,
  autoload TEXT NULL,
  deploy_mapping TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO integrations (id, name, version, description, category, status, source) VALUES
('feature_wartungsmodus', 'Wartungsmodus', '7.3', 'Seite für Gäste/Mitglieder sperren (Panel-Admins kommen weiter rein). Wird unter System → Einstellungen verwaltet.', 'system', 'aktiv', 'core'),
('feature_broadcast_ticker', 'Ankündigungs-Leiste', '7.3', 'Aktive Ankündigung als Banner oben auf jeder Seite (Admin → Ankündigungen).', 'inhalt_design', 'aktiv', 'core'),
('feature_countdown', 'Countdown', '7.3', 'Zählt auf der Startseite zum nächsten Event herunter (Tage / Stunden / Minuten).', 'inhalt_design', 'aktiv', 'core'),
('feature_online_zaehler', 'Online-Zähler', '7.3', 'Zeigt auf der Startseite „Jetzt online".', 'community', 'aktiv', 'core'),
('feature_wochen_statistik', 'Wochen-Statistik', '7.3', 'Zeigt auf der Startseite die Zahlen dieser Woche.', 'community', 'aktiv', 'core'),
('feature_wortfilter', 'Wortfilter', '7.3', 'Sperrt festgelegte Wörter in Wall, Forum, Chat und Gästebuch.', 'moderation', 'aktiv', 'core'),
('feature_rate_limit', 'Flood-Schutz (Rate-Limit)', '7.3', 'Max. 1 Beitrag je 10 Sekunden und max. 3 Registrierungen je Stunde je IP.', 'sicherheit', 'aktiv', 'core'),
('feature_auto_mod', 'Auto-Mod', '7.3', 'Neue Beiträge mit gesperrten Wörtern werden automatisch ausgeblendet statt abgelehnt.', 'moderation', 'aktiv', 'core'),
('feature_empfehlungsprogramm', 'Empfehlungsprogramm', '7.3', 'Referral-Link je Mitglied (registrieren.php?ref=benutzername), +25 Punkte je Werbung.', 'community', 'aktiv', 'core'),
('feature_besucher_statistik', 'Besucher-Statistik', '7.3', 'Zählt Seitenaufrufe je Tag (Tabelle visitor_stats).', 'system', 'aktiv', 'core'),
('feature_konfetti', 'Konfetti bei Levelaufstieg', '7.3', 'Kleiner Konfetti-Effekt, wenn ein Mitglied ein neues Level erreicht.', 'inhalt_design', 'aktiv', 'core'),
('feature_darkmode_toggle', 'Darkmode-Umschalter', '7.3', 'Ein Umschalter für Mitglieder ist nicht vorgesehen: Das Design regelt der Theme-Manager.', 'inhalt_design', 'aktiv', 'core'),
('feature_custom_css', 'Eigenes CSS (Custom CSS)', '7.3', 'Admin kann eigenes CSS in ein Feld schreiben, das im aktiven Theme geladen wird.', 'inhalt_design', 'aktiv', 'core'),
('feature_push', 'Push-Benachrichtigungen', '7.3', 'Echte Push-Meldungen an den Browser brauchen einen externen Dienst — noch nicht eingebaut.', 'externe_dienste', 'aktiv', 'core'),
('theme_manager', 'Theme-Manager', '7.3', 'Nur ein Theme aktiv (Standard: Primetime hell). Eigene Themes als ZIP hochladbar.', 'inhalt_design', 'aktiv', 'core'),
('update_manager', 'Update-Manager', '7.3', 'Zeigt GitHub-Releases an, legt Backups an und installiert Updates mit einem Klick. Kein Token nötig, mit Codeload-Fallback.', 'system', 'aktiv', 'core'),
('sicherheit_2fa', 'Sicherheit & 2FA', '7.3', 'TOTP-2FA für Admin und Mitglieder, Login-Sperre, Sessions, Login-Verlauf, Audit-Log.', 'sicherheit', 'aktiv', 'core'),
('forum', 'Forum', '7.3', 'Kategorien, Themen und Antworten mit Voting, bester Antwort und Abos.', 'community', 'aktiv', 'core'),
('events', 'Events & Giveaways', '7.3', 'Events mit Anmeldung und Gewinnspiele mit Ziehung.', 'community', 'aktiv', 'core'),
('shop', 'Punkte-Shop', '7.3', 'Namensfarben, Titel, Profilrahmen und mehr gegen Punkte.', 'community', 'aktiv', 'core'),
('pets', 'Haustiere', '7.3', '8 Haustiere mit Seltenheiten, Füttern und Punkte-Bonus.', 'community', 'aktiv', 'core'),
('spiele', 'Mini-Spiele', '7.3', '12 Mini-Spiele mit Bestenlisten und Tages-Punkte-Limit.', 'community', 'aktiv', 'core'),
('badges', 'Badges', '7.3', '24 Badges mit Fortschritt und automatischer Vergabe.', 'community', 'aktiv', 'core'),
('chat', 'Private Chats & Chat-Leiste', '7.3', 'Private Chats und Gruppen-Chats mit Chat-Leiste unten auf jeder Seite, max. 3 Fenster.', 'community', 'aktiv', 'core'),
('wall', 'Wall', '7.3', 'Beiträge mit Reaktionen, Kommentaren, Stories (24h), Hashtags und Bild-Upload.', 'community', 'aktiv', 'core'),
('squads', 'Squads & LFG', '7.3', 'Persistente Squads mit eigener Wall und LFG-Board für spontane Runden.', 'community', 'aktiv', 'core'),
('umfragen', 'Umfragen', '7.3', 'Umfragen mit Abstimmung und Ergebnis-Anzeige.', 'community', 'aktiv', 'core'),
('wettbewerbe', 'Wettbewerbe', '7.3', 'Wettbewerbe mit Teilnahme und Gewinner-Ziehung durch den Admin.', 'community', 'aktiv', 'core'),
('clips', 'Clips', '7.3', 'Kurze Video-Clips (MP4/WebM, max. 50 MB) mit Likes und Kommentaren.', 'inhalt_design', 'aktiv', 'core'),
('newsletter', 'Newsletter', '7.3', 'Newsletter-Anmeldung mit CSV-Export der Abonnenten.', 'externe_dienste', 'aktiv', 'core'),
('export_backup', 'Export & Backup', '7.3', 'CSV-/SQL-Export und Backups von Datenbank + Dateien.', 'system', 'aktiv', 'core');

-- v7.3: Changelog-Einträge für v7.1/v7.2/v7.3 (nur anlegen, wenn die
-- Version noch nicht vorhanden ist — kein Dubletten bei Repair).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.1 — Design-Update', 'Reines Design-Update: einheitliches Design-System in allen Themes, kompaktere Schrift, moderner Header, echte Chat-Blasen mit Avatar und deutscher Uhrzeit, dunkle Chat-Panels, Emoji-Picker, reparierter Shoutbox-Kanalfilter und „Mehr laden" in der Shoutbox.', '7.1', 1, '2026-12-10 03:36:00'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.1');
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.2 — Design-Neubau 1:1 nach Primetime', 'Design-Neubau nach dem Look von test.srv-src.de: helles Lavendel-Weiß als Standard-Theme Primetime, Profil komplett neu ohne Statistik-Grid mit Details-Karte, Cover und Avatar mit Verlauf-Ring, Composer auf der Wall ganz oben, kleinerer Chat-Button, Forum mit schönem Leerzustand.', '7.2', 1, '2026-12-10 11:51:00'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.2');
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.3 — Plugin Manager & 20 Plugins', 'Neuer Plugin Manager (System → Plugin Manager): Kern-Funktionen und hochgeladene Plugins an einer Stelle, ZIP-Upload mit plugin.json (Hauptformat) oder integration.json, Suche und Filter. Diagnose-Selbsttest ausgebaut (107 Tabellen, Spalten-, Query- und Funktions-Checks, Plugins-Tabelle, System-Info). Punkte-Shop ausgebaut (39 Artikel), APK-Downloads, Forum-Upload + Forum-Design neu, Berechtigungs-Manager ausgebaut, 20 Plugins (Discord, Telegram, Twitch, Adventskalender, Frage des Tages, Tickets, Quiz-Editor u. v. m.). „Was ist neu" zeigt jetzt auch neue Artikel, Mitglieder, Events, Changelog-Einträge und Forum-Themen; der Footer-Link führt auf den echten Changelog.', '7.3', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.3');
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.3.1 — Hotfix: fehlgeschlagenes Update repariert', 'Hotfix für das abgebrochene Update v7.2 → v7.3: Die Benachrichtigungs-Typen poll, competition, badge, wheel, streak und group_message aus v7.2 wurden in der v7.3-Migration versehentlich gestrichen — mit vorhandenen Badge-/Streak-/Glücksrad-Benachrichtigungen brach die Migration mit Warning 1265 ab und die Datenbank blieb halb aktualisiert. v7.3.1 stellt alle Typen wieder her, vervollständigt halb aktualisierte Datenbanken und zeigt nach einer fehlgeschlagenen Migration nicht mehr fälschlich die neue Version an.', '7.3.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.3.1');
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.4 — SEO-Update', 'SEO-Update nach dem Seobility-Check (On-page 73 %): zentrales SEO-Modul (Meta-Description, lange Titel, Canonical, Robots, Open Graph, Twitter Cards, Favicon, JSON-LD), echte robots.txt und Sitemap nur mit öffentlichen URLs, SEO-Text „Über die Community" auf der Startseite, weniger fette Tags, Admin-Seite System → SEO und SEO-Gruppe in der Diagnose.', '7.4', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.4');
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.4.1 — Hotfix: Sitemap, Diagnose, Impressum & Punkte', 'Hotfix nach dem Live-Audit vom 10.12.2026: Sitemap liegt jetzt als echte statische Datei vor (nginx ignoriert .htaccess-Rewrites — /sitemap.xml lieferte vorher die Startseite statt XML) und wird bei jedem Speichern von Artikeln, News, Events und Forum-Kategorien neu erzeugt, dazu ein Button unter System → SEO. Die Diagnose-SEO-Gruppe zeigte „fehlt" auch bei bestandenen Checks — behoben. Neue öffentliche Seiten Impressum und Datenschutz (Footer-Links, Inhalt unter System → Einstellungen). Feedback-Status werden wieder korrekt angezeigt, Haustier-Seltenheit heißt jetzt „Gewöhnlich" statt „Gewoehnlich", der Hero zeigt bei wenigen Mitgliedern die genaue Zahl, doppelte Links/Footer-Einträge entfernt und Badges (z. B. „Diskutant" +25) werden jetzt sofort beim Forum-Beitrag vergeben statt erst beim nächsten badges.php-Besuch.', '7.4.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.4.1');
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.4.2 — Footer neu, Kontakt & Einspruch, Datenschutz komplett', 'Footer neu gruppiert wie bei Primetime (Seiten, Rechtliches, Folgen mit echten GitHub/Twitch/YouTube/Discord-Links). Zwei neue öffentliche Seiten: Kontaktformular (kontakt.php, Mathe-Captcha, Admin unter Inhalte → Kontaktanfragen) und Einspruch gegen Sperre (einspruch.php, Admin unter Community → Einsprüche, kein automatisches Entsperren). Datenschutzerklärung komplett (27 Abschnitte, Stand 10.12.2026, angepasst von test.srv-src.de: kein Social Login, kein Push, kein reCAPTCHA, Tickets nur sofern Plugin aktiv) und Impressum-Rechtstexte übernommen — Name/Adresse/E-Mail bleiben Platzhalter, die c/o-Adresse in der Datenschutzerklärung ist von Florian zu prüfen. Neue Diagnose-Gruppe „Rechtliches". „Frage des Tages" bewusst nicht im Footer verlinkt (Plugin inaktiv).', '7.4.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.4.2');

-- ============================================================
-- v7.3: Shop-Ausbau — neue Typen + 20 neue Artikel (insgesamt 39).
-- ============================================================
ALTER TABLE shop_items MODIFY `type` ENUM('name_color', 'title', 'frame', 'glow', 'freezer', 'background', 'animated_color', 'chat_effect', 'booster', 'custom_title', 'badge', 'emoji_pack') NOT NULL;
INSERT IGNORE INTO shop_items (slug, name, `type`, price, `value`, description, season) VALUES
('farbe-tuerkis', 'Namensfarbe Türkis', 'name_color', 25, '#06b6d4', 'Dein Name leuchtet türkis.', ''),
('farbe-orange', 'Namensfarbe Orange', 'name_color', 25, '#ea580c', 'Dein Name leuchtet orange.', ''),
('titel-frisch-dabei', 'Titel „Frisch dabei“', 'title', 50, 'Frisch dabei', 'Titel unter deinem Namen.', ''),
('rahmen-einfach', 'Profilrahmen Einfach', 'frame', 75, 'simple', 'Einfacher Profilrahmen ums Profilbild.', ''),
('emoji-pack-starter', 'Emoji-Pack Starter', 'emoji_pack', 50, 'starter', '12 extra Emojis im Emoji-Picker (🦄🐉👑💎🌈🎃🎄⛄🔮⚡🍀🎲).', ''),
('hintergrund-lavendel', 'Profilhintergrund Lavendel', 'background', 200, 'linear-gradient(135deg,#e0e7ff,#f5f3ff)', 'Lavendel-Hintergrund für dein Profil.', ''),
('hintergrund-sonnenuntergang', 'Profilhintergrund Sonnenuntergang', 'background', 350, 'linear-gradient(135deg,#f97316,#ec4899,#8b5cf6)', 'Sonnenuntergang-Hintergrund für dein Profil.', ''),
('hintergrund-ozean', 'Profilhintergrund Ozean', 'background', 500, 'linear-gradient(135deg,#0ea5e9,#2563eb,#1e3a8a)', 'Ozean-Hintergrund für dein Profil.', ''),
('hintergrund-wald', 'Profilhintergrund Wald', 'background', 500, 'linear-gradient(135deg,#22c55e,#166534,#052e16)', 'Wald-Hintergrund für dein Profil.', ''),
('hintergrund-mitternacht', 'Profilhintergrund Mitternacht', 'background', 800, 'linear-gradient(135deg,#0f172a,#7c3aed,#0f172a)', 'Mitternacht-Hintergrund für dein Profil.', ''),
('anim-feuer', 'Animierte Namensfarbe Feuer', 'animated_color', 500, 'fire', 'Animierte Feuer-Namensfarbe.', ''),
('anim-ozean', 'Animierte Namensfarbe Ozean', 'animated_color', 800, 'ocean', 'Animierte Ozean-Namensfarbe.', ''),
('anim-gold', 'Animierte Namensfarbe Gold', 'animated_color', 1500, 'gold', 'Animierte Gold-Namensfarbe.', ''),
('chat-blau', 'Chat-Effekt Blau', 'chat_effect', 300, '#2563eb', 'Deine Chat-Nachrichten in Blau.', ''),
('chat-lila', 'Chat-Effekt Lila', 'chat_effect', 300, '#9333ea', 'Deine Chat-Nachrichten in Lila.', ''),
('chat-gold', 'Chat-Effekt Gold', 'chat_effect', 300, '#d97706', 'Deine Chat-Nachrichten in Gold.', ''),
('punkte-booster', 'Punkte-Booster (24h)', 'booster', 400, 'booster', 'Doppelte Punkte für 24 Stunden.', ''),
('eigener-titel', 'Eigener Titel', 'custom_title', 1000, 'custom_title', 'Wähle deinen eigenen Titel frei (in Profil bearbeiten).', ''),
('badge-shop-vip', 'Exklusives Badge „Shop-VIP“', 'badge', 500, 'badge-vip', 'Exklusives Badge — nur im Shop erhältlich.', ''),
('badge-shop-legende', 'Exklusives Badge „Shop-Legende“', 'badge', 2000, 'badge-legende', 'Exklusives Badge — nur im Shop erhältlich.', '');

-- v7.3: Exklusive Shop-Badges + Advents-Badge (rule_key '' = keine
-- Auto-Vergabe; sie kommen nur über den Shop bzw. den Adventskalender).
INSERT IGNORE INTO badges (slug, name, description, icon, points, rule_key, rule_value) VALUES
('badge-vip', 'Shop-VIP', 'Exklusives Badge aus dem Punkte-Shop.', '🛍️', 0, '', 0),
('badge-legende', 'Shop-Legende', 'Exklusives Badge aus dem Punkte-Shop.', '👑', 0, '', 0),
('advent-2026', 'Adventskalender', 'Alle 24 Türchen im Adventskalender geöffnet.', '🎄', 50, '', 0);

-- v7.3: Punkte-Booster — Ende der Verdopplung (24h nach Kauf).
ALTER TABLE members ADD COLUMN IF NOT EXISTS booster_until DATETIME NULL DEFAULT NULL AFTER streak_freezer;

-- ============================================================
-- v7.3: APK-Downloads
-- ============================================================
CREATE TABLE IF NOT EXISTS apks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  version VARCHAR(30) NOT NULL DEFAULT '1.0.0',
  description TEXT NOT NULL,
  file_path VARCHAR(255) NOT NULL DEFAULT '',
  file_size INT UNSIGNED NOT NULL DEFAULT 0,
  icon_path VARCHAR(255) NOT NULL DEFAULT '',
  status ENUM('waiting', 'approved', 'rejected') NOT NULL DEFAULT 'waiting',
  downloads INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS apk_versions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  apk_id INT UNSIGNED NOT NULL,
  version VARCHAR(30) NOT NULL DEFAULT '1.0.0',
  file_path VARCHAR(255) NOT NULL DEFAULT '',
  file_size INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_apk (apk_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS apk_downloads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  apk_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NULL DEFAULT NULL,
  ip_hash CHAR(64) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_apk (apk_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- v7.3: Forum-Anhänge + Aufrufe + Kategorie-Icon
-- ============================================================
CREATE TABLE IF NOT EXISTS forum_attachments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  topic_id INT UNSIGNED NOT NULL,
  post_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  filename VARCHAR(255) NOT NULL DEFAULT '',
  original_name VARCHAR(255) NOT NULL DEFAULT '',
  file_size INT UNSIGNED NOT NULL DEFAULT 0,
  mime VARCHAR(100) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_post (post_id),
  INDEX idx_topic (topic_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS views INT UNSIGNED NOT NULL DEFAULT 0 AFTER last_post_at;
ALTER TABLE forum_categories ADD COLUMN IF NOT EXISTS icon VARCHAR(10) NOT NULL DEFAULT '💬' AFTER description;

-- v7.3: Meldungen auch für APKs.
ALTER TABLE reports MODIFY target_type ENUM('profil', 'gaestebuch', 'wall', 'feedback', 'frage', 'forum_thema', 'forum_antwort', 'gruppe', 'nachricht', 'chat_nachricht', 'apk') NOT NULL;

-- v7.3: Event-Warteliste (Status 'waitlist').
ALTER TABLE event_registrations MODIFY status ENUM('registered', 'cancelled', 'waitlist') NOT NULL DEFAULT 'registered';

-- v7.3.1 (Hotfix): Benachrichtigungs-Typen — v7.3 hat hier die v7.2-Typen
-- poll, competition, badge, wheel, streak, group_message gestrichen, sodass
-- ein Update von v7.2 mit vorhandenen Badge-/Streak-/Glücksrad-Zeilen mit
-- Warning 1265 abbrach. Die Liste enthält jetzt ALLE v7.2-Typen + die
-- v7.3-Typen (event_reminder, event_waitlist) + apk_approved, ticket_reply,
-- quiz_approved (APK-/Ticket-/Quiz-Freigaben).
ALTER TABLE notifications MODIFY type ENUM('friend_request', 'friend_accepted', 'wall_like', 'wall_repost', 'wall_comment', 'comment_like', 'profile_answer', 'feedback_status', 'private_message', 'forum_reply', 'giveaway_win', 'poll', 'competition', 'badge', 'wheel', 'streak', 'group_message', 'event_reminder', 'event_waitlist', 'apk_approved', 'ticket_reply', 'quiz_approved') NOT NULL DEFAULT 'wall_like';

-- v7.3: Neue Berechtigung 'apk_upload' — Admin, Moderator, VIP, Member.
INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(1, 'apk_upload', 1), (2, 'apk_upload', 1), (3, 'apk_upload', 1), (4, 'apk_upload', 1);

-- ============================================================
-- v7.3: Berechtigungs-Meta (deutsche Namen/Beschreibungen, 58 Schlüssel)
-- ============================================================
CREATE TABLE IF NOT EXISTS permission_meta (
  permission_key VARCHAR(50) NOT NULL PRIMARY KEY,
  category VARCHAR(30) NOT NULL DEFAULT 'system',
  name_de VARCHAR(120) NOT NULL DEFAULT '',
  description_de VARCHAR(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO permission_meta (permission_key, category, name_de, description_de) VALUES
('admin_panel', 'admin', 'Admin-Panel-Zugang', 'Darf das Admin-Panel öffnen (nur Admin-Gruppe).'),
('admin.settings', 'admin', 'Einstellungen ändern', 'Darf System-Einstellungen ändern (nur Admin-Gruppe).'),
('admin.users', 'admin', 'Admin-Benutzer verwalten', 'Darf Admin-Benutzer anlegen und verwalten (nur Admin-Gruppe).'),
('moderate.reports', 'moderation', 'Meldungen bearbeiten', 'Darf Meldungen in der Moderations-Queue bearbeiten.'),
('moderate.ban', 'moderation', 'Mitglieder sperren', 'Darf Mitglieder sperren und entsperren.'),
('moderate.chat', 'moderation', 'Chat-Sperre verhängen', 'Darf Chat-Sperren (Mute/Ban) verhängen.'),
('moderate.delete', 'moderation', 'Beiträge löschen', 'Darf fremde Beiträge und Nachrichten löschen.'),
('wall_delete_other', 'moderation', 'Fremde Wall-Beiträge löschen', 'Darf Wall-Beiträge anderer Mitglieder löschen.'),
('wall_comment_delete', 'moderation', 'Fremde Wall-Kommentare löschen', 'Darf Kommentare anderer Mitglieder löschen.'),
('guestbook_approve', 'moderation', 'Gästebuch-Einträge freigeben', 'Darf Gästebuch-Einträge freigeben oder ablehnen.'),
('feedback_set_status', 'moderation', 'Feedback-Status setzen', 'Darf den Status von Feedback-Einträgen ändern.'),
('clips_hide_other', 'moderation', 'Fremde Clips ausblenden', 'Darf Clips anderer Mitglieder ausblenden.'),
('forum_moderate', 'moderation', 'Forum moderieren', 'Darf Themen anpinnen, schließen und ausblenden.'),
('wall_post', 'inhalte', 'Wall-Beiträge schreiben', 'Darf Beiträge auf der Wall schreiben.'),
('wall_video', 'inhalte', 'Wall-Beiträge mit Video-Link', 'Darf Video-Links (YouTube/Twitch/Vimeo) in Wall-Beiträgen teilen.'),
('wall_delete_own', 'inhalte', 'Eigene Wall-Beiträge löschen', 'Darf eigene Wall-Beiträge löschen.'),
('wall_like', 'inhalte', 'Wall-Beiträge liken', 'Darf Wall-Beiträge liken.'),
('wall_repost', 'inhalte', 'Wall-Beiträge reposten', 'Darf Wall-Beiträge reposten.'),
('wall_comment', 'inhalte', 'Wall-Beiträge kommentieren', 'Darf Wall-Beiträge kommentieren.'),
('wall_comment_like', 'inhalte', 'Wall-Kommentare liken', 'Darf Wall-Kommentare liken.'),
('guestbook_post', 'inhalte', 'Gästebuch schreiben', 'Darf Gästebuch-Einträge schreiben.'),
('feedback_post', 'inhalte', 'Feedback posten', 'Darf Feedback-Einträge posten.'),
('feedback_like', 'inhalte', 'Feedback liken', 'Darf Feedback-Einträge liken.'),
('content.post', 'inhalte', 'Beiträge posten (Wall/Forum)', 'Allgemeines Recht zum Posten von Beiträgen.'),
('content.comment', 'inhalte', 'Kommentieren', 'Allgemeines Recht zum Kommentieren.'),
('content.upload', 'inhalte', 'Bilder hochladen', 'Darf Bilder hochladen (Wall, Profil, Chat).'),
('content.groups', 'inhalte', 'Squads/Gruppen erstellen', 'Darf Squads und Gruppen erstellen.'),
('content.forum', 'inhalte', 'Forum nutzen', 'Darf das Forum nutzen.'),
('forum_read', 'inhalte', 'Forum lesen', 'Darf das Forum lesen.'),
('forum_post', 'inhalte', 'Forum-Themen & Antworten schreiben', 'Darf Forum-Themen erstellen und antworten.'),
('links_share', 'inhalte', 'Links in Posts teilen', 'Darf Links in Beiträgen teilen.'),
('clips_share', 'inhalte', 'Clips teilen', 'Darf Clips teilen.'),
('clips_upload', 'inhalte', 'Clips hochladen', 'Darf Clips (Videos) hochladen.'),
('apk_upload', 'inhalte', 'APKs hochladen', 'Darf APK-Dateien hochladen (Freigabe durch Moderation).'),
('friends_request', 'community', 'Freundschaftsanfragen senden', 'Darf Freundschaftsanfragen senden.'),
('friends_accept', 'community', 'Freundschaftsanfragen annehmen', 'Darf Freundschaftsanfragen annehmen.'),
('nachrichten', 'community', 'Private Nachrichten schreiben', 'Darf private Nachrichten schreiben.'),
('squad_create', 'community', 'Squad erstellen', 'Darf einen Squad erstellen.'),
('squad_join', 'community', 'Squad beitreten', 'Darf einem Squad beitreten.'),
('squad_search_post', 'community', 'Squad-Suche posten', 'Darf Squad-Suche-Einträge posten.'),
('lfg_post', 'community', 'LFG-Einträge posten', 'Darf „Looking for Group\"-Einträge posten.'),
('profile_customize', 'community', 'Profil anpassen', 'Darf das eigene Profil anpassen (Cover, Titel, Rahmen).'),
('profile_questions_ask', 'community', 'Profil-Fragen stellen', 'Darf anderen Mitgliedern Profil-Fragen stellen.'),
('profile_questions_answer', 'community', 'Profil-Fragen beantworten', 'Darf Profil-Fragen auf dem eigenen Profil beantworten.'),
('members_list_view', 'community', 'Mitgliederliste sehen', 'Darf die Mitgliederliste sehen.'),
('members_profiles_view', 'community', 'Profile sehen', 'Darf Mitglieder-Profile sehen.'),
('polls_vote', 'community', 'Bei Umfragen abstimmen', 'Darf bei Umfragen abstimmen.'),
('competitions_join', 'community', 'An Wettbewerben teilnehmen', 'Darf an Wettbewerben teilnehmen.'),
('events_participate', 'community', 'Events/Gewinnspiel teilnehmen', 'Darf an Events und Gewinnspielen teilnehmen.'),
('shop_kaufen', 'shop_spiele', 'Im Punkte-Shop kaufen', 'Darf Items im Punkte-Shop kaufen.'),
('games_play', 'shop_spiele', 'Mini-Spiele spielen', 'Darf Mini-Spiele spielen und Punkte sammeln.'),
('quiz_play', 'shop_spiele', 'Quiz spielen', 'Darf Quizze spielen.'),
('newsletter', 'system', 'Newsletter', 'Darf den Newsletter abonnieren.'),
('special.vip_badge', 'system', 'VIP-Badge anzeigen', 'Zeigt das VIP-Badge im Profil an.'),
('special.bypass_slowmode', 'system', 'Flood-Schutz umgehen', 'Darf den Flood-Schutz (1 Beitrag/10 s) umgehen.');

-- ============================================================
-- v7.3: Plugin-Tabellen (Advent, Frage des Tages, Tickets, Quizze,
-- Benachrichtigungs-Einstellungen, Versionsverlauf, Fehler-Alarm)
-- ============================================================
CREATE TABLE IF NOT EXISTS advent_opens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  day TINYINT UNSIGNED NOT NULL,
  year SMALLINT NOT NULL,
  reward_points INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_member_day (member_id, day, year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS daily_questions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question VARCHAR(300) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS daily_answers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  answer TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_question (question_id),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v7.3: 30 Seed-Fragen für die Frage des Tages.
INSERT IGNORE INTO daily_questions (id, question) VALUES
(1, 'Welches Spiel spielst du gerade am liebsten?'),
(2, 'Was ist dein Lieblingsessen?'),
(3, 'Kaffee oder Tee?'),
(4, 'Welcher Film hat dich zuletzt beeindruckt?'),
(5, 'Hund oder Katze?'),
(6, 'Was hörst du gerade für Musik?'),
(7, 'Lieber Sommer oder Winter?'),
(8, 'Was war dein erstes Videospiel?'),
(9, 'Welches Spiel würdest du jedem empfehlen?'),
(10, 'Frühaufsteher oder Nachteule?'),
(11, 'Was ist dein Lieblings-Snack beim Zocken?'),
(12, 'Welches Genre spielst du am liebsten?'),
(13, 'Konsole oder PC?'),
(14, 'Was ist dein größter Gaming-Moment bisher?'),
(15, 'Welches Buch hast du zuletzt gelesen?'),
(16, 'Lieber Berge oder Meer?'),
(17, 'Was ist dein Lieblings-Emoji?'),
(18, 'Welchen Streamer schaust du am liebsten?'),
(19, 'Was machst du am liebsten am Wochenende?'),
(20, 'Welches Spiel hat die beste Musik?'),
(21, 'Pizza oder Pasta?'),
(22, 'Was ist dein Lieblings-Superheld?'),
(23, 'Welches Haustier hättest du gern?'),
(24, 'Was war dein peinlichster Gaming-Moment?'),
(25, 'Lieber Singleplayer oder Multiplayer?'),
(26, 'Welches Spiel würdest du neu auflegen, wenn du könntest?'),
(27, 'Was ist dein Lieblings-Getränk beim Streamen?'),
(28, 'Welcher Charakter aus einem Spiel bist du?'),
(29, 'Was ist dein nächstes Gaming-Ziel?'),
(30, 'Welches Event wünschst du dir als Nächstes in der Community?');

CREATE TABLE IF NOT EXISTS support_tickets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  subject VARCHAR(150) NOT NULL,
  category ENUM('allgemein', 'account', 'technik', 'sonstiges') NOT NULL DEFAULT 'allgemein',
  status ENUM('offen', 'in_arbeit', 'geschlossen') NOT NULL DEFAULT 'offen',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ticket_replies (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  message TEXT NOT NULL,
  is_staff TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ticket (ticket_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS member_quizzes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  status ENUM('wartet', 'freigegeben', 'abgelehnt') NOT NULL DEFAULT 'wartet',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS member_quiz_questions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quiz_id INT UNSIGNED NOT NULL,
  question VARCHAR(300) NOT NULL,
  answer1 VARCHAR(200) NOT NULL DEFAULT '',
  answer2 VARCHAR(200) NOT NULL DEFAULT '',
  answer3 VARCHAR(200) NOT NULL DEFAULT '',
  answer4 VARCHAR(200) NOT NULL DEFAULT '',
  correct TINYINT UNSIGNED NOT NULL DEFAULT 1,
  INDEX idx_quiz (quiz_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS member_notify_prefs (
  member_id INT UNSIGNED NOT NULL,
  type VARCHAR(50) NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (member_id, type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS content_revisions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('artikel', 'news') NOT NULL,
  item_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL DEFAULT '',
  content TEXT NOT NULL,
  created_by INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_item (kind, item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS error_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(20) NOT NULL DEFAULT 'error',
  message VARCHAR(500) NOT NULL DEFAULT '',
  file VARCHAR(255) NOT NULL DEFAULT '',
  line INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v7.5: Plugin-Updates über das offizielle Plugin-Repository auf GitHub
-- (xxspobbixx/rusher-website-plugins, öffentlich, kein Token) + neues
-- Plugin „Ankündigungs-Banner & Laufschrift" (deaktiviert mitgeliefert).
-- Keine neuen Tabellen (weiter 109), keine ENUM-Änderungen.
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('plugin_update_repo', 'xxspobbixx/rusher-website-plugins'),
  ('plugin_update_last_check', '0'),
  ('plugin_update_manifest', ''),
  ('plugin_update_last_error', '');
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.5')
  ON DUPLICATE KEY UPDATE `value` = '7.5';

-- ============================================================
-- v7.6: E-Mail-Bestätigung, QR-Code für 2FA, Willkommens-Ablauf
-- (gleicher Inhalt wie migrate-v7.5-to-v7.6.sql, idempotent —
-- Repair vervollständigt halb aktualisierte Datenbanken.
-- Bestandsschutz: email_confirmed_at-Standard CURRENT_TIMESTAMP
-- bestätigt alle vorhandenen Mitglieder automatisch; das
-- Grandfather-UPDATE läuft nur einmal, Flag
-- v76_email_grandfather_done, damit ein späterer Repair keine echt
-- unbestätigten Konten bestätigt. Keine ENUM-Verkleinerungen:
-- alle Zwischen-MODIFYs (notifications/reports/link_blocks) stehen
-- jetzt auf der finalen Obermenge, sonst brach der Repair mit
-- vorhandenen Zeilen späterer Typen (z. B. badge) mit Warning 1265 ab.
-- neue Tabelle email_confirmations = 110 Tabellen.)
-- ============================================================
ALTER TABLE members ADD COLUMN IF NOT EXISTS email_confirmed_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP AFTER email;
ALTER TABLE members ADD COLUMN IF NOT EXISTS welcome_dismissed_at DATETIME NULL DEFAULT NULL AFTER email_confirmed_at;
ALTER TABLE members ADD COLUMN IF NOT EXISTS welcome_completed_at DATETIME NULL DEFAULT NULL AFTER welcome_dismissed_at;

CREATE TABLE IF NOT EXISTS email_confirmations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  token_hash VARCHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_hash (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

UPDATE members SET email_confirmed_at = NOW()
WHERE email_confirmed_at IS NULL
  AND NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'v76_email_grandfather_done');

INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('email_confirmation_enabled', '1'),
  ('mail_from', ''),
  ('welcome_enabled', '1'),
  ('welcome_points', '50'),
  ('v76_email_grandfather_done', '1');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.6 — E-Mail-Bestätigung, QR-Code für 2FA, Willkommens-Ablauf', 'E-Mail-Bestätigung bei der Registrierung (Standard an, im Admin unter System → Einstellungen abschaltbar): Neue Mitglieder bekommen eine Bestätigungsmail mit 48-Stunden-Link und können sich erst nach dem Bestätigen einloggen; „Bestätigungsmail erneut senden“ mit Rate-Limit, Admins sehen den Bestätigungs-Status in der Mitgliederliste und können manuell bestätigen. Bestehende Mitglieder sind automatisch bestätigt — niemand wird ausgesperrt. QR-Code für die 2FA-Einrichtung (Admin und Mitglieder): Der Code wird als Inline-SVG auf der Seite erzeugt, Secret und otpauth-URL bleiben als Fallback. Willkommens-Ablauf für neue Mitglieder: Checkliste (Profil mit Avatar und Bio, erster Wall-Beitrag, Freund hinzufügen, Squad, Forum-Vorstellung) auf Startseite, Profil und Wall, nur in den ersten 30 Tagen, ausblendbar, mit einmalig +50 Punkten und Benachrichtigung beim Abschluss (Punkte im Admin einstellbar).', '7.6', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.6');

-- v7.6: Version zuletzt setzen (nie vor erfolgreicher Migration).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.6')
  ON DUPLICATE KEY UPDATE `value` = '7.6';

-- ============================================================
-- v7.7: Captcha-Anbieter bei der Registrierung (reCAPTCHA,
-- hCaptcha, Cloudflare Turnstile; Standard Mathe-Aufgabe)
-- (gleicher Inhalt wie migrate-v7.6-to-v7.7.sql, idempotent —
-- Repair vervollständigt halb aktualisierte Datenbanken.
-- Keine neuen Tabellen, weiter 110, keine ENUM-Änderungen.)
-- ============================================================
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('captcha_provider', 'math'),
  ('captcha_recaptcha_site_key', ''),
  ('captcha_recaptcha_secret_key', ''),
  ('captcha_hcaptcha_site_key', ''),
  ('captcha_hcaptcha_secret_key', ''),
  ('captcha_turnstile_site_key', ''),
  ('captcha_turnstile_secret_key', '');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.7 — Captcha-Anbieter bei der Registrierung (reCAPTCHA, hCaptcha, Turnstile)', 'Bei der Registrierung kann jetzt der Spamschutz gewählt werden (Admin → System → Einstellungen, Abschnitt „Captcha“): Mathe-Aufgabe wie bisher (Standard, kein externer Dienst), Google reCAPTCHA v2 („Ich bin kein Roboter“), hCaptcha, Cloudflare Turnstile oder kein Captcha. Site- und Secret-Key werden je Anbieter getrennt gespeichert, Secret-Keys werden im Admin nie im Klartext angezeigt. Fehlen bei einem gewählten Anbieter die Schlüssel, nutzt die Registrierung automatisch die Mathe-Aufgabe (Warnung in Einstellungen und Diagnose) — niemand wird ausgesperrt. Die Prüfung läuft serverseitig beim Anbieter; ist er nicht erreichbar, wird die Registrierung mit einer Bitte um erneuten Versuch abgelehnt. Die Content-Security-Policy erlaubt die Anbieter-Quellen nur, solange ein externer Anbieter aktiv ist. Datenschutz-Hinweis: Externe Anbieter laden ein Skript im Browser des Besuchers und erhalten u. a. die IP-Adresse — bitte in der Datenschutzerklärung erwähnen.', '7.7', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.7');

-- v7.7: Version zuletzt setzen (nie vor erfolgreicher Migration).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.7')
  ON DUPLICATE KEY UPDATE `value` = '7.7';

-- ============================================================
-- v7.8: Wall-Redesign (Stories, Quests, Top 5, Trends,
-- angepinnte Beiträge) — gleicher Inhalt wie
-- migrate-v7.7-to-v7.8.sql, idempotent. Keine neuen Tabellen,
-- weiter 110, keine ENUM-Änderungen. Die Captcha-Einstellungen
-- (v7.7) stehen oben und werden hier nicht wiederholt.
-- ============================================================
ALTER TABLE wall_posts ADD COLUMN IF NOT EXISTS is_pinned TINYINT(1) NOT NULL DEFAULT 0 AFTER anonymous;

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.8 — Wall-Redesign: Stories, Quests, Top 5, Trends, angepinnte Beiträge', 'Die Wall sieht jetzt aus wie im Modell: Stories-Reihe mit Farb-Ring und „Deine Story“, großer zweifarbiger Titel „Community Wall“, Composer-Karte mit Avatar, Level, Formatierungs-Leiste und Verlauf-„Posten“-Knopf, daneben (auf dem Handy darunter) die Widgets „Tägliche Quests“ mit Fortschrittsbalken, „Top 5 Mitglieder“ und „Trends“ mit den häufigsten Hashtags der letzten 30 Tage. Beitrags-Karten zeigen einen grünen Online-Punkt, eine Level-Pille (Lvl + XP), Hashtag-Chips und runde Reaktions-Buttons; Kommentare stehen direkt unter jedem Beitrag. Neu: Moderatoren und Admins können Beiträge über das ⋯-Menü anpinnen — angepinnte Beiträge stehen oben und tragen ein gelbes „Angepinnt“-Badge. Alle bisherigen Funktionen (Posten mit Bild/Video/anonym/Entwurf, Reaktionen, Repost, Merken, Teilen, Kommentare, Melden, Filter) bleiben erhalten, die Wall bleibt nur für eingeloggte Mitglieder sichtbar.', '7.8', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.8');

-- v7.8: Version zuletzt setzen (nie vor erfolgreicher Migration).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.8')
  ON DUPLICATE KEY UPDATE `value` = '7.8';

-- ============================================================
-- v7.9: Mobiles Menü, Store / Downloads, Menü-Manager,
-- Wall als Startseite nach Login (gleicher Inhalt wie
-- migrate-v7.8-to-v7.9.sql, idempotent — Repair vervollständigt
-- halb aktualisierte Datenbanken. 114 Tabellen gesamt.)
-- ============================================================

-- v7.9: Store / Downloads (3 neue Tabellen, 110 -> 113) + Menü-Manager
-- (menu_items, 114 Tabellen gesamt).
CREATE TABLE IF NOT EXISTS store_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(160) NOT NULL,
  name VARCHAR(150) NOT NULL,
  category VARCHAR(80) NOT NULL DEFAULT 'Sonstiges',
  short_description VARCHAR(300) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  icon_path VARCHAR(255) NOT NULL DEFAULT '',
  visibility ENUM('public', 'members', 'hidden') NOT NULL DEFAULT 'hidden',
  featured TINYINT(1) NOT NULL DEFAULT 0,
  downloads INT UNSIGNED NOT NULL DEFAULT 0,
  apk_id INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_store_slug (slug),
  UNIQUE KEY uq_store_apk (apk_id),
  INDEX idx_store_visibility (visibility),
  INDEX idx_store_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS store_files (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id INT UNSIGNED NOT NULL,
  version VARCHAR(30) NOT NULL DEFAULT '1.0.0',
  changelog TEXT NOT NULL,
  file_path VARCHAR(255) NOT NULL DEFAULT '',
  original_name VARCHAR(255) NOT NULL DEFAULT '',
  file_ext VARCHAR(10) NOT NULL DEFAULT '',
  file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
  sha256 CHAR(64) NOT NULL DEFAULT '',
  downloads INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_store_file_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS store_screenshots (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id INT UNSIGNED NOT NULL,
  path VARCHAR(255) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_store_shot_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v7.9.3: Tombstones für gelöschte Store-Einträge aus APK-Downloads
-- (115 Tabellen gesamt) — Sync legt sie nicht wieder an.
CREATE TABLE IF NOT EXISTS store_sync_excluded (
  apk_id INT UNSIGNED PRIMARY KEY,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS menu_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_key VARCHAR(60) NULL DEFAULT NULL,
  label VARCHAR(80) NOT NULL,
  url VARCHAR(500) NOT NULL,
  icon VARCHAR(10) NOT NULL DEFAULT '',
  menu_group VARCHAR(30) NOT NULL DEFAULT 'inhalte',
  sort_order INT NOT NULL DEFAULT 0,
  visibility ENUM('all', 'guests', 'members', 'admin') NOT NULL DEFAULT 'all',
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  new_tab TINYINT(1) NOT NULL DEFAULT 0,
  is_custom TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_menu_key (item_key),
  INDEX idx_menu_group (menu_group, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Standard-Menü seeden (INSERT IGNORE: eigene Einstellungen im
-- Menü-Manager bleiben bei erneutem Lauf erhalten).
INSERT IGNORE INTO menu_items (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom) VALUES
  ('start', 'Start', 'index.php', '🏠', 'top', 10, 'all', 1, 0, 0),
  ('projekte', 'Projekte', 'projekte.php', '◆', 'inhalte', 10, 'all', 1, 0, 0),
  ('artikel', 'Artikel', 'artikel.php', '✎', 'inhalte', 20, 'all', 1, 0, 0),
  ('news', 'News', 'news.php', '▤', 'inhalte', 30, 'all', 1, 0, 0),
  ('streams', 'Streams', 'streams.php', '🎥', 'inhalte', 40, 'all', 1, 0, 0),
  ('quiz', 'Quiz', 'quiz.php', '?', 'inhalte', 50, 'all', 1, 0, 0),
  ('events', 'Events', 'events.php', '📅', 'inhalte', 60, 'all', 1, 0, 0),
  ('faq', 'FAQ', 'faq.php', '≡', 'inhalte', 70, 'all', 1, 0, 0),
  ('store', 'Store', 'store.php', '🛍️', 'inhalte', 80, 'all', 1, 0, 0),
  ('wall', 'Wall', 'wall.php', '🧱', 'community', 10, 'members', 1, 0, 0),
  ('forum', 'Forum', 'forum.php', '💬', 'community', 20, 'members', 1, 0, 0),
  ('mitglieder', 'Mitglieder', 'mitglieder.php', '👥', 'community', 30, 'members', 1, 0, 0),
  ('freunde', 'Freunde', 'freunde.php', '🤝', 'community', 50, 'members', 1, 0, 0),
  ('squad', 'Squad', 'squad.php', '⬢', 'community', 60, 'members', 1, 0, 0),
  ('squad-suche', 'Squad-Suche', 'squad-suche.php', '🔎', 'community', 70, 'members', 1, 0, 0),
  ('squads', 'Squads', 'squads.php', '🛡️', 'community', 80, 'members', 1, 0, 0),
  ('neuigkeiten', 'Was ist neu', 'neuigkeiten.php', '🆕', 'community', 100, 'members', 1, 0, 0),
  ('punkte', 'Top-Punkte', 'punkte.php', '★', 'community', 110, 'members', 1, 0, 0),
  ('quests', 'Quests', 'quests.php', '🎯', 'community', 115, 'members', 1, 0, 0),
  ('gaestebuch', 'Gästebuch', 'gaestebuch.php', '📖', 'community', 120, 'members', 1, 0, 0),
  ('feedback', 'Feedback', 'feedback.php', '♥', 'community', 130, 'members', 1, 0, 0),
  ('clips', 'Clips', 'clips.php', '▶', 'community', 140, 'members', 1, 0, 0),
  ('punkte-shop', 'Punkte-Shop', 'shop.php', '🛒', 'community', 150, 'members', 1, 0, 0),
  ('pets', 'Haustiere', 'pets.php', '🐾', 'community', 160, 'members', 1, 0, 0),
  ('rad', 'Glücksrad', 'rad.php', '🎡', 'community', 170, 'members', 1, 0, 0),
  ('games', 'Mini-Spiele', 'games.php', '🎮', 'community', 180, 'members', 1, 0, 0),
  ('badges', 'Badges', 'badges.php', '🏅', 'community', 190, 'members', 1, 0, 0),
  ('umfragen', 'Umfragen', 'umfragen.php', '📊', 'community', 200, 'members', 1, 0, 0),
  ('wettbewerbe', 'Wettbewerbe', 'wettbewerbe.php', '🏆', 'community', 210, 'members', 1, 0, 0),
  ('neu', 'Neuigkeiten', 'neu.php', '📰', 'community', 220, 'members', 1, 0, 0),
  ('ueber-mich', 'Über mich', 'ueber-mich.php', '👋', 'top', 20, 'all', 1, 0, 0),
  ('suche', 'Suche', 'suche.php', '⌕', 'top', 30, 'all', 1, 0, 0),
  ('mein-profil', 'Mein Profil', 'mein-profil.php', '👤', 'mein-bereich', 10, 'members', 1, 0, 0),
  ('notifications', 'Benachrichtigungen', 'notifications.php', '🔔', 'mein-bereich', 20, 'members', 1, 0, 0),
  ('neuigkeiten-konto', 'Was ist neu', 'neuigkeiten.php', '🆕', 'mein-bereich', 40, 'members', 1, 0, 0),
  ('favoriten', 'Favoriten', 'mein-profil.php#merkliste', '⭐', 'mein-bereich', 50, 'members', 1, 0, 0),
  ('gemerkt', 'Gemerkte Beiträge', 'wall.php?gemerkt=1', '🔖', 'mein-bereich', 60, 'members', 1, 0, 0),
  ('regeln', 'Regeln', 'regeln.php', '📜', 'mein-bereich', 70, 'members', 1, 0, 0),
  ('daten-export', 'Meine Daten exportieren (JSON)', 'daten-export.php', '⇩', 'mein-bereich', 80, 'members', 1, 0, 0),
  ('profil-bearbeiten', 'Profil bearbeiten', 'profil-bearbeiten.php', '✏️', 'mein-bereich', 90, 'members', 1, 0, 0),
  ('logout', 'Logout', 'logout.php', '🚪', 'mein-bereich', 100, 'members', 1, 0, 0),
  ('login', 'Login', 'login.php', '🔑', 'konto', 10, 'guests', 1, 0, 0),
  ('registrieren', 'Registrieren', 'registrieren.php', '📝', 'konto', 20, 'guests', 1, 0, 0),
  ('admin', 'Admin', 'admin/', '⚙️', 'top', 40, 'admin', 1, 0, 0);

-- Store- + Login-Einstellungen (Standardwerte, nur wenn fehlend).
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('store_categories', 'Apps (APK), ZIP / Archive, Tools, Sonstiges'),
  ('store_max_mb', '200'),
  ('store_hotlink_protection', '1'),
  ('login_landing', 'wall');

-- Bestehende APK-Downloads in den Store übernehmen (idempotent über
-- apk_id). Freigegebene APKs bleiben „nur Mitglieder“ wie bisher —
-- nichts wird nachträglich öffentlich. Dateien bleiben in
-- uploads/apk/ liegen, es geht nichts verloren.
INSERT IGNORE INTO store_items (slug, name, category, short_description, description, icon_path, visibility, featured, downloads, apk_id)
SELECT CONCAT('apk-', a.id), a.name, 'Apps (APK)', LEFT(a.description, 200), a.description, a.icon_path,
       CASE WHEN a.status = 'approved' THEN 'members' ELSE 'hidden' END, 0, a.downloads, a.id
FROM apks a;

INSERT INTO store_files (item_id, version, changelog, file_path, original_name, file_ext, file_size, sha256, downloads)
SELECT i.id, a.version, 'Aus den bisherigen APK-Downloads übernommen.', a.file_path,
       CONCAT(REPLACE(a.name, ' ', '_'), '-v', a.version, '.apk'), 'apk', a.file_size, '', 0
FROM apks a JOIN store_items i ON i.apk_id = a.id
WHERE a.file_path <> '' AND NOT EXISTS (SELECT 1 FROM store_files f WHERE f.item_id = i.id AND f.file_path = a.file_path);

INSERT INTO store_files (item_id, version, changelog, file_path, original_name, file_ext, file_size, sha256, downloads)
SELECT i.id, v.version, 'Aus den bisherigen APK-Downloads übernommen.', v.file_path,
       CONCAT(REPLACE(a.name, ' ', '_'), '-v', v.version, '.apk'), 'apk', v.file_size, '', 0
FROM apk_versions v JOIN apks a ON a.id = v.apk_id JOIN store_items i ON i.apk_id = a.id
WHERE v.file_path <> '' AND NOT EXISTS (SELECT 1 FROM store_files f WHERE f.item_id = i.id AND f.file_path = v.file_path);

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.9 — Mobiles Menü neu, Store / Downloads, Menü-Manager, Wall als Startseite nach Login', 'Das Handy-Menü ist jetzt ein kompaktes Overlay mit Suche, Schnellzugriffen (Wall, Forum, Nachrichten, Store, Profil) und Icon-Kacheln in Gruppen — kein endloses Scrollen mehr. Neu: Store / Downloads (store.php) wie ein App-Store für APKs, ZIP-Archive und andere Dateien (Admin → Community → Store): Kategorien, Icon, Screenshots, Beschreibung, Versionen mit Changelog, SHA-256, Download-Zähler (nur Zähler, keine IP), Sichtbarkeit je Eintrag (öffentlich / nur Mitglieder / versteckt). Die bisherigen APK-Downloads wurden automatisch in den Store übernommen (Sichtbarkeit nur Mitglieder wie bisher), alte APK-Links leiten um, Mitglieder können weiterhin eigene APKs hochladen. Neu: Menü-Manager (Admin → Community → Menü-Manager): Menüpunkte für Gäste, Mitglieder und Admins einstellen, deaktivieren, Reihenfolge ändern, eigene Punkte hinzufügen — gilt für Desktop, Handy-Menü und Footer. Nach dem Mitglieder-Login geht es jetzt standardmäßig auf die Wall (einstellbar unter System → Einstellungen).', '7.9', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.9');

-- v7.9: Version setzen — bewusst als LETZTE Anweisung, damit nach
-- einer fehlgeschlagenen Migration nie die neue Version angezeigt
-- wird (Lehre aus v7.3.1).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.9.1 — Hotfix: Mobiles Menü repariert', 'Das mobile Menü-Overlay war kaputt: Es lag im Kopfbereich, dessen Weichzeichner-Effekt das Overlay auf Header-Höhe begrenzt hat — der Rest lag transparent über der Seite, Kacheln waren abgeschnitten und das Banner schien durch. Das Menü ist jetzt ein echtes Vollbild-Overlay mit deckendem Hintergrund, eigener Scrollfläche und Scroll-Sperre für die Seite dahinter. Keine neuen Tabellen, keine Einstellungen geändert.', '7.9.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.9.1');

-- v7.9.1: Version setzen — bewusst als LETZTE Anweisung.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.9.1')
  ON DUPLICATE KEY UPDATE `value` = '7.9.1';

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.9.2 — Hotfix: APK-/Store-Upload', 'Upload-Fehler sind jetzt klar: Ist eine Datei größer als das Server-Limit (post_max_size), gab es vorher nur „Ungültiges CSRF-Token“ oder stilles Neuladen — jetzt steht da genau, welches Limit zu klein ist. Der Admin-Store prüft die Datei vor dem Anlegen (kein leerer versteckter Eintrag mehr), neue Einträge sind standardmäßig öffentlich statt versteckt, das effektive Upload-Limit wird angezeigt, Upload-Ordner werden bei Bedarf angelegt, und APK-Upload geht auch ohne PHP-zip-Erweiterung (mit Warnung statt Abbruch).', '7.9.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.9.2');

-- v7.9.2: Version setzen — bewusst als LETZTE Anweisung.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.9.2')
  ON DUPLICATE KEY UPDATE `value` = '7.9.2';

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.9.3 — Hotfix: Store-Eintrag löschen', 'Gelöschte Store-Einträge, die aus den APK-Downloads übernommen wurden, kamen beim nächsten Seitenaufruf immer wieder zurück, weil die automatische Übernahme sie neu angelegt hat. Jetzt merkt sich die Seite gelöschte Einträge (neue Tabelle store_sync_excluded) und legt sie nicht wieder an. Die APK selbst bleibt unter APK-Downloads bestehen. Wird eine APK dort gelöscht, verschwindet auch ihr Store-Eintrag.', '7.9.3', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.9.3');

-- v7.9.3: Version setzen — bewusst als LETZTE Anweisung.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.9.3')
  ON DUPLICATE KEY UPDATE `value` = '7.9.3';

-- v7.9.4: Store-Redesign (nur Design, keine neuen Tabellen)
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.9.4 — Store-Redesign im Microsoft-Store-Stil', 'Die Store-Seite sieht jetzt aus wie ein richtiger App-Store: Verlauf-Hero mit Suchleiste, Kategorie-Chips, Empfohlen-Bereich und App-Karten mit Kostenlos-Label und Download-Knopf. Die Detailseite hat große Kopfkarte, Statistik-Zeile und Screenshot-Galerie. Die riesigen Formularfelder auf dem Handy sind gefixt. Nur die Store-Seite wurde angepasst.', '7.9.4', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.9.4');

-- v7.9.4: Version setzen — bewusst als LETZTE Anweisung.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.9.4')
  ON DUPLICATE KEY UPDATE `value` = '7.9.4';

-- ============================================================
-- v8.0 (gleicher Inhalt wie migrate-v7.9.4-to-v8.0.sql)
-- ============================================================
-- rusher-website v8.0 — Großes Update: neues Design, Dark Mode,
-- Discord-Profile, Chat-App, Store groß (Bewertungen, Entwickler).
-- Idempotent, keine ENUM-Verkürzungen (notifications.type wird nur
-- erweitert, alle bisherigen Werte bleiben). Eigene
-- includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.
-- Neue Tabellen: member_profile_extras, store_reviews, store_follows,
-- store_downloads_log (115 -> 119 Tabellen).

-- Punkt 2: Dark Mode je Mitglied (auto = Handy-Einstellung).
ALTER TABLE members ADD COLUMN IF NOT EXISTS color_mode ENUM('auto','light','dark') NOT NULL DEFAULT 'auto';

-- Punkt 3: Discord-Profil (Banner, Rahmen, Abzeichen, Spiele, Stream).
CREATE TABLE IF NOT EXISTS member_profile_extras (
  member_id INT UNSIGNED PRIMARY KEY,
  banner_url VARCHAR(500) NOT NULL DEFAULT '',
  banner_preset VARCHAR(30) NOT NULL DEFAULT 'verlauf',
  avatar_frame VARCHAR(30) NOT NULL DEFAULT 'none',
  pinned_badges TEXT NULL,
  favorite_games TEXT NULL,
  stream_status_text VARCHAR(120) NOT NULL DEFAULT '',
  stream_live TINYINT(1) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Punkt 5: Sprachnachrichten im Chat (seit v8.1.0 chat_messages.voice_path).

-- Punkt 13: Store groß.
ALTER TABLE store_items ADD COLUMN IF NOT EXISTS developer_id INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE store_items ADD COLUMN IF NOT EXISTS rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0;
ALTER TABLE store_items ADD COLUMN IF NOT EXISTS rating_count INT UNSIGNED NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS store_reviews (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
  title VARCHAR(120) NOT NULL DEFAULT '',
  body TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_store_review (item_id, member_id),
  INDEX idx_store_review_item (item_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS store_follows (
  item_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (item_id, member_id),
  INDEX idx_store_follow_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS store_downloads_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id INT UNSIGNED NOT NULL,
  file_id INT UNSIGNED NULL DEFAULT NULL,
  member_id INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_store_dl_member (member_id, created_at),
  INDEX idx_store_dl_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Entwickler aus APK-Besitzern übernehmen (nur wo noch leer).
UPDATE store_items i JOIN apks a ON a.id = i.apk_id
SET i.developer_id = a.member_id
WHERE i.developer_id IS NULL AND i.apk_id IS NOT NULL;

-- Benachrichtigungs-Typen erweitern (ALLE bisherigen Werte + 2 neue).
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review') NOT NULL DEFAULT 'wall_like';

-- Chat-App im Menü (Menü-Manager, INSERT IGNORE = eigene Einstellungen bleiben).
INSERT IGNORE INTO menu_items (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom) VALUES
  ('chat', 'Chat', 'chat.php', '💬', 'community', 95, 'members', 1, 0, 0),
  ('meine-downloads', 'Meine Downloads', 'meine-downloads.php', '⬇️', 'mein-bereich', 85, 'members', 1, 0, 0);

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.0 — Großes Update: neues Design, Dark Mode, Discord-Profile, Chat-App, Store groß', 'Die ganze Seite hat ein einheitliches neues Design im Stil von Wall und Store. Neu: Dark Mode (Hell/Dunkel/Automatisch nach Handy-Einstellung) für Mitglieder und Gäste. Profile wie bei Discord mit Banner, Avatar-Rahmen, Abzeichen-Vitrine, Lieblingsspielen und Stream-Status. Neue Chat-App-Seite wie WhatsApp mit privaten und Gruppen-Chats, Bildern und Sprachnachrichten. Der Store kann jetzt Bewertungen und Kommentare, Folgen mit Update-Hinweisen, Entwickler-Seiten und eine eigene Download-Übersicht.', '8.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.0')
  ON DUPLICATE KEY UPDATE `value` = '8.0';

-- v8.0.1 (historisch): Chat-Konsolidierung, Shoutbox aus. Die damals
-- angelegte Tabelle chat_group_message_reactions und die Einstellung
-- shoutbox_enabled wurden in v8.1.0 entfernt (neues Chat-System unten).

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.0.1 — Nur noch zwei Chat-Systeme: Chat-Leiste + Chat-Seite synchron, Shoutbox aus', 'Ab jetzt gibt es nur noch zwei Chat-Systeme, die immer synchron sind: die moderne Chat-Leiste unten und die Chat-Seite (chat.php) — gleiche private und Gruppen-Chats, gleiche Ungelesen-Zähler und Lesebestätigung, mit Bildern, Sprachnachrichten, Zitaten und Reaktionen (jetzt auch in Gruppen). Die alte Shoutbox ist ausgeschaltet (Seite leitet auf den Chat um, Kanal-Tabs und Menüpunkt sind weg, Daten bleiben erhalten und lassen sich in den Einstellungen wieder einschalten). Der Hilfe-Chatbot (Plugin v1.2.0) arbeitet jetzt auch in Gruppen- und privaten Chats. Die Discord-Karte ist im Dark Mode wieder lesbar.', '8.0.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.0.1');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.0.1')
  ON DUPLICATE KEY UPDATE `value` = '8.0.1';

-- v8.0.2 (historisch): Chat-Räume nur über das Admin-Panel. Die
-- Raum-Spalten liegen seit v8.1.0 direkt in chat_rooms (unten).

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.0.2 — Chat-Räume nur über das Admin-Panel', 'Chat-Räume (Gruppen-Chats) kann ab jetzt nur noch der Admin anlegen, und zwar im Admin-Panel unter Community → Chat-Räume: Name, Beschreibung, Symbol, öffentliche Räume zum Beitreten oder private nur per Einladung, Mitglieder auswählen, bearbeiten und löschen. Der Hilfe-Chatbot wird automatisch Mitglied und moderiert im Raum mit. Mitglieder und Moderatoren können keine Räume mehr erstellen — private 1:1-Chats gehen weiterhin wie gewohnt, bestehende Räume bleiben bestehen.', '8.0.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.0.2');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.0.2')
  ON DUPLICATE KEY UPDATE `value` = '8.0.2';

-- ============================================================
-- v8.1.0: Neues Chat-System (ein System: Chat-Seite + Chat-Leiste).
-- Ersetzt Shoutbox + private_messages + chat_groups & Co. komplett.
-- 120 - 12 alte + 10 neue = 118 Tabellen. Neuinstallation bekommt
-- 5 öffentliche Standard-Räume; bei Updates legt der Admin sie per
-- Ein-Klick in Admin → Community → Chat-Räume an (Migration kopiert
-- stattdessen bestehende Gruppen zu Räumen).
-- ============================================================

CREATE TABLE IF NOT EXISTS chat_rooms (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  slug VARCHAR(120) NOT NULL,
  icon VARCHAR(16) NOT NULL DEFAULT '💬',
  description VARCHAR(255) NOT NULL DEFAULT '',
  is_public TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  slowmode_seconds INT UNSIGNED NOT NULL DEFAULT 0,
  is_locked TINYINT(1) NOT NULL DEFAULT 0,
  pinned_message_id INT UNSIGNED NULL DEFAULT NULL,
  created_by_admin TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_chat_room_slug (slug),
  INDEX idx_chat_rooms_public (is_public, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_room_members (
  room_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  role ENUM('member', 'moderator', 'owner') NOT NULL DEFAULT 'member',
  joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (room_id, member_id),
  INDEX idx_chat_room_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_id INT UNSIGNED NULL DEFAULT NULL,
  recipient_id INT UNSIGNED NULL DEFAULT NULL,
  sender_id INT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  image_path VARCHAR(500) NOT NULL DEFAULT '',
  voice_path VARCHAR(500) NOT NULL DEFAULT '',
  file_path VARCHAR(500) NOT NULL DEFAULT '',
  file_name VARCHAR(190) NOT NULL DEFAULT '',
  file_size INT UNSIGNED NOT NULL DEFAULT 0,
  reply_to INT UNSIGNED NULL DEFAULT NULL,
  -- v8.2.0 Bridges: Herkunft (web|discord|telegram), externe ID (Dedupe),
  -- externer Autor für Bridge-Nachrichten (Sender bleibt Bot-Mitglied).
  source VARCHAR(20) NOT NULL DEFAULT 'web',
  external_id VARCHAR(64) NULL DEFAULT NULL,
  author_name VARCHAR(120) NOT NULL DEFAULT '',
  author_avatar VARCHAR(500) NOT NULL DEFAULT '',
  is_edited TINYINT(1) NOT NULL DEFAULT 0,
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  deleted_by INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  edited_at DATETIME NULL DEFAULT NULL,
  INDEX idx_chat_msg_room (room_id, created_at, id),
  INDEX idx_chat_msg_recipient (recipient_id, id),
  INDEX idx_chat_msg_sender (sender_id, id),
  INDEX idx_chat_msg_private (sender_id, recipient_id, id),
  UNIQUE KEY uk_chat_msg_bridge (source, external_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v8.2.0: Chat-Bridges (Plugin chat-bridges) — Raum <-> Discord/Telegram.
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

-- utf8mb4_bin: unter unicode_ci wären verschiedene Emojis "gleich".
CREATE TABLE IF NOT EXISTS chat_reactions (
  message_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  reaction VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (message_id, member_id, reaction),
  INDEX idx_chat_reaction_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_reads (
  member_id INT UNSIGNED NOT NULL,
  conv_key VARCHAR(32) NOT NULL,
  last_read_message_id INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, conv_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_typing (
  member_id INT UNSIGNED NOT NULL,
  conv_key VARCHAR(32) NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, conv_key),
  INDEX idx_chat_typing_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_sanctions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  room_id INT UNSIGNED NULL DEFAULT NULL,
  kind ENUM('mute', 'ban') NOT NULL DEFAULT 'mute',
  reason VARCHAR(255) NOT NULL DEFAULT '',
  expires_at DATETIME NULL DEFAULT NULL,
  created_by INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_chat_sanction_member (member_id, room_id),
  INDEX idx_chat_sanction_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id INT UNSIGNED NOT NULL,
  reporter_id INT UNSIGNED NOT NULL,
  reason VARCHAR(500) NOT NULL DEFAULT '',
  status ENUM('open', 'reviewed', 'dismissed') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_chat_report_status (status, created_at),
  INDEX idx_chat_report_message (message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_bot_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  action VARCHAR(50) NOT NULL DEFAULT '',
  member_id INT UNSIGNED NULL DEFAULT NULL,
  room_id INT UNSIGNED NULL DEFAULT NULL,
  detail VARCHAR(500) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_chat_bot_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_prefs (
  member_id INT UNSIGNED NOT NULL,
  conv_key VARCHAR(32) NOT NULL,
  muted TINYINT(1) NOT NULL DEFAULT 0,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  hidden_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (member_id, conv_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Benachrichtigungs-Typ für Erwähnungen (alle bisherigen Werte + chat_mention).
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review','chat_mention') NOT NULL DEFAULT 'wall_like';

-- Standard-Räume (öffentlich, beigetreten wird per Klick im Chat).
INSERT IGNORE INTO chat_rooms (name, slug, icon, description, is_public, sort_order, created_by_admin) VALUES
('Allgemein', 'allgemein', '💬', 'Alles rund um die Community — einfach losplaudern.', 1, 10, 1),
('Gaming-Talk', 'gaming-talk', '🎮', 'Games, Clips, LFG und alles zum Zocken.', 1, 20, 1),
('Stream-Chat', 'stream-chat', '📺', 'Zum Stream: Fragen, Feedback und Hype.', 1, 30, 1),
('Memes & Clips', 'memes-clips', '😂', 'Memes, lustige Clips und Bilder.', 1, 40, 1),
('Hilfe & Support', 'hilfe-support', '🆘', 'Fragen zur Seite oder Technik? Hier hilft die Community.', 1, 50, 1);

-- Menü: nur noch der eine Chat-Punkt (Shoutbox/Nachrichten sind weg).
INSERT IGNORE INTO menu_items (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom) VALUES
  ('chat', 'Chat', 'chat.php', '💬', 'community', 95, 'members', 1, 0, 0);

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.0 — Neues Chat-System: Räume, private Chats, Erwähnungen, Slowmode', 'Der Chat ist komplett neu: ein System für Chat-Seite und Chat-Leiste mit öffentlichen und privaten Räumen (nur der Admin legt Räume an, Standard-Räume per Ein-Klick im Admin-Panel), privaten 1:1-Chats, Erwähnungen mit Benachrichtigung, Reaktionen, Antworten, Bildern und Sprachnachrichten, Tipp-Anzeige, exakten Ungelesen-Zählern, Slowmode und sperrbaren Räumen, Mute/Ban-Sanktionen und Meldungen an die Moderation. Bestehende Gruppen-Chats wurden zu Räumen, private Verläufe bleiben erhalten. Die Shoutbox wurde entfernt (ihr Verlauf wurde nicht übernommen). Der Hilfe-Chatbot moderiert als Plugin v2.0.0 in Räumen und privaten Chats mit.', '8.1.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.1 — Hotfix: Chat-Leiste lädt wieder, keine Raum-Duplikate', 'Die Chat-Leiste zeigte „Chats konnten nicht geladen werden: convs.forEach is not a function“ und leere Raum-Listen, weil die API die Unterhaltungen als Objekt statt als Liste lieferte. Chat-Leiste und Chat-Seite normalisieren API-Listen jetzt robust, die API liefert zusätzlich eine flache Liste. Standard-Räume werden jetzt auch übersprungen, wenn ein Raum mit gleichem Namen schon existiert (keine Duplikate mehr), und das Löschen von Räumen im Admin-Panel nutzt eine Zwei-Schritt-Bestätigung in der Seite statt eines Browser-Dialogs.', '8.1.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.1');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.2 — Hotfix: Diagnose-Fehlalarm behoben', 'Die Diagnose meldete einen Fehler bei der Chat-Leiste, obwohl der Chat korrekt lud: Die Prüfung verbot ein Muster, das in der Normalisierungs-Funktion selbst steht. Die Prüfung kontrolliert jetzt, dass die Unterhaltungs-Liste vor dem Iterieren normalisiert wird. Kein Funktionswechsel am Chat.', '8.1.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.2');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.3 — Direkte Sprachnachrichten + GIFs', 'Ein Mikrofon-Knopf in Chat-Leiste und Chat-Seite: Tippen fragt direkt den Browser um Mikrofon-Zugriff und nimmt in der Seite auf — keine App-Auswahl mehr. Ursache war die Permissions-Policy microphone=(), die jede Aufnahme blockierte; jetzt microphone=(self). Die Audiodatei-Auswahl gibt es nur noch als kleinen Ersatz-Link, wenn das Mikrofon abgelehnt wird. Neu: GIF-Knopf mit Giphy-Suche und Trending (API-Key im Admin-Panel unter Einstellungen, Key bleibt serverseitig, Rating PG), GIF-Upload über Bild-Anhang bleibt möglich.', '8.1.3', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.3');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.4 — Hotfix: Chat-Mobil-Layout', 'Auf dem Handy war die Chat-Eingabezeile zusammengequetscht (vier Knöpfe, Textfeld und Senden in einer Reihe, Platzhalter abgeschnitten) und die Sprachnachricht nur eine schmale senkrechte Pille. Jetzt: Composer zweizeilig (oben Textfeld + Senden, darunter 📎 🎤 GIF 😊 als 44px-Knöpfe), Sprachnachricht als breite horizontale Blase mit Player in voller Breite (mind. 240px) in Chat-Leiste und Chat-Seite, Bild-/GIF-Nachrichten begrenzt statt riesig, und in der Kopfzeile steht wieder der echte Raumname statt nur „Raum“. Kein Schema-Wechsel.', '8.1.4', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.4');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.5 — Hotfix: Diagnose-Fehlalarm behoben', 'Die Diagnose meldete „Echter Raumname in der Kopfzeile“ als Fehler, obwohl der Chat den echten Raumnamen korrekt anzeigt. Ursache war ein Quoting-Fehler im Prüf-Muster selbst: In doppelten Anführungszeichen interpolierte PHP die undefinierte Variable $room, sodass das Muster nie treffen konnte. Das Muster steht jetzt in einfachen Anführungszeichen, und alle Diagnose-Muster wurden auf denselben Fehler geprüft. Kein Funktionswechsel am Chat, kein Schema-Wechsel.', '8.1.5', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.5');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.6 — Footer aufgeräumt', 'Der Footer war mit sechs Gruppen und rund 50 Links zu voll. Jetzt: Marke mit Social-Icons (GitHub, Twitch, YouTube, Discord — je einmal) und drei Spalten Community, Entdecken und Rechtliches mit je höchstens fünf Links, dazu eine schmale Unterleiste mit Copyright und Version. Entfernt sind das Suche-Formular und die Gruppen Seiten, Mein Bereich, Folgen und Service samt Doppelungen. Die Spalten-Links kommen weiter aus dem Menü-Manager — Umbenennen, Deaktivieren und Sichtbarkeit werden respektiert, Mitglieder-Links bleiben für Gäste versteckt. Kein Schema-Wechsel.', '8.1.6', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.6');

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.1.6')
  ON DUPLICATE KEY UPDATE `value` = '8.1.6';

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.7 — Spielserver-Karte im Dark Mode lesbar', 'Die Karte „Unser Spielserver“ war im Dark Mode weiß mit fast weißer Schrift und damit kaum lesbar, auch die Server-Adresse. Ursache wie früher beim Discord-Widget: Das Plugin nutzte die nicht existierende Design-Variable --card-bg. Jetzt nutzt die Karte --card, --text, --muted, --line und --bg2 und ist hell wie dunkel gut lesbar; das Core-CSS sichert zusätzlich alte Plugin-Stände ab. Bitte danach im Plugin Manager Spielserver-Status auf v1.1.1 aktualisieren. Kein Schema-Wechsel.', '8.1.7', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.7');

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.1.7')
  ON DUPLICATE KEY UPDATE `value` = '8.1.7';

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.2.0 — Chat-Bridges: Discord + Telegram in beide Richtungen', 'Neues Plugin „Chat-Bridges“ verbindet Chat-Räume mit Discord-Channels und Telegram-Gruppen — in beide Richtungen: Website-Nachrichten erscheinen in Discord/Telegram, und wer dort schreibt, landet im Website-Raum (als [Discord] Name bzw. [Telegram] Name, mit Avatar). Einrichtung im Plugin Manager: Discord-Bot-Token + Channel-ID je Raum, Telegram-Bot-Token + Gruppen-ID je Raum, Test-Knöpfe und Anleitung stehen auf der Plugin-Seite. Kein Daemon nötig: Die Synchronisierung läuft gedrosselt beim Chat-Polling, optional per Cron-URL mit Geheimnis. AutoMod-Wortfilter gilt auch für eingehende Bridge-Nachrichten, Schleifen und Dubletten werden verhindert. Bitte danach im Plugin Manager das Plugin „Chat-Bridges“ installieren/aktivieren und die Bots einrichten.', '8.2.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.2.0');

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.2.0')
  ON DUPLICATE KEY UPDATE `value` = '8.2.0';

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.2.1 — Quests & Rangliste eigene Seite, Wall schlanker', 'Die Karten „Tägliche Quests“, „Top 5 Mitglieder“ und „Trends“ haben auf der Wall zu viel Platz genommen und sind umgezogen: Es gibt jetzt die eigene Seite „Quests & Rangliste“ (quests.php, nur für Mitglieder) mit Täglichen Quests samt Fortschritt, Top 10 der letzten 7 Tage, eigener XP-/Level-/Streak-Übersicht und XP-Anleitung. Die Wall zeigt nur noch Stories, Composer und Beiträge plus einen schmalen Link „🎯 Tägliche Quests & Rangliste“. Der neue Menüpunkt „Quests“ steht in der Community-Gruppe (Menü-Manager, auch im mobilen Kachel-Menü). Kein Schema-Wechsel (122 Tabellen).', '8.2.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.2.1');

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.2.1')
  ON DUPLICATE KEY UPDATE `value` = '8.2.1';

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.2.2 — Wall mit Autoload statt Seiten-Navigation', 'Die Wall lädt weitere Beiträge jetzt automatisch nach, sobald man ans Ende scrollt — mit Lade-Spinner, „Du bist am Ende“-Hinweis und Erneut-versuchen-Knopf bei Fehlern. Die Seiten-Navigation auf der Wall ist entfernt. Hashtag-/Profil-Filter, Reaktionen, Kommentare, Anpinnen und Löschen funktionieren auch bei nachgeladenen Beiträgen. Kein Schema-Wechsel (122 Tabellen).', '8.2.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.2.2');

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.2.2')
  ON DUPLICATE KEY UPDATE `value` = '8.2.2';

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

-- ================= v8.3.1 =================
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

-- ================= v8.3.2 =================
-- v8.3.2 Stories mobil angepasst: Ring ohne graue Box, Viewer immersiv,
-- Antwort/Reaktionen unten. Kein Schema-Wechsel (128 Tabellen).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.3.2 — Stories mobil angepasst', 'Story-Ring auf der Wall ohne graue Box: runder Avatar mit Farbverlauf-Ring (gesehen = grau), Video-/Anzahl-Badge, Name darunter. Story-Viewer jetzt richtig immersiv: Fortschritts-Segmente und Kopfzeile mit Avatar, Name und Zeit oben, Ton und Schließen rechts, Medium mittig mit unscharfem Hintergrund, Text darüber, Reaktionen und Antwortfeld fest unten (Safe-Area). Eigene Story zeigt Aufrufe und Löschen unten statt überlappend oben. Chat-Leiste und Kopfzeile werden im Viewer ausgeblendet, Halten pausiert, Tippen links/rechts blättert.', '8.3.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.3.2');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.3.2')
  ON DUPLICATE KEY UPDATE `value` = '8.3.2';

-- ================= v8.3.3 =================
-- v8.3.3 Clips-Player mobil + Ton-Fix. Kein Schema-Wechsel (128 Tabellen).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.3.3 — Clips-Player mobil + Ton-Fix', 'Clips-Feed auf dem Handy aufgeräumt wie TikTok: rechte Leiste nur noch Avatar mit Folgen-Knopf, Like, Kommentare, Teilen und Merken — Repost auf die Wall, Link kopieren, Melden und Löschen sitzen im Teilen-&-mehr-Sheet. Ton-Fix: Videos starten stumm (Browser-Regel), aber der erste Tipp aufs Video oder die sichtbare Ton-an-Pille schaltet den Ton ein, ohne zu pausieren; die Einstellung und Lautstärke werden gemerkt und gelten für alle folgenden Clips. Aufrufe stehen jetzt in der Sound-Zeile statt über den Hashtags, Avatar-Buchstabe mittig, Pause-Symbol als weißes SVG im Glas-Kreis, Suche als Glas-Kreis mit Icon. Externe Clips zeigen einen Hinweis, dass der Ton auf der Zielseite läuft.', '8.3.3', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.3.3');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.3.3')
  ON DUPLICATE KEY UPDATE `value` = '8.3.3';

-- ================= v8.4.0 =================
-- v8.4.0 Weihnachts-Theme modernisiert. Frischinstallation startet
-- weiter mit Primetime als Standard-Theme; nur das Update aktiviert
-- Weihnachten (Migration). Kein Schema-Wechsel (128 Tabellen).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.4.0 — Weihnachts-Theme modernisiert + aktiviert', 'Das Weihnachts-Theme ist komplett aufgefrischt und wird mit diesem Update automatisch aktiviert: Tannengrün, Rot und Gold statt altem Violett, Glas-Karten, hell und dunkel lesbar, auch auf dem Handy. Im Header hängt eine Girlande mit blinkenden Lichtern, das Logo trägt eine Weihnachtsmütze und daneben steht klein „Merry Christmas“. Auf der Startseite begrüßt ein großer Merry-Christmas-Schriftzug mit „Frohe Weihnachten von Rusher2510“, im Footer gibt es Ornamente und den Gruß noch einmal. Sanfter Schneefall rieselt über die Seite (max. 70 Flocken, pausiert bei verstecktem Tab, aus bei reduzierter Bewegung, nicht im Clips-Feed und nicht über dem Story-Viewer) — abschaltbar in Admin → System → Themes. Buttons, Badges, Wall, Clips und Chat bekommen festliche Akzente, Türchen 24 im Adventskalender leuchtet golden. Zurück zum normalen Design: Admin → System → Themes → Primetime aktivieren. Kein Schema-Wechsel (128 Tabellen).', '8.4.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.4.0');

INSERT INTO settings (`key`, `value`) VALUES ('christmas_snow', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.4.0')
  ON DUPLICATE KEY UPDATE `value` = '8.4.0';

-- ================= v8.5.0 =================
-- v8.5.0 Startseiten-Redesign (Status-Karten Minecraft/Discord, Hero,
-- Twitch-Live-Banner, Wall-Vorschau nur fuer Mitglieder, Projekte/
-- Artikel-Karten, Event-Countdown, Community-Zahlen + Top 5, eigene
-- Level/XP/Quest-Uebersicht). Kein Schema-Wechsel (128 Tabellen).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.5.0 — Startseite neu: Status-Karten, Wall-Vorschau & Premium-Design', 'Die Startseite ist komplett neu aufgebaut: Oben zeigen zwei Status-Karten den Minecraft-Server (online/offline, Spieler, Version, Ping, Adresse mit Kopier-Knopf — Daten aus dem Plugin „Spielserver-Status") und den Discord-Server (Online-Zahl, Mitglieder, Beitreten-Knopf — Daten aus dem Plugin „Discord-Widget"); die alten Plugin-Karten erscheinen nicht mehr doppelt. Darunter der Hero „Hey, ich bin rusher2510." mit Mitgliederzahl, ein Twitch-Banner nur wenn der Kanal wirklich live ist, die neuesten Wall-Beiträge mit Bild/Clip/Reaktionen/Hashtags (nur für Mitglieder — Gäste sehen einen Teaser mit Login-Knopf), neueste Projekte und Artikel als Karten, das nächste Event mit Countdown, Community-Zahlen mit Top 5 der Woche (Gäste sehen nur die XP-Werte, keine Namen) und für Mitglieder die eigene Level/XP/Quest-Übersicht. Design: Violett #7C3AED → Blau-Verläufe, runde Karten, dezente Schatten, hell und dunkel, mobil kompakt. Das Weihnachts-Theme bleibt aktiv und integriert (Merry-Christmas-Schriftzug kompakt im Hero, Girlande, Schneefall). Jeder Bereich ist in Admin → Einstellungen einzeln abschaltbar. Kein Schema-Wechsel (128 Tabellen).', '8.5.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.5.0');

-- Startseiten-Bereiche: Standard alle an (nur setzen, wenn nie gespeichert).
INSERT INTO settings (`key`, `value`) VALUES ('home_show_status', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_hero', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_twitch', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_wall', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_projects', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_articles', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_event', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_community', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_news', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.5.0')
  ON DUPLICATE KEY UPDATE `value` = '8.5.0';

-- ================= v8.6.0 =================
-- v8.5.0 -> v8.6.0 Punkte-Shop-Redesign (Guthaben + Level/XP,
-- Filter Alle/Rahmen/Titel/Booster/Effekte/Bundles, Suche/Sortierung,
-- Item-Karten mit Vorschau + Seltenheit grau/blau/lila/gold, Kaufen +
-- Verschenken atomar mit Benachrichtigung, Tages-Gratis 1x/Tag,
-- Beliebte/Neue Items, Weihnachts-Sektion). Idempotent, Version zuletzt.
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS rarity ENUM('common','rare','epic','legendary') NOT NULL DEFAULT 'common' AFTER season;
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS category VARCHAR(30) NOT NULL DEFAULT '' AFTER rarity;
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS bundle_items VARCHAR(255) NOT NULL DEFAULT '' AFTER category;
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS icon VARCHAR(16) NOT NULL DEFAULT '' AFTER bundle_items;
ALTER TABLE shop_items MODIFY `type` ENUM('name_color','title','frame','glow','freezer','background','animated_color','chat_effect','booster','custom_title','badge','emoji_pack','bundle') NOT NULL;
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review','chat_mention','moderation_warning','shop_gift') NOT NULL DEFAULT 'wall_like';

CREATE TABLE IF NOT EXISTS shop_daily_claims (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  claim_date DATE NOT NULL,
  reward_kind VARCHAR(20) NOT NULL DEFAULT 'points',
  reward_value VARCHAR(100) NOT NULL DEFAULT '',
  shop_item_id INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_member_day (member_id, claim_date),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Kategorie aus dem Typ nachtragen (nur wo noch leer).
UPDATE shop_items SET category = 'rahmen' WHERE category = '' AND `type` IN ('frame','background');
UPDATE shop_items SET category = 'titel' WHERE category = '' AND `type` IN ('title','custom_title','badge');
UPDATE shop_items SET category = 'booster' WHERE category = '' AND `type` IN ('booster','freezer');
UPDATE shop_items SET category = 'bundles' WHERE category = '' AND `type` = 'bundle';
UPDATE shop_items SET category = 'effekte' WHERE category = '';

-- Seltenheit aus dem Preis ableiten (nur Standard 'common' anfassen,
-- damit Admin-Anpassungen bei erneutem Lauf erhalten bleiben).
UPDATE shop_items SET rarity = 'rare' WHERE rarity = 'common' AND price >= 200 AND price < 600;
UPDATE shop_items SET rarity = 'epic' WHERE rarity = 'common' AND price >= 600 AND price < 1500;
UPDATE shop_items SET rarity = 'legendary' WHERE rarity = 'common' AND price >= 1500;

-- Neue Items: Bundles, Effekt, Weihnachten (dezent, Saison).
INSERT IGNORE INTO shop_items (slug, name, `type`, price, `value`, description, season, rarity, category, bundle_items, icon) VALUES
('bundle-starter', 'Starter-Bundle', 'bundle', 300, 'bundle', 'Namensfarbe Türkis + Titel „Frisch dabei“ + Emoji-Pack Starter — zusammen günstiger!', '', 'epic', 'bundles', 'farbe-tuerkis,titel-frisch-dabei,emoji-pack-starter', '🎁'),
('bundle-gamer', 'Gamer-Bundle', 'bundle', 1500, 'bundle', 'Profilrahmen Neon + animierte Feuer-Namensfarbe + Chat-Effekt Lila.', '', 'legendary', 'bundles', 'rahmen-neon,anim-feuer,chat-lila', '🎮'),
('effekt-sternenstaub', 'Effekt Sternenstaub', 'glow', 900, 'glow', 'Dein Profilbild funkelt wie Sternenstaub.', '', 'epic', 'effekte', '', '✨'),
('rahmen-weihnachten', 'Profilrahmen Weihnachten', 'frame', 600, 'christmas', 'Rot-grüner Weihnachtsrahmen mit Gold-Glow.', 'Weihnachten', 'epic', 'rahmen', '', '🎄'),
('titel-frohe-weihnachten', 'Titel „Frohe Weihnachten“', 'title', 300, 'Frohe Weihnachten 🎄', 'Festlicher Titel unter deinem Namen.', 'Weihnachten', 'rare', 'titel', '', '🎅'),
('effekt-schnee', 'Effekt Schneeglow', 'glow', 800, 'glow', 'Winterliches Leuchten ums Profilbild.', 'Weihnachten', 'epic', 'effekte', '', '❄️'),
('bundle-weihnachten', 'Weihnachts-Bundle', 'bundle', 900, 'bundle', 'Profilrahmen Weihnachten + Titel „Frohe Weihnachten“ + Namensfarbe Rot.', 'Weihnachten', 'epic', 'bundles', 'rahmen-weihnachten,titel-frohe-weihnachten,farbe-rot', '🎄');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.6.0 — Punkte-Shop neu: Guthaben, Seltenheiten, Bundles & Tages-Gratis', 'Der Punkte-Shop ist komplett neu aufgebaut: Oben stehen dein Punkte-Guthaben groß und dein Level mit XP-Fortschrittsbalken. Darunter eine Filter-Leiste (Alle, Rahmen, Titel, Booster, Effekte, Bundles) mit Suche und Sortierung. Jede Item-Karte zeigt eine Vorschau (Rahmen, Namensfarbe, Titel, Chat-Effekt …), die Seltenheit in Grau/Blau/Lila/Gold, den Preis und die Knöpfe Kaufen und Verschenken — Verschenken geht per Mitglieder-Suche, der Beschenkte bekommt eine Benachrichtigung, Punkte werden atomar abgebucht. Neu sind Bundles (mehrere Items zusammen günstiger), ein tägliches Gratis-Item (1x pro Tag abholen, rotierende Belohnung), die Sektionen Beliebte Items und Neu im Shop, eine Sidebar mit aktiven Boostern und „So verdienst du Punkte“ sowie eine dezente Weihnachts-Sektion bei aktivem Weihnachts-Theme. Im Admin-Panel lassen sich Seltenheit, Kategorie, Icon und Bundle-Inhalte pflegen. Neue Tabelle shop_daily_claims (129 Tabellen).', '8.6.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.6.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.6.0')
  ON DUPLICATE KEY UPDATE `value` = '8.6.0';

-- ================= v8.6.1 =================
-- v8.6.0 -> v8.6.1 Punkte-Shop Mobile-Overflow-Fix (nur CSS,
-- kein Schema-Wechsel, 129 Tabellen).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.6.1 — Punkte-Shop mobil + Glücksrad repariert', 'Die Karten im Punkte-Shop (Guthaben, Level, Tägliches Gratis-Item, Aktuelle Booster) liefen auf dem Handy rechts aus dem Bild. Ursache waren Grid-Spalten ohne Mindestbreiten-Grenze, die von breiten Inhalten wie der Filter-Leiste über die Bildschirmbreite gedrückt wurden. Jetzt bleiben alle Shop-Karten innerhalb der Bildschirmbreite, die Filter-Leiste scrollt seitlich und Item-Karten, Suche und Knöpfe passen auch auf schmale Displays (360/390 px). Außerdem ist das Glücksrad repariert: 8 gleich große Segmente (2, 5, 10, 15, 25, 50, 100, JACKPOT 250) mit klarer Beschriftung, Zeiger oben, und die Dreh-Animation landet jetzt exakt auf dem vom Server bestimmten Ergebnis-Segment statt zufällig. Nur CSS/Anzeige, kein Schema-Wechsel (129 Tabellen).', '8.6.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.6.1');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.6.1')
  ON DUPLICATE KEY UPDATE `value` = '8.6.1';

-- ================= v8.7.0 =================
-- v8.6.1 -> v8.7.0: 74 neue verdienbare Badges (101 gesamt, 98 mit automatischer Vergabe), Kategorien/
-- Stufen/Seltenheiten, Profil-Badge-Zeile + Showcase (max. 5),
-- Inventar-Seite. Idempotent: INSERT IGNORE (slug UNIQUE), Spalten
-- ADD COLUMN IF NOT EXISTS, Menü INSERT IGNORE, Version zuletzt.
ALTER TABLE badges ADD COLUMN IF NOT EXISTS category VARCHAR(50) NOT NULL DEFAULT 'start' AFTER rule_value;
ALTER TABLE badges ADD COLUMN IF NOT EXISTS tier VARCHAR(20) NOT NULL DEFAULT 'bronze' AFTER category;
ALTER TABLE badges ADD COLUMN IF NOT EXISTS rarity VARCHAR(20) NOT NULL DEFAULT 'gewoehnlich' AFTER tier;
ALTER TABLE badges ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 0 AFTER rarity;

UPDATE badges SET
  category = CASE slug WHEN 'erster-login' THEN 'start' WHEN 'stammgast' THEN 'start' WHEN 'monatsheld' THEN 'start' WHEN 'streak-3' THEN 'quests' WHEN 'streak-7' THEN 'quests' WHEN 'streak-30' THEN 'quests' WHEN 'punkte-100' THEN 'quests' WHEN 'punkte-500' THEN 'quests' WHEN 'punkte-1000' THEN 'quests' WHEN 'punkte-5000' THEN 'quests' WHEN 'wall-1' THEN 'wall' WHEN 'wall-10' THEN 'wall' WHEN 'wall-50' THEN 'wall' WHEN 'kommentar-10' THEN 'interaktion' WHEN 'spiel-1' THEN 'gaming' WHEN 'spiel-10' THEN 'gaming' WHEN 'gluecksrad-1' THEN 'shop' WHEN 'haustier-1' THEN 'gaming' WHEN 'shop-1' THEN 'shop' WHEN 'freund-1' THEN 'freunde' WHEN 'freund-5' THEN 'freunde' WHEN 'forum-1' THEN 'forum' WHEN 'forum-10' THEN 'forum' WHEN 'squad-1' THEN 'gaming' WHEN 'badge-vip' THEN 'shop' WHEN 'badge-legende' THEN 'shop' WHEN 'advent-2026' THEN 'saison' ELSE category END,
  tier = CASE slug WHEN 'erster-login' THEN 'bronze' WHEN 'stammgast' THEN 'bronze' WHEN 'monatsheld' THEN 'gold' WHEN 'streak-3' THEN 'bronze' WHEN 'streak-7' THEN 'silber' WHEN 'streak-30' THEN 'diamant' WHEN 'punkte-100' THEN 'bronze' WHEN 'punkte-500' THEN 'silber' WHEN 'punkte-1000' THEN 'gold' WHEN 'punkte-5000' THEN 'diamant' WHEN 'wall-1' THEN 'bronze' WHEN 'wall-10' THEN 'bronze' WHEN 'wall-50' THEN 'gold' WHEN 'kommentar-10' THEN 'bronze' WHEN 'spiel-1' THEN 'bronze' WHEN 'spiel-10' THEN 'bronze' WHEN 'gluecksrad-1' THEN 'bronze' WHEN 'haustier-1' THEN 'bronze' WHEN 'shop-1' THEN 'bronze' WHEN 'freund-1' THEN 'bronze' WHEN 'freund-5' THEN 'silber' WHEN 'forum-1' THEN 'bronze' WHEN 'forum-10' THEN 'silber' WHEN 'squad-1' THEN 'bronze' WHEN 'badge-vip' THEN 'gold' WHEN 'badge-legende' THEN 'diamant' WHEN 'advent-2026' THEN 'gold' ELSE tier END,
  rarity = CASE slug WHEN 'erster-login' THEN 'gewoehnlich' WHEN 'stammgast' THEN 'selten' WHEN 'monatsheld' THEN 'episch' WHEN 'streak-3' THEN 'selten' WHEN 'streak-7' THEN 'selten' WHEN 'streak-30' THEN 'legendaer' WHEN 'punkte-100' THEN 'selten' WHEN 'punkte-500' THEN 'selten' WHEN 'punkte-1000' THEN 'episch' WHEN 'punkte-5000' THEN 'legendaer' WHEN 'wall-1' THEN 'gewoehnlich' WHEN 'wall-10' THEN 'selten' WHEN 'wall-50' THEN 'episch' WHEN 'kommentar-10' THEN 'selten' WHEN 'spiel-1' THEN 'gewoehnlich' WHEN 'spiel-10' THEN 'selten' WHEN 'gluecksrad-1' THEN 'gewoehnlich' WHEN 'haustier-1' THEN 'selten' WHEN 'shop-1' THEN 'selten' WHEN 'freund-1' THEN 'selten' WHEN 'freund-5' THEN 'selten' WHEN 'forum-1' THEN 'selten' WHEN 'forum-10' THEN 'selten' WHEN 'squad-1' THEN 'selten' WHEN 'badge-vip' THEN 'episch' WHEN 'badge-legende' THEN 'legendaer' WHEN 'advent-2026' THEN 'legendaer' ELSE rarity END;

INSERT IGNORE INTO badges (slug, name, description, icon, points, rule_key, rule_value, category, tier, rarity, sort_order) VALUES
('profil-komplett', 'Profil komplett', 'Avatar, Über-mich und Lieblingsspiel ausgefüllt.', '🪪', 25, 'profile_fields', 3, 'start', 'bronze', 'selten', 100),
('email-bestaetigt', 'E-Mail bestätigt', 'E-Mail-Adresse bestätigt.', '✉️', 10, 'email_confirmed', 1, 'start', 'bronze', 'gewoehnlich', 101),
('willkommen-fertig', 'Gut angekommen', 'Willkommens-Checkliste abgeschlossen.', '🎉', 25, 'welcome_done', 1, 'start', 'bronze', 'selten', 102),
('sicher-2fa', 'Sicher unterwegs', 'Zwei-Faktor-Authentifizierung aktiviert.', '🔐', 50, 'twofa', 1, 'start', 'silber', 'episch', 103),
('wall-25', 'Wall-Regular', '25 Wall-Beiträge geschrieben.', '📰', 50, 'wall_posts', 25, 'wall', 'silber', 'selten', 104),
('wall-100', 'Wall-Legende', '100 Wall-Beiträge geschrieben.', '🏆', 150, 'wall_posts', 100, 'wall', 'gold', 'episch', 105),
('wall-media-5', 'Bildermacher', '5 Wall-Beiträge mit Bild oder Video gepostet.', '📸', 25, 'wall_media', 5, 'wall', 'bronze', 'selten', 106),
('wall-media-25', 'Medien-Profi', '25 Wall-Beiträge mit Bild oder Video gepostet.', '🎬', 75, 'wall_media', 25, 'wall', 'silber', 'episch', 107),
('reposter-10', 'Verbreiter', '10 Beiträge repostet.', '🔁', 25, 'reposts_given', 10, 'wall', 'bronze', 'selten', 108),
('gespeichert-10', 'Sammler', '10 Beiträge gespeichert.', '🔖', 25, 'wall_saved', 10, 'wall', 'bronze', 'selten', 109),
('kommentar-50', 'Kommentar-Profi', '50 Kommentare geschrieben.', '💬', 75, 'comments', 50, 'interaktion', 'silber', 'episch', 110),
('reaktionen-25', 'Reaktionsfreudig', '25 Reaktionen vergeben.', '❤️', 25, 'reactions_given', 25, 'interaktion', 'bronze', 'selten', 111),
('reaktionen-100', 'Emoji-Meister', '100 Reaktionen vergeben.', '😍', 75, 'reactions_given', 100, 'interaktion', 'silber', 'episch', 112),
('reaktionen-erhalten-25', 'Beliebter Beitrag', '25 Reaktionen auf eigene Beiträge erhalten.', '🌟', 50, 'reactions_received', 25, 'interaktion', 'silber', 'selten', 113),
('reaktionen-erhalten-100', 'Community-Liebling', '100 Reaktionen auf eigene Beiträge erhalten.', '💖', 150, 'reactions_received', 100, 'interaktion', 'gold', 'legendaer', 114),
('kommentar-likes-25', 'Kommentar-Fan', '25 Kommentare gelikt.', '👍', 25, 'comment_likes_given', 25, 'interaktion', 'bronze', 'selten', 115),
('forum-thema-1', 'Themenstarter', 'Das erste Forum-Thema erstellt.', '🧵', 25, 'forum_topics', 1, 'forum', 'bronze', 'selten', 116),
('forum-thema-10', 'Diskussionsleiter', '10 Forum-Themen erstellt.', '🗣️', 75, 'forum_topics', 10, 'forum', 'silber', 'episch', 117),
('forum-50', 'Forum-Veteran', '50 Forum-Beiträge geschrieben.', '📚', 100, 'forum_posts', 50, 'forum', 'gold', 'episch', 118),
('forum-votes-25', 'Stimmgeber', '25 Forum-Beiträge bewertet.', '🗳️', 25, 'forum_votes', 25, 'forum', 'bronze', 'selten', 119),
('beste-antwort-1', 'Hilfreiche Antwort', 'Eine Antwort wurde als beste markiert.', '✅', 50, 'best_answers', 1, 'forum', 'silber', 'episch', 120),
('beste-antwort-5', 'Problemlöser', '5 Antworten wurden als beste markiert.', '🧠', 150, 'best_answers', 5, 'forum', 'gold', 'legendaer', 121),
('chat-10', 'Chat-Einsteiger', '10 Chat-Nachrichten geschrieben.', '💬', 10, 'chat_messages', 10, 'chat', 'bronze', 'gewoehnlich', 122),
('chat-100', 'Chat-Regular', '100 Chat-Nachrichten geschrieben.', '🗨️', 50, 'chat_messages', 100, 'chat', 'silber', 'selten', 123),
('chat-500', 'Chat-Legende', '500 Chat-Nachrichten geschrieben.', '⌨️', 150, 'chat_messages', 500, 'chat', 'gold', 'episch', 124),
('chat-voice-5', 'Stimme der Community', '5 Sprachnachrichten geschickt.', '🎤', 50, 'chat_voice', 5, 'chat', 'silber', 'episch', 125),
('chat-bild-5', 'Bilderschicker', '5 Bilder im Chat geschickt.', '🖼️', 25, 'chat_images', 5, 'chat', 'bronze', 'selten', 126),
('chat-reaktionen-25', 'Chat-Reagierer', '25 Reaktionen im Chat vergeben.', '⚡', 25, 'chat_reactions', 25, 'chat', 'bronze', 'selten', 127),
('clip-1', 'Erster Clip', 'Den ersten Clip hochgeladen.', '🎥', 25, 'clips', 1, 'clips', 'bronze', 'selten', 128),
('clip-10', 'Clip-Creator', '10 Clips hochgeladen.', '📹', 100, 'clips', 10, 'clips', 'gold', 'episch', 129),
('clip-likes-erhalten-25', 'Clip-Star', '25 Likes auf eigene Clips erhalten.', '❤️‍🔥', 75, 'clip_likes_received', 25, 'clips', 'silber', 'episch', 130),
('clip-kommentar-10', 'Clip-Kommentator', '10 Clip-Kommentare geschrieben.', '🎞️', 25, 'clip_comments', 10, 'clips', 'bronze', 'selten', 131),
('story-1', 'Storyteller', 'Die erste Story gepostet.', '📖', 10, 'stories', 1, 'clips', 'bronze', 'gewoehnlich', 132),
('story-10', 'Story-Profi', '10 Stories gepostet.', '🌈', 50, 'stories', 10, 'clips', 'silber', 'selten', 133),
('story-reaktionen-10', 'Story-Fan', '10 Reaktionen auf Stories vergeben.', '🔥', 25, 'story_reactions', 10, 'clips', 'bronze', 'selten', 134),
('freund-10', 'Freundschaftsprofi', '10 Freunde gefunden.', '🤗', 100, 'friends', 10, 'freunde', 'gold', 'episch', 135),
('folgen-10', 'Netzwerker', '10 Mitgliedern gefolgt.', '➕', 25, 'follows_given', 10, 'freunde', 'bronze', 'selten', 136),
('follower-10', 'Aufsteiger', '10 Follower erreicht.', '📈', 50, 'followers', 10, 'freunde', 'silber', 'selten', 137),
('follower-25', 'Influencer', '25 Follower erreicht.', '🌐', 150, 'followers', 25, 'freunde', 'gold', 'legendaer', 138),
('quests-10', 'Quest-Einsteiger', '10 tägliche Quests abgeschlossen.', '🎯', 25, 'quests_done', 10, 'quests', 'bronze', 'selten', 139),
('quests-50', 'Quest-Jäger', '50 tägliche Quests abgeschlossen.', '🏹', 75, 'quests_done', 50, 'quests', 'silber', 'episch', 140),
('quests-100', 'Quest-Meister', '100 tägliche Quests abgeschlossen.', '⚔️', 150, 'quests_done', 100, 'quests', 'gold', 'legendaer', 141),
('level-3', 'Profi-Level', 'Level 3 erreicht.', '🥉', 50, 'level', 3, 'quests', 'silber', 'selten', 142),
('level-5', 'Legenden-Level', 'Level 5 erreicht.', '🥇', 200, 'level', 5, 'quests', 'diamant', 'legendaer', 143),
('streak-14', 'Zwei Wochen stark', 'Login-Streak von 14 Tagen erreicht.', '🌋', 100, 'streak', 14, 'quests', 'gold', 'episch', 144),
('shop-10', 'Shop-Stammkunde', '10 Items im Punkte-Shop besitzen.', '🛒', 50, 'shop', 10, 'shop', 'silber', 'selten', 145),
('shop-25', 'Shop-Sammler', '25 Items im Punkte-Shop besitzen.', '💎', 150, 'shop', 25, 'shop', 'gold', 'legendaer', 146),
('geschenk-1', 'Großzügig', 'Das erste Geschenk verschenkt.', '🎁', 25, 'gifts_given', 1, 'shop', 'bronze', 'selten', 147),
('geschenk-5', 'Geschenke-Meister', '5 Geschenke verschenkt.', '🎀', 75, 'gifts_given', 5, 'shop', 'silber', 'episch', 148),
('tages-gratis-7', 'Gratis-Sammler', '7× das tägliche Gratis-Item abgeholt.', '🧧', 25, 'daily_claims', 7, 'shop', 'bronze', 'selten', 149),
('tages-gratis-30', 'Gratis-Profi', '30× das tägliche Gratis-Item abgeholt.', '💰', 100, 'daily_claims', 30, 'shop', 'gold', 'episch', 150),
('rad-10', 'Rad-Regular', '10× am Glücksrad gedreht.', '🎡', 50, 'wheel', 10, 'shop', 'silber', 'selten', 151),
('rad-jackpot', 'JACKPOT!', 'Den Jackpot am Glücksrad geknackt.', '🎰', 250, 'wheel_jackpot', 1, 'shop', 'diamant', 'legendaer', 152),
('event-1', 'Event-Gast', 'Zu einem Event angemeldet.', '🎟️', 10, 'events_joined', 1, 'events', 'bronze', 'gewoehnlich', 153),
('event-5', 'Event-Regular', 'Zu 5 Events angemeldet.', '🎪', 50, 'events_joined', 5, 'events', 'silber', 'selten', 154),
('event-10', 'Event-Legende', 'Zu 10 Events angemeldet.', '🎆', 100, 'events_joined', 10, 'events', 'gold', 'episch', 155),
('spiel-50', 'Mini-Spiel-Meister', '50 Mini-Spiele gespielt.', '🕹️', 100, 'games', 50, 'gaming', 'gold', 'episch', 156),
('haustier-3', 'Tierfamilie', '3 Haustiere adoptiert.', '🐶', 75, 'pets', 3, 'gaming', 'silber', 'episch', 157),
('squad-beitraege-10', 'Squad-Stimme', '10 Squad-Beiträge geschrieben.', '🛡️', 50, 'squad_posts', 10, 'gaming', 'silber', 'selten', 158),
('lfg-1', 'Mitspieler gesucht', 'Den ersten LFG-Beitrag erstellt.', '🎮', 25, 'lfg_posts', 1, 'gaming', 'bronze', 'selten', 159),
('umfrage-10', 'Meinungsmacher', 'An 10 Umfragen teilgenommen.', '📊', 25, 'poll_votes', 10, 'gaming', 'bronze', 'selten', 160),
('wettbewerb-1', 'Wettkämpfer', 'An einem Wettbewerb teilgenommen.', '🏅', 25, 'competitions', 1, 'gaming', 'bronze', 'selten', 161),
('advent-1', 'Erstes Türchen', 'Ein Advents-Türchen geöffnet.', '🎄', 10, 'advent_opens', 1, 'saison', 'bronze', 'gewoehnlich', 162),
('advent-12', 'Halbzeit im Advent', '12 Advents-Türchen geöffnet.', '⭐', 50, 'advent_opens', 12, 'saison', 'silber', 'selten', 163),
('advent-24', 'Advents-Meister', 'Alle 24 Advents-Türchen geöffnet.', '🎅', 150, 'advent_opens', 24, 'saison', 'gold', 'legendaer', 164),
('weihnachts-post', 'Weihnachtsgruß', 'Im Dezember einen Wall-Beitrag gepostet.', '❄️', 25, 'christmas_posts', 1, 'saison', 'bronze', 'selten', 165),
('dezember-aktiv', 'Winteraktiv', 'An 5 Dezember-Tagen eingeloggt.', '☃️', 50, 'december_logins', 5, 'saison', 'silber', 'episch', 166),
('dabei-30', 'Ein Monat dabei', '30 Tage Mitglied der Community.', '📅', 25, 'member_days', 30, 'meilensteine', 'bronze', 'selten', 167),
('dabei-90', 'Drei Monate dabei', '90 Tage Mitglied der Community.', '🗓️', 50, 'member_days', 90, 'meilensteine', 'silber', 'selten', 168),
('dabei-180', 'Halbes Jahr dabei', '180 Tage Mitglied der Community.', '🎂', 100, 'member_days', 180, 'meilensteine', 'gold', 'episch', 169),
('dabei-365', 'Ein Jahr dabei', '365 Tage Mitglied der Community.', '👑', 250, 'member_days', 365, 'meilensteine', 'diamant', 'legendaer', 170),
('badges-10', 'Badge-Sammler', '10 Badges freigeschaltet.', '🏅', 50, 'badges_earned', 10, 'meilensteine', 'silber', 'selten', 171),
('badges-25', 'Badge-Jäger', '25 Badges freigeschaltet.', '🎖️', 100, 'badges_earned', 25, 'meilensteine', 'gold', 'episch', 172),
('badges-50', 'Badge-Legende', '50 Badges freigeschaltet.', '💠', 250, 'badges_earned', 50, 'meilensteine', 'diamant', 'legendaer', 173);

INSERT IGNORE INTO menu_items (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom)
VALUES ('inventar', 'Inventar', 'inventar.php', '🎒', 'community', 195, 'members', 1, 0, 0);


-- v8.7.0 Shop-Erweiterung: Profil-Items (23 neue Items, Kategorie Profil).
ALTER TABLE shop_items MODIFY `type` ENUM('name_color','title','frame','glow','freezer','background','animated_color','chat_effect','booster','custom_title','badge','emoji_pack','bundle','profile_bg','banner_effect','anim_frame','name_effect','profile_theme','chat_bubble','wall_frame','badge_slot','profile_effect') NOT NULL;
INSERT IGNORE INTO shop_items (slug, name, `type`, price, `value`, description, season, rarity, category, bundle_items, icon) VALUES
('profil-bg-galaxie', 'Profil-Hintergrund Galaxie', 'profile_bg', 800, 'galaxie', 'Tiefer Galaxie-Verlauf hinter deinem Profil.', '', 'epic', 'profil', '', '🪐'),
('profil-bg-sonnenuntergang', 'Profil-Hintergrund Sonnenuntergang', 'profile_bg', 500, 'sonnenuntergang', 'Warmer Orange-Lila-Verlauf für dein Profil.', '', 'rare', 'profil', '', '🌇'),
('profil-bg-matrix', 'Profil-Hintergrund Matrix', 'profile_bg', 1200, 'matrix', 'Grüner Code-Look für Coding-Fans.', '', 'legendary', 'profil', '', '💻'),
('banner-glitzer', 'Banner-Effekt Glitzer', 'banner_effect', 600, 'glitzer', 'Funkelnder Glitzer über deinem Profil-Banner.', '', 'epic', 'profil', '', '✨'),
('banner-wellen', 'Banner-Effekt Wellen', 'banner_effect', 400, 'wellen', 'Sanfte Wellenbewegung im Profil-Banner.', '', 'rare', 'profil', '', '🌊'),
('rahmen-anim-neon', 'Animierter Rahmen Neon-Rotate', 'anim_frame', 1000, 'neon-rotate', 'Rotierender Neon-Ring ums Profilbild.', '', 'epic', 'profil', '', '💜'),
('rahmen-anim-gold', 'Animierter Rahmen Gold-Shine', 'anim_frame', 1500, 'gold-shine', 'Goldener Glanz läuft um dein Profilbild.', '', 'legendary', 'profil', '', '👑'),
('rahmen-anim-puls', 'Animierter Rahmen Puls', 'anim_frame', 700, 'puls', 'Sanft pulsierender Leuchtrahmen.', '', 'epic', 'profil', '', '💓'),
('name-gradient-violett', 'Namens-Effekt Gradient Violett', 'name_effect', 600, 'gradient-violett', 'Dein Name im Violett-Blau-Verlauf.', '', 'epic', 'profil', '', '🎨'),
('name-glow-blau', 'Namens-Effekt Glow Blau', 'name_effect', 500, 'glow-blau', 'Dein Name leuchtet blau.', '', 'rare', 'profil', '', '🔵'),
('name-glitzer-gold', 'Namens-Effekt Glitzer Gold', 'name_effect', 1200, 'glitzer-gold', 'Goldener Glitzer über deinem Namen.', '', 'legendary', 'profil', '', '🌟'),
('theme-ozean', 'Profil-Theme Ozean', 'profile_theme', 900, 'ozean', 'Blau-Türkis-Farbpaket für dein ganzes Profil.', '', 'epic', 'profil', '', '🌊'),
('theme-sakura', 'Profil-Theme Sakura', 'profile_theme', 900, 'sakura', 'Rosa Kirschblüten-Farbpaket für dein Profil.', '', 'epic', 'profil', '', '🌸'),
('theme-midnight', 'Profil-Theme Midnight', 'profile_theme', 1300, 'midnight', 'Tiefes Nachtblau mit Violett für dein Profil.', '', 'legendary', 'profil', '', '🌙'),
('bubble-violett', 'Chat-Bubble Violett', 'chat_bubble', 400, 'violett', 'Violette Sprechblasen im Chat-Look deines Profils.', '', 'rare', 'profil', '', '💬'),
('bubble-glas', 'Chat-Bubble Glas', 'chat_bubble', 700, 'glas', 'Glas-Effekt für deine Chat-Bubbles.', '', 'epic', 'profil', '', '🫧'),
('wall-rahmen-neon', 'Wall-Post-Rahmen Neon', 'wall_frame', 600, 'neon', 'Neon-Rahmen um deine Wall-Beiträge.', '', 'epic', 'profil', '', '🖼️'),
('wall-rahmen-gold', 'Wall-Post-Rahmen Gold', 'wall_frame', 1000, 'gold', 'Goldener Rahmen um deine Wall-Beiträge.', '', 'epic', 'profil', '', '🏆'),
('badge-slot-plus2', 'Badge-Showcase +2 Slots', 'badge_slot', 800, '2', '2 zusätzliche Showcase-Badges im Profil (gesamt 7).', '', 'epic', 'profil', '', '🏅'),
('badge-slot-plus5', 'Badge-Showcase +5 Slots', 'badge_slot', 1800, '5', '5 zusätzliche Showcase-Badges im Profil (gesamt 10).', '', 'legendary', 'profil', '', '🎖️'),
('profil-effekt-schnee', 'Profil-Effekt Schnee', 'profile_effect', 700, 'schnee', 'Dezente Schneeflocken auf deinem Profil (abschaltbar).', '', 'epic', 'profil', '', '❄️'),
('profil-effekt-sterne', 'Profil-Effekt Sterne', 'profile_effect', 700, 'sterne', 'Funkelnde Sterne auf deinem Profil (abschaltbar).', '', 'epic', 'profil', '', '⭐'),
('profil-effekt-herzen', 'Profil-Effekt Herzen', 'profile_effect', 700, 'herzen', 'Schwebende Herzen auf deinem Profil (abschaltbar).', '', 'epic', 'profil', '', '💖');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.7.0 — 101 Badges, Profil-Badges & Inventar', '74 neue verdienbare Badges — insgesamt 101 Badges (98 automatisch verdienbar) in 13 Kategorien (Start, Wall, Interaktion, Forum, Chat, Clips & Stories, Freunde & Folgen, Quests & Level, Shop & Glücksrad, Events, Gaming, Saison/Weihnachten, Meilensteine) mit Stufen Bronze/Silber/Gold/Diamant, Seltenheiten, Fortschrittsanzeige und Punkte-Belohnung. Vergabe automatisch bei der Aktion (Chat, Clips, Events, Folgen, Quests …) plus Nachprüfung beim Login und auf der Badges-Seite, Benachrichtigung bei Freischaltung. Badges-Seite neu mit Filtern, Suche und Fortschritt. Im Profil wie bei Discord: Badge-Zeile neben dem Namen mit Tooltip, bis zu 5 Showcase-Badges wählbar, Badge-Sammlung mit Fortschritt (nur für dich sichtbar), andere Mitglieder sehen nur verdiente Badges. Neue Inventar-Seite: Shop-Items an-/ablegen, Showcase wählen, erhaltene Geschenke und Kaufverlauf. Admin → Badges zum Anlegen und Bearbeiten. Dazu 23 neue Profil-Shop-Items (Profil-Hintergründe, Banner-Effekte, animierte Avatar-Rahmen, Namens-Effekte, Profil-Themes, Chat-Bubbles, Wall-Post-Rahmen, extra Badge-Showcase-Slots, Profil-Partikel Schnee/Sterne/Herzen — dezent, abschaltbar, reduced-motion-sicher), anlegbar im Inventar und sichtbar im Profil. Kein neues Tabellen-Schema (129 Tabellen), nur neue Spalten an badges.', '8.7.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.7.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.7.0')
  ON DUPLICATE KEY UPDATE `value` = '8.7.0';

-- ================= v8.8.0 =================
-- v8.7.0 -> v8.8.0: Punkte-Shop wie Discords Profil-Shop — Tabs/
-- Kollektionen, Featured + Countdown, Avatar-Dekorationen, Profil-
-- Overlays, Namensschilder, Wunschliste, limitierte Items.
-- Idempotent: ADD COLUMN IF NOT EXISTS, CREATE TABLE IF NOT EXISTS,
-- INSERT IGNORE (slug UNIQUE), Version zuletzt.
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS collection VARCHAR(50) NOT NULL DEFAULT '' AFTER icon;
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS limited_until DATETIME NULL DEFAULT NULL AFTER collection;
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS featured TINYINT(1) NOT NULL DEFAULT 0 AFTER limited_until;
ALTER TABLE shop_items MODIFY `type` ENUM('name_color','title','frame','glow','freezer','background','animated_color','chat_effect','booster','custom_title','badge','emoji_pack','bundle','profile_bg','banner_effect','anim_frame','name_effect','profile_theme','chat_bubble','wall_frame','badge_slot','profile_effect','avatar_decoration','profile_overlay','nameplate') NOT NULL;

CREATE TABLE IF NOT EXISTS shop_wishlist (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  item_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_member_item (member_id, item_id),
  INDEX idx_member (member_id),
  INDEX idx_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO shop_items (slug, name, `type`, price, `value`, description, season, rarity, category, bundle_items, icon, collection, featured, limited_until) VALUES
('deko-schnee-ring','Avatar-Dekoration Schnee-Ring','avatar_decoration',600,'schnee-ring','Funkelnder Schneering um dein Profilbild.','Weihnachten','rare','profil','','❄️','weihnachten',0,'2027-01-06 23:59:59'),
('deko-tannen-kranz','Avatar-Dekoration Tannen-Kranz','avatar_decoration',800,'tannen-kranz','Grüner Tannenkranz mit Lichtern ums Profilbild.','Weihnachten','epic','profil','','🎄','weihnachten',0,'2027-01-06 23:59:59'),
('deko-rentier-ohren','Avatar-Dekoration Rentier-Ohren','avatar_decoration',700,'rentier-ohren','Süße Rentier-Ohren über deinem Avatar.','Weihnachten','epic','profil','','🦌','weihnachten',0,'2027-01-06 23:59:59'),
('deko-eis-kristalle','Avatar-Dekoration Eis-Kristalle','avatar_decoration',1100,'eis-kristalle','Eisblaue Kristalle kreisen um dein Profilbild.','Weihnachten','legendary','profil','','💎','weihnachten',1,'2027-01-06 23:59:59'),
('deko-stern-orbit','Avatar-Dekoration Sternen-Orbit','avatar_decoration',900,'stern-orbit','Sterne umkreisen dein Profilbild.','','epic','profil','','⭐','galaxie',0,NULL),
('deko-galaxie-ring','Avatar-Dekoration Galaxie-Ring','avatar_decoration',1300,'galaxie-ring','Violetter Galaxie-Nebel als Ring um deinen Avatar.','','legendary','profil','','🪐','galaxie',1,NULL),
('deko-herz-orbit','Avatar-Dekoration Herz-Orbit','avatar_decoration',750,'herz-orbit','Herzen schweben um dein Profilbild.','','rare','profil','','💖','galaxie',0,'2027-02-14 23:59:59'),
('deko-neon-fluegel','Avatar-Dekoration Neon-Flügel','avatar_decoration',1200,'neon-fluegel','Leuchtende Neon-Flügel an deinem Avatar.','','legendary','profil','','🪽','neon',1,NULL),
('deko-flammen-ring','Avatar-Dekoration Flammen-Ring','avatar_decoration',950,'flammen-ring','Flammen lodern um dein Profilbild.','','epic','profil','','🔥','neon',0,NULL),
('deko-blatt-kranz','Avatar-Dekoration Blatt-Kranz','avatar_decoration',550,'blatt-kranz','Frischer Blätterkranz um deinen Avatar.','','rare','profil','','🌿','natur',0,NULL),
('deko-regenbogen-ring','Avatar-Dekoration Regenbogen-Ring','avatar_decoration',850,'regenbogen-ring','Bunter Regenbogen-Ring ums Profilbild.','','epic','profil','','🌈','natur',0,NULL),
('deko-pixel-krone','Avatar-Dekoration Pixel-Krone','avatar_decoration',1000,'pixel-krone','Retro-Pixel-Krone über deinem Avatar.','','epic','profil','','👑','gaming',1,NULL),
('deko-katzen-ohren','Avatar-Dekoration Katzen-Ohren','avatar_decoration',650,'katzen-ohren','Katzen-Ohren für deinen Avatar.','','rare','profil','','🐱','gaming',0,NULL),
('overlay-schnee-fall','Profil-Effekt Schneefall','profile_overlay',700,'schnee-fall','Sanfter Schneefall über deiner Profilkarte.','Weihnachten','epic','profil','','🌨️','weihnachten',0,'2027-01-06 23:59:59'),
('overlay-aurora','Profil-Effekt Aurora','profile_overlay',1400,'aurora','Nordlicht-Schimmer über deinem Profil.','','legendary','profil','','🌌','galaxie',1,NULL),
('overlay-stern-regen','Profil-Effekt Sternenregen','profile_overlay',800,'stern-regen','Sternenregen auf deiner Profilkarte.','','epic','profil','','🌠','galaxie',0,NULL),
('overlay-neon-gitter','Profil-Effekt Neon-Gitter','profile_overlay',900,'neon-gitter','Retro-Neon-Gitter über deinem Profil.','','epic','profil','','🟪','neon',0,NULL),
('overlay-blatt-fall','Profil-Effekt Blätterfall','profile_overlay',600,'blatt-fall','Blätter fallen über deine Profilkarte.','','rare','profil','','🍃','natur',0,NULL),
('overlay-pixel-regen','Profil-Effekt Pixel-Regen','profile_overlay',850,'pixel-regen','Pixel regnen über dein Profil.','','epic','profil','','👾','gaming',0,NULL),
('overlay-konfetti','Profil-Effekt Konfetti','profile_overlay',650,'konfetti','Konfetti-Regen auf deiner Profilkarte.','','rare','profil','','🎉','gaming',0,'2027-01-15 23:59:59'),
('namensschild-weihnacht','Namensschild Weihnachten','nameplate',500,'weihnacht','Rot-grünes Namensschild mit Schnee.','Weihnachten','rare','profil','','🎅','weihnachten',0,'2027-01-06 23:59:59'),
('namensschild-eis','Namensschild Eis','nameplate',700,'eis','Eisblaues, frostiges Namensschild.','Weihnachten','epic','profil','','🧊','weihnachten',0,'2027-01-06 23:59:59'),
('namensschild-galaxie','Namensschild Galaxie','nameplate',800,'galaxie','Tiefes Galaxie-Namensschild mit Sternen.','','epic','profil','','🌌','galaxie',0,NULL),
('namensschild-neon','Namensschild Neon','nameplate',650,'neon','Leuchtendes Neon-Namensschild.','','rare','profil','','💜','neon',0,NULL),
('namensschild-natur','Namensschild Natur','nameplate',450,'natur','Grünes Natur-Namensschild.','','common','profil','','🌱','natur',0,NULL),
('namensschild-gaming','Namensschild Gaming','nameplate',750,'gaming','Pixeliges Gaming-Namensschild.','','epic','profil','','🎮','gaming',0,NULL),
('namensschild-gold','Namensschild Gold','nameplate',1100,'gold','Edles goldenes Namensschild.','','legendary','profil','','🏆','galaxie',0,NULL),
('bundle-weihnachten-komplett','Bundle Weihnachten Komplett','bundle',1600,'bundle','Schnee-Ring + Schneefall + Weihnachts-Namensschild — 200 Punkte gespart!','Weihnachten','legendary','bundles','deko-schnee-ring,overlay-schnee-fall,namensschild-weihnacht','🎄','weihnachten',1,'2027-01-06 23:59:59'),
('bundle-galaxie-komplett','Bundle Galaxie Komplett','bundle',2600,'bundle','Galaxie-Ring + Aurora + Galaxie-Namensschild — 900 Punkte gespart!','','legendary','bundles','deko-galaxie-ring,overlay-aurora,namensschild-galaxie','🪐','galaxie',1,NULL),
('bundle-neon-komplett','Bundle Neon Komplett','bundle',2100,'bundle','Neon-Flügel + Neon-Gitter + Neon-Namensschild — 650 Punkte gespart!','','legendary','bundles','deko-neon-fluegel,overlay-neon-gitter,namensschild-neon','💜','neon',0,NULL),
('bundle-natur-komplett','Bundle Natur Komplett','bundle',1250,'bundle','Blatt-Kranz + Blätterfall + Natur-Namensschild — 350 Punkte gespart!','','epic','bundles','deko-blatt-kranz,overlay-blatt-fall,namensschild-natur','🌿','natur',0,NULL),
('bundle-gaming-komplett','Bundle Gaming Komplett','bundle',1950,'bundle','Pixel-Krone + Pixel-Regen + Gaming-Namensschild — 650 Punkte gespart!','','legendary','bundles','deko-pixel-krone,overlay-pixel-regen,namensschild-gaming','🎮','gaming',0,NULL);

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.8.0 — Punkte-Shop wie Discords Profil-Shop', 'Der Punkte-Shop sieht jetzt aus wie Discords Profil-Shop: Tabs Start, Avatar-Dekorationen, Profil-Effekte, Namensschilder, Bundles und Saison/Limitiert (die alten Kategorien Rahmen, Titel, Booster, Effekte und Profil bleiben erreichbar, alte Links funktionieren weiter). Oben ein Featured-Banner mit limitierten Items und Countdown, darunter Kollektions-Reihen Weihnachten, Galaxie, Neon, Natur und Gaming plus Neu und Beliebt. 32 neue Items: 13 Avatar-Dekorationen (Schnee-Ring, Tannen-Kranz, Rentier-Ohren, Sternen-Orbit, Galaxie-Ring, Neon-Flügel, Flammen-Ring, Blatt-Kranz, Pixel-Krone, Katzen-Ohren u. a.), 7 Profil-Effekte (Schneefall, Aurora, Sternenregen, Neon-Gitter, Blätterfall, Pixel-Regen, Konfetti), 7 Namensschilder und 5 Komplett-Bundles mit Rabatt. Neue Live-Vorschau: jedes Item vor dem Kauf an eigenem Avatar, Namen und Profilkarte anprobieren (klar als Vorschau markiert, mit Zurücksetzen), Wunschliste mit Herzen, limitierte Items mit Countdown — nach Ablauf nicht mehr kaufbar, bereits gekaufte bleiben nutzbar (Weihnachts-Items bis 06.01.2027). Angelegte Dekorationen, Effekte und Namensschilder sind im Profil, auf der Wall, im Chat und in der Mitgliederliste sichtbar, im Inventar nach Typ gruppiert an-/ablegbar. Admin → Punkte-Shop pflegt jetzt auch Kollektion, Limitiert-bis und Featured. Neue Tabelle shop_wishlist (130 Tabellen), Animationen dezent und reduced-motion-sicher.', '8.8.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.8.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.8.0')
  ON DUPLICATE KEY UPDATE `value` = '8.8.0';

-- ================= v8.9.0 =================
-- v8.8.0 -> v8.9.0: Punkte-Shop mobil kompakt, Profilbild-/Banner-
-- Editor (Crop/Zoom/Drehen) und Profil-Galerie (Alben/Fotos/Likes/
-- Kommentare/Melden). Idempotent, Version zuletzt.
CREATE TABLE IF NOT EXISTS gallery_albums (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  title VARCHAR(120) NOT NULL,
  description VARCHAR(500) NOT NULL DEFAULT '',
  cover_photo_id INT UNSIGNED NULL,
  visibility ENUM('members','private') NOT NULL DEFAULT 'members',
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_member (member_id, visibility)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS gallery_photos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  album_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  file_path VARCHAR(500) NOT NULL,
  thumb_path VARCHAR(500) NOT NULL DEFAULT '',
  caption VARCHAR(500) NOT NULL DEFAULT '',
  width INT NOT NULL DEFAULT 0,
  height INT NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  status ENUM('visible','hidden') NOT NULL DEFAULT 'visible',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_album (album_id, sort_order),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS gallery_photo_likes (
  photo_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (photo_id, member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS gallery_album_likes (
  album_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (album_id, member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS gallery_comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  photo_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  body VARCHAR(1000) NOT NULL,
  status ENUM('visible','hidden') NOT NULL DEFAULT 'visible',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_photo (photo_id, status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE reports MODIFY target_type ENUM('profil','gaestebuch','wall','feedback','frage','forum_thema','forum_antwort','gruppe','nachricht','chat_nachricht','apk','clip','galerie_foto','galerie_kommentar') NOT NULL;
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review','chat_mention','moderation_warning','shop_gift','gallery_like','gallery_comment') NOT NULL DEFAULT 'wall_like';
INSERT IGNORE INTO menu_items (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom)
VALUES ('galerie', 'Galerie', 'galerie.php', '📸', 'community', 196, 'members', 1, 0, 0);
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.9.0 — Profil-Galerie, Profilbild-Editor & Shop mobil kompakt', 'Neue Profil-Galerie: eigene Alben anlegen, bearbeiten und löschen (Titel, Beschreibung, Cover, Sichtbarkeit Mitglieder/privat), mehrere Fotos per Drag & Drop mit Vorschau hochladen (serverseitig verkleinert, Thumbnails, Lazy Load), Bildunterschriften, Fotos verschieben und sortieren. Foto-Viewer als Lightbox mit Swipe und Tastatur, Likes für Fotos und Alben, Kommentare mit Löschen und Melden, Fotos mit standardisierten Melde-Gründen melden (Admin kann ausblenden/löschen), Benachrichtigungen bei Likes und Kommentaren. Gäste sehen keine Galerie, private Alben nur der Inhaber, Profil-Sichtbarkeit und Blockierungen werden respektiert. Profilbild-Upload neu mit Editor: Drag & Drop, runde und eckige Vorschau mit Dekoration/Rahmen/Namensschild, quadratisch zuschneiden per Ziehen, Zoom per Slider/Knöpfen/Pinch, Drehen, Zurücksetzen, Qualitäts-Regler und Größen-Info, Entfernen, Ausgabe 512x512 (GIF statisch); Banner ebenso im 4:1-Format bis 1600x400. Server validiert Typ/Größe/Maße, verkleinert und entfernt Metadaten. Punkte-Shop auf dem Handy kompakt: Karten nicht mehr bildschirmhoch, kein Leerraum vor dem Preis, kleinere Vorschau, Reihen-Karten 74 Prozent Bildschirmbreite, Grid zweispaltig. 5 neue Tabellen (135 gesamt).', '8.9.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.9.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.9.0')
  ON DUPLICATE KEY UPDATE `value` = '8.9.0';

-- v8.9.0 -> v8.9.1: Meine Tickets nur im eigenen Profil (Plugin-Fix), kein Schema-Wechsel.
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.9.1 — Meine Tickets nur im eigenen Profil', 'Der Button „Meine Tickets“ erscheint nicht mehr auf fremden Profilen, sondern nur noch im eigenen Profil. Dazu gehört das Admin-Dashboard-Plugin v1.0.1 (Plugin Manager → Plugin-Updates). Avatar-Initialen sind global zentriert (Mitgliederliste, Profil, Wall, Chat, Shop-Vorschau, Galerie). Eigene Aktionen im Profil (Bearbeiten, Einstellungen, Inventar und Showcase, nächste Badges, Profilbesucher) bleiben nur für den Inhaber sichtbar und werden per Diagnose geprüft.', '8.9.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.9.1');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.9.1')
  ON DUPLICATE KEY UPDATE `value` = '8.9.1';

-- v8.9.1 -> v8.9.2: Admin-Panel komplett mobil angepasst, kein Schema-Wechsel.
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.9.2 — Admin-Panel mobil angepasst', 'Das komplette Admin-Panel ist jetzt für Handys angepasst: Tabellen (u. a. Mitglieder) werden zu Karten mit Spaltennamen, Filter und Formulare stapeln sich, Buttons sind mindestens 44px hoch, Sidebar und Topbar passen in 360/390px Breite und nichts läuft mehr seitlich aus dem Bild. Dazu wegklickbarer Update-Hinweis im Admin-Panel (auch Plugin-Updates) und Admin-Dashboard-Plugin v1.0.2 mit mobilen Karten, Tabs und Aufgabenliste (Plugin Manager → Plugin-Updates).', '8.9.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.9.2');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.9.2')
  ON DUPLICATE KEY UPDATE `value` = '8.9.2';
-- v8.9.2 -> v9.0.0: SMTP-Kern + Test-Mail + unbestätigte Konten,
-- 2FA-Pflicht + Sicherheits-Status, automatische Backups mit Cron,
-- Stream-Termin-Karte, Chat-Pin, Profil-Tabs. Idempotent, Version zuletzt.
ALTER TABLE chat_rooms ADD COLUMN IF NOT EXISTS pinned_message_id INT UNSIGNED NULL DEFAULT NULL AFTER is_locked;
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('smtp_host', ''), ('smtp_port', '587'), ('smtp_encryption', 'tls'),
  ('smtp_username', ''), ('smtp_password', ''),
  ('admin_2fa_required', '0'),
  ('backup_schedule_enabled', '0'), ('backup_interval', 'daily'), ('backup_retention', '7'),
  ('stream_next_title', ''), ('stream_next_at', '');
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.0.0 — SMTP, 2FA-Pflicht, Backups, Stream-Karte, Chat-Pin, Profil-Tabs', 'Admin → E-Mail & SMTP: Kern-SMTP einrichten (Host, Port, STARTTLS/SSL, Benutzer, Passwort, Absender), Test-Mail senden, Status und Warnung bei aktiver E-Mail-Bestätigung ohne SMTP, unbestätigte Konten erneut anschreiben oder manuell bestätigen. Sicherheit: Status-Karte mit 2FA-Stand aller Admins, Backup-Codes und Fehl-Logins der letzten 24 Stunden, 2FA-Pflicht für Panel-Admins einschaltbar. Admin → Backups: automatische Backups täglich/wöchentlich mit Aufbewahrung, Cron-URL, manuelles Backup, Liste mit Download, Datenbank-Wiederherstellung mit Bestätigung und Sicherheits-Backup davor. Startseite: Stream-Karte zeigt LIVE oder den nächsten Stream-Termin mit Countdown (Admin → Einstellungen). Chat: Moderatoren/Admins können eine Nachricht pro Raum anpinnen (Chat-Seite und Chat-Leiste synchron), Bearbeiten/Zitieren/Reaktionen wie bisher. Profil: Tabs Übersicht, Wall, Galerie, Badges und Aktivitäten mit Deep-Links.', '9.0.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.0.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.0.0')
  ON DUPLICATE KEY UPDATE `value` = '9.0.0';

-- v9.0.0: Länder-/VPN-Sperre Cache + Log (nur IP-Hash)
CREATE TABLE IF NOT EXISTS ip_guard_cache (
  ip_hash CHAR(64) NOT NULL PRIMARY KEY,
  country_code VARCHAR(2) NOT NULL DEFAULT '',
  country_name VARCHAR(100) NOT NULL DEFAULT '',
  proxy TINYINT(1) NOT NULL DEFAULT 0,
  hosting TINYINT(1) NOT NULL DEFAULT 0,
  checked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ip_guard_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_hash CHAR(64) NOT NULL DEFAULT '',
  reason VARCHAR(20) NOT NULL DEFAULT '',
  country_code VARCHAR(2) NOT NULL DEFAULT '',
  scope VARCHAR(20) NOT NULL DEFAULT 'site',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO settings (`key`, value) VALUES
 ('ip_guard_country_enabled','0'),('ip_guard_country_mode','block'),('ip_guard_countries',''),('ip_guard_country_scopes','site'),
 ('ip_guard_vpn_enabled','0'),('ip_guard_vpn_sensitivity','vpn'),('ip_guard_vpn_scopes','site'),
 ('ip_guard_whitelist_ips',''),('ip_guard_whitelist_members','');

-- ================= v9.1.0 (Galerie-Teil) =================
-- v9.0.0 -> v9.0.1: Galerie-Viewer/Kommentare repariert, Kommentar-Likes.
-- Idempotent, Version zuletzt.
CREATE TABLE IF NOT EXISTS gallery_comment_likes (
  comment_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (comment_id, member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.1.0 — Galerie-Viewer & Kommentare repariert', 'Foto-Viewer in der Galerie neu: große Vor-/Zurück-Pfeile, Zähler (z. B. 2 / 5), Thumbnail-Leiste zum Antippen, Wischen auf dem Foto, Tastatur und Deep-Link, der beim Blättern mitwandert. Kommentare als eigenes Panel unter dem Foto (Handy) bzw. daneben (Desktop): Liste mit Datum, schreiben ohne Neuladen, Kommentar-Likes, eigene Kommentare löschen, fremde Kommentare und Fotos melden. Auf der Album-Seite stehen jetzt alle Kommentare des Albums mit Foto-Vorschau; Antippen öffnet das Foto im Viewer. Leere Zustände werden klar angezeigt.', '9.1.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.1.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.1.0')
  ON DUPLICATE KEY UPDATE `value` = '9.1.0';

-- v9.1.0 Forum-Ausbau: Archiv/Sperre/Feature/Gelöst/Tags/Soft-Delete,
-- Lesezeichen + Beitrags-Reaktionen. Idempotent, Version zuletzt.
ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS tags VARCHAR(255) NOT NULL DEFAULT '' AFTER title;
ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS is_archived TINYINT(1) NOT NULL DEFAULT 0 AFTER is_pinned;
ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS is_locked TINYINT(1) NOT NULL DEFAULT 0 AFTER is_archived;
ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS is_featured TINYINT(1) NOT NULL DEFAULT 0 AFTER is_locked;
ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS is_solved TINYINT(1) NOT NULL DEFAULT 0 AFTER is_featured;
ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL DEFAULT NULL;
ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS deleted_by INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE forum_posts ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL DEFAULT NULL;
ALTER TABLE forum_posts ADD COLUMN IF NOT EXISTS deleted_by INT UNSIGNED NULL DEFAULT NULL;
CREATE TABLE IF NOT EXISTS forum_bookmarks (
  member_id INT UNSIGNED NOT NULL,
  topic_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, topic_id),
  INDEX idx_topic (topic_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS forum_post_reactions (
  post_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  emoji VARCHAR(16) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (post_id, member_id, emoji),
  INDEX idx_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.1.0 — Forum groß ausgebaut', 'Themen schließen/wieder öffnen, archivieren (nur lesen), sperren, anpinnen, hervorheben, verschieben, Titel/Tags bearbeiten, Gelöst/Beste Antwort, Soft-Delete und Wiederherstellen für Themen und Beiträge. Beobachten, Lesezeichen, Zitat, Emoji-Reaktionen ohne Neuladen, Suche mit Filtern.', '9.1.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.1.0' AND title LIKE '%Forum%');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.1.0')
  ON DUPLICATE KEY UPDATE `value` = '9.1.0';

-- v9.2.0 Forum-Ausbau (18 Funktionen) + Anpinnen + Archiv nur Admin/Mod:
-- gleiches Schema wie migrate-v9.1.0-to-v9.2.0.sql (ohne Hilfe-Pins,
-- die sind live-spezifisch und stehen nur in der Migration).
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


INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.2.0 — Forum: 18 neue Funktionen + Anpinnen + Archiv nur für Admin/Mod', 'Anpinnen überall sichtbar (Checkbox beim Erstellen, Knopf auf Themen-Seite und in der Kategorie-Liste, Filter Angepinnt, Hilfe-Themen angepinnt). Archivierte Themen sehen nur noch Admins/Moderatoren. Neu: Themen zusammenführen und Beiträge abtrennen, Umfragen in Themen, Bearbeitungsverlauf, @Erwähnungen mit Autocomplete und Benachrichtigung, Entwürfe mit Autosave, Code-Blöcke mit Syntax-Highlighting und Kopieren, Spoiler/Tabellen/Zitat-Boxen mit Editor-Leiste, Frage-/Antwort-Labels mit Gelöst, Moderations-Warteschlange für neue Themen/Beiträge, Verwarnungen und Posting-Sperre, Kategorie-Berechtigungen je Gruppe/Team/Mitglied, Präfixe Hilfe/Bug/Idee/Ankündigung mit Farben (Admin-CRUD), ähnliche Themen, Teilen-Link mit QR-Code, alles als gelesen markieren, Top-Themen und aktivste Mitglieder der Woche, Forum-Statistik im Admin-Panel.', '9.2.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.2.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.2.0')
  ON DUPLICATE KEY UPDATE `value` = '9.2.0';

-- v9.2.0: Benachrichtigungstyp fuer @Erwaehnungen im Forum.
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review','chat_mention','moderation_warning','shop_gift','gallery_like','gallery_comment','forum_mention') NOT NULL DEFAULT 'wall_like';

-- v9.2.1 Gruppen-Erwähnungen + Forum-Fixes (148 Tabellen)
CREATE TABLE IF NOT EXISTS forum_mention_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  post_id INT UNSIGNED NOT NULL DEFAULT 0,
  topic_id INT UNSIGNED NOT NULL DEFAULT 0,
  actor_id INT UNSIGNED NOT NULL DEFAULT 0,
  target_type ENUM('user','group') NOT NULL DEFAULT 'user',
  target_key VARCHAR(100) NOT NULL DEFAULT '',
  recipient_count INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_post_target (post_id, target_type, target_key),
  INDEX idx_actor_time (actor_id, target_type, created_at),
  INDEX idx_topic (topic_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE forum_drafts ADD COLUMN IF NOT EXISTS meta TEXT NULL DEFAULT NULL;

INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('forum_group_mention_max', '200'),
  ('forum_group_mention_confirm_ab', '25'),
  ('forum_group_mention_rate_per_hour', '5'),
  ('forum_mention_notify_self', '0');

-- Neuer Benachrichtigungstyp (ENUM vollständig, nichts gekürzt).
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review','chat_mention','moderation_warning','shop_gift','gallery_like','gallery_comment','forum_mention','forum_group_mention') NOT NULL DEFAULT 'wall_like';


INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.2.1 — Gruppen-Erwähnungen @Mitglied (nur Admin/Mod) + Forum-Fixes', 'Admins und Moderatoren können im Forum ganze Gruppen erwähnen (@Mitglied, @Team, @Admin, @Moderator, @VIP, @Alle) — alle Mitglieder der Gruppe bekommen eine Benachrichtigung, mit Autocomplete, Bestätigung bei vielen Empfängern, Rate-Limit und Audit-Log (Einstellungen in Admin → Forum). Normale Mitglieder lösen mit @Mitglied nichts aus. Dazu Fixes: Umfragen speichern zuverlässig (Antworten auch mit Komma, z. B. Ja, Nein) und lassen sich nachträglich anlegen, Moderations-Aktionen sind als offene Moderations-Karte sichtbar, Markdown-Codeblöcke werden gerendert, Entwürfe stellen auch Präfix/Art/Tags/Umfrage wieder her.', '9.2.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.2.1');

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.2.1')
  ON DUPLICATE KEY UPDATE `value` = '9.2.1';


-- v9.2.2 Kick-Streaming direkt in der Wall (148 Tabellen, kein Schema-Wechsel)
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.2.2 — Kick-Streaming direkt in der Wall', 'Kick-Links lassen sich jetzt direkt im Wall-Beitrag als Video-Link einbetten: Live-Kanal (kick.com/kanal), Video/VOD (kick.com/video/id oder kick.com/kanal/videos/id), Clip (kick.com/kanal/clips/id) und Player-Links (player.kick.com). Der Player lädt lazy von player.kick.com, Kanal und ID werden streng geprüft, fremde Domains bleiben abgelehnt. Auch bei externen Clips wird Kick als Plattform erkannt.', '9.2.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.2.2');

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.2.2')
  ON DUPLICATE KEY UPDATE `value` = '9.2.2';


-- v9.3.0 Moderne Startseite + Partner + Gruppen-Editor (150 Tabellen)
-- v9.2.2 -> v9.3.0: Moderne Startseite + Partner-Seite (Kern) +
-- Gruppen-/Berechtigungs-Editor. Idempotent, Version zuletzt.
-- Neue Tabellen: partners, partner_applications (150 Tabellen).

CREATE TABLE IF NOT EXISTS partners (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  category VARCHAR(60) NOT NULL DEFAULT 'Community',
  description VARCHAR(1000) NOT NULL DEFAULT '',
  logo VARCHAR(500) NOT NULL DEFAULT '',
  banner VARCHAR(500) NOT NULL DEFAULT '',
  website_url VARCHAR(500) NOT NULL DEFAULT '',
  discord_url VARCHAR(500) NOT NULL DEFAULT '',
  twitch_url VARCHAR(500) NOT NULL DEFAULT '',
  youtube_url VARCHAR(500) NOT NULL DEFAULT '',
  kick_url VARCHAR(500) NOT NULL DEFAULT '',
  featured TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  clicks INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_partner_list (active, featured, sort_order, id),
  INDEX idx_partner_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS partner_applications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NULL DEFAULT NULL,
  name VARCHAR(120) NOT NULL,
  website_url VARCHAR(500) NOT NULL DEFAULT '',
  discord_url VARCHAR(500) NOT NULL DEFAULT '',
  category VARCHAR(60) NOT NULL DEFAULT 'Community',
  contact VARCHAR(190) NOT NULL DEFAULT '',
  message VARCHAR(2000) NOT NULL DEFAULT '',
  status ENUM('offen','angenommen','abgelehnt') NOT NULL DEFAULT 'offen',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_partner_app_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bestehende Daten des Partner-Seiten-Plugins übernehmen (falls Tabelle
-- plugin_partner existiert; sonst No-Op). Dubletten per Name+Website
-- werden übersprungen, Plugin-Daten bleiben unverändert bestehen.
SET @has_plugin_partner = (SELECT COUNT(*) FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name = 'plugin_partner');
SET @import_sql = IF(@has_plugin_partner > 0,
  'INSERT INTO partners (name, category, description, logo, website_url, sort_order, active, clicks) SELECT p.name, IF(p.category = '''', ''Community'', p.category), p.description, p.logo, p.url, p.sort_order, p.active, p.clicks FROM plugin_partner p WHERE NOT EXISTS (SELECT 1 FROM partners x WHERE x.name = p.name AND x.website_url = p.url)',
  'SELECT 1');
PREPARE import_stmt FROM @import_sql;
EXECUTE import_stmt;
DEALLOCATE PREPARE import_stmt;

-- Gruppen-Editor: Icon, Nameplate, Eltern-Gruppe (Erben).
ALTER TABLE member_groups ADD COLUMN IF NOT EXISTS icon VARCHAR(10) NOT NULL DEFAULT '' AFTER color;
ALTER TABLE member_groups ADD COLUMN IF NOT EXISTS nameplate VARCHAR(60) NOT NULL DEFAULT '' AFTER badge_color;
ALTER TABLE member_groups ADD COLUMN IF NOT EXISTS parent_id INT UNSIGNED NULL DEFAULT NULL AFTER description;
-- Tri-State: 1 erlauben, 0 verbieten, -1 erben (vorher nur 0/1).
ALTER TABLE group_permissions MODIFY allowed TINYINT NOT NULL DEFAULT -1;

UPDATE member_groups SET icon = '👑' WHERE slug = 'admin' AND icon = '';
UPDATE member_groups SET icon = '🛡️' WHERE slug = 'moderator' AND icon = '';
UPDATE member_groups SET icon = '⭐' WHERE slug = 'vip' AND icon = '';
UPDATE member_groups SET icon = '👤' WHERE slug = 'member' AND icon = '';
UPDATE member_groups SET icon = '👀' WHERE slug = 'guest' AND icon = '';
UPDATE member_groups SET icon = '⛔' WHERE slug = 'banned' AND icon = '';

-- Startseiten-Bereiche + Kick-URL.
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('home_show_forum', '1'),
  ('home_show_shop', '1'),
  ('home_show_partners', '1'),
  ('home_show_kick', '1'),
  ('kick_url', '');

-- Menüpunkt Partner (Menü-Manager).
INSERT IGNORE INTO menu_items (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom)
VALUES ('partner', 'Partner', 'partner.php', '🤝', 'inhalte', 95, 'all', 1, 0, 0);

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.3.0 — Moderne Startseite, Partner-Seite & Gruppen-Editor', 'Startseite neu und modern: Glas-Hero mit Farb-Orbs, Live-Status Minecraft/Discord/Twitch plus Kick-Karte (Kick-URL in Admin → Einstellungen), Community-Zahlen mit Count-up, Forum-Highlights (nur Mitglieder), Punkte-Shop- und Badge-Teaser, Partner-Teaser, Reveal-Animationen (reduced-motion-sicher), mobil optimiert, alle Bereiche in Admin → Einstellungen abschaltbar. Neue Partner-Seite partner.php mit Karten (Logo/Banner, Kategorie, Website/Discord/Twitch/YouTube/Kick), Suche/Filter, Klick-Zähler und Partner-werden-Bewerbung; Verwaltung in Admin → Community → Partner (CRUD, Upload, Reihenfolge per Ziehen/Knöpfe, aktiv/hervorgehoben, Statistik, Bewerbungen annehmen/ablehnen); Daten des alten Partner-Seiten-Plugins werden übernommen. Neuer Gruppen- und Berechtigungs-Editor in Admin → Gruppen: Karten mit Farbe/Icon/Badge/Nameplate, Anlegen/Bearbeiten/Klonen/Löschen, Matrix mit Erlauben/Verbieten/Erben (Eltern-Gruppen), Presets Member/VIP/Moderator/Admin, Gruppen-Vergleich, effektive Rechte je Mitglied, Bulk-Zuweisung, Import/Export als JSON, Drag-Priorität, Audit-Log und Aussperr-Schutz für die Admin-Gruppe. Schema: 150 Tabellen (partners, partner_applications neu).', '9.3.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.3.0');

-- Version setzen — bewusst als LETZTE Anweisung.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.3.0')
  ON DUPLICATE KEY UPDATE `value` = '9.3.0';


-- v9.3.1 Externe Links + Warnseite (151 Tabellen)
CREATE TABLE IF NOT EXISTS member_link_trust (
  member_id INT UNSIGNED NOT NULL,
  domain VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, domain),
  INDEX idx_member_link_trust_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('external_link_warning_enabled', '1'),
  ('external_link_trusted_skip', '0'),
  ('external_link_warning_countdown', '0');
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.3.1 — Externe Links mit Warnseite', 'Links in Wall-Beiträgen und Kommentaren, Forum, Chat, Artikeln, News, Feedback und Gästebuch sind jetzt klickbar. Externe Links führen zuerst auf eine Warnseite (link.php) mit Ziel-Domain und vollständiger URL; erst nach „Weiter zur externen Seite“ geht es weiter, Abbrechen führt zurück. Optional Domain merken (pro Mitglied/Session), Countdown einstellbar, vertrauenswürdige Domains (eigene Seite, YouTube, Twitch, Kick, Discord, GitHub, Epic) in Admin → Link-Sicherheit pflegbar und auf Wunsch ohne Warnung. Blockierte Domains bleiben blockiert, Tokens signiert mit Ablauf, kein offener Redirect. Partner-Klicks zählen erst nach Bestätigung. Schema: 151 Tabellen (member_link_trust neu).', '9.3.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.3.1');
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.3.1')
  ON DUPLICATE KEY UPDATE `value` = '9.3.1';


-- v9.3.2 GitHub-Benutzername korrigiert (xxspobbixx, nicht rusher2510)
UPDATE settings
SET `value` = REGEXP_REPLACE(`value`, '(?i)(https?://)?(www\.)?github\.com/rusher2510(?=/|$|[?#])', 'https://github.com/xxspobbixx')
WHERE `value` REGEXP '(?i)(https?://)?(www\.)?github\.com/rusher2510(/|$|[?#])';

UPDATE links
SET url = REGEXP_REPLACE(url, '(?i)(https?://)?(www\.)?github\.com/rusher2510(?=/|$|[?#])', 'https://github.com/xxspobbixx')
WHERE url REGEXP '(?i)(https?://)?(www\.)?github\.com/rusher2510(/|$|[?#])';

UPDATE projects
SET url = REGEXP_REPLACE(url, '(?i)(https?://)?(www\.)?github\.com/rusher2510(?=/|$|[?#])', 'https://github.com/xxspobbixx')
WHERE url REGEXP '(?i)(https?://)?(www\.)?github\.com/rusher2510(/|$|[?#])';

UPDATE partners
SET website_url = REGEXP_REPLACE(website_url, '(?i)(https?://)?(www\.)?github\.com/rusher2510(?=/|$|[?#])', 'https://github.com/xxspobbixx')
WHERE website_url REGEXP '(?i)(https?://)?(www\.)?github\.com/rusher2510(/|$|[?#])';

UPDATE members
SET github_url = REGEXP_REPLACE(github_url, '(?i)(https?://)?(www\.)?github\.com/rusher2510(?=/|$|[?#])', 'https://github.com/xxspobbixx')
WHERE LOWER(username) = 'rusher2510'
  AND github_url REGEXP '(?i)(https?://)?(www\.)?github\.com/rusher2510(/|$|[?#])';

-- Falls die GitHub-URL ganz fehlt/leer ist: korrekten Standard setzen.
INSERT INTO settings (`key`, `value`) VALUES ('github_url', 'https://github.com/xxspobbixx')
  ON DUPLICATE KEY UPDATE `value` = IF(`value` = '', 'https://github.com/xxspobbixx', `value`);

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.3.2 — GitHub-Name korrigiert', 'Florians GitHub-Benutzername ist xxspobbixx, nicht rusher2510. Die Migration korrigiert alle falschen GitHub-Links (github.com/rusher2510) in den Einstellungen, unter Links, in Projekten, bei Partnern und im Profil von Rusher2510 zu github.com/xxspobbixx — auch Varianten mit www., http und Pfaden dahinter. Kein Schema-Wechsel, weiter 151 Tabellen.', '9.3.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.3.2');

-- Version setzen — bewusst als LETZTE Anweisung.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.3.2')
  ON DUPLICATE KEY UPDATE `value` = '9.3.2';

-- v9.3.3 Admin-Login-URL nicht mehr öffentlich zeigen
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.3.3 — Admin-Login nicht mehr öffentlich verlinkt', 'Die Mitglieder-Loginseite zeigt nur noch den einfachen Mitglieder-Login ohne Admin-Login-URL und ohne Admin-Erklärung. Auch die Wartungsseite verlinkt den Admin-Login nicht mehr. Kein Schema-Wechsel, weiter 151 Tabellen.', '9.3.3', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.3.3');
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.3.3')
  ON DUPLICATE KEY UPDATE `value` = '9.3.3';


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

-- v10.1.0 Profil-Einstellungen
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

-- v10.2.0 Punkte-Shop Ausbau
-- v10.1.0 -> v10.2.0: Punkte-Shop Ausbau, Gutscheine, Angebote, Gluecksrad-Preise.
-- Idempotent, Version zuletzt. Bestehendes Inventar bleibt kompatibel.
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS stock_total INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS stock_sold INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS animated TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS starts_at DATETIME NULL DEFAULT NULL;
CREATE TABLE IF NOT EXISTS shop_vouchers (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) NOT NULL UNIQUE, discount_type ENUM('percent','fixed') NOT NULL DEFAULT 'percent', discount_value INT UNSIGNED NOT NULL DEFAULT 10, min_points INT UNSIGNED NOT NULL DEFAULT 0, category VARCHAR(40) NOT NULL DEFAULT '', max_uses INT UNSIGNED NOT NULL DEFAULT 0, max_per_user INT UNSIGNED NOT NULL DEFAULT 1, used_count INT UNSIGNED NOT NULL DEFAULT 0, expires_at DATETIME NULL DEFAULT NULL, active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_voucher_active(active,expires_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS shop_voucher_redemptions (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, voucher_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, shop_item_id INT UNSIGNED NULL DEFAULT NULL, discount_points INT UNSIGNED NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_redeem_member(voucher_id,member_id), INDEX idx_redeem_created(created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS shop_offers (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, label VARCHAR(100) NOT NULL DEFAULT '', scope_type ENUM('item','category','collection','bundle') NOT NULL DEFAULT 'category', scope_value VARCHAR(80) NOT NULL DEFAULT '', percent INT UNSIGNED NOT NULL DEFAULT 10, starts_at DATETIME NULL DEFAULT NULL, ends_at DATETIME NULL DEFAULT NULL, active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_offer_active(active,starts_at,ends_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS wheel_prize_pool (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, segment_index INT NOT NULL DEFAULT -1, label VARCHAR(80) NOT NULL DEFAULT '', icon VARCHAR(16) NOT NULL DEFAULT '', color VARCHAR(20) NOT NULL DEFAULT '#7C3AED', kind ENUM('points','item','random_item','secret','voucher') NOT NULL DEFAULT 'points', points INT UNSIGNED NOT NULL DEFAULT 0, shop_item_id INT UNSIGNED NULL DEFAULT NULL, rarity VARCHAR(20) NOT NULL DEFAULT '', weight INT UNSIGNED NOT NULL DEFAULT 1, fallback_points INT UNSIGNED NOT NULL DEFAULT 25, voucher_percent INT UNSIGNED NOT NULL DEFAULT 0, voucher_fixed INT UNSIGNED NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_wheel_segment(segment_index,active)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS wheel_prize_history (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, segment_index INT NOT NULL DEFAULT 0, prize_kind VARCHAR(30) NOT NULL DEFAULT 'points', prize_label VARCHAR(160) NOT NULL DEFAULT '', points INT UNSIGNED NOT NULL DEFAULT 0, shop_item_id INT UNSIGNED NULL DEFAULT NULL, voucher_code VARCHAR(40) NOT NULL DEFAULT '', is_secret TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_wheel_hist_member(member_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE wheel_spins ADD COLUMN IF NOT EXISTS segment_index INT NULL DEFAULT NULL;
ALTER TABLE wheel_spins ADD COLUMN IF NOT EXISTS prize_kind VARCHAR(30) NOT NULL DEFAULT 'points';
ALTER TABLE wheel_spins ADD COLUMN IF NOT EXISTS shop_item_id INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE wheel_spins ADD COLUMN IF NOT EXISTS voucher_code VARCHAR(40) NOT NULL DEFAULT '';
ALTER TABLE wheel_spins ADD COLUMN IF NOT EXISTS prize_label VARCHAR(160) NOT NULL DEFAULT '';
INSERT INTO shop_items (slug,name,`type`,price,`value`,description,season,rarity,category,bundle_items,icon,collection,limited_until,featured,animated,stock_total,stock_sold) VALUES
('deko-silvester-funken','Silvester-Funkenkranz','avatar_decoration',900,'silvester-funken','Animierte Funken rund um deinen Avatar.','Silvester','epic','profil','','🎆','silvester','2027-01-15 23:59:59',1,1,100,0),
('deko-valentin-herzen','Valentin-Herzschwarm','avatar_decoration',850,'valentin-herzen','Schwebende Herzen als Avatar-Dekoration.','Valentin','epic','profil','','💘','valentin','2027-02-14 23:59:59',1,1,120,0),
('deko-ostern-eier','Oster-Eierkranz','avatar_decoration',700,'ostern-eier','Bunte Ostereier tanzen um deinen Avatar.','Ostern','rare','profil','','🥚','ostern','2027-04-05 23:59:59',0,1,150,0),
('deko-sommer-sonne','Sommer-Sonnenring','avatar_decoration',750,'sommer-sonne','Strahlender Sonnenring mit Wellen.','Sommer','rare','profil','','☀️','sommer','2027-08-31 23:59:59',0,1,150,0),
('deko-halloween-fledermaus','Halloween-Fledermäuse','avatar_decoration',950,'halloween-fledermaus','Fledermäuse kreisen um deinen Avatar.','Halloween','epic','profil','','🦇','halloween','2027-10-31 23:59:59',1,1,80,0),
('deko-cyber-orbit','Cyber-Orbit','avatar_decoration',1400,'cyber-orbit','Rotierender Cyber-Ring mit Satelliten.','','legendary','profil','','🛰️','gaming',NULL,1,1,50,0),
('deko-kristall-krone','Kristallkrone','avatar_decoration',1600,'kristall-krone','Funkelnde Kristallkrone über dem Avatar.','','legendary','profil','','👑','galaxie',NULL,1,1,40,0),
('deko-regenbogen-schweif','Regenbogen-Schweif','avatar_decoration',1100,'regenbogen-schweif','Animierter Regenbogen um deinen Avatar.','','epic','profil','','🌈','neon',NULL,0,1,NULL,0),
('overlay-silvester-feuerwerk','Feuerwerk-Profil','profile_overlay',1200,'silvester-feuerwerk','Feuerwerk über deiner Profilkarte.','Silvester','epic','profil','','🎇','silvester','2027-01-15 23:59:59',1,1,100,0),
('overlay-valentin-regen','Herzregen-Profil','profile_overlay',1100,'valentin-regen','Herzen regnen über dein Profil.','Valentin','epic','profil','','💖','valentin','2027-02-14 23:59:59',1,1,120,0),
('overlay-ostern-blueten','Osterblüten-Profil','profile_overlay',900,'ostern-blueten','Blüten und Eier auf deiner Profilkarte.','Ostern','rare','profil','','🌸','ostern','2027-04-05 23:59:59',0,1,150,0),
('overlay-sommer-wellen','Sommerwellen-Profil','profile_overlay',950,'sommer-wellen','Animierte Wellen und Sonne im Profil.','Sommer','rare','profil','','🌊','sommer','2027-08-31 23:59:59',0,1,150,0),
('overlay-halloween-nebel','Halloween-Nebel','profile_overlay',1250,'halloween-nebel','Nebel, Kürbisse und Fledermäuse.','Halloween','epic','profil','','🎃','halloween','2027-10-31 23:59:59',1,1,80,0),
('overlay-galaxie-nebel','Galaxie-Nebel','profile_overlay',1800,'galaxie-nebel','Tiefer Galaxie-Nebel mit Sternen.','','legendary','profil','','🌌','galaxie',NULL,1,1,40,0),
('overlay-neon-puls','Neon-Puls','profile_overlay',1300,'neon-puls','Pulsierendes Neon-Gitter im Profil.','','epic','profil','','💜','neon',NULL,0,1,NULL,0),
('effekt-konfetti-explosion','Konfetti-Explosion','profile_effect',1000,'konfetti-explosion','Konfetti-Partikel auf dem Profil.','','rare','profil','','🎉','gaming',NULL,0,1,NULL,0),
('schild-silvester','Silvester-Namensschild','nameplate',800,'silvester','Gold-Schwarz mit Funken.','Silvester','epic','profil','','🎆','silvester','2027-01-15 23:59:59',0,1,100,0),
('schild-valentin','Valentin-Namensschild','nameplate',800,'valentin','Rosa Herz-Verlauf hinter deinem Namen.','Valentin','epic','profil','','💘','valentin','2027-02-14 23:59:59',0,1,120,0),
('schild-ostern','Oster-Namensschild','nameplate',650,'ostern','Frühlingsfarben hinter deinem Namen.','Ostern','rare','profil','','🐰','ostern','2027-04-05 23:59:59',0,1,150,0),
('schild-sommer','Sommer-Namensschild','nameplate',650,'sommer','Sonne und Meer hinter deinem Namen.','Sommer','rare','profil','','🏖️','sommer','2027-08-31 23:59:59',0,1,150,0),
('schild-halloween','Halloween-Namensschild','nameplate',850,'halloween','Orange-Schwarz mit Grusel-Glow.','Halloween','epic','profil','','🎃','halloween','2027-10-31 23:59:59',0,1,80,0),
('schild-diamant','Diamant-Namensschild','nameplate',2000,'diamant','Legendäres Diamant-Schild mit Glanz.','','legendary','profil','','💎','galaxie',NULL,1,1,30,0),
('rahmen-regenbogen-rotate','Regenbogen-Rahmen','anim_frame',1000,'regenbogen-rotate','Rotierender Regenbogen-Rahmen.','','epic','rahmen','','🌈','neon',NULL,0,1,NULL,0),
('rahmen-eis-puls','Eis-Puls-Rahmen','anim_frame',900,'eis-puls','Pulsierender Eis-Rahmen.','Winter','rare','rahmen','','❄️','weihnachten','2027-01-31 23:59:59',0,1,100,0),
('rahmen-lava','Lava-Rahmen','anim_frame',1200,'lava','Glühender Lava-Rahmen.','','epic','rahmen','','🌋','gaming',NULL,0,1,NULL,0),
('rahmen-galaxie-spin','Galaxie-Spin-Rahmen','anim_frame',1700,'galaxie-spin','Drehender Galaxie-Rahmen.','','legendary','rahmen','','🪐','galaxie',NULL,1,1,40,0),
('chat-silvester','Silvester-Chatbubble','chat_bubble',600,'silvester','Funken-Bubble für deine Chatnachrichten.','Silvester','rare','profil','','🎆','silvester','2027-01-15 23:59:59',0,1,100,0),
('chat-herz','Herz-Chatbubble','chat_bubble',600,'herz','Rosa Herz-Bubble im Chat.','Valentin','rare','profil','','💗','valentin','2027-02-14 23:59:59',0,1,120,0),
('chat-neon-glow','Neon-Glow-Chatbubble','chat_bubble',800,'neon-glow','Leuchtende Neon-Bubble.','','epic','profil','','💜','neon',NULL,0,1,NULL,0),
('chat-pixel','Pixel-Chatbubble','chat_bubble',700,'pixel','Retro-Pixel-Bubble.','','rare','profil','','👾','gaming',NULL,0,1,NULL,0),
('wall-silvester','Silvester-Wallrahmen','wall_frame',700,'silvester','Funkenrahmen für deine Wall-Beiträge.','Silvester','rare','profil','','🎇','silvester','2027-01-15 23:59:59',0,1,100,0),
('wall-herz','Herz-Wallrahmen','wall_frame',700,'herz','Herzrahmen für deine Wall-Beiträge.','Valentin','rare','profil','','💖','valentin','2027-02-14 23:59:59',0,1,120,0),
('wall-neon-puls','Neon-Puls-Wallrahmen','wall_frame',900,'neon-puls','Pulsierender Neonrahmen an der Wall.','','epic','profil','','✨','neon',NULL,0,1,NULL,0),
('wall-galaxie','Galaxie-Wallrahmen','wall_frame',1400,'galaxie','Galaxie-Rahmen für Wall-Beiträge.','','legendary','profil','','🌌','galaxie',NULL,1,1,40,0),
('bundle-silvester-2027','Silvester-Bundle 2027','bundle',2400,'bundle','Dekoration, Profil-Feuerwerk, Namensschild, Chat- und Wallrahmen.','Silvester','legendary','bundles','deko-silvester-funken,overlay-silvester-feuerwerk,schild-silvester,chat-silvester,wall-silvester','🎆','silvester','2027-01-15 23:59:59',1,1,60,0),
('bundle-valentin-2027','Valentin-Bundle 2027','bundle',2300,'bundle','Herz-Dekoration, Herzregen, Namensschild, Chat- und Wallrahmen.','Valentin','legendary','bundles','deko-valentin-herzen,overlay-valentin-regen,schild-valentin,chat-herz,wall-herz','💘','valentin','2027-02-14 23:59:59',1,1,60,0)
ON DUPLICATE KEY UPDATE name=VALUES(name),`type`=VALUES(`type`),price=VALUES(price),`value`=VALUES(`value`),description=VALUES(description),season=VALUES(season),rarity=VALUES(rarity),category=VALUES(category),bundle_items=VALUES(bundle_items),icon=VALUES(icon),collection=VALUES(collection),limited_until=VALUES(limited_until),featured=VALUES(featured),animated=1,stock_total=VALUES(stock_total);
INSERT INTO wheel_prize_pool (segment_index,label,icon,color,kind,points,rarity,weight,fallback_points,active)
SELECT * FROM (SELECT 0 AS segment_index,'5 Punkte' AS label,'🪙' AS icon,'#2563eb' AS color,'points' AS kind,5 AS points,'' AS rarity,30 AS weight,5 AS fallback_points,1 AS active UNION ALL SELECT 1,'Shop-Item','🎁','#7C3AED','random_item',0,'rare',18,40,1 UNION ALL SELECT 2,'10 Punkte','🪙','#06b6d4','points',10,'',22,10,1 UNION ALL SELECT 3,'Secret Geschenk','🎁','#ec4899','secret',0,'',8,50,1 UNION ALL SELECT 4,'25 Punkte','💰','#22c55e','points',25,'',14,25,1 UNION ALL SELECT 5,'Limitiertes Item','✨','#a855f7','random_item',0,'epic',5,100,1 UNION ALL SELECT 6,'50 Punkte','💎','#f59e0b','points',50,'',7,50,1 UNION ALL SELECT 7,'JACKPOT 250','🏆','#dc2626','points',250,'',2,250,1) seed
WHERE NOT EXISTS (SELECT 1 FROM wheel_prize_pool WHERE segment_index>=0);
INSERT INTO wheel_prize_pool (segment_index,label,icon,color,kind,points,rarity,weight,fallback_points,voucher_percent,voucher_fixed,active)
SELECT * FROM (SELECT -1 AS segment_index,'Secret: 75 Punkte' AS label,'🪙' AS icon,'#ec4899' AS color,'points' AS kind,75 AS points,'' AS rarity,30 AS weight,75 AS fallback_points,0 AS voucher_percent,0 AS voucher_fixed,1 AS active UNION ALL SELECT -1,'Secret: Animiertes Item','✨','#a855f7','random_item',0,'epic',25,100,0,0,1 UNION ALL SELECT -1,'Secret: 15% Gutschein','🎟️','#06b6d4','voucher',0,'',25,50,15,0,1 UNION ALL SELECT -1,'Secret: 100 Punkte Gutschein','🎟️','#22c55e','voucher',0,'',12,50,0,100,1 UNION ALL SELECT -1,'Secret: Legendäres Item','👑','#f59e0b','random_item',0,'legendary',8,200,0,0,1) seed
WHERE NOT EXISTS (SELECT 1 FROM wheel_prize_pool WHERE segment_index=-1);
INSERT INTO shop_offers (label,scope_type,scope_value,percent,starts_at,ends_at,active)
SELECT 'Silvester-Sale','collection','silvester',20,NOW(),DATE_ADD(NOW(),INTERVAL 30 DAY),1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM shop_offers WHERE label='Silvester-Sale');
INSERT INTO shop_vouchers (code,discount_type,discount_value,min_points,category,max_uses,max_per_user,expires_at,active)
SELECT 'WILLKOMMEN10','percent',10,100,'',0,1,DATE_ADD(NOW(),INTERVAL 90 DAY),1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM shop_vouchers WHERE code='WILLKOMMEN10');
INSERT INTO changelog (title,`text`,version,`public`,created_at)
SELECT 'v10.2.0 — Punkte-Shop Ausbau + Glücksrad-Preise','36 neue animierte/limitierte Shop-Items mit Bestand und Countdown, Gutscheine, Sonderangebote/Sale-Badges, Bundle-Rabatte und neues SVG-Glücksrad mit Punkte-, Item- und Secret-Geschenk-Segmenten. 167 Tabellen.','10.2.0',1,NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.2.0');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.2.0') ON DUPLICATE KEY UPDATE `value`='10.2.0';

-- v10.2.1 Logo-Klick: Mitglieder zur Wall, Gaeste zur Startseite. Kein Schema-Wechsel, 167 Tabellen.
INSERT INTO changelog (title,`text`,version,`public`,created_at)
SELECT 'v10.2.1 — Logo-Klick zur Wall','Eingeloggte Mitglieder kommen per Logo-Klick oben links direkt zur Wall, Gaeste weiterhin zur Startseite. 167 Tabellen.','10.2.1',1,NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.2.1');
INSERT INTO changelog (title,`text`,version,`public`,created_at)
SELECT 'v10.2.2 — Update-Hinweis nach Admin-Login','Dashboard prüft nach Admin-Login frisch auf Updates und zeigt sie prominent.','10.2.2',1,NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.2.2');
ALTER TABLE users ADD COLUMN IF NOT EXISTS is_demo TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN IF NOT EXISTS demo_enabled TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE members ADD COLUMN IF NOT EXISTS is_demo TINYINT(1) NOT NULL DEFAULT 0;
INSERT INTO users (username,password_hash,is_demo,demo_enabled) VALUES ('demo-admin','!disabled-demo!',1,0) ON DUPLICATE KEY UPDATE is_demo=1;
INSERT INTO members (username,email,password_hash,display_name,role,status,is_demo,email_confirmed_at) VALUES ('demo','demo@example.invalid','!disabled-demo!','Demo-Mitglied','member','deactivated',1,NOW()) ON DUPLICATE KEY UPDATE is_demo=1;
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.2.3 — Demo-Konten','Demo-Mitglied und Demo-Admin (nur ansehen), standardmäßig deaktiviert.','10.2.3',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.2.3');
INSERT INTO settings (`key`,`value`) VALUES ('cloud_backup_provider','none'),('cloud_backup_enabled','0'),('cloud_backup_folder','Rusher-Backups'),('cloud_backup_retention','7') ON DUPLICATE KEY UPDATE `value`=`value`;
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.2.4 — Cloud-Backup','Dropbox, Google Drive, WebDAV/Nextcloud und SFTP Backup-Upload.','10.2.4',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.2.4');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.2.4') ON DUPLICATE KEY UPDATE `value`='10.2.4';

-- v10.2.5 SEO-Text Über die Community
INSERT INTO settings (`key`,`value`) VALUES ('home_about_text','Die rusher2510-Community ist der Treffpunkt rund um Gaming, Coding und Streaming. Was als persönliche Seite mit ein paar Projekten und Stream-Terminen begann, ist heute ein kleiner, aber aktiver Ort für alle, die gerne spielen, programmieren und sich über Technik austauschen. Hier geht es nicht um Reichweite um jeden Preis, sondern um Leute, die wirklich dabei sind: Sie zocken zusammen, helfen sich bei Code-Problemen, schauen Streams und bringen die Seite mit ihren Ideen weiter voran. Wer neu ist, findet schnell Anschluss, und wer schon länger dabei ist, kennt die Gesichter, die Namen und die laufenden Themen.

## Gaming und gemeinsame Runden

Gaming ist der Kern der Community. In den Gruppen verabreden sich Mitglieder zu festen Runden, suchen Mitspieler über die Mitspieler-Suche oder stellen sich im Forum neue Spiele und Strategien vor. Dazu kommen Mini-Spiele direkt auf der Seite, ein Quiz rund um Gaming und Programmierung, Punkte, Level und Badges für alle, die regelmäßig mitmachen, sowie das Glücksrad und die Tagesquests für alle, die zwischendurch kurz vorbeischauen. Wer lieber zuschaut, findet auf der Streams-Seite die aktuellen Live-Termine und Clips aus der Community. So bleibt immer etwas zu tun, auch wenn gerade keine große Runde ansteht.

## Coding, Projekte und Wissen teilen

Der zweite Schwerpunkt ist das Programmieren. Auf der Projekte-Seite stehen Webseiten, Tools und Bots, die hier entstanden sind — gebaut mit PHP, CSS und JavaScript, von der ersten Idee bis zum laufenden System. In den Artikeln und Tutorials geht es um das, was beim Bauen wirklich passiert: kleine Lösungen für konkrete Probleme, Erfahrungen aus eigenen Projekten und Tipps, die man so in keinem Lehrbuch findet. Im Forum und auf der Wall können Mitglieder Fragen stellen, Code-Schnipsel diskutieren oder eigene Projekte vorstellen. Gerade für alle, die selbst anfangen zu programmieren, ist das ein guter Ort, um Feedback zu bekommen und dranzubleiben.

## Streaming, Forum, Wall und Events

Streaming verbindet beides: Beim Streamen wird gespielt, gebaut und gequatscht, und die Community ist live dabei. Zwischen den Streams läuft der Austausch auf der Wall weiter — kurze Beiträge, Hashtags, Reposts und Kommentare — und im Forum gibt es Platz für längere Diskussionen, Fragen und Ankündigungen. Regelmäßige Events und Gewinnspiele sorgen für Abwechslung, und der Chat ist der schnelle Kanal für zwischendurch, während auf der Wall alles Wichtige sichtbar bleibt. Wer Mitglied wird, kann außerdem private Nachrichten schreiben, Freunde hinzufügen, eigene Gruppen gründen und sein Profil ganz nach seinem Stil gestalten. Das meiste davon bleibt bewusst hinter dem Login: Die Community soll ein geschützter Raum sein, in dem man sich kennt und in dem nicht jeder Gast alles lesen kann.

Wer dazugehören will, kann sich kostenlos registrieren und direkt mitmachen: ein Profil anlegen, im Forum vorbeischauen, die Wall entdecken und beim nächsten Event dabei sein. Wer zuerst nur schauen will, findet auf dieser Seite Projekte, Artikel und News — und kann jederzeit Mitglied werden, wenn es passt.') ON DUPLICATE KEY UPDATE `value`=`value`;
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.2.5 — SEO-Text bearbeitbar','Über-die-Community-Text im Admin (System → SEO) bearbeitbar, Standard mit Chat/Wall statt Shoutbox.','10.2.5',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.2.5');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.2.5') ON DUPLICATE KEY UPDATE `value`='10.2.5';

-- v10.3.0 Globale Suche, Wall-Umfragen, gruppierte Benachrichtigungen, DE/EN
CREATE TABLE IF NOT EXISTS wall_polls (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, post_id INT UNSIGNED NOT NULL UNIQUE, question VARCHAR(255) NOT NULL, allow_multiple TINYINT(1) NOT NULL DEFAULT 0, show_results ENUM('always','after_vote','after_end') NOT NULL DEFAULT 'always', ends_at DATETIME NULL DEFAULT NULL, ended_at DATETIME NULL DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_poll_ends(ends_at,ended_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS wall_poll_options (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, poll_id INT UNSIGNED NOT NULL, label VARCHAR(80) NOT NULL, sort_order INT NOT NULL DEFAULT 0, INDEX idx_poll_option(poll_id,sort_order)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS wall_poll_votes (poll_id INT UNSIGNED NOT NULL, option_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(poll_id,member_id,option_id), INDEX idx_poll_vote_option(option_id), INDEX idx_poll_vote_member(member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.0 — Globale Suche, Wall-Umfragen, Gruppen-Benachrichtigungen, DE/EN','Globale Suche über Wall, Forum, Gruppen, Clips, Mitglieder, Artikel, Projekte und FAQ (mit Privacy-Regeln), Umfragen direkt in Wall-Beiträgen, gruppierte Benachrichtigungen in Glocke und Liste sowie Oberfläche auf Deutsch/Englisch umschaltbar (Mitglied-Einstellung + Gast-Cookie).','10.3.0',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.0');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.0') ON DUPLICATE KEY UPDATE `value`='10.3.0';
-- rusher-website v10.3.0 -> v10.3.1 Uebersetzung + mobiler Header
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.1 — Übersetzung repariert, mobiler Header','DE/EN-Umschalter wirkt jetzt zuverlässig und bleibt gespeichert, Kernseiten werden auf Englisch übersetzt. Mobiler Header: Logo nicht mehr gequetscht, Sprache im mobilen Menü.','10.3.1',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.1');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.1') ON DUPLICATE KEY UPDATE `value`='10.3.1';
-- rusher-website v10.3.1 -> v10.3.2 Forum-Themes
INSERT INTO settings (`key`,`value`) VALUES ('forum_theme','auto') ON DUPLICATE KEY UPDATE `value`=`value`;
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.2 — Forum-Themes','Sechs Forum-Themes im Admin wählbar: Discord Dark, Facebook Light, Reddit Cards, Modern Glass, Gaming Neon, Minimal Clean.','10.3.2',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.2');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.3') ON DUPLICATE KEY UPDATE `value`='10.3.3';
-- rusher-website v10.3.2 -> v10.3.3 Forum-Themes ans Haupt-Theme angepasst
INSERT INTO settings (`key`,`value`) VALUES ('forum_theme','auto') ON DUPLICATE KEY UPDATE `value`=IF(`value`='modern-glass','auto',`value`);
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.3 — Forum-Themes ans Haupt-Theme angepasst','Forum-Themes erweitert: Automatisch folgt dem Haupt-Theme, dazu Primetime, Weihnachten, Neon Arcade, Pixel Quest, Community Hub, Creator Blog, Cyberpunk Overdrive und Streamer Nature. Klassiker dezenter und mit Site-Farben/Schrift abgestimmt.','10.3.3',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.3');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.3') ON DUPLICATE KEY UPDATE `value`='10.3.3';
-- rusher-website v10.3.3 -> v10.3.4 Globale Suche nur für Mitglieder
UPDATE menu_items SET visibility='members' WHERE item_key='suche';
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.4 — Suche nur für Mitglieder','Die globale Suche ist jetzt nur noch für eingeloggte Mitglieder sichtbar. Gäste sehen kein Suchfeld im Menü und werden bei Direktaufruf zum Login geleitet.','10.3.4',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.4');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.4') ON DUPLICATE KEY UPDATE `value`='10.3.4';

-- rusher-website v10.3.4 -> v10.3.5 Mobiles Menü: ein Suchfeld
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.5 — Ein Suchfeld im mobilen Menü','Das mobile Menü hat jetzt nur noch ein kompaktes Suchfeld mit Icon-Button in einer Zeile (nur für Mitglieder). Das zweite Feld „Menü durchsuchen“ wurde entfernt, die Menü-Kacheln bleiben unverändert.','10.3.5',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.5');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.5') ON DUPLICATE KEY UPDATE `value`='10.3.5';

-- rusher-website v10.3.5 -> v10.3.6 Übersetzung site-weit + Sprachen-Admin
CREATE TABLE IF NOT EXISTS i18n_translations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, lang VARCHAR(10) NOT NULL, source_text TEXT NOT NULL, source_hash CHAR(64) NOT NULL, translation TEXT NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_i18n_lang_source (lang,source_hash), INDEX idx_i18n_lang (lang)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO settings (`key`,`value`) VALUES ('i18n_enabled','1') ON DUPLICATE KEY UPDATE `value`=`value`;
INSERT INTO settings (`key`,`value`) VALUES ('i18n_default','de') ON DUPLICATE KEY UPDATE `value`=`value`;
INSERT INTO settings (`key`,`value`) VALUES ('i18n_languages','') ON DUPLICATE KEY UPDATE `value`=`value`;
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.6 — Übersetzung funktioniert site-weit','Englisch übersetzt jetzt die komplette Oberfläche, dynamische Texte inklusive. Admin → Sprachen: Mehrsprachigkeit an/aus, Standardsprache, Sprachen mit Flagge, Wörterbuch-Editor, JSON-Import/Export, Kernsprachen FR/ES/NL/PL/TR.','10.3.6',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.6');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.6') ON DUPLICATE KEY UPDATE `value`='10.3.6';

-- rusher-website v10.3.6 -> v10.3.7 Punkte-Shop-Wunschliste
ALTER TABLE shop_wishlist ADD COLUMN IF NOT EXISTS priority TINYINT UNSIGNED NOT NULL DEFAULT 2 AFTER item_id;
ALTER TABLE shop_wishlist ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 0 AFTER priority;
ALTER TABLE shop_wishlist ADD COLUMN IF NOT EXISTS fulfilled_at DATETIME NULL DEFAULT NULL AFTER sort_order;
ALTER TABLE shop_wishlist ADD COLUMN IF NOT EXISTS fulfilled_by INT UNSIGNED NULL DEFAULT NULL AFTER fulfilled_at;
ALTER TABLE shop_wishlist ADD INDEX IF NOT EXISTS idx_wishlist_member_priority (member_id, fulfilled_at, priority, sort_order);
INSERT IGNORE INTO menu_items (item_key,label,url,icon,menu_group,sort_order,visibility,enabled,new_tab,is_custom) VALUES ('wunschliste','Wunschliste','wunschliste.php','❤️','community',196,'members',1,0,0);
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.7 — Punkte-Shop-Wunschliste','Jedes Mitglied hat jetzt eine eigene Punkte-Shop-Wunschliste wie bei Discord: per Herz Items hinzufügen/entfernen, Prioritäten (Top-Wunsch, Wunsch, Irgendwann) und eigene Reihenfolge festlegen, nach Priorität, Datum, Preis oder Name sortieren. Die Wunschliste erscheint im Profil und auf einer eigenen Seite, nur für eingeloggte Mitglieder und mit eigener Privatsphäre-Einstellung (Mitglieder, Freunde oder nur ich). Andere Mitglieder können einen Wunsch direkt schenken; danach wird er als erfüllt markiert. Shop, Inventar und Profil nutzen dieselbe Liste.','10.3.7',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.7');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.7') ON DUPLICATE KEY UPDATE `value`='10.3.7';

-- rusher-website v10.3.7 -> v10.3.8 Wunschliste im Shop sichtbar
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.8 — Wunschliste im Shop jetzt gut sichtbar','Jede Item-Karte im Punkte-Shop hat jetzt neben dem Herz einen klar beschrifteten Button „Auf die Wunschliste“ (danach „Auf deiner Wunschliste“ zum Entfernen) — auch auf dem Handy groß genug zum Tippen. Hinzufügen und Entfernen geht ohne Neuladen, mit kurzer Rückmeldung unten auf der Seite. Außerdem sind alle Shop-Karten jetzt gleich hoch, mit bündigen Buttons unten und mobil zwei gleich großen Spalten. Die Haustiere sind jetzt animiert: Hund wackelt mit dem Schwanz, Katze blinzelt, Hase hüpft, Eule neigt den Kopf, Einhorn schwebt mit Glitzer, Drache flattert — im Shop, Inventar, Profil und auf der Haustier-Seite, mit Reaktion beim Antippen.','10.3.8',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.8');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.8') ON DUPLICATE KEY UPDATE `value`='10.3.8';

-- rusher-website v10.3.8 -> v11.0.0 Tamagotchi-Haustiere + Haustier-Shop
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS custom_name VARCHAR(50) NOT NULL DEFAULT '' AFTER pet_id;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS hunger TINYINT UNSIGNED NOT NULL DEFAULT 80 AFTER xp;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS happiness TINYINT UNSIGNED NOT NULL DEFAULT 80 AFTER hunger;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS energy TINYINT UNSIGNED NOT NULL DEFAULT 80 AFTER happiness;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS cleanliness TINYINT UNSIGNED NOT NULL DEFAULT 80 AFTER energy;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS health TINYINT UNSIGNED NOT NULL DEFAULT 100 AFTER cleanliness;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS equipped_accessory VARCHAR(50) NOT NULL DEFAULT '' AFTER health;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS sleeping_until DATETIME NULL DEFAULT NULL AFTER equipped_accessory;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS last_care_at DATETIME NULL DEFAULT NULL AFTER sleeping_until;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS last_decay_at DATETIME NULL DEFAULT NULL AFTER last_care_at;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS neglect_notified_at DATETIME NULL DEFAULT NULL AFTER last_decay_at;
CREATE TABLE IF NOT EXISTS pet_shop_items (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(50) NOT NULL UNIQUE, name VARCHAR(80) NOT NULL, category ENUM('futter','spielzeug','pflege','zubehoer') NOT NULL DEFAULT 'futter', emoji VARCHAR(10) NOT NULL DEFAULT '', price INT UNSIGNED NOT NULL DEFAULT 0, description VARCHAR(255) NOT NULL DEFAULT '', consumable TINYINT(1) NOT NULL DEFAULT 1, effect_hunger SMALLINT NOT NULL DEFAULT 0, effect_happiness SMALLINT NOT NULL DEFAULT 0, effect_energy SMALLINT NOT NULL DEFAULT 0, effect_cleanliness SMALLINT NOT NULL DEFAULT 0, effect_health SMALLINT NOT NULL DEFAULT 0, sort_order INT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS member_pet_inventory (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, item_id INT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL DEFAULT 0, UNIQUE KEY uk_member_pet_item (member_id, item_id), INDEX idx_member (member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pet_care_log (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, member_pet_id INT UNSIGNED NOT NULL, action VARCHAR(30) NOT NULL, detail VARCHAR(255) NOT NULL DEFAULT '', xp_gained INT NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_member (member_id, created_at), INDEX idx_pet_action (member_pet_id, action, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO pet_shop_items (slug,name,category,emoji,price,description,consumable,effect_hunger,effect_happiness,effect_energy,effect_cleanliness,effect_health,sort_order) VALUES
('trockenfutter','Trockenfutter','futter','🥣',10,'Solides Alltagsfutter. +30 Sättigung.',1,30,0,0,0,0,1),
('leckerli','Leckerli','futter','🍪',15,'Kleiner Snack zwischendurch. +12 Sättigung, +10 Glück.',1,12,10,0,0,0,2),
('obstsalat','Obstsalat','futter','🍎',20,'Frisch und gesund. +20 Sättigung, +5 Gesundheit.',1,20,0,0,0,5,3),
('fisch','Frischer Fisch','futter','🐟',25,'Ein Fest für Feinschmecker. +35 Sättigung.',1,35,5,0,0,0,4),
('festmahl','Festmahl','futter','🍖',45,'Das große Sonntagsessen. +65 Sättigung, +15 Glück.',1,65,15,0,0,0,5),
('ball','Spielball','spielzeug','⚽',30,'Zum Toben und Apportieren. Bleibt im Inventar.',0,-5,15,-8,0,0,1),
('kuscheltier','Kuscheltier','spielzeug','🧸',60,'Zum Kuscheln und Spielen. Bleibt im Inventar.',0,0,20,0,0,0,2),
('laserpointer','Laserpointer','spielzeug','🔴',80,'Der rote Punkt! +22 Glück, kostet Energie.',0,-5,22,-12,0,0,3),
('denkspiel','Denkspiel','spielzeug','🧩',120,'Für schlaue Köpfe. +25 Glück.',0,0,25,-5,0,0,4),
('shampoo','Tier-Shampoo','pflege','🧴',20,'Macht wieder blitzsauber. +50 Sauberkeit.',1,0,0,0,50,0,1),
('buerste','Fellbürste','pflege','🪮',35,'Sanft bürsten. +25 Sauberkeit, +5 Glück. Bleibt im Inventar.',0,0,5,0,25,0,2),
('vitamine','Vitamine','pflege','🌿',30,'Stärkt die Abwehr. +15 Gesundheit, +10 Energie.',1,0,0,10,0,15,3),
('medizin','Medizin','pflege','💊',50,'Wenn es deinem Haustier nicht gut geht. +40 Gesundheit.',1,0,-5,0,0,40,4),
('schleife','Schleife','zubehoer','🎀',80,'Hübsche Schleife zum Anlegen.',0,0,0,0,0,0,1),
('cap','Cap','zubehoer','🧢',100,'Coole Cap zum Anlegen.',0,0,0,0,0,0,2),
('schal','Schal','zubehoer','🧣',120,'Kuscheliger Schal zum Anlegen.',0,0,0,0,0,0,3),
('sonnenbrille','Sonnenbrille','zubehoer','🕶️',180,'Lässiger Look zum Anlegen.',0,0,0,0,0,0,4),
('zylinder','Zylinder','zubehoer','🎩',250,'Vornehmer Zylinder zum Anlegen.',0,0,0,0,0,0,5),
('krone','Goldkrone','zubehoer','👑',600,'Für wahre Haustier-Könige und -Königinnen.',0,0,0,0,0,0,6);
INSERT IGNORE INTO badges (slug,name,description,icon,points,rule_key,rule_value,category,tier,rarity,sort_order) VALUES
('tierpfleger-10','Tierpfleger','10× dein Haustier versorgt.','🤲',50,'pet_care',10,'gaming','bronze','selten',901),
('tierpfleger-50','Tierflüsterer','50× dein Haustier versorgt.','💖',150,'pet_care',50,'gaming','silber','episch',902),
('tierpfleger-200','Haustier-Legende','200× dein Haustier versorgt.','🏆',400,'pet_care',200,'gaming','gold','legendaer',903),
('haustier-level-5','Gut erzogen','Ein Haustier auf Level 5 gebracht.','⭐',100,'pet_level',5,'gaming','silber','selten',904),
('haustier-level-10','Bester Freund','Ein Haustier auf Level 10 gebracht.','🌟',300,'pet_level',10,'gaming','gold','episch',905);
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review','chat_mention','moderation_warning','shop_gift','gallery_like','gallery_comment','forum_mention','forum_group_mention','group_invite','group_request','group_post','group_comment','group_role','follow','story_reaction','system','pet_care') NOT NULL DEFAULT 'wall_like';
-- v11.0.0: Streamplan, Wochenumfrage, Tagesbelohnung, LFG-Interesse,
-- Profil-Gästebuch, Clip-Playlists, Chat-Erweiterungen. Kein Cron nötig:
-- Erinnerungen/Verfall/geplante Nachrichten laufen lazy beim Seitenaufruf.
CREATE TABLE IF NOT EXISTS stream_schedule (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(150) NOT NULL, platform VARCHAR(50) NOT NULL DEFAULT 'Twitch', url VARCHAR(500) NOT NULL DEFAULT '', description VARCHAR(500) NOT NULL DEFAULT '', starts_at DATETIME NOT NULL, ends_at DATETIME NULL DEFAULT NULL, repeat_weekly TINYINT(1) NOT NULL DEFAULT 0, created_by INT UNSIGNED NULL DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_starts (starts_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS stream_reminders (member_id INT UNSIGNED NOT NULL, schedule_id INT UNSIGNED NOT NULL, remind_minutes INT NOT NULL DEFAULT 30, last_notified_at DATETIME NULL DEFAULT NULL, PRIMARY KEY (member_id, schedule_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS weekly_polls (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, week_key VARCHAR(10) NOT NULL UNIQUE, question VARCHAR(255) NOT NULL, created_by INT UNSIGNED NULL DEFAULT NULL, ends_at DATETIME NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS weekly_poll_options (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, poll_id INT UNSIGNED NOT NULL, label VARCHAR(150) NOT NULL, sort_order INT NOT NULL DEFAULT 0, INDEX idx_poll (poll_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS weekly_poll_votes (poll_id INT UNSIGNED NOT NULL, option_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (poll_id, member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS daily_rewards (member_id INT UNSIGNED NOT NULL, reward_date DATE NOT NULL, day_index TINYINT UNSIGNED NOT NULL DEFAULT 1, points INT NOT NULL DEFAULT 0, PRIMARY KEY (member_id, reward_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS lfg_interests (lfg_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (lfg_id, member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS profile_guestbook (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, profile_member_id INT UNSIGNED NOT NULL, author_id INT UNSIGNED NOT NULL, message VARCHAR(500) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_profile (profile_member_id, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS clip_playlists (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, title VARCHAR(120) NOT NULL, description VARCHAR(300) NOT NULL DEFAULT '', visibility ENUM('members','private') NOT NULL DEFAULT 'members', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_member (member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS clip_playlist_items (playlist_id INT UNSIGNED NOT NULL, clip_id INT UNSIGNED NOT NULL, sort_order INT NOT NULL DEFAULT 0, PRIMARY KEY (playlist_id, clip_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_polls (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, room_id INT UNSIGNED NULL DEFAULT NULL, message_id INT UNSIGNED NULL DEFAULT NULL, question VARCHAR(255) NOT NULL, created_by INT UNSIGNED NOT NULL, ends_at DATETIME NULL DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_room (room_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_poll_options (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, poll_id INT UNSIGNED NOT NULL, label VARCHAR(150) NOT NULL, sort_order INT NOT NULL DEFAULT 0, INDEX idx_poll (poll_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_poll_votes (poll_id INT UNSIGNED NOT NULL, option_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, PRIMARY KEY (poll_id, member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_message_bookmarks (member_id INT UNSIGNED NOT NULL, message_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (member_id, message_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_scheduled_messages (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, room_id INT UNSIGNED NULL DEFAULT NULL, recipient_id INT UNSIGNED NULL DEFAULT NULL, body TEXT NOT NULL, send_at DATETIME NOT NULL, sent_at DATETIME NULL DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_due (sent_at, send_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_reminders (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, message_id INT UNSIGNED NOT NULL, remind_at DATETIME NOT NULL, notified_at DATETIME NULL DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_due (notified_at, remind_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO menu_items (item_key,label,url,icon,menu_group,sort_order,visibility,enabled,new_tab,is_custom) VALUES
('streamplan','Streamplan','streamplan.php','📺','community',210,'members',1,0,0),
('geburtstage','Geburtstage','geburtstage.php','🎂','community',211,'members',1,0,0),
('wochenumfrage','Umfrage der Woche','wochenumfrage.php','🗳️','community',212,'members',1,0,0),
('mitspieler','Mitspieler-Suche','mitspieler.php','🎮','community',213,'members',1,0,0),
('tagesbelohnung','Tagesbelohnung','tagesbelohnung.php','🎁','community',214,'members',1,0,0),
('clip-playlists','Clip-Playlists','clip-playlists.php','🎬','community',215,'members',1,0,0);
INSERT INTO settings (`key`,`value`) VALUES ('v11_streamplan','1'),('v11_birthdays','1'),('v11_daily_reward','1'),('v11_weekly_poll','1'),('v11_lfg','1'),('v11_guestbook','1'),('v11_clip_playlists','1'),('v11_chat_extras','1') ON DUPLICATE KEY UPDATE `value`=`value`;
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v11.0.0 — Tamagotchi-Haustiere mit Pflege & Haustier-Shop','Adoptierte Haustiere wollen jetzt versorgt werden wie ein Tamagotchi: Sättigung, Glück, Energie, Sauberkeit und Gesundheit sinken mit der Zeit. Füttern, streicheln, spielen, Gassi gehen, waschen und schlafen legen hält dein Haustier glücklich — mit Stimmungen, Animationen und sanfter Warnung statt Tod. Im neuen Haustier-Shop kaufst du Futter, Spielzeug, Pflegeartikel und Zubehör wie Schleife, Cap oder Goldkrone mit Punkten, legst Zubehör sichtbar an und gibst deinem Haustier schon bei der Adoption einen eigenen Namen (später jederzeit änderbar, im Profil, Shop, Inventar und bei der Pflege sichtbar). Dazu Pflege-Verlauf, Tagesquest und neue Badges. Außerdem neu in v11: Streamplan mit Erinnerungen, Geburtstagskalender, Tagesbelohnung mit Streak-Kalender, Umfrage der Woche, Mitspieler-Suche, Profil-Gästebuch, Clip-Playlists, Admin-Wochenbericht und Sicherheits-Check, Feature-Schalter im Admin und große Chat-Erweiterungen (Umfragen, Suche, Lesezeichen, Threads, geplante Nachrichten, Erinnerungen, Slow-Mode, Sticker, Link-Vorschauen, Ungelesen-Sprung). Alles ohne Cronjob — Erinnerungen und Fälligkeiten laufen beim Seitenaufruf.','11.0.0',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='11.0.0');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','11.0.0') ON DUPLICATE KEY UPDATE `value`='11.0.0';
