<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__);
$file = $root . '/Data/System/trusted-devices.json';
$hash = strtolower(trim((string)($argv[1] ?? '')));
$label = trim((string)($argv[2] ?? '用户浏览器'));
$action = strtolower(trim((string)($argv[3] ?? 'add')));

if ($hash === '' || !preg_match('/^[0-9a-f]{64,128}$/', $hash)) {
    fwrite(STDERR, "用法: php tools/trust_device.php <64或128位十六进制指纹> [标签] [add|revoke]\n");
    exit(2);
}

$dir = dirname($file);
if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
$raw = is_file($file) ? (string)@file_get_contents($file) : '';
$data = $raw !== '' ? json_decode($raw, true) : [];
if (!is_array($data) || !is_array($data['devices'] ?? null)) { $data = ['devices' => []]; }

if ($action === 'revoke') {
    unset($data['devices'][$hash]);
    $msg = '已撤销设备信任';
} else {
    $now = time();
    $data['devices'][$hash] = [
        'label' => mb_substr($label !== '' ? $label : '用户浏览器', 0, 80),
        'added' => (int)($data['devices'][$hash]['added'] ?? $now),
        'last'  => $now,
        'exp'   => $now + 86400 * 365,
        'ua'    => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 180),
    ];
    $msg = '已登记设备信任';
}

$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
if (!is_string($json) || @file_put_contents($file, $json, LOCK_EX) === false) {
    fwrite(STDERR, "写入信任表失败\n");
    exit(1);
}
@chmod($file, 0600);
echo $msg . '：' . substr($hash, 0, 16) . "…\n";
