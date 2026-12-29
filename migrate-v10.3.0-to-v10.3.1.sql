-- rusher-website v10.3.0 -> v10.3.1 Uebersetzung + mobiler Header
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.1 — Übersetzung repariert, mobiler Header','DE/EN-Umschalter wirkt jetzt zuverlässig und bleibt gespeichert, Kernseiten werden auf Englisch übersetzt. Mobiler Header: Logo nicht mehr gequetscht, Sprache im mobilen Menü.','10.3.1',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.1');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.1') ON DUPLICATE KEY UPDATE `value`='10.3.1';
