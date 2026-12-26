<?php
// v9.3.1: Warnseite für externe Links — zeigt Ziel-Domain + volle URL,
// erst nach Bestätigung geht es weiter. Token signiert (HMAC) + Ablauf,
// kein offener Redirect: nur http/https, blockierte Domains bleiben zu.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/link_security.php';

$token = is_string($_REQUEST['t'] ?? null) ? (string) $_REQUEST['t'] : '';
$verified = $token !== '' ? linkWarningVerifyToken($token) : null;
$pageTitle = 'Externer Link';
$active = '';

if ($verified === null) {
    http_response_code(400);
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container narrow"><article class="card link-warning-card">'
        . '<h1>⚠️ Link ungültig oder abgelaufen</h1>'
        . '<p>Dieser externe Link kann nicht geöffnet werden. Er ist entweder abgelaufen, verändert oder die Domain ist blockiert.</p>'
        . '<p class="link-warning-actions"><a class="btn" href="index.php">Zur Startseite</a></p>'
        . '</article></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
}

$target = $verified['url'];
$meta = $verified['meta'];
$host = linkHostFromUrl($target);

// Bestätigung (POST + CSRF): optional Domain merken, Partner-Klick zählen,
// dann Weiterleitung. Referrer wird nicht ans Ziel durchgereicht.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (isset($_POST['remember_domain'])) {
        linkRememberTrustedDomain($host);
    }
    $partnerId = (int) ($meta['partner_id'] ?? 0);
    $partnerField = (string) ($meta['partner_field'] ?? '');
    if ($partnerId > 0 && in_array($partnerField, ['website_url', 'discord_url', 'twitch_url', 'youtube_url', 'kick_url'], true)) {
        try {
            $stmt = getPDO()->prepare("SELECT $partnerField AS url FROM {partners} WHERE id = :id AND active = 1");
            $stmt->execute([':id' => $partnerId]);
            $dbTarget = (string) ($stmt->fetchColumn() ?: '');
            if ($dbTarget !== '' && linkNormalizeExternalUrl($dbTarget) === $target) {
                getPDO()->prepare('UPDATE {partners} SET clicks = clicks + 1 WHERE id = :id')->execute([':id' => $partnerId]);
            }
        } catch (Throwable $ex) {
            // Zähler darf die Weiterleitung nie brechen.
        }
    }
    header('Referrer-Policy: no-referrer');
    header('Location: ' . $target, true, 303);
    exit;
}

$countdown = linkWarningCountdown();
$trusted = linkIsTrustedDomain($host);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <article class="card link-warning-card">
      <p class="eyebrow">⚠️ Externer Link</p>
      <h1>Du verlässt rusher2510</h1>
      <p>Du bist dabei, eine externe Seite zu öffnen. Prüfe kurz, ob die Adresse stimmt — gib auf fremden Seiten niemals dein rusher2510-Passwort ein.</p>
      <p class="link-warning-domain"><?php echo e($host); ?><?php echo $trusted ? ' <span class="badge">vertrauenswürdig</span>' : ''; ?></p>
      <code class="link-warning-url"><?php echo e($target); ?></code>
      <form method="post" action="link.php">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="t" value="<?php echo e($token); ?>">
        <label style="display:block;margin-top:1rem">
          <input type="checkbox" name="remember_domain" value="1">
          Domain <strong><?php echo e($host); ?></strong> merken — nächstes Mal ohne Warnung öffnen
        </label>
        <p class="link-warning-actions">
          <button class="btn" type="submit" id="linkContinue"<?php echo $countdown > 0 ? ' disabled' : ''; ?>>
            Weiter zur externen Seite<?php echo $countdown > 0 ? ' (<span id="linkCountdown">' . $countdown . '</span>)' : ''; ?>
          </button>
          <a class="btn btn-ghost" href="javascript:history.back()">Abbrechen / Zurück</a>
          <a class="btn btn-ghost" href="index.php">Zur Startseite</a>
        </p>
      </form>
      <?php if ($countdown > 0): ?>
      <script>
      (function () {
        var left = <?php echo $countdown; ?>;
        var btn = document.getElementById('linkContinue');
        var label = document.getElementById('linkCountdown');
        var timer = setInterval(function () {
          left--;
          if (label) label.textContent = Math.max(0, left);
          if (left <= 0) { clearInterval(timer); if (btn) btn.disabled = false; }
        }, 1000);
      })();
      </script>
      <?php endif; ?>
    </article>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
