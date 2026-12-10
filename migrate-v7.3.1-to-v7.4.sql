-- rusher-website v7.4 — Migration von v7.3.1 auf v7.4 (SEO-Update)
-- Keine Schema-Änderung: nur neue Settings-Seeds + site_version 7.4
-- + Changelog-Eintrag. Idempotent: mehrfaches Importieren ist
-- ungefährlich. Kein Löschen von Live-Daten. Auch per Update-Manager
-- (ein Klick) oder install/?repair=1 ausführbar.
-- Hinweis: Die Dateien (includes/seo.php, robots.txt, sitemap.php,
-- assets/img/favicon.svg + og-image.svg, admin/seo.php) müssen vor
-- oder mit der Migration auf den Server kopiert werden — die
-- Einstellungen allein bringen ohne die neuen Dateien nichts.

-- v7.4: SEO-Einstellungen (Core, Admin: System → SEO).
INSERT INTO settings (`key`, `value`) VALUES
('seo_meta_description', 'Rusher-Website – Gaming, Coding & Streaming Community: Mitglieder, Wall, Squads, Forum, Events und mehr. Jetzt Mitglied werden.'),
('seo_title_suffix', 'rusher2510 – Gaming, Coding & Streaming'),
('site_url', 'https://forum.rusher2510.de')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

-- v7.4: Version setzen.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.4')
  ON DUPLICATE KEY UPDATE `value` = '7.4';

-- v7.4: Changelog-Eintrag (nur anlegen, wenn die Version noch fehlt).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.4 — SEO-Update', 'SEO-Update nach dem Seobility-Check (On-page 73 %): zentrales SEO-Modul (Meta-Description, lange Titel, Canonical, Robots, Open Graph, Twitter Cards, Favicon, JSON-LD), echte robots.txt und Sitemap nur mit öffentlichen URLs, SEO-Text „Über die Community" auf der Startseite, weniger fette Tags, Admin-Seite System → SEO und SEO-Gruppe in der Diagnose.', '7.4', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.4');
