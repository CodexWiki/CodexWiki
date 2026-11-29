<?php
declare(strict_types=1);

/**
 * 把旧的文件分片统计导入数据库，保留浏览数和点赞人。
 * 只在 driver=sqlite/mysql 时运行，可重复执行（按总数覆盖，不累加）。
 *
 * 用法：php tools/metrics-file-to-db.php
 */

if (PHP_SAPI !== 'cli') { exit("仅限命令行运行\n"); }
define('CODEX_ROOT', dirname(__DIR__));
ob_start();
require CODEX_ROOT . '/Code/bootstrap.php';
ob_end_clean();
require_once CODEX_ROOT . '/Code/metrics.php';

if (!cwMetricDbMode()) {
    fwrite(STDERR, "当前不是数据库驱动，先把 driver 改成 sqlite 或 mysql。\n");
    exit(1);
}

$data = [];

foreach (glob(CODEX_ROOT . '/Data/Metrics/Views/*/index.g') ?: [] as $f) {
    $d = cwReadJson($f);
    $subject = (string)($d['subject'] ?? '');
    if ($subject === '') { continue; }
    $data[$subject]['views'] = max(0, (int)($d['total'] ?? 0));
}

$registryFile = CODEX_ROOT . '/Data/Metrics/Likes/registry.g';
$registry = is_file($registryFile) ? cwReadJson($registryFile) : [];
foreach ((array)($registry['subjects'] ?? []) as $subject => $row) {
    $subject = (string)$subject;
    if ($subject === '') { continue; }
    $data[$subject]['likes'] = max(0, (int)($row['total'] ?? 0));
}

foreach (glob(CODEX_ROOT . '/Data/Metrics/Likes/*') ?: [] as $dir) {
    if (!is_dir($dir)) { continue; }
    $hash = basename($dir);
    foreach (glob($dir . '/*.g') ?: [] as $f) {
        if (basename($f) === 'index.g' || basename($f) === 'registry.g') { continue; }
        $block = cwReadJson($f);
        $subject = '';
        foreach ($data as $s => $row) {
            if (cwMetricHash($s) === $hash) { $subject = $s; break; }
        }
        if ($subject === '') { continue; }
        foreach ((array)($block['items'] ?? []) as $it) {
            $u = (string)($it['u'] ?? '');
            if ($u !== '') { $data[$subject]['voters'][$u] = 'like'; }
        }
    }
}

$n = 0;
foreach ($data as $subject => $row) {
    cwMetricDbImportSubject(
        (string)$subject,
        max(0, (int)($row['views'] ?? 0)),
        max(0, (int)($row['likes'] ?? 0)),
        (array)($row['voters'] ?? [])
    );
    printf("%s  views=%d likes=%d voters=%d\n", $subject, (int)($row['views'] ?? 0), (int)($row['likes'] ?? 0), count((array)($row['voters'] ?? [])));
    $n++;
}

echo "已导入 {$n} 个统计主体\n";
