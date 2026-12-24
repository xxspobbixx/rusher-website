-- v8.4.0 -> v8.6.0 Direkt-Migration (enthaelt v8.5.0 Startseite + v8.6.0 Punkte-Shop). Idempotent, Version zuletzt.
-- v8.4.0 -> v8.5.0 Startseiten-Redesign (Status-Karten Minecraft/
-- Discord, Hero, Twitch-Live-Banner, Wall-Vorschau nur fuer
-- Mitglieder, Projekte/Artikel, Event-Countdown, Community-
-- Zahlen + Top 5, Level/XP/Quests). Kein Schema-Wechsel
-- (128 Tabellen), idempotent, Version zuletzt.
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
