-- v10.2.0 -> v10.2.1 (KUMULATIV / Reparatur): Logo-Klick plus alle
-- Schema- und Seed-Aenderungen aus v10.1.0 und v10.2.0.
-- Damit heilt diese eine Datei auch einen halb aktualisierten Stand
-- (Dateien v10.2.x, Datenbank noch v10.0.0, fehlende v10.1-Tabellen)
-- und einen direkten Sprung v10.0.0 -> v10.2.1. Alle Anweisungen sind
-- idempotent (IF NOT EXISTS / NOT EXISTS / INSERT IGNORE); vorhandene
-- Admin-Anpassungen an Shop-Items und Notify-Owner bleiben erhalten.
-- site_version wird erst ganz am Ende auf 10.2.1 gesetzt.

-- ===== Teil 1: v10.0.0 -> v10.1.0 =====
-- v10.0.0 -> v10.1.0: Ausfuehrliche Profil-Einstellungen.
-- Idempotent, Version zuletzt. Mitglied-Inhalte bleiben hinter Login.
CREATE TABLE IF NOT EXISTS member_settings (member_id INT UNSIGNED PRIMARY KEY, settings_json LONGTEXT NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS member_profile_details (member_id INT UNSIGNED PRIMARY KEY, location VARCHAR(120) NOT NULL DEFAULT '', website_url VARCHAR(500) NOT NULL DEFAULT '', birthday DATE NULL, gender VARCHAR(60) NOT NULL DEFAULT '', pronouns VARCHAR(60) NOT NULL DEFAULT '', interests VARCHAR(500) NOT NULL DEFAULT '', platforms VARCHAR(255) NOT NULL DEFAULT '', kick_url VARCHAR(500) NOT NULL DEFAULT '', updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS member_mutes (muter_id INT UNSIGNED NOT NULL, muted_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(muter_id,muted_id), INDEX idx_muted(muted_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS member_tag_reviews (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, actor_id INT UNSIGNED NOT NULL, kind ENUM('tag','mention') NOT NULL, context VARCHAR(80) NOT NULL DEFAULT '', related_id INT UNSIGNED NOT NULL DEFAULT 0, excerpt VARCHAR(255) NOT NULL DEFAULT '', status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, decided_at DATETIME NULL, INDEX idx_tag_member(member_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS member_username_history (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, old_username VARCHAR(20) NOT NULL, new_username VARCHAR(20) NOT NULL, changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_username_member(member_id,changed_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE member_notify_prefs ADD COLUMN IF NOT EXISTS email_enabled TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE member_notify_prefs ADD COLUMN IF NOT EXISTS push_enabled TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE wall_posts ADD COLUMN IF NOT EXISTS audience ENUM('members','friends','only_me') NOT NULL DEFAULT 'members';
ALTER TABLE members MODIFY status ENUM('active','banned','deactivated') NOT NULL DEFAULT 'active';
INSERT INTO menu_items (item_key,label,url,icon,menu_group,visibility,sort_order,enabled)
SELECT 'einstellungen','Einstellungen','einstellungen.php','⚙️','mein-bereich','members',91,1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE item_key='einstellungen');
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review','chat_mention','moderation_warning','shop_gift','gallery_like','gallery_comment','forum_mention','forum_group_mention','group_invite','group_request','group_post','group_comment','group_role','follow','story_reaction','system') NOT NULL DEFAULT 'wall_like';
ALTER TABLE notifications ADD COLUMN IF NOT EXISTS bell_visible TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE notifications ADD COLUMN IF NOT EXISTS email_dispatched_at DATETIME NULL DEFAULT NULL;
ALTER TABLE notifications ADD COLUMN IF NOT EXISTS push_dispatched_at DATETIME NULL DEFAULT NULL;
ALTER TABLE notifications ADD COLUMN IF NOT EXISTS email_wanted TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE notifications ADD COLUMN IF NOT EXISTS push_wanted TINYINT(1) NOT NULL DEFAULT 0;
INSERT IGNORE INTO settings (`key`,`value`) VALUES ('notify_email_owner','plugin_if_active'),('notify_push_owner','plugin_if_active');
INSERT INTO changelog (title,`text`,version,`public`,created_at)
SELECT 'v10.1.0 — Ausfuehrliche Profil-Einstellungen','Neues Einstellungszentrum mit Profilfeldern, verbundenen Konten, granularer Privatsphaere, Blockieren/Stummschalten, Markierungspruefung, Benachrichtigungen pro Typ und Kanal, Sicherheit, Darstellung, Medien, Beitrags-Standards, Datenexport, Deaktivierung und Konto-Anonymisierung. 162 Tabellen.','10.1.0',1,NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.1.0');

-- ===== Teil 2: v10.1.0 -> v10.2.0 =====
-- v10.1.0 -> v10.2.0: Punkte-Shop Ausbau, Gutscheine, Angebote, Gluecksrad-Preise.
-- Idempotent, Version zuletzt. Bestehendes Inventar bleibt kompatibel.
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS stock_total INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS stock_sold INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS animated TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE shop_items ADD COLUMN IF NOT EXISTS starts_at DATETIME NULL DEFAULT NULL;
CREATE TABLE IF NOT EXISTS shop_vouchers (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) NOT NULL UNIQUE, discount_type ENUM('percent','fixed') NOT NULL DEFAULT 'percent', discount_value INT UNSIGNED NOT NULL DEFAULT 10, min_points INT UNSIGNED NOT NULL DEFAULT 0, category VARCHAR(40) NOT NULL DEFAULT '', max_uses INT UNSIGNED NOT NULL DEFAULT 0, max_per_user INT UNSIGNED NOT NULL DEFAULT 1, used_count INT UNSIGNED NOT NULL DEFAULT 0, expires_at DATETIME NULL DEFAULT NULL, active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_voucher_active(active,expires_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS shop_voucher_redemptions (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, voucher_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, shop_item_id INT UNSIGNED NULL DEFAULT NULL, discount_points INT UNSIGNED NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_redeem_member(voucher_id,member_id), INDEX idx_redeem_created(created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS shop_offers (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, label VARCHAR(100) NOT NULL DEFAULT '', scope_type ENUM('item','category','collection','bundle') NOT NULL DEFAULT 'category', scope_value VARCHAR(80) NOT NULL DEFAULT '', percent INT UNSIGNED NOT NULL DEFAULT 10, starts_at DATETIME NULL DEFAULT NULL, ends_at DATETIME NULL DEFAULT NULL, active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_offer_active(active,starts_at,ends_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS wheel_prize_pool (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, segment_index INT NOT NULL DEFAULT -1, label VARCHAR(80) NOT NULL DEFAULT '', icon VARCHAR(16) NOT NULL DEFAULT '', color VARCHAR(20) NOT NULL DEFAULT '#7C3AED', kind ENUM('points','item','random_item','secret','voucher') NOT NULL DEFAULT 'points', points INT UNSIGNED NOT NULL DEFAULT 0, shop_item_id INT UNSIGNED NULL DEFAULT NULL, rarity VARCHAR(20) NOT NULL DEFAULT '', weight INT UNSIGNED NOT NULL DEFAULT 1, fallback_points INT UNSIGNED NOT NULL DEFAULT 25, voucher_percent INT UNSIGNED NOT NULL DEFAULT 0, voucher_fixed INT UNSIGNED NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_wheel_segment(segment_index,active)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS wheel_prize_history (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, segment_index INT NOT NULL DEFAULT 0, prize_kind VARCHAR(30) NOT NULL DEFAULT 'points', prize_label VARCHAR(160) NOT NULL DEFAULT '', points INT UNSIGNED NOT NULL DEFAULT 0, shop_item_id INT UNSIGNED NULL DEFAULT NULL, voucher_code VARCHAR(40) NOT NULL DEFAULT '', is_secret TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_wheel_hist_member(member_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE wheel_spins ADD COLUMN IF NOT EXISTS segment_index INT NULL DEFAULT NULL;
ALTER TABLE wheel_spins ADD COLUMN IF NOT EXISTS prize_kind VARCHAR(30) NOT NULL DEFAULT 'points';
ALTER TABLE wheel_spins ADD COLUMN IF NOT EXISTS shop_item_id INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE wheel_spins ADD COLUMN IF NOT EXISTS voucher_code VARCHAR(40) NOT NULL DEFAULT '';
ALTER TABLE wheel_spins ADD COLUMN IF NOT EXISTS prize_label VARCHAR(160) NOT NULL DEFAULT '';
INSERT IGNORE INTO shop_items (slug,name,`type`,price,`value`,description,season,rarity,category,bundle_items,icon,collection,limited_until,featured,animated,stock_total,stock_sold) VALUES
('deko-silvester-funken','Silvester-Funkenkranz','avatar_decoration',900,'silvester-funken','Animierte Funken rund um deinen Avatar.','Silvester','epic','profil','','🎆','silvester','2027-01-15 23:59:59',1,1,100,0),
('deko-valentin-herzen','Valentin-Herzschwarm','avatar_decoration',850,'valentin-herzen','Schwebende Herzen als Avatar-Dekoration.','Valentin','epic','profil','','💘','valentin','2027-02-14 23:59:59',1,1,120,0),
('deko-ostern-eier','Oster-Eierkranz','avatar_decoration',700,'ostern-eier','Bunte Ostereier tanzen um deinen Avatar.','Ostern','rare','profil','','🥚','ostern','2027-04-05 23:59:59',0,1,150,0),
('deko-sommer-sonne','Sommer-Sonnenring','avatar_decoration',750,'sommer-sonne','Strahlender Sonnenring mit Wellen.','Sommer','rare','profil','','☀️','sommer','2027-08-31 23:59:59',0,1,150,0),
('deko-halloween-fledermaus','Halloween-Fledermäuse','avatar_decoration',950,'halloween-fledermaus','Fledermäuse kreisen um deinen Avatar.','Halloween','epic','profil','','🦇','halloween','2027-10-31 23:59:59',1,1,80,0),
('deko-cyber-orbit','Cyber-Orbit','avatar_decoration',1400,'cyber-orbit','Rotierender Cyber-Ring mit Satelliten.','','legendary','profil','','🛰️','gaming',NULL,1,1,50,0),
('deko-kristall-krone','Kristallkrone','avatar_decoration',1600,'kristall-krone','Funkelnde Kristallkrone über dem Avatar.','','legendary','profil','','👑','galaxie',NULL,1,1,40,0),
('deko-regenbogen-schweif','Regenbogen-Schweif','avatar_decoration',1100,'regenbogen-schweif','Animierter Regenbogen um deinen Avatar.','','epic','profil','','🌈','neon',NULL,0,1,NULL,0),
('overlay-silvester-feuerwerk','Feuerwerk-Profil','profile_overlay',1200,'silvester-feuerwerk','Feuerwerk über deiner Profilkarte.','Silvester','epic','profil','','🎇','silvester','2027-01-15 23:59:59',1,1,100,0),
('overlay-valentin-regen','Herzregen-Profil','profile_overlay',1100,'valentin-regen','Herzen regnen über dein Profil.','Valentin','epic','profil','','💖','valentin','2027-02-14 23:59:59',1,1,120,0),
('overlay-ostern-blueten','Osterblüten-Profil','profile_overlay',900,'ostern-blueten','Blüten und Eier auf deiner Profilkarte.','Ostern','rare','profil','','🌸','ostern','2027-04-05 23:59:59',0,1,150,0),
('overlay-sommer-wellen','Sommerwellen-Profil','profile_overlay',950,'sommer-wellen','Animierte Wellen und Sonne im Profil.','Sommer','rare','profil','','🌊','sommer','2027-08-31 23:59:59',0,1,150,0),
('overlay-halloween-nebel','Halloween-Nebel','profile_overlay',1250,'halloween-nebel','Nebel, Kürbisse und Fledermäuse.','Halloween','epic','profil','','🎃','halloween','2027-10-31 23:59:59',1,1,80,0),
('overlay-galaxie-nebel','Galaxie-Nebel','profile_overlay',1800,'galaxie-nebel','Tiefer Galaxie-Nebel mit Sternen.','','legendary','profil','','🌌','galaxie',NULL,1,1,40,0),
('overlay-neon-puls','Neon-Puls','profile_overlay',1300,'neon-puls','Pulsierendes Neon-Gitter im Profil.','','epic','profil','','💜','neon',NULL,0,1,NULL,0),
('effekt-konfetti-explosion','Konfetti-Explosion','profile_effect',1000,'konfetti-explosion','Konfetti-Partikel auf dem Profil.','','rare','profil','','🎉','gaming',NULL,0,1,NULL,0),
('schild-silvester','Silvester-Namensschild','nameplate',800,'silvester','Gold-Schwarz mit Funken.','Silvester','epic','profil','','🎆','silvester','2027-01-15 23:59:59',0,1,100,0),
('schild-valentin','Valentin-Namensschild','nameplate',800,'valentin','Rosa Herz-Verlauf hinter deinem Namen.','Valentin','epic','profil','','💘','valentin','2027-02-14 23:59:59',0,1,120,0),
('schild-ostern','Oster-Namensschild','nameplate',650,'ostern','Frühlingsfarben hinter deinem Namen.','Ostern','rare','profil','','🐰','ostern','2027-04-05 23:59:59',0,1,150,0),
('schild-sommer','Sommer-Namensschild','nameplate',650,'sommer','Sonne und Meer hinter deinem Namen.','Sommer','rare','profil','','🏖️','sommer','2027-08-31 23:59:59',0,1,150,0),
('schild-halloween','Halloween-Namensschild','nameplate',850,'halloween','Orange-Schwarz mit Grusel-Glow.','Halloween','epic','profil','','🎃','halloween','2027-10-31 23:59:59',0,1,80,0),
('schild-diamant','Diamant-Namensschild','nameplate',2000,'diamant','Legendäres Diamant-Schild mit Glanz.','','legendary','profil','','💎','galaxie',NULL,1,1,30,0),
('rahmen-regenbogen-rotate','Regenbogen-Rahmen','anim_frame',1000,'regenbogen-rotate','Rotierender Regenbogen-Rahmen.','','epic','rahmen','','🌈','neon',NULL,0,1,NULL,0),
('rahmen-eis-puls','Eis-Puls-Rahmen','anim_frame',900,'eis-puls','Pulsierender Eis-Rahmen.','Winter','rare','rahmen','','❄️','weihnachten','2027-01-31 23:59:59',0,1,100,0),
('rahmen-lava','Lava-Rahmen','anim_frame',1200,'lava','Glühender Lava-Rahmen.','','epic','rahmen','','🌋','gaming',NULL,0,1,NULL,0),
('rahmen-galaxie-spin','Galaxie-Spin-Rahmen','anim_frame',1700,'galaxie-spin','Drehender Galaxie-Rahmen.','','legendary','rahmen','','🪐','galaxie',NULL,1,1,40,0),
('chat-silvester','Silvester-Chatbubble','chat_bubble',600,'silvester','Funken-Bubble für deine Chatnachrichten.','Silvester','rare','profil','','🎆','silvester','2027-01-15 23:59:59',0,1,100,0),
('chat-herz','Herz-Chatbubble','chat_bubble',600,'herz','Rosa Herz-Bubble im Chat.','Valentin','rare','profil','','💗','valentin','2027-02-14 23:59:59',0,1,120,0),
('chat-neon-glow','Neon-Glow-Chatbubble','chat_bubble',800,'neon-glow','Leuchtende Neon-Bubble.','','epic','profil','','💜','neon',NULL,0,1,NULL,0),
('chat-pixel','Pixel-Chatbubble','chat_bubble',700,'pixel','Retro-Pixel-Bubble.','','rare','profil','','👾','gaming',NULL,0,1,NULL,0),
('wall-silvester','Silvester-Wallrahmen','wall_frame',700,'silvester','Funkenrahmen für deine Wall-Beiträge.','Silvester','rare','profil','','🎇','silvester','2027-01-15 23:59:59',0,1,100,0),
('wall-herz','Herz-Wallrahmen','wall_frame',700,'herz','Herzrahmen für deine Wall-Beiträge.','Valentin','rare','profil','','💖','valentin','2027-02-14 23:59:59',0,1,120,0),
('wall-neon-puls','Neon-Puls-Wallrahmen','wall_frame',900,'neon-puls','Pulsierender Neonrahmen an der Wall.','','epic','profil','','✨','neon',NULL,0,1,NULL,0),
('wall-galaxie','Galaxie-Wallrahmen','wall_frame',1400,'galaxie','Galaxie-Rahmen für Wall-Beiträge.','','legendary','profil','','🌌','galaxie',NULL,1,1,40,0),
('bundle-silvester-2027','Silvester-Bundle 2027','bundle',2400,'bundle','Dekoration, Profil-Feuerwerk, Namensschild, Chat- und Wallrahmen.','Silvester','legendary','bundles','deko-silvester-funken,overlay-silvester-feuerwerk,schild-silvester,chat-silvester,wall-silvester','🎆','silvester','2027-01-15 23:59:59',1,1,60,0),
('bundle-valentin-2027','Valentin-Bundle 2027','bundle',2300,'bundle','Herz-Dekoration, Herzregen, Namensschild, Chat- und Wallrahmen.','Valentin','legendary','bundles','deko-valentin-herzen,overlay-valentin-regen,schild-valentin,chat-herz,wall-herz','💘','valentin','2027-02-14 23:59:59',1,1,60,0);
INSERT INTO wheel_prize_pool (segment_index,label,icon,color,kind,points,rarity,weight,fallback_points,active)
SELECT * FROM (SELECT 0 AS segment_index,'5 Punkte' AS label,'🪙' AS icon,'#2563eb' AS color,'points' AS kind,5 AS points,'' AS rarity,30 AS weight,5 AS fallback_points,1 AS active UNION ALL SELECT 1,'Shop-Item','🎁','#7C3AED','random_item',0,'rare',18,40,1 UNION ALL SELECT 2,'10 Punkte','🪙','#06b6d4','points',10,'',22,10,1 UNION ALL SELECT 3,'Secret Geschenk','🎁','#ec4899','secret',0,'',8,50,1 UNION ALL SELECT 4,'25 Punkte','💰','#22c55e','points',25,'',14,25,1 UNION ALL SELECT 5,'Limitiertes Item','✨','#a855f7','random_item',0,'epic',5,100,1 UNION ALL SELECT 6,'50 Punkte','💎','#f59e0b','points',50,'',7,50,1 UNION ALL SELECT 7,'JACKPOT 250','🏆','#dc2626','points',250,'',2,250,1) seed
WHERE NOT EXISTS (SELECT 1 FROM wheel_prize_pool WHERE segment_index>=0);
INSERT INTO wheel_prize_pool (segment_index,label,icon,color,kind,points,rarity,weight,fallback_points,voucher_percent,voucher_fixed,active)
SELECT * FROM (SELECT -1 AS segment_index,'Secret: 75 Punkte' AS label,'🪙' AS icon,'#ec4899' AS color,'points' AS kind,75 AS points,'' AS rarity,30 AS weight,75 AS fallback_points,0 AS voucher_percent,0 AS voucher_fixed,1 AS active UNION ALL SELECT -1,'Secret: Animiertes Item','✨','#a855f7','random_item',0,'epic',25,100,0,0,1 UNION ALL SELECT -1,'Secret: 15% Gutschein','🎟️','#06b6d4','voucher',0,'',25,50,15,0,1 UNION ALL SELECT -1,'Secret: 100 Punkte Gutschein','🎟️','#22c55e','voucher',0,'',12,50,0,100,1 UNION ALL SELECT -1,'Secret: Legendäres Item','👑','#f59e0b','random_item',0,'legendary',8,200,0,0,1) seed
WHERE NOT EXISTS (SELECT 1 FROM wheel_prize_pool WHERE segment_index=-1);
INSERT INTO shop_offers (label,scope_type,scope_value,percent,starts_at,ends_at,active)
SELECT 'Silvester-Sale','collection','silvester',20,NOW(),DATE_ADD(NOW(),INTERVAL 30 DAY),1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM shop_offers WHERE label='Silvester-Sale');
INSERT INTO shop_vouchers (code,discount_type,discount_value,min_points,category,max_uses,max_per_user,expires_at,active)
SELECT 'WILLKOMMEN10','percent',10,100,'',0,1,DATE_ADD(NOW(),INTERVAL 90 DAY),1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM shop_vouchers WHERE code='WILLKOMMEN10');
INSERT INTO changelog (title,`text`,version,`public`,created_at)
SELECT 'v10.2.0 — Punkte-Shop Ausbau + Glücksrad-Preise','36 neue animierte/limitierte Shop-Items mit Bestand und Countdown, Gutscheine, Sonderangebote/Sale-Badges, Bundle-Rabatte und neues SVG-Glücksrad mit Punkte-, Item- und Secret-Geschenk-Segmenten. 167 Tabellen.','10.2.0',1,NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.2.0');

-- ===== Teil 3: v10.2.0 -> v10.2.1 =====
INSERT INTO changelog (title,`text`,version,`public`,created_at)
SELECT 'v10.2.1 — Logo-Klick zur Wall','Eingeloggte Mitglieder kommen per Logo-Klick oben links direkt zur Wall, Gaeste weiterhin zur Startseite. 167 Tabellen.','10.2.1',1,NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.2.1');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.2.1') ON DUPLICATE KEY UPDATE `value`='10.2.1';
