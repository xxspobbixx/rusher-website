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

-- rusher-website v7.9.2 — Hotfix: APK-/Store-Upload
-- Fehlerursachen behoben: Datei > post_max_size ergab nur
-- „Ungültiges CSRF-Token“ (PHP verwirft dann $_POST/$_FILES);
-- Admin-Store legte Eintrag vor Datei-Prüfung an und neue Einträge
-- waren standardmäßig „versteckt“ (Store wirkte leer); fehlende
-- zip-Erweiterung blockierte APK-Upload komplett. Fix in PHP,
-- Datenbank: nur Changelog + Version. Idempotent, keine neuen
-- Tabellen (114), keine ENUM-Änderungen. Eigene
-- includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.9.2 — Hotfix: APK-/Store-Upload', 'Upload-Fehler sind jetzt klar: Ist eine Datei größer als das Server-Limit (post_max_size), gab es vorher nur „Ungültiges CSRF-Token“ oder stilles Neuladen — jetzt steht da genau, welches Limit zu klein ist. Der Admin-Store prüft die Datei vor dem Anlegen (kein leerer versteckter Eintrag mehr), neue Einträge sind standardmäßig öffentlich statt versteckt, das effektive Upload-Limit wird angezeigt, Upload-Ordner werden bei Bedarf angelegt, und APK-Upload geht auch ohne PHP-zip-Erweiterung (mit Warnung statt Abbruch).', '7.9.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.9.2');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.9.2')
  ON DUPLICATE KEY UPDATE `value` = '7.9.2';

-- rusher-website v7.9.3 — Hotfix: Store-Eintrag löschen
-- Gelöschte Store-Einträge aus den APK-Downloads kamen immer wieder,
-- weil storeSyncApks() sie bei jedem Aufruf neu angelegt hat.
-- Neue Tombstone-Tabelle store_sync_excluded (114 -> 115 Tabellen),
-- Sync respektiert sie. Idempotent, keine ENUM-Änderungen. Eigene
-- includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.

CREATE TABLE IF NOT EXISTS store_sync_excluded (
  apk_id INT UNSIGNED PRIMARY KEY,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.9.3 — Hotfix: Store-Eintrag löschen', 'Gelöschte Store-Einträge, die aus den APK-Downloads übernommen wurden, kamen beim nächsten Seitenaufruf immer wieder zurück, weil die automatische Übernahme sie neu angelegt hat. Jetzt merkt sich die Seite gelöschte Einträge (neue Tabelle store_sync_excluded) und legt sie nicht wieder an. Die APK selbst bleibt unter APK-Downloads bestehen. Wird eine APK dort gelöscht, verschwindet auch ihr Store-Eintrag.', '7.9.3', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.9.3');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.9.3')
  ON DUPLICATE KEY UPDATE `value` = '7.9.3';
