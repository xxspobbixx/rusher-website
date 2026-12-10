-- rusher-website v7.0 — Migration von v6.9 auf v7.0 (großes Super-Update)
-- Pakete: Gamification (Punkte-Shop, Haustiere, Glücksrad, 12 Mini-Spiele,
-- Badges, Login-Streak/Tagesbonus) + Wall & Community (Stories 24h,
-- Onboarding, Tagesaufgaben, Top 5, 6 Reaktionen, anonymes Posten, Spoiler,
-- Entwürfe, Merken, Forum-Voting/Beste Antwort/Abo, Squad-LFG, Clips-Upload,
-- Profil-Tiefe, Umfragen, Wettbewerbe, Changelog, Regel-Bestätigung).
-- Enthält außerdem: codeload-Fallback im Update-Manager (includes/update.php)
-- — kein Schema, nur Datei-Ersatz (siehe README, Abschnitt „Update“).
-- Idempotent (IF NOT EXISTS / ADD COLUMN IF NOT EXISTS): Repair-Läufe und
-- mehrfaches Importieren sind ungefährlich. Keine bestehenden Daten werden
-- geändert oder gelöscht. Für ein Update ist diese Datei NICHT nötig —
-- v7.0-Dateien über die alten kopieren (eigene includes/config.php NICHT
-- überschreiben) und install/?repair=1 aufrufen; der Installer legt die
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
ALTER TABLE notifications MODIFY `type` ENUM('friend_request', 'friend_accepted', 'wall_like', 'wall_repost', 'wall_comment', 'comment_like', 'profile_answer', 'feedback_status', 'private_message', 'forum_reply', 'giveaway_win', 'poll', 'competition', 'badge', 'wheel', 'streak', 'group_message') NOT NULL DEFAULT 'wall_like';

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
  rarity ENUM('Gewoehnlich', 'Selten', 'Episch', 'Legendaer') NOT NULL DEFAULT 'Gewoehnlich',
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
('hund', 'Hund', 'Gewoehnlich', '🐶', 2, 0, 'Treu und immer dabei. Dein erstes Haustier — gratis.'),
('katze', 'Katze', 'Gewoehnlich', '🐱', 2, 100, 'Unabhängig, aber herzlich.'),
('hase', 'Hase', 'Selten', '🐰', 5, 200, 'Schnell und neugierig.'),
('fuchs', 'Fuchs', 'Selten', '🦊', 5, 500, 'Schlau und flink.'),
('eule', 'Eule', 'Episch', '🦉', 10, 800, 'Weise und wachsam — sieht alles.'),
('panda', 'Panda', 'Episch', '🐼', 10, 1000, 'Entspannt und beliebt.'),
('einhorn', 'Einhorn', 'Legendaer', '🦄', 15, 2500, 'Magisch und selten — ein echter Hingucker.'),
('drache', 'Drache', 'Legendaer', '🐲', 15, 5000, 'Der König der Haustiere. Feuerspeiend, aber lieb.');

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


-- ============================================================
-- v7.0 Paket C: Private Chats & Chat-Leiste (besser als Primetime)
-- ============================================================
-- private_messages: Antworten/Zitieren (reply_to), Bearbeiten (edited_at),
-- Lesebestätigung (read_at), Bild-Anhang (image_path). Reaktionen liegen
-- in message_reactions (6 Emojis wie Wall). Gruppen-Chats: chat_groups +
-- chat_group_members + chat_group_messages (OHNE Mitglieder-Limit). Tipp-Anzeige:
-- chat_typing. Archivieren/Stummschalten: chat_mutes. Shoutbox-Kanäle:
-- shoutbox.channel (allgemein/gaming/offtopic/technik) + Lese-Zeit je Kanal.
ALTER TABLE private_messages ADD COLUMN IF NOT EXISTS reply_to INT UNSIGNED NULL DEFAULT NULL AFTER recipient_id;
ALTER TABLE private_messages ADD COLUMN IF NOT EXISTS edited_at DATETIME NULL DEFAULT NULL AFTER message;
ALTER TABLE private_messages ADD COLUMN IF NOT EXISTS read_at DATETIME NULL DEFAULT NULL AFTER edited_at;
ALTER TABLE private_messages ADD COLUMN IF NOT EXISTS image_path VARCHAR(500) NOT NULL DEFAULT '' AFTER read_at;
ALTER TABLE shoutbox ADD COLUMN IF NOT EXISTS channel VARCHAR(20) NOT NULL DEFAULT 'allgemein' AFTER message;

CREATE TABLE IF NOT EXISTS message_reactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  reaction ENUM('like', 'liebe', 'haha', 'wow', 'traurig', 'wuetend') NOT NULL DEFAULT 'like',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_message_member (message_id, member_id),
  INDEX idx_message (message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_groups (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  image_path VARCHAR(500) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_group_members (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  role ENUM('member', 'admin') NOT NULL DEFAULT 'member',
  joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_group_member (group_id, member_id),
  INDEX idx_group (group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_group_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id INT UNSIGNED NOT NULL,
  sender_id INT UNSIGNED NOT NULL,
  message VARCHAR(2000) NOT NULL,
  image_path VARCHAR(500) NOT NULL DEFAULT '',
  reply_to INT UNSIGNED NULL DEFAULT NULL,
  edited_at DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_group (group_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_typing (
  user_id INT UNSIGNED NOT NULL,
  target_type ENUM('user', 'group') NOT NULL DEFAULT 'user',
  target_id INT UNSIGNED NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, target_type, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_mutes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  partner_id INT UNSIGNED NULL DEFAULT NULL,
  group_id INT UNSIGNED NULL DEFAULT NULL,
  muted TINYINT(1) NOT NULL DEFAULT 0,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_member_partner (member_id, partner_id),
  UNIQUE KEY uk_member_group (member_id, group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_group_reads (
  member_id INT UNSIGNED NOT NULL,
  group_id INT UNSIGNED NOT NULL,
  last_read_message_id INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_channel_reads (
  member_id INT UNSIGNED NOT NULL,
  channel VARCHAR(20) NOT NULL,
  last_read_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, channel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v7.0 Paket C (Florian-Korrektur): Chat-Nachrichten melden.
-- reports.target_type += 'chat_nachricht', target_kind = 'private'|'group'
-- (unterscheidet private und Gruppen-Nachrichten bei gleicher target_id).
-- chat_hidden_conversations: Chat-Tab löschen = nur eigene Ansicht der
-- Unterhaltung entfernen (Nachrichten bleiben für den Partner sichtbar).
-- Eine neue Nachricht nach dem Ausblenden zeigt den Chat wieder an.
ALTER TABLE reports MODIFY target_type ENUM('profil', 'gaestebuch', 'wall', 'feedback', 'frage', 'forum_thema', 'forum_antwort', 'gruppe', 'nachricht', 'chat_nachricht') NOT NULL;
ALTER TABLE reports ADD COLUMN IF NOT EXISTS target_kind VARCHAR(20) NOT NULL DEFAULT '' AFTER target_id;

CREATE TABLE IF NOT EXISTS chat_hidden_conversations (
  member_id INT UNSIGNED NOT NULL,
  partner_id INT UNSIGNED NOT NULL,
  hidden_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, partner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(1, 'chat_gruppen', 1), (2, 'chat_gruppen', 1), (3, 'chat_gruppen', 1), (4, 'chat_gruppen', 1);

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.0')
ON DUPLICATE KEY UPDATE `value` = '7.0';
