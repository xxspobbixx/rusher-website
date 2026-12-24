-- v8.4.0 -> v8.5.0 Startseiten-Redesign (Status-Karten Minecraft/
-- Discord, Hero, Twitch-Live-Banner, Wall-Vorschau nur fuer
-- Mitglieder, Projekte/Artikel, Event-Countdown, Community-
-- Zahlen + Top 5, Level/XP/Quests). Kein Schema-Wechsel
-- (128 Tabellen), idempotent, Version zuletzt.
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.5.0 — Startseite neu: Status-Karten, Wall-Vorschau & Premium-Design', 'Die Startseite ist komplett neu aufgebaut: Oben zeigen zwei Status-Karten den Minecraft-Server (online/offline, Spieler, Version, Ping, Adresse mit Kopier-Knopf — Daten aus dem Plugin „Spielserver-Status") und den Discord-Server (Online-Zahl, Mitglieder, Beitreten-Knopf — Daten aus dem Plugin „Discord-Widget"); die alten Plugin-Karten erscheinen nicht mehr doppelt. Darunter der Hero „Hey, ich bin rusher2510." mit Mitgliederzahl, ein Twitch-Banner nur wenn der Kanal wirklich live ist, die neuesten Wall-Beiträge mit Bild/Clip/Reaktionen/Hashtags (nur für Mitglieder — Gäste sehen einen Teaser mit Login-Knopf), neueste Projekte und Artikel als Karten, das nächste Event mit Countdown, Community-Zahlen mit Top 5 der Woche (Gäste sehen nur die XP-Werte, keine Namen) und für Mitglieder die eigene Level/XP/Quest-Übersicht. Design: Violett #7C3AED → Blau-Verläufe, runde Karten, dezente Schatten, hell und dunkel, mobil kompakt. Das Weihnachts-Theme bleibt aktiv und integriert (Merry-Christmas-Schriftzug kompakt im Hero, Girlande, Schneefall). Jeder Bereich ist in Admin → Einstellungen einzeln abschaltbar. Kein Schema-Wechsel (128 Tabellen).', '8.5.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.5.0');

-- Startseiten-Bereiche: Standard alle an (nur setzen, wenn nie gespeichert).
INSERT INTO settings (`key`, `value`) VALUES ('home_show_status', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_hero', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_twitch', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_wall', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_projects', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_articles', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_event', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_community', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;
INSERT INTO settings (`key`, `value`) VALUES ('home_show_news', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.5.0')
  ON DUPLICATE KEY UPDATE `value` = '8.5.0';
