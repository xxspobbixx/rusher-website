<?php
// v7.9: Menü-Manager — alle Menüpunkte (Desktop-Navigation, mobiles
// Menü und Footer-Gruppen) kommen aus der Tabelle menu_items und
// lassen sich im Admin (admin/menue-manager.php) einstellen: Label,
// Gruppe, Reihenfolge, Sichtbarkeit (Alle / Nur Gäste / Nur
// Mitglieder / Nur Admins), deaktivieren, eigene Punkte hinzufügen.
// Fehlt die Tabelle oder ist sie leer (halb aktualisiert), greift die
// eingebaute Standard-Liste unten — die Seite bleibt immer bedienbar.
// WICHTIG (Privatsphäre): Mitglieder-Punkte werden für Gäste
// serverseitig gar nicht erst gerendert. Einen Punkt zu deaktivieren
// versteckt nur den Menüeintrag — die Zugriffsregeln der Seite selbst
// (z. B. Wall nur für Mitglieder) bleiben unverändert.
declare(strict_types=1);

/** Gruppen des Menüs (Schlüssel => Anzeige). 'top' = einzelne Links
 *  in der Desktop-Leiste, der Rest sind Dropdown-/Kachel-Gruppen. */
function menuGroups(): array
{
    return [
        'top' => 'Oben (einzelne Links)',
        'inhalte' => 'Inhalte',
        'community' => 'Community',
        'mein-bereich' => 'Mein Bereich',
        'konto' => 'Konto (Gäste)',
    ];
}

/** Sichtbarkeits-Optionen (Schlüssel => Anzeige). */
function menuVisibilities(): array
{
    return [
        'all' => 'Alle (Gäste + Mitglieder)',
        'guests' => 'Nur Gäste',
        'members' => 'Nur Mitglieder',
        'admin' => 'Nur Admins',
    ];
}

/**
 * Standard-Menü (wie v7.8/v7.9 fest verdrahtet, inkl. Store).
 * Zeile: [item_key, Label, URL, Icon, Gruppe, Sichtbarkeit]
 * Reihenfolge = Sortierung innerhalb der Gruppe.
 */
function menuDefaultItems(): array
{
    return [
        ['start', 'Start', 'index.php', '🏠', 'top', 'all'],
        ['projekte', 'Projekte', 'projekte.php', '◆', 'inhalte', 'all'],
        ['artikel', 'Artikel', 'artikel.php', '✎', 'inhalte', 'all'],
        ['news', 'News', 'news.php', '▤', 'inhalte', 'all'],
        ['streams', 'Streams', 'streams.php', '🎥', 'inhalte', 'all'],
        ['quiz', 'Quiz', 'quiz.php', '?', 'inhalte', 'all'],
        ['events', 'Events', 'events.php', '📅', 'inhalte', 'all'],
        ['faq', 'FAQ', 'faq.php', '≡', 'inhalte', 'all'],
        ['store', 'Store', 'store.php', '🛍️', 'inhalte', 'all'],
        ['wall', 'Wall', 'wall.php', '🧱', 'community', 'members'],
        ['forum', 'Forum', 'forum.php', '💬', 'community', 'members'],
        ['mitglieder', 'Mitglieder', 'mitglieder.php', '👥', 'community', 'members'],
        ['shoutbox', 'Shoutbox', 'shoutbox.php', '»', 'community', 'members'],
        ['freunde', 'Freunde', 'freunde.php', '🤝', 'community', 'members'],
        ['squad', 'Squad', 'squad.php', '⬢', 'community', 'members'],
        ['squad-suche', 'Squad-Suche', 'squad-suche.php', '🔎', 'community', 'members'],
        ['squads', 'Squads', 'squads.php', '🛡️', 'community', 'members'],
        ['chat', 'Chat', 'chat.php', '💬', 'community', 'members'],
        ['neuigkeiten', 'Was ist neu', 'neuigkeiten.php', '🆕', 'community', 'members'],
        ['punkte', 'Top-Punkte', 'punkte.php', '★', 'community', 'members'],
        ['gaestebuch', 'Gästebuch', 'gaestebuch.php', '📖', 'community', 'members'],
        ['feedback', 'Feedback', 'feedback.php', '♥', 'community', 'members'],
        ['clips', 'Clips', 'clips.php', '▶', 'community', 'members'],
        ['punkte-shop', 'Punkte-Shop', 'shop.php', '🛒', 'community', 'members'],
        ['pets', 'Haustiere', 'pets.php', '🐾', 'community', 'members'],
        ['rad', 'Glücksrad', 'rad.php', '🎡', 'community', 'members'],
        ['games', 'Mini-Spiele', 'games.php', '🎮', 'community', 'members'],
        ['badges', 'Badges', 'badges.php', '🏅', 'community', 'members'],
        ['umfragen', 'Umfragen', 'umfragen.php', '📊', 'community', 'members'],
        ['wettbewerbe', 'Wettbewerbe', 'wettbewerbe.php', '🏆', 'community', 'members'],
        ['neu', 'Neuigkeiten', 'neu.php', '📰', 'community', 'members'],
        ['ueber-mich', 'Über mich', 'ueber-mich.php', '👋', 'top', 'all'],
        ['suche', 'Suche', 'suche.php', '⌕', 'top', 'all'],
        ['mein-profil', 'Mein Profil', 'mein-profil.php', '👤', 'mein-bereich', 'members'],
        ['notifications', 'Benachrichtigungen', 'notifications.php', '🔔', 'mein-bereich', 'members'],
        ['neuigkeiten-konto', 'Was ist neu', 'neuigkeiten.php', '🆕', 'mein-bereich', 'members'],
        ['meine-downloads', 'Meine Downloads', 'meine-downloads.php', '⬇️', 'mein-bereich', 'members'],
        ['favoriten', 'Favoriten', 'mein-profil.php#merkliste', '⭐', 'mein-bereich', 'members'],
        ['gemerkt', 'Gemerkte Beiträge', 'wall.php?gemerkt=1', '🔖', 'mein-bereich', 'members'],
        ['regeln', 'Regeln', 'regeln.php', '📜', 'mein-bereich', 'members'],
        ['daten-export', 'Meine Daten exportieren (JSON)', 'daten-export.php', '⇩', 'mein-bereich', 'members'],
        ['profil-bearbeiten', 'Profil bearbeiten', 'profil-bearbeiten.php', '✏️', 'mein-bereich', 'members'],
        ['logout', 'Logout', 'logout.php', '🚪', 'mein-bereich', 'members'],
        ['login', 'Login', 'login.php', '🔑', 'konto', 'guests'],
        ['registrieren', 'Registrieren', 'registrieren.php', '📝', 'konto', 'guests'],
        ['admin', 'Admin', 'admin/', '⚙️', 'top', 'admin'],
    ];
}

/** Menü-Tabelle vorhanden? */
function menuTableExists(): bool
{
    static $exists = null;
    if ($exists !== null) {
        return $exists;
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $stmt->execute([':t' => R2510PDO::rewriteSql('{menu_items}')]);
        $exists = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        $exists = false;
    }
    return $exists;
}

/** Standard-Menü in die DB schreiben (nur fehlende item_keys —
 *  eigene Einstellungen bleiben bei erneutem Lauf erhalten).
 *  $reset=true: alle Standard-Punkte auf Werkseinstellung setzen
 *  (eigene Punkte bleiben). Gibt Anzahl geschriebener Zeilen zurück. */
function menuSeedDefaults(bool $reset = false): int
{
    if (!menuTableExists()) {
        return 0;
    }
    $pdo = getPDO();
    $written = 0;
    $sort = [];
    foreach (menuDefaultItems() as [$key, $label, $url, $icon, $group, $visibility]) {
        $sort[$group] = ($sort[$group] ?? 0) + 10;
        // v8.0.1: Shoutbox-Punkt nur säen, wenn die Shoutbox aktiv ist.
        if ($key === 'shoutbox' && function_exists('shoutboxEnabled') && !shoutboxEnabled()) {
            continue;
        }
        if ($reset) {
            $pdo->prepare('INSERT INTO {menu_items} (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom)
                           VALUES (:k, :label, :url, :icon, :grp, :sort, :vis, 1, 0, 0)
                           ON DUPLICATE KEY UPDATE label = VALUES(label), url = VALUES(url), icon = VALUES(icon),
                             menu_group = VALUES(menu_group), sort_order = VALUES(sort_order),
                             visibility = VALUES(visibility), enabled = 1, new_tab = 0')
                ->execute([':k' => $key, ':label' => $label, ':url' => $url, ':icon' => $icon, ':grp' => $group, ':sort' => $sort[$group], ':vis' => $visibility]);
            $written++;
        } else {
            $stmt = $pdo->prepare('INSERT IGNORE INTO {menu_items} (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom)
                                   VALUES (:k, :label, :url, :icon, :grp, :sort, :vis, 1, 0, 0)');
            $stmt->execute([':k' => $key, ':label' => $label, ':url' => $url, ':icon' => $icon, ':grp' => $group, ':sort' => $sort[$group], ':vis' => $visibility]);
            $written += $stmt->rowCount();
        }
    }
    return $written;
}

/** Alle Menüpunkte aus der DB (oder Standard-Liste als Fallback). */
function menuAllItems(): array
{
    if (menuTableExists()) {
        try {
            $rows = getPDO()->query('SELECT * FROM {menu_items} ORDER BY menu_group, sort_order, id')->fetchAll();
            if ($rows !== []) {
                return $rows;
            }
        } catch (Throwable $ex) {
        }
    }
    // Fallback (halb aktualisiert / Tabelle leer): Standard-Liste.
    $items = [];
    $sort = [];
    foreach (menuDefaultItems() as $i => [$key, $label, $url, $icon, $group, $visibility]) {
        $sort[$group] = ($sort[$group] ?? 0) + 10;
        $items[] = [
            'id' => 0, 'item_key' => $key, 'label' => $label, 'url' => $url, 'icon' => $icon,
            'menu_group' => $group, 'sort_order' => $sort[$group], 'visibility' => $visibility,
            'enabled' => 1, 'new_tab' => 0, 'is_custom' => 0,
        ];
    }
    return $items;
}

/** Sichtbar für diesen Besucher? (Deaktiviert = nirgends sichtbar.) */
function menuItemVisibleFor(array $item, bool $loggedIn, bool $isAdmin): bool
{
    if (empty($item['enabled'])) {
        return false;
    }
    // v8.0.1: Shoutbox aus = kein Menüpunkt (auch wenn er im Menü-
    // Manager aktiviert ist bzw. als eigener Punkt auf shoutbox.php
    // zeigt). Wieder einschalten stellt den Punkt wieder her.
    if (function_exists('shoutboxEnabled') && !shoutboxEnabled()
        && ((string) ($item['item_key'] ?? '') === 'shoutbox'
            || str_starts_with((string) ($item['url'] ?? ''), 'shoutbox.php'))) {
        return false;
    }
    return match ((string) ($item['visibility'] ?? 'all')) {
        'guests' => !$loggedIn,
        'members' => $loggedIn,
        'admin' => $isAdmin,
        default => true,
    };
}

/**
 * Sichtbare Menüpunkte gruppiert: [Gruppe => [Items…]] in
 * Gruppen-Reihenfolge top/inhalte/community/mein-bereich/konto.
 * Plugin-Punkte (Adventskalender & Co.) werden wie bisher nur bei
 * aktivem Plugin angehängt und nur für Mitglieder gezeigt.
 */
function menuVisibleGrouped(bool $loggedIn, bool $isAdmin): array
{
    $grouped = [];
    foreach (array_keys(menuGroups()) as $group) {
        $grouped[$group] = [];
    }
    $items = menuAllItems();
    usort($items, static fn(array $a, array $b): int => [(int) $a['sort_order'], (int) $a['id']] <=> [(int) $b['sort_order'], (int) $b['id']]);
    foreach ($items as $item) {
        if (!menuItemVisibleFor($item, $loggedIn, $isAdmin)) {
            continue;
        }
        $group = (string) $item['menu_group'];
        if (!isset($grouped[$group])) {
            $grouped[$group] = [];
        }
        $grouped[$group][] = $item;
    }
    if ($loggedIn && function_exists('isPluginActive')) {
        $pluginItems = [
            ['adventskalender', 'advent.php', 'Adventskalender', '🎄'],
            ['frage-des-tages', 'frage.php', 'Frage des Tages', '❓'],
            ['tickets', 'tickets.php', 'Tickets', '🎫'],
            ['quiz-editor', 'quiz-erstellen.php', 'Mitglieder-Quizze', '🧩'],
            ['wochen-statistik', 'wochenstatistik.php', 'Wochenstatistik', '📈'],
        ];
        foreach ($pluginItems as [$slug, $url, $label, $icon]) {
            if (isPluginActive($slug)) {
                $grouped['community'][] = [
                    'id' => 0, 'item_key' => 'plugin-' . $slug, 'label' => $label, 'url' => $url,
                    'icon' => $icon, 'menu_group' => 'community', 'sort_order' => 999,
                    'visibility' => 'members', 'enabled' => 1, 'new_tab' => 0, 'is_custom' => 0,
                ];
            }
        }
    }
    return array_filter($grouped, static fn(array $items): bool => $items !== []);
}

/** URL für einen Menüpunkt prüfen: intern (seite.php, admin/, Anker)
 *  oder extern http(s):// — javascript:/data: & Co. werden abgelehnt. */
function menuValidateUrl(string $url): array
{
    $url = trim($url);
    if ($url === '') {
        return ['ok' => false, 'error' => 'Bitte eine URL angeben.'];
    }
    if (preg_match('#^https?://#i', $url) === 1) {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return ['ok' => false, 'error' => 'Die externe URL ist ungültig.'];
        }
        return ['ok' => true, 'url' => $url, 'external' => true];
    }
    if (preg_match('/^[a-z0-9\-]+\.php(\?[a-zA-Z0-9\-_=&%+.\/]*)?(#[a-zA-Z0-9\-_]+)?$/', $url) === 1
        || $url === 'admin/' || preg_match('/^admin\/[a-z0-9\-]+\.php$/', $url) === 1) {
        return ['ok' => true, 'url' => $url, 'external' => false];
    }
    return ['ok' => false, 'error' => 'URL nicht erlaubt — intern z. B. „wall.php“ oder extern mit https:// angeben.'];
}
