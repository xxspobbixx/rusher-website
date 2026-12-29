-- rusher-website v10.3.1 -> v10.3.2 Forum-Themes
INSERT INTO settings (`key`,`value`) VALUES ('forum_theme','modern-glass') ON DUPLICATE KEY UPDATE `value`=`value`;
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.2 — Forum-Themes','Sechs Forum-Themes im Admin wählbar: Discord Dark, Facebook Light, Reddit Cards, Modern Glass, Gaming Neon, Minimal Clean.','10.3.2',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.2');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.2') ON DUPLICATE KEY UPDATE `value`='10.3.2';
