-- rusher-website v10.3.2 -> v10.3.3 Forum-Themes ans Haupt-Theme angepasst
INSERT INTO settings (`key`,`value`) VALUES ('forum_theme','auto') ON DUPLICATE KEY UPDATE `value`=IF(`value`='modern-glass','auto',`value`);
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.3.3 — Forum-Themes ans Haupt-Theme angepasst','Forum-Themes erweitert: Automatisch folgt dem Haupt-Theme, dazu Primetime, Weihnachten, Neon Arcade, Pixel Quest, Community Hub, Creator Blog, Cyberpunk Overdrive und Streamer Nature. Klassiker dezenter und mit Site-Farben/Schrift abgestimmt.','10.3.3',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.3.3');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.3.3') ON DUPLICATE KEY UPDATE `value`='10.3.3';
