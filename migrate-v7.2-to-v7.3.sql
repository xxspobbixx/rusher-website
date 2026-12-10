-- rusher-website v7.3 — Migration von v7.2 auf v7.3
-- v7.3.1-HOTFIX: notifications-ENUM unten korrigiert (siehe Hinweis dort).
-- Neu: Tabelle `integrations` (Plugin Manager, intern so benannt) mit
-- Kern-Seeds, Changelog-Einträge für v7.1/v7.2/v7.3 (nur wenn die Version
-- noch fehlt — die Live-Seite hat v7.1/v7.2 schon per Admin eingetragen),
-- site_version 7.3. Idempotent: mehrfaches Importieren ist ungefährlich.
-- Für ein Update ist diese Datei NICHT nötig — v7.3-Dateien über die
-- alten kopieren (eigene includes/config.php NICHT überschreiben) und
-- install/?repair=1 aufrufen; der Installer legt fehlende Tabellen/
-- Spalten selbst an und setzt site_version = '7.3'. Danach im Browser
-- einmal hart neu laden (Strg+F5) — alle CSS/JS-Links tragen jetzt ?v=7.3.

CREATE TABLE IF NOT EXISTS integrations (
  id VARCHAR(100) NOT NULL PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  version VARCHAR(20) NOT NULL DEFAULT '1.0',
  description VARCHAR(500) NOT NULL DEFAULT '',
  category VARCHAR(50) NOT NULL DEFAULT 'community',
  status ENUM('aktiv', 'inaktiv') NOT NULL DEFAULT 'inaktiv',
  source ENUM('core', 'upload') NOT NULL DEFAULT 'core',
  admin_nav TEXT NULL,
  autoload TEXT NULL,
  deploy_mapping TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO integrations (id, name, version, description, category, status, source) VALUES
('feature_wartungsmodus', 'Wartungsmodus', '7.3', 'Seite für Gäste/Mitglieder sperren (Panel-Admins kommen weiter rein). Wird unter System → Einstellungen verwaltet.', 'system', 'aktiv', 'core'),
('feature_broadcast_ticker', 'Ankündigungs-Leiste', '7.3', 'Aktive Ankündigung als Banner oben auf jeder Seite (Admin → Ankündigungen).', 'inhalt_design', 'aktiv', 'core'),
('feature_countdown', 'Countdown', '7.3', 'Zählt auf der Startseite zum nächsten Event herunter (Tage / Stunden / Minuten).', 'inhalt_design', 'aktiv', 'core'),
('feature_online_zaehler', 'Online-Zähler', '7.3', 'Zeigt auf der Startseite „Jetzt online".', 'community', 'aktiv', 'core'),
('feature_wochen_statistik', 'Wochen-Statistik', '7.3', 'Zeigt auf der Startseite die Zahlen dieser Woche.', 'community', 'aktiv', 'core'),
('feature_wortfilter', 'Wortfilter', '7.3', 'Sperrt festgelegte Wörter in Wall, Forum, Shoutbox und Gästebuch.', 'moderation', 'aktiv', 'core'),
('feature_rate_limit', 'Flood-Schutz (Rate-Limit)', '7.3', 'Max. 1 Beitrag je 10 Sekunden und max. 3 Registrierungen je Stunde je IP.', 'sicherheit', 'aktiv', 'core'),
('feature_auto_mod', 'Auto-Mod', '7.3', 'Neue Beiträge mit gesperrten Wörtern werden automatisch ausgeblendet statt abgelehnt.', 'moderation', 'aktiv', 'core'),
('feature_empfehlungsprogramm', 'Empfehlungsprogramm', '7.3', 'Referral-Link je Mitglied (registrieren.php?ref=benutzername), +25 Punkte je Werbung.', 'community', 'aktiv', 'core'),
('feature_besucher_statistik', 'Besucher-Statistik', '7.3', 'Zählt Seitenaufrufe je Tag (Tabelle visitor_stats).', 'system', 'aktiv', 'core'),
('feature_konfetti', 'Konfetti bei Levelaufstieg', '7.3', 'Kleiner Konfetti-Effekt, wenn ein Mitglied ein neues Level erreicht.', 'inhalt_design', 'aktiv', 'core'),
('feature_darkmode_toggle', 'Darkmode-Umschalter', '7.3', 'Ein Umschalter für Mitglieder ist nicht vorgesehen: Das Design regelt der Theme-Manager.', 'inhalt_design', 'aktiv', 'core'),
('feature_custom_css', 'Eigenes CSS (Custom CSS)', '7.3', 'Admin kann eigenes CSS in ein Feld schreiben, das im aktiven Theme geladen wird.', 'inhalt_design', 'aktiv', 'core'),
('feature_push', 'Push-Benachrichtigungen', '7.3', 'Echte Push-Meldungen an den Browser brauchen einen externen Dienst — noch nicht eingebaut.', 'externe_dienste', 'aktiv', 'core'),
('theme_manager', 'Theme-Manager', '7.3', 'Nur ein Theme aktiv (Standard: Primetime hell). Eigene Themes als ZIP hochladbar.', 'inhalt_design', 'aktiv', 'core'),
('update_manager', 'Update-Manager', '7.3', 'Zeigt GitHub-Releases an, legt Backups an und installiert Updates mit einem Klick. Kein Token nötig, mit Codeload-Fallback.', 'system', 'aktiv', 'core'),
('sicherheit_2fa', 'Sicherheit & 2FA', '7.3', 'TOTP-2FA für Admin und Mitglieder, Login-Sperre, Sessions, Login-Verlauf, Audit-Log.', 'sicherheit', 'aktiv', 'core'),
('forum', 'Forum', '7.3', 'Kategorien, Themen und Antworten mit Voting, bester Antwort und Abos.', 'community', 'aktiv', 'core'),
('events', 'Events & Giveaways', '7.3', 'Events mit Anmeldung und Gewinnspiele mit Ziehung.', 'community', 'aktiv', 'core'),
('shop', 'Punkte-Shop', '7.3', 'Namensfarben, Titel, Profilrahmen und mehr gegen Punkte.', 'community', 'aktiv', 'core'),
('pets', 'Haustiere', '7.3', '8 Haustiere mit Seltenheiten, Füttern und Punkte-Bonus.', 'community', 'aktiv', 'core'),
('spiele', 'Mini-Spiele', '7.3', '12 Mini-Spiele mit Bestenlisten und Tages-Punkte-Limit.', 'community', 'aktiv', 'core'),
('badges', 'Badges', '7.3', '24 Badges mit Fortschritt und automatischer Vergabe.', 'community', 'aktiv', 'core'),
('chat', 'Private Chats & Chat-Leiste', '7.3', 'Private Chats und Gruppen-Chats mit Chat-Leiste unten auf jeder Seite, max. 3 Fenster.', 'community', 'aktiv', 'core'),
('wall', 'Wall', '7.3', 'Beiträge mit Reaktionen, Kommentaren, Stories (24h), Hashtags und Bild-Upload.', 'community', 'aktiv', 'core'),
('squads', 'Squads & LFG', '7.3', 'Persistente Squads mit eigener Wall und LFG-Board für spontane Runden.', 'community', 'aktiv', 'core'),
('umfragen', 'Umfragen', '7.3', 'Umfragen mit Abstimmung und Ergebnis-Anzeige.', 'community', 'aktiv', 'core'),
('wettbewerbe', 'Wettbewerbe', '7.3', 'Wettbewerbe mit Teilnahme und Gewinner-Ziehung durch den Admin.', 'community', 'aktiv', 'core'),
('clips', 'Clips', '7.3', 'Kurze Video-Clips (MP4/WebM, max. 50 MB) mit Likes und Kommentaren.', 'inhalt_design', 'aktiv', 'core'),
('newsletter', 'Newsletter', '7.3', 'Newsletter-Anmeldung mit CSV-Export der Abonnenten.', 'externe_dienste', 'aktiv', 'core'),
('export_backup', 'Export & Backup', '7.3', 'CSV-/SQL-Export und Backups von Datenbank + Dateien.', 'system', 'aktiv', 'core');

-- v7.3: Changelog-Einträge (nur anlegen, wenn die Version noch fehlt).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.1 — Design-Update', 'Reines Design-Update: einheitliches Design-System in allen Themes, kompaktere Schrift, moderner Header, echte Chat-Blasen mit Avatar und deutscher Uhrzeit, dunkle Chat-Panels, Emoji-Picker, reparierter Shoutbox-Kanalfilter und „Mehr laden" in der Shoutbox.', '7.1', 1, '2026-12-10 03:36:00'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.1');
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.2 — Design-Neubau 1:1 nach Primetime', 'Design-Neubau nach dem Look von test.srv-src.de: helles Lavendel-Weiß als Standard-Theme Primetime, Profil komplett neu ohne Statistik-Grid mit Details-Karte, Cover und Avatar mit Verlauf-Ring, Composer auf der Wall ganz oben, kleinerer Chat-Button, Forum mit schönem Leerzustand.', '7.2', 1, '2026-12-10 11:51:00'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.2');
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.3 — Plugin Manager & 20 Plugins', 'Neuer Plugin Manager (System → Plugin Manager): Kern-Funktionen und hochgeladene Plugins an einer Stelle, ZIP-Upload mit plugin.json (Hauptformat) oder integration.json, Suche und Filter. Diagnose-Selbsttest ausgebaut (107 Tabellen, Spalten-, Query- und Funktions-Checks, Plugins-Tabelle, System-Info). Punkte-Shop ausgebaut (39 Artikel), APK-Downloads, Forum-Upload + Forum-Design neu, Berechtigungs-Manager ausgebaut, 20 Plugins (Discord, Telegram, Twitch, Adventskalender, Frage des Tages, Tickets, Quiz-Editor u. v. m.). „Was ist neu" zeigt jetzt auch neue Artikel, Mitglieder, Events, Changelog-Einträge und Forum-Themen; der Footer-Link führt auf den echten Changelog.', '7.3', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.3');


-- ============================================================
-- v7.3: Shop-Ausbau — neue Typen + 20 neue Artikel (insgesamt 39).
-- ============================================================
ALTER TABLE shop_items MODIFY `type` ENUM('name_color', 'title', 'frame', 'glow', 'freezer', 'background', 'animated_color', 'chat_effect', 'booster', 'custom_title', 'badge', 'emoji_pack') NOT NULL;
INSERT IGNORE INTO shop_items (slug, name, `type`, price, `value`, description, season) VALUES
('farbe-tuerkis', 'Namensfarbe Türkis', 'name_color', 25, '#06b6d4', 'Dein Name leuchtet türkis.', ''),
('farbe-orange', 'Namensfarbe Orange', 'name_color', 25, '#ea580c', 'Dein Name leuchtet orange.', ''),
('titel-frisch-dabei', 'Titel „Frisch dabei“', 'title', 50, 'Frisch dabei', 'Titel unter deinem Namen.', ''),
('rahmen-einfach', 'Profilrahmen Einfach', 'frame', 75, 'simple', 'Einfacher Profilrahmen ums Profilbild.', ''),
('emoji-pack-starter', 'Emoji-Pack Starter', 'emoji_pack', 50, 'starter', '12 extra Emojis im Emoji-Picker (🦄🐉👑💎🌈🎃🎄⛄🔮⚡🍀🎲).', ''),
('hintergrund-lavendel', 'Profilhintergrund Lavendel', 'background', 200, 'linear-gradient(135deg,#e0e7ff,#f5f3ff)', 'Lavendel-Hintergrund für dein Profil.', ''),
('hintergrund-sonnenuntergang', 'Profilhintergrund Sonnenuntergang', 'background', 350, 'linear-gradient(135deg,#f97316,#ec4899,#8b5cf6)', 'Sonnenuntergang-Hintergrund für dein Profil.', ''),
('hintergrund-ozean', 'Profilhintergrund Ozean', 'background', 500, 'linear-gradient(135deg,#0ea5e9,#2563eb,#1e3a8a)', 'Ozean-Hintergrund für dein Profil.', ''),
('hintergrund-wald', 'Profilhintergrund Wald', 'background', 500, 'linear-gradient(135deg,#22c55e,#166534,#052e16)', 'Wald-Hintergrund für dein Profil.', ''),
('hintergrund-mitternacht', 'Profilhintergrund Mitternacht', 'background', 800, 'linear-gradient(135deg,#0f172a,#7c3aed,#0f172a)', 'Mitternacht-Hintergrund für dein Profil.', ''),
('anim-feuer', 'Animierte Namensfarbe Feuer', 'animated_color', 500, 'fire', 'Animierte Feuer-Namensfarbe.', ''),
('anim-ozean', 'Animierte Namensfarbe Ozean', 'animated_color', 800, 'ocean', 'Animierte Ozean-Namensfarbe.', ''),
('anim-gold', 'Animierte Namensfarbe Gold', 'animated_color', 1500, 'gold', 'Animierte Gold-Namensfarbe.', ''),
('chat-blau', 'Chat-Effekt Blau', 'chat_effect', 300, '#2563eb', 'Deine Chat-Nachrichten in Blau.', ''),
('chat-lila', 'Chat-Effekt Lila', 'chat_effect', 300, '#9333ea', 'Deine Chat-Nachrichten in Lila.', ''),
('chat-gold', 'Chat-Effekt Gold', 'chat_effect', 300, '#d97706', 'Deine Chat-Nachrichten in Gold.', ''),
('punkte-booster', 'Punkte-Booster (24h)', 'booster', 400, 'booster', 'Doppelte Punkte für 24 Stunden.', ''),
('eigener-titel', 'Eigener Titel', 'custom_title', 1000, 'custom_title', 'Wähle deinen eigenen Titel frei (in Profil bearbeiten).', ''),
('badge-shop-vip', 'Exklusives Badge „Shop-VIP“', 'badge', 500, 'badge-vip', 'Exklusives Badge — nur im Shop erhältlich.', ''),
('badge-shop-legende', 'Exklusives Badge „Shop-Legende“', 'badge', 2000, 'badge-legende', 'Exklusives Badge — nur im Shop erhältlich.', '');

-- v7.3: Exklusive Shop-Badges + Advents-Badge (rule_key '' = keine
-- Auto-Vergabe; sie kommen nur über den Shop bzw. den Adventskalender).
INSERT IGNORE INTO badges (slug, name, description, icon, points, rule_key, rule_value) VALUES
('badge-vip', 'Shop-VIP', 'Exklusives Badge aus dem Punkte-Shop.', '🛍️', 0, '', 0),
('badge-legende', 'Shop-Legende', 'Exklusives Badge aus dem Punkte-Shop.', '👑', 0, '', 0),
('advent-2026', 'Adventskalender', 'Alle 24 Türchen im Adventskalender geöffnet.', '🎄', 50, '', 0);

-- v7.3: Punkte-Booster — Ende der Verdopplung (24h nach Kauf).
ALTER TABLE members ADD COLUMN IF NOT EXISTS booster_until DATETIME NULL DEFAULT NULL AFTER streak_freezer;

-- ============================================================
-- v7.3: APK-Downloads
-- ============================================================
CREATE TABLE IF NOT EXISTS apks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  version VARCHAR(30) NOT NULL DEFAULT '1.0.0',
  description TEXT NOT NULL,
  file_path VARCHAR(255) NOT NULL DEFAULT '',
  file_size INT UNSIGNED NOT NULL DEFAULT 0,
  icon_path VARCHAR(255) NOT NULL DEFAULT '',
  status ENUM('waiting', 'approved', 'rejected') NOT NULL DEFAULT 'waiting',
  downloads INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS apk_versions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  apk_id INT UNSIGNED NOT NULL,
  version VARCHAR(30) NOT NULL DEFAULT '1.0.0',
  file_path VARCHAR(255) NOT NULL DEFAULT '',
  file_size INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_apk (apk_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS apk_downloads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  apk_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NULL DEFAULT NULL,
  ip_hash CHAR(64) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_apk (apk_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- v7.3: Forum-Anhänge + Aufrufe + Kategorie-Icon
-- ============================================================
CREATE TABLE IF NOT EXISTS forum_attachments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  topic_id INT UNSIGNED NOT NULL,
  post_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  filename VARCHAR(255) NOT NULL DEFAULT '',
  original_name VARCHAR(255) NOT NULL DEFAULT '',
  file_size INT UNSIGNED NOT NULL DEFAULT 0,
  mime VARCHAR(100) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_post (post_id),
  INDEX idx_topic (topic_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE forum_topics ADD COLUMN IF NOT EXISTS views INT UNSIGNED NOT NULL DEFAULT 0 AFTER last_post_at;
ALTER TABLE forum_categories ADD COLUMN IF NOT EXISTS icon VARCHAR(10) NOT NULL DEFAULT '💬' AFTER description;

-- v7.3: Meldungen auch für APKs.
ALTER TABLE reports MODIFY target_type ENUM('profil', 'gaestebuch', 'wall', 'feedback', 'frage', 'forum_thema', 'forum_antwort', 'gruppe', 'nachricht', 'chat_nachricht', 'apk') NOT NULL;

-- v7.3: Event-Warteliste (Status 'waitlist').
ALTER TABLE event_registrations MODIFY status ENUM('registered', 'cancelled', 'waitlist') NOT NULL DEFAULT 'registered';

-- v7.3.1-HOTFIX: Diese ALTER-Anweisung hat das Live-Update v7.2 → v7.3
-- abgebrochen: Die Liste strich die v7.2-Typen poll, competition, badge,
-- wheel, streak, group_message. Enthält die Live-DB eine Zeile mit einem
-- dieser Typen (z. B. Badge-/Streak-/Glücksrad-Benachrichtigung aus v7.0),
-- schlägt das ALTER mit Warning 1265 („Data truncated for column 'type'")
-- fehl und die Migration bricht ab. Sicherung zuerst: Unbekannte Typen
-- werden auf 'wall_like' gemappt, damit das ALTER nie wieder an Daten
-- scheitern kann. Danach enthält die Liste ALLE v7.2-Typen + die neuen
-- v7.3-Typen (event_reminder, event_waitlist) + apk_approved, ticket_reply,
-- quiz_approved (APK-/Ticket-/Quiz-Freigaben).
UPDATE notifications SET type = 'wall_like' WHERE type NOT IN ('friend_request', 'friend_accepted', 'wall_like', 'wall_repost', 'wall_comment', 'comment_like', 'profile_answer', 'feedback_status', 'private_message', 'forum_reply', 'giveaway_win', 'poll', 'competition', 'badge', 'wheel', 'streak', 'group_message', 'event_reminder', 'event_waitlist', 'apk_approved', 'ticket_reply', 'quiz_approved');
ALTER TABLE notifications MODIFY type ENUM('friend_request', 'friend_accepted', 'wall_like', 'wall_repost', 'wall_comment', 'comment_like', 'profile_answer', 'feedback_status', 'private_message', 'forum_reply', 'giveaway_win', 'poll', 'competition', 'badge', 'wheel', 'streak', 'group_message', 'event_reminder', 'event_waitlist', 'apk_approved', 'ticket_reply', 'quiz_approved') NOT NULL DEFAULT 'wall_like';

-- v7.3: Neue Berechtigung 'apk_upload' — Admin, Moderator, VIP, Member.
INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(1, 'apk_upload', 1), (2, 'apk_upload', 1), (3, 'apk_upload', 1), (4, 'apk_upload', 1);

-- ============================================================
-- v7.3: Berechtigungs-Meta (deutsche Namen/Beschreibungen, 58 Schlüssel)
-- ============================================================
CREATE TABLE IF NOT EXISTS permission_meta (
  permission_key VARCHAR(50) NOT NULL PRIMARY KEY,
  category VARCHAR(30) NOT NULL DEFAULT 'system',
  name_de VARCHAR(120) NOT NULL DEFAULT '',
  description_de VARCHAR(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO permission_meta (permission_key, category, name_de, description_de) VALUES
('admin_panel', 'admin', 'Admin-Panel-Zugang', 'Darf das Admin-Panel öffnen (nur Admin-Gruppe).'),
('admin.settings', 'admin', 'Einstellungen ändern', 'Darf System-Einstellungen ändern (nur Admin-Gruppe).'),
('admin.users', 'admin', 'Admin-Benutzer verwalten', 'Darf Admin-Benutzer anlegen und verwalten (nur Admin-Gruppe).'),
('moderate.reports', 'moderation', 'Meldungen bearbeiten', 'Darf Meldungen in der Moderations-Queue bearbeiten.'),
('moderate.ban', 'moderation', 'Mitglieder sperren', 'Darf Mitglieder sperren und entsperren.'),
('moderate.chat', 'moderation', 'Chat-Sperre verhängen', 'Darf Chat-Sperren (kein Shoutbox-Schreiben) verhängen.'),
('moderate.delete', 'moderation', 'Beiträge löschen', 'Darf fremde Beiträge und Nachrichten löschen.'),
('wall_delete_other', 'moderation', 'Fremde Wall-Beiträge löschen', 'Darf Wall-Beiträge anderer Mitglieder löschen.'),
('wall_comment_delete', 'moderation', 'Fremde Wall-Kommentare löschen', 'Darf Kommentare anderer Mitglieder löschen.'),
('shoutbox_delete_other', 'moderation', 'Fremde Shoutbox-Einträge löschen', 'Darf Shoutbox-Einträge anderer löschen.'),
('guestbook_approve', 'moderation', 'Gästebuch-Einträge freigeben', 'Darf Gästebuch-Einträge freigeben oder ablehnen.'),
('feedback_set_status', 'moderation', 'Feedback-Status setzen', 'Darf den Status von Feedback-Einträgen ändern.'),
('clips_hide_other', 'moderation', 'Fremde Clips ausblenden', 'Darf Clips anderer Mitglieder ausblenden.'),
('forum_moderate', 'moderation', 'Forum moderieren', 'Darf Themen anpinnen, schließen und ausblenden.'),
('wall_post', 'inhalte', 'Wall-Beiträge schreiben', 'Darf Beiträge auf der Wall schreiben.'),
('wall_video', 'inhalte', 'Wall-Beiträge mit Video-Link', 'Darf Video-Links (YouTube/Twitch/Vimeo) in Wall-Beiträgen teilen.'),
('wall_delete_own', 'inhalte', 'Eigene Wall-Beiträge löschen', 'Darf eigene Wall-Beiträge löschen.'),
('wall_like', 'inhalte', 'Wall-Beiträge liken', 'Darf Wall-Beiträge liken.'),
('wall_repost', 'inhalte', 'Wall-Beiträge reposten', 'Darf Wall-Beiträge reposten.'),
('wall_comment', 'inhalte', 'Wall-Beiträge kommentieren', 'Darf Wall-Beiträge kommentieren.'),
('wall_comment_like', 'inhalte', 'Wall-Kommentare liken', 'Darf Wall-Kommentare liken.'),
('shoutbox_post', 'inhalte', 'Shoutbox schreiben', 'Darf in die Shoutbox schreiben.'),
('guestbook_post', 'inhalte', 'Gästebuch schreiben', 'Darf Gästebuch-Einträge schreiben.'),
('feedback_post', 'inhalte', 'Feedback posten', 'Darf Feedback-Einträge posten.'),
('feedback_like', 'inhalte', 'Feedback liken', 'Darf Feedback-Einträge liken.'),
('content.post', 'inhalte', 'Beiträge posten (Wall/Forum)', 'Allgemeines Recht zum Posten von Beiträgen.'),
('content.comment', 'inhalte', 'Kommentieren', 'Allgemeines Recht zum Kommentieren.'),
('content.upload', 'inhalte', 'Bilder hochladen', 'Darf Bilder hochladen (Wall, Profil, Chat).'),
('content.groups', 'inhalte', 'Squads/Gruppen erstellen', 'Darf Squads und Gruppen erstellen.'),
('content.forum', 'inhalte', 'Forum nutzen', 'Darf das Forum nutzen.'),
('forum_read', 'inhalte', 'Forum lesen', 'Darf das Forum lesen.'),
('forum_post', 'inhalte', 'Forum-Themen & Antworten schreiben', 'Darf Forum-Themen erstellen und antworten.'),
('links_share', 'inhalte', 'Links in Posts teilen', 'Darf Links in Beiträgen teilen.'),
('clips_share', 'inhalte', 'Clips teilen', 'Darf Clips teilen.'),
('clips_upload', 'inhalte', 'Clips hochladen', 'Darf Clips (Videos) hochladen.'),
('apk_upload', 'inhalte', 'APKs hochladen', 'Darf APK-Dateien hochladen (Freigabe durch Moderation).'),
('friends_request', 'community', 'Freundschaftsanfragen senden', 'Darf Freundschaftsanfragen senden.'),
('friends_accept', 'community', 'Freundschaftsanfragen annehmen', 'Darf Freundschaftsanfragen annehmen.'),
('nachrichten', 'community', 'Private Nachrichten schreiben', 'Darf private Nachrichten schreiben.'),
('chat_gruppen', 'community', 'Gruppen-Chats erstellen', 'Darf Gruppen-Chats erstellen.'),
('squad_create', 'community', 'Squad erstellen', 'Darf einen Squad erstellen.'),
('squad_join', 'community', 'Squad beitreten', 'Darf einem Squad beitreten.'),
('squad_search_post', 'community', 'Squad-Suche posten', 'Darf Squad-Suche-Einträge posten.'),
('lfg_post', 'community', 'LFG-Einträge posten', 'Darf „Looking for Group\"-Einträge posten.'),
('profile_customize', 'community', 'Profil anpassen', 'Darf das eigene Profil anpassen (Cover, Titel, Rahmen).'),
('profile_questions_ask', 'community', 'Profil-Fragen stellen', 'Darf anderen Mitgliedern Profil-Fragen stellen.'),
('profile_questions_answer', 'community', 'Profil-Fragen beantworten', 'Darf Profil-Fragen auf dem eigenen Profil beantworten.'),
('members_list_view', 'community', 'Mitgliederliste sehen', 'Darf die Mitgliederliste sehen.'),
('members_profiles_view', 'community', 'Profile sehen', 'Darf Mitglieder-Profile sehen.'),
('polls_vote', 'community', 'Bei Umfragen abstimmen', 'Darf bei Umfragen abstimmen.'),
('competitions_join', 'community', 'An Wettbewerben teilnehmen', 'Darf an Wettbewerben teilnehmen.'),
('events_participate', 'community', 'Events/Gewinnspiel teilnehmen', 'Darf an Events und Gewinnspielen teilnehmen.'),
('shop_kaufen', 'shop_spiele', 'Im Punkte-Shop kaufen', 'Darf Items im Punkte-Shop kaufen.'),
('games_play', 'shop_spiele', 'Mini-Spiele spielen', 'Darf Mini-Spiele spielen und Punkte sammeln.'),
('quiz_play', 'shop_spiele', 'Quiz spielen', 'Darf Quizze spielen.'),
('newsletter', 'system', 'Newsletter', 'Darf den Newsletter abonnieren.'),
('special.vip_badge', 'system', 'VIP-Badge anzeigen', 'Zeigt das VIP-Badge im Profil an.'),
('special.bypass_slowmode', 'system', 'Flood-Schutz umgehen', 'Darf den Flood-Schutz (1 Beitrag/10 s) umgehen.');

-- ============================================================
-- v7.3: Plugin-Tabellen (Advent, Frage des Tages, Tickets, Quizze,
-- Benachrichtigungs-Einstellungen, Versionsverlauf, Fehler-Alarm)
-- ============================================================
CREATE TABLE IF NOT EXISTS advent_opens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  day TINYINT UNSIGNED NOT NULL,
  year SMALLINT NOT NULL,
  reward_points INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_member_day (member_id, day, year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS daily_questions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question VARCHAR(300) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS daily_answers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  answer TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_question (question_id),
  INDEX idx_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v7.3: 30 Seed-Fragen für die Frage des Tages.
INSERT IGNORE INTO daily_questions (id, question) VALUES
(1, 'Welches Spiel spielst du gerade am liebsten?'),
(2, 'Was ist dein Lieblingsessen?'),
(3, 'Kaffee oder Tee?'),
(4, 'Welcher Film hat dich zuletzt beeindruckt?'),
(5, 'Hund oder Katze?'),
(6, 'Was hörst du gerade für Musik?'),
(7, 'Lieber Sommer oder Winter?'),
(8, 'Was war dein erstes Videospiel?'),
(9, 'Welches Spiel würdest du jedem empfehlen?'),
(10, 'Frühaufsteher oder Nachteule?'),
(11, 'Was ist dein Lieblings-Snack beim Zocken?'),
(12, 'Welches Genre spielst du am liebsten?'),
(13, 'Konsole oder PC?'),
(14, 'Was ist dein größter Gaming-Moment bisher?'),
(15, 'Welches Buch hast du zuletzt gelesen?'),
(16, 'Lieber Berge oder Meer?'),
(17, 'Was ist dein Lieblings-Emoji?'),
(18, 'Welchen Streamer schaust du am liebsten?'),
(19, 'Was machst du am liebsten am Wochenende?'),
(20, 'Welches Spiel hat die beste Musik?'),
(21, 'Pizza oder Pasta?'),
(22, 'Was ist dein Lieblings-Superheld?'),
(23, 'Welches Haustier hättest du gern?'),
(24, 'Was war dein peinlichster Gaming-Moment?'),
(25, 'Lieber Singleplayer oder Multiplayer?'),
(26, 'Welches Spiel würdest du neu auflegen, wenn du könntest?'),
(27, 'Was ist dein Lieblings-Getränk beim Streamen?'),
(28, 'Welcher Charakter aus einem Spiel bist du?'),
(29, 'Was ist dein nächstes Gaming-Ziel?'),
(30, 'Welches Event wünschst du dir als Nächstes in der Community?');

CREATE TABLE IF NOT EXISTS support_tickets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  subject VARCHAR(150) NOT NULL,
  category ENUM('allgemein', 'account', 'technik', 'sonstiges') NOT NULL DEFAULT 'allgemein',
  status ENUM('offen', 'in_arbeit', 'geschlossen') NOT NULL DEFAULT 'offen',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ticket_replies (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  message TEXT NOT NULL,
  is_staff TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ticket (ticket_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS member_quizzes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  status ENUM('wartet', 'freigegeben', 'abgelehnt') NOT NULL DEFAULT 'wartet',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS member_quiz_questions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quiz_id INT UNSIGNED NOT NULL,
  question VARCHAR(300) NOT NULL,
  answer1 VARCHAR(200) NOT NULL DEFAULT '',
  answer2 VARCHAR(200) NOT NULL DEFAULT '',
  answer3 VARCHAR(200) NOT NULL DEFAULT '',
  answer4 VARCHAR(200) NOT NULL DEFAULT '',
  correct TINYINT UNSIGNED NOT NULL DEFAULT 1,
  INDEX idx_quiz (quiz_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS member_notify_prefs (
  member_id INT UNSIGNED NOT NULL,
  type VARCHAR(50) NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (member_id, type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS content_revisions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('artikel', 'news') NOT NULL,
  item_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL DEFAULT '',
  content TEXT NOT NULL,
  created_by INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_item (kind, item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS error_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(20) NOT NULL DEFAULT 'error',
  message VARCHAR(500) NOT NULL DEFAULT '',
  file VARCHAR(255) NOT NULL DEFAULT '',
  line INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v7.3: Version setzen (setzt kein Demo zurück, ändert keine Daten).
-- HINWEIS: Kein Löschen von Live-Daten hier: Der doppelte Links-Seed
-- („Bots & Automatisierung" → github.com/rusher2510, doppelt zu „GitHub")
-- wurde nur in database.sql für Neuinstallationen entfernt. Auf der
-- Live-Seite bleibt der doppelte Eintrag stehen, bis Florian ihn im
-- Admin (Inhalte → Links) selbst löscht.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.3')
  ON DUPLICATE KEY UPDATE `value` = '7.3';
