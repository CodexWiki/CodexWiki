#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit("不是命令行环境。\n"); }

/**
 * 语言包完整性审计。
 * 检查 191 个语言/方言包：608 个键是否齐全、占位符是否与英文基准一致、
 * 是否残留 <unk>、空值，以及非汉字语言是否混入中文。
 * 用法：php tools/lang-audit.php [--json]
 */
$root = dirname(__DIR__);
$base = require $root . '/Languages/packs/zh-hans.php';
$en   = require $root . '/Languages/packs/en.php';
$hanAllowed = ['zh-hans','zh-hant','zh-hk','zh-tw','ja','yue','nan','wuu','hak'];

$fails = [];
$stats = ['packs' => 0, 'keys' => count($base), 'missing' => 0, 'empty' => 0, 'place' => 0, 'han' => 0, 'unk' => 0];
$details = [];

foreach (glob($root . '/Languages/packs/*.php') as $f) {
    $code = basename($f, '.php');
    $p = require $f;
    if (!is_array($p)) { $fails[] = "$code: 不是数组"; continue; }
    $stats['packs']++;
    $row = ['code'=>$code,'missing'=>0,'empty'=>0,'place'=>0,'han'=>0,'unk'=>0];
    foreach ($en as $k => $baseVal) {
        if (!array_key_exists($k, $p)) { $row['missing']++; continue; }
        $v = (string)$p[$k];
        if (trim($v) === '') { $row['empty']++; continue; }
        if (strpos($v, '<unk>') !== false) { $row['unk']++; }
        preg_match_all('/%(?:\d+\$)?[sd]/', (string)$baseVal, $m1);
        preg_match_all('/%(?:\d+\$)?[sd]/', $v, $m2);
        if ($m1[0] !== $m2[0]) { $row['place']++; }
        if (!in_array($code, $hanAllowed, true) && preg_match('/[\x{4e00}-\x{9fff}]/u', $v)) { $row['han']++; }
    }
    foreach (['missing','empty','place','han','unk'] as $k) { $stats[$k] += $row[$k]; }
    if ($row['missing'] || $row['empty'] || $row['place'] || $row['han'] || $row['unk']) {
        $fails[] = $row;
    }
    $details[] = $row;
}

if (in_array('--json', $argv, true)) {
    echo json_encode(['stats'=>$stats,'fails'=>$fails], JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT), "\n";
} else {
    echo "语言包：{$stats['packs']} 个 · 基准键 {$stats['keys']} 个\n";
    echo "缺失 {$stats['missing']} · 空值 {$stats['empty']} · 占位符错位 {$stats['place']} · 中文残留 {$stats['han']} · <unk> {$stats['unk']}\n";
    if ($fails) {
        foreach ($fails as $r) {
            echo "  [失败] {$r['code']}：缺 {$r['missing']} 空 {$r['empty']} 占位 {$r['place']} 中文 {$r['han']} unk {$r['unk']}\n";
        }
    } else {
        echo "全部通过：{$stats['packs']} 个语言/方言包逐键覆盖完整，无占位符错位。\n";
    }
}
exit($fails ? 1 : 0);
