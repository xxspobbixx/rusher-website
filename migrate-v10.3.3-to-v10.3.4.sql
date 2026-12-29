-- rusher-website v10.3.3 -> v10.3.4 Globale Suche nur für Mitglieder
UPDATE menu_items SET visibility='members' WHERE item_key='suche';
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.4 — Suche nur für Mitglieder','Die globale Suche ist jetzt nur noch für eingeloggte Mitglieder sichtbar. Gäste sehen kein Suchfeld im Menü und werden bei Direktaufruf zum Login geleitet.','10.3.4',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.4');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.4') ON DUPLICATE KEY UPDATE `value`='10.3.4';
