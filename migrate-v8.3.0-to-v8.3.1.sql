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
