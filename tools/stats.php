<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅限命令行运行\n");
}

define('CODEX_ROOT', dirname(__DIR__));

require_once CODEX_ROOT . '/Code/errors.php';
require_once CODEX_ROOT . '/Code/functions.php';
require_once CODEX_ROOT . '/Code/crypto.php';
require_once CODEX_ROOT . '/Code/atrest.php';
require_once CODEX_ROOT . '/Code/textutil.php';
require_once CODEX_ROOT . '/Code/pagestats.php';
require_once CODEX_ROOT . '/Code/config.php';

$cfg = cwLoadConfig();

$driverType = (string)($cfg['driver'] ?? 'file');
require_once CODEX_ROOT . '/Drivers/DriverInterface.php';
if ($driverType === 'file') {
    require_once CODEX_ROOT . '/Drivers/FileDriver.php';
    $driver = new FileDriver($cfg);
} elseif ($driverType === 'sqlite') {
    require_once CODEX_ROOT . '/Drivers/SqliteDriver.php';
    $driver = new SqliteDriver($cfg);
} else {
    require_once CODEX_ROOT . '/Drivers/SqlDriver.php';
    $driver = new SqlDriver($cfg);
}

$days = 30;
foreach ($argv as $a) {
    if (preg_match('/^--days=(\d+)$/', $a, $m)) { $days = max(1, min(365, (int)$m[1])); }
}

$ov   = cwStatsOverview($driver);
$top  = cwStatsTopEditors($driver, $days);
$daily = cwStatsDailyEdits($days);
$cats = cwStatsCategories($driver);

if (in_array('--json', $argv, true)) {
    echo json_encode([
        'overview'   => $ov,
        'topEditors' => $top,
        'dailyEdits' => $daily,
        'categories' => $cats,
        'generated'  => date('c'),
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

echo "CodexWiki 统计报告\n";
echo str_repeat('=', 40), "\n";
echo "词条数      ", $ov['pages'], "\n";
echo "编辑次数    ", $ov['edits'], "\n";
echo "图片数      ", $ov['images'], "（", round($ov['imageBytes'] / 1048576, 2), " MB）\n";
echo "正文字数    ", $ov['chars'], "（平均每篇 ", $ov['byteswap'], " 字）\n";
echo "注册账号    ", $ov['users'], "\n";
echo "\n命名空间分布\n";
echo cwStatsAsciiChart($ov['namespaces'], 30), "\n";

if ($ov['longest']['title'] !== '') {
    echo "\n最长词条：", $ov['longest']['title'], "（", $ov['longest']['chars'], " 字）\n";
}
if ($ov['newest']['title'] !== '') {
    echo "最近更新：", $ov['newest']['title'], "（", date('Y-m-d H:i', $ov['newest']['time']), "）\n";
}

echo "\n近 ", $days, " 天编辑曲线\n";
echo cwStatsAsciiChart($daily, 30), "\n";

if ($top) {
    echo "\n编辑排行（近 ", $days, " 天）\n";
    $i = 1;
    foreach ($top as $r) {
        printf("  %2d. %-16s %4d 次\n", $i++, $r['user'], $r['edits']);
    }
}

if ($cats) {
    echo "\n分类分布\n";
    echo cwStatsAsciiChart(array_slice($cats, 0, 12, true), 30), "\n";
}

echo "\n报告生成于 ", date('Y-m-d H:i:s'), "\n";
