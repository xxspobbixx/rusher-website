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
