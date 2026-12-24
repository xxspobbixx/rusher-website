-- v9.0.0 -> v9.1.0: Galerie-Viewer/Kommentare repariert (Kommentar-Likes)
-- + Forum-Ausbau (Archiv/Sperre/Verschieben/Gelöst/Tags/Soft-Delete/
-- Hervorheben/Lesezeichen/Reaktionen). Idempotent, Version zuletzt.
CREATE TABLE IF NOT EXISTS gallery_comment_likes (
  comment_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (comment_id, member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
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
SELECT 'v9.1.0 — Galerie-Viewer repariert & Forum groß ausgebaut', 'Galerie: Foto-Viewer mit großen Pfeilen, Zähler, Thumbnail-Leiste, Wischen, Tastatur und Deep-Link; Kommentar-Panel mit Schreiben ohne Neuladen, Kommentar-Likes, Löschen und Melden; Album-Kommentare auf der Album-Seite. Forum: Themen schließen/wieder öffnen, archivieren (nur lesen), sperren, anpinnen, hervorheben, in andere Kategorie verschieben, Titel/Tags bearbeiten, als gelöst markieren (Beste Antwort setzt Gelöst), Themen und Beiträge soft-löschen und wiederherstellen. Mitglieder: Thema beobachten, Lesezeichen, Zitat-Antwort, Emoji-Reaktionen ohne Neuladen, eigene Beiträge bearbeiten, Melden. Kategorie-Karten mit letztem Beitrag und Ungelesen-Zähler, Suche mit Filtern (Gelöst/Archiviert/Tags/Kategorie). Alle Moderations-Aktionen mit Berechtigungsprüfung, Audit-Log und Benachrichtigung an Autor und Beobachter.', '9.1.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.1.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.1.0')
  ON DUPLICATE KEY UPDATE `value` = '9.1.0';
