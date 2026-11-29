<?php
declare(strict_types=1);

/**
 * 把文件存储中的历史修订导入数据库，保留原修订时间、作者和摘要。
 * 只在 driver=sqlite/mysql 时运行；已存在的修订会跳过。
 *
 * 用法：php tools/history-file-to-db.php
 */

if (PHP_SAPI !== 'cli') { exit("仅限命令行运行\n"); }
define('CODEX_ROOT', dirname(__DIR__));
ob_start();
require CODEX_ROOT . '/Code/bootstrap.php';
ob_end_clean();

if (!cwMetricDbMode()) {
    fwrite(STDERR, "当前不是数据库驱动，先把 driver 改成 sqlite 或 mysql。\n");
    exit(1);
}
require_once CODEX_ROOT . '/Drivers/FileDriver.php';

$cfg = (array)($GLOBALS['cfg'] ?? []);
$file = new FileDriver($cfg);
$db = $GLOBALS['driver'];
if (!method_exists($db, 'importRevision')) {
    fwrite(STDERR, "当前驱动不支持历史导入。\n");
    exit(1);
}

$n = $skip = 0;
foreach ($file->listPages() as $row) {
    $title = (string)($row['title'] ?? '');
    if ($title === '') { continue; }
    foreach ($file->revisionMeta($title) as $meta) {
        $rev = (int)($meta['rev'] ?? 0);
        $content = $rev > 0 ? $file->readRevision($title, $rev) : '';
        if ($content === '') { $skip++; continue; }
        if ($db->importRevision($title, $content, (string)($meta['author'] ?? ''), (string)($meta['summary'] ?? ''), (int)($meta['time'] ?? $rev))) {
            $n++;
            echo "OK  {$title}  rev={$rev}\n";
        } else {
            $skip++;
            echo "SKIP {$title}  rev={$rev}\n";
        }
    }
}

echo "历史修订导入完成：{$n} 条，跳过 {$skip} 条\n";
