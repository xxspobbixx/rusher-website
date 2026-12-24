-- v8.7.0 -> v8.8.0: Punkte-Shop wie Discords Profil-Shop — Tabs/
-- Kollektionen, Featured + Countdown, Avatar-Dekorationen, Profil-
-- Overlays, Namensschilder, Wunschliste, limitierte Items.
-- Idempotent: ADD COLUMN IF NOT EXISTS, CREATE TABLE IF NOT EXISTS,
-- INSERT IGNORE (slug UNIQUE), Version zuletzt.
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS collection VARCHAR(50) NOT NULL DEFAULT '' AFTER icon;
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS limited_until DATETIME NULL DEFAULT NULL AFTER collection;
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS featured TINYINT(1) NOT NULL DEFAULT 0 AFTER limited_until;
ALTER TABLE shop_items MODIFY `type` ENUM('name_color','title','frame','glow','freezer','background','animated_color','chat_effect','booster','custom_title','badge','emoji_pack','bundle','profile_bg','banner_effect','anim_frame','name_effect','profile_theme','chat_bubble','wall_frame','badge_slot','profile_effect','avatar_decoration','profile_overlay','nameplate') NOT NULL;

CREATE TABLE IF NOT EXISTS shop_wishlist (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  item_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_member_item (member_id, item_id),
  INDEX idx_member (member_id),
  INDEX idx_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO shop_items (slug, name, `type`, price, `value`, description, season, rarity, category, bundle_items, icon, collection, featured, limited_until) VALUES
('deko-schnee-ring','Avatar-Dekoration Schnee-Ring','avatar_decoration',600,'schnee-ring','Funkelnder Schneering um dein Profilbild.','Weihnachten','rare','profil','','❄️','weihnachten',0,'2027-01-06 23:59:59'),
('deko-tannen-kranz','Avatar-Dekoration Tannen-Kranz','avatar_decoration',800,'tannen-kranz','Grüner Tannenkranz mit Lichtern ums Profilbild.','Weihnachten','epic','profil','','🎄','weihnachten',0,'2027-01-06 23:59:59'),
('deko-rentier-ohren','Avatar-Dekoration Rentier-Ohren','avatar_decoration',700,'rentier-ohren','Süße Rentier-Ohren über deinem Avatar.','Weihnachten','epic','profil','','🦌','weihnachten',0,'2027-01-06 23:59:59'),
('deko-eis-kristalle','Avatar-Dekoration Eis-Kristalle','avatar_decoration',1100,'eis-kristalle','Eisblaue Kristalle kreisen um dein Profilbild.','Weihnachten','legendary','profil','','💎','weihnachten',1,'2027-01-06 23:59:59'),
('deko-stern-orbit','Avatar-Dekoration Sternen-Orbit','avatar_decoration',900,'stern-orbit','Sterne umkreisen dein Profilbild.','','epic','profil','','⭐','galaxie',0,NULL),
('deko-galaxie-ring','Avatar-Dekoration Galaxie-Ring','avatar_decoration',1300,'galaxie-ring','Violetter Galaxie-Nebel als Ring um deinen Avatar.','','legendary','profil','','🪐','galaxie',1,NULL),
('deko-herz-orbit','Avatar-Dekoration Herz-Orbit','avatar_decoration',750,'herz-orbit','Herzen schweben um dein Profilbild.','','rare','profil','','💖','galaxie',0,'2027-02-14 23:59:59'),
('deko-neon-fluegel','Avatar-Dekoration Neon-Flügel','avatar_decoration',1200,'neon-fluegel','Leuchtende Neon-Flügel an deinem Avatar.','','legendary','profil','','🪽','neon',1,NULL),
('deko-flammen-ring','Avatar-Dekoration Flammen-Ring','avatar_decoration',950,'flammen-ring','Flammen lodern um dein Profilbild.','','epic','profil','','🔥','neon',0,NULL),
('deko-blatt-kranz','Avatar-Dekoration Blatt-Kranz','avatar_decoration',550,'blatt-kranz','Frischer Blätterkranz um deinen Avatar.','','rare','profil','','🌿','natur',0,NULL),
('deko-regenbogen-ring','Avatar-Dekoration Regenbogen-Ring','avatar_decoration',850,'regenbogen-ring','Bunter Regenbogen-Ring ums Profilbild.','','epic','profil','','🌈','natur',0,NULL),
('deko-pixel-krone','Avatar-Dekoration Pixel-Krone','avatar_decoration',1000,'pixel-krone','Retro-Pixel-Krone über deinem Avatar.','','epic','profil','','👑','gaming',1,NULL),
('deko-katzen-ohren','Avatar-Dekoration Katzen-Ohren','avatar_decoration',650,'katzen-ohren','Katzen-Ohren für deinen Avatar.','','rare','profil','','🐱','gaming',0,NULL),
('overlay-schnee-fall','Profil-Effekt Schneefall','profile_overlay',700,'schnee-fall','Sanfter Schneefall über deiner Profilkarte.','Weihnachten','epic','profil','','🌨️','weihnachten',0,'2027-01-06 23:59:59'),
('overlay-aurora','Profil-Effekt Aurora','profile_overlay',1400,'aurora','Nordlicht-Schimmer über deinem Profil.','','legendary','profil','','🌌','galaxie',1,NULL),
('overlay-stern-regen','Profil-Effekt Sternenregen','profile_overlay',800,'stern-regen','Sternenregen auf deiner Profilkarte.','','epic','profil','','🌠','galaxie',0,NULL),
('overlay-neon-gitter','Profil-Effekt Neon-Gitter','profile_overlay',900,'neon-gitter','Retro-Neon-Gitter über deinem Profil.','','epic','profil','','🟪','neon',0,NULL),
('overlay-blatt-fall','Profil-Effekt Blätterfall','profile_overlay',600,'blatt-fall','Blätter fallen über deine Profilkarte.','','rare','profil','','🍃','natur',0,NULL),
('overlay-pixel-regen','Profil-Effekt Pixel-Regen','profile_overlay',850,'pixel-regen','Pixel regnen über dein Profil.','','epic','profil','','👾','gaming',0,NULL),
('overlay-konfetti','Profil-Effekt Konfetti','profile_overlay',650,'konfetti','Konfetti-Regen auf deiner Profilkarte.','','rare','profil','','🎉','gaming',0,'2027-01-15 23:59:59'),
('namensschild-weihnacht','Namensschild Weihnachten','nameplate',500,'weihnacht','Rot-grünes Namensschild mit Schnee.','Weihnachten','rare','profil','','🎅','weihnachten',0,'2027-01-06 23:59:59'),
('namensschild-eis','Namensschild Eis','nameplate',700,'eis','Eisblaues, frostiges Namensschild.','Weihnachten','epic','profil','','🧊','weihnachten',0,'2027-01-06 23:59:59'),
('namensschild-galaxie','Namensschild Galaxie','nameplate',800,'galaxie','Tiefes Galaxie-Namensschild mit Sternen.','','epic','profil','','🌌','galaxie',0,NULL),
('namensschild-neon','Namensschild Neon','nameplate',650,'neon','Leuchtendes Neon-Namensschild.','','rare','profil','','💜','neon',0,NULL),
('namensschild-natur','Namensschild Natur','nameplate',450,'natur','Grünes Natur-Namensschild.','','common','profil','','🌱','natur',0,NULL),
('namensschild-gaming','Namensschild Gaming','nameplate',750,'gaming','Pixeliges Gaming-Namensschild.','','epic','profil','','🎮','gaming',0,NULL),
('namensschild-gold','Namensschild Gold','nameplate',1100,'gold','Edles goldenes Namensschild.','','legendary','profil','','🏆','galaxie',0,NULL),
('bundle-weihnachten-komplett','Bundle Weihnachten Komplett','bundle',1600,'bundle','Schnee-Ring + Schneefall + Weihnachts-Namensschild — 200 Punkte gespart!','Weihnachten','legendary','bundles','deko-schnee-ring,overlay-schnee-fall,namensschild-weihnacht','🎄','weihnachten',1,'2027-01-06 23:59:59'),
('bundle-galaxie-komplett','Bundle Galaxie Komplett','bundle',2600,'bundle','Galaxie-Ring + Aurora + Galaxie-Namensschild — 900 Punkte gespart!','','legendary','bundles','deko-galaxie-ring,overlay-aurora,namensschild-galaxie','🪐','galaxie',1,NULL),
('bundle-neon-komplett','Bundle Neon Komplett','bundle',2100,'bundle','Neon-Flügel + Neon-Gitter + Neon-Namensschild — 650 Punkte gespart!','','legendary','bundles','deko-neon-fluegel,overlay-neon-gitter,namensschild-neon','💜','neon',0,NULL),
('bundle-natur-komplett','Bundle Natur Komplett','bundle',1250,'bundle','Blatt-Kranz + Blätterfall + Natur-Namensschild — 350 Punkte gespart!','','epic','bundles','deko-blatt-kranz,overlay-blatt-fall,namensschild-natur','🌿','natur',0,NULL),
('bundle-gaming-komplett','Bundle Gaming Komplett','bundle',1950,'bundle','Pixel-Krone + Pixel-Regen + Gaming-Namensschild — 650 Punkte gespart!','','legendary','bundles','deko-pixel-krone,overlay-pixel-regen,namensschild-gaming','🎮','gaming',0,NULL);

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.8.0 — Punkte-Shop wie Discords Profil-Shop', 'Der Punkte-Shop sieht jetzt aus wie Discords Profil-Shop: Tabs Start, Avatar-Dekorationen, Profil-Effekte, Namensschilder, Bundles und Saison/Limitiert (die alten Kategorien Rahmen, Titel, Booster, Effekte und Profil bleiben erreichbar, alte Links funktionieren weiter). Oben ein Featured-Banner mit limitierten Items und Countdown, darunter Kollektions-Reihen Weihnachten, Galaxie, Neon, Natur und Gaming plus Neu und Beliebt. 32 neue Items: 13 Avatar-Dekorationen (Schnee-Ring, Tannen-Kranz, Rentier-Ohren, Sternen-Orbit, Galaxie-Ring, Neon-Flügel, Flammen-Ring, Blatt-Kranz, Pixel-Krone, Katzen-Ohren u. a.), 7 Profil-Effekte (Schneefall, Aurora, Sternenregen, Neon-Gitter, Blätterfall, Pixel-Regen, Konfetti), 7 Namensschilder und 5 Komplett-Bundles mit Rabatt. Neue Live-Vorschau: jedes Item vor dem Kauf an eigenem Avatar, Namen und Profilkarte anprobieren (klar als Vorschau markiert, mit Zurücksetzen), Wunschliste mit Herzen, limitierte Items mit Countdown — nach Ablauf nicht mehr kaufbar, bereits gekaufte bleiben nutzbar (Weihnachts-Items bis 06.01.2027). Angelegte Dekorationen, Effekte und Namensschilder sind im Profil, auf der Wall, im Chat und in der Mitgliederliste sichtbar, im Inventar nach Typ gruppiert an-/ablegbar. Admin → Punkte-Shop pflegt jetzt auch Kollektion, Limitiert-bis und Featured. Neue Tabelle shop_wishlist (130 Tabellen), Animationen dezent und reduced-motion-sicher.', '8.8.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.8.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.8.0')
  ON DUPLICATE KEY UPDATE `value` = '8.8.0';
