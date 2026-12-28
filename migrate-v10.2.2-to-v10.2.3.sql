-- rusher-website v10.2.2 -> v10.2.3 Demo-Konten (deaktiviert)
ALTER TABLE users ADD COLUMN IF NOT EXISTS is_demo TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN IF NOT EXISTS demo_enabled TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE members ADD COLUMN IF NOT EXISTS is_demo TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE members MODIFY status ENUM('active','banned','deactivated') NOT NULL DEFAULT 'active';
INSERT INTO users (username,password_hash,is_demo,demo_enabled) VALUES ('demo-admin','!disabled-demo!',1,0) ON DUPLICATE KEY UPDATE is_demo=1;
INSERT INTO members (username,email,password_hash,display_name,role,status,is_demo,email_confirmed_at) VALUES ('demo','demo@example.invalid','!disabled-demo!','Demo-Mitglied','member','deactivated',1,NOW()) ON DUPLICATE KEY UPDATE is_demo=1;
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.2.3 — Demo-Konten','Demo-Mitglied und Demo-Admin (nur ansehen), standardmäßig deaktiviert. Aktivierung unter Admin → System → Demo-Konten.', '10.2.3',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.2.3');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.2.3') ON DUPLICATE KEY UPDATE `value`='10.2.3';
