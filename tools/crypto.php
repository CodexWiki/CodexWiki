<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("命令行工具，不能通过网页访问。\n");
}

define('CODEX_ROOT', dirname(__DIR__));
require_once CODEX_ROOT . '/Code/crypto.php';
require_once CODEX_ROOT . '/Code/atrest.php';
require_once CODEX_ROOT . '/Code/jsonstore.php';

$cmd = (string)($argv[1] ?? 'status');

function cwReadSettings(string $file): string
{
    return is_file($file) ? (string)file_get_contents($file) : '';
}

function cwWriteMode(string $file, string $mode): bool
{
    $src = cwReadSettings($file);
    if ($src === '') { return false; }

    $pattern = "/(\\s*'mode'\\s*=>\\s*')(wasm|pbkdf2)(')/";
    if (preg_match($pattern, $src)) {
        $new = preg_replace($pattern, '${1}' . $mode . '${3}', $src, 1);
    } else {
        $new = preg_replace("/(\\s*'password'\\s*=>\\s*\\[)/", "$1\n        'mode'         => '" . $mode . "',", $src, 1);
    }
    if ($new === null || $new === $src) { return false; }

    $backup = $file . '.bak.' . date('YmdHis');
    @copy($file, $backup);
    return (bool)@file_put_contents($file, $new);
}

$settingsFile = CODEX_ROOT . '/CodexWikiSettings.php';

if ($cmd === 'on' || $cmd === 'off') {
    $mode = $cmd === 'on' ? 'wasm' : 'pbkdf2';
    if (!cwWriteMode($settingsFile, $mode)) {
        fwrite(STDERR, "写入 CodexWikiSettings.php 失败，请检查文件权限。\n");
        exit(1);
    }
    echo "已切换为：" . ($mode === 'wasm' ? 'wasm（浏览器端 Argon2id）' : 'pbkdf2（服务端 PBKDF2-HMAC-SHA512）') . "\n";
    echo "注意：切换模式后，已有账号的口令存证不会自动转换，需要重新设置口令。\n";
    exit(0);
}

if ($cmd !== 'status') {
    echo "用法：php tools/crypto.php status|on|off\n";
    exit(1);
}

$cfg = is_file($settingsFile) ? require $settingsFile : [];
$pw = is_array($cfg['password'] ?? null) ? $cfg['password'] : [];
$mode = (string)($pw['mode'] ?? 'pbkdf2');

$f = CODEX_ROOT . '/Data/Users/users.json';
$rawUsers = cwJsonStoreRead($f);
if (cwAtRestIsEncrypted($rawUsers)) { $rawUsers = cwAtRestDecode($rawUsers); }
$users = is_string($rawUsers) ? json_decode($rawUsers, true) : [];
$users = is_array($users) ? $users : [];

$wasm = 0; $pbkdf2 = 0; $legacy = 0;
foreach ($users as $u) {
    $h = (string)($u['hash'] ?? '');
    if (preg_match('/^[0-9a-f]{64}$/', $h)) { $wasm++; }
    elseif (strpos($h, '$pbkdf2-') === 0) { $pbkdf2++; }
    elseif ($h !== '') { $legacy++; }
}

echo "当前模式：" . ($mode === 'wasm' ? 'wasm（浏览器端 Argon2id，服务端只做 SHA-256 存证比对）' : 'pbkdf2（服务端 PBKDF2-HMAC-SHA512）') . "\n";
echo "参数：iterations=" . (int)($pw['pbkdf2_iter'] ?? 10000) . " algo=" . (string)($pw['pbkdf2_algo'] ?? 'sha512') . "\n";
echo "账号：共 " . count($users) . " 个 · WASM 存证 " . $wasm . " · PBKDF2 " . $pbkdf2 . " · 旧格式 " . $legacy . "\n";
echo "\n开启浏览器端 WASM：php tools/crypto.php on\n回退服务端 PBKDF2：php tools/crypto.php off\n";
