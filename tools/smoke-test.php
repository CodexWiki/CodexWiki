<?php
declare(strict_types=1);

/**
 * CodexWiki 冒烟测试（只读，不发写请求）
 * 用法：
 *   php tools/smoke-test.php
 *   php tools/smoke-test.php https://example.com
 */

$base = rtrim((string)($argv[1] ?? 'http://127.0.0.1:8090'), '/');

$cases = [
    ['GET', '/?r=home', 200, '首页'],
    ['GET', '/?r=top&type=hot', 200, 'Top 榜'],
    ['GET', '/?r=allpages', 200, '所有页面'],
    ['GET', '/?r=community', 200, '社区列表'],
    ['GET', '/?r=view&page=' . rawurlencode('首页'), 200, '词条页'],
    ['GET', '/?r=login', 200, '登录页'],
    ['GET', '/?r=search&q=' . rawurlencode('wiki'), 200, '搜索页'],
    ['GET', '/install.php', [403, 404], '安装入口已关闭'],
];

function cwSmokeFetch(string $url): array
{
    $ctx = stream_context_create([
        'http' => [
            'method'        => 'GET',
            'timeout'       => 15,
            'ignore_errors' => true,
            'header'        => "User-Agent: CodexWiki-Smoke/1.0\r\nAccept: text/html\r\n",
        ],
    ]);
    $body = @file_get_contents($url, false, $ctx);
    $headers = $http_response_header ?? [];
    $status = 0;
    foreach ($headers as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) { $status = (int)$m[1]; }
    }
    return [$status, (string)$body];
}

$fail = 0;
foreach ($cases as [$method, $path, $expect, $label]) {
    [$status, $body] = cwSmokeFetch($base . $path);
    $expects = (array)$expect;
    $ok = in_array($status, $expects, true) && $body !== '';
    printf("%s %-32s %s 期望 %s 实际 %d\n", $ok ? 'PASS' : 'FAIL', $label, $path, implode('/', $expects), $status);
    if (!$ok) { $fail++; }
}

[$status, $home] = cwSmokeFetch($base . '/?r=home');
if ($status === 200) {
    if (str_contains($home, '存储驱动：文件')) {
        echo "FAIL 首页仍输出“存储驱动：文件”\n";
        $fail++;
    }
    if (!str_contains($home, 'Powered by CodexWiki')) {
        echo "WARN 首页页脚徽章文字缺失（徽章可能被误删）\n";
    }
}

echo $fail === 0 ? "\n全部通过\n" : "\n失败 {$fail} 项\n";
exit($fail === 0 ? 0 : 1);
