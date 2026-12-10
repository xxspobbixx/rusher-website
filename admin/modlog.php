<?php
// v6.8 Admin: Mod-Log — die letzten 100 Audit-Einträge, wahlweise nur
// Moderations-Aktionen (Moderation, Massen-E-Mail, Gruppen-/Rollen-
// Zuweisungen, Anpinnen, Bereinigung, Sperren) oder alle. Nutzt die
// Tabelle admin_audit_log (siehe admin/audit-log.php für den vollen
// Filter mit Paginierung). Nur Panel-Admins.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();

/** Audit-Aktionen, die zur Moderation gehören. */
function modlogActions(): array
{
    return ['moderation', 'meldung_geprueft', 'meldung_abgelehnt', 'meldung_geloescht', 'wall_beitrag_geloescht', 'forum_antwort_geloescht', 'forum_thema_geloescht', 'gaestebuch_geloescht', 'feedback_geloescht', 'feedback_status', 'mitglied_gesperrt', 'mitglied_entsperrt', 'mitglied_geloescht', 'mitglied_bearbeitet', 'mitglied_chat_gesperrt', 'mitglied_chat_entsperrt', 'mitglied_verifiziert', 'mitglied_verifizierung_entfernt', 'mitglied_shadow_ban', 'mitglied_shadow_ban_aufgehoben', 'gruppe_geaendert', 'mitglied_verknuepft', 'anpinnen', 'anpinnen_entfernt', 'bereinigung', 'massen_email', 'berechtigungen_geaendert', 'plugin_aktiviert', 'plugin_deaktiviert', 'plugin_hochgeladen', 'plugin_geloescht', 'plugin_alle_aktiviert', 'feature_gewechselt', 'wortfilter_geandert', 'custom_css_geandert'];
}

$filter = (string) ($_GET['filter'] ?? 'moderation');
if (!in_array($filter, ['moderation', 'alle'], true)) {
    $filter = 'moderation';
}
$rows = [];
try {
    if ($filter === 'moderation') {
        $in = implode(',', array_fill(0, count(modlogActions()), '?'));
        $stmt = $pdo->prepare('SELECT * FROM {admin_audit_log} WHERE action IN (' . $in . ') ORDER BY created_at DESC, id DESC LIMIT 100');
        $stmt->execute(modlogActions());
    } else {
        $stmt = $pdo->query('SELECT * FROM {admin_audit_log} ORDER BY created_at DESC, id DESC LIMIT 100');
    }
    $rows = $stmt->fetchAll();
} catch (Throwable $ex) {
    $rows = [];
}

admin_page_start('Mod-Log', 'modlog', [
    'subtitle' => 'Die letzten 100 Einträge — wer hat wann was moderiert, zugewiesen, angepinnt oder bereinigt. Voller Filter mit Paginierung: System → Audit-Log.',
]);
?>
<form method="get" action="modlog.php" class="filter-bar">
  <select name="filter" aria-label="Nach Bereich filtern">
    <option value="moderation"<?php echo $filter === 'moderation' ? ' selected' : ''; ?>>Nur Moderation</option>
    <option value="alle"<?php echo $filter === 'alle' ? ' selected' : ''; ?>>Alle Aktionen</option>
  </select>
  <button class="btn btn-small" type="submit">Filtern</button>
  <a class="btn btn-small btn-ghost" href="audit-log.php">Zum vollen Audit-Log →</a>
</form>
<?php if ($rows === []): ?><p class="muted">Keine Einträge.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Zeit</th><th>Moderator</th><th>Aktion</th><th>Ziel / Details</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo e((string) $r['created_at']); ?></td>
  <td><?php echo e((string) $r['admin_username']); ?></td>
  <td><?php echo e((string) $r['action']); ?></td>
  <td><?php echo e((string) $r['details']); ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php admin_page_end(); ?>
