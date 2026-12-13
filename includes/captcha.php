<?php
// v7.7: Captcha-Anbieter für die Registrierung (registrieren.php).
//
// Auswahl unter Admin → System → Einstellungen, Abschnitt „Captcha":
//   none      = kein Captcha (nicht empfohlen)
//   math      = Mathe-Aufgabe wie bisher (v6.4, kein externer Dienst,
//               Standard — Verhalten ändert sich beim Update nicht)
//   recaptcha = Google reCAPTCHA v2 („Ich bin kein Roboter")
//   hcaptcha  = hCaptcha
//   turnstile = Cloudflare Turnstile
//
// Site- und Secret-Key werden je Anbieter getrennt gespeichert
// (captcha_<anbieter>_site_key / _secret_key), damit ein Wechsel des
// Anbieters die Schlüssel der anderen nicht löscht. Secret-Keys stehen
// nur in der settings-Tabelle und werden im Admin-Panel nie im Klartext
// wieder ausgegeben (nur „gespeichert"-Anzeige, überschrieben wird nur
// bei neuer Eingabe).
//
// Fail-safe: Ist ein externer Anbieter gewählt, aber Site- oder
// Secret-Key fehlt, fällt die Registrierung auf die Mathe-Aufgabe
// zurück (nie komplett ohne Captcha, nie komplett gesperrt) und
// Einstellungen + Diagnose warnen. Ist der Prüf-Endpunkt des Anbieters
// nicht erreichbar, wird die Registrierung abgelehnt (fail closed,
// Fehlermeldung mit Bitte um erneuten Versuch, Eintrag im Server-Log) —
// der Admin kann jederzeit auf „Mathe-Aufgabe" zurückschalten.
//
// Datenschutz: Bei externen Anbietern lädt der Browser des Besuchers
// ein Skript vom Anbieter und übermittelt u. a. die IP-Adresse an
// Google / hCaptcha / Cloudflare. Das gehört in die
// Datenschutzerklärung (Hinweis in Einstellungen + README).
//
// Geltungsbereich: nur die Registrierung (Florians Wunsch). Kontakt-
// und Einspruch-Formular behalten die Mathe-Aufgabe; die Funktionen
// hier ließen sich dort später genauso einhängen.
declare(strict_types=1);

require_once __DIR__ . '/functions.php'; // setting(), e()

/** Alle wählbaren Anbieter mit Widget-/Prüf-Daten (offizielle Endpunkte). */
function captchaProviders(): array
{
    return [
        'none' => [
            'label' => 'Kein Captcha (nicht empfohlen)',
            'external' => false,
        ],
        'math' => [
            'label' => 'Mathe-Aufgabe (wie bisher, kein externer Dienst)',
            'external' => false,
        ],
        'recaptcha' => [
            'label' => 'Google reCAPTCHA v2 („Ich bin kein Roboter“)',
            'external' => true,
            'script' => 'https://www.google.com/recaptcha/api.js?hl=de',
            'verify' => 'https://www.google.com/recaptcha/api/siteverify',
            'field' => 'g-recaptcha-response',
            'class' => 'g-recaptcha',
            'csp' => [
                'script-src' => ['https://www.google.com', 'https://www.gstatic.com'],
                'frame-src' => ['https://www.google.com'],
                'connect-src' => ['https://www.google.com'],
            ],
        ],
        'hcaptcha' => [
            'label' => 'hCaptcha',
            'external' => true,
            'script' => 'https://js.hcaptcha.com/1/api.js?hl=de',
            'verify' => 'https://api.hcaptcha.com/siteverify',
            'field' => 'h-captcha-response',
            'class' => 'h-captcha',
            'csp' => [
                'script-src' => ['https://js.hcaptcha.com', 'https://*.hcaptcha.com'],
                'frame-src' => ['https://*.hcaptcha.com'],
                'style-src' => ['https://*.hcaptcha.com'],
                'connect-src' => ['https://*.hcaptcha.com'],
            ],
        ],
        'turnstile' => [
            'label' => 'Cloudflare Turnstile',
            'external' => true,
            'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js?language=de',
            'verify' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            'field' => 'cf-turnstile-response',
            'class' => 'cf-turnstile',
            'csp' => [
                'script-src' => ['https://challenges.cloudflare.com'],
                'frame-src' => ['https://challenges.cloudflare.com'],
                'connect-src' => ['https://challenges.cloudflare.com'],
            ],
        ],
    ];
}

/** Im Admin gewählter Anbieter (ungültige Werte → 'math'). */
function captchaConfiguredProvider(): string
{
    $provider = trim(setting('captcha_provider', 'math'));
    return isset(captchaProviders()[$provider]) ? $provider : 'math';
}

/** Site-/Secret-Key eines externen Anbieters aus den Einstellungen. */
function captchaKeys(string $provider): array
{
    return [
        'site' => trim(setting('captcha_' . $provider . '_site_key', '')),
        'secret' => trim(setting('captcha_' . $provider . '_secret_key', '')),
    ];
}

/** Externer Anbieter gewählt, aber Schlüssel fehlen → Mathe-Fallback. */
function captchaFallbackActive(): bool
{
    $provider = captchaConfiguredProvider();
    if (empty(captchaProviders()[$provider]['external'])) {
        return false;
    }
    $keys = captchaKeys($provider);
    return $keys['site'] === '' || $keys['secret'] === '';
}

/** Anbieter, der auf der Registrierungsseite wirklich läuft. */
function captchaEffectiveProvider(): string
{
    return captchaFallbackActive() ? 'math' : captchaConfiguredProvider();
}

/**
 * CSP-Zusatzquellen für den effektiv laufenden Anbieter
 * (['script-src' => [...], ...]). Mathe/Keins → leer, damit die
 * CSP unverändert bleibt, solange kein externer Anbieter aktiv ist.
 */
function captchaCspSources(): array
{
    $provider = captchaEffectiveProvider();
    return captchaProviders()[$provider]['csp'] ?? [];
}

/**
 * Widget-HTML für das Registrierungsformular (inkl. Anbieter-Skript).
 * Bei 'none' leer, bei 'math' die bisherige Rechenaufgabe.
 */
function captchaWidgetHtml(): string
{
    $provider = captchaEffectiveProvider();
    if ($provider === 'none') {
        return '';
    }
    if ($provider === 'math') {
        $question = function_exists('captchaQuestion') ? captchaQuestion() : '';
        return '<label>Rechenaufgabe * <span class="muted small">Spamschutz — bitte lösen: '
            . e($question) . ' = ?</span>'
            . '<input type="text" name="captcha_answer" inputmode="numeric" autocomplete="off" required></label>';
    }
    $def = captchaProviders()[$provider];
    $keys = captchaKeys($provider);
    $html = '<div class="captcha-box"><span class="muted small">Spamschutz — bitte bestätigen:</span>'
        . '<div class="' . e($def['class']) . '" data-sitekey="' . e($keys['site']) . '" data-language="de"></div>'
        . '<noscript><p class="alert alert-error">Für das Captcha muss JavaScript aktiviert sein — sonst ist keine Registrierung möglich.</p></noscript>'
        . '</div>'
        . '<script src="' . e($def['script']) . '" async defer></script>';
    return $html;
}

/**
 * Registrierungs-Captcha serverseitig prüfen.
 * Rückgabe: [true, ''] bei Erfolg, sonst [false, deutsche Fehlermeldung].
 */
function captchaVerifyRegistration(array $post): array
{
    $provider = captchaEffectiveProvider();
    if ($provider === 'none') {
        return [true, ''];
    }
    if ($provider === 'math') {
        $ok = function_exists('captchaVerify') && captchaVerify((string) ($post['captcha_answer'] ?? ''));
        return $ok ? [true, ''] : [false, 'Die Rechenaufgabe war falsch — bitte erneut versuchen.'];
    }
    $def = captchaProviders()[$provider];
    $token = trim((string) ($post[$def['field']] ?? ''));
    if ($token === '') {
        return [false, 'Bitte das Captcha ausfüllen („Ich bin kein Roboter“ bestätigen) und erneut versuchen.'];
    }
    $keys = captchaKeys($provider);
    $result = captchaSiteverify($provider, $keys['secret'], $token);
    if ($result === null) {
        // Endpunkt nicht erreichbar / ungültige Antwort: fail closed.
        error_log('Captcha-Prüfung (' . $provider . ') fehlgeschlagen: Anbieter-Endpunkt nicht erreichbar oder ungültige Antwort.');
        return [false, 'Das Captcha konnte gerade nicht geprüft werden — bitte in einem Moment erneut versuchen.'];
    }
    if (empty($result['success'])) {
        $codes = isset($result['error-codes']) && is_array($result['error-codes'])
            ? implode(', ', array_map('strval', $result['error-codes'])) : '';
        error_log('Captcha-Prüfung (' . $provider . ') abgelehnt' . ($codes !== '' ? ' (' . $codes . ')' : '') . '.');
        return [false, 'Die Captcha-Prüfung war nicht erfolgreich — bitte das Captcha erneut ausfüllen und noch einmal versuchen.'];
    }
    return [true, ''];
}

/**
 * Siteverify-Aufruf beim Anbieter (POST: secret, response, remoteip).
 * Rückgabe: dekodierte JSON-Antwort oder null bei Netzwerk-/HTTP-Fehler.
 * Für Tests kann die Konstante CAPTCHA_SITEVERIFY_OVERRIDE (vor dem
 * Laden dieser Datei definiert) den Endpunkt auf einen lokalen
 * Stub umlenken — im Produktivbetrieb wird sie nie gesetzt.
 */
function captchaSiteverify(string $provider, string $secret, string $token): ?array
{
    $endpoint = captchaProviders()[$provider]['verify'] ?? '';
    if (defined('CAPTCHA_SITEVERIFY_OVERRIDE') && is_string(CAPTCHA_SITEVERIFY_OVERRIDE) && CAPTCHA_SITEVERIFY_OVERRIDE !== '') {
        $endpoint = CAPTCHA_SITEVERIFY_OVERRIDE;
    }
    if ($endpoint === '') {
        return null;
    }
    $ip = function_exists('visitorIp') ? visitorIp() : trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $body = http_build_query([
        'secret' => $secret,
        'response' => $token,
        'remoteip' => $ip,
    ]);
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $body,
            'timeout' => 5,
            'ignore_errors' => true,
            'user_agent' => 'rusher2510-website/1.0',
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $raw = @file_get_contents($endpoint, false, $ctx);
    if ($raw === false || trim($raw) === '') {
        return null;
    }
    // HTTP-Status prüfen (ignore_errors liefert auch Fehler-Bodys).
    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
        }
    }
    if ($status !== 0 && ($status < 200 || $status >= 300)) {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}
