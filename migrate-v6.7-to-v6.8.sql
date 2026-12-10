-- rusher-website v6.8 — Migration von v6.7 auf v6.8
-- Neu: Diagnose-Selbsttest (admin/diagnose.php), Sicherheits-Checkliste
-- (admin/sicherheit.php), Mitglieder-Inline-Aktionen mit Chat-Sperre /
-- Verifizierung / Shadow-Ban (members.chat_banned, verified,
-- shadow_banned), feinere Berechtigungs-Schlüssel, Meldungen nach Typ
-- mit Tabs + Mod-Log (admin/modlog.php), Bereinigung
-- (admin/bereinigung.php), Feature-Schalter (admin/features.php),
-- Plugin-System (admin/plugins.php, plugins/<slug>/), 5 Saison-Themes
-- (weihnachten, halloween, sommer, winter, fruehling), Besucher-Statistik
-- (visitor_stats), Empfehlungsprogramm (members.referred_by, +25 Punkte).
-- BUGFIX: Update-Manager — 'release-assets.githubusercontent.com' zur
-- Download-Whitelist in includes/update.php (GitHubs browser_download_url
-- leitet dorthin weiter; v6.6/v6.7 brachen in Schritt 2 ab).
-- Keine bestehenden Daten werden geändert oder gelöscht.
-- Hinweis: Für ein Update ist diese Datei NICHT nötig — v6.8-Dateien
-- über die alten kopieren (eigene includes/config.php NICHT
-- überschreiben) und install/?repair=1 aufrufen; der Installer legt
-- die neuen Tabellen/Spalten selbst an und setzt site_version = '6.8'.
-- WICHTIG: Wer von v6.6/v6.7 per Update-Manager (System → Update) auf
-- v6.8 will, braucht VORHER die gepatchte includes/update.php aus dem
-- v6.8-Paket (Whitelist-Fix), weil der Updater der ALTEN Version den
-- Download macht — sonst manuell per ZIP/Repair auf v6.8.
-- Alternativ diese Datei importieren. Danach im Browser einmal hart
-- neu laden (Strg+F5) — alle CSS/JS-Links tragen jetzt ?v=6.8.

-- ============================================================
-- v6.8: Diagnose, Sicherheit, Moderation, Features & Plugins
-- ============================================================
-- Neu: members.chat_banned / verified / shadow_banned / referred_by;
-- Besucher-Statistik (visitor_stats); Meldungs-Typen 'gruppe' +
-- 'nachricht'; 13 feinere Berechtigungs-Schlüssel (admin.settings,
-- admin.users, moderate.*, content.*, special.*); Feature-Schalter
-- als Settings (feature_*, Standard siehe unten, INSERT IGNORE damit
-- ein Repair-Lauf bestehende Einstellungen NICHT zurücksetzt);
-- Wortfilter-Wörter + Custom-CSS als Settings; aktive Plugins als
-- Setting 'active_plugins' (JSON, Standard leer); site_version 6.8.
-- BUGFIX: Update-Manager — 'release-assets.githubusercontent.com'
-- zur Download-Whitelist in includes/update.php hinzugefügt (GitHubs
-- browser_download_url leitet dorthin weiter; v6.6/v6.7 brachen in
-- Schritt 2 mit „nicht erlaubter Host" ab). Wer von v6.6/v6.7 per
-- Update-Manager auf v6.8 will, braucht VORHER die gepatchte
-- includes/update.php (Whitelist-Fix), weil der Updater der ALTEN
-- Version den Download macht — sonst manuell per ZIP/Repair auf v6.8.
-- Keine bestehenden Daten werden geändert oder gelöscht.

-- v6.8: Mitglieder-Spalten — Chat-Sperre, Verifizierung, Shadow-Ban,
-- Werber (Empfehlungsprogramm, members.referred_by).
ALTER TABLE members ADD COLUMN IF NOT EXISTS chat_banned TINYINT(1) NOT NULL DEFAULT 0 AFTER banned_by_admin_id;
ALTER TABLE members ADD COLUMN IF NOT EXISTS verified TINYINT(1) NOT NULL DEFAULT 0 AFTER chat_banned;
ALTER TABLE members ADD COLUMN IF NOT EXISTS shadow_banned TINYINT(1) NOT NULL DEFAULT 0 AFTER verified;
ALTER TABLE members ADD COLUMN IF NOT EXISTS referred_by INT UNSIGNED NULL DEFAULT NULL AFTER shadow_banned;

-- v6.8: Besucher-Statistik — Besuche je Tag (einmal je Sitzung und Tag).
CREATE TABLE IF NOT EXISTS visitor_stats (
  `date` DATE NOT NULL PRIMARY KEY,
  visits INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v6.8: Meldungen auch für Gruppen/Squads und Private Nachrichten.
ALTER TABLE reports MODIFY target_type ENUM('profil', 'gaestebuch', 'wall', 'feedback', 'frage', 'forum_thema', 'forum_antwort', 'gruppe', 'nachricht') NOT NULL;

-- v6.8: Feinere Berechtigungs-Schlüssel — Admin + Mod: alle; VIP:
-- content.* + special.vip_badge (keine Moderation, kein Admin);
-- Member: content.* (keine Moderation, kein Admin, kein VIP-Badge);
-- Gast/Gesperrt: keine (wie bisher nur quiz_play + newsletter für Gast).
INSERT IGNORE INTO group_permissions (group_id, permission_key, allowed) VALUES
(1, 'admin.settings', 1), (1, 'admin.users', 1),
(1, 'moderate.reports', 1), (1, 'moderate.ban', 1), (1, 'moderate.chat', 1), (1, 'moderate.delete', 1),
(1, 'content.post', 1), (1, 'content.comment', 1), (1, 'content.upload', 1), (1, 'content.groups', 1), (1, 'content.forum', 1),
(1, 'special.vip_badge', 1), (1, 'special.bypass_slowmode', 1),
(2, 'moderate.reports', 1), (2, 'moderate.ban', 1), (2, 'moderate.chat', 1), (2, 'moderate.delete', 1),
(2, 'content.post', 1), (2, 'content.comment', 1), (2, 'content.upload', 1), (2, 'content.groups', 1), (2, 'content.forum', 1),
(2, 'special.vip_badge', 1),
(3, 'content.post', 1), (3, 'content.comment', 1), (3, 'content.upload', 1), (3, 'content.groups', 1), (3, 'content.forum', 1),
(3, 'special.vip_badge', 1),
(4, 'content.post', 1), (4, 'content.comment', 1), (4, 'content.upload', 1), (4, 'content.groups', 1), (4, 'content.forum', 1);

-- v6.8: Feature-Schalter (INSERT IGNORE — ein Repair-Lauf setzt vom
-- Admin geänderte Schalter NICHT zurück). wartungsmodus ist kein
-- feature_*-Setting, sondern das bestehende maintenance_mode.
-- darkmode_toggle + push sind nur „in Vorbereitung" (kein Setting).
INSERT IGNORE INTO settings (`key`, `value`) VALUES
('feature_broadcast_ticker', '1'),
('feature_countdown', '1'),
('feature_online_zaehler', '1'),
('feature_wochen_statistik', '1'),
('feature_wortfilter', '0'),
('feature_rate_limit', '1'),
('feature_auto_mod', '0'),
('feature_empfehlungsprogramm', '1'),
('feature_besucher_statistik', '1'),
('feature_konfetti', '1'),
('feature_custom_css', '0'),
('wortfilter_woerter', ''),
('custom_css', ''),
('active_plugins', '[]');

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '6.8')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
