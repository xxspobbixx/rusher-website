-- v9.2.0 -> v9.2.1: Gruppen-Erwähnungen (@Mitglied nur Admin/Mod) +
-- Live-Test-Fixes (Umfrage, Moderations-UI, Markdown-Code, Entwürfe).
-- Idempotent, Version zuletzt.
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

-- Live-Test-Themen aufräumen: nur IDs 12/13 mit exaktem [TEST]-Titel.
UPDATE forum_topics SET is_archived = 1, deleted_at = NOW()
  WHERE id IN (12, 13) AND title LIKE '[TEST]%';

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.2.1 — Gruppen-Erwähnungen @Mitglied (nur Admin/Mod) + Forum-Fixes', 'Admins und Moderatoren können im Forum ganze Gruppen erwähnen (@Mitglied, @Team, @Admin, @Moderator, @VIP, @Alle) — alle Mitglieder der Gruppe bekommen eine Benachrichtigung, mit Autocomplete, Bestätigung bei vielen Empfängern, Rate-Limit und Audit-Log (Einstellungen in Admin → Forum). Normale Mitglieder lösen mit @Mitglied nichts aus. Dazu Fixes: Umfragen speichern zuverlässig (Antworten auch mit Komma, z. B. Ja, Nein) und lassen sich nachträglich anlegen, Moderations-Aktionen (Anpinnen, Archivieren, Verschieben, Zusammenführen, Abtrennen, Schließen, Löschen) sind als offene Moderations-Karte sichtbar, Markdown-Codeblöcke mit drei Backticks werden gerendert, Entwürfe stellen auch Präfix/Art/Tags/Umfrage wieder her.', '9.2.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.2.1');

-- Version setzen — bewusst als LETZTE Anweisung.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.2.1')
  ON DUPLICATE KEY UPDATE `value` = '9.2.1';
