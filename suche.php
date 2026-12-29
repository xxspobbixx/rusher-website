<?php
// v10.3.0: Globale Suche — Wall, Forum, Gruppen, Clips, Mitglieder,
// Artikel, Projekte, FAQ. Gäste nur öffentliche Inhalte; Mitglieder-
// Inhalte bleiben hinter dem Login, Privacy-Regeln wie auf den Seiten.
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/forum.php';
require_once __DIR__ . '/includes/groups.php';
require_once __DIR__ . '/includes/wall_polls.php';
require_once __DIR__ . '/includes/global_search.php';

$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$type = (string) ($_GET['typ'] ?? '');
if (!in_array($type, globalSearchTypes(), true)) $type = '';
$viewer = currentMember();
// v10.3.4: Globale Suche nur für eingeloggte Mitglieder.
if ($viewer === null) {
    if ((string) ($_GET['ajax'] ?? '') === '1') {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode(['results' => [], 'error' => 'login_required'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $next = 'suche.php' . ($q !== '' ? '?q=' . urlencode($q) : '');
    header('Location: login.php?next=' . urlencode($next));
    exit;
}

// Autocomplete (JSON): Top-Treffer aller Bereiche, gleiche Privacy.
if ((string) ($_GET['ajax'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    $flat = [];
    foreach (globalSearch($q, $viewer, '', 4) as $items) {
        foreach ($items as $r) {
            $flat[] = ['type' => $r['type'], 'type_label' => t('search.type.' . $r['type']),
                'title' => $r['title'], 'url' => $r['url'], 'meta' => $r['meta']];
        }
    }
    echo json_encode(['results' => array_slice($flat, 0, 12)], JSON_UNESCAPED_UNICODE);
    exit;
}

$pageTitle = t('search.title');
$active = 'search';
$grouped = $q !== '' ? globalSearch($q, $viewer, '', 10) : [];
$total = globalSearchCount($grouped);
$shown = $type === '' ? $grouped : array_filter([$type => $grouped[$type] ?? []]);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow"><?php echo e(t('search.title')); ?></p>
    <h1><?php echo e(t('search.results')); ?></h1>
    <form class="form-block global-search-form" action="suche.php" method="get" role="search">
      <label><?php echo e(t('search.term')); ?>
        <input type="search" name="q" id="globalSearchInput" value="<?php echo e($q); ?>"
               placeholder="<?php echo e(t('search.placeholder')); ?>" autocomplete="off" list="globalSearchList" required>
        <datalist id="globalSearchList"></datalist>
      </label>
      <?php if ($type !== ''): ?><input type="hidden" name="typ" value="<?php echo e($type); ?>"><?php endif; ?>
      <button class="btn" type="submit"><?php echo e(t('search.button')); ?></button>
    </form>
    <script>
    (function () {
      var input = document.getElementById('globalSearchInput');
      var list = document.getElementById('globalSearchList');
      if (!input || !list) return;
      var timer = null;
      input.addEventListener('input', function () {
        clearTimeout(timer);
        var q = input.value.trim();
        if (q.length < 2) { list.innerHTML = ''; return; }
        timer = setTimeout(function () {
          fetch('suche.php?ajax=1&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
              list.innerHTML = '';
              (data.results || []).forEach(function (r) {
                var o = document.createElement('option');
                o.value = r.title;
                o.label = r.type_label;
                o.dataset.url = r.url;
                list.appendChild(o);
              });
            }).catch(function () {});
        }, 250);
      });
      input.addEventListener('change', function () {
        var opts = list.querySelectorAll('option');
        for (var i = 0; i < opts.length; i++) {
          if (opts[i].value === input.value && opts[i].dataset.url) {
            window.location.href = opts[i].dataset.url;
            return;
          }
        }
      });
    })();
    </script>
    <?php if ($q === ''): ?>
      <p class="muted"><?php echo e($viewer !== null ? t('search.hint_member') : t('search.hint_guest')); ?></p>
    <?php elseif (mb_strlen($q) < 2): ?>
      <p class="muted"><?php echo e(t('search.min_length')); ?></p>
    <?php else: ?>
      <nav class="search-tabs" aria-label="<?php echo e(t('search.title')); ?>">
        <a class="search-tab<?php echo $type === '' ? ' active' : ''; ?>" href="suche.php?q=<?php echo urlencode($q); ?>"><?php echo e(t('search.all')); ?> (<?php echo $total; ?>)</a>
        <?php foreach (globalSearchTypes() as $tabType): $n = count($grouped[$tabType] ?? []); if ($viewer === null && !in_array($tabType, ['artikel', 'projekt', 'faq'], true)) continue; ?>
        <a class="search-tab<?php echo $type === $tabType ? ' active' : ''; ?>" href="suche.php?q=<?php echo urlencode($q); ?>&amp;typ=<?php echo $tabType; ?>"><?php echo e(t('search.type.' . $tabType)); ?> (<?php echo $n; ?>)</a>
        <?php endforeach; ?>
      </nav>
      <?php if ($total === 0 || $shown === []): ?>
        <p class="muted"><?php echo e(t('search.no_results', ['q' => $q])); ?></p>
        <?php if ($viewer === null): ?><p class="muted"><?php echo e(t('search.hint_guest')); ?></p><?php endif; ?>
      <?php else: ?>
        <p class="muted"><?php echo e(t('search.count', ['n' => $type === '' ? $total : count($shown[$type] ?? []), 'q' => $q])); ?>:</p>
        <?php foreach ($shown as $groupType => $items): if ($items === []) continue; ?>
        <h2 class="search-group-title"><?php echo e(t('search.type.' . $groupType)); ?> (<?php echo count($items); ?>)</h2>
        <ul class="news-list search-results">
          <?php foreach ($items as $r): ?>
            <li>
              <span class="eyebrow"><?php echo e($r['meta']); ?><?php if ($r['date'] !== ''): ?> · <?php echo e(formatDate($r['date'])); ?><?php endif; ?></span><br>
              <strong><a href="<?php echo e($r['url']); ?>"><?php echo globalSearchHighlight($r['title'], $q); ?></a></strong>
              <?php $text = trim((string) $r['text']); if ($text !== ''): ?>
              <p><?php echo globalSearchHighlight(mb_strlen($text) > 200 ? mb_substr($text, 0, 197) . '…' : $text, $q); ?></p>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php endforeach; ?>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
