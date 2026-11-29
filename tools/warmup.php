<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/warmup';
$_SERVER['HTTP_HOST'] = 'localhost';
ob_start();
require __DIR__ . '/../start.php';
while (ob_get_level() > 0) { ob_end_clean(); }

$q = trim((string)($argv[1] ?? 'test'));
$driver = $GLOBALS['driver'] ?? null;
if (!is_object($driver)) {
    fwrite(STDERR, "驱动未初始化\n");
    exit(1);
}

$t0 = hrtime(true);
$count = method_exists($driver, 'countPages') ? (int)$driver->countPages() : 0;
$hits = method_exists($driver, 'search') ? $driver->search($q) : [];
$first = is_array($hits) && $hits ? (string)$hits[0] : '';
$text = $first !== '' ? (string)$driver->readPage($first) : '';
$ms = (hrtime(true) - $t0) / 1e6;
echo '预热完成：', $count, ' 个词条，查询「', $q, '」返回 ', count((array)$hits), ' 条，读取 ',
    $first, ' ', strlen($text), ' 字节，耗时 ', round($ms, 1), " ms\n";
