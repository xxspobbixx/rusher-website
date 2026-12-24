-- v8.9.2 -> v9.0.0: SMTP-Kern + Test-Mail + unbestätigte Konten,
-- 2FA-Pflicht + Sicherheits-Status, automatische Backups mit Cron,
-- Stream-Termin-Karte, Chat-Pin, Profil-Tabs, 6 neue Themes als Dateien
-- (Neon Arcade, Pixel Quest, Community Hub, Creator Blog, Cyberpunk
-- Overdrive, Streamer Nature; aktives Theme bleibt unverändert).
-- Idempotent, Version zuletzt.
ALTER TABLE chat_rooms ADD COLUMN IF NOT EXISTS pinned_message_id INT UNSIGNED NULL DEFAULT NULL AFTER is_locked;
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('smtp_host', ''), ('smtp_port', '587'), ('smtp_encryption', 'tls'),
  ('smtp_username', ''), ('smtp_password', ''),
  ('admin_2fa_required', '0'),
  ('backup_schedule_enabled', '0'), ('backup_interval', 'daily'), ('backup_retention', '7'),
  ('stream_next_title', ''), ('stream_next_at', '');
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.0.0 — SMTP, 2FA-Pflicht, Backups, Stream-Karte, Chat-Pin, Profil-Tabs', 'Admin → E-Mail & SMTP: Kern-SMTP einrichten (Host, Port, STARTTLS/SSL, Benutzer, Passwort, Absender), Test-Mail senden, Status und Warnung bei aktiver E-Mail-Bestätigung ohne SMTP, unbestätigte Konten erneut anschreiben oder manuell bestätigen. Sicherheit: Status-Karte mit 2FA-Stand aller Admins, Backup-Codes und Fehl-Logins der letzten 24 Stunden, 2FA-Pflicht für Panel-Admins einschaltbar. Admin → Backups: automatische Backups täglich/wöchentlich mit Aufbewahrung, Cron-URL, manuelles Backup, Liste mit Download, Datenbank-Wiederherstellung mit Bestätigung und Sicherheits-Backup davor. Startseite: Stream-Karte zeigt LIVE oder den nächsten Stream-Termin mit Countdown (Admin → Einstellungen). Chat: Moderatoren/Admins können eine Nachricht pro Raum anpinnen (Chat-Seite und Chat-Leiste synchron), Bearbeiten/Zitieren/Reaktionen wie bisher. Profil: Tabs Übersicht, Wall, Galerie, Badges und Aktivitäten mit Deep-Links.', '9.0.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.0.0');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).

-- v9.0.0: Länder-/VPN-Sperre Cache + Log (nur IP-Hash, Standard AUS)
CREATE TABLE IF NOT EXISTS ip_guard_cache (
  ip_hash CHAR(64) NOT NULL PRIMARY KEY, country_code VARCHAR(2) NOT NULL DEFAULT '',
  country_name VARCHAR(100) NOT NULL DEFAULT '', proxy TINYINT(1) NOT NULL DEFAULT 0,
  hosting TINYINT(1) NOT NULL DEFAULT 0, checked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ip_guard_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ip_hash CHAR(64) NOT NULL DEFAULT '',
  reason VARCHAR(20) NOT NULL DEFAULT '', country_code VARCHAR(2) NOT NULL DEFAULT '',
  scope VARCHAR(20) NOT NULL DEFAULT 'site', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO settings (`key`, value) VALUES
 ('ip_guard_country_enabled','0'),('ip_guard_country_mode','block'),('ip_guard_countries',''),('ip_guard_country_scopes','site'),
 ('ip_guard_vpn_enabled','0'),('ip_guard_vpn_sensitivity','vpn'),('ip_guard_vpn_scopes','site'),
 ('ip_guard_whitelist_ips',''),('ip_guard_whitelist_members','');

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.0.0')
  ON DUPLICATE KEY UPDATE `value` = '9.0.0';
