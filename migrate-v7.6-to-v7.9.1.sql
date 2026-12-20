-- rusher-website v7.9.1 — Direkt-Update von v7.6: erst v7.9 (Store/Menü-Manager), dann Hotfix Mobiles Menü.

-- rusher-website v7.9 — Migration von v7.6 auf v7.9
-- Neu: (1) Mobiles Menü als kompaktes Overlay mit Suche,
-- Schnellzugriffen und Icon-Kacheln (kein endloses Scrollen).
-- (2) Store / Downloads (store.php): APKs, ZIP-Archive und andere
-- Dateien wie in einem App-Store teilen (Admin → Community → Store),
-- bestehende APK-Downloads werden übernommen. (3) Menü-Manager
-- (Admin → Community → Menü-Manager): Sichtbarkeit für Gäste /
-- Mitglieder / Admins, deaktivieren, Reihenfolge, eigene Punkte.
-- (4) Nach dem Mitglieder-Login geht es standardmäßig auf die Wall.
--
-- Idempotent: mehrfaches Importieren ist ungefährlich, halb
-- aktualisierte Datenbanken werden vervollständigt. 4 neue Tabellen
-- (110 -> 114), keine ENUM-Verkürzungen. Auch per Update-Manager
-- (ein Klick) oder install/?repair=1 ausführbar. Eigene
-- includes/config.php NICHT überschreiben, Demo-Inhalte beim
-- Update NICHT anhaken.

-- Direkt-Update von v7.6/v7.7: v7.8-Spalte + v7.7-Captcha-
-- Einstellungen nachziehen (idempotent, Standard Mathe-Aufgabe).
ALTER TABLE wall_posts ADD COLUMN IF NOT EXISTS is_pinned TINYINT(1) NOT NULL DEFAULT 0 AFTER anonymous;
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('captcha_provider', 'math'),
  ('captcha_recaptcha_site_key', ''),
  ('captcha_recaptcha_secret_key', ''),
  ('captcha_hcaptcha_site_key', ''),
  ('captcha_hcaptcha_secret_key', ''),
  ('captcha_turnstile_site_key', ''),
  ('captcha_turnstile_secret_key', '');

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
  ('shoutbox', 'Shoutbox', 'shoutbox.php', '»', 'community', 40, 'members', 1, 0, 0),
  ('freunde', 'Freunde', 'freunde.php', '🤝', 'community', 50, 'members', 1, 0, 0),
  ('squad', 'Squad', 'squad.php', '⬢', 'community', 60, 'members', 1, 0, 0),
  ('squad-suche', 'Squad-Suche', 'squad-suche.php', '🔎', 'community', 70, 'members', 1, 0, 0),
  ('squads', 'Squads', 'squads.php', '🛡️', 'community', 80, 'members', 1, 0, 0),
  ('nachrichten', 'Nachrichten', 'nachrichten.php', '✉️', 'community', 90, 'members', 1, 0, 0),
  ('neuigkeiten', 'Was ist neu', 'neuigkeiten.php', '🆕', 'community', 100, 'members', 1, 0, 0),
  ('punkte', 'Top-Punkte', 'punkte.php', '★', 'community', 110, 'members', 1, 0, 0),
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
  ('nachrichten-konto', 'Nachrichten', 'nachrichten.php', '✉️', 'mein-bereich', 30, 'members', 1, 0, 0),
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
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.9')
  ON DUPLICATE KEY UPDATE `value` = '7.9';

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.9.1 — Hotfix: Mobiles Menü repariert', 'Das mobile Menü-Overlay war kaputt: Es lag im Kopfbereich, dessen Weichzeichner-Effekt das Overlay auf Header-Höhe begrenzt hat — der Rest lag transparent über der Seite, Kacheln waren abgeschnitten und das Banner schien durch. Das Menü ist jetzt ein echtes Vollbild-Overlay mit deckendem Hintergrund, eigener Scrollfläche und Scroll-Sperre für die Seite dahinter. Keine neuen Tabellen, keine Einstellungen geändert.', '7.9.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.9.1');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.9.1')
  ON DUPLICATE KEY UPDATE `value` = '7.9.1';
