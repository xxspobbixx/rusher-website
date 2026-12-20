-- rusher-website v7.9.1 — Hotfix: Mobiles Menü repariert
-- Das Menü-Overlay lag in <header>; dessen backdrop-filter macht den
-- Header zum Bezugsrahmen für position:fixed, das Overlay war nur
-- headerhoch und der Rest lag transparent über der Seite. Fix rein
-- in HTML/CSS/JS, Datenbank: nur Changelog + Version. Idempotent,
-- keine neuen Tabellen (114), keine ENUM-Änderungen. Eigene
-- includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.9.1 — Hotfix: Mobiles Menü repariert', 'Das mobile Menü-Overlay war kaputt: Es lag im Kopfbereich, dessen Weichzeichner-Effekt das Overlay auf Header-Höhe begrenzt hat — der Rest lag transparent über der Seite, Kacheln waren abgeschnitten und das Banner schien durch. Das Menü ist jetzt ein echtes Vollbild-Overlay mit deckendem Hintergrund, eigener Scrollfläche und Scroll-Sperre für die Seite dahinter. Keine neuen Tabellen, keine Einstellungen geändert.', '7.9.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.9.1');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.9.1')
  ON DUPLICATE KEY UPDATE `value` = '7.9.1';
