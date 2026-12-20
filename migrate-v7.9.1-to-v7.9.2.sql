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
