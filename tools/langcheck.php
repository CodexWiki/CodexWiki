<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅限命令行运行\n");
}

define('CODEX_ROOT', dirname(__DIR__));
$packDir = CODEX_ROOT . '/Languages/packs';

function langLoad(string $file): array
{
    if (!is_file($file)) { return []; }
    $data = @include $file;
    return is_array($data) ? $data : [];
}

function langSave(string $file, string $code, array $data, array $fallbackKeys = []): void
{
    $lines = ["<?php", "// CodexWiki language pack: " . $code, 'return ['];
    foreach ($data as $k => $v) {

        if ($fallbackKeys && $k === $fallbackKeys[0]) {
            $lines[] = "    // --- 以下键暂用英文，待母语者校对 ---";
        }
        $v = str_replace(["\\", "'"], ["\\\\", "\\'"], (string)$v);
        $lines[] = "    '" . $k . "' => '" . $v . "',";
    }
    $lines[] = '];';
    file_put_contents($file, implode("\n", $lines) . "\n");
}

$base = langLoad($packDir . '/en.php');
if (!$base) {
    fwrite(STDERR, "英文语言包读取失败，无法确定基准键集\n");
    exit(1);
}
$keys = array_keys($base);

$packs = [];
foreach (glob($packDir . '/*.php') ?: [] as $f) {
    $code = basename($f, '.php');
    if ($code === 'en') { continue; }
    $packs[$code] = langLoad($f);
}
ksort($packs);

$report = [];
foreach ($packs as $code => $data) {
    $missing = array_values(array_diff($keys, array_keys($data)));
    $report[$code] = [
        'code'    => $code,
        'total'   => count($keys),
        'present' => count($data),
        'missing' => $missing,
        'pct'     => round(count($data) / max(1, count($keys)) * 100, 1),
    ];
}

if (in_array('--json', $argv, true)) {
    echo json_encode(['base_keys' => count($keys), 'packs' => array_values($report)],
        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
    exit(0);
}

if (in_array('--fill', $argv, true)) {
    $filled = 0;
    foreach ($report as $code => $r) {
        if (!$r['missing']) { continue; }
        $file = $packDir . '/' . $code . '.php';
        $data = $packs[$code];
        foreach ($r['missing'] as $k) {
            $data[$k] = $base[$k] ?? '';
        }
        langSave($file, $code, $data, $r['missing']);
        $filled++;
        echo str_pad($code, 8), " 补齐 ", count($r['missing']), " 键\n";
    }
    echo $filled === 0 ? "所有语言包都已完整\n" : "共处理 {$filled} 个语言包\n";
    exit(0);
}

echo "基准键集：", count($keys), " 个（以 en.php 为准）\n";
echo str_repeat('=', 52), "\n";
printf("%-8s %6s %6s %8s\n", '语言', '已有', '缺失', '覆盖率');
foreach ($report as $r) {
    printf("%-8s %6d %6d %7.1f%%\n", $r['code'], $r['present'], count($r['missing']), $r['pct']);
}

$full = count(array_filter($report, fn($r) => !$r['missing']));
echo "\n完整语言包：{$full} / ", count($report), "\n";
echo "平均覆盖率：", round(array_sum(array_column($report, 'pct')) / max(1, count($report)), 1), "%\n";
