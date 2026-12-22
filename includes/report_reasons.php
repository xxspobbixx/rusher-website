<?php
// v8.3.1: Standardisierte Melde-Gründe wie bei Facebook/Reels —
// eine Liste für alle Melde-Flows (melden.php, Clips, Chat).
declare(strict_types=1);

/** Standardisierte Melde-Gründe (Schlüssel => Label), Reihenfolge = Anzeige. */
function reportReasonCategories(): array
{
    return [
        'spam' => 'Spam',
        'betrug' => 'Betrug / Scam',
        'hassrede' => 'Hassrede / Diskriminierung',
        'belaestigung' => 'Belästigung / Mobbing',
        'gewalt' => 'Gewalt',
        'nacktheit' => 'Nacktheit / sexuelle Inhalte',
        'falschinfo' => 'Falschinformationen',
        'urheberrecht' => 'Urheberrechtsverletzung',
        'gefaehrlich' => 'Gefährliche Inhalte / Selbstverletzung',
        'illegal' => 'Illegale Inhalte',
        'sonstiges' => 'Sonstiges',
    ];
}

/** Label zu einem Kategorie-Schlüssel (leer = keine Kategorie, Alt-Meldungen). */
function reportReasonCategoryLabel(string $category): string
{
    return reportReasonCategories()[$category] ?? '';
}

/** Kategorie-Schlüssel gültig? */
function reportReasonCategoryValid(string $category): bool
{
    return isset(reportReasonCategories()[$category]);
}

