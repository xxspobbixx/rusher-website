<?php
// v9.0.0: Länder- & VPN-Sperre (Admin → IP-Sperren). Standard AUS.
// Erkennung über ip-api.com (proxy/hosting/country), Cache 24 Std. in
// ip_guard_cache (nur IP-Hash), Fail-open bei API-Fehler. Admin-Session
// und Whitelist werden nie blockiert (Aussperr-Schutz).
declare(strict_types=1);
require_once __DIR__ . '/ip_bans.php';

function ipGuardCountries(): array
{
    return [
        'DE'=>'Deutschland','AT'=>'Österreich','CH'=>'Schweiz','NL'=>'Niederlande','BE'=>'Belgien','FR'=>'Frankreich','GB'=>'Großbritannien','IE'=>'Irland','ES'=>'Spanien','PT'=>'Portugal','IT'=>'Italien','PL'=>'Polen','CZ'=>'Tschechien','SK'=>'Slowakei','HU'=>'Ungarn','DK'=>'Dänemark','SE'=>'Schweden','NO'=>'Norwegen','FI'=>'Finnland','IS'=>'Island','EE'=>'Estland','LV'=>'Lettland','LT'=>'Litauen','RO'=>'Rumänien','BG'=>'Bulgarien','HR'=>'Kroatien','SI'=>'Slowenien','GR'=>'Griechenland','TR'=>'Türkei','UA'=>'Ukraine','RU'=>'Russland','BY'=>'Belarus','US'=>'USA','CA'=>'Kanada','MX'=>'Mexiko','BR'=>'Brasilien','AR'=>'Argentinien','CL'=>'Chile','CO'=>'Kolumbien','PE'=>'Peru','CN'=>'China','JP'=>'Japan','KR'=>'Südkorea','IN'=>'Indien','ID'=>'Indonesien','VN'=>'Vietnam','TH'=>'Thailand','PH'=>'Philippinen','MY'=>'Malaysia','SG'=>'Singapur','AU'=>'Australien','NZ'=>'Neuseeland','ZA'=>'Südafrika','EG'=>'Ägypten','NG'=>'Nigeria','KE'=>'Kenia','MA'=>'Marokko','DZ'=>'Algerien','IL'=>'Israel','AE'=>'Vereinigte Arabische Emirate','SA'=>'Saudi-Arabien','IR'=>'Iran','IQ'=>'Irak','PK'=>'Pakistan','BD'=>'Bangladesch',
    ];
}

function ipGuardSetting(string $key, string $default = '0'): string
{
    try { return (string) (setting($key, $default) ?? $default); } catch (Throwable $e) { return $default; }
}

/** Erkennung (Cache 24h, Fail-open). Rückgabe country_code/country/proxy/hosting oder null. */
function ipGuardLookup(string $ip): ?array
{
    if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return null; // lokale/private IP nie blockieren
    }
    $hash = hash('sha256', $ip);
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {ip_guard_cache} WHERE ip_hash = :h AND checked_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)');
        $stmt->execute([':h' => $hash]);
        $row = $stmt->fetch();
        if ($row) return $row;
    } catch (Throwable $e) {}
    $url = 'http://ip-api.com/json/' . urlencode($ip) . '?fields=status,countryCode,country,proxy,hosting';
    $ctx = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true], 'ssl' => ['verify_peer' => true]]);
    $raw = @file_get_contents($url, false, $ctx);
    $data = $raw !== false ? json_decode($raw, true) : null;
    if (!is_array($data) || ($data['status'] ?? '') !== 'success') return null; // fail-open
    $out = ['country_code' => strtoupper((string) ($data['countryCode'] ?? '')), 'country_name' => (string) ($data['country'] ?? ''), 'proxy' => !empty($data['proxy']) ? 1 : 0, 'hosting' => !empty($data['hosting']) ? 1 : 0];
    try {
        getPDO()->prepare('INSERT INTO {ip_guard_cache} (ip_hash, country_code, country_name, proxy, hosting, checked_at) VALUES (:h,:c,:n,:p,:ho,NOW()) ON DUPLICATE KEY UPDATE country_code=VALUES(country_code),country_name=VALUES(country_name),proxy=VALUES(proxy),hosting=VALUES(hosting),checked_at=NOW()')
            ->execute([':h' => $hash, ':c' => $out['country_code'], ':n' => $out['country_name'], ':p' => $out['proxy'], ':ho' => $out['hosting']]);
    } catch (Throwable $e) {}
    return $out;
}

/** Reine Entscheidungs-Logik (testbar, ohne Netz/DB). */
function ipGuardDecide(array $cfg, ?array $info): ?array
{
    if ($info === null) return null;
    $code = strtoupper((string) ($info['country_code'] ?? ''));
    $name = (string) ($info['country_name'] ?? (ipGuardCountries()[$code] ?? $code));
    if (!empty($cfg['country_enabled']) && $code !== '') {
        $list = array_filter(array_map('trim', explode(',', strtoupper((string) ($cfg['countries'] ?? '')))));
        if (($cfg['country_mode'] ?? 'block') === 'allow') {
            if ($list !== [] && !in_array($code, $list, true)) return ['reason' => 'country', 'country_code' => $code, 'country_name' => $name];
        } elseif (in_array($code, $list, true)) {
            return ['reason' => 'country', 'country_code' => $code, 'country_name' => $name];
        }
    }
    if (!empty($cfg['vpn_enabled'])) {
        $sens = (string) ($cfg['vpn_sensitivity'] ?? 'vpn');
        $hit = !empty($info['proxy']) || ($sens !== 'vpn' && !empty($info['hosting']));
        if ($hit) return ['reason' => !empty($info['proxy']) ? 'vpn' : 'hosting', 'country_code' => $code, 'country_name' => $name];
    }
    return null;
}

function ipGuardConfig(): array
{
    return [
        'country_enabled' => ipGuardSetting('ip_guard_country_enabled') === '1',
        'country_mode' => ipGuardSetting('ip_guard_country_mode', 'block'),
        'countries' => ipGuardSetting('ip_guard_countries', ''),
        'country_scopes' => ipGuardSetting('ip_guard_country_scopes', 'site'),
        'vpn_enabled' => ipGuardSetting('ip_guard_vpn_enabled') === '1',
        'vpn_sensitivity' => ipGuardSetting('ip_guard_vpn_sensitivity', 'vpn'),
        'vpn_scopes' => ipGuardSetting('ip_guard_vpn_scopes', 'site'),
        'whitelist_ips' => ipGuardSetting('ip_guard_whitelist_ips', ''),
        'whitelist_members' => ipGuardSetting('ip_guard_whitelist_members', ''),
    ];
}

/** Block-Seite mit Banner (Land mit Name/Code bzw. VPN-Grund) + Kontakt. */
function ipGuardBlockPage(array $hit): void
{
    http_response_code(403);
    $contact = '/kontakt.php';
    if ($hit['reason'] === 'country') {
        $title = 'Zugang aus deinem Land (' . e($hit['country_name']) . ' / ' . e($hit['country_code']) . ') ist gesperrt';
        $text = 'Diese Website ist für Zugriffe aus deinem Land (' . e($hit['country_name']) . ', ' . e($hit['country_code']) . ') gesperrt.';
    } elseif ($hit['reason'] === 'hosting') {
        $title = 'Zugang über Hosting-/Server-IP gesperrt';
        $text = 'Zugriffe über Hosting- oder Server-IP-Adressen sind auf dieser Website gesperrt. Bitte nutze deine normale Internetverbindung.';
    } else {
        $title = 'Zugang über VPN/Proxy gesperrt';
        $text = 'Zugriffe über VPN oder Proxy sind auf dieser Website gesperrt. Bitte schalte dein VPN aus und lade die Seite neu.';
    }
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $title . '</title>'
        . '<style>body{font-family:system-ui,sans-serif;background:#0f172a;color:#e2e8f0;display:flex;align-items:center;justify-content:center;min-height:100dvh;margin:0;padding:16px}.box{max-width:520px;background:#1e293b;border:2px solid #dc2626;border-radius:18px;padding:28px;text-align:center}h1{font-size:1.35rem}a{color:#38bdf8}</style></head><body>'
        . '<div class="box" role="alert"><h1>⛔ ' . $title . '</h1><p>' . $text . '</p>'
        . '<p>Du hältst das für einen Fehler? <a href="' . $contact . '">Kontakt aufnehmen</a></p></div></body></html>';
    exit;
}

/** Hauptprüfung, aus header.php. Scope aus Script-Name. */
function ipGuardCheck(): void
{
    $cfg = ipGuardConfig();
    if (!$cfg['country_enabled'] && !$cfg['vpn_enabled']) return;
    if (!empty($_SESSION['admin_id'])) return; // Admin nie aussperren
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (in_array($script, ['kontakt.php', 'impressum.php', 'datenschutz.php'], true)) return;
    $scope = $script === 'registrieren.php' ? 'register' : ($script === 'login.php' ? 'login' : 'site');
    $countryApplies = $cfg['country_enabled'] && in_array($scope, explode(',', $cfg['country_scopes']), true);
    $vpnApplies = $cfg['vpn_enabled'] && in_array($scope, explode(',', $cfg['vpn_scopes']), true);
    if (!$countryApplies && !$vpnApplies) return;
    $ip = visitorIp();
    $whiteIps = array_filter(array_map('trim', explode(',', $cfg['whitelist_ips'])));
    if (in_array($ip, $whiteIps, true)) return;
    $memberId = (int) ($_SESSION['member_id'] ?? 0);
    $whiteMembers = array_filter(array_map('trim', explode(',', $cfg['whitelist_members'])));
    if ($memberId > 0 && in_array((string) $memberId, $whiteMembers, true)) return;
    $info = ipGuardLookup($ip);
    $effective = $cfg;
    if (!$countryApplies) $effective['country_enabled'] = false;
    if (!$vpnApplies) $effective['vpn_enabled'] = false;
    $hit = ipGuardDecide($effective, $info);
    if ($hit === null) return;
    try {
        getPDO()->prepare('INSERT INTO {ip_guard_log} (ip_hash, reason, country_code, scope) VALUES (:h,:r,:c,:s)')
            ->execute([':h' => hash('sha256', $ip), ':r' => $hit['reason'], ':c' => $hit['country_code'], ':s' => $scope]);
    } catch (Throwable $e) {}
    ipGuardBlockPage($hit);
}
