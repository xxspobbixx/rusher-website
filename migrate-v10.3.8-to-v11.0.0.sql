-- rusher-website v10.3.8 -> v11.0.0 Tamagotchi-Haustiere + Haustier-Shop
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS custom_name VARCHAR(50) NOT NULL DEFAULT '' AFTER pet_id;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS hunger TINYINT UNSIGNED NOT NULL DEFAULT 80 AFTER xp;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS happiness TINYINT UNSIGNED NOT NULL DEFAULT 80 AFTER hunger;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS energy TINYINT UNSIGNED NOT NULL DEFAULT 80 AFTER happiness;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS cleanliness TINYINT UNSIGNED NOT NULL DEFAULT 80 AFTER energy;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS health TINYINT UNSIGNED NOT NULL DEFAULT 100 AFTER cleanliness;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS equipped_accessory VARCHAR(50) NOT NULL DEFAULT '' AFTER health;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS sleeping_until DATETIME NULL DEFAULT NULL AFTER equipped_accessory;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS last_care_at DATETIME NULL DEFAULT NULL AFTER sleeping_until;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS last_decay_at DATETIME NULL DEFAULT NULL AFTER last_care_at;
ALTER TABLE member_pets ADD COLUMN IF NOT EXISTS neglect_notified_at DATETIME NULL DEFAULT NULL AFTER last_decay_at;
CREATE TABLE IF NOT EXISTS pet_shop_items (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(50) NOT NULL UNIQUE, name VARCHAR(80) NOT NULL, category ENUM('futter','spielzeug','pflege','zubehoer') NOT NULL DEFAULT 'futter', emoji VARCHAR(10) NOT NULL DEFAULT '', price INT UNSIGNED NOT NULL DEFAULT 0, description VARCHAR(255) NOT NULL DEFAULT '', consumable TINYINT(1) NOT NULL DEFAULT 1, effect_hunger SMALLINT NOT NULL DEFAULT 0, effect_happiness SMALLINT NOT NULL DEFAULT 0, effect_energy SMALLINT NOT NULL DEFAULT 0, effect_cleanliness SMALLINT NOT NULL DEFAULT 0, effect_health SMALLINT NOT NULL DEFAULT 0, sort_order INT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS member_pet_inventory (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, item_id INT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL DEFAULT 0, UNIQUE KEY uk_member_pet_item (member_id, item_id), INDEX idx_member (member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pet_care_log (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, member_pet_id INT UNSIGNED NOT NULL, action VARCHAR(30) NOT NULL, detail VARCHAR(255) NOT NULL DEFAULT '', xp_gained INT NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_member (member_id, created_at), INDEX idx_pet_action (member_pet_id, action, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO pet_shop_items (slug,name,category,emoji,price,description,consumable,effect_hunger,effect_happiness,effect_energy,effect_cleanliness,effect_health,sort_order) VALUES
('trockenfutter','Trockenfutter','futter','🥣',10,'Solides Alltagsfutter. +30 Sättigung.',1,30,0,0,0,0,1),
('leckerli','Leckerli','futter','🍪',15,'Kleiner Snack zwischendurch. +12 Sättigung, +10 Glück.',1,12,10,0,0,0,2),
('obstsalat','Obstsalat','futter','🍎',20,'Frisch und gesund. +20 Sättigung, +5 Gesundheit.',1,20,0,0,0,5,3),
('fisch','Frischer Fisch','futter','🐟',25,'Ein Fest für Feinschmecker. +35 Sättigung.',1,35,5,0,0,0,4),
('festmahl','Festmahl','futter','🍖',45,'Das große Sonntagsessen. +65 Sättigung, +15 Glück.',1,65,15,0,0,0,5),
('ball','Spielball','spielzeug','⚽',30,'Zum Toben und Apportieren. Bleibt im Inventar.',0,-5,15,-8,0,0,1),
('kuscheltier','Kuscheltier','spielzeug','🧸',60,'Zum Kuscheln und Spielen. Bleibt im Inventar.',0,0,20,0,0,0,2),
('laserpointer','Laserpointer','spielzeug','🔴',80,'Der rote Punkt! +22 Glück, kostet Energie.',0,-5,22,-12,0,0,3),
('denkspiel','Denkspiel','spielzeug','🧩',120,'Für schlaue Köpfe. +25 Glück.',0,0,25,-5,0,0,4),
('shampoo','Tier-Shampoo','pflege','🧴',20,'Macht wieder blitzsauber. +50 Sauberkeit.',1,0,0,0,50,0,1),
('buerste','Fellbürste','pflege','🪮',35,'Sanft bürsten. +25 Sauberkeit, +5 Glück. Bleibt im Inventar.',0,0,5,0,25,0,2),
('vitamine','Vitamine','pflege','🌿',30,'Stärkt die Abwehr. +15 Gesundheit, +10 Energie.',1,0,0,10,0,15,3),
('medizin','Medizin','pflege','💊',50,'Wenn es deinem Haustier nicht gut geht. +40 Gesundheit.',1,0,-5,0,0,40,4),
('schleife','Schleife','zubehoer','🎀',80,'Hübsche Schleife zum Anlegen.',0,0,0,0,0,0,1),
('cap','Cap','zubehoer','🧢',100,'Coole Cap zum Anlegen.',0,0,0,0,0,0,2),
('schal','Schal','zubehoer','🧣',120,'Kuscheliger Schal zum Anlegen.',0,0,0,0,0,0,3),
('sonnenbrille','Sonnenbrille','zubehoer','🕶️',180,'Lässiger Look zum Anlegen.',0,0,0,0,0,0,4),
('zylinder','Zylinder','zubehoer','🎩',250,'Vornehmer Zylinder zum Anlegen.',0,0,0,0,0,0,5),
('krone','Goldkrone','zubehoer','👑',600,'Für wahre Haustier-Könige und -Königinnen.',0,0,0,0,0,0,6);
INSERT IGNORE INTO badges (slug,name,description,icon,points,rule_key,rule_value,category,tier,rarity,sort_order) VALUES
('tierpfleger-10','Tierpfleger','10× dein Haustier versorgt.','🤲',50,'pet_care',10,'gaming','bronze','selten',901),
('tierpfleger-50','Tierflüsterer','50× dein Haustier versorgt.','💖',150,'pet_care',50,'gaming','silber','episch',902),
('tierpfleger-200','Haustier-Legende','200× dein Haustier versorgt.','🏆',400,'pet_care',200,'gaming','gold','legendaer',903),
('haustier-level-5','Gut erzogen','Ein Haustier auf Level 5 gebracht.','⭐',100,'pet_level',5,'gaming','silber','selten',904),
('haustier-level-10','Bester Freund','Ein Haustier auf Level 10 gebracht.','🌟',300,'pet_level',10,'gaming','gold','episch',905);
ALTER TABLE notifications MODIFY type ENUM('friend_request','friend_accepted','wall_like','wall_repost','wall_comment','comment_like','profile_answer','feedback_status','private_message','forum_reply','giveaway_win','poll','competition','badge','wheel','streak','group_message','event_reminder','event_waitlist','apk_approved','ticket_reply','quiz_approved','store_update','store_review','chat_mention','moderation_warning','shop_gift','gallery_like','gallery_comment','forum_mention','forum_group_mention','group_invite','group_request','group_post','group_comment','group_role','follow','story_reaction','system','pet_care') NOT NULL DEFAULT 'wall_like';
-- v11.0.0: Streamplan, Wochenumfrage, Tagesbelohnung, LFG-Interesse,
-- Profil-Gästebuch, Clip-Playlists, Chat-Erweiterungen. Kein Cron nötig:
-- Erinnerungen/Verfall/geplante Nachrichten laufen lazy beim Seitenaufruf.
CREATE TABLE IF NOT EXISTS stream_schedule (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(150) NOT NULL, platform VARCHAR(50) NOT NULL DEFAULT 'Twitch', url VARCHAR(500) NOT NULL DEFAULT '', description VARCHAR(500) NOT NULL DEFAULT '', starts_at DATETIME NOT NULL, ends_at DATETIME NULL DEFAULT NULL, repeat_weekly TINYINT(1) NOT NULL DEFAULT 0, created_by INT UNSIGNED NULL DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_starts (starts_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS stream_reminders (member_id INT UNSIGNED NOT NULL, schedule_id INT UNSIGNED NOT NULL, remind_minutes INT NOT NULL DEFAULT 30, last_notified_at DATETIME NULL DEFAULT NULL, PRIMARY KEY (member_id, schedule_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS weekly_polls (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, week_key VARCHAR(10) NOT NULL UNIQUE, question VARCHAR(255) NOT NULL, created_by INT UNSIGNED NULL DEFAULT NULL, ends_at DATETIME NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS weekly_poll_options (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, poll_id INT UNSIGNED NOT NULL, label VARCHAR(150) NOT NULL, sort_order INT NOT NULL DEFAULT 0, INDEX idx_poll (poll_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS weekly_poll_votes (poll_id INT UNSIGNED NOT NULL, option_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (poll_id, member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS daily_rewards (member_id INT UNSIGNED NOT NULL, reward_date DATE NOT NULL, day_index TINYINT UNSIGNED NOT NULL DEFAULT 1, points INT NOT NULL DEFAULT 0, PRIMARY KEY (member_id, reward_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS lfg_interests (lfg_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (lfg_id, member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS profile_guestbook (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, profile_member_id INT UNSIGNED NOT NULL, author_id INT UNSIGNED NOT NULL, message VARCHAR(500) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_profile (profile_member_id, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS clip_playlists (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, title VARCHAR(120) NOT NULL, description VARCHAR(300) NOT NULL DEFAULT '', visibility ENUM('members','private') NOT NULL DEFAULT 'members', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_member (member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS clip_playlist_items (playlist_id INT UNSIGNED NOT NULL, clip_id INT UNSIGNED NOT NULL, sort_order INT NOT NULL DEFAULT 0, PRIMARY KEY (playlist_id, clip_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_polls (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, room_id INT UNSIGNED NULL DEFAULT NULL, message_id INT UNSIGNED NULL DEFAULT NULL, question VARCHAR(255) NOT NULL, created_by INT UNSIGNED NOT NULL, ends_at DATETIME NULL DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_room (room_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_poll_options (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, poll_id INT UNSIGNED NOT NULL, label VARCHAR(150) NOT NULL, sort_order INT NOT NULL DEFAULT 0, INDEX idx_poll (poll_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_poll_votes (poll_id INT UNSIGNED NOT NULL, option_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, PRIMARY KEY (poll_id, member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_message_bookmarks (member_id INT UNSIGNED NOT NULL, message_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (member_id, message_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_scheduled_messages (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, room_id INT UNSIGNED NULL DEFAULT NULL, recipient_id INT UNSIGNED NULL DEFAULT NULL, body TEXT NOT NULL, send_at DATETIME NOT NULL, sent_at DATETIME NULL DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_due (sent_at, send_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS chat_reminders (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, message_id INT UNSIGNED NOT NULL, remind_at DATETIME NOT NULL, notified_at DATETIME NULL DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_due (notified_at, remind_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO menu_items (item_key,label,url,icon,menu_group,sort_order,visibility,enabled,new_tab,is_custom) VALUES
('streamplan','Streamplan','streamplan.php','📺','community',210,'members',1,0,0),
('geburtstage','Geburtstage','geburtstage.php','🎂','community',211,'members',1,0,0),
('wochenumfrage','Umfrage der Woche','wochenumfrage.php','🗳️','community',212,'members',1,0,0),
('mitspieler','Mitspieler-Suche','mitspieler.php','🎮','community',213,'members',1,0,0),
('tagesbelohnung','Tagesbelohnung','tagesbelohnung.php','🎁','community',214,'members',1,0,0),
('clip-playlists','Clip-Playlists','clip-playlists.php','🎬','community',215,'members',1,0,0);
INSERT INTO settings (`key`,`value`) VALUES ('v11_streamplan','1'),('v11_birthdays','1'),('v11_daily_reward','1'),('v11_weekly_poll','1'),('v11_lfg','1'),('v11_guestbook','1'),('v11_clip_playlists','1'),('v11_chat_extras','1') ON DUPLICATE KEY UPDATE `value`=`value`;
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v11.0.0 — Tamagotchi-Haustiere mit Pflege & Haustier-Shop','Adoptierte Haustiere wollen jetzt versorgt werden wie ein Tamagotchi: Sättigung, Glück, Energie, Sauberkeit und Gesundheit sinken mit der Zeit. Füttern, streicheln, spielen, Gassi gehen, waschen und schlafen legen hält dein Haustier glücklich — mit Stimmungen, Animationen und sanfter Warnung statt Tod. Im neuen Haustier-Shop kaufst du Futter, Spielzeug, Pflegeartikel und Zubehör wie Schleife, Cap oder Goldkrone mit Punkten, legst Zubehör sichtbar an und gibst deinem Haustier schon bei der Adoption einen eigenen Namen (später jederzeit änderbar, im Profil, Shop, Inventar und bei der Pflege sichtbar). Dazu Pflege-Verlauf, Tagesquest und neue Badges. Außerdem neu in v11: Streamplan mit Erinnerungen, Geburtstagskalender, Tagesbelohnung mit Streak-Kalender, Umfrage der Woche, Mitspieler-Suche, Profil-Gästebuch, Clip-Playlists, Admin-Wochenbericht und Sicherheits-Check, Feature-Schalter im Admin und große Chat-Erweiterungen (Umfragen, Suche, Lesezeichen, Threads, geplante Nachrichten, Erinnerungen, Slow-Mode, Sticker, Link-Vorschauen, Ungelesen-Sprung). Alles ohne Cronjob — Erinnerungen und Fälligkeiten laufen beim Seitenaufruf.','11.0.0',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='11.0.0');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','11.0.0') ON DUPLICATE KEY UPDATE `value`='11.0.0';
