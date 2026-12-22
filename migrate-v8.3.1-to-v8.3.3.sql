-- v8.3.1 -> v8.3.3 Clips-Player mobil + Ton-Fix (kompakte Rail,
-- Teilen-&-mehr-Sheet, erster Tap entstummt, Ton-Einstellung gemerkt).
-- Kein Schema-Wechsel (128 Tabellen). Direkt-Update inkl. v8.3.2 (Stories).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.3.3 — Clips-Player mobil + Ton-Fix', 'Clips-Feed auf dem Handy aufgeräumt wie TikTok: rechte Leiste nur noch Avatar mit Folgen-Knopf, Like, Kommentare, Teilen und Merken — Repost auf die Wall, Link kopieren, Melden und Löschen sitzen im Teilen-&-mehr-Sheet. Ton-Fix: Videos starten stumm (Browser-Regel), aber der erste Tipp aufs Video oder die sichtbare Ton-an-Pille schaltet den Ton ein, ohne zu pausieren; die Einstellung und Lautstärke werden gemerkt und gelten für alle folgenden Clips. Aufrufe stehen jetzt in der Sound-Zeile statt über den Hashtags, Avatar-Buchstabe mittig, Pause-Symbol als weißes SVG im Glas-Kreis, Suche als Glas-Kreis mit Icon. Externe Clips zeigen einen Hinweis, dass der Ton auf der Zielseite läuft.', '8.3.3', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.3.3');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.3.3')
  ON DUPLICATE KEY UPDATE `value` = '8.3.3';
