<?php

if (PHP_SAPI !== 'cli') { exit("仅限命令行运行\n"); }

define('CODEX_ROOT', dirname(__DIR__));
require_once CODEX_ROOT . '/Code/crypto.php';
require_once CODEX_ROOT . '/Code/atrest.php';
require_once CODEX_ROOT . '/Code/functions.php';

$targets = [
    'Data/Users/users.json',
    'Data/Users/UserSettings',
    'Data/Users/Devices',
    'Data/Users/BanUserLog',
    'Data/Watchlist',
    'Data/Discussions',
    'Data/Reactions',
];

$files = [];
foreach ($targets as $rel) {
    $path = CODEX_ROOT . '/' . $rel;
    if (is_file($path) && str_ends_with($path, '.json')) {
        $files[] = $path;
        continue;
    }
    if (!is_dir($path)) { continue; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && str_ends_with($f->getFilename(), '.json')) {
            $files[] = $f->getPathname();
        }
    }
}

$files = array_values(array_unique($files));
sort($files);

if (!$files) { exit("没有需要迁移的 JSON 文件\n"); }

$stamp = date('Ymd-His');
$bak = CODEX_ROOT . '/Data/Backups/json-aes-' . $stamp;
@mkdir($bak, 0700, true);

$skip = $ok = $fail = 0;
foreach ($files as $f) {
    $rel = ltrim(substr($f, strlen(CODEX_ROOT)), '/\\');
    $raw = (string)@file_get_contents($f);
    if (str_starts_with($raw, CW_JSON_MAGIC)) {
        $skip++;
        continue;
    }

    $bakFile = $bak . '/' . $rel;
    if (!is_dir(dirname($bakFile))) { @mkdir(dirname($bakFile), 0700, true); }
    @copy($f, $bakFile);

    $data = cwReadJson($f);
    if (!is_array($data)) {
        echo "  读取失败，跳过: {$rel}\n";
        $fail++;
        continue;
    }

    if (!cwSaveJson($f, $data)) {
        echo "  写入失败: {$rel}" . (isset($GLOBALS['cwJsonError']) ? ' · ' . $GLOBALS['cwJsonError'] : '') . "\n";
        $fail++;
        continue;
    }

    $check = cwReadJson($f);
    if (!is_array($check)) {
        echo "  回读失败: {$rel}\n";
        $fail++;
        continue;
    }

    echo "  AES-256: {$rel}\n";
    $ok++;
}

echo "\n完成：加密 {$ok}，已是新格式 {$skip}，失败 {$fail}\n";
echo "备份目录：Data/Backups/json-aes-{$stamp}\n";
