-- rusher-website v6.7 — Migration von v6.6 auf v6.7
-- Neu: Forum (forum_categories, forum_topics, forum_posts,
-- forum_topic_reads) mit Berechtigungen forum_read/forum_post/
-- forum_moderate; Events: Anmeldung (event_registrations) mit max.
-- Teilnehmern + Anmeldeschluss; Gewinnspiele als Teil von Events
-- (is_giveaway, prize, winner_member_id, giveaway_drawn_at) mit
-- Teilnahme einmal pro Mitglied (giveaway_entries.member_id) und
-- Admin-Auslosung; neue Benachrichtigungs-Typen forum_reply und
-- giveaway_win; Meldungen auch für Forum-Themen/-Antworten;
-- Link-Sicherheit auch im Forum; Theme-Manager (settings.active_theme
-- = 'discord-night', nur ein Theme aktiv — Nutzer-Umschalter entfernt);
-- GitHub-Token entfernt (Repo ist öffentlich, kein Token mehr nötig).
-- Keine bestehenden Daten werden geändert oder gelöscht (außer dem
-- evtl. vorhandenen github_token-Setting, das ersatzlos entfällt).
-- Hinweis: Für ein Update ist diese Datei NICHT nötig — v6.7-Dateien
-- über die alten kopieren (eigene includes/config.php NICHT
-- überschreiben) und install/?repair=1 aufrufen; der Installer legt
-- die neuen Tabellen/Spalten selbst an und setzt site_version = '6.7'.
-- Alternativ diese Datei importieren. Danach im Browser einmal hart
-- neu laden (Strg+F5) — alle CSS/JS-Links tragen jetzt ?v=6.7.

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
ALTER TABLE notifications MODIFY type ENUM('friend_request', 'friend_accepted', 'wall_like', 'wall_repost', 'wall_comment', 'comment_like', 'profile_answer', 'feedback_status', 'private_message', 'forum_reply', 'giveaway_win') NOT NULL DEFAULT 'wall_like';

-- v6.7: Meldungen auch für Forum-Themen und Forum-Antworten.
ALTER TABLE reports MODIFY target_type ENUM('profil', 'gaestebuch', 'wall', 'feedback', 'frage', 'forum_thema', 'forum_antwort') NOT NULL;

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
INSERT INTO settings (`key`, `value`) VALUES ('active_theme', 'discord-night')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

-- v6.7: GitHub-Token entfernt — das Repo ist öffentlich, Update-Prüfung
-- und Download laufen immer ohne Token. Einen evtl. vorhandenen Token
-- aus v6.6 hier löschen (falls das Setting existiert).
DELETE FROM settings WHERE `key` = 'github_token';


INSERT INTO settings (`key`, `value`) VALUES ('site_version', '6.7')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
