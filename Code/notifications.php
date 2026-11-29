<?php
declare(strict_types=1);

require_once CODEX_ROOT . '/Code/moderation_lib.php';
while (ob_get_level() > 0) { ob_end_clean(); }
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'login_required'], JSON_UNESCAPED_UNICODE);
    exit;
}

$me = (string)($_SESSION['user'] ?? '');
$rows = cwModNotifications($me);
$total = count($rows);
$offset = max(0, (int)($_GET['offset'] ?? 0));
$limit = 10;
$items = [];
foreach (array_slice($rows, $offset, $limit) as $r) {
    $link = (string)($r['link'] ?? '');
    if ($link !== '' && !str_starts_with($link, '?') && !str_starts_with($link, '/') && !str_starts_with($link, 'https://')) {
        $link = linkTo('notices');
    }
    $items[] = [
        'id' => (string)($r['id'] ?? ''),
        'title' => (string)($r['title'] ?? ''),
        'body' => mb_substr((string)($r['body'] ?? ''), 0, 90, 'UTF-8'),
        'link' => $link !== '' ? $link : linkTo('notices'),
        'created' => (int)($r['created'] ?? 0),
        'read' => !empty($r['read']),
    ];
}
$unread = cwModUnreadCount($me);
$next = $offset + count($items);
$out = json_encode([
    'ok' => true,
    'unread' => $unread,
    'total' => $total,
    'offset' => $offset,
    'limit' => $limit,
    'next_offset' => $next,
    'has_more' => $next < $total,
    'items' => $items,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
header('Content-Length: ' . strlen($out));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') { exit; }
echo $out;
exit;
