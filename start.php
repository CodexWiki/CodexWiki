<?php
declare(strict_types=1);

define('CODEX_ROOT', __DIR__);

// 统一入口：地址栏和站内链接不再带 index.php。
// 兼容子目录部署；GET/HEAD 用 301，POST 用 308 保留请求方法。
if (PHP_SAPI !== 'cli') {
    $__cwReqPath = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $__cwScript = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $__cwBase = rtrim(str_replace('/index.php', '', $__cwScript), '/');
    $__cwEntry = ($__cwBase === '' ? '' : $__cwBase) . '/index.php';
    if ($__cwReqPath === $__cwEntry || str_starts_with($__cwReqPath, $__cwEntry . '/')) {
        $__cwRel = substr($__cwReqPath, strlen($__cwEntry));
        $__cwNewPath = ($__cwBase === '' ? '/' : $__cwBase . '/')
            . ltrim($__cwRel, '/');
        $__cwQuery = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_QUERY);
        $__cwTarget = $__cwNewPath . ($__cwQuery !== '' ? '?' . $__cwQuery : '');
        $__cwCode = in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true) ? 301 : 308;
        header('Location: ' . $__cwTarget, true, $__cwCode);
        exit;
    }
}

// PHP 内置服务器：即使误把 start.php 当路由，也要让 resources/ 和 Skins/ 的静态文件直接返回，
// 否则 SVG、CSS、JS 会被当成首页 PHP 输出，页面图标和样式全部碎掉。

if (PHP_SAPI === 'cli-server') {
    $__reqPath = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    if (strpos($__reqPath, '..') === false
        && preg_match('#^/(resources|Skins)/#i', $__reqPath)
        && is_file(__DIR__ . $__reqPath)) {
        return false;
    }
}


set_exception_handler(static function (Throwable $e): void {
    while (ob_get_level() > 0) { ob_end_clean(); }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    
    
    
    $__loopback = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    $__forwarded = !empty($_SERVER['HTTP_CF_CONNECTING_IP'])
        || !empty($_SERVER['HTTP_X_FORWARDED_FOR'])
        || !empty($_SERVER['HTTP_X_REAL_IP']);
    $__detail = $__loopback && !$__forwarded;
    $__msg = str_replace(CODEX_ROOT, '', $e->getMessage());
    @file_put_contents(CODEX_ROOT . '/Data/System/error.log',
        date('c') . ' ' . get_class($e) . ' ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n",
        FILE_APPEND);
    @chmod(CODEX_ROOT . '/Data/System/error.log', 0600);
    echo "CodexWiki 出错\n\n";
    echo '类型：', get_class($e), "\n";
    echo '信息：', $__msg, "\n";
    if ($__detail) { echo '位置：', $e->getFile(), ':', $e->getLine(), "\n"; }
});

register_shutdown_function(static function (): void {
    $err = error_get_last();
    if ($err === null) { return; }
    if (!in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        return;
    }
    while (ob_get_level() > 0) { ob_end_clean(); }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    $__loopback = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    $__forwarded = !empty($_SERVER['HTTP_CF_CONNECTING_IP'])
        || !empty($_SERVER['HTTP_X_FORWARDED_FOR'])
        || !empty($_SERVER['HTTP_X_REAL_IP']);
    $__detail = $__loopback && !$__forwarded;
    $__msg = str_replace(CODEX_ROOT, '', (string)$err['message']);
    @file_put_contents(CODEX_ROOT . '/Data/System/error.log',
        date('c') . ' FATAL ' . $err['message'] . ' @ ' . $err['file'] . ':' . $err['line'] . "\n",
        FILE_APPEND);
    @chmod(CODEX_ROOT . '/Data/System/error.log', 0600);
    echo "CodexWiki 出错\n\n";
    echo '类型：致命错误', "\n";
    echo '信息：', $__msg, "\n";
    if ($__detail) { echo '位置：', $err['file'], ':', $err['line'], "\n"; }
});


if (($_GET['cw_demo_crash'] ?? '') === '1'
    && getenv('CW_DEMO_CRASH') === '1'
    && PHP_SAPI === 'cli-server') {
    throw new RuntimeException('演示：这是一次故意触发的运行时错误，用来确认报错会转成纯文字');
}

$settingsFile = CODEX_ROOT . '/CodexWikiSettings.php';
$cfg = is_file($settingsFile)
    ? require $settingsFile
    : require CODEX_ROOT . '/Code/default_settings.php';
if (!is_array($cfg)) {
    while (ob_get_level() > 0) { ob_end_clean(); }
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "CodexWiki 出错\n\n";
    echo "信息：CodexWikiSettings.php 没有返回配置数组，站点拒绝启动。\n";
    exit;
}


$GLOBALS['cwSettingsRaw'] = $cfg;

$dirs = [
    CODEX_ROOT . '/Data/Images',
    CODEX_ROOT . '/Data/Images/thumb',
    CODEX_ROOT . '/Data/Revisions/Wikiword',
    CODEX_ROOT . '/Data/Revisions/history',
    CODEX_ROOT . '/Data/Logs/Serverlogs',
    CODEX_ROOT . '/Data/Logs/wordlogs',
    CODEX_ROOT . '/Data/Cache/olddata',
    CODEX_ROOT . '/Data/Cache/oldlogs',
    CODEX_ROOT . '/Data/Index/Wikiword',
    CODEX_ROOT . '/Data/Users/UserSettings',
    CODEX_ROOT . '/Data/Users/BanUserLog',
    CODEX_ROOT . '/Data/Users',
    CODEX_ROOT . '/Data/System',
    CODEX_ROOT . '/Data/Backups',
];
foreach ($dirs as $d) {
    if (!is_dir($d)) {
        mkdir($d, 0755, true);
    }
}

// 数据目录防护：包内不再预置 Data，首次启动/安装时自动补 .htaccess。
$__cwDataHt = CODEX_ROOT . '/Data/.htaccess';
if (!is_file($__cwDataHt)) {
    @file_put_contents($__cwDataHt, "# 数据目录不允许任何直连（Apache 场景）\nRequire all denied\n");
}
$__cwImgHt = CODEX_ROOT . '/Data/Images/.htaccess';
if (!is_file($__cwImgHt)) {
    @file_put_contents($__cwImgHt, <<<'CWHT'
# 上传目录只允许静态图片，禁止任何脚本执行
Options -Indexes -ExecCGI
RemoveHandler .php .phtml .phar .php3 .php4 .php5 .php7 .php8 .pht .cgi .pl .py .sh
RemoveType .php .phtml .phar .php3 .php4 .php5 .php7 .php8 .pht .cgi .pl .py .sh
<IfModule mod_php.c>
    php_flag engine off
</IfModule>
<IfModule mod_php7.c>
    php_flag engine off
</IfModule>
<IfModule mod_php8.c>
    php_flag engine off
</IfModule>
<FilesMatch "\.(php|phtml|phar|php[0-9]|pht|cgi|pl|py|sh|html?|svg)$">
    Require all denied
</FilesMatch>
<IfModule mod_headers.c>
Header set X-Content-Type-Options "nosniff"
</IfModule>
CWHT
    );
}

// 自动备份守护进程：站点启动时确保它在跑；没有 cron/systemd 也能每天打包。
$__abPid = CODEX_ROOT . '/Data/System/auto-backup.pid';
$__abRun = false;
if (is_file($__abPid)) {
    $__pid = (int)trim((string)@file_get_contents($__abPid));
    if ($__pid > 0 && function_exists('posix_kill') && @posix_kill($__pid, 0)) { $__abRun = true; }
}
if (!$__abRun && is_file(CODEX_ROOT . '/bin/auto-backup.php')) {
    // 关闭从 PHP 内置服务器继承的监听 fd，避免备份进程占着 8120 端口。
    $__inner = 'for n in $(seq 3 32); do eval "exec ${n}>&-" 2>/dev/null; done; exec '
        . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(CODEX_ROOT . '/bin/auto-backup.php');
    $__cmd = 'nohup setsid bash -c ' . escapeshellarg($__inner)
        . ' >> ' . escapeshellarg(CODEX_ROOT . '/Data/System/auto-backup.log') . ' 2>&1 < /dev/null &';
    @exec($__cmd);
}

require CODEX_ROOT . '/Code/bootstrap.php';
