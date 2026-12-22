-- v8.2.1 Quests & Rangliste: Menüpunkt seeden (idempotent), Changelog, Version zuletzt.
INSERT IGNORE INTO menu_items (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom)
VALUES ('quests', 'Quests', 'quests.php', '🎯', 'community', 115, 'members', 1, 0, 0);

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.2.1 — Quests & Rangliste eigene Seite, Wall schlanker', 'Die Karten „Tägliche Quests“, „Top 5 Mitglieder“ und „Trends“ haben auf der Wall zu viel Platz genommen und sind umgezogen: Es gibt jetzt die eigene Seite „Quests & Rangliste“ (quests.php, nur für Mitglieder) mit Täglichen Quests samt Fortschritt, Top 10 der letzten 7 Tage, eigener XP-/Level-/Streak-Übersicht und XP-Anleitung. Die Wall zeigt nur noch Stories, Composer und Beiträge plus einen schmalen Link „🎯 Tägliche Quests & Rangliste“. Der neue Menüpunkt „Quests“ steht in der Community-Gruppe (Menü-Manager, auch im mobilen Kachel-Menü). Kein Schema-Wechsel (122 Tabellen).', '8.2.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.2.1');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.2.1')
  ON DUPLICATE KEY UPDATE `value` = '8.2.1';
