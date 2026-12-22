-- v8.2.2 Direkt-Update von v8.2.0: Quests-Menüpunkt (v8.2.1) idempotent
-- nachziehen, Changelog, Version zuletzt. Kein Schema-Wechsel.
INSERT IGNORE INTO menu_items (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom)
VALUES ('quests', 'Quests', 'quests.php', '🎯', 'community', 115, 'members', 1, 0, 0);

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.2.2 — Wall mit Autoload statt Seiten-Navigation', 'Die Wall lädt weitere Beiträge jetzt automatisch nach, sobald man ans Ende scrollt — mit Lade-Spinner, „Du bist am Ende“-Hinweis und Erneut-versuchen-Knopf bei Fehlern. Die Seiten-Navigation auf der Wall ist entfernt. Hashtag-/Profil-Filter, Reaktionen, Kommentare, Anpinnen und Löschen funktionieren auch bei nachgeladenen Beiträgen. Kein Schema-Wechsel (122 Tabellen).', '8.2.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.2.2');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.2.2')
  ON DUPLICATE KEY UPDATE `value` = '8.2.2';
