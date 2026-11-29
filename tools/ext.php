<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("不是命令行环境。\n"); }


define('CODEX_ROOT', dirname(__DIR__));

$cmd = $argv[1] ?? 'list';
$name = $argv[2] ?? '';
$stateFile = CODEX_ROOT . '/Data/System/engine_extensions.json';
$state = [];
if (is_file($stateFile)) {
    $d = json_decode((string)file_get_contents($stateFile), true);
    if (is_array($d) && is_array($d['enabled'] ?? null)) { $state = $d['enabled']; }
}
$dirs = [];
foreach (glob(CODEX_ROOT . '/Code/Builtin/*', GLOB_ONLYDIR) ?: [] as $d) {
    $m = json_decode((string)@file_get_contents($d . '/extension.json'), true);
    if (is_array($m) && (($m['engine'] ?? '') === 'codexwiki')) { $dirs[] = $d; }
}

function loadManifest(string $dir): array
{
    $name = basename($dir);
    $f = $dir . '/extension.json';
    if (!is_file($f)) { return [$name, null, '缺少 extension.json']; }
    $m = json_decode((string)file_get_contents($f), true);
    if (!is_array($m)) { return [$name, null, 'JSON 解析失败']; }
    if (($m['engine'] ?? '') !== 'codexwiki') { return [$name, null, 'engine 字段必须是 codexwiki']; }
    if ((string)($m['name'] ?? '') !== $name) { return [$name, null, 'name 与目录名不一致']; }
    if ((int)($m['version'] ?? 0) < 0) { return [$name, null, 'version 非法']; }
    foreach ((array)($m['autoload'] ?? []) as $rel) {
        if (!is_file($dir . '/' . ltrim((string)$rel, '/'))) { return [$name, null, '类文件缺失 ' . $rel]; }
    }
    return [$name, $m, null];
}

switch ($cmd) {
    case 'list':
        printf("%-16s %-8s %-9s %s\n", '名称', '版本', '状态', '说明');
        foreach ($dirs as $d) {
            [$n, $m, $err] = loadManifest($d);
            if ($err) { printf("%-16s %s\n", $n, '✗ ' . $err); continue; }
            $on = ($state[$n] ?? true) && (($m['enabled'] ?? true) !== false);
            printf("%-16s %-8s %-9s %s\n", $n, (string)($m['version'] ?? '—'), $on ? '启用' : '停用',
                mb_substr((string)($m['description'] ?? ''), 0, 50, 'UTF-8'));
        }
        break;

    case 'check':
        $bad = 0;
        foreach ($dirs as $d) {
            [$n, , $err] = loadManifest($d);
            if ($err) { $bad++; echo "✗ {$n}：{$err}\n"; }
        }
        echo $bad ? "引擎扩展清单有 $bad 个问题\n" : "引擎扩展清单校验通过；旧式/根目录扩展的钩子与回调由运行时注册器校验，请看扩展管理页告警。\n";
        break;

    case 'enable':
    case 'disable':
        if ($name === '' || !is_dir(CODEX_ROOT . '/Code/Builtin/' . $name)) {
            fwrite(STDERR, "找不到扩展：$name\n"); exit(1);
        }
        $state[$name] = ($cmd === 'enable');
        @mkdir(dirname($stateFile), 0775, true);
        file_put_contents($stateFile, json_encode(['enabled' => $state], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        echo "$name 已" . ($cmd === 'enable' ? '启用' : '停用') . "，刷新页面生效\n";
        break;

    default:
        fwrite(STDERR, "用法：php tools/ext.php list|check|enable|disable <名称>\n");
        exit(1);
}
