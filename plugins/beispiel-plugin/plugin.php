<?php
// Beispiel-Plugin (v6.8) — zeigt nur eine Info-Seite im Admin-Panel.
// Wird über admin/plugin.php?plugin=beispiel-plugin eingebunden, aber nur
// wenn das Plugin unter System → Plugins aktiviert wurde. $pdo, $pluginMeta
// und $pluginSlug stehen zur Verfügung (siehe admin/plugin.php).
// Standardmäßig deaktiviert — bitte unter System → Plugins aktivieren.
declare(strict_types=1);

admin_page_start('Plugin: ' . $pluginMeta['name'], 'plugins', [
    'subtitle' => 'Beispiel-Plugin — so sieht eine eigene Plugin-Seite aus.',
]);
?>
<div class="card">
  <h2>Hallo aus dem Beispiel-Plugin! 👋</h2>
  <p>Dieses Plugin macht nichts weiter, als diese Info-Seite zu zeigen. Es ist ein Beispiel dafür, wie das Plugin-System funktioniert:</p>
  <ul>
    <li><strong>Name:</strong> <?php echo e((string) $pluginMeta['name']); ?> (Slug: <code><?php echo e($pluginSlug); ?></code>, Version <?php echo e((string) $pluginMeta['version']); ?>)</li>
    <li><strong>Ordner:</strong> <code>plugins/<?php echo e($pluginSlug); ?>/</code> mit <code>plugin.json</code> + <code>plugin.php</code></li>
    <li><strong>Admin-Seite:</strong> <code>admin/plugin.php?plugin=<?php echo e($pluginSlug); ?></code> — nur sichtbar, wenn das Plugin aktiv ist</li>
    <li><strong>Datenbank:</strong> <?php echo (int) $pdo->query('SELECT COUNT(*) FROM {members}')->fetchColumn(); ?> Mitglieder in der Tabelle <code>members</code> (nur ein Beispiel-Zugriff über $pdo)</li>
  </ul>
  <p class="muted">Ein eigenes Plugin braucht nur zwei Dateien: <code>plugin.json</code> (name, slug, version, author, description) und <code>plugin.php</code> als Einstieg. Dazu optional Assets im Ordner <code>assets/</code>. Hochladen als ZIP unter System → Plugins.</p>
  <p><a class="btn" href="plugins.php">← Zurück zu den Plugins</a></p>
</div>
<?php admin_page_end(); ?>
