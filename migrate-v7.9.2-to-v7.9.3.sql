-- rusher-website v7.9.3 — Hotfix: Store-Eintrag löschen
-- Gelöschte Store-Einträge aus den APK-Downloads kamen immer wieder,
-- weil storeSyncApks() sie bei jedem Aufruf neu angelegt hat.
-- Neue Tombstone-Tabelle store_sync_excluded (114 -> 115 Tabellen),
-- Sync respektiert sie. Idempotent, keine ENUM-Änderungen. Eigene
-- includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.

CREATE TABLE IF NOT EXISTS store_sync_excluded (
  apk_id INT UNSIGNED PRIMARY KEY,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.9.3 — Hotfix: Store-Eintrag löschen', 'Gelöschte Store-Einträge, die aus den APK-Downloads übernommen wurden, kamen beim nächsten Seitenaufruf immer wieder zurück, weil die automatische Übernahme sie neu angelegt hat. Jetzt merkt sich die Seite gelöschte Einträge (neue Tabelle store_sync_excluded) und legt sie nicht wieder an. Die APK selbst bleibt unter APK-Downloads bestehen. Wird eine APK dort gelöscht, verschwindet auch ihr Store-Eintrag.', '7.9.3', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.9.3');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.9.3')
  ON DUPLICATE KEY UPDATE `value` = '7.9.3';
