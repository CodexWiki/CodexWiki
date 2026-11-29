#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("不是命令行环境。\n");
}

$root = dirname(__DIR__);
@date_default_timezone_set(getenv('TZ') ?: 'Asia/Shanghai');
$rulesFile = $root . '/Data/System/protectrules.json';
$histFile  = $root . '/Data/System/protectrules-history.json';

function prDefaults(): array
{
    return [
        ['level' => 'full', 'pattern' => '首页'],
        ['level' => 'full', 'pattern' => '特殊页面'],
        ['level' => 'full', 'pattern' => '隐私政策'],
        ['level' => 'full', 'pattern' => '免责声明'],
        ['level' => 'full', 'pattern' => '使用条款'],
        ['level' => 'full', 'pattern' => '关于CodexWiki'],
        ['level' => 'semi', 'pattern' => '模板:*'],
        ['level' => 'semi', 'pattern' => '帮助:*'],
    ];
}

function prRead(string $file, array $fallback = []): array
{
    if (!is_file($file)) { return $fallback; }
    $d = json_decode((string)@file_get_contents($file), true);
    return is_array($d) ? array_values($d) : $fallback;
}

function prWrite(string $file, array $data): bool
{
    $dir = dirname($file);
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    $json = json_encode(array_values($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (!is_string($json)) { return false; }
    if (@file_put_contents($file, $json, LOCK_EX) === false) { return false; }
    @chmod($file, 0600);
    return true;
}

function prUsage(): void
{
    echo "用法：\n";
    echo "  php tools/protect-rules.php list\n";
    echo "  php tools/protect-rules.php add --level=full|semi --pattern=标题 --confirm\n";
    echo "  php tools/protect-rules.php undo --confirm\n";
    echo "\n规则只能新增；没有删除命令。要删掉刚加的一条，用 undo 撤销。\n";
}

$cmd = (string)($argv[1] ?? '');
$level = '';
$pattern = '';
$confirm = false;
foreach (array_slice($argv, 2) as $arg) {
    if (str_starts_with($arg, '--level=')) { $level = substr($arg, 8); }
    if (str_starts_with($arg, '--pattern=')) { $pattern = substr($arg, 10); }
    if ($arg === '--confirm') { $confirm = true; }
}

$rules = prRead($rulesFile, prDefaults());
$hist  = prRead($histFile);

if ($cmd === 'list') {
    if ($rules === []) { echo "没有规则。\n"; exit(0); }
    foreach ($rules as $i => $r) {
        printf("%2d. %-5s %s\n", $i + 1, (string)($r['level'] ?? ''), (string)($r['pattern'] ?? ''));
    }
    exit(0);
}

if ($cmd === 'add') {
    if (!$confirm) { fwrite(STDERR, "没有加 --confirm，未修改任何数据。\n"); exit(1); }
    if (!in_array($level, ['full', 'semi'], true)) { fwrite(STDERR, "级别只能是 full 或 semi。\n"); exit(1); }
    $pattern = trim($pattern);
    if ($pattern === '') { fwrite(STDERR, "标题不能为空。\n"); exit(1); }
    foreach ($rules as $r) {
        if ((string)($r['level'] ?? '') === $level && (string)($r['pattern'] ?? '') === $pattern) {
            fwrite(STDERR, "这条规则已经存在，没有重复添加。\n"); exit(1);
        }
    }
    $rules[] = ['level' => $level, 'pattern' => $pattern];
    if (!prWrite($rulesFile, $rules)) { fwrite(STDERR, "写入规则失败。\n"); exit(1); }
    $hist[] = ['action' => 'add', 'level' => $level, 'pattern' => $pattern, 'time' => time(), 'undone' => false];
    prWrite($histFile, $hist);
    echo "已添加：{$level} {$pattern}\n";
    exit(0);
}

if ($cmd === 'undo') {
    if (!$confirm) { fwrite(STDERR, "没有加 --confirm，未修改任何数据。\n"); exit(1); }
    for ($i = count($hist) - 1; $i >= 0; $i--) {
        if (($hist[$i]['action'] ?? '') !== 'add' || !empty($hist[$i]['undone'])) { continue; }
        $l = (string)($hist[$i]['level'] ?? '');
        $p = (string)($hist[$i]['pattern'] ?? '');
        for ($j = count($rules) - 1; $j >= 0; $j--) {
            if ((string)($rules[$j]['level'] ?? '') === $l && (string)($rules[$j]['pattern'] ?? '') === $p) {
                array_splice($rules, $j, 1);
                if (!prWrite($rulesFile, $rules)) { fwrite(STDERR, "写入规则失败。\n"); exit(1); }
                break;
            }
        }
        $hist[$i]['undone'] = true;
        $hist[$i]['undo_time'] = time();
        prWrite($histFile, $hist);
        echo "已撤销：{$l} {$p}\n";
        exit(0);
    }
    fwrite(STDERR, "没有可撤销的新增规则。\n");
    exit(1);
}

prUsage();
exit(1);
