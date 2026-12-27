-- v9.3.1 -> v9.3.2: GitHub-Benutzername korrigiert.
-- Florian heißt auf GitHub xxspobbixx, nicht rusher2510.
-- Korrigiert alle Varianten (http/https, www., Groß-/Kleinschreibung,
-- mit/ohne Pfad dahinter) in Einstellungen, Links, Projekten,
-- Partner-Websites und im Profil des Mitglieds Rusher2510.
-- Idempotent, Version bewusst als LETZTE Anweisung.

UPDATE settings
SET `value` = REGEXP_REPLACE(`value`, '(?i)(https?://)?(www\.)?github\.com/rusher2510(?=/|$|[?#])', 'https://github.com/xxspobbixx')
WHERE `value` REGEXP '(?i)(https?://)?(www\.)?github\.com/rusher2510(/|$|[?#])';

UPDATE links
SET url = REGEXP_REPLACE(url, '(?i)(https?://)?(www\.)?github\.com/rusher2510(?=/|$|[?#])', 'https://github.com/xxspobbixx')
WHERE url REGEXP '(?i)(https?://)?(www\.)?github\.com/rusher2510(/|$|[?#])';

UPDATE projects
SET url = REGEXP_REPLACE(url, '(?i)(https?://)?(www\.)?github\.com/rusher2510(?=/|$|[?#])', 'https://github.com/xxspobbixx')
WHERE url REGEXP '(?i)(https?://)?(www\.)?github\.com/rusher2510(/|$|[?#])';

UPDATE partners
SET website_url = REGEXP_REPLACE(website_url, '(?i)(https?://)?(www\.)?github\.com/rusher2510(?=/|$|[?#])', 'https://github.com/xxspobbixx')
WHERE website_url REGEXP '(?i)(https?://)?(www\.)?github\.com/rusher2510(/|$|[?#])';

UPDATE members
SET github_url = REGEXP_REPLACE(github_url, '(?i)(https?://)?(www\.)?github\.com/rusher2510(?=/|$|[?#])', 'https://github.com/xxspobbixx')
WHERE LOWER(username) = 'rusher2510'
  AND github_url REGEXP '(?i)(https?://)?(www\.)?github\.com/rusher2510(/|$|[?#])';

-- Falls die GitHub-URL ganz fehlt/leer ist: korrekten Standard setzen.
INSERT INTO settings (`key`, `value`) VALUES ('github_url', 'https://github.com/xxspobbixx')
  ON DUPLICATE KEY UPDATE `value` = IF(`value` = '', 'https://github.com/xxspobbixx', `value`);

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.3.2 — GitHub-Name korrigiert', 'Florians GitHub-Benutzername ist xxspobbixx, nicht rusher2510. Die Migration korrigiert alle falschen GitHub-Links (github.com/rusher2510) in den Einstellungen, unter Links, in Projekten, bei Partnern und im Profil von Rusher2510 zu github.com/xxspobbixx — auch Varianten mit www., http und Pfaden dahinter. Kein Schema-Wechsel, weiter 151 Tabellen.', '9.3.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.3.2');

-- Version setzen — bewusst als LETZTE Anweisung.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.3.2')
  ON DUPLICATE KEY UPDATE `value` = '9.3.2';
