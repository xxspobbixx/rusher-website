<?php
// v6.5: Zentrale Moderations-Queue — alle offenen Meldungen, Wall-Beiträge,
// Gästebuch-Einträge und Feedback an einer Stelle. v7.3: + APKs und Mitglieder-Quizze. Aktionen: Freigeben /
// Ausblenden / Löschen / Status setzen; Mitglied sperren ist verlinkt
// (Mitglieder-Verwaltung). Filter nach Typ und Status, Zähler im Dashboard
// (admin/index.php) und als Sidebar-Badge.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/community.php';
require_once __DIR__ . '/../includes/forum.php'; // v6.7: Forum-Moderation
require_once __DIR__ . '/../includes/chat.php'; // v7.0: gemeldete Chat-Nachrichten
require_once __DIR__ . '/../includes/apk.php'; // v7.3: APK-Freigabe
require_once __DIR__ . '/../plugins/quiz-editor/plugin.php'; // v7.3: Quiz-Freigabe (Moderations-Queue, Typ quiz)
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';

/** Zähler: offene Meldungen + wartende Gästebuch-Einträge + offenes Feedback. */
function moderationOpenCount(PDO $pdo): int
{
    $n = 0;
    try {
        $n += (int) $pdo->query("SELECT COUNT(*) FROM {reports} WHERE status = 'open'")->fetchColumn();
        $n += (int) $pdo->query('SELECT COUNT(*) FROM {guestbook} WHERE approved = 0')->fetchColumn();
        $n += (int) $pdo->query("SELECT COUNT(*) FROM {feedback_posts} WHERE status = 'open'")->fetchColumn();
        // v6.7: Ausgeblendete Forum-Beiträge/-Themen zählen auch als offen.
        $n += (int) $pdo->query("SELECT COUNT(*) FROM {forum_posts} WHERE status = 'hidden'")->fetchColumn();
        $n += (int) $pdo->query("SELECT COUNT(*) FROM {forum_topics} WHERE status = 'hidden'")->fetchColumn();
        // v7.3: Wartende APKs zählen auch als offen.
        try { $n += (int) $pdo->query("SELECT COUNT(*) FROM {apks} WHERE status = 'waiting'")->fetchColumn(); } catch (Throwable $ex) {}
        // v7.3: Wartende Mitglieder-Quizze zählen auch als offen.
        try { $n += (int) $pdo->query("SELECT COUNT(*) FROM {member_quizzes} WHERE status = 'wartet'")->fetchColumn(); } catch (Throwable $ex) {}
    } catch (Throwable $ex) {
    }
    return $n;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $kind = (string) ($_POST['kind'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if ($kind === 'meldung') {
        if ($action === 'geprueft') {
            $pdo->prepare("UPDATE {reports} SET status = 'reviewed' WHERE id = :id")->execute([':id' => $id]);
            $msg = 'Meldung als geprüft markiert.';
            auditLog('moderation', 'Meldung #' . $id . ' als geprüft markiert.');
        } elseif ($action === 'ablehnen') {
            $pdo->prepare("UPDATE {reports} SET status = 'dismissed' WHERE id = :id")->execute([':id' => $id]);
            $msg = 'Meldung abgelehnt.';
            auditLog('moderation', 'Meldung #' . $id . ' abgelehnt.');
        } elseif ($action === 'loeschen') {
            $pdo->prepare('DELETE FROM {reports} WHERE id = :id')->execute([':id' => $id]);
            $msg = 'Meldung gelöscht.';
            auditLog('moderation', 'Meldung #' . $id . ' gelöscht.');
        }
    } elseif ($kind === 'chat_nachricht') {
        // v8.1.0: Gemeldete Chat-Nachricht (neues Chat-System,
        // chat_messages für Raum + privat) — Löschen markiert die
        // Nachricht als gelöscht und schließt die Meldung als geprüft;
        // Freigeben lässt die Nachricht stehen, Meldung geprüft.
        // Zusätzlich gibt es die chat_reports-Queue im Chat-Räume-Panel.
        $stmt = $pdo->prepare("SELECT target_kind, target_id FROM {reports} WHERE id = :id AND target_type = 'chat_nachricht' LIMIT 1");
        $stmt->execute([':id' => $id]);
        $rep = $stmt->fetch();
        if ($rep === false) {
            $msg = 'Meldung nicht gefunden.';
        } elseif ($action === 'loeschen') {
            $kind2 = (string) ($rep['target_kind'] ?? '');
            try { $pdo->prepare('UPDATE {chat_messages} SET is_deleted = 1 WHERE id = :tid')->execute([':tid' => (int) $rep['target_id']]); } catch (Throwable $ex) {}
            try { $pdo->prepare("UPDATE {chat_reports} SET status = 'reviewed' WHERE message_id = :tid AND status = 'open'")->execute([':tid' => (int) $rep['target_id']]); } catch (Throwable $ex) {}
            $pdo->prepare("UPDATE {reports} SET status = 'reviewed' WHERE id = :id")->execute([':id' => $id]);
            $msg = 'Gemeldete Chat-Nachricht gelöscht, Meldung als geprüft markiert.';
            auditLog('moderation', 'Gemeldete Chat-Nachricht #' . (int) $rep['target_id'] . ' (' . $kind2 . ') gelöscht, Meldung #' . $id . ' geprüft.');
        } elseif ($action === 'freigeben') {
            $pdo->prepare("UPDATE {reports} SET status = 'reviewed' WHERE id = :id")->execute([':id' => $id]);
            $msg = 'Meldung als geprüft markiert — die Nachricht bleibt sichtbar, die Sperre ist aufgehoben.';
            auditLog('moderation', 'Gemeldete Chat-Nachricht #' . (int) $rep['target_id'] . ' freigegeben, Meldung #' . $id . ' geprüft.');
        }
    } elseif ($kind === 'wall') {
        if ($action === 'verstecken') {
            $pdo->prepare("UPDATE {wall_posts} SET status = 'hidden' WHERE id = :id")->execute([':id' => $id]);
            $msg = 'Wall-Beitrag ausgeblendet.';
            auditLog('moderation', 'Wall-Beitrag #' . $id . ' ausgeblendet.');
        } elseif ($action === 'einblenden') {
            $pdo->prepare("UPDATE {wall_posts} SET status = 'visible' WHERE id = :id")->execute([':id' => $id]);
            $msg = 'Wall-Beitrag wieder eingeblendet.';
            auditLog('moderation', 'Wall-Beitrag #' . $id . ' wieder eingeblendet.');
        } elseif ($action === 'loeschen') {
            deleteWallPostCompletely($id);
            $msg = 'Wall-Beitrag gelöscht.';
            auditLog('wall_beitrag_geloescht', 'Wall-Beitrag #' . $id . ' gelöscht (Moderations-Queue).');
        }
    } elseif ($kind === 'gaestebuch') {
        if ($action === 'freigeben') {
            $pdo->prepare('UPDATE {guestbook} SET approved = 1 WHERE id = :id')->execute([':id' => $id]);
            $msg = 'Gästebuch-Eintrag freigegeben.';
            auditLog('moderation', 'Gästebuch-Eintrag #' . $id . ' freigegeben.');
        } elseif ($action === 'sperren') {
            $pdo->prepare('UPDATE {guestbook} SET approved = 0 WHERE id = :id')->execute([':id' => $id]);
            $msg = 'Gästebuch-Eintrag gesperrt.';
            auditLog('moderation', 'Gästebuch-Eintrag #' . $id . ' gesperrt.');
        } elseif ($action === 'loeschen') {
            $pdo->prepare('DELETE FROM {guestbook} WHERE id = :id')->execute([':id' => $id]);
            $msg = 'Gästebuch-Eintrag gelöscht.';
            auditLog('gaestebuch_geloescht', 'Gästebuch-Eintrag #' . $id . ' gelöscht (Moderations-Queue).');
        }
    } elseif ($kind === 'forum_post') {
        // v6.7: Forum-Antworten aus der Queue heraus moderieren.
        if ($action === 'verstecken') {
            $pdo->prepare("UPDATE {forum_posts} SET status = 'hidden' WHERE id = :id")->execute([':id' => $id]);
            $post = getForumPost($id);
            if ($post !== null) {
                refreshForumTopicStats((int) $post['topic_id']);
            }
            $msg = 'Forum-Antwort ausgeblendet.';
            auditLog('moderation', 'Forum-Antwort #' . $id . ' ausgeblendet.');
        } elseif ($action === 'einblenden') {
            $pdo->prepare("UPDATE {forum_posts} SET status = 'visible' WHERE id = :id")->execute([':id' => $id]);
            $post = getForumPost($id);
            if ($post !== null) {
                refreshForumTopicStats((int) $post['topic_id']);
            }
            $msg = 'Forum-Antwort wieder eingeblendet.';
            auditLog('moderation', 'Forum-Antwort #' . $id . ' wieder eingeblendet.');
        } elseif ($action === 'loeschen') {
            deleteForumPostCompletely($id);
            $msg = 'Forum-Antwort gelöscht.';
            auditLog('forum_antwort_geloescht', 'Forum-Antwort #' . $id . ' gelöscht (Moderations-Queue).');
        }
    } elseif ($kind === 'forum_thema') {
        // v6.7: Forum-Themen aus der Queue heraus moderieren.
        if ($action === 'verstecken') {
            $pdo->prepare("UPDATE {forum_topics} SET status = 'hidden' WHERE id = :id")->execute([':id' => $id]);
            $msg = 'Forum-Thema ausgeblendet.';
            auditLog('moderation', 'Forum-Thema #' . $id . ' ausgeblendet.');
        } elseif ($action === 'einblenden') {
            $pdo->prepare("UPDATE {forum_topics} SET status = 'open' WHERE id = :id")->execute([':id' => $id]);
            $msg = 'Forum-Thema wieder eingeblendet.';
            auditLog('moderation', 'Forum-Thema #' . $id . ' wieder eingeblendet.');
        } elseif ($action === 'loeschen') {
            deleteForumTopicCompletely($id);
            $msg = 'Forum-Thema gelöscht.';
            auditLog('forum_thema_geloescht', 'Forum-Thema #' . $id . ' gelöscht (Moderations-Queue).');
        }
    } elseif ($kind === 'quiz') {
        // v7.3: Mitglieder-Quiz freigeben/ablehnen (Plugin quiz-editor).
        if ($action === 'freigeben' && function_exists('memberQuizSetStatus')) {
            if (memberQuizSetStatus($id, 'freigegeben')) {
                $msg = 'Quiz #' . $id . ' freigegeben.';
                auditLog('moderation', 'Mitglieder-Quiz #' . $id . ' freigegeben (Moderations-Queue).');
            } else {
                $msg = 'Quiz konnte nicht freigegeben werden.';
            }
        } elseif ($action === 'ablehnen' && function_exists('memberQuizSetStatus')) {
            if (memberQuizSetStatus($id, 'abgelehnt')) {
                $msg = 'Quiz #' . $id . ' abgelehnt.';
                auditLog('moderation', 'Mitglieder-Quiz #' . $id . ' abgelehnt (Moderations-Queue).');
            } else {
                $msg = 'Quiz konnte nicht abgelehnt werden.';
            }
        }
    } elseif ($kind === 'apk') {
        // v7.3: APK freigeben/ablehnen/löschen (Moderations-Queue, Typ apk).
        $apk = apkGet($id);
        if ($apk === null) {
            $msg = 'APK nicht gefunden.';
        } elseif ($action === 'freigeben') {
            apkSetStatus($id, 'approved');
            $msg = 'APK „' . (string) $apk['name'] . '" freigegeben.';
            auditLog('apk_freigegeben', 'APK „' . (string) $apk['name'] . '" (ID ' . $id . ') freigegeben (Moderations-Queue).');
        } elseif ($action === 'ablehnen') {
            apkSetStatus($id, 'rejected');
            $msg = 'APK „' . (string) $apk['name'] . '" abgelehnt.';
            auditLog('apk_abgelehnt', 'APK „' . (string) $apk['name'] . '" (ID ' . $id . ') abgelehnt (Moderations-Queue).');
        } elseif ($action === 'loeschen') {
            apkDelete($id);
            $msg = 'APK „' . (string) $apk['name'] . '" gelöscht.';
            auditLog('apk_geloescht', 'APK „' . (string) $apk['name'] . '" (ID ' . $id . ') gelöscht (Moderations-Queue).');
        }
    } elseif ($kind === 'feedback') {
        if (in_array($action, ['open', 'in_progress', 'done', 'declined'], true)) {
            $pdo->prepare('UPDATE {feedback_posts} SET status = :st WHERE id = :id')->execute([':st' => $action, ':id' => $id]);
            $msg = 'Feedback-Status gesetzt: ' . feedbackStatusLabel($action) . '.';
            auditLog('feedback_status', 'Feedback #' . $id . ' Status → ' . feedbackStatusLabel($action) . ' (Moderations-Queue).');
        } elseif ($action === 'loeschen') {
            $pdo->prepare('DELETE FROM {feedback_likes} WHERE feedback_id = :id')->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM {feedback_posts} WHERE id = :id')->execute([':id' => $id]);
            $msg = 'Feedback gelöscht.';
            auditLog('feedback_geloescht', 'Feedback #' . $id . ' gelöscht (Moderations-Queue).');
        }
    }
}

$typ = (string) ($_GET['typ'] ?? 'alle');
if (!in_array($typ, ['alle', 'meldung', 'wall', 'gaestebuch', 'feedback', 'forum', 'apk', 'quiz'], true)) {
    $typ = 'alle';
}
$status = (string) ($_GET['status'] ?? 'offen');
if (!in_array($status, ['offen', 'erledigt', 'alle'], true)) {
    $status = 'offen';
}
$openCount = moderationOpenCount($pdo);

// v6.8: Meldungen nach Typ — Tabs mit Zählern (Mitglieder, Beiträge,
// Gruppen, Private Nachrichten, Bearbeitet) + Filter Erledigt/Offen/Alle.
// Tab-Zuordnung: Mitglieder = Profil-Meldungen; Beiträge = Wall, Gästebuch,
// Feedback, AMA-Frage, Forum-Thema/-Antwort; Gruppen = gruppe;
// Private Nachrichten = nachricht; Bearbeitet = Status reviewed/dismissed.
$tab = (string) ($_GET['tab'] ?? 'alle');
if (!in_array($tab, ['alle', 'mitglieder', 'beitraege', 'gruppen', 'nachrichten', 'chat', 'bearbeitet'], true)) {
    $tab = 'alle';
}
$tabTypes = [
    'mitglieder' => ['profil'],
    'beitraege' => ['wall', 'gaestebuch', 'feedback', 'frage', 'forum_thema', 'forum_antwort'],
    'gruppen' => ['gruppe'],
    'nachrichten' => ['nachricht'],
    'chat' => ['chat_nachricht'], // v7.0: gemeldete Chat-Nachrichten
];
$tabCounts = [];
try {
    $tabCounts['alle'] = (int) $pdo->query("SELECT COUNT(*) FROM {reports} WHERE status = 'open'")->fetchColumn();
    foreach ($tabTypes as $tKey => $tList) {
        $in = implode(',', array_map(static fn(string $t): string => "'" . $t . "'", $tList));
        $tabCounts[$tKey] = (int) $pdo->query("SELECT COUNT(*) FROM {reports} WHERE status = 'open' AND target_type IN (" . $in . ")")->fetchColumn();
    }
    $tabCounts['bearbeitet'] = (int) $pdo->query("SELECT COUNT(*) FROM {reports} WHERE status <> 'open'")->fetchColumn();
} catch (Throwable $ex) {
    $tabCounts = ['alle' => 0, 'mitglieder' => 0, 'beitraege' => 0, 'gruppen' => 0, 'nachrichten' => 0, 'chat' => 0, 'bearbeitet' => 0];
}

// --- Daten je Typ (neueste zuerst, je max. 30) ---
$reports = [];
if ($typ === 'alle' || $typ === 'meldung') {
    $rWhere = ['1 = 1'];
    $rParams = [];
    if ($tab === 'bearbeitet') {
        $rWhere[] = "r.status <> 'open'";
    } elseif (isset($tabTypes[$tab])) {
        $rWhere[] = 'r.target_type IN (' . implode(',', array_fill(0, count($tabTypes[$tab]), '?')) . ')';
        $rParams = $tabTypes[$tab];
    }
    if ($status === 'offen') {
        $rWhere[] = "r.status = 'open'";
    } elseif ($status === 'erledigt') {
        $rWhere[] = "r.status <> 'open'";
    }
    $stmt = $pdo->prepare('SELECT r.*, m.username AS reporter_name, m.display_name AS reporter_display FROM {reports} r LEFT JOIN {members} m ON m.id = r.reporter_id WHERE ' . implode(' AND ', $rWhere) . ' ORDER BY r.created_at DESC, r.id DESC LIMIT 30');
    $stmt->execute($rParams);
    $reports = $stmt->fetchAll();
}
$wallPosts = [];
if ($typ === 'alle' || $typ === 'wall') {
    $sql = "SELECT p.*, m.username, m.display_name, m.id AS member_id FROM {wall_posts} p JOIN {members} m ON m.id = p.member_id"
        . ($status === 'offen' ? " WHERE p.status = 'hidden'" : '')
        . ' ORDER BY p.created_at DESC, p.id DESC LIMIT 30';
    $wallPosts = $pdo->query($sql)->fetchAll();
}
$guestbook = [];
if ($typ === 'alle' || $typ === 'gaestebuch') {
    $sql = 'SELECT * FROM {guestbook}' . ($status === 'offen' ? ' WHERE approved = 0' : '') . ' ORDER BY created_at DESC, id DESC LIMIT 30';
    $guestbook = $pdo->query($sql)->fetchAll();
}
$feedback = [];
if ($typ === 'alle' || $typ === 'feedback') {
    $sql = 'SELECT f.*, m.username, m.display_name, m.id AS member_id FROM {feedback_posts} f JOIN {members} m ON m.id = f.member_id'
        . ($status === 'offen' ? " WHERE f.status = 'open'" : '')
        . ' ORDER BY f.created_at DESC, f.id DESC LIMIT 30';
    $feedback = $pdo->query($sql)->fetchAll();
}

// v7.3: Wartende Mitglieder-Quizze (Moderations-Queue, Typ quiz).
$quizzesWaiting = [];
if ($typ === 'alle' || $typ === 'quiz') {
    try {
        $quizzesWaiting = $pdo->query("SELECT q.*, m.username, m.display_name FROM {member_quizzes} q JOIN {members} m ON m.id = q.member_id WHERE q.status = 'wartet' ORDER BY q.created_at ASC, q.id ASC LIMIT 30")->fetchAll();
    } catch (Throwable $ex) {
        $quizzesWaiting = [];
    }
}

$apksWaiting = [];
if ($typ === 'alle' || $typ === 'apk') {
    try {
        $apksWaiting = apkListWaiting();
        if ($status !== 'offen') {
            $apksWaiting = apkListAll();
        }
    } catch (Throwable $ex) {
        $apksWaiting = [];
    }
}

$forumPosts = [];
$forumTopics = [];
if ($typ === 'alle' || $typ === 'forum') {
    $sql = "SELECT p.*, m.username, m.display_name, m.id AS member_id, t.title AS topic_title FROM {forum_posts} p JOIN {members} m ON m.id = p.member_id JOIN {forum_topics} t ON t.id = p.topic_id"
        . ($status === 'offen' ? " WHERE p.status = 'hidden'" : '')
        . ' ORDER BY p.created_at DESC, p.id DESC LIMIT 30';
    $forumPosts = $pdo->query($sql)->fetchAll();
    $sql = "SELECT t.*, m.username, m.display_name, m.id AS member_id FROM {forum_topics} t JOIN {members} m ON m.id = t.member_id"
        . ($status === 'offen' ? " WHERE t.status = 'hidden'" : '')
        . ' ORDER BY t.created_at DESC, t.id DESC LIMIT 30';
    $forumTopics = $pdo->query($sql)->fetchAll();
}

admin_page_start('Moderation (' . $openCount . ' offen)', 'moderation', [
    'subtitle' => 'Zentrale Queue: Meldungen nach Typ (Tabs mit Zählern), ausgeblendete Wall-Beiträge, wartende Gästebuch-Einträge, offenes Feedback und ausgeblendete Forum-Beiträge/-Themen — alles an einer Stelle. Alle Aktionen landen im Mod-Log.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<p>
  <?php foreach (['alle' => 'Alle Meldungen', 'mitglieder' => 'Mitglieder', 'beitraege' => 'Beiträge', 'gruppen' => 'Gruppen', 'nachrichten' => 'Private Nachrichten', 'chat' => 'Chat-Nachrichten', 'bearbeitet' => 'Bearbeitet'] as $tKey => $tLabel): ?>
    <a class="btn btn-small<?php echo $tab === $tKey ? '' : ' btn-ghost'; ?>" href="moderation.php?typ=meldung&amp;tab=<?php echo $tKey; ?>&amp;status=<?php echo e($status); ?>"><?php echo e($tLabel); ?> (<?php echo (int) ($tabCounts[$tKey] ?? 0); ?>)</a>
  <?php endforeach; ?>
  <a class="btn btn-small btn-ghost" href="modlog.php">Mod-Log →</a>
</p>
<form method="get" action="moderation.php" class="filter-bar">
  <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
  <select name="typ" aria-label="Nach Bereich filtern">
    <option value="alle"<?php echo $typ === 'alle' ? ' selected' : ''; ?>>Alle Bereiche</option>
    <option value="meldung"<?php echo $typ === 'meldung' ? ' selected' : ''; ?>>Nur Meldungen</option>
    <option value="wall"<?php echo $typ === 'wall' ? ' selected' : ''; ?>>Wall-Beiträge</option>
    <option value="gaestebuch"<?php echo $typ === 'gaestebuch' ? ' selected' : ''; ?>>Gästebuch</option>
    <option value="feedback"<?php echo $typ === 'feedback' ? ' selected' : ''; ?>>Feedback</option>
    <option value="forum"<?php echo $typ === 'forum' ? ' selected' : ''; ?>>Forum</option>
    <option value="apk"<?php echo $typ === 'apk' ? ' selected' : ''; ?>>APK-Downloads</option>
      <option value="quiz"<?php echo $typ === 'quiz' ? ' selected' : ''; ?>>Mitglieder-Quizze</option>
  </select>
  <select name="status" aria-label="Nach Status filtern">
    <option value="offen"<?php echo $status === 'offen' ? ' selected' : ''; ?>>Nur offene</option>
    <option value="erledigt"<?php echo $status === 'erledigt' ? ' selected' : ''; ?>>Nur erledigte</option>
    <option value="alle"<?php echo $status === 'alle' ? ' selected' : ''; ?>>Offene + erledigte</option>
  </select>
  <button class="btn btn-small" type="submit">Filtern</button>
</form>

<?php if ($typ === 'alle' || $typ === 'meldung'): ?>
<h2>Meldungen (<?php echo count($reports); ?>)</h2>
<?php if ($reports === []): ?><p class="muted">Keine Meldungen.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Datum</th><th>Melder</th><th>Ziel</th><th>Grund</th><th>Status</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($reports as $r): ?>
<tr>
  <td><?php echo e(formatDate($r['created_at'])); ?></td>
  <td><?php echo e((string) ($r['reporter_display'] ?? '—')); ?></td>
  <td><?php echo e(match ((string) $r['target_type']) { 'profil' => 'Profil', 'gaestebuch' => 'Gästebuch', 'wall' => 'Wall-Beitrag', 'feedback' => 'Feedback', 'frage' => 'AMA-Frage', 'clip' => 'Clip', 'forum_thema' => 'Forum-Thema', 'forum_antwort' => 'Forum-Antwort', 'gruppe' => 'Gruppe/Squad', 'nachricht' => 'Private Nachricht', 'chat_nachricht' => 'Chat-Nachricht (' . (in_array((string) ($r['target_kind'] ?? ''), ['group', 'room'], true) ? 'Raum' : 'privat') . ')', default => (string) $r['target_type'] }); ?> #<?php echo (int) $r['target_id']; ?><?php if ((string) $r['target_type'] === 'chat_nachricht'): $chatMsg = function_exists('chatReportedMessageText') ? chatReportedMessageText((string) ($r['target_kind'] ?? 'private'), (int) $r['target_id']) : []; if ($chatMsg !== []): ?><br><span class="muted small">„<?php echo e(mb_strlen((string) ($chatMsg['message'] ?? $chatMsg['body'] ?? '')) > 120 ? mb_substr((string) ($chatMsg['message'] ?? $chatMsg['body'] ?? ''), 0, 117) . '…' : (string) ($chatMsg['message'] ?? $chatMsg['body'] ?? '')); ?>“ — von <?php echo e((string) ($chatMsg['sender_display'] ?? '')); ?></span><?php endif; endif; ?></td>
  <td><?php echo e($r['reason']); ?></td>
  <td><?php echo $r['status'] === 'open' ? admin_badge('Offen', 'warn') : ($r['status'] === 'reviewed' ? admin_badge('Geprüft', 'ok') : admin_badge('Abgelehnt', 'muted')); ?></td>
  <td>
    <?php if ($r['status'] === 'open'): ?>
    <?php if ((string) $r['target_type'] === 'chat_nachricht'): ?>
    <form method="post" action="moderation.php?typ=meldung&amp;status=<?php echo e($status); ?>" class="inline-form" data-confirm="Gemeldete Chat-Nachricht wirklich löschen?">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="chat_nachricht"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Nachricht löschen</button>
    </form>
    <form method="post" action="moderation.php?typ=meldung&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="chat_nachricht"><input type="hidden" name="action" value="freigeben"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small" type="submit">Freigeben (Sperre aufheben)</button>
    </form>
    <?php endif; ?>
    <form method="post" action="moderation.php?typ=meldung&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="meldung"><input type="hidden" name="action" value="geprueft"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small" type="submit">Geprüft</button>
    </form>
    <form method="post" action="moderation.php?typ=meldung&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="meldung"><input type="hidden" name="action" value="ablehnen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-secondary" type="submit">Ablehnen</button>
    </form>
    <?php endif; ?>
    <form method="post" action="moderation.php?typ=meldung&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="meldung"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php endif; ?>

<?php if ($typ === 'alle' || $typ === 'wall'): ?>
<h2>Wall-Beiträge (<?php echo count($wallPosts); ?>)</h2>
<?php if ($wallPosts === []): ?><p class="muted">Keine Wall-Beiträge in dieser Auswahl.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Datum</th><th>Mitglied</th><th>Beitrag</th><th>Status</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($wallPosts as $w): ?>
<tr>
  <td><?php echo e(formatDate($w['created_at'])); ?></td>
  <td><?php echo e((string) $w['display_name']); ?> <span class="muted small">@<?php echo e((string) $w['username']); ?></span><br><a class="btn btn-small btn-ghost" href="mitglied-bearbeiten.php?id=<?php echo (int) $w['member_id']; ?>">Mitglied sperren →</a></td>
  <td><?php echo e(mb_strlen((string) $w['content']) > 120 ? mb_substr((string) $w['content'], 0, 117) . '…' : (string) $w['content']); ?></td>
  <td><?php echo $w['status'] === 'visible' ? admin_badge('Sichtbar', 'ok') : admin_badge('Ausgeblendet', 'warn'); ?></td>
  <td>
    <?php if ($w['status'] === 'hidden'): ?>
    <form method="post" action="moderation.php?typ=wall&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="wall"><input type="hidden" name="action" value="einblenden"><input type="hidden" name="id" value="<?php echo (int) $w['id']; ?>">
      <button class="btn btn-small" type="submit">Freigeben</button>
    </form>
    <?php else: ?>
    <form method="post" action="moderation.php?typ=wall&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="wall"><input type="hidden" name="action" value="verstecken"><input type="hidden" name="id" value="<?php echo (int) $w['id']; ?>">
      <button class="btn btn-small btn-secondary" type="submit">Ausblenden</button>
    </form>
    <?php endif; ?>
    <form method="post" action="moderation.php?typ=wall&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="wall"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $w['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php endif; ?>

<?php if ($typ === 'alle' || $typ === 'gaestebuch'): ?>
<h2>Gästebuch (<?php echo count($guestbook); ?>)</h2>
<?php if ($guestbook === []): ?><p class="muted">Keine Gästebuch-Einträge in dieser Auswahl.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Datum</th><th>Name</th><th>Nachricht</th><th>Status</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($guestbook as $g): ?>
<tr>
  <td><?php echo e(formatDate($g['created_at'])); ?></td>
  <td><?php echo e($g['name']); ?><?php if (!empty($g['member_id'])): ?><br><a class="btn btn-small btn-ghost" href="mitglied-bearbeiten.php?id=<?php echo (int) $g['member_id']; ?>">Mitglied sperren →</a><?php endif; ?></td>
  <td><?php echo e(mb_strlen((string) $g['message']) > 120 ? mb_substr((string) $g['message'], 0, 117) . '…' : (string) $g['message']); ?></td>
  <td><?php echo $g['approved'] ? admin_badge('Freigegeben', 'ok') : admin_badge('Ausstehend', 'warn'); ?></td>
  <td>
    <?php if (!$g['approved']): ?>
    <form method="post" action="moderation.php?typ=gaestebuch&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="gaestebuch"><input type="hidden" name="action" value="freigeben"><input type="hidden" name="id" value="<?php echo (int) $g['id']; ?>">
      <button class="btn btn-small" type="submit">Freigeben</button>
    </form>
    <?php else: ?>
    <form method="post" action="moderation.php?typ=gaestebuch&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="gaestebuch"><input type="hidden" name="action" value="sperren"><input type="hidden" name="id" value="<?php echo (int) $g['id']; ?>">
      <button class="btn btn-small btn-secondary" type="submit">Sperren</button>
    </form>
    <?php endif; ?>
    <form method="post" action="moderation.php?typ=gaestebuch&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="gaestebuch"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $g['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php endif; ?>

<?php if ($typ === 'alle' || $typ === 'feedback'): ?>
<h2>Feedback (<?php echo count($feedback); ?>)</h2>
<?php if ($feedback === []): ?><p class="muted">Keine Feedback-Einträge in dieser Auswahl.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Datum</th><th>Mitglied</th><th>Titel</th><th>Status</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($feedback as $f): ?>
<tr>
  <td><?php echo e(formatDate($f['created_at'])); ?></td>
  <td><?php echo e((string) $f['display_name']); ?> <span class="muted small">@<?php echo e((string) $f['username']); ?></span><br><a class="btn btn-small btn-ghost" href="mitglied-bearbeiten.php?id=<?php echo (int) $f['member_id']; ?>">Mitglied sperren →</a></td>
  <td><?php echo e($f['title']); ?></td>
  <td><?php echo admin_badge(feedbackStatusLabel((string) $f['status']), (string) $f['status'] === 'open' ? 'warn' : 'ok'); ?></td>
  <td>
    <form method="post" action="moderation.php?typ=feedback&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="feedback"><input type="hidden" name="id" value="<?php echo (int) $f['id']; ?>">
      <select name="action" aria-label="Status setzen">
        <?php foreach (['open' => 'Offen', 'in_progress' => 'In Arbeit', 'done' => 'Umgesetzt', 'declined' => 'Abgelehnt'] as $s => $label): ?>
          <option value="<?php echo $s; ?>"<?php echo $f['status'] === $s ? ' selected' : ''; ?>><?php echo $label; ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-small" type="submit">Status setzen</button>
    </form>
    <form method="post" action="moderation.php?typ=feedback&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="feedback"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $f['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php endif; ?>
<?php if ($typ === 'alle' || $typ === 'forum'): ?>
<h2>Forum-Antworten (<?php echo count($forumPosts); ?>)</h2>
<?php if ($forumPosts === []): ?><p class="muted">Keine Forum-Antworten in dieser Auswahl.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Datum</th><th>Mitglied</th><th>Thema / Antwort</th><th>Status</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($forumPosts as $fp): ?>
<tr>
  <td><?php echo e(formatDate($fp['created_at'])); ?></td>
  <td><?php echo e((string) $fp['display_name']); ?> <span class="muted small">@<?php echo e((string) $fp['username']); ?></span><br><a class="btn btn-small btn-ghost" href="mitglied-bearbeiten.php?id=<?php echo (int) $fp['member_id']; ?>">Mitglied sperren →</a></td>
  <td><strong><?php echo e((string) $fp['topic_title']); ?></strong><br><?php echo e(mb_strlen((string) $fp['content']) > 120 ? mb_substr((string) $fp['content'], 0, 117) . '…' : (string) $fp['content']); ?></td>
  <td><?php echo $fp['status'] === 'visible' ? admin_badge('Sichtbar', 'ok') : admin_badge('Ausgeblendet', 'warn'); ?></td>
  <td>
    <?php if ($fp['status'] === 'hidden'): ?>
    <form method="post" action="moderation.php?typ=forum&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="forum_post"><input type="hidden" name="action" value="einblenden"><input type="hidden" name="id" value="<?php echo (int) $fp['id']; ?>">
      <button class="btn btn-small" type="submit">Freigeben</button>
    </form>
    <?php else: ?>
    <form method="post" action="moderation.php?typ=forum&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="forum_post"><input type="hidden" name="action" value="verstecken"><input type="hidden" name="id" value="<?php echo (int) $fp['id']; ?>">
      <button class="btn btn-small btn-secondary" type="submit">Ausblenden</button>
    </form>
    <?php endif; ?>
    <form method="post" action="moderation.php?typ=forum&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="forum_post"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $fp['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<h2>Forum-Themen (<?php echo count($forumTopics); ?>)</h2>
<?php if ($forumTopics === []): ?><p class="muted">Keine Forum-Themen in dieser Auswahl.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Datum</th><th>Mitglied</th><th>Thema</th><th>Status</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($forumTopics as $ft): ?>
<tr>
  <td><?php echo e(formatDate($ft['created_at'])); ?></td>
  <td><?php echo e((string) $ft['display_name']); ?> <span class="muted small">@<?php echo e((string) $ft['username']); ?></span><br><a class="btn btn-small btn-ghost" href="mitglied-bearbeiten.php?id=<?php echo (int) $ft['member_id']; ?>">Mitglied sperren →</a></td>
  <td><a href="../forum-thema.php?id=<?php echo (int) $ft['id']; ?>" target="_blank" rel="noopener"><?php echo e((string) $ft['title']); ?> ↗</a></td>
  <td><?php echo $ft['status'] === 'hidden' ? admin_badge('Ausgeblendet', 'warn') : admin_badge((string) $ft['status'], 'ok'); ?></td>
  <td>
    <?php if ($ft['status'] === 'hidden'): ?>
    <form method="post" action="moderation.php?typ=forum&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="forum_thema"><input type="hidden" name="action" value="einblenden"><input type="hidden" name="id" value="<?php echo (int) $ft['id']; ?>">
      <button class="btn btn-small" type="submit">Freigeben</button>
    </form>
    <?php else: ?>
    <form method="post" action="moderation.php?typ=forum&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="forum_thema"><input type="hidden" name="action" value="verstecken"><input type="hidden" name="id" value="<?php echo (int) $ft['id']; ?>">
      <button class="btn btn-small btn-secondary" type="submit">Ausblenden</button>
    </form>
    <?php endif; ?>
    <form method="post" action="moderation.php?typ=forum&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="forum_thema"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $ft['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php endif; ?>

<?php if ($typ === 'alle' || $typ === 'quiz'): ?>
<h2>Mitglieder-Quizze — wartet auf Freigabe (<?php echo count($quizzesWaiting); ?>)</h2>
<?php if ($quizzesWaiting === []): ?><p class="muted">Keine Quizze in dieser Auswahl.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Datum</th><th>Mitglied</th><th>Quiz</th><th>Fragen</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($quizzesWaiting as $q): ?>
<tr>
  <td><?php echo e(formatDate((string) $q['created_at'])); ?></td>
  <td><?php echo e((string) $q['display_name']); ?> <span class="muted small">@<?php echo e((string) $q['username']); ?></span></td>
  <td><strong><?php echo e((string) $q['title']); ?></strong></td>
  <td><?php echo function_exists('memberQuizQuestions') ? count(memberQuizQuestions((int) $q['id'])) : '–'; ?></td>
  <td>
    <form method="post" action="moderation.php?typ=quiz&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="quiz"><input type="hidden" name="action" value="freigeben"><input type="hidden" name="id" value="<?php echo (int) $q['id']; ?>">
      <button class="btn btn-small" type="submit">Freigeben</button>
    </form>
    <form method="post" action="moderation.php?typ=quiz&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="quiz"><input type="hidden" name="action" value="ablehnen"><input type="hidden" name="id" value="<?php echo (int) $q['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Ablehnen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php endif; ?>

<?php if ($typ === 'alle' || $typ === 'apk'): ?>
<h2>APK-Downloads — wartet auf Freigabe (<?php echo count($apksWaiting); ?>)</h2>
<?php if ($apksWaiting === []): ?><p class="muted">Keine APKs in dieser Auswahl.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Datum</th><th>Mitglied</th><th>APK</th><th>Größe</th><th>Status</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($apksWaiting as $a): ?>
<tr>
  <td><?php echo e(formatDate($a['created_at'])); ?></td>
  <td><?php echo e((string) $a['display_name']); ?> <span class="muted small">@<?php echo e((string) $a['username']); ?></span></td>
  <td><strong><?php echo e((string) $a['name']); ?></strong> v<?php echo e((string) $a['version']); ?><br><span class="muted small"><?php echo e(mb_strlen((string) $a['description']) > 100 ? mb_substr((string) $a['description'], 0, 97) . '…' : (string) $a['description']); ?></span></td>
  <td><?php echo apkFormatSize((int) $a['file_size']); ?></td>
  <td><?php echo (string) $a['status'] === 'approved' ? admin_badge('Freigegeben', 'ok') : ((string) $a['status'] === 'waiting' ? admin_badge('Wartet', 'warn') : admin_badge('Abgelehnt', 'muted')); ?></td>
  <td>
    <?php if ((string) $a['status'] !== 'approved'): ?>
    <form method="post" action="moderation.php?typ=apk&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="apk"><input type="hidden" name="action" value="freigeben"><input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
      <button class="btn btn-small" type="submit">Freigeben</button>
    </form>
    <?php endif; ?>
    <?php if ((string) $a['status'] === 'waiting'): ?>
    <form method="post" action="moderation.php?typ=apk&amp;status=<?php echo e($status); ?>" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="apk"><input type="hidden" name="action" value="ablehnen"><input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
      <button class="btn btn-small btn-ghost" type="submit">Ablehnen</button>
    </form>
    <?php endif; ?>
    <form method="post" action="moderation.php?typ=apk&amp;status=<?php echo e($status); ?>" class="inline-form" data-confirm="APK wirklich löschen?">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="kind" value="apk"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php endif; ?>
<?php admin_page_end(); ?>
