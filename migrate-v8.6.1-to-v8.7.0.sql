-- v8.6.1 -> v8.7.0: 74 neue verdienbare Badges (101 gesamt, 98 mit automatischer Vergabe), Kategorien/
-- Stufen/Seltenheiten, Profil-Badge-Zeile + Showcase (max. 5),
-- Inventar-Seite. Idempotent: INSERT IGNORE (slug UNIQUE), Spalten
-- ADD COLUMN IF NOT EXISTS, Menü INSERT IGNORE, Version zuletzt.
ALTER TABLE badges ADD COLUMN IF NOT EXISTS category VARCHAR(50) NOT NULL DEFAULT 'start' AFTER rule_value;
ALTER TABLE badges ADD COLUMN IF NOT EXISTS tier VARCHAR(20) NOT NULL DEFAULT 'bronze' AFTER category;
ALTER TABLE badges ADD COLUMN IF NOT EXISTS rarity VARCHAR(20) NOT NULL DEFAULT 'gewoehnlich' AFTER tier;
ALTER TABLE badges ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 0 AFTER rarity;

UPDATE badges SET
  category = CASE slug WHEN 'erster-login' THEN 'start' WHEN 'stammgast' THEN 'start' WHEN 'monatsheld' THEN 'start' WHEN 'streak-3' THEN 'quests' WHEN 'streak-7' THEN 'quests' WHEN 'streak-30' THEN 'quests' WHEN 'punkte-100' THEN 'quests' WHEN 'punkte-500' THEN 'quests' WHEN 'punkte-1000' THEN 'quests' WHEN 'punkte-5000' THEN 'quests' WHEN 'wall-1' THEN 'wall' WHEN 'wall-10' THEN 'wall' WHEN 'wall-50' THEN 'wall' WHEN 'kommentar-10' THEN 'interaktion' WHEN 'spiel-1' THEN 'gaming' WHEN 'spiel-10' THEN 'gaming' WHEN 'gluecksrad-1' THEN 'shop' WHEN 'haustier-1' THEN 'gaming' WHEN 'shop-1' THEN 'shop' WHEN 'freund-1' THEN 'freunde' WHEN 'freund-5' THEN 'freunde' WHEN 'forum-1' THEN 'forum' WHEN 'forum-10' THEN 'forum' WHEN 'squad-1' THEN 'gaming' WHEN 'badge-vip' THEN 'shop' WHEN 'badge-legende' THEN 'shop' WHEN 'advent-2026' THEN 'saison' ELSE category END,
  tier = CASE slug WHEN 'erster-login' THEN 'bronze' WHEN 'stammgast' THEN 'bronze' WHEN 'monatsheld' THEN 'gold' WHEN 'streak-3' THEN 'bronze' WHEN 'streak-7' THEN 'silber' WHEN 'streak-30' THEN 'diamant' WHEN 'punkte-100' THEN 'bronze' WHEN 'punkte-500' THEN 'silber' WHEN 'punkte-1000' THEN 'gold' WHEN 'punkte-5000' THEN 'diamant' WHEN 'wall-1' THEN 'bronze' WHEN 'wall-10' THEN 'bronze' WHEN 'wall-50' THEN 'gold' WHEN 'kommentar-10' THEN 'bronze' WHEN 'spiel-1' THEN 'bronze' WHEN 'spiel-10' THEN 'bronze' WHEN 'gluecksrad-1' THEN 'bronze' WHEN 'haustier-1' THEN 'bronze' WHEN 'shop-1' THEN 'bronze' WHEN 'freund-1' THEN 'bronze' WHEN 'freund-5' THEN 'silber' WHEN 'forum-1' THEN 'bronze' WHEN 'forum-10' THEN 'silber' WHEN 'squad-1' THEN 'bronze' WHEN 'badge-vip' THEN 'gold' WHEN 'badge-legende' THEN 'diamant' WHEN 'advent-2026' THEN 'gold' ELSE tier END,
  rarity = CASE slug WHEN 'erster-login' THEN 'gewoehnlich' WHEN 'stammgast' THEN 'selten' WHEN 'monatsheld' THEN 'episch' WHEN 'streak-3' THEN 'selten' WHEN 'streak-7' THEN 'selten' WHEN 'streak-30' THEN 'legendaer' WHEN 'punkte-100' THEN 'selten' WHEN 'punkte-500' THEN 'selten' WHEN 'punkte-1000' THEN 'episch' WHEN 'punkte-5000' THEN 'legendaer' WHEN 'wall-1' THEN 'gewoehnlich' WHEN 'wall-10' THEN 'selten' WHEN 'wall-50' THEN 'episch' WHEN 'kommentar-10' THEN 'selten' WHEN 'spiel-1' THEN 'gewoehnlich' WHEN 'spiel-10' THEN 'selten' WHEN 'gluecksrad-1' THEN 'gewoehnlich' WHEN 'haustier-1' THEN 'selten' WHEN 'shop-1' THEN 'selten' WHEN 'freund-1' THEN 'selten' WHEN 'freund-5' THEN 'selten' WHEN 'forum-1' THEN 'selten' WHEN 'forum-10' THEN 'selten' WHEN 'squad-1' THEN 'selten' WHEN 'badge-vip' THEN 'episch' WHEN 'badge-legende' THEN 'legendaer' WHEN 'advent-2026' THEN 'legendaer' ELSE rarity END;

INSERT IGNORE INTO badges (slug, name, description, icon, points, rule_key, rule_value, category, tier, rarity, sort_order) VALUES
('profil-komplett', 'Profil komplett', 'Avatar, Über-mich und Lieblingsspiel ausgefüllt.', '🪪', 25, 'profile_fields', 3, 'start', 'bronze', 'selten', 100),
('email-bestaetigt', 'E-Mail bestätigt', 'E-Mail-Adresse bestätigt.', '✉️', 10, 'email_confirmed', 1, 'start', 'bronze', 'gewoehnlich', 101),
('willkommen-fertig', 'Gut angekommen', 'Willkommens-Checkliste abgeschlossen.', '🎉', 25, 'welcome_done', 1, 'start', 'bronze', 'selten', 102),
('sicher-2fa', 'Sicher unterwegs', 'Zwei-Faktor-Authentifizierung aktiviert.', '🔐', 50, 'twofa', 1, 'start', 'silber', 'episch', 103),
('wall-25', 'Wall-Regular', '25 Wall-Beiträge geschrieben.', '📰', 50, 'wall_posts', 25, 'wall', 'silber', 'selten', 104),
('wall-100', 'Wall-Legende', '100 Wall-Beiträge geschrieben.', '🏆', 150, 'wall_posts', 100, 'wall', 'gold', 'episch', 105),
('wall-media-5', 'Bildermacher', '5 Wall-Beiträge mit Bild oder Video gepostet.', '📸', 25, 'wall_media', 5, 'wall', 'bronze', 'selten', 106),
('wall-media-25', 'Medien-Profi', '25 Wall-Beiträge mit Bild oder Video gepostet.', '🎬', 75, 'wall_media', 25, 'wall', 'silber', 'episch', 107),
('reposter-10', 'Verbreiter', '10 Beiträge repostet.', '🔁', 25, 'reposts_given', 10, 'wall', 'bronze', 'selten', 108),
('gespeichert-10', 'Sammler', '10 Beiträge gespeichert.', '🔖', 25, 'wall_saved', 10, 'wall', 'bronze', 'selten', 109),
('kommentar-50', 'Kommentar-Profi', '50 Kommentare geschrieben.', '💬', 75, 'comments', 50, 'interaktion', 'silber', 'episch', 110),
('reaktionen-25', 'Reaktionsfreudig', '25 Reaktionen vergeben.', '❤️', 25, 'reactions_given', 25, 'interaktion', 'bronze', 'selten', 111),
('reaktionen-100', 'Emoji-Meister', '100 Reaktionen vergeben.', '😍', 75, 'reactions_given', 100, 'interaktion', 'silber', 'episch', 112),
('reaktionen-erhalten-25', 'Beliebter Beitrag', '25 Reaktionen auf eigene Beiträge erhalten.', '🌟', 50, 'reactions_received', 25, 'interaktion', 'silber', 'selten', 113),
('reaktionen-erhalten-100', 'Community-Liebling', '100 Reaktionen auf eigene Beiträge erhalten.', '💖', 150, 'reactions_received', 100, 'interaktion', 'gold', 'legendaer', 114),
('kommentar-likes-25', 'Kommentar-Fan', '25 Kommentare gelikt.', '👍', 25, 'comment_likes_given', 25, 'interaktion', 'bronze', 'selten', 115),
('forum-thema-1', 'Themenstarter', 'Das erste Forum-Thema erstellt.', '🧵', 25, 'forum_topics', 1, 'forum', 'bronze', 'selten', 116),
('forum-thema-10', 'Diskussionsleiter', '10 Forum-Themen erstellt.', '🗣️', 75, 'forum_topics', 10, 'forum', 'silber', 'episch', 117),
('forum-50', 'Forum-Veteran', '50 Forum-Beiträge geschrieben.', '📚', 100, 'forum_posts', 50, 'forum', 'gold', 'episch', 118),
('forum-votes-25', 'Stimmgeber', '25 Forum-Beiträge bewertet.', '🗳️', 25, 'forum_votes', 25, 'forum', 'bronze', 'selten', 119),
('beste-antwort-1', 'Hilfreiche Antwort', 'Eine Antwort wurde als beste markiert.', '✅', 50, 'best_answers', 1, 'forum', 'silber', 'episch', 120),
('beste-antwort-5', 'Problemlöser', '5 Antworten wurden als beste markiert.', '🧠', 150, 'best_answers', 5, 'forum', 'gold', 'legendaer', 121),
('chat-10', 'Chat-Einsteiger', '10 Chat-Nachrichten geschrieben.', '💬', 10, 'chat_messages', 10, 'chat', 'bronze', 'gewoehnlich', 122),
('chat-100', 'Chat-Regular', '100 Chat-Nachrichten geschrieben.', '🗨️', 50, 'chat_messages', 100, 'chat', 'silber', 'selten', 123),
('chat-500', 'Chat-Legende', '500 Chat-Nachrichten geschrieben.', '⌨️', 150, 'chat_messages', 500, 'chat', 'gold', 'episch', 124),
('chat-voice-5', 'Stimme der Community', '5 Sprachnachrichten geschickt.', '🎤', 50, 'chat_voice', 5, 'chat', 'silber', 'episch', 125),
('chat-bild-5', 'Bilderschicker', '5 Bilder im Chat geschickt.', '🖼️', 25, 'chat_images', 5, 'chat', 'bronze', 'selten', 126),
('chat-reaktionen-25', 'Chat-Reagierer', '25 Reaktionen im Chat vergeben.', '⚡', 25, 'chat_reactions', 25, 'chat', 'bronze', 'selten', 127),
('clip-1', 'Erster Clip', 'Den ersten Clip hochgeladen.', '🎥', 25, 'clips', 1, 'clips', 'bronze', 'selten', 128),
('clip-10', 'Clip-Creator', '10 Clips hochgeladen.', '📹', 100, 'clips', 10, 'clips', 'gold', 'episch', 129),
('clip-likes-erhalten-25', 'Clip-Star', '25 Likes auf eigene Clips erhalten.', '❤️‍🔥', 75, 'clip_likes_received', 25, 'clips', 'silber', 'episch', 130),
('clip-kommentar-10', 'Clip-Kommentator', '10 Clip-Kommentare geschrieben.', '🎞️', 25, 'clip_comments', 10, 'clips', 'bronze', 'selten', 131),
('story-1', 'Storyteller', 'Die erste Story gepostet.', '📖', 10, 'stories', 1, 'clips', 'bronze', 'gewoehnlich', 132),
('story-10', 'Story-Profi', '10 Stories gepostet.', '🌈', 50, 'stories', 10, 'clips', 'silber', 'selten', 133),
('story-reaktionen-10', 'Story-Fan', '10 Reaktionen auf Stories vergeben.', '🔥', 25, 'story_reactions', 10, 'clips', 'bronze', 'selten', 134),
('freund-10', 'Freundschaftsprofi', '10 Freunde gefunden.', '🤗', 100, 'friends', 10, 'freunde', 'gold', 'episch', 135),
('folgen-10', 'Netzwerker', '10 Mitgliedern gefolgt.', '➕', 25, 'follows_given', 10, 'freunde', 'bronze', 'selten', 136),
('follower-10', 'Aufsteiger', '10 Follower erreicht.', '📈', 50, 'followers', 10, 'freunde', 'silber', 'selten', 137),
('follower-25', 'Influencer', '25 Follower erreicht.', '🌐', 150, 'followers', 25, 'freunde', 'gold', 'legendaer', 138),
('quests-10', 'Quest-Einsteiger', '10 tägliche Quests abgeschlossen.', '🎯', 25, 'quests_done', 10, 'quests', 'bronze', 'selten', 139),
('quests-50', 'Quest-Jäger', '50 tägliche Quests abgeschlossen.', '🏹', 75, 'quests_done', 50, 'quests', 'silber', 'episch', 140),
('quests-100', 'Quest-Meister', '100 tägliche Quests abgeschlossen.', '⚔️', 150, 'quests_done', 100, 'quests', 'gold', 'legendaer', 141),
('level-3', 'Profi-Level', 'Level 3 erreicht.', '🥉', 50, 'level', 3, 'quests', 'silber', 'selten', 142),
('level-5', 'Legenden-Level', 'Level 5 erreicht.', '🥇', 200, 'level', 5, 'quests', 'diamant', 'legendaer', 143),
('streak-14', 'Zwei Wochen stark', 'Login-Streak von 14 Tagen erreicht.', '🌋', 100, 'streak', 14, 'quests', 'gold', 'episch', 144),
('shop-10', 'Shop-Stammkunde', '10 Items im Punkte-Shop besitzen.', '🛒', 50, 'shop', 10, 'shop', 'silber', 'selten', 145),
('shop-25', 'Shop-Sammler', '25 Items im Punkte-Shop besitzen.', '💎', 150, 'shop', 25, 'shop', 'gold', 'legendaer', 146),
('geschenk-1', 'Großzügig', 'Das erste Geschenk verschenkt.', '🎁', 25, 'gifts_given', 1, 'shop', 'bronze', 'selten', 147),
('geschenk-5', 'Geschenke-Meister', '5 Geschenke verschenkt.', '🎀', 75, 'gifts_given', 5, 'shop', 'silber', 'episch', 148),
('tages-gratis-7', 'Gratis-Sammler', '7× das tägliche Gratis-Item abgeholt.', '🧧', 25, 'daily_claims', 7, 'shop', 'bronze', 'selten', 149),
('tages-gratis-30', 'Gratis-Profi', '30× das tägliche Gratis-Item abgeholt.', '💰', 100, 'daily_claims', 30, 'shop', 'gold', 'episch', 150),
('rad-10', 'Rad-Regular', '10× am Glücksrad gedreht.', '🎡', 50, 'wheel', 10, 'shop', 'silber', 'selten', 151),
('rad-jackpot', 'JACKPOT!', 'Den Jackpot am Glücksrad geknackt.', '🎰', 250, 'wheel_jackpot', 1, 'shop', 'diamant', 'legendaer', 152),
('event-1', 'Event-Gast', 'Zu einem Event angemeldet.', '🎟️', 10, 'events_joined', 1, 'events', 'bronze', 'gewoehnlich', 153),
('event-5', 'Event-Regular', 'Zu 5 Events angemeldet.', '🎪', 50, 'events_joined', 5, 'events', 'silber', 'selten', 154),
('event-10', 'Event-Legende', 'Zu 10 Events angemeldet.', '🎆', 100, 'events_joined', 10, 'events', 'gold', 'episch', 155),
('spiel-50', 'Mini-Spiel-Meister', '50 Mini-Spiele gespielt.', '🕹️', 100, 'games', 50, 'gaming', 'gold', 'episch', 156),
('haustier-3', 'Tierfamilie', '3 Haustiere adoptiert.', '🐶', 75, 'pets', 3, 'gaming', 'silber', 'episch', 157),
('squad-beitraege-10', 'Squad-Stimme', '10 Squad-Beiträge geschrieben.', '🛡️', 50, 'squad_posts', 10, 'gaming', 'silber', 'selten', 158),
('lfg-1', 'Mitspieler gesucht', 'Den ersten LFG-Beitrag erstellt.', '🎮', 25, 'lfg_posts', 1, 'gaming', 'bronze', 'selten', 159),
('umfrage-10', 'Meinungsmacher', 'An 10 Umfragen teilgenommen.', '📊', 25, 'poll_votes', 10, 'gaming', 'bronze', 'selten', 160),
('wettbewerb-1', 'Wettkämpfer', 'An einem Wettbewerb teilgenommen.', '🏅', 25, 'competitions', 1, 'gaming', 'bronze', 'selten', 161),
('advent-1', 'Erstes Türchen', 'Ein Advents-Türchen geöffnet.', '🎄', 10, 'advent_opens', 1, 'saison', 'bronze', 'gewoehnlich', 162),
('advent-12', 'Halbzeit im Advent', '12 Advents-Türchen geöffnet.', '⭐', 50, 'advent_opens', 12, 'saison', 'silber', 'selten', 163),
('advent-24', 'Advents-Meister', 'Alle 24 Advents-Türchen geöffnet.', '🎅', 150, 'advent_opens', 24, 'saison', 'gold', 'legendaer', 164),
('weihnachts-post', 'Weihnachtsgruß', 'Im Dezember einen Wall-Beitrag gepostet.', '❄️', 25, 'christmas_posts', 1, 'saison', 'bronze', 'selten', 165),
('dezember-aktiv', 'Winteraktiv', 'An 5 Dezember-Tagen eingeloggt.', '☃️', 50, 'december_logins', 5, 'saison', 'silber', 'episch', 166),
('dabei-30', 'Ein Monat dabei', '30 Tage Mitglied der Community.', '📅', 25, 'member_days', 30, 'meilensteine', 'bronze', 'selten', 167),
('dabei-90', 'Drei Monate dabei', '90 Tage Mitglied der Community.', '🗓️', 50, 'member_days', 90, 'meilensteine', 'silber', 'selten', 168),
('dabei-180', 'Halbes Jahr dabei', '180 Tage Mitglied der Community.', '🎂', 100, 'member_days', 180, 'meilensteine', 'gold', 'episch', 169),
('dabei-365', 'Ein Jahr dabei', '365 Tage Mitglied der Community.', '👑', 250, 'member_days', 365, 'meilensteine', 'diamant', 'legendaer', 170),
('badges-10', 'Badge-Sammler', '10 Badges freigeschaltet.', '🏅', 50, 'badges_earned', 10, 'meilensteine', 'silber', 'selten', 171),
('badges-25', 'Badge-Jäger', '25 Badges freigeschaltet.', '🎖️', 100, 'badges_earned', 25, 'meilensteine', 'gold', 'episch', 172),
('badges-50', 'Badge-Legende', '50 Badges freigeschaltet.', '💠', 250, 'badges_earned', 50, 'meilensteine', 'diamant', 'legendaer', 173);

INSERT IGNORE INTO menu_items (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom)
VALUES ('inventar', 'Inventar', 'inventar.php', '🎒', 'community', 195, 'members', 1, 0, 0);


-- v8.7.0 Shop-Erweiterung: Profil-Items (23 neue Items, Kategorie Profil).
ALTER TABLE shop_items MODIFY `type` ENUM('name_color','title','frame','glow','freezer','background','animated_color','chat_effect','booster','custom_title','badge','emoji_pack','bundle','profile_bg','banner_effect','anim_frame','name_effect','profile_theme','chat_bubble','wall_frame','badge_slot','profile_effect') NOT NULL;
INSERT IGNORE INTO shop_items (slug, name, `type`, price, `value`, description, season, rarity, category, bundle_items, icon) VALUES
('profil-bg-galaxie', 'Profil-Hintergrund Galaxie', 'profile_bg', 800, 'galaxie', 'Tiefer Galaxie-Verlauf hinter deinem Profil.', '', 'epic', 'profil', '', '🪐'),
('profil-bg-sonnenuntergang', 'Profil-Hintergrund Sonnenuntergang', 'profile_bg', 500, 'sonnenuntergang', 'Warmer Orange-Lila-Verlauf für dein Profil.', '', 'rare', 'profil', '', '🌇'),
('profil-bg-matrix', 'Profil-Hintergrund Matrix', 'profile_bg', 1200, 'matrix', 'Grüner Code-Look für Coding-Fans.', '', 'legendary', 'profil', '', '💻'),
('banner-glitzer', 'Banner-Effekt Glitzer', 'banner_effect', 600, 'glitzer', 'Funkelnder Glitzer über deinem Profil-Banner.', '', 'epic', 'profil', '', '✨'),
('banner-wellen', 'Banner-Effekt Wellen', 'banner_effect', 400, 'wellen', 'Sanfte Wellenbewegung im Profil-Banner.', '', 'rare', 'profil', '', '🌊'),
('rahmen-anim-neon', 'Animierter Rahmen Neon-Rotate', 'anim_frame', 1000, 'neon-rotate', 'Rotierender Neon-Ring ums Profilbild.', '', 'epic', 'profil', '', '💜'),
('rahmen-anim-gold', 'Animierter Rahmen Gold-Shine', 'anim_frame', 1500, 'gold-shine', 'Goldener Glanz läuft um dein Profilbild.', '', 'legendary', 'profil', '', '👑'),
('rahmen-anim-puls', 'Animierter Rahmen Puls', 'anim_frame', 700, 'puls', 'Sanft pulsierender Leuchtrahmen.', '', 'epic', 'profil', '', '💓'),
('name-gradient-violett', 'Namens-Effekt Gradient Violett', 'name_effect', 600, 'gradient-violett', 'Dein Name im Violett-Blau-Verlauf.', '', 'epic', 'profil', '', '🎨'),
('name-glow-blau', 'Namens-Effekt Glow Blau', 'name_effect', 500, 'glow-blau', 'Dein Name leuchtet blau.', '', 'rare', 'profil', '', '🔵'),
('name-glitzer-gold', 'Namens-Effekt Glitzer Gold', 'name_effect', 1200, 'glitzer-gold', 'Goldener Glitzer über deinem Namen.', '', 'legendary', 'profil', '', '🌟'),
('theme-ozean', 'Profil-Theme Ozean', 'profile_theme', 900, 'ozean', 'Blau-Türkis-Farbpaket für dein ganzes Profil.', '', 'epic', 'profil', '', '🌊'),
('theme-sakura', 'Profil-Theme Sakura', 'profile_theme', 900, 'sakura', 'Rosa Kirschblüten-Farbpaket für dein Profil.', '', 'epic', 'profil', '', '🌸'),
('theme-midnight', 'Profil-Theme Midnight', 'profile_theme', 1300, 'midnight', 'Tiefes Nachtblau mit Violett für dein Profil.', '', 'legendary', 'profil', '', '🌙'),
('bubble-violett', 'Chat-Bubble Violett', 'chat_bubble', 400, 'violett', 'Violette Sprechblasen im Chat-Look deines Profils.', '', 'rare', 'profil', '', '💬'),
('bubble-glas', 'Chat-Bubble Glas', 'chat_bubble', 700, 'glas', 'Glas-Effekt für deine Chat-Bubbles.', '', 'epic', 'profil', '', '🫧'),
('wall-rahmen-neon', 'Wall-Post-Rahmen Neon', 'wall_frame', 600, 'neon', 'Neon-Rahmen um deine Wall-Beiträge.', '', 'epic', 'profil', '', '🖼️'),
('wall-rahmen-gold', 'Wall-Post-Rahmen Gold', 'wall_frame', 1000, 'gold', 'Goldener Rahmen um deine Wall-Beiträge.', '', 'epic', 'profil', '', '🏆'),
('badge-slot-plus2', 'Badge-Showcase +2 Slots', 'badge_slot', 800, '2', '2 zusätzliche Showcase-Badges im Profil (gesamt 7).', '', 'epic', 'profil', '', '🏅'),
('badge-slot-plus5', 'Badge-Showcase +5 Slots', 'badge_slot', 1800, '5', '5 zusätzliche Showcase-Badges im Profil (gesamt 10).', '', 'legendary', 'profil', '', '🎖️'),
('profil-effekt-schnee', 'Profil-Effekt Schnee', 'profile_effect', 700, 'schnee', 'Dezente Schneeflocken auf deinem Profil (abschaltbar).', '', 'epic', 'profil', '', '❄️'),
('profil-effekt-sterne', 'Profil-Effekt Sterne', 'profile_effect', 700, 'sterne', 'Funkelnde Sterne auf deinem Profil (abschaltbar).', '', 'epic', 'profil', '', '⭐'),
('profil-effekt-herzen', 'Profil-Effekt Herzen', 'profile_effect', 700, 'herzen', 'Schwebende Herzen auf deinem Profil (abschaltbar).', '', 'epic', 'profil', '', '💖');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.7.0 — 101 Badges, Profil-Badges & Inventar', '74 neue verdienbare Badges — insgesamt 101 Badges (98 automatisch verdienbar) in 13 Kategorien (Start, Wall, Interaktion, Forum, Chat, Clips & Stories, Freunde & Folgen, Quests & Level, Shop & Glücksrad, Events, Gaming, Saison/Weihnachten, Meilensteine) mit Stufen Bronze/Silber/Gold/Diamant, Seltenheiten, Fortschrittsanzeige und Punkte-Belohnung. Vergabe automatisch bei der Aktion (Chat, Clips, Events, Folgen, Quests …) plus Nachprüfung beim Login und auf der Badges-Seite, Benachrichtigung bei Freischaltung. Badges-Seite neu mit Filtern, Suche und Fortschritt. Im Profil wie bei Discord: Badge-Zeile neben dem Namen mit Tooltip, bis zu 5 Showcase-Badges wählbar, Badge-Sammlung mit Fortschritt (nur für dich sichtbar), andere Mitglieder sehen nur verdiente Badges. Neue Inventar-Seite: Shop-Items an-/ablegen, Showcase wählen, erhaltene Geschenke und Kaufverlauf. Admin → Badges zum Anlegen und Bearbeiten. Dazu 23 neue Profil-Shop-Items (Profil-Hintergründe, Banner-Effekte, animierte Avatar-Rahmen, Namens-Effekte, Profil-Themes, Chat-Bubbles, Wall-Post-Rahmen, extra Badge-Showcase-Slots, Profil-Partikel Schnee/Sterne/Herzen — dezent, abschaltbar, reduced-motion-sicher), anlegbar im Inventar und sichtbar im Profil. Kein neues Tabellen-Schema (129 Tabellen), nur neue Spalten an badges.', '8.7.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.7.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.7.0')
  ON DUPLICATE KEY UPDATE `value` = '8.7.0';
