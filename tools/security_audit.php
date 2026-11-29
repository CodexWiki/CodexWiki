<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__);
$fail = [];
$warn = [];
$ok = [];

foreach (['dbgip.php', 'demo-login.php', 'cw-demo-stream.php', 'Code/status.php', 'Code/security_lab.php'] as $f) {
    if (is_file($root . '/' . $f)) { $fail[] = '危险入口仍存在：' . $f; }
}
$router = (string)@file_get_contents($root . '/router.php');
if (preg_match('/demo-login|dbgip|cw-demo-stream/', $router)) {
    $fail[] = 'router.php 仍放行演示/调试脚本';
}
$install = (string)@file_get_contents($root . '/install.php');
$installGuard = preg_match('/is_file\s*\(\s*__DIR__\s*\.\s*\'\/CodexWikiSettings\.php\'\s*\)/', $install)
    || preg_match('/install\.php.*?CodexWikiSettings\.php/s', $router);
if (!$installGuard) {
    $fail[] = 'install.php 没有安装后封禁';
}

$logPlain = 0;
$logFiles = array_merge(glob($root . '/Data/Logs/*.log') ?: [], glob($root . '/Data/Logs/*/*.log') ?: []);
foreach ($logFiles as $f) {
    foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (!str_starts_with($line, 'CWLOG1:') && json_decode($line, true) !== null) { $logPlain++; }
    }
}
if ($logPlain > 0) { $fail[] = '仍有 ' . $logPlain . ' 行明文日志'; }

if (is_file($root . '/Data/Users/users.json')) {
    $raw = (string)@file_get_contents($root . '/Data/Users/users.json');
    if (!str_starts_with($raw, 'CWJSON')) { $fail[] = 'users.json 不是静态密文'; }
}
if (is_file($root . '/Data/Images/.upload-meta.json')) {
    $raw = (string)@file_get_contents($root . '/Data/Images/.upload-meta.json');
    if (!str_starts_with($raw, 'CWJSON')) { $fail[] = '图片元数据仍是明文'; }
}
if (glob($root . '/Data/Backups/*.tar.gz') ?: []) {
    $warn[] = '存在未加密的 tar.gz 备份，备份流程必须只产出 .enc';
}
$blockPlain = 0;
foreach (glob($root . '/Data/Blocklist/*.json') ?: [] as $f) {
    $raw = (string)@file_get_contents($f);
    if ($raw !== '' && !str_starts_with($raw, 'CWJSON') && json_decode($raw, true) !== null) { $blockPlain++; }
}
if ($blockPlain > 0) { $fail[] = '封禁记录仍有 ' . $blockPlain . ' 条明文'; }
foreach (glob($root . '/Data/Backups/*.enc') ?: [] as $f) {
    if ((fileperms($f) & 0077) !== 0) { $warn[] = basename($f) . ' 权限过宽'; }
}

foreach ([
    'Data/Users/users.json',
    'Data/Keys/mlkem_sk.enc',
    'Data/System/trusted-devices.json',
    'Data/System/device-trust.key',
    'CodexWikiSettings.php',
] as $f) {
    $p = $root . '/' . $f;
    if (is_file($p)) {
        $mode = fileperms($p) & 0777;
        if (($mode & 0077) !== 0) { $warn[] = $f . ' 权限过宽：' . decoct($mode); }
    }
}

foreach (['trusted-devices.json', 'loginfail.json', 'api_key', 'health.json'] as $name) {
    if (is_file($root . '/Data/System/' . $name)) {
        $raw = (string)@file_get_contents($root . '/Data/System/' . $name);
        if (!str_starts_with($raw, 'CWJSON')) { $fail[] = '系统安全数据仍是明文：' . $name; }
    }
}
if (is_file($root . '/Data/System/device-trust.key')) {
    $key = trim((string)@file_get_contents($root . '/Data/System/device-trust.key'));
    if (!preg_match('/^[0-9a-f]{64}$/', $key)) { $fail[] = '设备信任签名密钥格式错误'; }
}

$ok[] = '危险入口扫描完成';
$ok[] = '日志密文扫描完成';
$ok[] = '用户库静态密文检查完成';

foreach ($ok as $m) { echo "[OK] $m\n"; }
foreach ($warn as $m) { echo "[WARN] $m\n"; }
foreach ($fail as $m) { echo "[FAIL] $m\n"; }
exit($fail === [] ? 0 : 1);
