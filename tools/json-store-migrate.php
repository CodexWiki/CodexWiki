<?php

if (PHP_SAPI !== 'cli') { exit("仅限命令行运行\n"); }

define('CODEX_ROOT', dirname(__DIR__));
require_once CODEX_ROOT . '/Code/crypto.php';
require_once CODEX_ROOT . '/Code/atrest.php';
require_once CODEX_ROOT . '/Code/jsonstore.php';

$cmd = (string)($argv[1] ?? 'status');
$prefixes = ['Users', 'Watchlist', 'Discussions', 'Reactions', 'Posts'];
$dbPrefixes = ['Users', 'Users/UserSettings', 'Users/Devices', 'Users/BanUserLog', 'Watchlist', 'Discussions', 'Reactions', 'Posts'];

function cwStoreTargets(): array
{
    global $prefixes;
    $out = [];
    foreach ($prefixes as $p) {
        $dir = CODEX_ROOT . '/Data/' . $p;
        if (!is_dir($dir)) { continue; }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && str_ends_with($f->getFilename(), '.json')) {
                $out[] = $f->getPathname();
            }
        }
    }
    sort($out);
    return $out;
}

function cwStoreDbKeysAll(): array
{
    global $dbPrefixes;
    $out = [];
    foreach ($dbPrefixes as $p) {
        foreach (cwJsonStoreDbKeys($p) as $k) { $out[$k] = true; }
    }
    $out = array_keys($out);
    sort($out);
    return $out;
}

if ($cmd === 'status') {
    echo "当前驱动：" . cwJsonStoreDriver() . "\n";
    echo "文件 JSON：" . count(cwStoreTargets()) . " 个\n";
    if (cwJsonStoreIsDb()) {
        echo "数据库 JSON：" . count(cwStoreDbKeysAll()) . " 条\n";
    }
    exit(0);
}

if (!in_array($cmd, ['to-db', 'to-file'], true)) {
    echo "用法：php tools/json-store-migrate.php status|to-db|to-file\n";
    exit(1);
}

if ($cmd === 'to-db' && !cwJsonStoreIsDb()) {
    echo "当前驱动不是 sqlite/mysql，先把 CodexWikiSettings.php 的 driver 改成数据库再运行。\n";
    exit(1);
}

$stamp = date('Ymd-His');
$bak = CODEX_ROOT . '/Data/Backups/json-store-' . $cmd . '-' . $stamp;
@mkdir($bak, 0700, true);

if ($cmd === 'to-db') {
    $ok = $skip = $fail = 0;
    foreach (cwStoreTargets() as $f) {
        $rel = ltrim(substr($f, strlen(CODEX_ROOT)), '/\\');
        $raw = (string)file_get_contents($f);
        if ($raw === '') { $fail++; echo "  空文件: {$rel}\n"; continue; }
        $bakFile = $bak . '/' . $rel;
        if (!is_dir(dirname($bakFile))) { @mkdir(dirname($bakFile), 0700, true); }
        @copy($f, $bakFile);
        $key = cwJsonStoreKey($f);
        if ($key === null || !cwJsonStoreDbWrite($key, $raw)) {
            $fail++; echo "  写入数据库失败: {$rel}\n"; continue;
        }
        $ok++;
    }
    echo "完成：写入数据库 {$ok}，失败 {$fail}\n";
    echo "文件备份：Data/Backups/json-store-to-db-{$stamp}\n";
    exit($fail ? 1 : 0);
}

$ok = $fail = 0;
foreach (cwStoreDbKeysAll() as $key) {
    $raw = cwJsonStoreDbRead($key);
    if ($raw === '') { $fail++; echo "  空记录: {$key}\n"; continue; }
    $bakFile = $bak . '/' . $key;
    if (!is_dir(dirname($bakFile))) { @mkdir(dirname($bakFile), 0700, true); }
    @file_put_contents($bakFile, $raw);
    $path = cwJsonStorePath($key);
    $dir = dirname($path);
    if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
    $tmp = $path . '.tmp' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $raw) === false || !@rename($tmp, $path)) {
        @unlink($tmp); $fail++; echo "  写入文件失败: {$key}\n"; continue;
    }
    @chmod($path, 0600);
    $ok++;
}
echo "完成：写入文件 {$ok}，失败 {$fail}\n";
echo "数据库备份：Data/Backups/json-store-to-file-{$stamp}\n";
exit($fail ? 1 : 0);
