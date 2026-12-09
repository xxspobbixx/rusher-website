<?php
// FAQ-Seite: Fragen aufklappbar per JS (Details-Elemente, ohne JS trotzdem lesbar).
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'FAQ';
$active = 'faq';
$items = getFaq();
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">FAQ · Häufige Fragen</p>
    <h1>Fragen &amp; Antworten.</h1>
    <p class="muted">Alles, was öfter gefragt wird — zum Aufklappen.</p>
    <?php if ($items === []): ?>
      <p class="muted">Noch keine Fragen eingetragen.</p>
    <?php else: ?>
      <div class="faq-list">
        <?php foreach ($items as $item): ?>
          <details class="faq-item">
            <summary><?php echo e($item['question']); ?></summary>
            <p><?php echo nl2br(e($item['answer'])); ?></p>
          </details>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
