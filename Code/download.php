<?php
declare(strict_types=1);



$raw = (string)($_GET['file'] ?? '');
if ($raw === '' || strpos($raw, "\0") !== false || strpos($raw, '\\') !== false) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Bad Request');
}

$file = basename($raw);
if ($file !== $raw || !preg_match('/^[A-Za-z0-9._\-\x{4e00}-\x{9fa5}]+(?:\.(?:png|jpg|jpeg|gif|webp))$/iu', $file)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not Found');
}

$base = realpath(CODEX_ROOT . '/Data/Images');
$path = $base !== false ? realpath($base . '/' . $file) : false;
if ($base === false || $path === false || dirname($path) !== $base || !is_file($path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not Found');
}

$bytes = (int)@filesize($path);
if ($bytes <= 0 || $bytes > 32 * 1024 * 1024) {
    http_response_code(413);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Too Large');
}


$info = @getimagesize($path);
if ($info === false
    || (int)$info[0] <= 0 || (int)$info[1] <= 0
    || (int)$info[0] > 8000 || (int)$info[1] > 8000
    || (int)$info[0] * (int)$info[1] > 16000000) {
    http_response_code(413);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Too Large');
}

$data = (string)@file_get_contents($path);
if ($data === '') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not Found');
}

$ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
$outMime = 'image/png';
$outExt = 'png';
if ($ext !== 'png') {
    $converted = false;
    if (function_exists('imagecreatefromstring') && function_exists('imagepng')) {
        $im = @imagecreatefromstring($data);
        if ($im !== false) {
            ob_start();
            @imagepng($im, null, 6);
            $png = (string)ob_get_clean();
            cwGdRelease($im);
            if ($png !== '') {
                $data = $png;
                $converted = true;
            }
        }
    }
    if (!$converted) {
        // GD 无法解码该格式（常见于缺少 WebP 解码支持的构建）时直接回传原图，
        // 避免整站 WebP 资源下载一律 415。
        $mimeMap = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
            'webp' => 'image/webp',
        ];
        if (!isset($mimeMap[$ext]) || (int)($info[2] ?? 0) !== constant('IMAGETYPE_' . ($ext === 'jpg' ? 'JPEG' : strtoupper($ext)))) {
            http_response_code(415);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Unsupported Image');
        }
        $outMime = $mimeMap[$ext];
        $outExt = $ext === 'jpeg' ? 'jpg' : $ext;
    }
}


$sha = hash('sha256', $data);
$name = $sha . '.' . $outExt;

header('Content-Type: ' . $outMime);
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . strlen($data));
header('X-Content-Type-Options: nosniff');
header('X-Download-Options: noopen');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Content-Security-Policy: default-src \'none\'');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'HEAD') {
    exit;
}

echo $data;
exit;
