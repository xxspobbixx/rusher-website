-- rusher-website v7.3.1 — Migration von v7.3 auf v7.3.1 (HOTFIX)
-- Repariert das abgebrochene Live-Update v7.2 → v7.3 (2026-12-10):
-- Die v7.3-Migration brach in Schritt 5 an der notifications-ENUM-Änderung
-- ab (Warning 1265): v7.3 strich die v7.2-Typen poll, competition, badge,
-- wheel, streak, group_message, obwohl die Live-DB solche Zeilen enthält.
-- Dateien waren danach schon v7.3, die DB-Migration aber nie fertig.
-- Diese Migration hier:
--   1. sichert unbekannte Benachrichtigungs-Typen auf 'wall_like',
--   2. setzt die VOLLSTÄNDIGE ENUM-Liste (alle v7.2- + alle v7.3-Typen
--      + apk_approved, ticket_reply, quiz_approved),
--   3. wiederholt alle idempotenten Anweisungen aus der v7.2→v7.3-Migration,
--      die NACH dem fehlerhaften ALTER stehen (Berechtigung apk_upload,
--      permission_meta, Plugin-Tabellen, Seeds) — damit eine halb
--      aktualisierte DB vollständig wird,
--   4. setzt site_version auf 7.3.1.
-- Idempotent: mehrfaches Importieren ist ungefährlich. Kein Löschen von
-- Live-Daten. Auch per Update-Manager (ein Klick) oder install/?repair=1
-- ausführbar — NICHT zuerst das v7.2-Backup wiederherstellen (sonst gehen
-- live nach dem v7.2-Backup angelegte Forum-Kategorien und Changelog-
-- Einträge verloren).

-- 1. Sicherung: kein unbekannter Typ darf das ALTER je wieder brechen.
UPDATE notifications SET type = 'wall_like' WHERE type NOT IN ('friend_request', 'friend_accepted', 'wall_like', 'wall_repost', 'wall_comment', 'comment_like', 'profile_answer', 'feedback_status', 'private_message', 'forum_reply', 'giveaway_win', 'poll', 'competition', 'badge', 'wheel', 'streak', 'group_message', 'event_reminder', 'event_waitlist', 'apk_approved', 'ticket_reply', 'quiz_approved');

-- 2. Vollständige ENUM-Liste (22 Typen).
ALTER TABLE notifications MODIFY type ENUM('friend_request', 'friend_accepted', 'wall_like', 'wall_repost', 'wall_comment', 'comment_like', 'profile_answer', 'feedback_status', 'private_message', 'forum_reply', 'giveaway_win', 'poll', 'competition', 'badge', 'wheel', 'streak', 'group_message', 'event_reminder', 'event_waitlist', 'apk_approved', 'ticket_reply', 'quiz_approved') NOT NULL DEFAULT 'wall_like';

-- 3. Rest der v7.2→v7.3-Migration (idempotent wiederholt, damit eine halb
-- aktualisierte Datenbank vollständig wird).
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
('moderate.chat', 'moderation', 'Chat-Sperre verhängen', 'Darf Chat-Sperren (kein Shoutbox-Schreiben) verhängen.'),
('moderate.delete', 'moderation', 'Beiträge löschen', 'Darf fremde Beiträge und Nachrichten löschen.'),
('wall_delete_other', 'moderation', 'Fremde Wall-Beiträge löschen', 'Darf Wall-Beiträge anderer Mitglieder löschen.'),
('wall_comment_delete', 'moderation', 'Fremde Wall-Kommentare löschen', 'Darf Kommentare anderer Mitglieder löschen.'),
('shoutbox_delete_other', 'moderation', 'Fremde Shoutbox-Einträge löschen', 'Darf Shoutbox-Einträge anderer löschen.'),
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
('shoutbox_post', 'inhalte', 'Shoutbox schreiben', 'Darf in die Shoutbox schreiben.'),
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
('chat_gruppen', 'community', 'Gruppen-Chats erstellen', 'Darf Gruppen-Chats erstellen.'),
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

-- v7.3: Version setzen (setzt kein Demo zurück, ändert keine Daten).
-- HINWEIS: Kein Löschen von Live-Daten hier: Der doppelte Links-Seed
-- („Bots & Automatisierung" → github.com/rusher2510, doppelt zu „GitHub")
-- wurde nur in database.sql für Neuinstallationen entfernt. Auf der
-- Live-Seite bleibt der doppelte Eintrag stehen, bis Florian ihn im
-- Admin (Inhalte → Links) selbst löscht.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.3.1')
  ON DUPLICATE KEY UPDATE `value` = '7.3.1';

-- v7.3.1: Changelog-Eintrag (nur anlegen, wenn die Version noch fehlt).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.3.1 — Hotfix: fehlgeschlagenes Update repariert', 'Hotfix für das abgebrochene Update v7.2 → v7.3: Die Benachrichtigungs-Typen poll, competition, badge, wheel, streak und group_message aus v7.2 wurden in der v7.3-Migration versehentlich gestrichen — mit vorhandenen Badge-/Streak-/Glücksrad-Benachrichtigungen brach die Migration mit Warning 1265 ab und die Datenbank blieb halb aktualisiert. v7.3.1 stellt alle Typen wieder her, vervollständigt halb aktualisierte Datenbanken und zeigt nach einer fehlgeschlagenen Migration nicht mehr fälschlich die neue Version an.', '7.3.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.3.1');
