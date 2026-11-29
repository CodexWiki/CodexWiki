#!/usr/bin/env php
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("不是命令行环境。\n");
}

$root = dirname(__DIR__);
$file = $root . '/Data/Users/users.json';
if (!defined('CODEX_ROOT')) { define('CODEX_ROOT', $root); }
require_once $root . '/Code/crypto.php';
require_once $root . '/Code/atrest.php';
require_once $root . '/Code/jsonstore.php';

$GROUPS = [
    'guest'  => '访客   （只读）',
    'user'   => '用户   （编辑 / 讨论 / 上传）',
    'editor' => '编辑者 （+ 移动词条）',
    'auditor' => '审核员 （举报 / 封号 / IP 黑名单）',
    'sysop'  => '管理员 （全部权限）',
];

function loadUsers(string $file): array
{
    if (!cwJsonStoreExists($file)) return [];
    $raw = cwJsonStoreRead($file);
    if (cwAtRestIsEncrypted($raw)) { $raw = cwAtRestDecode($raw); }
    $u = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($u)) return [];
    foreach ($u as $n => $row) {
        if (is_array($row) && isset($row['uid'])) { $u[$n]['uid'] = cwUidOpen((string)$row['uid']); }
    }
    return $u;
}

function saveUsers(string $file, array $users): bool
{
    $dir = dirname($file);
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    foreach ($users as $n => $row) {
        if (is_array($row) && isset($row['uid'])) { $users[$n]['uid'] = cwUidSeal((string)$row['uid']); }
    }
    $json = json_encode($users, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (!is_string($json)) return false;
    try {
        $json = cwAtRestJsonEncode($json);
    } catch (Throwable $e) {
        return false;
    }
    // cwJsonStoreWrite 已完成临时文件写入、原子替换和权限收紧，不能再重复 rename。
    if (cwJsonStoreWrite($file, $json) === false) return false;
    @chmod($file, 0600);
    return true;
}

function groupOf(array $users, string $name): string
{
    $g = (string)($users[$name]['group'] ?? 'user');
    return $g;
}

function usage(): void
{
    global $GROUPS;
    echo "用法：\n";
    echo "  php tools/grant.php list\n";
    echo "  php tools/grant.php grant   <账号> <组>\n";
    echo "  php tools/grant.php revoke  <账号>\n";
    echo "  php tools/grant.php create  <账号> <密码> [组] [UID]\n";
    echo "  php tools/grant.php passwd  <账号> <新密码>\n";
    echo "  php tools/grant.php delete  <账号>\n";
    echo "  php tools/grant.php promote <账号>\n";
    echo "\n可用组：\n";
    foreach ($GROUPS as $k => $v) {
        printf("  %-8s %s\n", $k, $v);
    }
}

$cmd  = $argv[1] ?? '';
$users = loadUsers($file);

switch ($cmd) {
    case 'list':
        if (empty($users)) {
            echo "还没有任何账号。\n";
            echo "建第一个管理员：php tools/grant.php create 你的名字 密码 sysop\n";
            exit(0);
        }
        printf("%-18s %-20s %-10s %-20s\n", 'UID', '账号', '组', '注册时间');
        echo str_repeat('-', 72), "\n";
        foreach ($users as $name => $u) {
            printf(
                "%-18s %-20s %-10s %-20s\n",
                (string)($u['uid'] ?? ''),
                $name,
                groupOf($users, (string)$name),
                !empty($u['created']) ? date('Y-m-d H:i', (int)$u['created']) : '—'
            );
        }
        break;

    case 'grant':
        $name = trim((string)($argv[2] ?? ''));
        $group = trim((string)($argv[3] ?? ''));
        if ($name === '' || $group === '') { usage(); exit(1); }
        if (!isset($GROUPS[$group])) {
            fwrite(STDERR, "没有这个组：{$group}\n");
            usage();
            exit(1);
        }
        if (!isset($users[$name])) {
            fwrite(STDERR, "账号不存在：{$name}（先用 create 建号）\n");
            exit(1);
        }
        $users[$name]['group'] = $group;
        $users[$name]['granted'] = time();
        if (!saveUsers($file, $users)) {
            fwrite(STDERR, "写入失败，检查 Data/Users 的写权限。\n");
            exit(1);
        }
        echo "{$name} 现在是 {$group}（{$GROUPS[$group]}）\n";
        break;

    case 'revoke':
        $name = trim((string)($argv[2] ?? ''));
        if ($name === '') { usage(); exit(1); }
        if (!isset($users[$name])) { fwrite(STDERR, "账号不存在：{$name}\n"); exit(1); }
        $users[$name]['group'] = 'user';
        $users[$name]['granted'] = time();
        saveUsers($file, $users) || exit(1);
        echo "{$name} 已退回 user 组\n";
        break;

    case 'promote':
        $name = trim((string)($argv[2] ?? ''));
        if ($name === '') { usage(); exit(1); }
        if (!isset($users[$name])) { fwrite(STDERR, "账号不存在：{$name}\n"); exit(1); }
        $chain = ['guest' => 'user', 'user' => 'editor', 'editor' => 'auditor', 'auditor' => 'sysop', 'sysop' => 'sysop'];
        $cur = groupOf($users, $name);
        $next = $chain[$cur] ?? 'user';
        $users[$name]['group'] = $next;
        $users[$name]['granted'] = time();
        saveUsers($file, $users) || exit(1);
        echo "{$name}：{$cur} -> {$next}\n";
        break;

    case 'create':
        $name = trim((string)($argv[2] ?? ''));
        $pass = (string)($argv[3] ?? '');
        $group = trim((string)($argv[4] ?? 'user'));
        if ($name === '' || $pass === '') { usage(); exit(1); }
        if (!preg_match('/^[\p{L}\p{N}_\-.]{2,32}$/u', $name)) {
            fwrite(STDERR, "账号名只能用字母、数字、下划线、连字符、点，2-32 位。\n");
            exit(1);
        }
        if (mb_strlen($pass) < 6) {
            fwrite(STDERR, "密码至少 6 位。\n");
            exit(1);
        }
        if (!isset($GROUPS[$group])) {
            fwrite(STDERR, "没有这个组：{$group}\n");
            exit(1);
        }
        if (isset($users[$name])) {
            fwrite(STDERR, "账号已存在：{$name}\n");
            exit(1);
        }
        $customUid = trim((string)($argv[5] ?? ''));
        if ($customUid !== '' && !preg_match('/^[A-Za-z0-9]{1,16}$/D', $customUid)) {
            fwrite(STDERR, "UID 只能使用 1-16 位数字或英文字母。\n");
            exit(1);
        }
        if ($customUid !== '') {
            foreach ($users as $__u) {
                if (is_array($__u) && strcasecmp((string)($__u['uid'] ?? ''), $customUid) === 0) {
                    fwrite(STDERR, "UID 已存在：{$customUid}\n");
                    exit(1);
                }
            }
            $nextUid = $customUid;
        } else {
            $nextUid = '1';
            for ($__i = 1; $__i <= 999999; $__i++) {
                $__hit = false;
                foreach ($users as $__u) {
                    if (is_array($__u) && strcasecmp((string)($__u['uid'] ?? ''), (string)$__i) === 0) { $__hit = true; break; }
                }
                if (!$__hit) { $nextUid = (string)$__i; break; }
            }
        }
        $users[$name] = [
            'uid'     => $nextUid,
            'hash'    => password_hash($pass, PASSWORD_DEFAULT),
            'created' => time(),
            'group'   => $group,
            'granted' => time(),
        ];
        if (!saveUsers($file, $users)) {
            fwrite(STDERR, "写入失败，检查 Data/Users 的写权限。\n");
            exit(1);
        }
        echo "已创建 {$name}（{$group}）\n";
        break;

    case 'passwd':
        $name = trim((string)($argv[2] ?? ''));
        $pass = (string)($argv[3] ?? '');
        if ($name === '' || $pass === '') { usage(); exit(1); }
        if (!isset($users[$name])) { fwrite(STDERR, "账号不存在：{$name}\n"); exit(1); }
        if (mb_strlen($pass) < 6) { fwrite(STDERR, "密码至少 6 位。\n"); exit(1); }
        $users[$name]['hash'] = password_hash($pass, PASSWORD_DEFAULT);
        saveUsers($file, $users) || exit(1);
        echo "{$name} 的密码已更新\n";
        break;

    case 'delete':
        $name = trim((string)($argv[2] ?? ''));
        if ($name === '') { usage(); exit(1); }
        if (!isset($users[$name])) { fwrite(STDERR, "账号不存在：{$name}\n"); exit(1); }
        unset($users[$name]);
        saveUsers($file, $users) || exit(1);
        echo "已删除 {$name}\n";
        break;

    default:
        usage();
        exit($cmd === '' ? 0 : 1);
}
