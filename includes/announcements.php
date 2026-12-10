<?php
// v6.5: Ankündigungs-Leiste — eine aktive Ankündigung (Tabelle
// `announcements`, Verwaltung: admin/ankuendigungen.php). Oben auf jeder
// Seite als Banner (Frontend: includes/header.php, Admin: admin_layout.php).
// Text, optionaler Link, Farbe, Start-/Ende-Datum, nur für Mitglieder
// oder für alle (auch Gäste). Es kann immer nur eine Ankündigung aktiv
// sein (das Admin-Formular deaktiviert die anderen beim Aktivieren).
declare(strict_types=1);

/** Erlaubte Banner-Farben (Name => Hex). */
function announcementColors(): array
{
    return [
        'gruen' => '#16a34a',
        'blau' => '#2563eb',
        'lila' => '#9333ea',
        'orange' => '#ea580c',
        'rot' => '#dc2626',
        'dunkel' => '#111827',
    ];
}

/** Farbe prüfen (#rrggbb), sonst Standard-Grün. */
function announcementColor(string $color): string
{
    $color = trim($color);
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1) {
        return strtolower($color);
    }
    return '#16a34a';
}

/** Die aktive Ankündigung — oder null (keine, abgelaufen, noch nicht gestartet,
// nur für Mitglieder und Betrachter ist Gast). Fehler in der DB → kein Banner,
// die Seite läuft weiter. */
function activeAnnouncement(bool $isMemberLoggedIn): ?array
{
    // v6.8: Feature-Schalter 'broadcast_ticker' — aus = kein Banner.
    if (function_exists('featureEnabled') && !featureEnabled('broadcast_ticker')) {
        return null;
    }
    try {
        $stmt = getPDO()->query('SELECT * FROM {announcements} WHERE active = 1 ORDER BY updated_at DESC, id DESC LIMIT 1');
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        if ((int) ($row['members_only'] ?? 0) === 1 && !$isMemberLoggedIn) {
            return null;
        }
        $now = time();
        if (!empty($row['starts_at']) && strtotime((string) $row['starts_at']) !== false && strtotime((string) $row['starts_at']) > $now) {
            return null;
        }
        if (!empty($row['ends_at']) && strtotime((string) $row['ends_at']) !== false && strtotime((string) $row['ends_at']) < $now) {
            return null;
        }
        return $row;
    } catch (Throwable $ex) {
        return null;
    }
}

/** Banner-HTML für eine Ankündigung (oder '' wenn keine aktiv ist). */
function announcementBannerHtml(?array $ann): string
{
    if ($ann === null || trim((string) ($ann['text'] ?? '')) === '') {
        return '';
    }
    $color = announcementColor((string) ($ann['color'] ?? ''));
    $text = e((string) $ann['text']);
    if (trim((string) ($ann['link'] ?? '')) !== '') {
        $text = '<a href="' . e((string) $ann['link']) . '">' . $text . '</a>';
    }
    // v7.2: Standard ist der Primetime-Verlaufs-Ticker (kein Inline-Style,
    // der Verlauf kommt aus dem CSS); nur eine vom Admin bewusst gewählte
    // Farbe (nicht der Standard Grün #16a34a) wird einfarbig übernommen.
    $style = $color === '#16a34a' ? '' : ' style="background:' . e($color) . '"';
    return '<div class="announcement-banner"' . $style . '><div class="container">' . $text . '</div></div>';
}
