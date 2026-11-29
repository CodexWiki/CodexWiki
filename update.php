<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// 旧配置名自动迁移：新名不存在时把 Settings.php 改成 CodexWikiSettings.php。
$__oldSettings = __DIR__ . '/Settings.php';
$__newSettings = __DIR__ . '/CodexWikiSettings.php';
if (is_file($__oldSettings) && !is_file($__newSettings)) {
    if (@rename($__oldSettings, $__newSettings)) {
        $__settingsRenamed = true;
    } else {
        fwrite(STDERR, "配置文件名迁移失败，请检查目录写权限。\n");
        exit(1);
    }
}

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/update.php';
$_SERVER['HTTP_HOST'] = 'localhost';
ob_start();
require __DIR__ . '/start.php';
while (ob_get_level() > 0) { ob_end_clean(); }

if (!empty($__settingsRenamed)) {
    echo "配置文件名已迁移：Settings.php → CodexWikiSettings.php\n";
}
echo "开始升级...\n";

require_once CODEX_ROOT . '/Code/comments_db.php';
if (cwCommentsDbMode()) {
    cwCommentsDbEnsure();
    echo "评论表已就绪。\n";
    $__commentMigrate = cwCommentsDbImportFiles();
    if (empty($__commentMigrate['skipped'])) {
        echo "已从文件导入评论：页面 {$__commentMigrate['page_rows']} 条，社区 {$__commentMigrate['post_rows']} 条。\n";
    }
}

if (method_exists($GLOBALS['driver'], 'ensureHookRegistry')) {
    if (!$GLOBALS['driver']->ensureHookRegistry()) {
        fwrite(STDERR, "钩子注册表初始化失败。\n");
        exit(1);
    }
    echo "钩子注册表已就绪。\n";
}
if (class_exists('HookRegistry')) {
    $n = HookRegistry::seed($GLOBALS['driver']);
    echo "钩子注册表已同步 {$n} 个核心钩子。\n";
    HookRegistry::load($GLOBALS['driver']);
}

$__usersFile = CODEX_ROOT . '/Data/Users/users.json';
if (function_exists('cwJsonStoreExists') && cwJsonStoreExists($__usersFile) && function_exists('cwJsonTransaction')) {
    $__uidFixed = 0;
    cwJsonTransaction($__usersFile, function (array $users) use (&$__uidFixed): array {
        $used = [];
        foreach ($users as $row) {
            if (is_array($row) && (string)($row['uid'] ?? '') !== '') { $used[strtolower((string)$row['uid'])] = true; }
        }
        foreach ($users as $name => $row) {
            if (!is_array($row) || (string)($row['uid'] ?? '') !== '') { continue; }
            for ($i = 1; $i <= 999999; $i++) {
                if (!isset($used[(string)$i])) {
                    $users[$name]['uid'] = (string)$i;
                    $used[(string)$i] = true;
                    $__uidFixed++;
                    break;
                }
            }
        }
        return $users;
    });
    if ($__uidFixed > 0) { echo "已为 {$__uidFixed} 个旧账号补发 UID。\n"; }
}

if (($GLOBALS['cfg']['driver'] ?? 'file') !== 'file' && function_exists('cwJsonStorePdo')) {
    $pdo = cwJsonStorePdo();
    if ($pdo) {
        $expected = array_merge(['pages', 'history', 'files', 'hook_registry', 'cw_search_tokens'], array_keys(cwJsonStoreTables()), ['cw_json_docs']);
        echo '业务表与索引已就绪：' . implode('、', $expected) . "。\n";
    } else {
        fwrite(STDERR, "业务表初始化失败：" . (string)($GLOBALS['cwJsonStoreError'] ?? '未知错误') . "\n");
        exit(1);
    }
} else {
    echo "当前是文件驱动，不需要数据库业务表。\n";
}

$ok = $GLOBALS['driver']->rebuildIndex();
if (!$ok) {
    fwrite(STDERR, "索引重建失败：请检查 Data/Index 可写权限与主密钥。\n");
    exit(1);
}
echo "索引重建完成。\n";
$warmStart = hrtime(true);
if (method_exists($GLOBALS['driver'], 'countPages')) { $GLOBALS['driver']->countPages(); }
if (method_exists($GLOBALS['driver'], 'search')) { $GLOBALS['driver']->search('test'); }
echo '冷启动预热完成：' . round((hrtime(true) - $warmStart) / 1e6, 1) . " ms。\n";
echo "升级成功。\n";
