<?php
// v6.3: IP-Sperren — gesperrte IPs blockieren Registrierung, Mitglieder-Login
// und Wall-/Shoutbox-Posten. Verwaltung: admin/ip-sperren.php, Tabelle
// `banned_ips`. Treffer landen in `ip_ban_hits` (IP, Aktion, Mitglied).
// Geprüft wird NUR $_SERVER['REMOTE_ADDR'] — X-Forwarded-For wird bewusst
// NICHT ausgewertet (jeder könnte ihn fälschen und so fremde IPs sperren
// bzw. die eigene Sperre umgehen). Der Panel-Admin-Login (admin/) wird
// von einer IP-Sperre NICHT blockiert, damit sich der Admin nicht selbst
// aussperrt.
declare(strict_types=1);

/** IP des Besuchers — nur REMOTE_ADDR, validiert (IPv4/IPv6), sonst ''. */
function visitorIp(): string
{
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '';
}

/** Ist diese IP gesperrt? (Tabelle fehlt auf alten DBs → false, nie Fehler.) */
function isIpBanned(?string $ip = null): bool
{
    $ip = $ip ?? visitorIp();
    if ($ip === '') {
        return false;
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {banned_ips} WHERE ip = :ip');
        $stmt->execute([':ip' => $ip]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/**
 * IP-Sperre prüfen und ggf. Treffer loggen. Rückgabe true = gesperrt.
 * $action: 'login' | 'registrieren' | 'posten'. $memberId: eingeloggtes
 * Mitglied oder null. Loggen darf die Seite nie brechen.
 */
function ipBanCheck(string $action, ?int $memberId = null): bool
{
    $ip = visitorIp();
    if ($ip === '' || !isIpBanned($ip)) {
        return false;
    }
    try {
        getPDO()->prepare('INSERT INTO {ip_ban_hits} (ip, aktion, member_id) VALUES (:ip, :a, :m)')
            ->execute([':ip' => $ip, ':a' => $action, ':m' => $memberId]);
    } catch (Throwable $ex) {
        // Log darf nie blockieren.
    }
    return true;
}

/** Letzte IP-Sperr-Treffer für die Admin-Seite (mit Mitglied, falls da). */
function ipBanGetRecentHits(int $limit = 50): array
{
    $limit = max(1, min(100, $limit));
    try {
        $stmt = getPDO()->prepare('SELECT h.*, m.username, m.display_name FROM {ip_ban_hits} h LEFT JOIN {members} m ON m.id = h.member_id ORDER BY h.created_at DESC, h.id DESC LIMIT :lim');
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}
