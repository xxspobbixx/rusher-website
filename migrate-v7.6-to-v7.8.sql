-- rusher-website v7.8 — Migration von v7.6 auf v7.8 (überspringt v7.7 — Captcha-Funktion und -Einstellungen sind enthalten, Standard bleibt die Mathe-Aufgabe)
-- Neu: Wall-Redesign (Layout wie das Modell test.srv-src.de, nur
-- Design-Vorbild): Stories-Reihe mit Ring, zweifarbiger Titel,
-- Composer-Karte, Sidebar-Widgets (Tägliche Quests mit Fortschritt,
-- Top 5 Mitglieder, Trends aus echten Hashtags), Beitrags-Karten mit
-- Online-Punkt, Angepinnt-Badge, Level-Pille, Hashtag-Chips und
-- runden Reaktions-Buttons. Moderatoren/Admins können Beiträge
-- anpinnen (neue Spalte wall_posts.is_pinned, angepinnte Beiträge
-- stehen oben). Alle bisherigen Wall-Funktionen bleiben erhalten.
--
-- Idempotent: mehrfaches Importieren ist ungefährlich, halb
-- aktualisierte Datenbanken werden vervollständigt. Keine neuen
-- Tabellen (weiter 110), keine ENUM-Änderungen — nur eine neue
-- Spalte, Einstellungen und Changelog-Einträge.
-- Auch per Update-Manager (ein Klick) oder install/?repair=1
-- ausführbar. Die neuen/geänderten Dateien müssen vor oder mit der
-- Migration auf den Server kopiert werden (eigene includes/config.php
-- NICHT überschreiben, Demo-Inhalte beim Update NICHT anhaken).

-- v7.8: Angepinnte Wall-Beiträge (0 = normal, 1 = angepinnt).
ALTER TABLE wall_posts ADD COLUMN IF NOT EXISTS is_pinned TINYINT(1) NOT NULL DEFAULT 0 AFTER anonymous;

-- v7.7-Einstellungen nachziehen, falls sie fehlen (Update direkt von
-- v7.6 auf v7.8 überspringt v7.7 — die Captcha-Funktion ist in den
-- v7.8-Dateien enthalten, Standard bleibt die Mathe-Aufgabe).
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('captcha_provider', 'math'),
  ('captcha_recaptcha_site_key', ''),
  ('captcha_recaptcha_secret_key', ''),
  ('captcha_hcaptcha_site_key', ''),
  ('captcha_hcaptcha_secret_key', ''),
  ('captcha_turnstile_site_key', ''),
  ('captcha_turnstile_secret_key', '');

-- v7.7: Changelog-Eintrag nachziehen (nur anlegen, wenn er fehlt).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.7 — Captcha-Anbieter bei der Registrierung (reCAPTCHA, hCaptcha, Turnstile)', 'Bei der Registrierung kann jetzt der Spamschutz gewählt werden (Admin → System → Einstellungen, Abschnitt „Captcha“): Mathe-Aufgabe wie bisher (Standard, kein externer Dienst), Google reCAPTCHA v2 („Ich bin kein Roboter“), hCaptcha, Cloudflare Turnstile oder kein Captcha. Site- und Secret-Key werden je Anbieter getrennt gespeichert, Secret-Keys werden im Admin nie im Klartext angezeigt. Fehlen bei einem gewählten Anbieter die Schlüssel, nutzt die Registrierung automatisch die Mathe-Aufgabe (Warnung in Einstellungen und Diagnose) — niemand wird ausgesperrt. Die Prüfung läuft serverseitig beim Anbieter; ist er nicht erreichbar, wird die Registrierung mit einer Bitte um erneuten Versuch abgelehnt. Die Content-Security-Policy erlaubt die Anbieter-Quellen nur, solange ein externer Anbieter aktiv ist. Datenschutz-Hinweis: Externe Anbieter laden ein Skript im Browser des Besuchers und erhalten u. a. die IP-Adresse — bitte in der Datenschutzerklärung erwähnen.', '7.7', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.7');

-- v7.8: Changelog-Eintrag (nur anlegen, wenn die Version noch fehlt).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.8 — Wall-Redesign: Stories, Quests, Top 5, Trends, angepinnte Beiträge', 'Die Wall sieht jetzt aus wie im Modell: Stories-Reihe mit Farb-Ring und „Deine Story“, großer zweifarbiger Titel „Community Wall“, Composer-Karte mit Avatar, Level, Formatierungs-Leiste und Verlauf-„Posten“-Knopf, daneben (auf dem Handy darunter) die Widgets „Tägliche Quests“ mit Fortschrittsbalken, „Top 5 Mitglieder“ und „Trends“ mit den häufigsten Hashtags der letzten 30 Tage. Beitrags-Karten zeigen einen grünen Online-Punkt, eine Level-Pille (Lvl + XP), Hashtag-Chips und runde Reaktions-Buttons; Kommentare stehen direkt unter jedem Beitrag. Neu: Moderatoren und Admins können Beiträge über das ⋯-Menü anpinnen — angepinnte Beiträge stehen oben und tragen ein gelbes „Angepinnt“-Badge. Alle bisherigen Funktionen (Posten mit Bild/Video/anonym/Entwurf, Reaktionen, Repost, Merken, Teilen, Kommentare, Melden, Filter) bleiben erhalten, die Wall bleibt nur für eingeloggte Mitglieder sichtbar.', '7.8', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.8');

-- v7.8: Version setzen — bewusst als LETZTE Anweisung, damit nach
-- einer fehlgeschlagenen Migration nie die neue Version angezeigt
-- wird (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.8')
  ON DUPLICATE KEY UPDATE `value` = '7.8';
