-- rusher-website v10.3.6 -> v10.3.7 Punkte-Shop-Wunschliste
ALTER TABLE shop_wishlist ADD COLUMN IF NOT EXISTS priority TINYINT UNSIGNED NOT NULL DEFAULT 2 AFTER item_id;
ALTER TABLE shop_wishlist ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 0 AFTER priority;
ALTER TABLE shop_wishlist ADD COLUMN IF NOT EXISTS fulfilled_at DATETIME NULL DEFAULT NULL AFTER sort_order;
ALTER TABLE shop_wishlist ADD COLUMN IF NOT EXISTS fulfilled_by INT UNSIGNED NULL DEFAULT NULL AFTER fulfilled_at;
ALTER TABLE shop_wishlist ADD INDEX IF NOT EXISTS idx_wishlist_member_priority (member_id, fulfilled_at, priority, sort_order);
INSERT IGNORE INTO menu_items (item_key,label,url,icon,menu_group,sort_order,visibility,enabled,new_tab,is_custom) VALUES ('wunschliste','Wunschliste','wunschliste.php','❤️','community',196,'members',1,0,0);
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.7 — Punkte-Shop-Wunschliste','Jedes Mitglied hat jetzt eine eigene Punkte-Shop-Wunschliste wie bei Discord: per Herz Items hinzufügen/entfernen, Prioritäten (Top-Wunsch, Wunsch, Irgendwann) und eigene Reihenfolge festlegen, nach Priorität, Datum, Preis oder Name sortieren. Die Wunschliste erscheint im Profil und auf einer eigenen Seite, nur für eingeloggte Mitglieder und mit eigener Privatsphäre-Einstellung (Mitglieder, Freunde oder nur ich). Andere Mitglieder können einen Wunsch direkt schenken; danach wird er als erfüllt markiert. Shop, Inventar und Profil nutzen dieselbe Liste.','10.3.7',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.7');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.7') ON DUPLICATE KEY UPDATE `value`='10.3.7';
