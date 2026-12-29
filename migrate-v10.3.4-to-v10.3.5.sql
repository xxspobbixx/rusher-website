-- rusher-website v10.3.4 -> v10.3.5 Mobiles Menü: ein Suchfeld
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.5 — Ein Suchfeld im mobilen Menü','Das mobile Menü hat jetzt nur noch ein kompaktes Suchfeld mit Icon-Button in einer Zeile (nur für Mitglieder). Das zweite Feld „Menü durchsuchen“ wurde entfernt, die Menü-Kacheln bleiben unverändert.','10.3.5',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.5');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.5') ON DUPLICATE KEY UPDATE `value`='10.3.5';
