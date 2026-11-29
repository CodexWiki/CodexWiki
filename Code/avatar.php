<?php
require_once CODEX_ROOT . '/Code/validate.php';
global $cfg;

$user = trim((string)($_GET['u'] ?? ($_SESSION['user'] ?? '')));
if ($user === '') { http_response_code(404); exit; }

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
header('Content-Security-Policy: default-src \'none\'');
header('X-Robots-Tag: noindex, nofollow, noarchive');

if (!preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}][A-Za-z0-9_\-\x{4e00}-\x{9fa5}]{0,31}$/u', $user)) {
    http_response_code(404); exit;
}

$dir = CODEX_ROOT . '/Data/Avatars';
$slug = md5($user);
$exts = ['png', 'jpg', 'webp', 'gif'];

foreach ($exts as $e) {
    $f = $dir . '/' . $slug . '.' . $e;
    if (!is_file($f)) { continue; }
    $mime = ['png'=>'image/png','jpg'=>'image/jpeg','webp'=>'image/webp','gif'=>'image/gif'][$e];
    $etag = '"' . md5_file($f) . '"';
    $mtime = (int)filemtime($f);
    header('Content-Type: ' . $mime);
    header('Cache-Control: private, max-age=60, must-revalidate');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    $ims = trim((string)($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? ''));
    if ($ims !== '' && strtotime($ims) !== false && strtotime($ims) >= $mtime) {
        http_response_code(304); exit;
    }
    header('Content-Length: ' . filesize($f));
    header('Content-Disposition: inline; filename="avatar.' . $e . '"');
    if ($method === 'HEAD') { exit; }
    readfile($f);
    exit;
}


$letter = mb_strtoupper(mb_substr($user, 0, 1, 'UTF-8'), 'UTF-8');
$hue = crc32($user) % 360;
header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: public, max-age=86400');
echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96" width="96" height="96">'
   . '<rect width="96" height="96" rx="48" fill="hsl(' . $hue . ',42%,42%)"/>'
   . '<text x="48" y="48" fill="#fff" font-size="42" font-family="sans-serif" '
   . 'font-weight="600" text-anchor="middle" dominant-baseline="central">'
   . htmlspecialchars($letter, ENT_QUOTES, 'UTF-8')
   . '</text></svg>';
