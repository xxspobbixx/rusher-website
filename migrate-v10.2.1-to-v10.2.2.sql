-- rusher-website v10.2.1 -> v10.2.2
UPDATE settings SET `value`='' WHERE `key` IN ('update_notice_dismissed_version','plugin_update_notice_dismissed_key');
INSERT INTO changelog (title,`text`,version,`public`,created_at)
SELECT 'v10.2.2 — Update-Hinweis nach Admin-Login','Das Admin-Dashboard prüft nach dem Login frisch auf Website- und Plugin-Updates und zeigt verfügbare Updates prominent mit Version, Release-Notizen und Update-Button. Wegklicken gilt nur für die Sitzung, beim nächsten Login erscheint der Hinweis wieder.', '10.2.2',1,NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.2.2');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.2.2') ON DUPLICATE KEY UPDATE `value`='10.2.2';
