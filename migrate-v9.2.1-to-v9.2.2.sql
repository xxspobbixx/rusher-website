-- v9.2.1 -> v9.2.2: Kick-Streaming direkt in der Wall (kein Plugin).
-- Kein Schema-Wechsel (148 Tabellen), idempotent, Version zuletzt.
-- Kick zur bestehenden Allowlist ergänzen, aber nur wenn der Admin bereits
-- eine eigene Allowlist pflegt (sonst gelten die Code-Standards inkl. Kick).
INSERT IGNORE INTO link_domains (type, domain)
SELECT 'allow', 'kick.com' FROM DUAL
WHERE EXISTS (SELECT 1 FROM link_domains WHERE type = 'allow');
INSERT IGNORE INTO link_domains (type, domain)
SELECT 'allow', 'player.kick.com' FROM DUAL
WHERE EXISTS (SELECT 1 FROM link_domains WHERE type = 'allow');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.2.2 — Kick-Streaming direkt in der Wall', 'Kick-Links lassen sich jetzt direkt im Wall-Beitrag als Video-Link einbetten: Live-Kanal (kick.com/kanal), Video/VOD (kick.com/video/id oder kick.com/kanal/videos/id), Clip (kick.com/kanal/clips/id) und Player-Links (player.kick.com). Der Player lädt lazy von player.kick.com, Kanal und ID werden streng geprüft, fremde Domains bleiben abgelehnt. Auch bei externen Clips wird Kick als Plattform erkannt.', '9.2.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.2.2');

-- Version setzen — bewusst als LETZTE Anweisung.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.2.2')
  ON DUPLICATE KEY UPDATE `value` = '9.2.2';
