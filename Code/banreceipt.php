<?php
declare(strict_types=1);

require_once CODEX_ROOT . '/Code/moderation_lib.php';

$id = trim((string)($_GET['id'] ?? ''));
$ban = cwModFindBanById($id);
if ($ban === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Ban receipt not found.';
    exit;
}
if (!cwModActive((array)($ban['record'] ?? []))) {
    http_response_code(410);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Ban has expired.';
    exit;
}

$receipt = cwModBanReceipt($ban);
$json = json_encode($receipt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$body = is_string($json) ? $json : '{}';
$file = 'CW-BAN-' . substr(hash('sha256', $id), 0, 12) . '.cwban';

header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $file . '"');
header('Content-Length: ' . strlen($body));
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
echo $body;
