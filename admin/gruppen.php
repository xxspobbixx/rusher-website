<?php
// v9.3.0 Admin: Gruppen & Berechtigungen — Gruppen-Editor (Karten,
// Anlegen/Bearbeiten/Klonen/Löschen, Drag-Sortierung), Berechtigungs-
// Matrix mit Tri-State (erlauben/verbieten/erben), Presets, Gruppen-
// Vergleich, effektive Rechte je Mitglied, Massen-Zuweisung sowie
// Import/Export als JSON. Die Admin-Gruppe (Aussperr-Schutz) hat immer alle Rechte und
// ihre Matrix ist gesperrt; gefährliche Rechte (Admin-Panel u. a.)
// sind nur für Admin setzbar — Ausnahme: moderate.ban für Moderator.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/member_auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';

/** Audit-Log schreiben, falls vorhanden. */
function gruppenAudit(string $action, string $details): void
{
    if (function_exists('auditLog')) {
        auditLog($action, $details);
    }
}

/** Spalten von member_groups (icon/nameplate/parent_id kommen per Migration). */
function gruppenColumns(PDO $pdo): array
{
    static $cols = null;
    if ($cols !== null) {
        return $cols;
    }
    $cols = [];
    try {
        $table = (defined('DB_PREFIX') ? (string) DB_PREFIX : '') . 'member_groups';
        $stmt = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t');
        $stmt->execute([':t' => $table]);
        foreach ($stmt->fetchAll() as $r) {
            $cols[(string) $r['COLUMN_NAME']] = true;
        }
    } catch (Throwable $ex) {
    }
    if ($cols === []) {
        // Fallback: Kernspalten annehmen, neue Spalten nur wenn vorhanden.
        $cols = array_fill_keys(['id', 'name', 'slug', 'color', 'badge_text', 'badge_color', 'description', 'is_default', 'is_system', 'sort_order'], true);
    }
    return $cols;
}

/** Alle Gruppen frisch aus der DB (allGroups() cached je Request). */
function gruppenFresh(PDO $pdo): array
{
    try {
        $rows = $pdo->query('SELECT * FROM {member_groups} ORDER BY sort_order ASC, id ASC')->fetchAll();
        if ($rows !== []) {
            return array_map('gruppenNormalize', $rows);
        }
    } catch (Throwable $ex) {
    }
    return array_map('gruppenNormalize', allGroups());
}

/** Fehlende Felder (alte DB ohne Migration) mit Defaults füllen. */
function gruppenNormalize(array $g): array
{
    $g += ['icon' => '', 'nameplate' => '', 'parent_id' => null, 'color' => '#16a34a',
        'badge_text' => '', 'badge_color' => '#ffffff', 'description' => '',
        'is_default' => 0, 'is_system' => 0, 'sort_order' => 0];
    return $g;
}

/** Eindeutigen Slug erzeugen (max. 30 Zeichen, wie die DB-Spalte). */
function gruppenUniqueSlug(PDO $pdo, string $base, int $exceptId = 0): string
{
    $slug = mb_substr(slugify($base), 0, 30);
    if ($slug === '') {
        $slug = 'gruppe';
    }
    $candidate = $slug;
    $i = 2;
    while (true) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM {member_groups} WHERE slug = :s AND id <> :id');
        $stmt->execute([':s' => $candidate, ':id' => $exceptId]);
        if ((int) $stmt->fetchColumn() === 0) {
            return $candidate;
        }
        $suffix = '-' . $i;
        $candidate = mb_substr($slug, 0, 30 - strlen($suffix)) . $suffix;
        $i++;
    }
}

/** Hex-Farbe prüfen, sonst Fallback. */
function gruppenColor(string $value, string $fallback): string
{
    return preg_match('/^#[0-9a-fA-F]{6}$/', trim($value)) ? strtolower(trim($value)) : $fallback;
}

/** Erzeugt einen Zyklus? Eltern-Kette ab $parentId verfolgen. */
function gruppenCycle(array $byId, int $groupId, ?int $parentId): bool
{
    $seen = [];
    $cur = $parentId;
    while ($cur !== null && $cur > 0) {
        if ($cur === $groupId || isset($seen[$cur])) {
            return true;
        }
        $seen[$cur] = true;
        $cur = isset($byId[$cur]) ? (int) ($byId[$cur]['parent_id'] ?? 0) : 0;
        $cur = $cur > 0 ? $cur : null;
    }
    return false;
}

/** Tri-State-Werte einer Gruppe schreiben (Upsert je Berechtigung). */
function gruppenWriteStates(PDO $pdo, int $groupId, string $slug, array $states): void
{
    $dangerous = permissionDangerousKeys();
    $stmt = $pdo->prepare('INSERT INTO {group_permissions} (group_id, permission_key, allowed) VALUES (:g, :k, :a) ON DUPLICATE KEY UPDATE allowed = VALUES(allowed)');
    foreach (permissionList() as $key => $def) {
        $state = (int) ($states[$key] ?? -1);
        $state = max(-1, min(1, $state));
        // Gefährliche Rechte nie an Nicht-Admins — nur moderate.ban für Moderator.
        if (in_array($key, $dangerous, true) && !($key === 'moderate.ban' && $slug === 'moderator')) {
            $state = 0;
        }
        $stmt->execute([':g' => $groupId, ':k' => $key, ':a' => $state]);
    }
}

/** Gruppen-Felder schreiben (nur vorhandene Spalten), gibt ID zurück. */
function gruppenWriteGroup(PDO $pdo, array $cols, array $data, int $id): int
{
    $fields = [];
    $params = [];
    foreach (['name', 'slug', 'icon', 'color', 'badge_text', 'badge_color', 'nameplate', 'description', 'parent_id', 'is_default', 'is_system', 'sort_order'] as $col) {
        if (!isset($cols[$col]) || !array_key_exists($col, $data)) {
            continue;
        }
        $fields[] = $col . ' = :' . $col;
        $params[':' . $col] = $data[$col];
    }
    if ($id > 0) {
        $params[':id'] = $id;
        $stmt = $pdo->prepare('UPDATE {member_groups} SET ' . implode(', ', $fields) . ' WHERE id = :id');
    } else {
        $names = [];
        $holders = [];
        foreach ($params as $holder => $value) {
            $names[] = substr($holder, 1);
            $holders[] = $holder;
        }
        $stmt = $pdo->prepare('INSERT INTO {member_groups} (' . implode(', ', $names) . ') VALUES (' . implode(', ', $holders) . ')');
    }
    // Explizit binden, damit parent_id = NULL wirklich NULL bleibt
    // (execute(array) würde null als leeren String binden).
    foreach ($params as $holder => $value) {
        $type = $value === null ? PDO::PARAM_NULL : (is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        $stmt->bindValue($holder, $value, $type);
    }
    $stmt->execute();
    return $id > 0 ? $id : (int) $pdo->lastInsertId();
}

$cols = gruppenColumns($pdo);
$groups = gruppenFresh($pdo);
$byId = [];
$bySlug = [];
foreach ($groups as $g) {
    $byId[(int) $g['id']] = $g;
    $bySlug[(string) $g['slug']] = $g;
}

// --- Export: Gruppen + Tri-State-Werte + parent_slug als JSON ---
if (isset($_GET['export'])) {
    $exportGroups = [];
    foreach ($groups as $g) {
        $parentId = (int) ($g['parent_id'] ?? 0);
        $exportGroups[] = [
            'name' => (string) $g['name'],
            'slug' => (string) $g['slug'],
            'icon' => (string) ($g['icon'] ?? ''),
            'color' => (string) $g['color'],
            'badge_text' => (string) $g['badge_text'],
            'badge_color' => (string) $g['badge_color'],
            'nameplate' => (string) ($g['nameplate'] ?? ''),
            'description' => (string) $g['description'],
            'parent_slug' => $parentId > 0 && isset($byId[$parentId]) ? (string) $byId[$parentId]['slug'] : null,
            'is_default' => (int) $g['is_default'],
            'is_system' => (int) $g['is_system'],
            'sort_order' => (int) $g['sort_order'],
            'permissions' => groupPermissionStates($g),
        ];
    }
    $json = json_encode([
        'exportiert_am' => date('c'),
        'version' => defined('SITE_VERSION') ? (string) SITE_VERSION : '',
        'groups' => $exportGroups,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="gruppen-export.json"');
    echo $json === false ? '{"groups":[]}' : $json;
    gruppenAudit('gruppen_export', 'Gruppen & Berechtigungen als JSON exportiert (' . count($exportGroups) . ' Gruppen).');
    exit;
}

$matrixId = (int) ($_GET['matrix'] ?? $_GET['gruppe'] ?? 0);
$editId = (int) ($_GET['bearbeiten'] ?? 0);

// --- POST-Aktionen ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aktion = (string) ($_POST['aktion'] ?? '');
    try {
        if ($aktion === 'speichern') {
            $id = (int) ($_POST['id'] ?? 0);
            $existing = $id > 0 ? ($byId[$id] ?? null) : null;
            if ($id > 0 && $existing === null) {
                throw new RuntimeException('Gruppe nicht gefunden.');
            }
            $isAdminGroup = $existing !== null && (string) $existing['slug'] === 'admin';
            // Admin-Name ist schreibgeschützt.
            $name = $isAdminGroup ? (string) $existing['name'] : trim((string) ($_POST['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 50) {
                throw new RuntimeException('Bitte einen Gruppennamen angeben (max. 50 Zeichen).');
            }
            $parentId = (int) ($_POST['parent_id'] ?? 0);
            $parentId = $parentId > 0 ? $parentId : null;
            if ($parentId !== null && !isset($byId[$parentId])) {
                throw new RuntimeException('Eltern-Gruppe nicht gefunden.');
            }
            if ($id > 0 && gruppenCycle($byId, $id, $parentId)) {
                throw new RuntimeException('Eltern-Gruppe würde einen Zyklus erzeugen — bitte eine andere wählen.');
            }
            $isDefault = !empty($_POST['is_default']) ? 1 : 0;
            $isSystem = $existing !== null ? (int) $existing['is_system'] : 0;
            if ($isDefault === 1 && ($isSystem === 1 || $isAdminGroup)) {
                throw new RuntimeException('Admin-/Systemgruppen können keine Standardgruppe sein.');
            }
            if ($isDefault === 0 && $existing !== null && (int) $existing['is_default'] === 1) {
                throw new RuntimeException('Die Standardgruppe kann nicht abgewählt werden — bitte zuerst eine andere Gruppe als Standard setzen.');
            }
            $data = [
                'name' => $name,
                'icon' => mb_substr(trim((string) ($_POST['icon'] ?? '')), 0, 16),
                'color' => gruppenColor((string) ($_POST['color'] ?? ''), '#16a34a'),
                'badge_text' => mb_substr(trim((string) ($_POST['badge_text'] ?? '')), 0, 20),
                'badge_color' => gruppenColor((string) ($_POST['badge_color'] ?? ''), '#ffffff'),
                'nameplate' => mb_substr(trim((string) ($_POST['nameplate'] ?? '')), 0, 50),
                'description' => mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 255),
                'parent_id' => $parentId,
                'is_default' => $isDefault,
                'sort_order' => (int) ($_POST['sort_order'] ?? 0),
            ];
            $pdo->beginTransaction();
            if ($isDefault === 1) {
                // Nur eine Standardgruppe.
                $pdo->exec('UPDATE {member_groups} SET is_default = 0');
            }
            if ($existing === null) {
                $data['slug'] = gruppenUniqueSlug($pdo, $name);
                $data['is_system'] = 0;
                if ($data['sort_order'] === 0) {
                    $data['sort_order'] = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM {member_groups}')->fetchColumn();
                }
                $newId = gruppenWriteGroup($pdo, $cols, $data, 0);
                // Neue Gruppe startet mit dem Member-Preset.
                $states = [];
                foreach (permissionPresets()['member']['perms'] as $key => $allowed) {
                    $states[$key] = $allowed ? 1 : 0;
                }
                gruppenWriteStates($pdo, $newId, (string) $data['slug'], $states);
                $msg = 'Gruppe „' . $name . '" angelegt (Member-Preset) — Rechte in der Matrix anpassen.';
                gruppenAudit('gruppe_angelegt', 'Gruppe „' . $name . '" (' . $data['slug'] . ') angelegt.');
                $editId = $newId;
                $matrixId = $newId;
            } else {
                gruppenWriteGroup($pdo, $cols, $data, $id);
                $msg = 'Gruppe „' . $name . '" gespeichert.';
                gruppenAudit('gruppe_gespeichert', 'Gruppe „' . $name . '" (' . (string) $existing['slug'] . ') gespeichert.');
                $editId = $id;
            }
            $pdo->commit();
        } elseif ($aktion === 'klonen') {
            $id = (int) ($_POST['id'] ?? 0);
            $src = $byId[$id] ?? null;
            if ($src === null) {
                throw new RuntimeException('Gruppe nicht gefunden.');
            }
            if ((string) $src['slug'] === 'admin' && empty($_POST['bestaetigt'])) {
                throw new RuntimeException('Klon der Admin-Gruppe bitte ausdrücklich bestätigen (alle Rechte außer den gefährlichen).');
            }
            $name = mb_substr((string) $src['name'] . ' (Kopie)', 0, 50);
            $slug = gruppenUniqueSlug($pdo, (string) $src['slug'] . '-kopie');
            $pdo->beginTransaction();
            $newId = gruppenWriteGroup($pdo, $cols, [
                'name' => $name, 'slug' => $slug,
                'icon' => (string) ($src['icon'] ?? ''), 'color' => (string) $src['color'],
                'badge_text' => (string) $src['badge_text'], 'badge_color' => (string) $src['badge_color'],
                'nameplate' => (string) ($src['nameplate'] ?? ''), 'description' => (string) $src['description'],
                'parent_id' => (int) ($src['parent_id'] ?? 0) > 0 ? (int) $src['parent_id'] : null,
                'is_default' => 0, 'is_system' => 0,
                'sort_order' => (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM {member_groups}')->fetchColumn(),
            ], 0);
            gruppenWriteStates($pdo, $newId, $slug, groupPermissionStates($src));
            $pdo->commit();
            $msg = 'Gruppe „' . (string) $src['name'] . '" als „' . $name . '" geklont.';
            gruppenAudit('gruppe_geklont', 'Gruppe „' . (string) $src['name'] . '" als „' . $name . '" (' . $slug . ') geklont.');
            $editId = $newId;
            $matrixId = $newId;
        } elseif ($aktion === 'loeschen') {
            $id = (int) ($_POST['id'] ?? 0);
            $g = $byId[$id] ?? null;
            if ($g === null) {
                throw new RuntimeException('Gruppe nicht gefunden.');
            }
            if ((string) $g['slug'] === 'admin' || (int) $g['is_system'] === 1 || (int) $g['is_default'] === 1) {
                throw new RuntimeException('Admin-, System- und Standardgruppen können nicht gelöscht werden.');
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM {members} WHERE group_id = :g');
            $stmt->execute([':g' => $id]);
            $memberCount = (int) $stmt->fetchColumn();
            $zielId = (int) ($_POST['ziel_gruppe'] ?? 0);
            if ($memberCount > 0) {
                if (empty($_POST['bestaetigt'])) {
                    throw new RuntimeException('Gruppe hat ' . $memberCount . ' Mitglieder — Verschieben bitte bestätigen.');
                }
                $ziel = $byId[$zielId] ?? null;
                if ($ziel === null || $zielId === $id || (int) $ziel['is_system'] === 1 || (string) $ziel['slug'] === 'admin') {
                    throw new RuntimeException('Bitte eine gültige Zielgruppe für die Mitglieder wählen (keine Admin-/Systemgruppe).');
                }
            }
            $pdo->beginTransaction();
            if ($memberCount > 0) {
                $pdo->prepare('UPDATE {members} SET group_id = :ziel WHERE group_id = :g')
                    ->execute([':ziel' => $zielId, ':g' => $id]);
            }
            if (isset($cols['parent_id'])) {
                // Kinder-Gruppen verlieren ihre Eltern-Referenz.
                $pdo->prepare('UPDATE {member_groups} SET parent_id = NULL WHERE parent_id = :g')->execute([':g' => $id]);
            }
            $pdo->prepare('DELETE FROM {group_permissions} WHERE group_id = :g')->execute([':g' => $id]);
            $pdo->prepare('DELETE FROM {member_groups} WHERE id = :g')->execute([':g' => $id]);
            $pdo->commit();
            $msg = 'Gruppe „' . (string) $g['name'] . '" gelöscht'
                . ($memberCount > 0 ? ' — ' . $memberCount . ' Mitglieder nach „' . (string) $byId[$zielId]['name'] . '" verschoben.' : '.');
            gruppenAudit('gruppe_geloescht', 'Gruppe „' . (string) $g['name'] . '" gelöscht, ' . $memberCount . ' Mitglieder verschoben.');
            $editId = 0;
            if ($matrixId === $id) {
                $matrixId = 0;
            }
        } elseif ($aktion === 'matrix') {
            $id = (int) ($_POST['gruppe_id'] ?? 0);
            $g = $byId[$id] ?? null;
            if ($g === null) {
                throw new RuntimeException('Gruppe nicht gefunden.');
            }
            if ((string) $g['slug'] === 'admin') {
                throw new RuntimeException('Die Admin-Gruppe hat immer alle Rechte — ihre Matrix ist gesperrt.');
            }
            $preset = (string) ($_POST['preset'] ?? '');
            $presets = permissionPresets();
            if ($preset !== '' && !isset($presets[$preset])) {
                throw new RuntimeException('Unbekanntes Preset.');
            }
            if ($preset === 'admin' && empty($_POST['bestaetigt'])) {
                throw new RuntimeException('Das Admin-Preset (alle Rechte) bitte ausdrücklich bestätigen.');
            }
            if ($preset !== '') {
                $states = [];
                foreach ($presets[$preset]['perms'] as $key => $allowed) {
                    $states[$key] = $allowed ? 1 : 0;
                }
            } else {
                $posted = $_POST['perm'] ?? [];
                if (!is_array($posted)) {
                    $posted = [];
                }
                $states = [];
                foreach (permissionList() as $key => $def) {
                    $states[$key] = max(-1, min(1, (int) ($posted[$key] ?? -1)));
                }
            }
            $pdo->beginTransaction();
            gruppenWriteStates($pdo, $id, (string) $g['slug'], $states);
            $pdo->commit();
            $msg = 'Berechtigungen für „' . (string) $g['name'] . '" gespeichert'
                . ($preset !== '' ? ' (Preset: ' . $presets[$preset]['label'] . ')' : '')
                . ' — sie gelten sofort. Gefährliche Rechte bleiben Admin-only'
                . ((string) $g['slug'] === 'moderator' ? ' (Ausnahme: Mitglieder sperren).' : '.');
            gruppenAudit('permission_change', 'Matrix der Gruppe „' . (string) $g['name'] . '" gespeichert'
                . ($preset !== '' ? ' (Preset ' . $preset . ')' : '') . '.');
            $matrixId = $id;
        } elseif ($aktion === 'bulk_zuweisen') {
            $zielId = (int) ($_POST['ziel_gruppe'] ?? 0);
            $ziel = $byId[$zielId] ?? null;
            if ($ziel === null) {
                throw new RuntimeException('Zielgruppe nicht gefunden.');
            }
            if ((int) $ziel['is_system'] === 1) {
                throw new RuntimeException('Systemgruppen können nicht zugewiesen werden.');
            }
            if ((string) $ziel['slug'] === 'admin' && empty($_POST['bestaetigt'])) {
                throw new RuntimeException('Zuweisung zur Admin-Gruppe bitte ausdrücklich bestätigen (alle Rechte + Panel-Zugang).');
            }
            $ids = $_POST['mitglieder'] ?? [];
            if (!is_array($ids)) {
                $ids = [];
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $v): bool => $v > 0)));
            if ($ids === []) {
                throw new RuntimeException('Bitte mindestens ein Mitglied auswählen.');
            }
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare('UPDATE {members} SET group_id = ? WHERE id IN (' . $placeholders . ')');
            $stmt->execute(array_merge([$zielId], $ids));
            $msg = $stmt->rowCount() . ' Mitglieder der Gruppe „' . (string) $ziel['name'] . '" zugewiesen.';
            gruppenAudit('mitglieder_gruppe_bulk', $stmt->rowCount() . ' Mitglieder Gruppe „' . (string) $ziel['name'] . '" zugewiesen.');
        } elseif ($aktion === 'sortieren') {
            $raw = $_POST['reihenfolge'] ?? [];
            if (is_string($raw)) {
                $raw = explode(',', $raw);
            }
            if (!is_array($raw)) {
                $raw = [];
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', $raw), static fn(int $v): bool => $v > 0 && isset($byId[$v]))));
            if ($ids === []) {
                throw new RuntimeException('Keine gültige Reihenfolge übermittelt.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('UPDATE {member_groups} SET sort_order = :s WHERE id = :id');
            foreach ($ids as $i => $gid) {
                $stmt->execute([':s' => $i + 1, ':id' => $gid]);
            }
            $pdo->commit();
            $msg = 'Reihenfolge der Gruppen gespeichert.';
            gruppenAudit('gruppen_sortiert', 'Gruppen-Reihenfolge geändert: ' . implode(',', $ids) . '.');
        } elseif ($aktion === 'import') {
            if (empty($_POST['bestaetigt'])) {
                throw new RuntimeException('Import bitte ausdrücklich bestätigen (bestehende Gruppen werden per Slug überschrieben).');
            }
            $jsonText = trim((string) ($_POST['import_json'] ?? ''));
            if (isset($_FILES['import_datei']) && (int) ($_FILES['import_datei']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $tmp = (string) ($_FILES['import_datei']['tmp_name'] ?? '');
                if ($tmp !== '' && is_uploaded_file($tmp)) {
                    $jsonText = (string) file_get_contents($tmp);
                }
            }
            if ($jsonText === '') {
                throw new RuntimeException('Bitte eine JSON-Datei wählen oder JSON einfügen.');
            }
            $decoded = json_decode($jsonText, true);
            if (!is_array($decoded)) {
                throw new RuntimeException('Ungültiges JSON — Import abgebrochen.');
            }
            $importGroups = $decoded['groups'] ?? $decoded;
            if (!is_array($importGroups)) {
                throw new RuntimeException('JSON enthält keine Gruppenliste („groups").');
            }
            $imported = 0;
            $skipped = 0;
            $parentLinks = []; // slug => parent_slug (zweiter Durchlauf)
            $pdo->beginTransaction();
            foreach ($importGroups as $entry) {
                if (!is_array($entry)) {
                    $skipped++;
                    continue;
                }
                $slug = mb_substr(slugify((string) ($entry['slug'] ?? $entry['name'] ?? '')), 0, 30);
                // Admin-Gruppe wird nie importiert/überschrieben.
                if ($slug === '' || $slug === 'admin') {
                    $skipped++;
                    continue;
                }
                $existing = $bySlug[$slug] ?? null;
                $name = mb_substr(trim((string) ($entry['name'] ?? $slug)), 0, 50);
                if ($name === '') {
                    $name = $slug;
                }
                $isSystem = $existing !== null ? (int) $existing['is_system'] : 0;
                $isDefault = !empty($entry['is_default']) && $isSystem === 0 ? 1 : 0;
                if ($isDefault === 1) {
                    $pdo->exec('UPDATE {member_groups} SET is_default = 0');
                }
                $gid = gruppenWriteGroup($pdo, $cols, [
                    'name' => $name, 'slug' => $slug,
                    'icon' => mb_substr(trim((string) ($entry['icon'] ?? '')), 0, 16),
                    'color' => gruppenColor((string) ($entry['color'] ?? ''), '#16a34a'),
                    'badge_text' => mb_substr(trim((string) ($entry['badge_text'] ?? '')), 0, 20),
                    'badge_color' => gruppenColor((string) ($entry['badge_color'] ?? ''), '#ffffff'),
                    'nameplate' => mb_substr(trim((string) ($entry['nameplate'] ?? '')), 0, 50),
                    'description' => mb_substr(trim((string) ($entry['description'] ?? '')), 0, 255),
                    'is_default' => $isDefault,
                    'is_system' => $isSystem,
                    'sort_order' => (int) ($entry['sort_order'] ?? ($existing['sort_order'] ?? 999)),
                ], $existing !== null ? (int) $existing['id'] : 0);
                $statesRaw = $entry['permissions'] ?? $entry['states'] ?? [];
                if (is_array($statesRaw) && $statesRaw !== []) {
                    $states = [];
                    foreach ($statesRaw as $key => $value) {
                        $states[(string) $key] = is_bool($value) ? ($value ? 1 : 0) : max(-1, min(1, (int) $value));
                    }
                    // Gefährliche Rechte werden in gruppenWriteStates entfernt.
                    gruppenWriteStates($pdo, $gid, $slug, $states);
                }
                if (array_key_exists('parent_slug', $entry)) {
                    $parentLinks[$slug] = is_string($entry['parent_slug']) && $entry['parent_slug'] !== ''
                        ? $entry['parent_slug'] : null;
                }
                $imported++;
            }
            // Eltern-Verknüpfungen erst nach allen Gruppen setzen (Zyklus-Schutz).
            if (isset($cols['parent_id']) && $parentLinks !== []) {
                $fresh = gruppenFresh($pdo);
                $freshById = [];
                $freshBySlug = [];
                foreach ($fresh as $g) {
                    $freshById[(int) $g['id']] = $g;
                    $freshBySlug[(string) $g['slug']] = $g;
                }
                $stmt = $pdo->prepare('UPDATE {member_groups} SET parent_id = :p WHERE id = :id');
                foreach ($parentLinks as $slug => $parentSlug) {
                    $child = $freshBySlug[$slug] ?? null;
                    if ($parentSlug === null) {
                        if ($child !== null) {
                            $pdo->prepare('UPDATE {member_groups} SET parent_id = NULL WHERE id = :id')
                                ->execute([':id' => (int) $child['id']]);
                        }
                        continue;
                    }
                    $parent = $freshBySlug[$parentSlug] ?? null;
                    if ($child === null || $parent === null || (string) $parentSlug === 'admin') {
                        continue;
                    }
                    if (!gruppenCycle($freshById, (int) $child['id'], (int) $parent['id'])) {
                        $stmt->execute([':p' => (int) $parent['id'], ':id' => (int) $child['id']]);
                        $freshById[(int) $child['id']]['parent_id'] = (int) $parent['id'];
                    }
                }
            }
            $pdo->commit();
            $msg = 'Import fertig: ' . $imported . ' Gruppen übernommen'
                . ($skipped > 0 ? ', ' . $skipped . ' übersprungen (u. a. Admin)' : '')
                . '. Gefährliche Rechte wurden entfernt.';
            gruppenAudit('gruppen_import', 'Gruppen-Import: ' . $imported . ' übernommen, ' . $skipped . ' übersprungen.');
        } else {
            throw new RuntimeException('Unbekannte Aktion.');
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $err = $ex->getMessage();
    }
    // Nach Änderungen frisch laden (Cache von allGroups() gilt je Request).
    $groups = gruppenFresh($pdo);
    $byId = [];
    $bySlug = [];
    foreach ($groups as $g) {
        $byId[(int) $g['id']] = $g;
        $bySlug[(string) $g['slug']] = $g;
    }
}

// --- Auswahl / Anzeige-Daten ---
if ($matrixId <= 0 || !isset($byId[$matrixId])) {
    $matrixId = 0;
    foreach ($groups as $g) {
        if ((int) $g['is_default'] === 1) {
            $matrixId = (int) $g['id'];
            break;
        }
    }
    if ($matrixId <= 0 && $groups !== []) {
        $matrixId = (int) $groups[0]['id'];
    }
}
$matrixGroup = $byId[$matrixId] ?? null;
$editGroup = $editId > 0 ? ($byId[$editId] ?? null) : null;
$formGroup = $editGroup ?? ['id' => 0, 'name' => '', 'slug' => '', 'icon' => '👤', 'color' => '#16a34a',
    'badge_text' => '', 'badge_color' => '#ffffff', 'nameplate' => '', 'description' => '',
    'parent_id' => null, 'is_default' => 0, 'is_system' => 0, 'sort_order' => 0];

$memberCounts = [];
try {
    foreach ($pdo->query('SELECT group_id, COUNT(*) AS c FROM {members} WHERE group_id IS NOT NULL GROUP BY group_id')->fetchAll() as $r) {
        $memberCounts[(int) $r['group_id']] = (int) $r['c'];
    }
} catch (Throwable $ex) {
}
$perms = permissionList();
$meta = permissionMeta();
$cats = permissionCategories();
$catOrder = ['admin', 'moderation', 'inhalte', 'community', 'shop_spiele', 'system'];
$grouped = [];
foreach ($perms as $key => $def) {
    $grouped[(string) ($meta[$key][0] ?? 'system')][$key] = $def;
}
$presets = permissionPresets();
$dangerous = permissionDangerousKeys();
$matrixStates = $matrixGroup !== null ? groupPermissionStates($matrixGroup) : [];
$matrixEffective = $matrixGroup !== null ? groupPermissions($matrixGroup) : [];

// --- Vergleich zweier Gruppen ---
$compareA = (int) ($_GET['vergleich_a'] ?? 0);
$compareB = (int) ($_GET['vergleich_b'] ?? 0);
$diffRows = [];
if (isset($byId[$compareA], $byId[$compareB]) && $compareA !== $compareB) {
    $statesA = groupPermissionStates($byId[$compareA]);
    $statesB = groupPermissionStates($byId[$compareB]);
    $effA = groupPermissions($byId[$compareA]);
    $effB = groupPermissions($byId[$compareB]);
    foreach ($perms as $key => $def) {
        if (($statesA[$key] ?? -1) !== ($statesB[$key] ?? -1) || !empty($effA[$key]) !== !empty($effB[$key])) {
            $diffRows[] = ['key' => $key, 'label' => (string) ($meta[$key][1] ?? $def[1]),
                'cat' => (string) ($cats[$meta[$key][0] ?? 'system'] ?? ''),
                'stateA' => (int) ($statesA[$key] ?? -1), 'stateB' => (int) ($statesB[$key] ?? -1),
                'effA' => !empty($effA[$key]), 'effB' => !empty($effB[$key])];
        }
    }
}
$stateLabel = static fn(int $s): string => $s === 1 ? 'Erlauben' : ($s === 0 ? 'Verbieten' : 'Erben');

// --- Effektive Rechte je Mitglied (Benutzername oder ID) ---
$memberSearch = trim((string) ($_GET['mitglied_suche'] ?? $_GET['testen'] ?? ''));
$foundMember = null;
$foundDetailed = null;
if ($memberSearch !== '') {
    try {
        if (ctype_digit($memberSearch)) {
            $stmt = $pdo->prepare('SELECT * FROM {members} WHERE id = :id OR username = :u LIMIT 1');
            $stmt->execute([':id' => (int) $memberSearch, ':u' => $memberSearch]);
            $row = $stmt->fetch();
        } else {
            $stmt = $pdo->prepare('SELECT * FROM {members} WHERE username = :u1 OR display_name = :u2 LIMIT 1');
            $stmt->execute([':u1' => $memberSearch, ':u2' => $memberSearch]);
            $row = $stmt->fetch();
            if ($row === false) {
                $stmt = $pdo->prepare('SELECT * FROM {members} WHERE username LIKE :like ORDER BY username ASC LIMIT 1');
                $stmt->execute([':like' => '%' . $memberSearch . '%']);
                $row = $stmt->fetch();
            }
        }
        if ($row !== false) {
            $foundMember = $row;
            $foundDetailed = memberEffectivePermissionsDetailed($row);
        } elseif ($err === '') {
            $err = 'Mitglied „' . $memberSearch . '" nicht gefunden.';
        }
    } catch (Throwable $ex) {
        if ($err === '') {
            $err = 'Mitgliedersuche fehlgeschlagen: ' . $ex->getMessage();
        }
    }
}

// --- Mitglieder für Massen-Zuweisung (max. 200) ---
$bulkMembers = [];
try {
    $bulkMembers = $pdo->query('SELECT id, username, display_name, group_id, status FROM {members} ORDER BY username ASC LIMIT 200')->fetchAll();
} catch (Throwable $ex) {
}

admin_page_start('Gruppen & Berechtigungen', 'gruppen', [
    'subtitle' => 'Gruppen anlegen, sortieren und Rechte in der Matrix setzen (erlauben / verbieten / erben). Admin hat immer alle Rechte; gefährliche Rechte bleiben Admin-only.',
    'actions' => '<a class="btn" href="gruppen.php?export=1">⬇ JSON-Export</a> <a class="btn btn-ghost" href="#bearbeiten">+ Neue Gruppe</a>',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>

<style>
.grp-search { display:flex; flex-wrap:wrap; gap:10px; align-items:end; margin:0 0 14px; }
.grp-search label { flex:1 1 240px; }
.grp-search input, .grp-form input, .grp-form select, .grp-form textarea,
.grp-inline input, .grp-inline select, .grp-inline textarea { min-height:44px; }
.grp-cards { display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:14px; }
.group-card { border-top:5px solid #16a34a; }
.group-card.dragging { opacity:.45; }
.group-card .grp-head { display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
.group-card .grp-icon { font-size:1.6rem; line-height:1; }
.grp-drag { cursor:grab; min-width:44px; min-height:44px; display:inline-flex; align-items:center; justify-content:center; font-size:1.2rem; }
.grp-actions { display:flex; flex-wrap:wrap; gap:8px; margin-top:10px; }
.grp-actions .btn, .grp-actions button { min-height:44px; display:inline-flex; align-items:center; }
.grp-inline { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-top:10px; }
.grp-inline select { flex:1 1 160px; }
.grp-check { display:inline-flex; gap:8px; align-items:center; min-height:44px; cursor:pointer; }
.grp-check input { width:22px; height:22px; }
.grp-form { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px; }
.grp-form label { display:flex; flex-direction:column; gap:6px; }
.grp-form .wide { grid-column:1 / -1; }
.grp-table-wrap { overflow-x:auto; -webkit-overflow-scrolling:touch; }
.grp-table { width:100%; border-collapse:collapse; }
.grp-table th, .grp-table td { padding:10px 8px; border-bottom:1px solid var(--line,#e5e7eb); text-align:left; vertical-align:middle; }
.grp-table input[type="checkbox"] { width:22px; height:22px; }
.perm-cat-head { position:sticky; top:0; background:var(--card,#fff); padding:10px 0; z-index:2; }
.perm-row { display:flex; flex-wrap:wrap; gap:10px; align-items:center; justify-content:space-between; padding:10px 0; border-bottom:1px solid var(--line,#e5e7eb); }
.perm-row .perm-info { flex:1 1 260px; }
.perm-tri { display:flex; gap:6px; flex-wrap:wrap; }
.perm-tri label { display:inline-flex; gap:6px; align-items:center; min-height:44px; padding:6px 10px; border:1px solid var(--line,#e5e7eb); border-radius:10px; cursor:pointer; }
.perm-tri input { width:20px; height:20px; }
.grp-badge-preview { display:inline-block; padding:3px 10px; border-radius:999px; font-weight:700; font-size:.8rem; }
@media (max-width:700px) {
  .grp-cards { grid-template-columns:1fr; }
  .grp-form { grid-template-columns:1fr; }
  .perm-row { flex-direction:column; align-items:stretch; }
  .perm-tri label { flex:1 1 30%; justify-content:center; }
  .grp-actions .btn, .grp-actions button, .grp-inline button { flex:1 1 auto; justify-content:center; }
}
</style>

<div class="grp-search">
  <label>Suche (filtert Gruppen-Karten und Matrix)
    <input type="search" id="gruppenSuche" placeholder="Gruppe oder Berechtigung suchen …" autocomplete="off">
  </label>
</div>

<h2 id="gruppen">Gruppen</h2>
<p class="muted">Karten per Ziehen (⠿) sortieren, dann „Reihenfolge speichern".</p>
<div class="grp-cards" id="gruppenKarten">
  <?php foreach ($groups as $g): ?>
    <?php
    $gid = (int) $g['id'];
    $slug = (string) $g['slug'];
    $allowedCount = count(array_filter(groupPermissions($g)));
    $parentName = (int) ($g['parent_id'] ?? 0) > 0 && isset($byId[(int) $g['parent_id']]) ? (string) $byId[(int) $g['parent_id']]['name'] : '';
    $deletable = $slug !== 'admin' && (int) $g['is_system'] !== 1 && (int) $g['is_default'] !== 1;
    $searchText = mb_strtolower($g['name'] . ' ' . $slug . ' ' . ($g['description'] ?? '') . ' ' . ($g['badge_text'] ?? '') . ' ' . ($g['nameplate'] ?? ''));
    ?>
    <article class="card group-card" draggable="true" data-id="<?php echo $gid; ?>" data-search="<?php echo e($searchText); ?>"
             style="border-top-color:<?php echo e(gruppenColor((string) $g['color'], '#16a34a')); ?>;">
      <div class="grp-head">
        <span class="grp-drag" title="Ziehen zum Sortieren" aria-hidden="true">⠿</span>
        <span class="grp-icon" aria-hidden="true"><?php echo e((string) ($g['icon'] ?? '')); ?></span>
        <h3 style="margin:0;"><?php echo e((string) $g['name']); ?></h3>
        <?php echo groupBadgePreview($g); ?>
      </div>
      <p class="muted small">
        <code><?php echo e($slug); ?></code>
        <?php if ((string) ($g['nameplate'] ?? '') !== ''): ?> · Namensschild: <?php echo e((string) $g['nameplate']); ?><?php endif; ?>
        <?php if ($parentName !== ''): ?> · erbt von „<?php echo e($parentName); ?>"<?php endif; ?>
        <?php if ((int) $g['is_default'] === 1): ?> · ⭐ Standardgruppe<?php endif; ?>
        <?php if ((int) $g['is_system'] === 1): ?> · Systemgruppe<?php endif; ?>
      </p>
      <?php if ((string) $g['description'] !== ''): ?><p class="muted small"><?php echo e((string) $g['description']); ?></p><?php endif; ?>
      <p class="muted small"><?php echo (int) ($memberCounts[$gid] ?? 0); ?> Mitglieder · <?php echo $allowedCount; ?> von <?php echo count($perms); ?> Rechten erlaubt · Sortierung <?php echo (int) $g['sort_order']; ?></p>
      <div class="grp-actions">
        <a class="btn btn-small" href="gruppen.php?bearbeiten=<?php echo $gid; ?>#bearbeiten">Bearbeiten</a>
        <a class="btn btn-small btn-ghost" href="gruppen.php?matrix=<?php echo $gid; ?>#matrix">Matrix</a>
        <form method="post" action="gruppen.php" class="grp-inline" style="margin:0;">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="aktion" value="klonen">
          <input type="hidden" name="id" value="<?php echo $gid; ?>">
          <?php if ($slug === 'admin'): ?>
            <label class="grp-check"><input type="checkbox" name="bestaetigt" value="1"> Admin-Klon bestätigen</label>
          <?php endif; ?>
          <button class="btn btn-small btn-ghost" type="submit">Klonen</button>
        </form>
      </div>
      <?php if ($deletable): ?>
        <form method="post" action="gruppen.php" class="grp-inline">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="aktion" value="loeschen">
          <input type="hidden" name="id" value="<?php echo $gid; ?>">
          <label class="muted small" for="ziel-<?php echo $gid; ?>">Mitglieder nach</label>
          <select id="ziel-<?php echo $gid; ?>" name="ziel_gruppe">
            <option value="0">— Zielgruppe wählen —</option>
            <?php foreach ($groups as $target): ?>
              <?php if ((int) $target['id'] === $gid || (int) $target['is_system'] === 1 || (string) $target['slug'] === 'admin') continue; ?>
              <option value="<?php echo (int) $target['id']; ?>"><?php echo e((string) $target['name']); ?></option>
            <?php endforeach; ?>
          </select>
          <label class="grp-check"><input type="checkbox" name="bestaetigt" value="1"> Löschen &amp; Verschieben bestätigen</label>
          <button class="btn btn-small" type="submit">Löschen</button>
        </form>
      <?php else: ?>
        <p class="muted small">Nicht löschbar (Admin-/System-/Standardgruppe).</p>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
</div>
<form method="post" action="gruppen.php" class="grp-inline" id="sortForm">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="aktion" value="sortieren">
  <input type="hidden" name="reihenfolge" id="reihenfolgeInput" value="<?php echo e(implode(',', array_map(static fn(array $g): int => (int) $g['id'], $groups))); ?>">
  <button class="btn" type="submit" id="sortSave" disabled>Reihenfolge speichern</button>
  <span class="muted small" id="sortHint">Noch nichts verschoben.</span>
</form>

<div class="card" id="bearbeiten">
  <h2><?php echo $editGroup !== null ? 'Gruppe bearbeiten: ' . e((string) $editGroup['name']) : 'Neue Gruppe anlegen'; ?></h2>
  <?php if ($editGroup !== null): ?><p class="muted small">Slug: <code><?php echo e((string) $editGroup['slug']); ?></code> (nicht änderbar) · <a href="gruppen.php#bearbeiten">Neue Gruppe statt dessen</a></p><?php endif; ?>
  <form method="post" action="gruppen.php#bearbeiten" class="grp-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="aktion" value="speichern">
    <input type="hidden" name="id" value="<?php echo (int) $formGroup['id']; ?>">
    <label>Name *
      <input type="text" name="name" required maxlength="50" value="<?php echo e((string) $formGroup['name']); ?>"
        <?php echo $editGroup !== null && (string) $editGroup['slug'] === 'admin' ? 'readonly title="Admin-Name ist schreibgeschützt"' : ''; ?>>
      <?php if ($editGroup !== null && (string) $editGroup['slug'] === 'admin'): ?><span class="muted small">Admin-Name ist schreibgeschützt.</span><?php endif; ?>
    </label>
    <label>Icon (Emoji)
      <input type="text" name="icon" maxlength="16" value="<?php echo e((string) ($formGroup['icon'] ?? '')); ?>" placeholder="👤">
    </label>
    <label>Farbe
      <input type="color" name="color" value="<?php echo e(gruppenColor((string) $formGroup['color'], '#16a34a')); ?>">
    </label>
    <label>Badge-Text
      <input type="text" name="badge_text" maxlength="20" value="<?php echo e((string) $formGroup['badge_text']); ?>" placeholder="z. B. VIP">
    </label>
    <label>Badge-Textfarbe
      <input type="color" name="badge_color" value="<?php echo e(gruppenColor((string) $formGroup['badge_color'], '#ffffff')); ?>">
    </label>
    <label>Namensschild (Nameplate)
      <input type="text" name="nameplate" maxlength="50" value="<?php echo e((string) ($formGroup['nameplate'] ?? '')); ?>" placeholder="z. B. ✨ Legende">
    </label>
    <label>Eltern-Gruppe (erbt „Erben"-Rechte)
      <select name="parent_id">
        <option value="0">— keine —</option>
        <?php foreach ($groups as $g): ?>
          <?php if ((int) $g['id'] === (int) $formGroup['id']) continue; ?>
          <option value="<?php echo (int) $g['id']; ?>"<?php echo (int) ($formGroup['parent_id'] ?? 0) === (int) $g['id'] ? ' selected' : ''; ?>><?php echo e((string) ($g['icon'] ?? '') . ' ' . (string) $g['name']); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Sortierung
      <input type="number" name="sort_order" value="<?php echo (int) $formGroup['sort_order']; ?>">
    </label>
    <label class="wide">Beschreibung
      <textarea name="description" rows="2" maxlength="255"><?php echo e((string) $formGroup['description']); ?></textarea>
    </label>
    <label class="grp-check wide">
      <input type="checkbox" name="is_default" value="1"<?php echo (int) $formGroup['is_default'] === 1 ? ' checked' : ''; ?>>
      Standardgruppe für neue Registrierungen (nur eine möglich)
    </label>
    <p class="wide muted small">Vorschau: <span class="grp-badge-preview" id="badgePreview"
      style="background:<?php echo e(gruppenColor((string) $formGroup['color'], '#16a34a')); ?>;color:<?php echo e(gruppenColor((string) $formGroup['badge_color'], '#ffffff')); ?>;"><?php echo e(trim((string) ($formGroup['icon'] ?? '') . ' ' . (string) ($formGroup['badge_text'] !== '' ? $formGroup['badge_text'] : 'BADGE'))); ?></span>
      <?php if ($editGroup === null): ?> Neue Gruppen starten mit dem Member-Preset.<?php endif; ?></p>
    <div class="wide grp-actions">
      <button class="btn" type="submit"><?php echo $editGroup !== null ? 'Gruppe speichern' : 'Gruppe anlegen'; ?></button>
      <?php if ($editGroup !== null): ?><a class="btn btn-ghost" href="gruppen.php?matrix=<?php echo (int) $editGroup['id']; ?>#matrix">Zur Matrix</a><?php endif; ?>
    </div>
  </form>
</div>

<div class="card" id="matrix">
  <h2>Berechtigungs-Matrix<?php echo $matrixGroup !== null ? ': ' . e((string) $matrixGroup['name']) . ' ' . groupBadgePreview($matrixGroup) : ''; ?></h2>
  <form method="get" action="gruppen.php#matrix" class="grp-inline">
    <label for="matrixSelect">Gruppe</label>
    <select id="matrixSelect" name="matrix" onchange="this.form.submit()">
      <?php foreach ($groups as $g): ?>
        <option value="<?php echo (int) $g['id']; ?>"<?php echo (int) $g['id'] === $matrixId ? ' selected' : ''; ?>><?php echo e((string) ($g['icon'] ?? '') . ' ' . (string) $g['name']); ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-small" type="submit">Anzeigen</button>
  </form>
  <?php if ($matrixGroup !== null && (string) $matrixGroup['slug'] === 'admin'): ?>
    <p class="alert">Die Gruppe „Admin" hat immer alle Rechte — die Matrix ist gesperrt (nur Anzeige).</p>
  <?php endif; ?>
  <?php if ($matrixGroup !== null): ?>
  <form method="post" action="gruppen.php?matrix=<?php echo $matrixId; ?>#matrix">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="aktion" value="matrix">
    <input type="hidden" name="gruppe_id" value="<?php echo $matrixId; ?>">
    <div class="grp-inline">
      <label>Matrix-Suche
        <input type="search" id="matrixSuche" placeholder="Berechtigung suchen …" autocomplete="off">
      </label>
      <label>Preset anwenden
        <select name="preset" id="presetSelect">
          <option value="">— kein Preset (Auswahl unten) —</option>
          <?php foreach ($presets as $presetKey => $preset): ?>
            <option value="<?php echo e($presetKey); ?>"><?php echo e($preset['label']); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="grp-check"><input type="checkbox" name="bestaetigt" value="1"> Admin-Preset bestätigen</label>
      <button class="btn" type="submit"<?php echo (string) $matrixGroup['slug'] === 'admin' ? ' disabled' : ''; ?>>Matrix speichern</button>
    </div>
    <p class="muted small">Je Recht: <strong>Erlauben</strong>, <strong>Verbieten</strong> oder <strong>Erben</strong> (von Eltern-Gruppe bzw. Preset-Standard). „Effektiv" zeigt das Ergebnis. Gefährliche Rechte sind für Nicht-Admins fest verboten<?php echo (string) $matrixGroup['slug'] === 'moderator' ? ' — Ausnahme: „Mitglieder sperren" ist für Moderator setzbar' : ''; ?>. Ein gewähltes Preset ersetzt die Auswahl unten.</p>
    <div id="permList">
    <?php foreach ($catOrder as $cat): ?>
      <?php if (empty($grouped[$cat])) continue; ?>
      <div class="perm-cat" data-cat="<?php echo e($cat); ?>">
        <h3 class="perm-cat-head"><?php echo e($cats[$cat] ?? $cat); ?></h3>
        <?php foreach ($grouped[$cat] as $key => $def): ?>
          <?php
          $label = (string) ($meta[$key][1] ?? $def[1]);
          $desc = (string) ($meta[$key][2] ?? '');
          $state = (int) ($matrixStates[$key] ?? -1);
          $isDangerous = in_array($key, $dangerous, true)
              && !($key === 'moderate.ban' && (string) $matrixGroup['slug'] === 'moderator');
          $locked = (string) $matrixGroup['slug'] === 'admin';
          $searchText = mb_strtolower($label . ' ' . $key . ' ' . $desc . ' ' . ($cats[$cat] ?? $cat));
          ?>
          <div class="perm-row" data-search="<?php echo e($searchText); ?>">
            <span class="perm-info">
              <strong><?php echo e($label); ?></strong> <code class="muted small"><?php echo e($key); ?></code>
              <?php if ($isDangerous): ?><span class="badge badge-danger">nur Admin</span><?php endif; ?>
              <br><span class="muted small"><?php echo e($desc); ?></span>
              <br><span class="muted small">Effektiv: <?php echo !empty($matrixEffective[$key]) ? '✅ erlaubt' : '❌ verboten'; ?></span>
            </span>
            <span class="perm-tri" role="radiogroup" aria-label="<?php echo e($label); ?>">
              <?php foreach ([1 => 'Erlauben', 0 => 'Verbieten', -1 => 'Erben'] as $value => $text): ?>
                <label>
                  <input type="radio" name="perm[<?php echo e($key); ?>]" value="<?php echo $value; ?>"
                    <?php echo ($isDangerous ? $value === 0 : $state === $value) ? 'checked' : ''; ?>
                    <?php echo $locked || ($isDangerous && $value !== 0) ? 'disabled' : ''; ?>>
                  <?php echo e($text); ?>
                </label>
              <?php endforeach; ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    </div>
    <p class="muted" id="permEmpty" hidden>Keine Berechtigung passt zur Suche.</p>
    <div class="grp-actions">
      <button class="btn" type="submit"<?php echo (string) $matrixGroup['slug'] === 'admin' ? ' disabled' : ''; ?>>Berechtigungen speichern</button>
    </div>
  </form>
  <?php endif; ?>
</div>

<div class="card" id="vergleich">
  <h2>Gruppen vergleichen</h2>
  <form method="get" action="gruppen.php#vergleich" class="grp-inline">
    <input type="hidden" name="matrix" value="<?php echo $matrixId; ?>">
    <label>Gruppe A
      <select name="vergleich_a">
        <option value="0">— wählen —</option>
        <?php foreach ($groups as $g): ?><option value="<?php echo (int) $g['id']; ?>"<?php echo (int) $g['id'] === $compareA ? ' selected' : ''; ?>><?php echo e((string) $g['name']); ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Gruppe B
      <select name="vergleich_b">
        <option value="0">— wählen —</option>
        <?php foreach ($groups as $g): ?><option value="<?php echo (int) $g['id']; ?>"<?php echo (int) $g['id'] === $compareB ? ' selected' : ''; ?>><?php echo e((string) $g['name']); ?></option><?php endforeach; ?>
      </select>
    </label>
    <button class="btn btn-small" type="submit">Vergleichen</button>
  </form>
  <?php if ($compareA > 0 && $compareB > 0 && $compareA === $compareB): ?>
    <p class="muted">Bitte zwei verschiedene Gruppen wählen.</p>
  <?php elseif (isset($byId[$compareA], $byId[$compareB])): ?>
    <?php if ($diffRows === []): ?>
      <p>✅ Keine Unterschiede zwischen „<?php echo e((string) $byId[$compareA]['name']); ?>" und „<?php echo e((string) $byId[$compareB]['name']); ?>".</p>
    <?php else: ?>
      <p class="muted"><?php echo count($diffRows); ?> Unterschiede:</p>
      <div class="grp-table-wrap"><table class="grp-table">
        <thead><tr><th>Berechtigung</th><th>Kategorie</th><th><?php echo e((string) $byId[$compareA]['name']); ?></th><th><?php echo e((string) $byId[$compareB]['name']); ?></th></tr></thead>
        <tbody>
        <?php foreach ($diffRows as $row): ?>
          <tr>
            <td><strong><?php echo e($row['label']); ?></strong><br><code class="muted small"><?php echo e($row['key']); ?></code></td>
            <td><?php echo e($row['cat']); ?></td>
            <td><?php echo e($stateLabel($row['stateA'])); ?> · effektiv <?php echo $row['effA'] ? '✅' : '❌'; ?></td>
            <td><?php echo e($stateLabel($row['stateB'])); ?> · effektiv <?php echo $row['effB'] ? '✅' : '❌'; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<div class="card" id="mitglied">
  <h2>Effektive Rechte eines Mitglieds</h2>
  <form method="get" action="gruppen.php#mitglied" class="grp-inline">
    <input type="hidden" name="matrix" value="<?php echo $matrixId; ?>">
    <label>Benutzername oder ID
      <input type="text" name="mitglied_suche" required maxlength="50" value="<?php echo e($memberSearch); ?>" placeholder="z. B. Rusher2510 oder 1">
    </label>
    <button class="btn btn-small" type="submit">Anzeigen</button>
  </form>
  <?php if ($foundMember !== null && $foundDetailed !== null): ?>
    <?php $foundGroup = memberGroup($foundMember); ?>
    <p><strong><?php echo e((string) ($foundMember['display_name'] ?? $foundMember['username'])); ?></strong>
      (@<?php echo e((string) $foundMember['username']); ?>, ID <?php echo (int) $foundMember['id']; ?>)
      · Gruppe: <?php echo e((string) $foundGroup['name']); ?> <?php echo groupBadgeHtml($foundMember); ?>
      · <?php echo count(array_filter($foundDetailed, static fn(array $d): bool => $d['allowed'])); ?> von <?php echo count($foundDetailed); ?> Rechten erlaubt.</p>
    <div class="grp-table-wrap"><table class="grp-table">
      <thead><tr><th>Berechtigung</th><th>Bereich</th><th>Effektiv</th><th>Quelle</th></tr></thead>
      <tbody>
      <?php foreach ($foundDetailed as $key => $d): ?>
        <tr>
          <td><strong><?php echo e($d['label']); ?></strong><br><code class="muted small"><?php echo e($key); ?></code><?php echo $d['dangerous'] ? ' <span class="badge badge-danger">gefährlich</span>' : ''; ?></td>
          <td><?php echo e($d['area']); ?></td>
          <td><?php echo $d['allowed'] ? '✅ erlaubt' : '❌ verboten'; ?></td>
          <td><?php echo e($d['source']); ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</div>

<div class="card" id="bulk">
  <h2>Mitglieder zuweisen (Massen-Zuweisung)</h2>
  <p class="muted">Maximal 200 Mitglieder (alphabetisch). Systemgruppen sind nicht zuweisbar; Admin-Ziel braucht die Bestätigung.</p>
  <form method="post" action="gruppen.php#bulk">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="aktion" value="bulk_zuweisen">
    <div class="grp-inline">
      <label>Mitglieder filtern
        <input type="search" id="bulkSuche" placeholder="Name suchen …" autocomplete="off">
      </label>
      <label>Zielgruppe
        <select name="ziel_gruppe" required>
          <option value="">— Zielgruppe wählen —</option>
          <?php foreach ($groups as $g): ?>
            <?php if ((int) $g['is_system'] === 1) continue; ?>
            <option value="<?php echo (int) $g['id']; ?>"><?php echo e((string) ($g['icon'] ?? '') . ' ' . (string) $g['name']); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="grp-check"><input type="checkbox" name="bestaetigt" value="1"> Admin-Ziel bestätigen</label>
      <button class="btn" type="submit">Ausgewählte zuweisen</button>
    </div>
    <div class="grp-table-wrap"><table class="grp-table" id="bulkTable">
      <thead><tr>
        <th><label class="grp-check"><input type="checkbox" id="bulkAlle"> Alle</label></th>
        <th>Mitglied</th><th>Aktuelle Gruppe</th><th>Status</th>
      </tr></thead>
      <tbody>
      <?php foreach ($bulkMembers as $m): ?>
        <?php $cur = (int) ($m['group_id'] ?? 0); ?>
        <tr data-search="<?php echo e(mb_strtolower((string) $m['username'] . ' ' . (string) ($m['display_name'] ?? '') . ' ' . (int) $m['id'])); ?>">
          <td><input type="checkbox" name="mitglieder[]" value="<?php echo (int) $m['id']; ?>" aria-label="<?php echo e((string) $m['username']); ?> auswählen"></td>
          <td><strong><?php echo e((string) ($m['display_name'] ?? $m['username'])); ?></strong><br><span class="muted small">@<?php echo e((string) $m['username']); ?> · ID <?php echo (int) $m['id']; ?></span></td>
          <td><?php echo $cur > 0 && isset($byId[$cur]) ? e((string) $byId[$cur]['name']) : '—'; ?></td>
          <td><?php echo e((string) ($m['status'] ?? 'active')); ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($bulkMembers === []): ?><tr><td colspan="4" class="muted">Keine Mitglieder gefunden.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </form>
</div>

<div class="card" id="import-export">
  <h2>Import &amp; Export</h2>
  <p class="muted">Export enthält alle Gruppen mit Tri-State-Werten und Eltern-Gruppe (parent_slug). Beim Import wird per Slug überschrieben/angelegt; die Admin-Gruppe wird übersprungen und gefährliche Rechte werden entfernt.</p>
  <p><a class="btn" href="gruppen.php?export=1">⬇ Gruppen als JSON exportieren</a></p>
  <form method="post" action="gruppen.php#import-export" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="aktion" value="import">
    <div class="grp-form">
      <label>JSON-Datei
        <input type="file" name="import_datei" accept=".json,application/json">
      </label>
      <label class="wide">… oder JSON einfügen
        <textarea name="import_json" rows="6" placeholder='{"groups":[{"slug":"vip","name":"VIP","permissions":{"wall_post":1}}]}'></textarea>
      </label>
      <label class="grp-check wide"><input type="checkbox" name="bestaetigt" value="1" required> Import bestätigen (bestehende Gruppen werden per Slug überschrieben)</label>
      <div class="wide grp-actions"><button class="btn" type="submit">Importieren</button></div>
    </div>
  </form>
</div>

<script>
(function () {
  var globalSearch = document.getElementById('gruppenSuche');
  var matrixSearch = document.getElementById('matrixSuche');
  function applyFilter() {
    var q = (globalSearch.value || '').toLowerCase().trim();
    var mq = matrixSearch ? (matrixSearch.value || '').toLowerCase().trim() : '';
    document.querySelectorAll('.group-card').forEach(function (card) {
      card.style.display = (!q || (card.dataset.search || '').indexOf(q) !== -1) ? '' : 'none';
    });
    var shown = 0;
    document.querySelectorAll('.perm-row').forEach(function (row) {
      var hay = row.dataset.search || '';
      var ok = (!q || hay.indexOf(q) !== -1) && (!mq || hay.indexOf(mq) !== -1);
      row.style.display = ok ? '' : 'none';
      if (ok) shown++;
    });
    document.querySelectorAll('.perm-cat').forEach(function (cat) {
      var any = false;
      cat.querySelectorAll('.perm-row').forEach(function (row) { if (row.style.display !== 'none') any = true; });
      cat.style.display = any ? '' : 'none';
    });
    var empty = document.getElementById('permEmpty');
    if (empty) empty.hidden = shown > 0;
  }
  globalSearch.addEventListener('input', applyFilter);
  if (matrixSearch) matrixSearch.addEventListener('input', applyFilter);

  // Drag-Sortierung der Gruppen-Karten.
  var container = document.getElementById('gruppenKarten');
  var dragged = null;
  container.querySelectorAll('.group-card').forEach(function (card) {
    card.addEventListener('dragstart', function () { dragged = card; card.classList.add('dragging'); });
    card.addEventListener('dragend', function () {
      card.classList.remove('dragging');
      var ids = [];
      container.querySelectorAll('.group-card').forEach(function (c) { ids.push(c.dataset.id); });
      document.getElementById('reihenfolgeInput').value = ids.join(',');
      document.getElementById('sortSave').disabled = false;
      document.getElementById('sortHint').textContent = 'Neue Reihenfolge noch nicht gespeichert.';
    });
    card.addEventListener('dragover', function (ev) {
      ev.preventDefault();
      if (!dragged || dragged === card) return;
      var rect = card.getBoundingClientRect();
      var after = (ev.clientY - rect.top) > rect.height / 2;
      container.insertBefore(dragged, after ? card.nextSibling : card);
    });
  });

  // Badge-Vorschau im Formular.
  var form = document.querySelector('#bearbeiten form');
  var preview = document.getElementById('badgePreview');
  if (form && preview) {
    form.addEventListener('input', function () {
      var icon = form.querySelector('[name="icon"]').value.trim();
      var text = form.querySelector('[name="badge_text"]').value.trim() || 'BADGE';
      var plate = form.querySelector('[name="nameplate"]').value.trim();
      preview.textContent = (icon ? icon + ' ' : '') + text + (plate ? ' · ' + plate : '');
      preview.style.background = form.querySelector('[name="color"]').value;
      preview.style.color = form.querySelector('[name="badge_color"]').value;
    });
  }

  // Massen-Zuweisung: filtern + alle auswählen.
  var bulkSearch = document.getElementById('bulkSuche');
  if (bulkSearch) {
    bulkSearch.addEventListener('input', function () {
      var q = bulkSearch.value.toLowerCase().trim();
      document.querySelectorAll('#bulkTable tbody tr[data-search]').forEach(function (row) {
        row.style.display = (!q || row.dataset.search.indexOf(q) !== -1) ? '' : 'none';
      });
    });
  }
  var bulkAlle = document.getElementById('bulkAlle');
  if (bulkAlle) {
    bulkAlle.addEventListener('change', function () {
      document.querySelectorAll('#bulkTable tbody tr[data-search]').forEach(function (row) {
        if (row.style.display === 'none') return;
        var cb = row.querySelector('input[type="checkbox"]');
        if (cb) cb.checked = bulkAlle.checked;
      });
    });
  }
})();
</script>
<?php admin_page_end(); ?>
