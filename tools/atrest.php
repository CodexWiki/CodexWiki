<?php


if (PHP_SAPI !== 'cli') { exit("仅限命令行运行\n"); }

define('CODEX_ROOT', dirname(__DIR__));
require_once CODEX_ROOT . '/Code/atrest.php';

$cmd = $argv[1] ?? 'status';

function cwAtrestScan(): array
{
    $out = ['encrypted' => [], 'plain' => [], 'broken' => []];
    foreach ([CODEX_ROOT . '/Data/Revisions/Wikiword', CODEX_ROOT . '/Data/Revisions/history'] as $dir) {
        foreach (glob($dir . '/*.g') ?: [] as $f) {
            $raw = (string)@file_get_contents($f);
            if ($raw === '') { $out['broken'][] = $f; continue; }
            if (cwAtRestIsEncrypted($raw)) { $out['encrypted'][] = $f; continue; }
            if (@gzdecode($raw) !== false) { $out['plain'][] = $f; continue; }
            $out['broken'][] = $f;
        }
    }
    return $out;
}

if ($cmd === 'status') {
    $s = cwAtrestScan();
    echo "算法          : " . cwAtRestAlgo() . "\n";
    $mkF = function_exists('cwMasterKeyFile')
        ? cwMasterKeyFile()
        : CODEX_ROOT . '/Data/System/SHA256';
    echo "主密钥        : " . (is_file($mkF) ? '已设置（' . basename($mkF) . '）' : '缺失') . "\n";
    echo "已加密文件    : " . count($s['encrypted']) . "\n";
    echo "仍是明文      : " . count($s['plain']) . "\n";
    echo "无法识别      : " . count($s['broken']) . "\n";
    exit(0);
}

if ($cmd === 'migrate') {
    $s = cwAtrestScan();
    if (!$s['plain']) { echo "没有需要迁移的文件。\n"; exit(0); }

    $stamp  = date('Ymd-His');
    $backup = CODEX_ROOT . '/Data/Backups/atrest-' . $stamp;
    @mkdir($backup, 0775, true);

    $ok = 0; $fail = 0;
    foreach ($s['plain'] as $f) {
        $raw = (string)@file_get_contents($f);
        $plain = @gzdecode($raw);
        if ($plain === false) { $fail++; continue; }

        $rel = str_replace(CODEX_ROOT . '/', '', $f);
        $dst = $backup . '/' . str_replace('/', '_', $rel);
        @copy($f, $dst);

        $tmp = $f . '.tmp' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, cwPageEncode($plain), LOCK_EX) === false) { $fail++; continue; }
        if (!@rename($tmp, $f)) { @unlink($tmp); $fail++; continue; }
        $ok++;
    }

    echo "迁移完成：成功 {$ok} 个，失败 {$fail} 个\n";
    echo "原文件备份于 Data/Backups/atrest-{$stamp}/\n";
    exit(0);
}

if ($cmd === 'decrypt') {
    $s = cwAtrestScan();
    if (!$s['encrypted']) { echo "没有加密文件，无需还原。\n"; exit(0); }

    $stamp  = date('Ymd-His');
    $backup = CODEX_ROOT . '/Data/Backups/atrest-plain-' . $stamp;
    @mkdir($backup, 0775, true);

    $ok = 0; $fail = 0;
    foreach ($s['encrypted'] as $f) {
        $raw = (string)@file_get_contents($f);
        $plain = cwPageDecode($raw);
        if ($plain === false) { $fail++; continue; }

        $rel = str_replace(CODEX_ROOT . '/', '', $f);
        @copy($f, $backup . '/' . str_replace('/', '_', $rel));

        $tmp = $f . '.tmp' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, gzencode($plain), LOCK_EX) === false) { $fail++; continue; }
        if (!@rename($tmp, $f)) { @unlink($tmp); $fail++; continue; }
        $ok++;
    }
    echo "还原完成：成功 {$ok} 个，失败 {$fail} 个\n";
    echo "密文备份于 Data/Backups/atrest-plain-{$stamp}/\n";
    exit(0);
}

echo "用法: php tools/atrest.php status|migrate|decrypt\n";
