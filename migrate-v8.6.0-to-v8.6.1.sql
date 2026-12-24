-- v8.6.0 -> v8.6.1 Punkte-Shop Mobile-Overflow-Fix (nur CSS:
-- Grid-Spalten minmax(0,1fr), min-width:0, Filter-Leiste scrollt,
-- Karten/Buttons passen auf 360/390px). Kein Schema-Wechsel,
-- idempotent: Changelog nur einmal, Version zuletzt.
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.6.1 — Punkte-Shop mobil + Glücksrad repariert', 'Die Karten im Punkte-Shop (Guthaben, Level, Tägliches Gratis-Item, Aktuelle Booster) liefen auf dem Handy rechts aus dem Bild. Ursache waren Grid-Spalten ohne Mindestbreiten-Grenze, die von breiten Inhalten wie der Filter-Leiste über die Bildschirmbreite gedrückt wurden. Jetzt bleiben alle Shop-Karten innerhalb der Bildschirmbreite, die Filter-Leiste scrollt seitlich und Item-Karten, Suche und Knöpfe passen auch auf schmale Displays (360/390 px). Außerdem ist das Glücksrad repariert: 8 gleich große Segmente (2, 5, 10, 15, 25, 50, 100, JACKPOT 250) mit klarer Beschriftung, Zeiger oben, und die Dreh-Animation landet jetzt exakt auf dem vom Server bestimmten Ergebnis-Segment statt zufällig. Nur CSS/Anzeige, kein Schema-Wechsel (129 Tabellen).', '8.6.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.6.1');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.6.1')
  ON DUPLICATE KEY UPDATE `value` = '8.6.1';
