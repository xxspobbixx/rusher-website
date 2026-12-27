-- v10.2.0 -> v10.2.1: Logo-Klick (Mitglieder zur Wall, Gaeste zur Startseite).
-- Kein Schema-Wechsel, weiter 167 Tabellen. Idempotent, Version zuletzt.
INSERT INTO changelog (title,`text`,version,`public`,created_at)
SELECT 'v10.2.1 — Logo-Klick zur Wall','Eingeloggte Mitglieder kommen per Logo-Klick oben links direkt zur Wall, Gaeste weiterhin zur Startseite. 167 Tabellen.','10.2.1',1,NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.2.1');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.2.1') ON DUPLICATE KEY UPDATE `value`='10.2.1';
