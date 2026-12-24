-- v8.3.2 -> v8.4.0 Weihnachts-Theme modernisiert + aktiviert
-- (Tannengruen/Rot/Gold, Glas-Karten, Lichterkette, Merry-Christmas-
-- Schriftzug, Schneefall, Advent-Tuerchen 24 leuchtet).
-- Kein Schema-Wechsel (128 Tabellen). Das Update aktiviert das
-- Weihnachts-Theme; zurueck geht es in Admin -> System -> Themes
-- ueber "Aktivieren" beim Primetime-Theme.
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.4.0 — Weihnachts-Theme modernisiert + aktiviert', 'Das Weihnachts-Theme ist komplett aufgefrischt und wird mit diesem Update automatisch aktiviert: Tannengrün, Rot und Gold statt altem Violett, Glas-Karten, hell und dunkel lesbar, auch auf dem Handy. Im Header hängt eine Girlande mit blinkenden Lichtern, das Logo trägt eine Weihnachtsmütze und daneben steht klein „Merry Christmas“. Auf der Startseite begrüßt ein großer Merry-Christmas-Schriftzug mit „Frohe Weihnachten von Rusher2510“, im Footer gibt es Ornamente und den Gruß noch einmal. Sanfter Schneefall rieselt über die Seite (max. 70 Flocken, pausiert bei verstecktem Tab, aus bei reduzierter Bewegung, nicht im Clips-Feed und nicht über dem Story-Viewer) — abschaltbar in Admin → System → Themes. Buttons, Badges, Wall, Clips und Chat bekommen festliche Akzente, Türchen 24 im Adventskalender leuchtet golden. Zurück zum normalen Design: Admin → System → Themes → Primetime aktivieren. Kein Schema-Wechsel (128 Tabellen).', '8.4.0', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.4.0');

-- Schneefall-Standard (nur setzen, wenn noch nie gespeichert).
INSERT INTO settings (`key`, `value`) VALUES ('christmas_snow', '1')
  ON DUPLICATE KEY UPDATE `value` = `value`;

-- Weihnachts-Theme aktivieren (Florian-Wunsch zu Weihnachten).
INSERT INTO settings (`key`, `value`) VALUES ('active_theme', 'weihnachten')
  ON DUPLICATE KEY UPDATE `value` = 'weihnachten';

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.4.0')
  ON DUPLICATE KEY UPDATE `value` = '8.4.0';
