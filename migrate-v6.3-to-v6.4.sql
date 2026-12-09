-- rusher-website v6.4 — Migration von v6.3 auf v6.4
-- Neue Spalten totp_secret / totp_enabled / totp_backup_codes in users
-- (Admin-2FA, Pflicht) und members (Mitglieder-2FA, optional), neue
-- Tabellen login_attempts / login_history (Brute-Force-Sperre + Verlauf),
-- user_sessions (Sitzungen), admin_audit_log (Audit-Log) und flood_log
-- (Flood-Schutz). Keine bestehenden Daten werden geändert oder gelöscht.
-- Hinweis: Für ein Update ist diese Datei NICHT nötig — v6.4-Dateien über
-- die alten kopieren (eigene includes/config.php NICHT überschreiben) und
-- install/?repair=1 aufrufen; der Installer legt fehlende Tabellen/Spalten
-- selbst an und setzt site_version = '6.4'. Alternativ diese Datei importieren.
-- Nach dem Update: 2FA im Admin-Panel unter System → Sicherheit einrichten.

-- 2FA (TOTP) für Admins (users) und Mitglieder (members).
ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_secret VARCHAR(64) NULL DEFAULT NULL AFTER password_hash;
ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER totp_secret;
ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_backup_codes TEXT NULL DEFAULT NULL AFTER totp_enabled;
ALTER TABLE members ADD COLUMN IF NOT EXISTS totp_secret VARCHAR(64) NULL DEFAULT NULL AFTER password_hash;
ALTER TABLE members ADD COLUMN IF NOT EXISTS totp_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER totp_secret;
ALTER TABLE members ADD COLUMN IF NOT EXISTS totp_backup_codes TEXT NULL DEFAULT NULL AFTER totp_enabled;

-- Login-Versuche (Brute-Force-Sperre) + Login-Verlauf.
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  success TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user_time (username, created_at),
  INDEX idx_ip_time (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS login_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_type ENUM('admin', 'member') NOT NULL DEFAULT 'member',
  user_id INT UNSIGNED NULL DEFAULT NULL,
  username VARCHAR(50) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  user_agent VARCHAR(255) NOT NULL DEFAULT '',
  success TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_type_time (user_type, created_at),
  INDEX idx_user (username, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sitzungen (bei Login angelegt, bei Logout gelöscht, nach 30 Tagen bereinigt).
CREATE TABLE IF NOT EXISTS user_sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_type ENUM('admin', 'member') NOT NULL DEFAULT 'member',
  user_id INT UNSIGNED NOT NULL,
  session_token CHAR(64) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  user_agent VARCHAR(255) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_user (user_type, user_id),
  INDEX idx_activity (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Audit-Log für Admin-Aktionen.
CREATE TABLE IF NOT EXISTS admin_audit_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id INT UNSIGNED NOT NULL DEFAULT 0,
  admin_username VARCHAR(50) NOT NULL DEFAULT '',
  action VARCHAR(100) NOT NULL DEFAULT '',
  details VARCHAR(500) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_admin_time (admin_username, created_at),
  INDEX idx_action_time (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Flood-Log (Wall/Shoutbox/Feedback/Gästebuch: 1 je 10 s; Registrierung: 3 je Stunde je IP).
CREATE TABLE IF NOT EXISTS flood_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  scope VARCHAR(30) NOT NULL DEFAULT '',
  actor_key VARCHAR(100) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_scope_key (scope, actor_key, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO settings (`key`, `value`) VALUES ('site_version', '6.4')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
