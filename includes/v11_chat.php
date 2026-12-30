<?php
// v11.0.0: Chat-Erweiterungen — Umfragen in Räumen, Nachrichtensuche
// (alle zugänglichen Räume + privat), gespeicherte Nachrichten
// (Bookmarks), Thread-Ansicht über reply_to, geplante Nachrichten und
// Erinnerungen (beides lazy ohne Cron: fällige Einträge werden beim
// Laden von chat.php/chat-api.php verarbeitet), Slowmode-Info je Raum
// (Durchsetzung + Admin-Feld existieren seit v8.1 in includes/chat.php
// bzw. admin/chat-raeume.php), Sticker-Pakete als :code:-Texte und
// sichere Link-Vorschauen (Allowlist, KEIN Server-Fetch/SSRF — die
// Karte entsteht nur aus der URL selbst).
//
// Tabellen (Migration des Parents, hier überall per Table-Exists-Guard
// abgesichert, damit der Chat auch vor der Migration weiterläuft):
//   chat_polls / chat_poll_options / chat_poll_votes
//   chat_message_bookmarks / chat_scheduled_messages / chat_reminders
// Privacy: alles nur für eingeloggte Mitglieder und nur in
// Unterhaltungen, die das Mitglied lesen darf (chatCanAccessMessage /
// chatCanReadConv aus includes/chat.php).
declare(strict_types=1);

require_once __DIR__ . '/chat.php';

/* ================= Grundlagen ================= */

/** Tabelle vorhanden? (nur mit hartcodierten Namen aufrufen) */
function v11ChatTable(string $table): bool
{
    if (function_exists('v70TableExists')) {
        return v70TableExists($table);
    }
    static $cache = [];
    if (!array_key_exists($table, $cache)) {
        try {
            getPDO()->query('SELECT 1 FROM {' . $table . '} LIMIT 1');
            $cache[$table] = true;
        } catch (Throwable $ex) {
            $cache[$table] = false;
        }
    }
    return $cache[$table];
}

/** Einheitliche Fehlermeldung, solange die v11-Migration fehlt. */
function v11ChatMissing(): array
{
    return ['ok' => false, 'error' => 'Diese Funktion ist noch nicht eingerichtet (Migration fehlt).'];
}

/** conv_key einer rohen chat_messages-Zeile aus Sicht von $meId. */
function v11ChatConvOfRow(array $row, int $meId): string
{
    if (!empty($row['room_id'])) {
        return 'room:' . (int) $row['room_id'];
    }
    return 'user:' . ((int) $row['sender_id'] === $meId
        ? (int) ($row['recipient_id'] ?? 0)
        : (int) $row['sender_id']);
}

/* ================= Sticker / Custom-Emoji-Pakete ================= */

/**
 * Eingebaute Sticker-Pakete: Code => [Emoji, Beschriftung].
 * Gesendet wird der Textcode :code:; die Anzeige (chat.js) rendert
 * ihn groß, wenn die Nachricht nur aus Stickern besteht, sonst inline.
 * Neue Codes nur hier ergänzen — chat.php übergibt die Liste als JSON
 * ans JS, damit PHP und JS nie auseinanderlaufen.
 */
function v11ChatStickerPacks(): array
{
    return [
        'Gaming' => [
            'gg' => ['🏆', 'GG'],
            'ez' => ['😎', 'EZ'],
            'wp' => ['🤝', 'Well played'],
            'hype' => ['🔥', 'Hype'],
            'rage' => ['🤬', 'Rage'],
            'rip' => ['💀', 'RIP'],
            'clutch' => ['🎯', 'Clutch'],
            'loot' => ['💎', 'Loot'],
            'boss' => ['👑', 'Boss'],
            'noob' => ['🐣', 'Noob'],
        ],
        'Reaktionen' => [
            'lol' => ['🤣', 'LOL'],
            'wow' => ['🤯', 'Wow'],
            'love' => ['😍', 'Love'],
            'party' => ['🥳', 'Party'],
            'sad' => ['😭', 'Traurig'],
            'angry' => ['😡', 'Wütend'],
            'sleep' => ['😴', 'Müde'],
            'think' => ['🤔', 'Hmm'],
            'yes' => ['✅', 'Ja'],
            'no' => ['❌', 'Nein'],
        ],
        'Tiere & Co' => [
            'cat' => ['🐱', 'Katze'],
            'dog' => ['🐶', 'Hund'],
            'fox' => ['🦊', 'Fuchs'],
            'panda' => ['🐼', 'Panda'],
            'frog' => ['🐸', 'Frosch'],
            'owl' => ['🦉', 'Eule'],
            'pizza' => ['🍕', 'Pizza'],
            'coffee' => ['☕', 'Kaffee'],
            'rocket' => ['🚀', 'Rakete'],
            'star' => ['⭐', 'Stern'],
        ],
    ];
}

/** Flache Code => Emoji-Liste aller Sticker. */
function v11ChatStickerMap(): array
{
    $out = [];
    foreach (v11ChatStickerPacks() as $pack) {
        foreach ($pack as $code => $pair) {
            $out[$code] = $pair[0];
        }
    }
    return $out;
}

/** Besteht der Text nur aus Sticker-Codes (dann groß rendern)? */
function v11ChatStickerOnly(string $body): bool
{
    $body = trim($body);
    if ($body === '') {
        return false;
    }
    $codes = array_keys(v11ChatStickerMap());
    $rest = preg_replace('/:(' . implode('|', $codes) . '):/', '', $body);
    return $rest !== null && trim((string) $rest) === '';
}

/* ================= Sichere Link-Vorschau (kein Fetch) ================= */

/**
 * Vorschau-Karte für den ersten Allowlist-Link im Text oder null.
 * Es wird NICHTS vom Server abgerufen (kein SSRF, keine fremden
 * Metadaten): Anbieter, Titel und ggf. YouTube-Thumbnail-URL werden
 * allein aus der geposteten URL abgeleitet. Nur https, nur die
 * Domains youtube/twitch/kick/github (inkl. üblicher Subdomains).
 */
function v11ChatLinkPreview(string $body): ?array
{
    if (preg_match_all('#https://[^\s<>"\']+#i', $body, $matches) === false) {
        return null;
    }
    foreach ($matches[0] as $raw) {
        $url = rtrim($raw, '.,;:!?)]}');
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) {
            continue;
        }
        $host = strtolower((string) $parts['host']);
        $path = (string) ($parts['path'] ?? '/');
        $segments = array_values(array_filter(explode('/', $path), static fn(string $s): bool => $s !== ''));
        $seg = static fn(int $i): string => isset($segments[$i])
            ? mb_substr((string) preg_replace('/[^\p{L}\p{N}._\- ]+/u', '', urldecode($segments[$i])), 0, 60)
            : '';

        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be'], true)) {
            $videoId = '';
            if ($host === 'youtu.be') {
                $videoId = $seg(0);
            } elseif (isset($segments[0]) && in_array($segments[0], ['shorts', 'live', 'embed'], true)) {
                $videoId = $seg(1);
            } else {
                parse_str((string) ($parts['query'] ?? ''), $query);
                $videoId = (string) ($query['v'] ?? '');
            }
            if (preg_match('/^[A-Za-z0-9_\-]{6,20}$/', $videoId) === 1) {
                return [
                    'provider' => 'YouTube', 'icon' => '▶️', 'url' => $url,
                    'title' => 'YouTube-Video', 'subtitle' => 'youtube.com',
                    'thumbnail' => 'https://i.ytimg.com/vi/' . $videoId . '/hqdefault.jpg',
                ];
            }
            if (($segments[0] ?? '') === 'channel' || str_starts_with($path, '/@')) {
                return ['provider' => 'YouTube', 'icon' => '▶️', 'url' => $url,
                    'title' => 'YouTube-Kanal ' . $seg(0), 'subtitle' => 'youtube.com', 'thumbnail' => ''];
            }
            continue;
        }
        if (in_array($host, ['twitch.tv', 'www.twitch.tv', 'clips.twitch.tv'], true)) {
            $channel = $host === 'clips.twitch.tv' ? '' : $seg(0);
            $isClip = $host === 'clips.twitch.tv' || (($segments[1] ?? '') === 'clip');
            return ['provider' => 'Twitch', 'icon' => '🟣', 'url' => $url,
                'title' => $isClip ? 'Twitch-Clip' : ('Twitch' . ($channel !== '' ? ': ' . $channel : '')),
                'subtitle' => 'twitch.tv', 'thumbnail' => ''];
        }
        if (in_array($host, ['kick.com', 'www.kick.com'], true)) {
            $channel = $seg(0);
            return ['provider' => 'Kick', 'icon' => '🟢', 'url' => $url,
                'title' => 'Kick' . ($channel !== '' ? ': ' . $channel : ''),
                'subtitle' => 'kick.com', 'thumbnail' => ''];
        }
        if (in_array($host, ['github.com', 'www.github.com'], true)) {
            $owner = $seg(0);
            $repo = $seg(1);
            return ['provider' => 'GitHub', 'icon' => '🐙', 'url' => $url,
                'title' => 'GitHub' . ($owner !== '' ? ': ' . $owner . ($repo !== '' ? '/' . $repo : '') : ''),
                'subtitle' => 'github.com', 'thumbnail' => ''];
        }
    }
    return null;
}

/* ================= Umfragen in Räumen ================= */

/** Umfrage-Zeile + Optionen/Stimmen als JSON-Form. */
function v11ChatPollShape(array $poll, int $meId): array
{
    $options = [];
    $total = 0;
    $myVote = 0;
    try {
        $stmt = getPDO()->prepare(
            'SELECT o.id, o.label, COUNT(v.member_id) AS votes'
            . ' FROM {chat_poll_options} o LEFT JOIN {chat_poll_votes} v ON v.option_id = o.id'
            . ' WHERE o.poll_id = :p GROUP BY o.id, o.label, o.sort_order ORDER BY o.sort_order ASC, o.id ASC'
        );
        $stmt->execute([':p' => (int) $poll['id']]);
        foreach ($stmt->fetchAll() as $row) {
            $votes = (int) $row['votes'];
            $total += $votes;
            $options[] = ['id' => (int) $row['id'], 'label' => (string) $row['label'], 'votes' => $votes, 'percent' => 0];
        }
        $stmt = getPDO()->prepare('SELECT option_id FROM {chat_poll_votes} WHERE poll_id = :p AND member_id = :m LIMIT 1');
        $stmt->execute([':p' => (int) $poll['id'], ':m' => $meId]);
        $myVote = (int) ($stmt->fetchColumn() ?: 0);
    } catch (Throwable $ex) {
    }
    foreach ($options as $i => $option) {
        $options[$i]['percent'] = $total > 0 ? (int) round($option['votes'] * 100 / $total) : 0;
        $options[$i]['mine'] = $option['id'] === $myVote;
    }
    $endsAt = !empty($poll['ends_at']) ? (string) $poll['ends_at'] : null;
    return [
        'id' => (int) $poll['id'],
        'room_id' => (int) $poll['room_id'],
        'message_id' => (int) ($poll['message_id'] ?? 0),
        'question' => (string) $poll['question'],
        'created_by' => (int) $poll['created_by'],
        'ends_at' => $endsAt,
        'ended' => $endsAt !== null && strtotime($endsAt) <= time(),
        'options' => $options,
        'total_votes' => $total,
        'my_vote' => $myVote,
    ];
}

/**
 * Umfrage in einem Raum erstellen. Die Umfrage hängt an einer normalen
 * Chat-Nachricht (chatSendMessage), damit Slowmode, Sperren, Flood-,
 * Link- und Bot-Regeln exakt wie beim Senden gelten.
 * $durationHours: 0 = offen, sonst 1/6/24/72/168.
 */
function v11ChatCreatePoll(array|int $me, int $roomId, string $question, array $options, int $durationHours = 0): array
{
    if (!v11ChatTable('chat_polls') || !v11ChatTable('chat_poll_options')) {
        return v11ChatMissing();
    }
    $memberId = chatMeId($me);
    $question = trim($question);
    if (mb_strlen($question) < 3 || mb_strlen($question) > 200) {
        return ['ok' => false, 'error' => 'Die Umfrage-Frage braucht 3 bis 200 Zeichen.'];
    }
    $clean = [];
    foreach ($options as $option) {
        $label = trim((string) $option);
        if ($label !== '' && mb_strlen($label) <= 80 && !in_array($label, $clean, true)) {
            $clean[] = $label;
        }
    }
    if (count($clean) < 2 || count($clean) > 8) {
        return ['ok' => false, 'error' => 'Eine Umfrage braucht 2 bis 8 Antwortmöglichkeiten (je max. 80 Zeichen).'];
    }
    if (!in_array($durationHours, [0, 1, 6, 24, 72, 168], true)) {
        $durationHours = 0;
    }
    $sent = chatSendMessage($me, 'room:' . $roomId, '📊 Umfrage: ' . $question);
    if (!($sent['ok'] ?? false)) {
        return $sent;
    }
    $messageId = (int) $sent['id'];
    try {
        $pdo = getPDO();
        $pdo->prepare('INSERT INTO {chat_polls} (room_id, message_id, question, created_by, ends_at) VALUES (:r, :m, :q, :by, :ends)')
            ->execute([
                ':r' => $roomId, ':m' => $messageId, ':q' => $question, ':by' => $memberId,
                ':ends' => $durationHours > 0 ? date('Y-m-d H:i:s', time() + $durationHours * 3600) : null,
            ]);
        $pollId = (int) $pdo->lastInsertId();
        $stmt = $pdo->prepare('INSERT INTO {chat_poll_options} (poll_id, label, sort_order) VALUES (:p, :label, :sort)');
        foreach ($clean as $i => $label) {
            $stmt->execute([':p' => $pollId, ':label' => $label, ':sort' => $i]);
        }
    } catch (Throwable $ex) {
        // Keine verwaiste Ankündigungs-Nachricht ohne Umfrage stehen lassen.
        try {
            getPDO()->prepare('UPDATE {chat_messages} SET is_deleted = 1 WHERE id = :id')->execute([':id' => $messageId]);
        } catch (Throwable $ignored) {
        }
        return v11ChatMissing();
    }
    $message = $sent['message'] ?? null;
    if (is_array($message)) {
        $message = v11ChatEnrichMessages([$message], $memberId)[0];
    }
    return ['ok' => true, 'id' => $pollId, 'message_id' => $messageId, 'message' => $message,
        'msg' => 'Umfrage erstellt. 📊'];
}

/** Abstimmen (erneut tippen auf andere Option ändert die Stimme). */
function v11ChatVotePoll(array|int $me, int $pollId, int $optionId): array
{
    if (!v11ChatTable('chat_polls') || !v11ChatTable('chat_poll_votes')) {
        return v11ChatMissing();
    }
    $memberId = chatMeId($me);
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {chat_polls} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $pollId]);
        $poll = $stmt->fetch();
    } catch (Throwable $ex) {
        $poll = false;
    }
    if ($poll === false) {
        return ['ok' => false, 'error' => 'Umfrage nicht gefunden.'];
    }
    if (!chatIsRoomMember($memberId, (int) $poll['room_id'])) {
        return ['ok' => false, 'error' => 'Abstimmen können nur Mitglieder dieses Raums.'];
    }
    if (!empty($poll['ends_at']) && strtotime((string) $poll['ends_at']) <= time()) {
        return ['ok' => false, 'error' => 'Diese Umfrage ist schon beendet.'];
    }
    if (chatHasActiveBan($memberId, (int) $poll['room_id'])) {
        return ['ok' => false, 'error' => 'Du bist für diesen Chat gesperrt.'];
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {chat_poll_options} WHERE id = :o AND poll_id = :p');
        $stmt->execute([':o' => $optionId, ':p' => $pollId]);
        if ((int) $stmt->fetchColumn() === 0) {
            return ['ok' => false, 'error' => 'Diese Antwort gehört nicht zu der Umfrage.'];
        }
        getPDO()->prepare(
            'INSERT INTO {chat_poll_votes} (poll_id, option_id, member_id) VALUES (:p, :o, :m)'
            . ' ON DUPLICATE KEY UPDATE option_id = VALUES(option_id)'
        )->execute([':p' => $pollId, ':o' => $optionId, ':m' => $memberId]);
    } catch (Throwable $ex) {
        return v11ChatMissing();
    }
    return ['ok' => true, 'poll' => v11ChatPollShape($poll, $memberId), 'msg' => 'Stimme gezählt. ✅'];
}

/* ================= Nachrichten anreichern ================= */

/**
 * Formatierte Nachrichten (chatFormatMessages) um v11-Felder ergänzen:
 * poll, bookmarked, thread_count, link_preview, sticker_only.
 * Alle Zusatz-Abfragen sind batchweise und tabellen-geschützt.
 */
function v11ChatEnrichMessages(array $messages, int $meId): array
{
    if ($messages === []) {
        return $messages;
    }
    $ids = array_map(static fn(array $m): int => (int) $m['id'], $messages);
    $ph = implode(',', array_fill(0, count($ids), '?'));

    $polls = [];
    if (v11ChatTable('chat_polls')) {
        try {
            $stmt = getPDO()->prepare('SELECT * FROM {chat_polls} WHERE message_id IN (' . $ph . ')');
            $stmt->execute($ids);
            foreach ($stmt->fetchAll() as $poll) {
                $polls[(int) $poll['message_id']] = v11ChatPollShape($poll, $meId);
            }
        } catch (Throwable $ex) {
        }
    }
    $bookmarked = [];
    if (v11ChatTable('chat_message_bookmarks')) {
        try {
            $stmt = getPDO()->prepare(
                'SELECT message_id FROM {chat_message_bookmarks} WHERE member_id = ? AND message_id IN (' . $ph . ')'
            );
            $stmt->execute(array_merge([$meId], $ids));
            foreach ($stmt->fetchAll() as $row) {
                $bookmarked[(int) $row['message_id']] = true;
            }
        } catch (Throwable $ex) {
        }
    }
    $threadCounts = [];
    try {
        $stmt = getPDO()->prepare(
            'SELECT reply_to, COUNT(*) AS c FROM {chat_messages}'
            . ' WHERE reply_to IN (' . $ph . ') AND is_deleted = 0 GROUP BY reply_to'
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $row) {
            $threadCounts[(int) $row['reply_to']] = (int) $row['c'];
        }
    } catch (Throwable $ex) {
    }

    foreach ($messages as $i => $message) {
        $id = (int) $message['id'];
        $body = (string) ($message['body'] ?? '');
        $messages[$i]['poll'] = $polls[$id] ?? null;
        $messages[$i]['bookmarked'] = !empty($bookmarked[$id]);
        $messages[$i]['thread_count'] = (int) ($threadCounts[$id] ?? 0);
        $messages[$i]['link_preview'] = !empty($message['deleted']) ? null : v11ChatLinkPreview($body);
        $messages[$i]['sticker_only'] = empty($message['deleted']) && v11ChatStickerOnly($body);
    }
    return $messages;
}

/* ================= Suche (zugängliche Räume + privat) ================= */

/**
 * Nachrichtensuche wie chatSearchMessages, aber zusätzlich in allen
 * öffentlichen Räumen, die ich lesen darf (auch ohne Beitritt) —
 * private Räume nur als Mitglied, private Chats nur meine eigenen.
 * Räume mit aktiver Sperre gegen mich bleiben außen vor.
 */
function v11ChatSearchMessages(array|int $me, string $query, int $limit = 50): array
{
    $memberId = chatMeId($me);
    $query = trim($query);
    if (mb_strlen($query) < 2 || $memberId <= 0) {
        return [];
    }
    try {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%';
        $stmt = getPDO()->prepare(
            'SELECT m.*, s.username AS sender_username, s.display_name AS sender_display, s.avatar_url AS sender_avatar, s.role AS sender_role,'
            . ' r.name AS room_name, r.icon AS room_icon, p.display_name AS partner_display'
            . ' FROM {chat_messages} m LEFT JOIN {members} s ON s.id = m.sender_id'
            . ' LEFT JOIN {chat_rooms} r ON r.id = m.room_id'
            . ' LEFT JOIN {members} p ON p.id = CASE WHEN m.sender_id = :me0 THEN m.recipient_id ELSE m.sender_id END'
            . ' WHERE m.is_deleted = 0 AND m.body LIKE :q AND ('
            . '   (m.room_id IS NOT NULL AND ('
            . '      EXISTS (SELECT 1 FROM {chat_room_members} rm WHERE rm.room_id = m.room_id AND rm.member_id = :me)'
            . '      OR (r.is_public = 1 AND NOT EXISTS (SELECT 1 FROM {chat_sanctions} cs'
            . "          WHERE cs.member_id = :me4 AND cs.kind = 'ban'"
            . '          AND (cs.expires_at IS NULL OR cs.expires_at > NOW())'
            . '          AND (cs.room_id IS NULL OR cs.room_id = m.room_id)))'
            . '   ))'
            . '   OR (m.room_id IS NULL AND (m.sender_id = :me2 OR m.recipient_id = :me3))'
            . ' ) ORDER BY m.id DESC LIMIT :lim'
        );
        foreach ([':me0', ':me', ':me2', ':me3', ':me4'] as $key) {
            $stmt->bindValue($key, $memberId, PDO::PARAM_INT);
        }
        $stmt->bindValue(':q', $like);
        $stmt->bindValue(':lim', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
    } catch (Throwable $ex) {
        // chat_sanctions o. ä. fehlt → auf die bisherige Suche zurückfallen.
        return v11ChatEnrichMessages(chatSearchMessages($me, $query, $limit), $memberId);
    }
    $formatted = chatFormatMessages($rows, $memberId);
    foreach ($formatted as $i => $msg) {
        $formatted[$i]['conv_name'] = !empty($rows[$i]['room_id'])
            ? (string) ($rows[$i]['room_icon'] ?? '💬') . ' ' . (string) ($rows[$i]['room_name'] ?? 'Raum')
            : (string) ($rows[$i]['partner_display'] ?? 'Privat');
    }
    return v11ChatEnrichMessages($formatted, $memberId);
}

/* ================= Gespeicherte Nachrichten (Bookmarks) ================= */

/** Nachricht merken / Merken aufheben (Umschalter). */
function v11ChatBookmarkToggle(array|int $me, int $messageId): array
{
    if (!v11ChatTable('chat_message_bookmarks')) {
        return v11ChatMissing();
    }
    $memberId = chatMeId($me);
    $message = chatMessageRow($messageId);
    if ($message === null || (int) $message['is_deleted'] === 1 || !chatCanAccessMessage($memberId, $message)) {
        return ['ok' => false, 'error' => 'Nachricht nicht gefunden.'];
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM {chat_message_bookmarks} WHERE member_id = :m AND message_id = :id');
        $stmt->execute([':m' => $memberId, ':id' => $messageId]);
        if ((int) $stmt->fetchColumn() > 0) {
            $pdo->prepare('DELETE FROM {chat_message_bookmarks} WHERE member_id = :m AND message_id = :id')
                ->execute([':m' => $memberId, ':id' => $messageId]);
            return ['ok' => true, 'bookmarked' => false, 'msg' => 'Aus den gespeicherten Nachrichten entfernt.'];
        }
        $pdo->prepare('INSERT IGNORE INTO {chat_message_bookmarks} (member_id, message_id) VALUES (:m, :id)')
            ->execute([':m' => $memberId, ':id' => $messageId]);
        return ['ok' => true, 'bookmarked' => true, 'msg' => 'Nachricht gespeichert. 🔖'];
    } catch (Throwable $ex) {
        return v11ChatMissing();
    }
}

/** Meine gespeicherten Nachrichten (neueste zuerst, Zugang geprüft). */
function v11ChatBookmarks(array|int $me, int $limit = 100): array
{
    if (!v11ChatTable('chat_message_bookmarks')) {
        return [];
    }
    $memberId = chatMeId($me);
    try {
        $stmt = getPDO()->prepare(
            'SELECT m.*, s.username AS sender_username, s.display_name AS sender_display, s.avatar_url AS sender_avatar, s.role AS sender_role,'
            . ' r.name AS room_name, r.icon AS room_icon, p.display_name AS partner_display, b.created_at AS bookmarked_at'
            . ' FROM {chat_message_bookmarks} b JOIN {chat_messages} m ON m.id = b.message_id'
            . ' LEFT JOIN {members} s ON s.id = m.sender_id'
            . ' LEFT JOIN {chat_rooms} r ON r.id = m.room_id'
            . ' LEFT JOIN {members} p ON p.id = CASE WHEN m.sender_id = :me0 THEN m.recipient_id ELSE m.sender_id END'
            . ' WHERE b.member_id = :me AND m.is_deleted = 0 ORDER BY b.created_at DESC, m.id DESC LIMIT :lim'
        );
        $stmt->bindValue(':me0', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':me', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $rows = array_values(array_filter(
            $stmt->fetchAll(),
            static fn(array $row): bool => chatCanAccessMessage($memberId, $row)
        ));
    } catch (Throwable $ex) {
        return [];
    }
    $formatted = chatFormatMessages($rows, $memberId);
    foreach ($formatted as $i => $msg) {
        $formatted[$i]['conv_name'] = !empty($rows[$i]['room_id'])
            ? (string) ($rows[$i]['room_icon'] ?? '💬') . ' ' . (string) ($rows[$i]['room_name'] ?? 'Raum')
            : (string) ($rows[$i]['partner_display'] ?? 'Privat');
        $formatted[$i]['bookmarked_at'] = (string) ($rows[$i]['bookmarked_at'] ?? '');
    }
    return v11ChatEnrichMessages($formatted, $memberId);
}

/* ================= Threads (Antworten auf eine Nachricht) ================= */

/**
 * Thread zu einer Nachricht: Wurzel-Nachricht (reply_to-Kette nach
 * oben aufgelöst) plus alle (auch verschachtelten) Antworten darauf,
 * älteste zuerst. Zugang wird an der Wurzel geprüft — Antworten
 * liegen immer in derselben Unterhaltung.
 */
function v11ChatThread(array|int $me, int $messageId, int $limit = 200): array
{
    $memberId = chatMeId($me);
    $row = chatMessageRow($messageId);
    if ($row === null || !chatCanAccessMessage($memberId, $row)) {
        return ['ok' => false, 'error' => 'Nachricht nicht gefunden.', 'code' => 404];
    }
    // Wurzel finden (max. 20 Ebenen, Zyklen-sicher).
    $root = $row;
    $seen = [(int) $root['id'] => true];
    for ($depth = 0; $depth < 20 && !empty($root['reply_to']); $depth++) {
        $parent = chatMessageRow((int) $root['reply_to']);
        if ($parent === null || isset($seen[(int) $parent['id']])) {
            break;
        }
        $root = $parent;
        $seen[(int) $root['id']] = true;
    }
    if (!chatCanAccessMessage($memberId, $root)) {
        return ['ok' => false, 'error' => 'Nachricht nicht gefunden.', 'code' => 404];
    }
    // Antworten breit sammeln (reply_to = Wurzel oder eine Antwort).
    $replyRows = [];
    $frontier = [(int) $root['id']];
    $known = [(int) $root['id'] => true];
    try {
        while ($frontier !== [] && count($replyRows) < $limit) {
            $ph = implode(',', array_fill(0, count($frontier), '?'));
            $stmt = getPDO()->prepare(
                'SELECT m.*, s.username AS sender_username, s.display_name AS sender_display, s.avatar_url AS sender_avatar, s.role AS sender_role'
                . ' FROM {chat_messages} m LEFT JOIN {members} s ON s.id = m.sender_id'
                . ' WHERE m.reply_to IN (' . $ph . ') AND m.is_deleted = 0 ORDER BY m.id ASC'
            );
            $stmt->execute($frontier);
            $frontier = [];
            foreach ($stmt->fetchAll() as $reply) {
                if (isset($known[(int) $reply['id']])) {
                    continue;
                }
                $known[(int) $reply['id']] = true;
                $replyRows[] = $reply;
                $frontier[] = (int) $reply['id'];
            }
        }
    } catch (Throwable $ex) {
    }
    usort($replyRows, static fn(array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);
    $replyRows = array_slice($replyRows, 0, max(1, min(500, $limit)));
    $conv = v11ChatConvOfRow($root, $memberId);
    return [
        'ok' => true,
        'conv' => $conv,
        'root' => v11ChatEnrichMessages(chatFormatMessages([$root], $memberId), $memberId)[0] ?? null,
        'replies' => v11ChatEnrichMessages(chatFormatMessages($replyRows, $memberId), $memberId),
        'count' => count($replyRows),
    ];
}

/* ================= Geplante Nachrichten (lazy, kein Cron) ================= */

/** Nachricht für später einplanen (Raum oder privat, nur Text). */
function v11ChatScheduleCreate(array|int $me, string $convKey, string $body, int $sendAtTs): array
{
    if (!v11ChatTable('chat_scheduled_messages')) {
        return v11ChatMissing();
    }
    $memberId = chatMeId($me);
    $parsed = chatParseConv($convKey);
    $body = trim($body);
    if ($parsed === null) {
        return ['ok' => false, 'error' => 'Unbekannte Unterhaltung.'];
    }
    if ($body === '' || mb_strlen($body) > 2000) {
        return ['ok' => false, 'error' => 'Die geplante Nachricht braucht 1 bis 2000 Zeichen.'];
    }
    if ($sendAtTs < time() + 30) {
        return ['ok' => false, 'error' => 'Der Sendezeitpunkt muss in der Zukunft liegen.'];
    }
    if ($sendAtTs > time() + 30 * 86400) {
        return ['ok' => false, 'error' => 'Planen geht höchstens 30 Tage im Voraus.'];
    }
    if ($parsed['kind'] === 'room') {
        if (!chatIsRoomMember($memberId, $parsed['id'])) {
            return ['ok' => false, 'error' => 'Du bist kein Mitglied dieses Raums.'];
        }
    } else {
        if ($parsed['id'] === $memberId || chatMemberRow($parsed['id']) === null) {
            return ['ok' => false, 'error' => 'Dieses Mitglied wurde nicht gefunden.'];
        }
        if (chatIsBlockedBetween($memberId, $parsed['id'])) {
            return ['ok' => false, 'error' => 'Du kannst diesem Mitglied keine Nachricht schicken (blockiert oder gesperrt).'];
        }
    }
    $sanction = chatSanctionCheck($memberId, $parsed['kind'] === 'room' ? $parsed['id'] : null);
    if ($sanction !== null) {
        return ['ok' => false, 'error' => $sanction];
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM {chat_scheduled_messages} WHERE member_id = :m AND sent_at IS NULL'
        );
        $stmt->execute([':m' => $memberId]);
        if ((int) $stmt->fetchColumn() >= 20) {
            return ['ok' => false, 'error' => 'Du hast schon 20 geplante Nachrichten offen — bitte erst eine löschen.'];
        }
        $pdo->prepare(
            'INSERT INTO {chat_scheduled_messages} (member_id, room_id, recipient_id, body, send_at)'
            . ' VALUES (:m, :room, :recip, :body, :send_at)'
        )->execute([
            ':m' => $memberId,
            ':room' => $parsed['kind'] === 'room' ? $parsed['id'] : null,
            ':recip' => $parsed['kind'] === 'private' ? $parsed['id'] : null,
            ':body' => $body,
            ':send_at' => date('Y-m-d H:i:s', $sendAtTs),
        ]);
        $id = (int) $pdo->lastInsertId();
    } catch (Throwable $ex) {
        return v11ChatMissing();
    }
    return ['ok' => true, 'id' => $id, 'send_at' => date('Y-m-d H:i:s', $sendAtTs),
        'msg' => 'Nachricht geplant für ' . date('d.m.Y, H:i', $sendAtTs) . ' Uhr. 🕐'];
}

/** Meine noch offenen geplanten Nachrichten. */
function v11ChatScheduledList(array|int $me): array
{
    if (!v11ChatTable('chat_scheduled_messages')) {
        return [];
    }
    $memberId = chatMeId($me);
    try {
        $stmt = getPDO()->prepare(
            'SELECT s.*, r.name AS room_name, r.icon AS room_icon, p.display_name AS partner_display'
            . ' FROM {chat_scheduled_messages} s'
            . ' LEFT JOIN {chat_rooms} r ON r.id = s.room_id'
            . ' LEFT JOIN {members} p ON p.id = s.recipient_id'
            . ' WHERE s.member_id = :m AND s.sent_at IS NULL ORDER BY s.send_at ASC LIMIT 50'
        );
        $stmt->execute([':m' => $memberId]);
        return array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'conv' => !empty($row['room_id']) ? 'room:' . (int) $row['room_id'] : 'user:' . (int) $row['recipient_id'],
            'conv_name' => !empty($row['room_id'])
                ? (string) ($row['room_icon'] ?? '💬') . ' ' . (string) ($row['room_name'] ?? 'Raum')
                : (string) ($row['partner_display'] ?? 'Privat'),
            'body' => (string) $row['body'],
            'send_at' => (string) $row['send_at'],
            'created_at' => (string) ($row['created_at'] ?? ''),
        ], $stmt->fetchAll());
    } catch (Throwable $ex) {
        return [];
    }
}

/** Eigene geplante Nachricht abbrechen (nur solange nicht gesendet). */
function v11ChatScheduleCancel(array|int $me, int $id): array
{
    if (!v11ChatTable('chat_scheduled_messages')) {
        return v11ChatMissing();
    }
    try {
        $stmt = getPDO()->prepare(
            'DELETE FROM {chat_scheduled_messages} WHERE id = :id AND member_id = :m AND sent_at IS NULL'
        );
        $stmt->execute([':id' => $id, ':m' => chatMeId($me)]);
        return $stmt->rowCount() > 0
            ? ['ok' => true, 'msg' => 'Geplante Nachricht gelöscht.']
            : ['ok' => false, 'error' => 'Geplante Nachricht nicht gefunden (evtl. schon gesendet).'];
    } catch (Throwable $ex) {
        return v11ChatMissing();
    }
}

/**
 * Fällige geplante Nachrichten senden (lazy bei jedem Chat-Aufruf).
 * Jeder Eintrag wird atomar „beansprucht“ (sent_at setzen), damit
 * parallele Aufrufe nichts doppelt senden. Slowmode/Flood sind
 * vorübergehend → Anspruch zurücknehmen, nächster Aufruf versucht es
 * erneut. Andere Fehler (Raum verlassen, blockiert, gesperrt) →
 * Eintrag bleibt als gesendet markiert und der Absender bekommt eine
 * Benachrichtigung, statt dass die Nachricht still verschwindet.
 * Rückgabe: Anzahl tatsächlich gesendeter Nachrichten.
 */
function v11ChatDispatchScheduled(int $limit = 10): int
{
    if (!v11ChatTable('chat_scheduled_messages')) {
        return 0;
    }
    try {
        $stmt = getPDO()->prepare(
            'SELECT * FROM {chat_scheduled_messages}'
            . ' WHERE sent_at IS NULL AND send_at <= NOW() ORDER BY send_at ASC, id ASC LIMIT :lim'
        );
        $stmt->bindValue(':lim', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $due = $stmt->fetchAll();
    } catch (Throwable $ex) {
        return 0;
    }
    $sentCount = 0;
    foreach ($due as $row) {
        try {
            $claim = getPDO()->prepare(
                'UPDATE {chat_scheduled_messages} SET sent_at = NOW() WHERE id = :id AND sent_at IS NULL'
            );
            $claim->execute([':id' => (int) $row['id']]);
            if ($claim->rowCount() === 0) {
                continue; // ein paralleler Aufruf war schneller
            }
        } catch (Throwable $ex) {
            continue;
        }
        $sender = chatMemberRow((int) $row['member_id']);
        $conv = !empty($row['room_id'])
            ? 'room:' . (int) $row['room_id']
            : 'user:' . (int) $row['recipient_id'];
        $result = $sender === null
            ? ['ok' => false, 'error' => 'Mitglied nicht mehr aktiv.']
            : chatSendMessage($sender, $conv, (string) $row['body']);
        if ($result['ok'] ?? false) {
            $sentCount++;
            continue;
        }
        $error = (string) ($result['error'] ?? 'Senden fehlgeschlagen.');
        if (str_starts_with($error, 'Slowmode:') || str_contains($error, 'zu viele Nachrichten')) {
            try {
                getPDO()->prepare('UPDATE {chat_scheduled_messages} SET sent_at = NULL WHERE id = :id')
                    ->execute([':id' => (int) $row['id']]);
            } catch (Throwable $ex) {
            }
            continue;
        }
        if ($sender !== null && function_exists('notifyMember')) {
            notifyMember((int) $row['member_id'], 'system', null, null,
                '🕐 Deine geplante Nachricht konnte nicht gesendet werden: ' . $error,
                'chat.php?chat=' . $conv, true);
        }
    }
    return $sentCount;
}

/* ================= Erinnerungen an Nachrichten (lazy) ================= */

/** „Erinnere mich an diese Nachricht“ setzen (erneut = Zeitpunkt ändern). */
function v11ChatReminderCreate(array|int $me, int $messageId, int $remindAtTs): array
{
    if (!v11ChatTable('chat_reminders')) {
        return v11ChatMissing();
    }
    $memberId = chatMeId($me);
    $message = chatMessageRow($messageId);
    if ($message === null || (int) $message['is_deleted'] === 1 || !chatCanAccessMessage($memberId, $message)) {
        return ['ok' => false, 'error' => 'Nachricht nicht gefunden.'];
    }
    if ($remindAtTs < time() + 60) {
        return ['ok' => false, 'error' => 'Der Erinnerungs-Zeitpunkt muss in der Zukunft liegen.'];
    }
    if ($remindAtTs > time() + 90 * 86400) {
        return ['ok' => false, 'error' => 'Erinnerungen gehen höchstens 90 Tage im Voraus.'];
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare(
            'SELECT id FROM {chat_reminders} WHERE member_id = :m AND message_id = :id AND notified_at IS NULL LIMIT 1'
        );
        $stmt->execute([':m' => $memberId, ':id' => $messageId]);
        $existingId = (int) ($stmt->fetchColumn() ?: 0);
        if ($existingId > 0) {
            $pdo->prepare('UPDATE {chat_reminders} SET remind_at = :at WHERE id = :id')
                ->execute([':at' => date('Y-m-d H:i:s', $remindAtTs), ':id' => $existingId]);
            $id = $existingId;
        } else {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM {chat_reminders} WHERE member_id = :m AND notified_at IS NULL'
            );
            $stmt->execute([':m' => $memberId]);
            if ((int) $stmt->fetchColumn() >= 50) {
                return ['ok' => false, 'error' => 'Du hast schon 50 offene Erinnerungen — bitte erst eine löschen.'];
            }
            $pdo->prepare('INSERT INTO {chat_reminders} (member_id, message_id, remind_at) VALUES (:m, :id, :at)')
                ->execute([':m' => $memberId, ':id' => $messageId, ':at' => date('Y-m-d H:i:s', $remindAtTs)]);
            $id = (int) $pdo->lastInsertId();
        }
    } catch (Throwable $ex) {
        return v11ChatMissing();
    }
    return ['ok' => true, 'id' => $id, 'remind_at' => date('Y-m-d H:i:s', $remindAtTs),
        'msg' => 'Erinnerung gesetzt für ' . date('d.m.Y, H:i', $remindAtTs) . ' Uhr. ⏰'];
}

/** Meine offenen Erinnerungen (mit Nachrichten-Vorschau). */
function v11ChatRemindersList(array|int $me): array
{
    if (!v11ChatTable('chat_reminders')) {
        return [];
    }
    $memberId = chatMeId($me);
    try {
        $stmt = getPDO()->prepare(
            'SELECT r.id, r.message_id, r.remind_at, m.room_id, m.sender_id, m.recipient_id, m.body, m.is_deleted,'
            . ' s.display_name AS sender_display, rm.name AS room_name'
            . ' FROM {chat_reminders} r JOIN {chat_messages} m ON m.id = r.message_id'
            . ' LEFT JOIN {members} s ON s.id = m.sender_id'
            . ' LEFT JOIN {chat_rooms} rm ON rm.id = m.room_id'
            . ' WHERE r.member_id = :m AND r.notified_at IS NULL ORDER BY r.remind_at ASC LIMIT 100'
        );
        $stmt->execute([':m' => $memberId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            if (!chatCanAccessMessage($memberId, $row)) {
                continue;
            }
            $out[] = [
                'id' => (int) $row['id'],
                'message_id' => (int) $row['message_id'],
                'remind_at' => (string) $row['remind_at'],
                'conv' => v11ChatConvOfRow($row, $memberId),
                'conv_name' => !empty($row['room_id']) ? (string) ($row['room_name'] ?? 'Raum') : 'Privat',
                'sender_name' => (string) ($row['sender_display'] ?? ''),
                'body' => (int) $row['is_deleted'] === 1 ? 'Nachricht gelöscht' : mb_substr((string) $row['body'], 0, 160),
            ];
        }
        return $out;
    } catch (Throwable $ex) {
        return [];
    }
}

/** Eigene offene Erinnerung löschen. */
function v11ChatReminderCancel(array|int $me, int $id): array
{
    if (!v11ChatTable('chat_reminders')) {
        return v11ChatMissing();
    }
    try {
        $stmt = getPDO()->prepare(
            'DELETE FROM {chat_reminders} WHERE id = :id AND member_id = :m AND notified_at IS NULL'
        );
        $stmt->execute([':id' => $id, ':m' => chatMeId($me)]);
        return $stmt->rowCount() > 0
            ? ['ok' => true, 'msg' => 'Erinnerung gelöscht.']
            : ['ok' => false, 'error' => 'Erinnerung nicht gefunden.'];
    } catch (Throwable $ex) {
        return v11ChatMissing();
    }
}

/**
 * Fällige Erinnerungen des Mitglieds zustellen (lazy beim Besuch):
 * Glocke + Rückgabe für einen Toast in der Chat-Seite. Jede Erinnerung
 * wird genau einmal zugestellt (notified_at atomar setzen).
 */
function v11ChatDispatchReminders(array|int $me): array
{
    if (!v11ChatTable('chat_reminders')) {
        return [];
    }
    $memberId = chatMeId($me);
    try {
        $stmt = getPDO()->prepare(
            'SELECT r.id, r.message_id, r.remind_at, m.room_id, m.sender_id, m.recipient_id, m.body, m.is_deleted,'
            . ' s.display_name AS sender_display'
            . ' FROM {chat_reminders} r JOIN {chat_messages} m ON m.id = r.message_id'
            . ' LEFT JOIN {members} s ON s.id = m.sender_id'
            . ' WHERE r.member_id = :m AND r.notified_at IS NULL AND r.remind_at <= NOW()'
            . ' ORDER BY r.remind_at ASC LIMIT 20'
        );
        $stmt->execute([':m' => $memberId]);
        $due = $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
    $out = [];
    foreach ($due as $row) {
        try {
            $claim = getPDO()->prepare(
                'UPDATE {chat_reminders} SET notified_at = NOW() WHERE id = :id AND notified_at IS NULL'
            );
            $claim->execute([':id' => (int) $row['id']]);
            if ($claim->rowCount() === 0) {
                continue;
            }
        } catch (Throwable $ex) {
            continue;
        }
        $conv = v11ChatConvOfRow($row, $memberId);
        $preview = (int) $row['is_deleted'] === 1
            ? 'Nachricht gelöscht'
            : mb_substr(trim((string) $row['body']), 0, 120);
        $text = '⏰ Erinnerung an eine Nachricht'
            . ((string) ($row['sender_display'] ?? '') !== '' ? ' von ' . (string) $row['sender_display'] : '')
            . ($preview !== '' ? ': „' . $preview . '“' : '.');
        if (function_exists('notifyMember')) {
            notifyMember($memberId, 'system', null, (int) $row['message_id'], $text,
                'chat.php?chat=' . $conv, true);
        }
        $out[] = [
            'id' => (int) $row['id'],
            'message_id' => (int) $row['message_id'],
            'conv' => $conv,
            'text' => $text,
        ];
    }
    return $out;
}

/* ================= Slowmode-Info + Lazy-Tick ================= */

/**
 * Slowmode eines Raums für die Anzeige: eingestellte Sekunden und wie
 * lange ich noch warten muss (0 = darf schreiben). Durchgesetzt wird
 * der Slowmode weiterhin serverseitig in chatSendMessage (Bypass für
 * Raum-Mod/Owner + Site-Mod/Admin); eingestellt wird er im Admin-Panel
 * unter Chat-Räume (admin/chat-raeume.php).
 */
function v11ChatSlowmodeInfo(array|int $me, int $roomId): array
{
    $memberId = chatMeId($me);
    $room = chatRoomById($roomId);
    $seconds = $room !== null ? (int) ($room['slowmode_seconds'] ?? 0) : 0;
    $wait = 0;
    if ($seconds > 0 && !chatCanModerateRoom($me, $roomId)) {
        try {
            $stmt = getPDO()->prepare(
                'SELECT created_at FROM {chat_messages} WHERE room_id = :r AND sender_id = :m ORDER BY id DESC LIMIT 1'
            );
            $stmt->execute([':r' => $roomId, ':m' => $memberId]);
            $lastAt = $stmt->fetchColumn();
            if ($lastAt !== false) {
                $wait = max(0, $seconds - (time() - strtotime((string) $lastAt)));
            }
        } catch (Throwable $ex) {
        }
    }
    return ['slowmode_seconds' => $seconds, 'slowmode_wait' => $wait];
}

/**
 * Lazy-Verarbeitung bei jedem Chat-Seiten-/API-Aufruf (kein Cron):
 * fällige geplante Nachrichten aller Mitglieder senden und fällige
 * Erinnerungen des aktuellen Mitglieds zustellen.
 * Rückgabe: ['scheduled_sent' => int, 'reminders_due' => [...]]
 */
function v11ChatLazyTick(array|int $me): array
{
    $sent = 0;
    try {
        $sent = v11ChatDispatchScheduled();
    } catch (Throwable $ex) {
    }
    $reminders = [];
    try {
        $reminders = v11ChatDispatchReminders($me);
    } catch (Throwable $ex) {
    }
    return ['scheduled_sent' => $sent, 'reminders_due' => $reminders];
}
