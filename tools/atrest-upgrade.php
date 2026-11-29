<?php

if (PHP_SAPI !== 'cli') { exit("仅限命令行运行\n"); }

define('CODEX_ROOT', dirname(__DIR__));
require_once CODEX_ROOT . '/Code/atrest.php';

$cmd = $argv[1] ?? 'upgrade';

function cwRekeyFiles(): array
{
    $out = [];
    foreach (['Data/Revisions/Wikiword', 'Data/Revisions/history'] as $dir) {
        $base = CODEX_ROOT . '/' . $dir;
        if (!is_dir($base)) { continue; }
        foreach (glob($base . '/*.g') ?: [] as $f) { $out[] = $f; }
    }
    return $out;
}

$files = cwRekeyFiles();

if ($cmd === 'status') {
    $v1 = $v2 = 0;
    foreach ($files as $f) {
        $raw = (string)file_get_contents($f);
        if (str_starts_with($raw, 'CWAES2:')) { $v2++; }
        elseif (str_starts_with($raw, 'CWAES1:')) { $v1++; }
    }
    echo "CWAES1（主密钥直加密）: {$v1}\n";
    echo "CWAES2（子密钥）      : {$v2}\n";
    exit(0);
}

if (!$files) { exit("没有找到词条文件\n"); }

$stamp = date('Ymd-His');
$bak = CODEX_ROOT . '/Data/Backups/rekey-' . $stamp;
@mkdir($bak, 0755, true);
foreach ($files as $f) {
    @copy($f, $bak . '/' . basename($f));
}
echo "备份: Data/Backups/rekey-{$stamp}（" . count($files) . " 个文件）\n";

$ok = $skip = $fail = 0;
foreach ($files as $f) {
    $raw = (string)file_get_contents($f);
    if (str_starts_with($raw, 'CWAES2:')) { $skip++; continue; }

    $plain = cwPageDecode($raw);
    if ($plain === false) {
        echo "  解码失败，跳过: " . basename($f) . "\n";
        $fail++;
        continue;
    }

    $new = cwPageEncode((string)$plain);
    if ($new === '' || !str_starts_with($new, 'CWAES2:')) {
        echo "  重新编码失败，跳过: " . basename($f) . "\n";
        $fail++;
        continue;
    }

    
    if (cwPageDecode($new) !== (string)$plain) {
        echo "  回读校验不一致，保留原文件: " . basename($f) . "\n";
        $fail++;
        continue;
    }

    $tmp = $f . '.rekey';
    if (@file_put_contents($tmp, $new) !== false && @rename($tmp, $f)) {
        $ok++;
    } else {
        @unlink($tmp);
        $fail++;
    }
}

echo "升级完成：成功 {$ok}，已是新格式 {$skip}，失败 {$fail}\n";
