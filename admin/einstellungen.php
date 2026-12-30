<?php
// Einstellungen bearbeiten (Tabelle settings).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/home.php'; // v8.5.0: Startseiten-Bereiche (home_show_*)
requireLogin();
$pdo = getPDO();
$msg = '';
// v4: Privatsphäre-Schalter (Standard 0 = nur eingeloggt). Werden als
// Checkboxen gespeichert (angekreuzt = öffentlich für Gäste).
$privacyKeys = [
    'members_public'       => 'Mitgliederliste &amp; Profile für Gäste öffentlich (Standard: AUS — nur eingeloggt)',
    'guestbook_public'     => 'Gästebuch für Gäste öffentlich (Standard: AUS — nur eingeloggt)',
    'squad_public'         => 'Gruppe für Gäste öffentlich (Standard: AUS — nur eingeloggt, Links nie für Gäste)',
    'show_new_members_home' => 'Neueste Mitglieder auf der Startseite auch für Gäste zeigen (Standard: AUS — Gäste sehen nur einen Teaser mit der Zahl)',
];
$keys = [
    'site_title'  => 'Seitentitel',
    'site_description' => 'SEO-Beschreibung (Meta-Description)',
    'hero_title'  => 'Hero-Titel',
    'hero_text'   => 'Hero-Text',
    'about_text'  => 'Über-mich-Text',
    'github_url'  => 'GitHub-URL',
    'twitch_url'  => 'Twitch-URL',
    'youtube_url' => 'YouTube-URL',
    'discord_url' => 'Discord-URL',
    'kick_url'    => 'Kick-URL (Startseiten-Karte, leer = aus)',
    // v7.4.1: Impressum & Datenschutz (öffentliche Seiten, Footer-Links).
    // Platzhalter bitte ausfüllen — das Dashboard warnt, solange sie stehen.
    'impressum_name' => 'Impressum: Name',
    'impressum_adresse' => 'Impressum: Adresse (Straße, PLZ Ort)',
    'impressum_email' => 'Impressum: E-Mail',
    'impressum_text' => 'Impressum: Freier Text (z. B. Angaben gemäß § 5 TMG)',
    'datenschutz_text' => 'Datenschutz: Freier Text (Datenschutzerklärung)',
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $stmt = $pdo->prepare('INSERT INTO {settings} (`key`, `value`) VALUES (:k, :v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
    foreach ($keys as $k => $label) {
        $stmt->execute([':k' => $k, ':v' => trim($_POST[$k] ?? '')]);
    }
    foreach ($privacyKeys as $k => $label) {
        $stmt->execute([':k' => $k, ':v' => isset($_POST[$k]) && $_POST[$k] === '1' ? '1' : '0']);
    }
    // v7.6: E-Mail-Bestätigung + Willkommens-Ablauf + Absender.
    $stmt->execute([':k' => 'email_confirmation_enabled', ':v' => isset($_POST['email_confirmation_enabled']) && $_POST['email_confirmation_enabled'] === '1' ? '1' : '0']);
    $mailFrom = trim((string) ($_POST['mail_from'] ?? ''));
    if ($mailFrom !== '' && filter_var($mailFrom, FILTER_VALIDATE_EMAIL) === false) {
        $mailFrom = '';
    }
    $stmt->execute([':k' => 'mail_from', ':v' => $mailFrom]);
    $stmt->execute([':k' => 'welcome_enabled', ':v' => isset($_POST['welcome_enabled']) && $_POST['welcome_enabled'] === '1' ? '1' : '0']);
    $stmt->execute([':k' => 'welcome_points', ':v' => (string) max(0, min(10000, (int) ($_POST['welcome_points'] ?? 50)))]);
    // v7.7: Captcha-Anbieter für die Registrierung. Schlüssel je
    // Anbieter getrennt; Secret-Keys werden nie im Klartext wieder
    // ausgegeben und nur überschrieben, wenn ein neuer Wert eingegeben
    // wurde (leer = unverändert, Lösch-Checkbox = entfernen).
    $captchaProvider = trim((string) ($_POST['captcha_provider'] ?? 'math'));
    if (!isset(captchaProviders()[$captchaProvider])) {
        $captchaProvider = 'math';
    }
    $stmt->execute([':k' => 'captcha_provider', ':v' => $captchaProvider]);
    foreach (['recaptcha', 'hcaptcha', 'turnstile'] as $cp) {
        $stmt->execute([':k' => 'captcha_' . $cp . '_site_key', ':v' => trim((string) ($_POST['captcha_' . $cp . '_site_key'] ?? ''))]);
        if (isset($_POST['captcha_' . $cp . '_secret_clear']) && $_POST['captcha_' . $cp . '_secret_clear'] === '1') {
            $stmt->execute([':k' => 'captcha_' . $cp . '_secret_key', ':v' => '']);
        } elseif (trim((string) ($_POST['captcha_' . $cp . '_secret_key'] ?? '')) !== '') {
            $stmt->execute([':k' => 'captcha_' . $cp . '_secret_key', ':v' => trim((string) $_POST['captcha_' . $cp . '_secret_key'])]);
        }
    }
    // v8.1.3: Giphy API-Key für GIFs im Chat (nie im Klartext anzeigen).
    if (isset($_POST['giphy_api_key_clear']) && $_POST['giphy_api_key_clear'] === '1') {
        $stmt->execute([':k' => 'giphy_api_key', ':v' => '']);
    } elseif (trim((string) ($_POST['giphy_api_key'] ?? '')) !== '') {
        $stmt->execute([':k' => 'giphy_api_key', ':v' => trim((string) $_POST['giphy_api_key'])]);
    }
    // v7.9: Startseite nach dem Mitglieder-Login (Standard: Wall).
    $loginLanding = trim((string) ($_POST['login_landing'] ?? 'wall'));
    if (!in_array($loginLanding, ['wall', 'index', 'profil'], true)) {
        $loginLanding = 'wall';
    }
    $stmt->execute([':k' => 'login_landing', ':v' => $loginLanding]);
    // v9.0.0: Nächster Stream-Termin (Startseiten-Karte).
    $stmt->execute([':k' => 'stream_next_title', ':v' => trim((string) ($_POST['stream_next_title'] ?? ''))]);
    $streamAt = trim((string) ($_POST['stream_next_at'] ?? ''));
    $stmt->execute([':k' => 'stream_next_at', ':v' => ($streamAt !== '' && strtotime($streamAt) !== false) ? date('Y-m-d H:i:s', strtotime($streamAt)) : '']);
    // v8.5.0: Startseiten-Bereiche ein-/ausblenden (Standard: alle an).
    foreach (array_keys(homeSectionKeys()) as $homeKey) {
        $stmt->execute([':k' => $homeKey, ':v' => isset($_POST[$homeKey]) && $_POST[$homeKey] === '1' ? '1' : '0']);
    }
    // v6.5: Wartungsmodus (Schalter + Nachricht).
    $stmt->execute([':k' => 'maintenance_mode', ':v' => isset($_POST['maintenance_mode']) && $_POST['maintenance_mode'] === '1' ? '1' : '0']);
    $stmt->execute([':k' => 'maintenance_message', ':v' => trim((string) ($_POST['maintenance_message'] ?? ''))]);
    // v7.0: Regeln (rules_version + rules_text) — eine Änderung von
    // rules_version oder rules_text zwingt alle Mitglieder, die Regeln
    // beim nächsten Login erneut zu bestätigen (regeln.php).
    $oldRulesVersion = (int) setting('rules_version', '1');
    $rulesVersion = max(1, (int) ($_POST['rules_version'] ?? 1));
    $stmt->execute([':k' => 'rules_version', ':v' => (string) $rulesVersion]);
    $stmt->execute([':k' => 'rules_text', ':v' => trim((string) ($_POST['rules_text'] ?? ''))]);
    // v6.7: Kein GitHub-Token mehr — das Repo ist öffentlich, die
    // Update-Prüfung läuft immer ohne Token (siehe admin/update.php).
    // Ein alter Token wird beim Update auf v6.7 aus den Einstellungen
    // gelöscht (Migration v6.6-to-v6.7, eingebettet).
    // setting()-Cache verwerfen, damit Warnungen unten die neuen Werte sehen.
    unset($GLOBALS['__r2510_settings_cache']);
    $msg = 'Einstellungen gespeichert. Die Privatsphäre-Schalter greifen sofort.' . ($rulesVersion !== $oldRulesVersion ? ' Die Regeln-Version wurde geändert — Mitglieder müssen die neuen Regeln beim nächsten Login bestätigen.' : '');
    // v6.4: Einstellungen-Änderung im Audit-Log.
    auditLog('einstellungen_geaendert', 'Seiten- und Privatsphäre-Einstellungen gespeichert.');
}
$values = [];
foreach ($pdo->query('SELECT `key`, `value` FROM {settings}')->fetchAll() as $row) {
    $values[$row['key']] = $row['value'];
}
?>
<?php admin_page_start('Einstellungen', 'einstellungen'); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="einstellungen.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <?php foreach ($keys as $k => $label): ?>
    <label><?php echo e($label); ?>
      <?php if ($k === 'hero_text' || $k === 'about_text' || $k === 'site_description' || $k === 'impressum_text' || $k === 'datenschutz_text'): ?>
        <textarea name="<?php echo e($k); ?>" rows="4"><?php echo e((string) ($values[$k] ?? '')); ?></textarea>
      <?php else: ?>
        <input type="text" name="<?php echo e($k); ?>" value="<?php echo e((string) ($values[$k] ?? '')); ?>">
      <?php endif; ?>
    </label>
  <?php endforeach; ?>
  <h2>Privatsphäre — was Gäste sehen dürfen</h2>
  <p class="muted">Standard ist überall AUS: Gäste sehen keine Mitglieder, Profile, Gästebuch oder Gruppe-Details und werden auf die Login-Seite geschickt. E-Mail-Adressen sind nie öffentlich — das lässt sich hier nicht einschalten.</p>
  <?php foreach ($privacyKeys as $k => $label): ?>
    <label class="check"><input type="checkbox" name="<?php echo e($k); ?>" value="1"<?php echo ((string) ($values[$k] ?? '0')) === '1' ? ' checked' : ''; ?>> <?php echo $label; ?></label>
  <?php endforeach; ?>
  <h2>Regeln — Bestätigungspflicht für Mitglieder</h2>
  <p class="muted">Wenn du den Text oder die Version der Regeln änderst, müssen alle Mitglieder beim nächsten Login die Regeln erneut bestätigen (regeln.php), sonst kein Zugang zur Community.</p>
  <label>Regeln-Version (Zahl, bei jeder Regel-Änderung erhöhen)
    <input type="number" name="rules_version" min="1" value="<?php echo (int) ($values['rules_version'] ?? 1); ?>">
  </label>
  <label>Regeln-Text
    <textarea name="rules_text" rows="8"><?php echo e((string) ($values['rules_text'] ?? '')); ?></textarea>
  </label>
  <h2>Registrierung &amp; Willkommens-Ablauf (v7.6)</h2>
  <p class="muted">E-Mail-Bestätigung: Neue Mitglieder müssen den Link in der Bestätigungsmail klicken (48 Stunden gültig), bevor sie sich einloggen können. Bestehende Mitglieder sind automatisch bestätigt. Versand über die SMTP-Einstellungen des Plugins „E-Mail-Benachrichtigungen“ (Plugin Manager), falls dort eingerichtet, sonst per PHP <code>mail()</code> — bitte nach dem Einschalten eine Test-Registrierung machen und auch im Spam-Ordner schauen. Kommt keine Mail an, kannst du Konten unter Community → Mitglieder manuell bestätigen oder den Schalter hier ausschalten (dann kommen auch unbestätigte Konten rein).</p>
  <label class="check"><input type="checkbox" name="email_confirmation_enabled" value="1"<?php echo ((string) ($values['email_confirmation_enabled'] ?? '1')) === '1' ? ' checked' : ''; ?>> E-Mail-Bestätigung bei der Registrierung verlangen (Standard: AN)</label>
  <label>Absender-E-Mail für System-Mails (leer = noreply@Seiten-Host bzw. Plugin-Absender)
    <input type="email" name="mail_from" value="<?php echo e((string) ($values['mail_from'] ?? '')); ?>" placeholder="noreply@beispiel.de">
  </label>
  <p class="muted">Willkommens-Ablauf: Checkliste für neue Mitglieder (Profil, Wall, Freund, Gruppe, Forum) auf Startseite, Profil und Wall — nur in den ersten 30 Tagen, ausblendbar, mit einmaliger Punkte-Belohnung beim Abschluss.</p>
  <label class="check"><input type="checkbox" name="welcome_enabled" value="1"<?php echo ((string) ($values['welcome_enabled'] ?? '1')) === '1' ? ' checked' : ''; ?>> Willkommens-Ablauf anzeigen (Standard: AN)</label>
  <label>Punkte für den abgeschlossenen Willkommens-Ablauf (einmalig, Standard 50)
    <input type="number" name="welcome_points" min="0" max="10000" value="<?php echo (int) ($values['welcome_points'] ?? 50); ?>">
  </label>
  <h2>GIFs im Chat (Giphy, v8.1.3)</h2>
  <p class="muted">Mit einem kostenlosen API-Key von <strong>developers.giphy.com</strong> (App anlegen → API-Key kopieren) können Mitglieder im Chat GIFs suchen und senden (Jugendschutz-Rating fest auf PG). Der Key bleibt auf dem Server und wird nie an Browser ausgeliefert; leer lassen heißt unverändert. Ohne Key zeigt der GIF-Knopf nur einen Hinweis, GIF-Dateien hochladen geht immer über den Bild-Anhang.</p>
  <p class="muted"><strong>Datenschutz:</strong> Beim Öffnen der GIF-Suche fragt der Server bei Giphy (USA) an; beim Anzeigen der GIFs lädt der Browser des Mitglieds Bilder von media.giphy.com und übermittelt dabei die IP-Adresse an Giphy. Bitte in der Datenschutzerklärung erwähnen, sobald ein Key eingetragen ist. Textbaustein: „Für GIFs im Chat nutzen wir Giphy (Giphy, Inc., USA). Beim Öffnen der GIF-Auswahl werden Suchbegriffe an Giphy übermittelt; beim Anzeigen von GIFs wird deine IP-Adresse an Giphy übertragen. Rechtsgrundlage ist deine Einwilligung durch die aktive Nutzung der GIF-Funktion (Art. 6 Abs. 1 lit. a DSGVO).“</p>
  <p class="muted">Status: <?php echo trim((string) ($values['giphy_api_key'] ?? '')) !== '' ? '✅ API-Key ist eingetragen — GIF-Suche aktiv.' : '⚠️ Noch kein API-Key eingetragen — GIF-Suche aus.'; ?></p>
  <label>Giphy API-Key
    <input type="password" name="giphy_api_key" value="" autocomplete="new-password" placeholder="<?php echo trim((string) ($values['giphy_api_key'] ?? '')) !== '' ? '•••••••• (eingetragen, leer = unverändert)' : 'API-Key hier einfügen'; ?>">
  </label>
  <label class="check"><input type="checkbox" name="giphy_api_key_clear" value="1"> Giphy API-Key löschen (GIF-Suche ausschalten)</label>
  <h2>Captcha bei der Registrierung (v7.7)</h2>
  <p class="muted">Spamschutz nur für die Registrierung (Kontakt- und Einspruch-Formular behalten die Mathe-Aufgabe). Standard ist die Mathe-Aufgabe ohne externen Dienst. Für Google reCAPTCHA v2, hCaptcha oder Cloudflare Turnstile brauchst du je einen Site-Key und einen Secret-Key vom Anbieter, eingetragen für deine Domain (z. B. forum.rusher2510.de): reCAPTCHA unter google.com/recaptcha/admin (Typ „reCAPTCHA v2“, „Ich bin kein Roboter“), hCaptcha unter hcaptcha.com, Turnstile im Cloudflare-Dashboard unter „Turnstile“. Die Schlüssel bleiben je Anbieter gespeichert, wenn du wechselst. Secret-Keys werden hier nie im Klartext angezeigt — leer lassen heißt unverändert.</p>
  <p class="muted"><strong>Datenschutz:</strong> Bei einem externen Anbieter lädt der Browser des Besuchers ein Skript von Google, hCaptcha bzw. Cloudflare und übermittelt dabei u. a. die IP-Adresse an den Anbieter. Bitte in der Datenschutzerklärung erwähnen, sobald du einen externen Anbieter einschaltest.</p>
  <?php if (captchaFallbackActive()): ?>
  <p class="alert alert-error">Warnung: Als Captcha ist „<?php echo e(captchaProviders()[captchaConfiguredProvider()]['label']); ?>“ gewählt, aber Site- oder Secret-Key fehlt. Die Registrierung nutzt so lange automatisch die Mathe-Aufgabe.</p>
  <?php endif; ?>
  <label>Captcha-Anbieter
    <select name="captcha_provider">
      <?php foreach (captchaProviders() as $cpKey => $cpDef): ?>
      <option value="<?php echo e($cpKey); ?>"<?php echo captchaConfiguredProvider() === $cpKey ? ' selected' : ''; ?>><?php echo e($cpDef['label']); ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <?php foreach (['recaptcha' => 'Google reCAPTCHA v2', 'hcaptcha' => 'hCaptcha', 'turnstile' => 'Cloudflare Turnstile'] as $cp => $cpLabel): ?>
  <label><?php echo e($cpLabel); ?>: Site-Key
    <input type="text" name="captcha_<?php echo e($cp); ?>_site_key" value="<?php echo e((string) ($values['captcha_' . $cp . '_site_key'] ?? '')); ?>" autocomplete="off" placeholder="Site-Key vom Anbieter">
  </label>
  <label><?php echo e($cpLabel); ?>: Secret-Key <?php echo trim((string) ($values['captcha_' . $cp . '_secret_key'] ?? '')) !== '' ? '<span class="muted small">(gespeichert — leer lassen = unverändert)</span>' : '<span class="muted small">(noch nicht gespeichert)</span>'; ?>
    <input type="password" name="captcha_<?php echo e($cp); ?>_secret_key" value="" autocomplete="new-password" placeholder="<?php echo trim((string) ($values['captcha_' . $cp . '_secret_key'] ?? '')) !== '' ? '•••••••• (gespeichert)' : 'Secret-Key vom Anbieter'; ?>">
  </label>
  <?php if (trim((string) ($values['captcha_' . $cp . '_secret_key'] ?? '')) !== ''): ?>
  <label class="check"><input type="checkbox" name="captcha_<?php echo e($cp); ?>_secret_clear" value="1"> <?php echo e($cpLabel); ?>: gespeicherten Secret-Key löschen</label>
  <?php endif; ?>
  <?php endforeach; ?>
  <h2>Startseite nach dem Login (v7.9)</h2>
  <p class="muted">Wohin Mitglieder nach dem Einloggen geleitet werden. Standard ist die Wall. Ein ausdrückliches Ziel (z. B. ein Link auf eine bestimmte Seite, der erst den Login verlangt) hat immer Vorrang. Gäste sehen weiterhin die normale Startseite, der Admin-Login bleibt unverändert.</p>
  <label>Nach dem Mitglieder-Login öffnen
    <select name="login_landing">
      <option value="wall"<?php echo (($values['login_landing'] ?? 'wall') === 'wall') ? ' selected' : ''; ?>>Wall (Standard)</option>
      <option value="index"<?php echo (($values['login_landing'] ?? '') === 'index') ? ' selected' : ''; ?>>Startseite</option>
      <option value="profil"<?php echo (($values['login_landing'] ?? '') === 'profil') ? ' selected' : ''; ?>>Mein Profil</option>
    </select>
  </label>
  <h2>Chat (v8.1.0)</h2>
  <p class="muted">Es gibt ein Chat-System: Chat-Leiste unten + Chat-Seite (<code>chat.php</code>), immer synchron — öffentliche/private Räume und private Chats, inkl. Hilfe-Chatbot in Räumen und im privaten Chat mit dem Bot. Räume legst du unter <a href="chat-raeume.php">Community → Chat-Räume</a> an (dort auch Standard-Räume, Meldungen und Sanktionen), Bot-Einstellungen im <a href="plugin.php?plugin=hilfe-chatbot">Plugin Manager → Hilfe-Chatbot</a>.</p>
  <h2>Startseite — Bereiche (v8.5.0)</h2>
  <p class="muted">Jeden Bereich der neuen Startseite einzeln ein- oder ausblenden. Standard ist überall AN. Minecraft-/Discord-Karten nutzen weiter die Einstellungen der Plugins „Spielserver-Status" und „Discord-Widget" im Plugin Manager; das Twitch-Banner erscheint nur, wenn der Kanal live ist (Plugin „Twitch-Status"). Die Wall-Vorschau sehen nur eingeloggte Mitglieder, Gäste bekommen einen Teaser ohne Inhalte.</p>
  <?php foreach (homeSectionKeys() as $homeKey => $homeLabel): ?>
    <label class="check"><input type="checkbox" name="<?php echo e($homeKey); ?>" value="1"<?php echo ((string) ($values[$homeKey] ?? '1')) === '1' ? ' checked' : ''; ?>> <?php echo e($homeLabel); ?></label>
  <?php endforeach; ?>
  <h2>Nächster Stream (v9.0.0)</h2>
  <p class="muted">Erscheint als Karte auf der Startseite mit Countdown, solange der Termin in der Zukunft liegt. Ist der Kanal live (Plugin „Twitch-Status“), zeigt die Karte stattdessen „LIVE“. Leer lassen = keine Termin-Karte.</p>
  <label>Stream-Titel <input type="text" name="stream_next_title" value="<?php echo e((string) ($values['stream_next_title'] ?? '')); ?>" placeholder="z. B. Minecraft Community-Abend"></label>
  <label>Termin <input type="datetime-local" name="stream_next_at" value="<?php echo e(!empty($values['stream_next_at']) ? date('Y-m-d\TH:i', strtotime((string) $values['stream_next_at'])) : ''); ?>"></label>
  <h2>Wartungsmodus</h2>
  <p class="muted">Wenn der Wartungsmodus an ist, sehen Mitglieder und Gäste nur die Wartungsseite (wartung.php). Panel-Admins kommen trotzdem rein, und der Admin-Login bleibt erreichbar.</p>
  <label class="check"><input type="checkbox" name="maintenance_mode" value="1"<?php echo ((string) ($values['maintenance_mode'] ?? '0')) === '1' ? ' checked' : ''; ?>> Wartungsmodus einschalten</label>
  <label>Wartungs-Nachricht
    <textarea name="maintenance_message" rows="3"><?php echo e((string) ($values['maintenance_message'] ?? 'Wir arbeiten gerade an der Seite — bitte in Kürze wieder vorbeischauen.')); ?></textarea>
  </label>
  <button class="btn" type="submit">Speichern</button>
</form>
</div>
<?php admin_page_end(); ?>
