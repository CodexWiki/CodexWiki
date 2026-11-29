<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("不是命令行环境。\n"); }

$rows = [];

$rows[] = ['PHP 版本', PHP_VERSION, version_compare(PHP_VERSION, '8.1', '>=')];
$rows[] = ['GD 扩展', extension_loaded('gd') ? (gd_info()['GD Version'] ?? '已启用') : '未安装', extension_loaded('gd')];
$rows[] = ['  PNG 支持', extension_loaded('gd') && (gd_info()['PNG Support'] ?? false) ? '可用' : '缺失', extension_loaded('gd') && (gd_info()['PNG Support'] ?? false)];
$rows[] = ['  JPEG 支持', extension_loaded('gd') && (gd_info()['JPEG Support'] ?? false) ? '可用' : '缺失', extension_loaded('gd') && (gd_info()['JPEG Support'] ?? false)];
$rows[] = ['openssl 扩展', extension_loaded('openssl') ? '已启用' : '未启用', extension_loaded('openssl')];
$rows[] = ['sodium 扩展', extension_loaded('sodium') ? '已启用' : '未启用', extension_loaded('sodium')];
$rows[] = ['内置 openssl', is_file(false) ? '' : (is_file(dirname(__DIR__) . '/runtime/openssl/openssl') ? '已打包' : '未打包（可运行 tools/bundle-openssl.sh）'), is_file(dirname(__DIR__) . '/runtime/openssl/openssl')];

echo "CodexWiki 环境自检\n";
echo str_repeat('-', 56), "\n";
foreach ($rows as $r) {
    printf("%-20s %-24s %s\n", $r[0], $r[1], $r[2] ? '[OK]' : '[注意]');
}
echo str_repeat('-', 56), "\n";
echo "提示：GD 与 openssl 由 PHP 自带，无需单独下载。\n";
