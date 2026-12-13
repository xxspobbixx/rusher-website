-- rusher-website v7.6 — Migration von v7.5 auf v7.6
-- Neu: (8) E-Mail-Bestätigung bei der Registrierung, (9) QR-Code für
-- die 2FA-Einrichtung (Admin + Mitglieder, Inline-SVG aus
-- includes/qr.php, Secret/otpauth-URL bleiben Fallback),
-- (10) Willkommens-Ablauf für neue Mitglieder (Checkliste mit
-- einmaliger Punkte-Belohnung, ersetzt die alte v7.0-Onboarding-Liste).
--
-- Idempotent: mehrfaches Importieren ist ungefährlich, halb
-- aktualisierte Datenbanken werden vervollständigt. Keine
-- ENUM-Änderungen (Benachrichtigung nutzt den bestehenden Typ
-- 'badge'). Neue Tabelle: email_confirmations (110 statt 109).
-- Auch per Update-Manager (ein Klick) oder install/?repair=1
-- ausführbar. Die neuen/geänderten Dateien müssen vor oder mit der
-- Migration auf den Server kopiert werden (eigene includes/config.php
-- NICHT überschreiben, Demo-Inhalte beim Update NICHT anhaken).
--
-- Bestandsschutz E-Mail-Bestätigung: email_confirmed_at hat den
-- Standard CURRENT_TIMESTAMP — alle vorhandenen Mitglieder bekommen
-- beim Anlegen der Spalte automatisch einen Zeitstempel (= bestätigt),
-- niemand wird ausgesperrt. Nur die Registrierung schreibt
-- ausdrücklich NULL, solange die Bestätigung aussteht. Das
-- Grandfather-UPDATE unten fängt zusätzlich den Fall ab, dass die
-- Spalte schon halb angelegt war (NULL-Werte) — es läuft nur ein
-- einziges Mal (Flag v76_email_grandfather_done), damit ein späterer
-- Repair-Lauf keine echt unbestätigten Konten bestätigt.

-- v7.6: Spalten für E-Mail-Bestätigung + Willkommens-Ablauf.
ALTER TABLE members ADD COLUMN IF NOT EXISTS email_confirmed_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP AFTER email;
ALTER TABLE members ADD COLUMN IF NOT EXISTS welcome_dismissed_at DATETIME NULL DEFAULT NULL AFTER email_confirmed_at;
ALTER TABLE members ADD COLUMN IF NOT EXISTS welcome_completed_at DATETIME NULL DEFAULT NULL AFTER welcome_dismissed_at;

-- v7.6: Bestätigungs-Tokens (nur SHA-256-Hash, 48 Stunden gültig,
-- einmalig — wie password_resets).
CREATE TABLE IF NOT EXISTS email_confirmations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  token_hash VARCHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_member (member_id),
  INDEX idx_hash (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v7.6: Bestand einmalig als bestätigt markieren (nur beim ersten
-- Lauf, s. Kopfkommentar). Admins (users) sind nicht betroffen.
UPDATE members SET email_confirmed_at = NOW()
WHERE email_confirmed_at IS NULL
  AND NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'v76_email_grandfather_done');

-- v7.6: Einstellungen (nur anlegen, wenn sie fehlen — eigene Werte
-- bleiben). E-Mail-Bestätigung Standard AN, Willkommens-Ablauf
-- Standard AN mit +50 Punkten, Absender leer = noreply@Seiten-Host.
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('email_confirmation_enabled', '1'),
  ('mail_from', ''),
  ('welcome_enabled', '1'),
  ('welcome_points', '50'),
  ('v76_email_grandfather_done', '1');

-- v7.6: Changelog-Eintrag (nur anlegen, wenn die Version noch fehlt).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.6 — E-Mail-Bestätigung, QR-Code für 2FA, Willkommens-Ablauf', 'E-Mail-Bestätigung bei der Registrierung (Standard an, im Admin unter System → Einstellungen abschaltbar): Neue Mitglieder bekommen eine Bestätigungsmail mit 48-Stunden-Link und können sich erst nach dem Bestätigen einloggen; „Bestätigungsmail erneut senden“ mit Rate-Limit, Admins sehen den Bestätigungs-Status in der Mitgliederliste und können manuell bestätigen. Bestehende Mitglieder sind automatisch bestätigt — niemand wird ausgesperrt. QR-Code für die 2FA-Einrichtung (Admin und Mitglieder): Der Code wird als Inline-SVG auf der Seite erzeugt, Secret und otpauth-URL bleiben als Fallback. Willkommens-Ablauf für neue Mitglieder: Checkliste (Profil mit Avatar und Bio, erster Wall-Beitrag, Freund hinzufügen, Squad, Forum-Vorstellung) auf Startseite, Profil und Wall, nur in den ersten 30 Tagen, ausblendbar, mit einmalig +50 Punkten und Benachrichtigung beim Abschluss (Punkte im Admin einstellbar).', '7.6', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.6');

-- v7.6: Version setzen — bewusst als LETZTE Anweisung, damit nach
-- einer fehlgeschlagenen Migration nie die neue Version angezeigt
-- wird (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.6')
  ON DUPLICATE KEY UPDATE `value` = '7.6';
