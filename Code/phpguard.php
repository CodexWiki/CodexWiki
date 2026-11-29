<?php
declare(strict_types=1);


function cwPhpSecurityAudit(?string $version = null): array
{
    $v = $version ?? PHP_VERSION;
    $p = explode('.', $v);
    $branch = ($p[0] ?? '0') . '.' . ($p[1] ?? '0');

    
    $floors = [
        '8.5' => ['8.5.0',  '当前开发分支，暂无公开高危'],
        '8.4' => ['8.4.1',  'CVE-2024-11233 等早期漏洞'],
        '8.3' => ['8.3.14', 'CVE-2024-8925 / 8926 / 8927 等'],
        '8.2' => ['8.2.29', 'CVE-2025 年内多个修复'],
        '8.1' => ['8.1.31', 'CVE-2024-4577（Windows CGI 参数注入，可远程执行）'],
        '8.0' => ['8.0.30', '分支已于 2023-11 停止安全支持'],
        '7.4' => ['7.4.33', '分支已于 2022-11 停止安全支持'],
    ];

    if (!isset($floors[$branch])) {
        return [
            'ok'     => false,
            'version'=> $v,
            'reason' => 'PHP ' . $branch . ' 不在受支持范围内，请升级到 8.1 以上。',
        ];
    }

    [$min, $note] = $floors[$branch];

    if (version_compare($branch, '8.1', '<')) {
        return [
            'ok'     => false,
            'version'=> $v,
            'reason' => 'PHP ' . $branch . ' 已停止安全维护（' . $note . '），存在不会再有补丁的高危漏洞，拒绝安装。',
        ];
    }

    if (version_compare($v, $min, '<')) {
        return [
            'ok'     => false,
            'version'=> $v,
            'reason' => 'PHP ' . $v . ' 低于分支最低安全版本 ' . $min . '，存在已知高危漏洞（' . $note . '），拒绝安装。请升级到 ' . $min . ' 或更高。',
        ];
    }

    return [
        'ok'     => true,
        'version'=> $v,
        'reason' => 'PHP ' . $v . ' 在安全支持范围内（分支最低安全版本 ' . $min . '）。',
    ];
}
