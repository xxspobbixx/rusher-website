<?php
declare(strict_types=1);
// v10.3.0: Wall-Umfragen direkt im Wall-Beitrag.
// Erstellen im Composer (Frage, 2–10 Antworten, Laufzeit, Mehrfachauswahl,
// Ergebnis-Sichtbarkeit), Abstimmen/Stimme ändern bis zum Ende, Ergebnisse
// mit Prozentbalken, Beenden durch Autor/Moderator oder automatisch nach
// Ablauf. Sichtbarkeit folgt dem Wall-Beitrag (Zielgruppe + Privatsphäre).

function wallPollTablesExist(): bool
{
    static $exists = null;
    if ($exists !== null) return $exists;
    try {
        $st = getPDO()->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('wall_polls','wall_poll_options','wall_poll_votes')");
        $st->execute();
        $exists = (int) $st->fetchColumn() >= 3;
    } catch (Throwable $ex) { $exists = false; }
    return $exists;
}

/** Composer-Eingaben prüfen. Rückgabe: ['ok'=>bool,'error'=>string,'question','options','allow_multiple','show_results','ends_at'] */
function wallPollValidateInput(array $post, ?string $publishAt = null): array
{
    $question = trim((string) ($post['poll_question'] ?? ''));
    if ($question === '') return ['ok' => true, 'none' => true];
    $options = [];
    foreach ((array) ($post['poll_options'] ?? []) as $opt) {
        $opt = trim((string) $opt);
        if ($opt !== '' && !in_array(mb_strtolower($opt), array_map('mb_strtolower', $options), true)) {
            $options[] = mb_substr($opt, 0, 80);
        }
    }
    if (mb_strlen($question) > 255 || count($options) < 2 || count($options) > 10) {
        return ['ok' => false, 'error' => t('poll.error_options')];
    }
    if (function_exists('wordfilterCheck')) {
        foreach (array_merge([$question], $options) as $txt) {
            if (wordfilterCheck($txt) !== '') return ['ok' => false, 'error' => 'Deine Umfrage enthält ein gesperrtes Wort („' . wordfilterCheck($txt) . '“) — bitte anders formulieren.'];
        }
    }
    if (function_exists('linkExtractUrls') && linkExtractUrls($question) !== []) {
        return ['ok' => false, 'error' => 'In der Umfrage-Frage sind keine Links erlaubt.'];
    }
    $durations = ['1h' => 3600, '1d' => 86400, '3d' => 259200, '7d' => 604800, 'never' => 0];
    $dur = (string) ($post['poll_duration'] ?? '1d');
    if (!isset($durations[$dur])) $dur = '1d';
    $base = $publishAt !== null ? strtotime($publishAt) : time();
    $endsAt = $durations[$dur] > 0 ? date('Y-m-d H:i:s', $base + $durations[$dur]) : null;
    $show = (string) ($post['poll_show_results'] ?? 'always');
    if (!in_array($show, ['always', 'after_vote', 'after_end'], true)) $show = 'always';
    return [
        'ok' => true, 'none' => false,
        'question' => $question, 'options' => $options,
        'allow_multiple' => !empty($post['poll_multiple']) ? 1 : 0,
        'show_results' => $show, 'ends_at' => $endsAt,
    ];
}

function wallPollCreate(int $postId, array $poll): bool
{
    if (!wallPollTablesExist() || !empty($poll['none'])) return false;
    try {
        $pdo = getPDO();
        $pdo->prepare('INSERT INTO {wall_polls} (post_id, question, allow_multiple, show_results, ends_at) VALUES (:p,:q,:m,:s,:e)')
            ->execute([':p' => $postId, ':q' => $poll['question'], ':m' => $poll['allow_multiple'], ':s' => $poll['show_results'], ':e' => $poll['ends_at']]);
        $pollId = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO {wall_poll_options} (poll_id, label, sort_order) VALUES (:p,:l,:s)');
        foreach ($poll['options'] as $i => $label) $ins->execute([':p' => $pollId, ':l' => $label, ':s' => $i]);
        return true;
    } catch (Throwable $ex) { return false; }
}

/** Umfrage eines Beitrags inkl. Optionen/Stimmen/eigener Stimme (oder null). */
function wallPollForPost(int $postId, int $viewerId): ?array
{
    if (!wallPollTablesExist()) return null;
    try {
        $pdo = getPDO();
        $st = $pdo->prepare('SELECT * FROM {wall_polls} WHERE post_id = :p LIMIT 1');
        $st->execute([':p' => $postId]);
        $poll = $st->fetch();
        if ($poll === false) return null;
        wallPollMaybeExpire($poll);
        $st = $pdo->prepare('SELECT o.id, o.label, COUNT(v.member_id) AS votes FROM {wall_poll_options} o LEFT JOIN {wall_poll_votes} v ON v.option_id = o.id WHERE o.poll_id = :p GROUP BY o.id, o.label, o.sort_order ORDER BY o.sort_order, o.id');
        $st->execute([':p' => (int) $poll['id']]);
        $poll['options'] = $st->fetchAll();
        $st = $pdo->prepare('SELECT option_id FROM {wall_poll_votes} WHERE poll_id = :p AND member_id = :m');
        $st->execute([':p' => (int) $poll['id'], ':m' => $viewerId]);
        $poll['my_votes'] = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        $st = $pdo->prepare('SELECT COUNT(DISTINCT member_id) FROM {wall_poll_votes} WHERE poll_id = :p');
        $st->execute([':p' => (int) $poll['id']]);
        $poll['voters'] = (int) $st->fetchColumn();
        $poll['total_votes'] = array_sum(array_map(static fn($o) => (int) $o['votes'], $poll['options']));
        $poll['is_ended'] = !empty($poll['ended_at']) || (!empty($poll['ends_at']) && strtotime((string) $poll['ends_at']) <= time());
        return $poll;
    } catch (Throwable $ex) { return null; }
}

/** Ablauf erreicht: einmalig beenden + Autor/Wähler benachrichtigen. */
function wallPollMaybeExpire(array &$poll): void
{
    if (!empty($poll['ended_at']) || empty($poll['ends_at']) || strtotime((string) $poll['ends_at']) > time()) return;
    try {
        $pdo = getPDO();
        $up = $pdo->prepare('UPDATE {wall_polls} SET ended_at = NOW() WHERE id = :id AND ended_at IS NULL');
        $up->execute([':id' => (int) $poll['id']]);
        if ($up->rowCount() === 1) {
            $poll['ended_at'] = date('Y-m-d H:i:s');
            wallPollNotifyEnded($poll);
        }
    } catch (Throwable $ex) {}
}

function wallPollNotifyEnded(array $poll): void
{
    if (!function_exists('notifyMember')) return;
    try {
        $pdo = getPDO();
        $st = $pdo->prepare('SELECT member_id FROM {wall_posts} WHERE id = :p LIMIT 1');
        $st->execute([':p' => (int) $poll['post_id']]);
        $authorId = (int) $st->fetchColumn();
        $msg = t('poll.notify_ended', ['question' => mb_substr((string) $poll['question'], 0, 80)]);
        $link = 'wall.php?id=' . (int) $poll['post_id'];
        if ($authorId > 0) notifyMember($authorId, 'poll', $authorId, (int) $poll['post_id'], $msg, $link, true);
        $st = $pdo->prepare('SELECT DISTINCT member_id FROM {wall_poll_votes} WHERE poll_id = :p AND member_id <> :a LIMIT 200');
        $st->execute([':p' => (int) $poll['id'], ':a' => $authorId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $voterId) {
            notifyMember((int) $voterId, 'poll', $authorId > 0 ? $authorId : null, (int) $poll['post_id'], $msg, $link);
        }
    } catch (Throwable $ex) {}
}

/** Abstimmen / Stimme ändern. $optionIds aus dem Formular. */
function wallPollVote(array $me, int $postId, array $optionIds): array
{
    if (!wallPollTablesExist()) return ['ok' => false, 'error' => 'Umfragen sind noch nicht eingerichtet.'];
    $pdo = getPDO();
    $st = $pdo->prepare('SELECT * FROM {wall_posts} WHERE id = :id LIMIT 1');
    $st->execute([':id' => $postId]);
    $post = $st->fetch();
    if ($post === false || !canViewWallPostRow($me, $post)) return ['ok' => false, 'error' => 'Beitrag nicht gefunden.'];
    $poll = wallPollForPost($postId, (int) $me['id']);
    if ($poll === null) return ['ok' => false, 'error' => 'Keine Umfrage gefunden.'];
    if (!empty($poll['is_ended'])) return ['ok' => false, 'error' => t('poll.error_closed')];
    $validIds = array_map(static fn($o) => (int) $o['id'], $poll['options']);
    $chosen = array_values(array_intersect(array_map('intval', $optionIds), $validIds));
    if ($chosen === []) return ['ok' => false, 'error' => t('poll.error_choice')];
    if (empty($poll['allow_multiple'])) $chosen = [$chosen[0]];
    $isFirstVote = $poll['my_votes'] === [];
    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM {wall_poll_votes} WHERE poll_id = :p AND member_id = :m')
            ->execute([':p' => (int) $poll['id'], ':m' => (int) $me['id']]);
        $ins = $pdo->prepare('INSERT INTO {wall_poll_votes} (poll_id, option_id, member_id) VALUES (:p,:o,:m)');
        foreach ($chosen as $oid) $ins->execute([':p' => (int) $poll['id'], ':o' => $oid, ':m' => (int) $me['id']]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Stimme konnte nicht gespeichert werden.'];
    }
    if ($isFirstVote && function_exists('notifyMember')) {
        notifyMember((int) $post['member_id'], 'poll', (int) $me['id'], $postId,
            t('poll.notify_vote', ['name' => (string) $me['display_name']]), 'wall.php?id=' . $postId);
    }
    return ['ok' => true, 'msg' => t('poll.voted_msg')];
}

/** Umfrage vorzeitig beenden (Autor oder Moderator/Admin). */
function wallPollEnd(array $me, int $postId): array
{
    if (!wallPollTablesExist()) return ['ok' => false, 'error' => 'Umfragen sind noch nicht eingerichtet.'];
    $pdo = getPDO();
    $st = $pdo->prepare('SELECT * FROM {wall_posts} WHERE id = :id LIMIT 1');
    $st->execute([':id' => $postId]);
    $post = $st->fetch();
    if ($post === false) return ['ok' => false, 'error' => 'Beitrag nicht gefunden.'];
    if ((int) $post['member_id'] !== (int) $me['id'] && !(function_exists('isCommunityModerator') && isCommunityModerator())) {
        return ['ok' => false, 'error' => 'Nur der Autor oder Moderatoren können die Umfrage beenden.'];
    }
    $poll = wallPollForPost($postId, (int) $me['id']);
    if ($poll === null) return ['ok' => false, 'error' => 'Keine Umfrage gefunden.'];
    if (!empty($poll['is_ended'])) return ['ok' => false, 'error' => t('poll.error_closed')];
    $up = $pdo->prepare('UPDATE {wall_polls} SET ended_at = NOW() WHERE id = :id AND ended_at IS NULL');
    $up->execute([':id' => (int) $poll['id']]);
    if ($up->rowCount() === 1) {
        $poll['ended_at'] = date('Y-m-d H:i:s');
        wallPollNotifyEnded($poll);
    }
    return ['ok' => true, 'msg' => t('poll.ended_msg')];
}

/** Umfrage-HTML für die Beitrags-Karte. */
function wallPollHtml(array $post, array $me): string
{
    $poll = wallPollForPost((int) $post['id'], (int) $me['id']);
    if ($poll === null) return '';
    $ended = !empty($poll['is_ended']);
    $hasVoted = $poll['my_votes'] !== [];
    $showResults = $ended
        || ($poll['show_results'] ?? 'always') === 'always'
        || (($poll['show_results'] ?? '') === 'after_vote' && $hasVoted);
    $maxVotes = max(array_merge([0], array_map(static fn($o) => (int) $o['votes'], $poll['options'])));
    ob_start();
    ?>
    <div class="wall-poll" data-poll-id="<?php echo (int) $poll['id']; ?>">
      <p class="wall-poll-question">📊 <?php echo e((string) $poll['question']); ?>
        <?php if ($ended): ?><span class="wall-poll-badge"><?php echo e(t('poll.ended')); ?></span>
        <?php elseif (!empty($poll['ends_at'])): ?><span class="muted small"><?php echo e(t('poll.ends_at', ['date' => formatDateTime((string) $poll['ends_at'])])); ?></span><?php endif; ?>
      </p>
      <?php if (!$ended): ?>
      <form method="post" action="wall.php" class="wall-poll-form">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="poll_abstimmen">
        <input type="hidden" name="id" value="<?php echo (int) $post['id']; ?>">
        <?php foreach ($poll['options'] as $opt): $oid = (int) $opt['id']; $mine = in_array($oid, $poll['my_votes'], true); ?>
        <label class="wall-poll-option<?php echo $mine ? ' wall-poll-mine' : ''; ?>">
          <input type="<?php echo !empty($poll['allow_multiple']) ? 'checkbox' : 'radio'; ?>" name="poll_choice[]" value="<?php echo $oid; ?>"<?php echo $mine ? ' checked' : ''; ?>>
          <span class="wall-poll-label"><?php echo e((string) $opt['label']); ?><?php if ($mine): ?> ✓ <span class="muted small">(<?php echo e(t('poll.your_vote')); ?>)</span><?php endif; ?></span>
          <?php if ($showResults): $pct = $poll['total_votes'] > 0 ? round((int) $opt['votes'] * 100 / $poll['total_votes']) : 0; ?>
          <span class="wall-poll-bar" aria-hidden="true"><span style="width:<?php echo $pct; ?>%"></span></span>
          <span class="wall-poll-count"><?php echo $pct; ?>% · <?php echo (int) $opt['votes']; ?></span>
          <?php endif; ?>
        </label>
        <?php endforeach; ?>
        <div class="wall-poll-foot">
          <button class="wall-btn-post wall-btn-comment" type="submit"><?php echo e($hasVoted ? t('poll.change_vote') : t('poll.vote')); ?></button>
          <span class="muted small"><?php echo e(t('poll.voters', ['n' => $poll['voters']])); ?> · <?php echo e(t('poll.votes', ['n' => $poll['total_votes']])); ?></span>
          <?php if ((int) $post['member_id'] === (int) $me['id'] || (function_exists('isCommunityModerator') && isCommunityModerator())): ?>
          <button class="wall-btn" type="submit" name="action" value="poll_beenden" formnovalidate><?php echo e(t('poll.end_now')); ?></button>
          <?php endif; ?>
        </div>
        <?php if (!$showResults): ?><p class="muted small"><?php echo e(($poll['show_results'] ?? '') === 'after_end' ? t('poll.results_after_end_hint') : t('poll.results_hidden')); ?></p><?php endif; ?>
      </form>
      <?php else: ?>
      <div class="wall-poll-results">
        <?php foreach ($poll['options'] as $opt): $oid = (int) $opt['id']; $mine = in_array($oid, $poll['my_votes'], true); $pct = $poll['total_votes'] > 0 ? round((int) $opt['votes'] * 100 / $poll['total_votes']) : 0; $isWinner = $maxVotes > 0 && (int) $opt['votes'] === $maxVotes; ?>
        <div class="wall-poll-option wall-poll-result<?php echo $mine ? ' wall-poll-mine' : ''; ?><?php echo $isWinner ? ' wall-poll-winner' : ''; ?>">
          <span class="wall-poll-label"><?php echo e((string) $opt['label']); ?><?php if ($isWinner): ?> <span class="wall-poll-badge"><?php echo e(t('poll.winner')); ?></span><?php endif; ?><?php if ($mine): ?> ✓<?php endif; ?></span>
          <span class="wall-poll-bar" aria-hidden="true"><span style="width:<?php echo $pct; ?>%"></span></span>
          <span class="wall-poll-count"><?php echo $pct; ?>% · <?php echo (int) $opt['votes']; ?></span>
        </div>
        <?php endforeach; ?>
        <p class="muted small"><?php echo e(t('poll.voters', ['n' => $poll['voters']])); ?> · <?php echo e(t('poll.votes', ['n' => $poll['total_votes']])); ?></p>
      </div>
      <?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}
