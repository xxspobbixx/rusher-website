<?php
// v7.3: Plugins / Plugin-Manager — WordPress-Style, Vorbild
// test.srv-src.de/admin/integrationen.php (dort „Plugins").
// Frischer Code, nichts von dort kopiert. Vereinheitlicht das alte
// Plugin-System aus v6.8 (includes/plugins.php, plugins/<slug>/ mit
// plugin.json + plugin.php) mit einem neuen Plugins-Format
// (integration.json mit deploy-Mapping, admin_nav, autoload) unter EINER
// Oberfläche: admin/integrationen.php. admin/plugins.php leitet dorthin
// weiter. Hochgeladene Plugins führen PHP-Code aus — Upload nur
// für Panel-Admins, max. 5 MB, kein Pfad-Traversal, keine gefährlichen
// Dateien außer den eigenen PHP-Dateien + Assets.
// Kern-Plugins: Feature-Schalter aus includes/features.php
// (Schalten schaltet wirklich den Schalter) + Kern-Systeme, die nicht
// abschaltbar sind (Status „Kernfunktion").
// Datenbank: Tabelle `integrations` (id, name, version, description,
// category, status, source, admin_nav/autoload/deploy als JSON).
declare(strict_types=1);

/** Verzeichnis für neue Plugins (integrations/<id>/). */
function integrationsDir(): string
{
    return __DIR__ . '/../integrations';
}

/** ID normalisieren: klein, nur a-z0-9-_ (wie Plugin-Slugs). */
function normalizeIntegrationId(string $id): string
{
    $id = strtolower(trim($id));
    return preg_match('/^[a-z0-9][a-z0-9\-_]*$/', $id) === 1 ? $id : '';
}

/** Kategorien (Filter): key => Label. */
function integrationCategories(): array
{
    return [
        'externe_dienste' => 'Externe Dienste',
        'sicherheit' => 'Sicherheit',
        'moderation' => 'Moderation',
        'community' => 'Community',
        'inhalt_design' => 'Inhalt & Design',
        'system' => 'System',
    ];
}

/**
 * Kern-Plugins: id => [Name, Beschreibung, Kategorie, Art, Feature-Key?].
 * Art: 'feature' = Feature-Schalter (schaltbar, wirkt wirklich),
 * 'link' = nur verlinkt (Wartungsmodus → Einstellungen),
 * 'vorbereitung' = nur Hinweis, kein Schalter,
 * 'core' = Kern-System, nicht abschaltbar.
 */
function integrationCoreDefs(): array
{
    $f = [
        'wartungsmodus' => ['Wartungsmodus', 'Seite für Gäste/Mitglieder sperren (Panel-Admins kommen weiter rein). Wird unter System → Einstellungen verwaltet.', 'system', 'link'],
        'broadcast_ticker' => ['Ankündigungs-Leiste', 'Aktive Ankündigung als Banner oben auf jeder Seite (Admin → Ankündigungen). Aus = kein Banner, auch wenn eine Ankündigung aktiv ist.', 'inhalt_design', 'feature'],
        'countdown' => ['Countdown', 'Zählt auf der Startseite zum nächsten Event herunter (Tage / Stunden / Minuten).', 'inhalt_design', 'feature'],
        'online_zaehler' => ['Online-Zähler', 'Zeigt auf der Startseite „Jetzt online" (Mitglieder mit Aktivität in den letzten 15 Minuten).', 'community', 'feature'],
        'wochen_statistik' => ['Wochen-Statistik', 'Zeigt auf der Startseite die Zahlen dieser Woche (neue Mitglieder, Wall-Beiträge, Gästebuch-Einträge).', 'community', 'feature'],
        'wortfilter' => ['Wortfilter', 'Sperrt festgelegte Wörter in Wall, Forum, Shoutbox und Gästebuch. Die Wortliste steht auf der Features-Seite.', 'moderation', 'feature'],
        'rate_limit' => ['Flood-Schutz (Rate-Limit)', 'Max. 1 Beitrag je 10 Sekunden (Wall/Shoutbox/Forum/Feedback/Gästebuch) und max. 3 Registrierungen je Stunde je IP. Aus = kein Flood-Schutz.', 'sicherheit', 'feature'],
        'auto_mod' => ['Auto-Mod', 'Neue Wall-/Forum-Beiträge mit gesperrten Wörtern werden automatisch ausgeblendet statt abgelehnt (Moderation kann sie freigeben). Wirkt nur, wenn der Wortfilter an ist.', 'moderation', 'feature'],
        'empfehlungsprogramm' => ['Empfehlungsprogramm', 'Jedes Mitglied hat einen Referral-Link (registrieren.php?ref=benutzername). Wer sich darüber anmeldet, bringt dem Werber +25 Punkte.', 'community', 'feature'],
        'besucher_statistik' => ['Besucher-Statistik', 'Zählt Seitenaufrufe je Tag (Tabelle visitor_stats, einmal je Sitzung und Tag).', 'system', 'feature'],
        'konfetti' => ['Konfetti bei Levelaufstieg', 'Kleiner Konfetti-Effekt (nur JS/CSS, keine Lib), wenn ein Mitglied durch Punkte ein neues Level erreicht.', 'inhalt_design', 'feature'],
        'darkmode_toggle' => ['Darkmode-Umschalter', 'Ein Umschalter für Mitglieder ist nicht vorgesehen: Das Design regelt der Theme-Manager (System → Themes, nur ein Theme aktiv).', 'inhalt_design', 'vorbereitung'],
        'custom_css' => ['Eigenes CSS (Custom CSS)', 'Admin kann eigenes CSS in ein Feld schreiben, das im aktiven Theme geladen wird. Nur CSS — kein JavaScript, keine <script>-Tags.', 'inhalt_design', 'feature'],
        'push' => ['Push-Benachrichtigungen', 'Echte Push-Meldungen an den Browser brauchen einen externen Dienst — noch nicht eingebaut.', 'externe_dienste', 'vorbereitung'],
    ];
    $out = [];
    foreach ($f as $key => [$name, $desc, $cat, $kind]) {
        $out['feature_' . $key] = ['name' => $name, 'description' => $desc, 'category' => $cat, 'kind' => $kind, 'feature' => $key];
    }
    $core = [
        'theme_manager' => ['Theme-Manager', 'Nur ein Theme aktiv (Standard: Primetime hell). Eigene Themes als ZIP hochladbar (System → Themes).', 'inhalt_design'],
        'update_manager' => ['Update-Manager', 'Zeigt GitHub-Releases an, legt Backups an und installiert Updates mit einem Klick (System → Update). Kein Token nötig, mit Codeload-Fallback.', 'system'],
        'sicherheit_2fa' => ['Sicherheit & 2FA', 'TOTP-2FA für Admin und Mitglieder, Login-Sperre, Sessions, Login-Verlauf, Audit-Log (System → Sicherheit).', 'sicherheit'],
        'forum' => ['Forum', 'Kategorien, Themen und Antworten mit Voting, bester Antwort und Abos (Community → Forum).', 'community'],
        'events' => ['Events & Giveaways', 'Events mit Anmeldung und Gewinnspiele mit Ziehung (Inhalte → Events).', 'community'],
        'shop' => ['Punkte-Shop', 'Namensfarben, Titel, Profilrahmen und mehr gegen Punkte (Community → Punkte-Shop).', 'community'],
        'pets' => ['Haustiere', '8 Haustiere mit Seltenheiten, Füttern und Punkte-Bonus (Community → Haustiere).', 'community'],
        'spiele' => ['Mini-Spiele', '12 Mini-Spiele mit Bestenlisten und Tages-Punkte-Limit (Community → Mini-Spiele).', 'community'],
        'badges' => ['Badges', '24 Badges mit Fortschritt und automatischer Vergabe (Community → Badges).', 'community'],
        'chat' => ['Private Chats & Chat-Leiste', 'Private Chats und Gruppen-Chats mit Chat-Leiste unten auf jeder Seite, max. 3 Fenster.', 'community'],
        'wall' => ['Wall', 'Beiträge mit Reaktionen, Kommentaren, Stories (24h), Hashtags und Bild-Upload (Community → Wall).', 'community'],
        'squads' => ['Gruppen & LFG', 'Persistente Gruppen mit eigener Wall und LFG-Board für spontane Runden (Community → Gruppen).', 'community'],
        'umfragen' => ['Umfragen', 'Umfragen mit Abstimmung und Ergebnis-Anzeige (Community → Umfragen).', 'community'],
        'wettbewerbe' => ['Wettbewerbe', 'Wettbewerbe mit Teilnahme und Gewinner-Ziehung durch den Admin (Community → Wettbewerbe).', 'community'],
        'clips' => ['Clips', 'Kurze Video-Clips (MP4/WebM, max. 50 MB) mit Likes und Kommentaren (Community → Clips).', 'inhalt_design'],
        'newsletter' => ['Newsletter', 'Newsletter-Anmeldung mit CSV-Export der Abonnenten (Inhalte → Newsletter).', 'externe_dienste'],
        'export_backup' => ['Export & Backup', 'CSV-/SQL-Export und Backups von Datenbank + Dateien (Community → Export & Backup).', 'system'],
    ];
    foreach ($core as $id => [$name, $desc, $cat]) {
        $out[$id] = ['name' => $name, 'description' => $desc, 'category' => $cat, 'kind' => 'core', 'feature' => null];
    }
    return $out;
}

/** Gibt es die Tabelle `integrations`? (Cache je Request.) */
function integrationsTableExists(): bool
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = false;
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $stmt->execute([':t' => R2510PDO::rewriteSql('{integrations}')]);
        $cache = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        $cache = false;
    }
    return $cache;
}

/** DB-Zeilen der Tabelle `integrations`: id => Zeile. */
function integrationDbRows(): array
{
    if (!integrationsTableExists()) {
        return [];
    }
    try {
        $rows = getPDO()->query('SELECT * FROM {integrations} ORDER BY name ASC')->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
    $out = [];
    foreach ($rows as $r) {
        $out[(string) $r['id']] = $r;
    }
    return $out;
}

/** Kern-Plugins in der DB anlegen, falls die Tabelle existiert (INSERT IGNORE). */
function integrationEnsureSeeded(): void
{
    static $done = false;
    if ($done || !integrationsTableExists()) {
        return;
    }
    $done = true;
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare("INSERT IGNORE INTO {integrations} (id, name, version, description, category, status, source) VALUES (:id, :name, '7.3', :desc, :cat, 'aktiv', 'core')");
        foreach (integrationCoreDefs() as $id => $def) {
            $stmt->execute([':id' => $id, ':name' => $def['name'], ':desc' => $def['description'], ':cat' => $def['category']]);
        }
    } catch (Throwable $ex) {
    }
}

/** integration.json eines Ordners unter integrations/<id>/ lesen (null bei Fehler). */
function readIntegrationMeta(string $id): ?array
{
    $id = normalizeIntegrationId($id);
    if ($id === '') {
        return null;
    }
    $file = integrationsDir() . '/' . $id . '/integration.json';
    if (!is_file($file)) {
        return null;
    }
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data) || trim((string) ($data['name'] ?? '')) === '') {
        return null;
    }
    return [
        'id' => $id,
        'name' => (string) $data['name'],
        'version' => (string) ($data['version'] ?? '1.0'),
        'author' => (string) ($data['author'] ?? ''),
        'description' => (string) ($data['description'] ?? ''),
        'category' => (string) ($data['category'] ?? 'community'),
        'admin_nav' => is_array($data['admin_nav'] ?? null) ? $data['admin_nav'] : [],
        'autoload' => is_array($data['autoload'] ?? null) ? $data['autoload'] : [],
        'deploy' => is_array($data['deploy'] ?? null) ? $data['deploy'] : [],
    ];
}

/** Alle Ordner unter integrations/: id => Meta. */
function installedIntegrations(): array
{
    $out = [];
    $dir = integrationsDir();
    if (is_dir($dir)) {
        foreach (scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $id = normalizeIntegrationId((string) $entry);
            if ($id === '' || !is_dir($dir . '/' . $entry)) {
                continue;
            }
            $meta = readIntegrationMeta($id);
            if ($meta !== null) {
                $out[$id] = $meta;
            }
        }
    }
    return $out;
}

/**
 * Alle Plugins als eine Liste (Kern + hochgeladene Plugins +
 * hochgeladene Plugins). Eintrag: id, name, version, description,
 * category, category_label, status ('aktiv'|'inaktiv'|'vorbereitung'),
 * source ('core'|'upload'), kind ('feature'|'link'|'vorbereitung'|
 * 'core'|'plugin'|'integration'), can_activate, can_deactivate,
 * can_delete, admin_url (null oder URL), note.
 */
function integrationList(): array
{
    integrationEnsureSeeded();
    $rows = integrationDbRows();
    $cats = integrationCategories();
    $out = [];

    foreach (integrationCoreDefs() as $id => $def) {
        $kind = $def['kind'];
        $status = 'aktiv';
        $note = '';
        if ($kind === 'feature') {
            $status = featureEnabled((string) $def['feature']) ? 'aktiv' : 'inaktiv';
        } elseif ($kind === 'vorbereitung') {
            $status = 'vorbereitung';
            $note = 'In Vorbereitung — noch kein Schalter.';
        } elseif ($kind === 'link') {
            $status = featureEnabled('wartungsmodus') ? 'aktiv' : 'inaktiv';
            $note = 'Wird unter System → Einstellungen verwaltet.';
        } else {
            $note = 'Kernfunktion — kann nicht deaktiviert werden.';
        }
        $out[$id] = [
            'id' => $id, 'name' => $def['name'], 'version' => '7.3',
            'description' => $def['description'], 'category' => $def['category'],
            'category_label' => $cats[$def['category']] ?? $def['category'],
            'status' => $status, 'source' => 'core', 'kind' => $kind,
            'can_activate' => $kind === 'feature' && $status === 'inaktiv',
            'can_deactivate' => $kind === 'feature' && $status === 'aktiv',
            'can_delete' => false, 'admin_url' => null, 'note' => $note,
        ];
    }

    // Hochgeladene Plugins (plugins/<slug>/ mit plugin.json) als Einträge.
    $activePlugins = activePlugins();
    foreach (installedPlugins() as $slug => $meta) {
        $isActive = in_array($slug, $activePlugins, true);
        $cat = (string) ($meta['category'] ?? 'community');
        $out[$slug] = [
            'id' => $slug, 'name' => (string) $meta['name'], 'version' => (string) $meta['version'],
            'description' => (string) $meta['description'], 'category' => $cat,
            'category_label' => $cats[$cat] ?? $cat,
            'status' => $isActive ? 'aktiv' : 'inaktiv', 'source' => 'upload', 'kind' => 'plugin',
            'can_activate' => !$isActive, 'can_deactivate' => $isActive, 'can_delete' => true,
            'admin_url' => 'plugin.php?plugin=' . urlencode($slug),
            'note' => 'Plugin (plugin.json).',
        ];
    }

    // Hochgeladene Plugins (neues Format): DB-Zeile + Ordner-Meta.
    $dirMetas = installedIntegrations();
    foreach ($rows as $id => $row) {
        if ((string) ($row['source'] ?? '') !== 'upload' || isset($out[$id])) {
            continue;
        }
        $meta = $dirMetas[$id] ?? null;
        $nav = [];
        if ($meta !== null) {
            $nav = $meta['admin_nav'];
        } elseif (!empty($row['admin_nav'])) {
            $nav = json_decode((string) $row['admin_nav'], true) ?: [];
        }
        $out[$id] = [
            'id' => $id, 'name' => (string) $row['name'], 'version' => (string) $row['version'],
            'description' => (string) $row['description'], 'category' => (string) ($row['category'] ?? 'community'),
            'category_label' => $cats[(string) ($row['category'] ?? 'community')] ?? (string) ($row['category'] ?? 'community'),
            'status' => (string) ($row['status'] ?? 'inaktiv') === 'aktiv' ? 'aktiv' : 'inaktiv',
            'source' => 'upload', 'kind' => 'integration',
            'can_activate' => (string) ($row['status'] ?? '') !== 'aktiv',
            'can_deactivate' => (string) ($row['status'] ?? '') === 'aktiv',
            'can_delete' => true,
            'admin_url' => (string) ($row['status'] ?? '') === 'aktiv' && $nav !== [] ? 'integration.php?integration=' . urlencode($id) : null,
            'note' => '',
        ];
    }
    // Ordner ohne DB-Zeile (z. B. Beispiel-Plugin, per ZIP mitgeliefert).
    foreach ($dirMetas as $id => $meta) {
        if (isset($out[$id]) || isset($rows[$id])) {
            continue;
        }
        $out[$id] = [
            'id' => $id, 'name' => (string) $meta['name'], 'version' => (string) $meta['version'],
            'description' => (string) $meta['description'], 'category' => (string) $meta['category'],
            'category_label' => $cats[(string) $meta['category']] ?? (string) $meta['category'],
            'status' => 'inaktiv', 'source' => 'upload', 'kind' => 'integration',
            'can_activate' => true, 'can_deactivate' => false, 'can_delete' => true,
            'admin_url' => null, 'note' => 'Mitgeliefert (Ordner integrations/' . $id . '/).',
        ];
    }
    return $out;
}

/** Ist diese Plugin aktiv? */
function isIntegrationActive(string $id): bool
{
    $list = integrationList();
    return isset($list[$id]) && $list[$id]['status'] === 'aktiv';
}

/**
 * Plugin aktivieren/deaktivieren. Feature-Schalter schalten wirklich
 * den Schalter; Plugins schalten die Plugin-Liste; neue Plugins
 * schreiben die DB-Zeile. Gibt true bei Erfolg zurück.
 */
function integrationSetStatus(string $id, bool $on): bool
{
    $id = normalizeIntegrationId($id);
    if ($id === '') {
        return false;
    }
    $list = integrationList();
    if (!isset($list[$id])) {
        return false;
    }
    $entry = $list[$id];
    if ($entry['kind'] === 'feature') {
        $defs = integrationCoreDefs();
        return featureSet((string) $defs[$id]['feature'], $on);
    }
    if ($entry['kind'] === 'plugin') {
        $active = activePlugins();
        if ($on) {
            $active[] = $id;
        } else {
            $active = array_values(array_filter($active, static fn(string $s): bool => $s !== $id));
        }
        setActivePlugins($active);
        return true;
    }
    if ($entry['kind'] === 'integration') {
        if (!integrationsTableExists()) {
            return false;
        }
        try {
            $pdo = getPDO();
            if (isset(integrationDbRows()[$id])) {
                $pdo->prepare("UPDATE {integrations} SET status = :st WHERE id = :id AND source = 'upload'")->execute([':st' => $on ? 'aktiv' : 'inaktiv', ':id' => $id]);
            } else {
                // Ordner ohne DB-Zeile (z. B. Beispiel-Plugin): Zeile anlegen.
                $meta = readIntegrationMeta($id);
                if ($meta === null) {
                    return false;
                }
                $pdo->prepare("INSERT INTO {integrations} (id, name, version, description, category, status, source, admin_nav, autoload, deploy_mapping) VALUES (:id, :name, :ver, :desc, :cat, :st, 'upload', :nav, :al, :dep)")
                    ->execute([
                        ':id' => $id, ':name' => $meta['name'], ':ver' => $meta['version'],
                        ':desc' => $meta['description'], ':cat' => $meta['category'],
                        ':st' => $on ? 'aktiv' : 'inaktiv',
                        ':nav' => json_encode($meta['admin_nav'], JSON_UNESCAPED_UNICODE),
                        ':al' => json_encode($meta['autoload'], JSON_UNESCAPED_UNICODE),
                        ':dep' => json_encode($meta['deploy'], JSON_UNESCAPED_UNICODE),
                    ]);
            }
            return true;
        } catch (Throwable $ex) {
            return false;
        }
    }
    return false; // Kernfunktion / Vorbereitung / Link: nicht schaltbar.
}

/** Alle schaltbaren Plugins aktivieren (Feature-Schalter + Plugins + Plugins). Gibt Anzahl zurück. */
function integrationActivateAll(): int
{
    $n = 0;
    foreach (integrationList() as $id => $entry) {
        if ($entry['can_activate'] && integrationSetStatus($id, true)) {
            $n++;
        }
    }
    return $n;
}

/** Datei-Pfad prüfen: kein Traversal, keine absoluten Pfade, keine versteckten Dateien. */
function integrationPathSafe(string $path): bool
{
    if ($path === '' || str_starts_with($path, '/') || str_starts_with($path, '\\')) {
        return false;
    }
    if (str_contains($path, '..')) {
        return false;
    }
    foreach (explode('/', $path) as $part) {
        if ($part !== '' && str_starts_with($part, '.')) {
            return false;
        }
    }
    return true;
}

/** SVG-Inhalt auf <script>/javascript: prüfen (true = sauber). */
function integrationSvgSafe(string $content): bool
{
    $low = mb_strtolower($content, 'UTF-8');
    return !str_contains($low, '<script') && !str_contains($low, 'javascript:') && !str_contains($low, 'onload=');
}

/**
 * Plugins-ZIP prüfen. Akzeptiert BEIDE Formate:
 * - integration.json (neu): id, name, version, description Pflicht;
 *   optional category, autoload, admin_nav, deploy (Quelle → Ziel).
 * - plugin.json (alt): wird an validatePluginZip() weitergereicht.
 * Gibt ['ok'=>true, 'format'=>..., 'id'=>..., 'meta'=>..., 'deploy'=>...,
 * 'admin_nav'=>..., 'autoload'=>..., 'names'=>..., 'prefix'=>...] oder
 * ['ok'=>false, 'error'=>...] zurück. Max. 5 MB Datei, entpackt max. 10 MB.
 */
function validateIntegrationZip(string $tmpPath): array
{
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Die PHP-Erweiterung „zip" fehlt auf dem Server — Upload ist nicht möglich.'];
    }
    $zip = new ZipArchive();
    if ($zip->open($tmpPath) !== true) {
        return ['ok' => false, 'error' => 'Die ZIP-Datei ist kaputt oder kein ZIP-Archiv.'];
    }
    $names = [];
    $totalSize = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if ($stat === false) {
            continue;
        }
        $names[] = (string) $stat['name'];
        $totalSize += (int) $stat['size'];
    }
    $zip->close();
    if ($totalSize > 10 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Die ZIP-Datei ist zu groß (entpackt über 10 MB).'];
    }
    // Gemeinsames Stammverzeichnis (z. B. mein-plugin/...) abstreifen.
    $prefix = '';
    $topDirs = [];
    foreach ($names as $name) {
        if ($name === '' || str_ends_with($name, '/')) {
            continue;
        }
        $parts = explode('/', $name);
        if (count($parts) > 1) {
            $topDirs[$parts[0]] = true;
        } else {
            $topDirs[''] = true;
        }
    }
    if (count($topDirs) === 1 && !isset($topDirs[''])) {
        $prefix = array_key_first($topDirs) . '/';
    }
    $strip = static function (string $name) use ($prefix): string {
        return $prefix !== '' && str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : $name;
    };
    $stripped = array_map($strip, $names);
    // Altes Format? → an den Plugin-Validator weitergeben (ohne Präfix
    // funktioniert der nicht — dann erst einmal als neues Format prüfen).
    if (in_array('plugin.json', $stripped, true) && !in_array('integration.json', $stripped, true) && $prefix === '') {
        $check = validatePluginZip($tmpPath);
        if ($check['ok']) {
            $check['format'] = 'plugin';
        }
        return $check;
    }
    if (!in_array('integration.json', $stripped, true)) {
        return ['ok' => false, 'error' => 'Fehlende plugin.json — ein Plugin-Paket braucht eine plugin.json mit name, slug, version und description (oder eine integration.json).'];
    }
    foreach ($stripped as $name) {
        if ($name === '' || str_ends_with($name, '/')) {
            continue;
        }
        if (!integrationPathSafe($name)) {
            return ['ok' => false, 'error' => 'Ungültiger Dateipfad in der ZIP-Datei (kein „../" erlaubt): ' . $name];
        }
    }
    $zip2 = new ZipArchive();
    if ($zip2->open($tmpPath) !== true) {
        return ['ok' => false, 'error' => 'Die ZIP-Datei konnte nicht gelesen werden.'];
    }
    $jsonRaw = $zip2->getFromName($prefix . 'integration.json');
    if (!is_string($jsonRaw)) {
        $zip2->close();
        return ['ok' => false, 'error' => 'integration.json konnte nicht gelesen werden.'];
    }
    $meta = json_decode($jsonRaw, true);
    if (!is_array($meta) || trim((string) ($meta['name'] ?? '')) === '') {
        $zip2->close();
        return ['ok' => false, 'error' => 'integration.json ist ungültig (kein gültiges JSON oder Feld „name" fehlt).'];
    }
    $id = normalizeIntegrationId((string) ($meta['id'] ?? ''));
    if ($id === '') {
        $zip2->close();
        return ['ok' => false, 'error' => 'integration.json: Feld „id" fehlt oder ist ungültig (nur Kleinbuchstaben, Zahlen, - und _ erlaubt, z. B. „tickets").'];
    }
    $category = (string) ($meta['category'] ?? 'community');
    if (!isset(integrationCategories()[$category])) {
        $category = 'community';
    }
    $deploy = is_array($meta['deploy'] ?? null) ? $meta['deploy'] : [];
    $autoload = is_array($meta['autoload'] ?? null) ? array_values($meta['autoload']) : [];
    $adminNav = is_array($meta['admin_nav'] ?? null) ? array_values($meta['admin_nav']) : [];
    // Deploy-Ziele prüfen.
    $allowedRoots = ['', 'includes/', 'admin/', 'assets/', 'themes/', 'integrations/', 'plugins/'];
    foreach ($deploy as $src => $target) {
        $src = (string) $src;
        $target = (string) $target;
        if (!integrationPathSafe($src) || !integrationPathSafe($target)) {
            $zip2->close();
            return ['ok' => false, 'error' => 'Ungültiges deploy-Mapping (kein „../" erlaubt): ' . $src . ' → ' . $target];
        }
        if ($target === 'includes/config.php' || $target === 'includes/config.example.php') {
            $zip2->close();
            return ['ok' => false, 'error' => 'Deploy-Ziel nicht erlaubt (Konfiguration darf nicht überschrieben werden): ' . $target];
        }
        $okRoot = false;
        foreach ($allowedRoots as $root) {
            if ($root === '' ? !str_contains($target, '/') : str_starts_with($target, $root)) {
                $okRoot = true;
                break;
            }
        }
        if (!$okRoot) {
            $zip2->close();
            return ['ok' => false, 'error' => 'Deploy-Ziel nicht erlaubt (nur Stammverzeichnis, includes/, admin/, assets/, themes/, integrations/, plugins/): ' . $target];
        }
        if (!in_array($src, $stripped, true)) {
            $zip2->close();
            return ['ok' => false, 'error' => 'Deploy-Quelle fehlt in der ZIP-Datei: ' . $src];
        }
    }
    foreach ($autoload as $file) {
        if (!is_string($file) || !integrationPathSafe($file) || !str_ends_with($file, '.php')) {
            $zip2->close();
            return ['ok' => false, 'error' => 'autoload: nur PHP-Dateien ohne „../" erlaubt: ' . (string) $file];
        }
    }
    foreach ($adminNav as $entry) {
        if (!is_array($entry) || trim((string) ($entry['label'] ?? '')) === '' || trim((string) ($entry['file'] ?? '')) === '') {
            $zip2->close();
            return ['ok' => false, 'error' => 'admin_nav: jeder Eintrag braucht file und label.'];
        }
        if (!integrationPathSafe((string) $entry['file']) || !str_ends_with((string) $entry['file'], '.php')) {
            $zip2->close();
            return ['ok' => false, 'error' => 'admin_nav: nur PHP-Dateien ohne „../" erlaubt: ' . (string) $entry['file']];
        }
    }
    // Dateitypen prüfen (PHP nur per deploy/autoload/admin_nav oder unter
    // integrations/<id>/; sonst nur Assets + integration.json + .md/.txt).
    $allowedExt = ['css', 'js', 'png', 'jpg', 'jpeg', 'webp', 'svg', 'md', 'txt'];
    $phpFiles = [];
    foreach ($deploy as $src => $target) {
        if (str_ends_with((string) $src, '.php')) {
            $phpFiles[] = (string) $src;
        }
    }
    foreach ($autoload as $file) {
        $phpFiles[] = (string) $file;
    }
    foreach ($adminNav as $entry) {
        $phpFiles[] = (string) $entry['file'];
    }
    foreach ($stripped as $name) {
        if ($name === '' || str_ends_with($name, '/') || $name === 'integration.json') {
            continue;
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext === 'php') {
            if (!in_array($name, $phpFiles, true)) {
                $zip2->close();
                return ['ok' => false, 'error' => 'PHP-Datei ohne deploy/autoload/admin_nav-Eintrag ist nicht erlaubt: ' . $name];
            }
            continue;
        }
        if (!in_array($ext, $allowedExt, true)) {
            $zip2->close();
            return ['ok' => false, 'error' => 'Dateityp nicht erlaubt: ' . $name . ' (erlaubt: .php per deploy, .css, .js, .png, .jpg, .webp, .svg, .md, .txt).'];
        }
        if ($ext === 'svg') {
            $content = $zip2->getFromName($prefix . $name);
            if (is_string($content) && !integrationSvgSafe($content)) {
                $zip2->close();
                return ['ok' => false, 'error' => 'SVG mit <script> oder javascript: ist nicht erlaubt: ' . $name];
            }
        }
    }
    $zip2->close();
    return [
        'ok' => true, 'format' => 'integration', 'id' => $id,
        'meta' => [
            'id' => $id, 'name' => trim((string) $meta['name']),
            'version' => (string) ($meta['version'] ?? '1.0'),
            'author' => (string) ($meta['author'] ?? ''),
            'description' => (string) ($meta['description'] ?? ''),
            'category' => $category,
        ],
        'deploy' => $deploy, 'admin_nav' => $adminNav, 'autoload' => $autoload,
        'names' => $names, 'prefix' => $prefix,
    ];
}

/** Ein Verzeichnis unter dem Seiten-Root rekursiv löschen (nur unter integrations/ oder plugins/). */
function integrationDeleteDir(string $dir): bool
{
    $real = realpath($dir);
    $root = realpath(__DIR__ . '/..');
    if ($real === false || $root === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
        return false;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        if ($file->isDir()) {
            @rmdir($file->getPathname());
        } else {
            @unlink($file->getPathname());
        }
    }
    return @rmdir($real);
}

/**
 * Geprüfte Plugins-ZIP installieren. Gibt ['ok'=>true,'message'=>...]
 * oder ['ok'=>false,'error'=>...] zurück. Neues Format: Dateien werden
 * per deploy-Mapping kopiert (ohne Mapping nach integrations/<id>/),
 * integration.json liegt danach in integrations/<id>/, DB-Zeile wird
 * angelegt und die Plugin direkt aktiviert (wie beim Vorbild:
 * „Nach dem Upload werden Dateien deployed und die Plugin aktiviert.").
 * Altes Plugin-Format: nach plugins/<slug>/, deaktiviert (wie bisher).
 */
function installIntegrationZip(string $tmpPath, array $check): array
{
    $root = realpath(__DIR__ . '/..');
    if ($root === false) {
        return ['ok' => false, 'error' => 'Seiten-Root konnte nicht ermittelt werden.'];
    }
    if (($check['format'] ?? '') === 'plugin') {
        $slug = (string) $check['slug'];
        $target = pluginsDir() . '/' . $slug;
        if (is_dir($target)) {
            return ['ok' => false, 'error' => 'Ein Plugin mit dem Slug „' . $slug . '" existiert schon. Bitte zuerst das alte Plugin löschen oder den Slug in der plugin.json ändern.'];
        }
        $zip = new ZipArchive();
        if ($zip->open($tmpPath) !== true || !@mkdir($target, 0755, true) || !$zip->extractTo($target)) {
            return ['ok' => false, 'error' => 'Die ZIP-Datei konnte nicht entpackt werden.'];
        }
        $zip->close();
        if (integrationsTableExists()) {
            try {
                $meta = is_array($check['meta'] ?? null) ? $check['meta'] : [];
                getPDO()->prepare("INSERT IGNORE INTO {integrations} (id, name, version, description, category, status, source) VALUES (:id, :name, :ver, :desc, 'community', 'inaktiv', 'upload')")
                    ->execute([':id' => $slug, ':name' => (string) ($meta['name'] ?? $slug), ':ver' => (string) ($meta['version'] ?? '1.0'), ':desc' => (string) ($meta['description'] ?? '')]);
            } catch (Throwable $ex) {
            }
        }
        return ['ok' => true, 'message' => 'Plugin „' . $slug . '" hochgeladen (deaktiviert). Bitte unten aktivieren, damit es läuft.'];
    }

    $id = (string) $check['id'];
    $meta = is_array($check['meta'] ?? null) ? $check['meta'] : [];
    $deploy = is_array($check['deploy'] ?? null) ? $check['deploy'] : [];
    $prefix = (string) ($check['prefix'] ?? '');
    $list = integrationList();
    if (isset($list[$id]) && $list[$id]['source'] === 'upload') {
        return ['ok' => false, 'error' => 'Ein Plugin mit der ID „' . $id . '" existiert schon. Bitte zuerst das alte Plugin löschen oder die ID in der plugin.json ändern.'];
    }
    if (isset($list[$id]) && $list[$id]['source'] === 'core') {
        return ['ok' => false, 'error' => 'Die ID „' . $id . '" ist eine Kern-Funktion und kann nicht überschrieben werden.'];
    }
    $ownDir = integrationsDir() . '/' . $id;
    if (is_dir($ownDir)) {
        return ['ok' => false, 'error' => 'Der Ordner integrations/' . $id . '/ existiert schon. Bitte zuerst das alte Plugin löschen.'];
    }
    $zip = new ZipArchive();
    if ($zip->open($tmpPath) !== true) {
        return ['ok' => false, 'error' => 'Die ZIP-Datei konnte nicht entpackt werden.'];
    }
    // 1) integration.json + alle nicht-gemappten Dateien nach integrations/<id>/.
    $mapped = [];
    foreach ($deploy as $src => $target) {
        $mapped[(string) $src] = true;
    }
    $ok = @mkdir($ownDir, 0755, true);
    $written = 0;
    foreach ((array) ($check['names'] ?? []) as $name) {
        if ($name === '' || str_ends_with($name, '/')) {
            continue;
        }
        $rel = $prefix !== '' && str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : $name;
        if (isset($mapped[$rel])) {
            continue; // kommt per deploy-Mapping an sein Ziel.
        }
        $content = $zip->getFromName($name);
        if (!is_string($content)) {
            continue;
        }
        $dest = $ownDir . '/' . $rel;
        $destDir = dirname($dest);
        if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
            $zip->close();
            return ['ok' => false, 'error' => 'Ordner konnte nicht angelegt werden: ' . $rel];
        }
        if (@file_put_contents($dest, $content) === false) {
            $zip->close();
            return ['ok' => false, 'error' => 'Datei konnte nicht geschrieben werden: ' . $rel];
        }
        $written++;
    }
    // 2) Deploy-Mapping: Quelle → Ziel im Seiten-Root.
    foreach ($deploy as $src => $target) {
        $content = $zip->getFromName($prefix . (string) $src);
        if (!is_string($content)) {
            $zip->close();
            return ['ok' => false, 'error' => 'Deploy-Quelle fehlt in der ZIP-Datei: ' . (string) $src];
        }
        $dest = $root . '/' . (string) $target;
        $destDir = dirname($dest);
        if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
            $zip->close();
            return ['ok' => false, 'error' => 'Ziel-Ordner konnte nicht angelegt werden: ' . (string) $target];
        }
        if (@file_put_contents($dest, $content) === false) {
            $zip->close();
            return ['ok' => false, 'error' => 'Deploy-Datei konnte nicht geschrieben werden: ' . (string) $target];
        }
        $written++;
    }
    $zip->close();
    if ($written === 0) {
        return ['ok' => false, 'error' => 'Die ZIP-Datei enthält keine Dateien.'];
    }
    if (integrationsTableExists()) {
        try {
            getPDO()->prepare("INSERT INTO {integrations} (id, name, version, description, category, status, source, admin_nav, autoload, deploy_mapping) VALUES (:id, :name, :ver, :desc, :cat, 'aktiv', 'upload', :nav, :al, :dep)")
                ->execute([
                    ':id' => $id, ':name' => (string) ($meta['name'] ?? $id),
                    ':ver' => (string) ($meta['version'] ?? '1.0'),
                    ':desc' => (string) ($meta['description'] ?? ''),
                    ':cat' => (string) ($meta['category'] ?? 'community'),
                    ':nav' => json_encode($check['admin_nav'] ?? [], JSON_UNESCAPED_UNICODE),
                    ':al' => json_encode($check['autoload'] ?? [], JSON_UNESCAPED_UNICODE),
                    ':dep' => json_encode($deploy, JSON_UNESCAPED_UNICODE),
                ]);
        } catch (Throwable $ex) {
            return ['ok' => false, 'error' => 'Plugin wurde entpackt, konnte aber nicht in der Datenbank registriert werden: ' . mb_substr($ex->getMessage(), 0, 120)];
        }
    }
    return ['ok' => true, 'message' => 'Plugin „' . $id . '" hochgeladen, deployed und aktiviert.'];
}

/**
 * Hochgeladene Plugin/Plugin löschen. Entfernt: eigenen Ordner
 * (integrations/<id>/ bzw. plugins/<slug>/), DB-Zeile und Aktivierung.
 * Dateien, die per deploy-Mapping nach includes/ oder admin/ kopiert
 * wurden, bleiben aus Sicherheitsgründen erhalten (sie könnten
 * Kern-Dateien sein) — Hinweis steht auf der Seite.
 */
function integrationDelete(string $id): bool
{
    $id = normalizeIntegrationId($id);
    if ($id === '') {
        return false;
    }
    $list = integrationList();
    if (!isset($list[$id]) || $list[$id]['source'] !== 'upload' || !$list[$id]['can_delete']) {
        return false;
    }
    $entry = $list[$id];
    if ($entry['kind'] === 'plugin') {
        setActivePlugins(array_values(array_filter(activePlugins(), static fn(string $s): bool => $s !== $id)));
        $ok = deletePluginDir($id);
    } else {
        // Eigene Dateien (integrations/<id>/) löschen; deploy-Ziele unter
        // includes/admin bleiben erhalten (siehe Hinweis oben).
        $ok = integrationDeleteDir(integrationsDir() . '/' . $id);
    }
    if (integrationsTableExists()) {
        try {
            getPDO()->prepare("DELETE FROM {integrations} WHERE id = :id AND source = 'upload'")->execute([':id' => $id]);
        } catch (Throwable $ex) {
        }
    }
    return $ok;
}

/** Admin-URL einer Plugin (null, wenn keine Admin-Seite vorhanden). */
function integrationAdminUrl(array $entry): ?string
{
    if (($entry['admin_url'] ?? null) !== null) {
        return (string) $entry['admin_url'];
    }
    return null;
}

/**
 * Autoload-Dateien aktiver hochgeladener Plugins laden (nur PHP,
 * nur innerhalb des Seiten-Roots bzw. integrations/<id>/). Wird am Ende
 * von includes/functions.php aufgerufen — Fehler in einer Plugin
 * dürfen die Seite nie brechen.
 */
function loadActiveIntegrationAutoloads(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $rows = integrationDbRows();
        $root = realpath(__DIR__ . '/..');
        if ($root === false) {
            return;
        }
        foreach ($rows as $id => $row) {
            if ((string) ($row['source'] ?? '') !== 'upload' || (string) ($row['status'] ?? '') !== 'aktiv') {
                continue;
            }
            $autoload = json_decode((string) ($row['autoload'] ?? '[]'), true);
            if (!is_array($autoload)) {
                continue;
            }
            $deploy = json_decode((string) ($row['deploy_mapping'] ?? '[]'), true);
            if (!is_array($deploy)) {
                $deploy = [];
            }
            foreach ($autoload as $file) {
                $file = (string) $file;
                if (!integrationPathSafe($file) || !str_ends_with($file, '.php')) {
                    continue;
                }
                $candidate = null;
                if (isset($deploy[$file]) && is_string($deploy[$file])) {
                    $candidate = $root . '/' . $deploy[$file];
                } elseif (is_file(integrationsDir() . '/' . $id . '/' . $file)) {
                    $candidate = integrationsDir() . '/' . $id . '/' . $file;
                } elseif (is_file($root . '/' . $file)) {
                    $candidate = $root . '/' . $file;
                }
                if ($candidate === null) {
                    continue;
                }
                $real = realpath($candidate);
                if ($real === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                    continue;
                }
                try {
                    require_once $real;
                } catch (Throwable $ex) {
                }
            }
        }
    } catch (Throwable $ex) {
    }
}
