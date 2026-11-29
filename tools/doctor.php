#!/usr/bin/env php
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("不是命令行环境。\n");
}

$root = dirname(__DIR__);
define('CODEX_ROOT', $root);
require_once CODEX_ROOT . '/Code/crypto.php';
require_once CODEX_ROOT . '/Code/atrest.php';
require_once CODEX_ROOT . '/Code/jsonstore.php';

$errors = [];
$warns = [];
$infos = [];
$__cfg = is_file(CODEX_ROOT . '/CodexWikiSettings.php') ? (require CODEX_ROOT . '/CodexWikiSettings.php') : [];
$GLOBALS['cfg'] = $__cfg;
$__dbDriver = null;
$__dbError = '';
if (in_array((string)($__cfg['driver'] ?? 'file'), ['sqlite', 'mysql'], true)) {
    try {
        require_once CODEX_ROOT . '/Drivers/DriverInterface.php';
        if ($__cfg['driver'] === 'sqlite') {
            require_once CODEX_ROOT . '/Drivers/SqliteDriver.php';
            $__dbDriver = new SqliteDriver($__cfg);
        } else {
            require_once CODEX_ROOT . '/Drivers/SqlDriver.php';
            $__dbDriver = new SqlDriver($__cfg);
        }
    } catch (Throwable $e) {
        $__dbError = $e->getMessage();
        $errors[] = '数据库连接失败：' . $__dbError;
    }
}

$fix  = in_array('--fix', $argv, true);
$quiet = in_array('--quiet', $argv, true);


function say(string $s): void
{
    global $quiet;
    if (!$quiet) { echo $s . "\n"; }
}

say("== 环境 ==");
say("PHP        " . PHP_VERSION . " (" . PHP_SAPI . ")");
say("根目录      " . $root);

$needExt = ['zlib', 'json', 'mbstring', 'sqlite3', 'pdo_mysql'];
$missing = [];
foreach ($needExt as $e) {
    if (!extension_loaded($e)) { $missing[] = $e; }
}
if ($missing) {
    $errors[] = '缺少 PHP 扩展：' . implode('、', $missing);
} else {
    $infos[] = '扩展齐全（' . implode('、', $needExt) . '）';
}

if (!is_file($root . '/CodexWikiSettings.php')) {
    $errors[] = 'CodexWikiSettings.php 不存在，站点尚未安装';
}

say("\n== 目录 ==");
$dirs = [
    'Data/Revisions/Wikiword', 'Data/Revisions/history', 'Data/Images', 'Data/Images/thumb',
    'Data/Index', 'Data/Logs', 'Data/Discussions', 'Data/Protection', 'Data/Watchlist',
    'Data/Users', 'Data/Backups', 'Data/System', 'resources', 'Code', 'Code/Builtin', 'Hooks', 'Engine', 'Skins/default',
];
foreach ($dirs as $d) {
    $p = $root . '/' . $d;
    if (is_dir($p)) {
        $w = is_writable($p);
        if (!$w) { $warns[] = '目录不可写：' . $d; }
    } else {
        if ($fix) {
            @mkdir($p, 0755, true);
            $infos[] = '已创建目录 ' . $d;
        } else {
            $warns[] = '缺少目录：' . $d;
        }
    }
}

say("\n== 词条 ==");
$bad = 0;
$totalBytes = 0;
if ($__dbDriver) {
    $rows = $__dbDriver->listPages();
    foreach ($rows as $row) {
        $title = (string)($row['title'] ?? '');
        $text = $__dbDriver->readPage($title);
        $totalBytes += strlen($text);
        if ($text === '') {
            $bad++;
            $errors[] = '词条损坏：' . $title . '（数据库解密失败）';
        }
    }
    say("词条 " . count($rows) . " 个，总体积 " . round($totalBytes / 1024, 1) . " KB，损坏 " . $bad . " 个（数据库模式）");
    $histCount = method_exists($__dbDriver, 'countRevisions') ? (int)$__dbDriver->countRevisions() : 0;
    say("历史修订 " . $histCount . " 个（数据库模式）");
} else {
    $files = glob($root . '/Data/Revisions/Wikiword/*.g') ?: [];
    foreach ($files as $f) {
        $totalBytes += (int)filesize($f);
        $raw = @file_get_contents($f);
        $text = $raw === false ? false : cwAtRestDecode($raw);
        if (!is_string($text) || $text === '') {
            $bad++;
            $msg = (string)($GLOBALS['cwAtRestError'] ?? '读取失败');
            $errors[] = '词条损坏：' . basename($f) . '（' . $msg . '）';
        }
    }
    say("词条 " . count($files) . " 个，总体积 " . round($totalBytes / 1024, 1) . " KB，损坏 " . $bad . " 个");

    $hist = glob($root . '/Data/Revisions/history/*.g') ?: [];
    $badHist = 0;
    foreach ($hist as $f) {
        $raw = @file_get_contents($f);
        $text = $raw === false ? false : cwAtRestDecode($raw);
        if (!is_string($text) || $text === '') { $badHist++; }
    }
    say("历史修订 " . count($hist) . " 个，损坏 " . $badHist . " 个");
}

$orphanMeta = 0;
foreach (glob($root . '/Data/Revisions/history/*.meta.json') ?: [] as $m) {
    $revFile = preg_replace('/\.meta\.json$/', '.g', $m);
    if (!is_file($revFile)) { $orphanMeta++; }
}
if ($orphanMeta > 0) {
    $warns[] = '有 ' . $orphanMeta . ' 个孤立修订摘要（对应修订文件已不存在）';
}

say("\n== 索引 ==");
$indexFile = $root . '/Data/Index/invert.index';
$manifest = $root . '/Data/Index/invert-v2.json';
if ($__dbDriver) {
    say("数据库模式：搜索直接解密后匹配，不使用倒排索引文件");
} elseif (is_file($manifest)) {
    $m = json_decode((string)@file_get_contents($manifest), true);
    $shards = glob($root . '/Data/Index/invert/*.idx') ?: [];
    if (!is_array($m) || (int)($m['v'] ?? 0) !== 2) {
        $warns[] = '分片索引清单损坏，建议重建索引';
    } else {
        say("分片索引 " . count($shards) . " 个分片，" . (int)($m['tokens'] ?? 0) . " 个关键词");
        $mtime = (int)@filemtime($manifest);
        $newestPage = 0;
        foreach (($files ?? []) as $f) { $newestPage = max($newestPage, (int)filemtime($f)); }
        if ($mtime < $newestPage) {
            $warns[] = '分片索引比最新词条旧，建议重建索引（网页 Special:Reindex）';
        }
    }
} elseif (!is_file($indexFile)) {
    $warns[] = '倒排索引文件不存在，搜索可能不可用';
    if ($fix) {
        $infos[] = '索引缺失，请在网页端执行一次「重建索引」';
    }
} else {
    $sz = filesize($indexFile);
    say("倒排索引 " . round($sz / 1024, 1) . " KB");
    $ftime = filemtime($indexFile);
    $newestPage = 0;
    foreach (($files ?? []) as $f) { $newestPage = max($newestPage, (int)filemtime($f)); }
    if ($ftime < $newestPage) {
        $warns[] = '索引比最新词条旧，建议重建索引（网页 Special:Reindex 或删除索引文件后重建）';
        if ($fix) { @unlink($indexFile); $infos[] = '已删除旧索引，下次搜索会自动重建'; }
    }
}

say("\n== 上传 ==");
$imgs = array_filter(glob($root . '/Data/Images/*') ?: [], 'is_file');
say("图片 " . count($imgs) . " 个");
$noThumb = 0;
foreach ($imgs as $g) {
    $name = basename($g);
    if (!is_file($root . '/Data/Images/thumb/' . $name)) { $noThumb++; }
}
if ($noThumb > 0) {
    $warns[] = $noThumb . ' 张图片缺少缩略图（不影响显示，前端会回退原图）';
}

say("\n== 备份 ==");
$bak = glob($root . '/Data/Backups/*.tar.gz*') ?: [];
$bak = array_values(array_filter($bak, static fn($f) => is_file($f)));
usort($bak, fn($a, $b) => filemtime($b) <=> filemtime($a));
if (!$bak) {
    $warns[] = '还没有任何备份包';
} else {
    $latest = $bak[0];
    $age = time() - filemtime($latest);
    say("最近备份 " . basename($latest) . "（" . round(filesize($latest) / 1024, 1) . " KB，" . round($age / 3600, 1) . " 小时前）");
    if ($age > 86400 * 2) {
        $warns[] = '最近备份超过 48 小时，检查 cron 是否还在跑 bin/backup.php';
    }
}

$tmp = 0;
foreach (['Data/Revisions/Wikiword', 'Data/Revisions/history', 'Data/Users', 'Data/Watchlist'] as $d) {
    foreach (glob($root . '/' . $d . '/*.tmp') ?: [] as $t) {
        $tmp++;
        if ($fix) { @unlink($t); }
    }
}
if ($tmp > 0) {
    if ($fix) { $infos[] = '已清理 ' . $tmp . ' 个写入残留的 .tmp 文件'; }
    else { $warns[] = $tmp . ' 个 .tmp 残留文件（加 --fix 可清理）'; }
}

say("\n== 账号 ==");
$usersFile = $root . '/Data/Users/users.json';
$rawUsers = cwJsonStoreRead($usersFile);
if (cwAtRestIsEncrypted($rawUsers)) { $rawUsers = cwAtRestDecode($rawUsers); }
$users = is_string($rawUsers) ? (json_decode($rawUsers, true) ?: []) : [];
say("账号 " . count($users) . " 个");
if (!$users) {
    $warns[] = '站点没有任何账号，先用 tools/grant.php create 建管理员';
} else {
    $sysop = 0;
    $uidMap = [];
    $uidBad = 0;
    foreach ($users as $name => $u) {
        if ((string)($u['group'] ?? 'user') === 'sysop') { $sysop++; }
        $stored = (string)($u['uid'] ?? '');
        if ($stored === '') { $errors[] = '账号 ' . $name . ' 没有 UID'; $uidBad++; continue; }
        $plain = cwUidOpen($stored);
        if ($plain === '') { $errors[] = '账号 ' . $name . ' 的 UID 解不开（密文损坏或主密钥不匹配）'; $uidBad++; continue; }
        if (!preg_match('/^[A-Za-z0-9]{1,16}$/D', $plain)) { $errors[] = '账号 ' . $name . ' 的 UID 非法：' . $plain; $uidBad++; }
        $key = strtolower($plain);
        if (isset($uidMap[$key])) { $errors[] = 'UID 重复：' . $name . ' 与 ' . $uidMap[$key] . ' 都是 ' . $plain; $uidBad++; }
        else { $uidMap[$key] = $name; }
    }
    if ($sysop === 0) { $warns[] = '没有 sysop 组账号，参数设置与日志页将无人可进'; }
    if ($uidBad === 0) { $infos[] = 'UID 校验通过：' . count($uidMap) . ' 个账号全部唯一且可解密'; }
    $permBits = cwJsonStoreIsDb() ? 0600 : (is_file($usersFile) ? (fileperms($usersFile) & 0777) : 0);
    $perm = $permBits ? sprintf('%03o', $permBits) : '无';
    if ($perm !== '600') { $warns[] = 'users.json 权限为 ' . $perm . '，建议 600'; }
}

say("\n== 结论 ==");
if ($errors) {
    echo "错误：\n";
    foreach ($errors as $e) { echo "  [错误] " . $e . "\n"; }
}
if ($warns) {
    echo "警告：\n";
    foreach ($warns as $w) { echo "  [警告] " . $w . "\n"; }
}
if ($infos) {
    echo "已处理：\n";
    foreach ($infos as $i) { echo "  [完成] " . $i . "\n"; }
}
if (!$errors && !$warns) {
    echo "全部正常。\n";
}

exit($errors ? 1 : 0);
