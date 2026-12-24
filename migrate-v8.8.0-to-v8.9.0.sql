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
