-- rusher-website v7.7 — Migration von v7.6 auf v7.7
-- Neu: Captcha-Anbieter für die Registrierung wählbar
-- (Admin → System → Einstellungen, Abschnitt „Captcha"):
-- Keine / Mathe-Aufgabe (bisheriger Standard) / Google reCAPTCHA v2 /
-- hCaptcha / Cloudflare Turnstile, Site- und Secret-Key je Anbieter
-- getrennt gespeichert (Wechsel löscht keine Schlüssel).
--
-- Idempotent: mehrfaches Importieren ist ungefährlich, halb
-- aktualisierte Datenbanken werden vervollständigt. Keine neuen
-- Tabellen (weiter 110), keine ENUM-Änderungen — nur Einstellungen.
-- Standard bleibt die Mathe-Aufgabe (captcha_provider = 'math'),
-- das Verhalten ändert sich durch das Update also nicht. Fehlen bei
-- einem gewählten externen Anbieter die Schlüssel, fällt die
-- Registrierung automatisch auf die Mathe-Aufgabe zurück.
-- Auch per Update-Manager (ein Klick) oder install/?repair=1
-- ausführbar. Die neuen/geänderten Dateien müssen vor oder mit der
-- Migration auf den Server kopiert werden (eigene includes/config.php
-- NICHT überschreiben, Demo-Inhalte beim Update NICHT anhaken).

-- v7.7: Captcha-Einstellungen (nur anlegen, wenn sie fehlen — eigene
-- Werte und eingetragene Schlüssel bleiben erhalten).
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('captcha_provider', 'math'),
  ('captcha_recaptcha_site_key', ''),
  ('captcha_recaptcha_secret_key', ''),
  ('captcha_hcaptcha_site_key', ''),
  ('captcha_hcaptcha_secret_key', ''),
  ('captcha_turnstile_site_key', ''),
  ('captcha_turnstile_secret_key', '');

-- v7.7: Changelog-Eintrag (nur anlegen, wenn die Version noch fehlt).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.7 — Captcha-Anbieter bei der Registrierung (reCAPTCHA, hCaptcha, Turnstile)', 'Bei der Registrierung kann jetzt der Spamschutz gewählt werden (Admin → System → Einstellungen, Abschnitt „Captcha“): Mathe-Aufgabe wie bisher (Standard, kein externer Dienst), Google reCAPTCHA v2 („Ich bin kein Roboter“), hCaptcha, Cloudflare Turnstile oder kein Captcha. Site- und Secret-Key werden je Anbieter getrennt gespeichert, Secret-Keys werden im Admin nie im Klartext angezeigt. Fehlen bei einem gewählten Anbieter die Schlüssel, nutzt die Registrierung automatisch die Mathe-Aufgabe (Warnung in Einstellungen und Diagnose) — niemand wird ausgesperrt. Die Prüfung läuft serverseitig beim Anbieter; ist er nicht erreichbar, wird die Registrierung mit einer Bitte um erneuten Versuch abgelehnt. Die Content-Security-Policy erlaubt die Anbieter-Quellen nur, solange ein externer Anbieter aktiv ist. Datenschutz-Hinweis: Externe Anbieter laden ein Skript im Browser des Besuchers und erhalten u. a. die IP-Adresse — bitte in der Datenschutzerklärung erwähnen.', '7.7', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.7');

-- v7.7: Version setzen — bewusst als LETZTE Anweisung, damit nach
-- einer fehlgeschlagenen Migration nie die neue Version angezeigt
-- wird (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.7')
  ON DUPLICATE KEY UPDATE `value` = '7.7';
