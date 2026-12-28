-- rusher-website v10.2.3 -> v10.2.4 Cloud-Backup
INSERT INTO settings (`key`,`value`) VALUES ('cloud_backup_provider','none'),('cloud_backup_enabled','0'),('cloud_backup_folder','Rusher-Backups'),('cloud_backup_retention','7') ON DUPLICATE KEY UPDATE `value`=`value`;
INSERT INTO changelog (title,`text`,version,`public`,created_at) SELECT 'v10.2.4 — Cloud-Backup','Backups zu Dropbox, Google Drive, WebDAV/Nextcloud oder SFTP hochladen, mit Test, Auto-Upload, Aufbewahrung, Log und Restore-Download.', '10.2.4',1,NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version='10.2.4');
INSERT INTO settings (`key`,`value`) VALUES ('site_version','10.2.4') ON DUPLICATE KEY UPDATE `value`='10.2.4';
