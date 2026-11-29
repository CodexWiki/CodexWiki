<?php
if (!defined('CODEX_ROOT')) { exit; }



// CodexWikiSettings.php 存在时不能直接 403：安装页后面有“已经安装过了”和密钥体检分支。
// 真正的重复安装会被 $installed 分支拦住，重置只走 php bin/reset.php --confirm。

require_once CODEX_ROOT . '/Code/crypto.php';
require_once CODEX_ROOT . '/Code/atrest.php';
require_once CODEX_ROOT . '/Code/kem.php';
require_once CODEX_ROOT . '/Code/install_default_pages.php';
require_once CODEX_ROOT . '/Code/imagetools.php';

$langs = require CODEX_ROOT . '/Languages/registry.php';
$installLang = (string)($_POST['lang'] ?? $_GET['lang'] ?? ($_COOKIE['cw_install_lang'] ?? 'zh-hans'));
if (!isset($langs[$installLang])) { $installLang = 'zh-hans'; }
if (isset($_GET['lang']) && isset($langs[$installLang])) {
    @setcookie('cw_install_lang', $installLang, [
        'expires' => time() + 86400 * 365, 'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true, 'samesite' => 'Lax',
    ]);
}
$__installerI18nAll = [];
$__installerI18n = [];
$__installerI18nFile = CODEX_ROOT . '/Languages/installer.json';
if (is_file($__installerI18nFile)) {
    $__raw = @file_get_contents($__installerI18nFile);
    if (is_string($__raw) && $__raw !== '') {
        $__decoded = json_decode($__raw, true);
        if (is_array($__decoded)) {
            $__installerI18nAll = $__decoded;
            $__installerI18n = is_array($__decoded[$installLang] ?? null) ? $__decoded[$installLang] : [];
        }
    }
}
$__installerEnFallback = [
    'PHP 版本安全审查' => 'PHP version security audit',
    'PHP 版本 ≥ 8.1' => 'PHP 8.1+',
    'json 扩展' => 'JSON extension',
    'mbstring 扩展' => 'mbstring extension',
    'zlib（gzip 兼容）' => 'zlib (gzip support)',
    'session 支持' => 'session support',
    'hash 扩展' => 'hash extension',
    'fileinfo（上传类型识别）' => 'fileinfo (upload type detection)',
    '加密后端（AES-256-GCM）' => 'Crypto backend (AES-256-GCM)',
    '根目录可写' => 'Root directory writable',
    'Data 目录可写' => 'Data directory writable',
    'Data/Revisions 可写' => 'Data/Revisions writable',
    'Data/Users 可写' => 'Data/Users writable',
    'Data/System 可写' => 'Data/System writable',
    'GD 扩展（图片与头像）' => 'GD extension (images and avatars)',
    'curl 扩展（外部抓取）' => 'cURL extension (remote fetch)',
    'zip 扩展（打包导出）' => 'Zip extension (archive export)',
    'intl 扩展（多语言）' => 'intl extension (multilingual)',
    'sqlite3（SQLite 驱动）' => 'sqlite3 (SQLite driver)',
    'pdo_mysql（MySQL 驱动）' => 'pdo_mysql (MySQL driver)',
    'gmp / bcmath（大数加速）' => 'gmp / bcmath (big-number acceleration)',
    '升级到 PHP 8.1 以上，推荐 8.3+' => 'Upgrade to PHP 8.1 or newer; 8.3+ recommended.',
    'PHP 内置，通常默认开启；检查 php.ini 是否禁用' => 'Built into PHP and usually enabled; check php.ini for disabled functions.',
    'PHP 内置，一般无需安装' => 'Built into PHP; no installation needed.',
    '两者有其一即可。Debian: apt install php-openssl　Termux: pkg install php' => 'Either one is sufficient. Debian: apt install php-openssl; Termux: pkg install php',
    'CHOWN-CMD' => 'chown -R www-data:www-data <site-directory> or chmod -R 755',
    'chown -R www-data:www-data <站点目录> 或 chmod -R 755' => 'chown -R www-data:www-data <site-directory> or chmod -R 755',
    '选文件驱动可忽略；Debian: apt install php-sqlite3' => 'Ignored with the file driver; Debian: apt install php-sqlite3',
    '选文件驱动可忽略；Debian: apt install php-mysql' => 'Ignored with the file driver; Debian: apt install php-mysql',
    '可选；没装也能跑，纯 PHP 验签较慢' => 'Optional; works without it, but pure-PHP signature checks are slower.',
    '文件模式：词条存成 gzip 的 .g 文件，无数据库依赖，打包即备份' => 'File mode: pages are stored as gzip .g files; no database dependency; the folder is the backup.',
    'SQLite：单文件数据库 Data/codexwiki.sqlite，零服务依赖，读写带事务' => 'SQLite: single-file database Data/codexwiki.sqlite; no service needed; transactional reads and writes.',
    'MySQL / MariaDB：独立数据库，适合多人并发与较大站点' => 'MySQL / MariaDB: separate database for concurrent multi-user and larger sites.',
    '当前没有任何加密词条，也没有密钥。保存后会自动生成一对 ML-KEM-768 密钥，公钥存盘、私钥用主密钥加密后存盘。' => 'There are no encrypted pages or keys yet. Saving will create an ML-KEM-768 key pair: the public key is stored on disk, and the private key is encrypted with the master key.',
    '词条正文静态加密：磁盘上的词条与历史以 AES-256-GCM 密文保存，账号、配置与日志保持明文便于运维。' => 'Page bodies are encrypted at rest: pages and revisions are stored as AES-256-GCM ciphertext; accounts, configuration and logs stay plaintext for operations.',
    '库不存在时会自动创建（需要账号有 CREATE 权限）。' => 'The database is created automatically if it does not exist (the account needs CREATE permission).',
    '连接测试在建表前完成，失败会直接提示错误原因。' => 'The connection is tested before tables are created; failures show the reason directly.',
    '安装会写入 CodexWikiSettings.php、创建数据目录、写入 Data/Users/users.json 的管理员，并在没有首页词条时生成一个。已有数据不会被覆盖。' => 'Installation writes CodexWikiSettings.php, creates the data directories, adds the administrator to Data/Users/users.json, and creates a home page if none exists. Existing data is not overwritten.',
    '二级密码与主密码独立存放，登录时可直接用它替代主密码，忘记主密码也能救回账号。留空表示不设置。' => 'The secondary password is stored separately and can be used instead of the main password at login, so you can recover the account if the main password is lost. Leave blank to skip it.',
    '密码不会以明文形式保存。口令处理方式可在安装后用命令行工具切换，页面不展示具体算法。' => 'Passwords are never stored in plaintext. The password-processing method can be changed from the command line after installation; the algorithm is not shown here.',
    '邮箱必填，用于账号找回与重要通知。' => 'Email is required for account recovery and important notices.',
    '密码至少 14 位。' => 'Password must be at least 14 characters.',
    '无法写入 Data/Users/users.json，请检查目录权限。' => 'Unable to write Data/Users/users.json; check directory permissions.',
    '返回首页' => 'Back to home',
    '默认界面语言' => 'Default interface language',
    ];
function iwText(string $s): string
{
    global $__installerI18n, $__installerEnFallback, $installLang;
    $v = $__installerI18n[$s] ?? null;
    if (is_string($v) && $v !== '' && $v !== $s) { return $v; }
    if ($installLang !== 'zh-hans' && isset($__installerEnFallback[$s])) {
        return $__installerEnFallback[$s];
    }
    return $s;
}
function iwStatusText(string $s): string
{
    global $installLang, $__installerI18n;
    if ($installLang === 'zh-hans') { return $s; }
    $v = $__installerI18n[$s] ?? null;
    if (is_string($v) && $v !== '' && $v !== $s) { return $v; }
    $map = [
        '已启用' => 'Enabled', '未启用' => 'Disabled',
        'sodium 已启用' => 'sodium enabled', 'openssl 可用（等效）' => 'openssl available',
        '两者均缺失' => 'Both missing', 'gmp' => 'gmp', 'bcmath' => 'bcmath',
        '均未安装' => 'Not installed', '站点根目录（路径已隐藏）' => 'Site root (hidden)',
    ];
    return $map[$s] ?? $s;
}
$langDir = (string)($langs[$installLang]['dir'] ?? 'ltr');
if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store, max-age=0');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
}


function cwInstallKeyAudit(): array
{
    $files = [];
    foreach (['/Data/Revisions/Wikiword', '/Data/Revisions'] as $d) {
        foreach (glob(CODEX_ROOT . $d . '/*.g') ?: [] as $f) { $files[] = $f; }
    }
    $enc = 0; $pqc = 0; $verify = null;
    foreach ($files as $f) {
        $raw = (string)@file_get_contents($f);
        // 词条外还有一层 CWHASH 完整性封装，直接看文件头会把加密页误判成明文。
        [$probe, $sealed] = cwAtRestUnseal($raw);
        if ($sealed === false || $probe === '') { continue; }
        $isPqc = strpos($probe, CW_ATREST_PQC) === 0;
        $isEnc = $isPqc
            || strpos($probe, CW_ATREST_MAGIC2) === 0
            || strpos($probe, CW_ATREST_MAGIC) === 0
            || strpos($probe, CW_ATREST_BOX) === 0;
        if ($isEnc) {
            $enc++;
            if ($isPqc) { $pqc++; }
            if ($verify === null) {
                $pt = cwAtRestDecode($raw);
                $verify = is_string($pt) && $pt !== '';
            }
        }
    }
    [$pkPath, $skEncPath] = cwKemPaths();
    
    
    $hasPk = is_file($pkPath) && @filesize($pkPath) > 0;
    $hasSk = is_file($skEncPath) && @filesize($skEncPath) > 0;
    $fp    = $hasPk ? cwKemFingerprint() : '';

    
    $pkSz = is_file($pkPath) ? (int)@filesize($pkPath) : 0;
    $skSz = is_file($skEncPath) ? (int)@filesize($skEncPath) : 0;

    return [
        'total' => count($files), 'enc' => $enc, 'pqc' => $pqc,
        'hasPk' => $hasPk, 'hasSk' => $hasSk, 'fp' => $fp, 'verify' => $verify,
        'pkSz' => $pkSz, 'skSz' => $skSz, 'keyHealth' => cwKeyHealth(),
    ];
}
require_once CODEX_ROOT . '/Code/phpguard.php';

$settingsFile = CODEX_ROOT . '/CodexWikiSettings.php';
$installed    = is_file($settingsFile) || is_file(CODEX_ROOT . '/Settings.php');

$GLOBALS['pageTitle'] = '安装 CodexWiki';


$phpAudit = cwPhpSecurityAudit();
$phpAuditReason = $phpAudit['reason'];
if ($installLang !== 'zh-hans') {
    $phpAuditReason = $phpAudit['ok']
        ? 'PHP ' . $phpAudit['version'] . ' is within the active security support window.'
        : 'PHP version is below the active security minimum.';
}

$checks = [
    ['PHP 版本安全审查', $phpAudit['ok'], $phpAudit['version'], $phpAuditReason, true],
    ['PHP 版本 ≥ 8.1', version_compare(PHP_VERSION, '8.1.0', '>='), PHP_VERSION,
     '升级到 PHP 8.1 以上，推荐 8.3+', true],
    ['json 扩展', function_exists('json_encode'), extension_loaded('json') ? '已启用' : '未启用',
     'Debian: apt install php-json　Termux: pkg install php', true],
    ['mbstring 扩展', function_exists('mb_strlen'), extension_loaded('mbstring') ? '已启用' : '未启用',
     'Debian: apt install php-mbstring　Termux: pkg install php', true],
    ['zlib（gzip 兼容）', function_exists('gzencode'), extension_loaded('zlib') ? '已启用' : '未启用',
     'Debian: apt install php-zlib　Termux: pkg install php', true],
    ['session 支持', function_exists('session_start'), extension_loaded('session') ? '已启用' : '未启用',
     'PHP 内置，通常默认开启；检查 php.ini 是否禁用', true],
    ['hash 扩展', function_exists('hash'), '已启用',
     'PHP 内置，一般无需安装', true],
    ['fileinfo（上传类型识别）', function_exists('finfo_open'), extension_loaded('fileinfo') ? '已启用' : '未启用',
     'Debian: apt install php-fileinfo　Termux: pkg install php', true],
    ['加密后端（AES-256-GCM）',
     function_exists('sodium_crypto_aead_aes256gcm_encrypt') || function_exists('openssl_encrypt'),
     function_exists('sodium_crypto_aead_aes256gcm_encrypt')
        ? 'sodium 已启用'
        : (function_exists('openssl_encrypt') ? 'openssl 可用（等效）' : '两者均缺失'),
     '两者有其一即可。Debian: apt install php-openssl　Termux: pkg install php', true],
    ['根目录可写', is_writable(CODEX_ROOT), '站点根目录（路径已隐藏）',
     'chown -R www-data:www-data <站点目录> 或 chmod -R 755', true],
    ['Data 目录可写', is_writable(CODEX_ROOT . '/Data') || is_writable(CODEX_ROOT), 'Data/',
     'mkdir -p Data && chmod -R 755 Data', true],
    ['Data/Revisions 可写', is_writable(CODEX_ROOT . '/Data/Revisions') || is_writable(CODEX_ROOT), 'Data/Revisions/',
     'mkdir -p Data/Revisions && chmod -R 755 Data/Revisions', true],
    ['Data/Users 可写', is_writable(CODEX_ROOT . '/Data/Users') || is_writable(CODEX_ROOT), 'Data/Users/',
     'mkdir -p Data/Users && chmod -R 755 Data/Users', true],
    ['Data/System 可写', is_writable(CODEX_ROOT . '/Data/System') || is_writable(CODEX_ROOT), 'Data/System/',
     'mkdir -p Data/System && chmod -R 755 Data/System', true],
    ['GD 扩展（图片上传强制）', extension_loaded('gd') && (!function_exists('cwImageRuntimeIssues') || cwImageRuntimeIssues() === []),
     extension_loaded('gd') ? (gd_info()['GD Version'] ?? '已启用') : '未启用',
     '必需。必须含 JPEG / PNG / GIF / WebP 的 imagecreatefrom* 与 image* 输出函数；Debian: apt install php-gd　Termux: pkg install php-gd', true],
    ['curl 扩展（外部抓取）', function_exists('curl_init'), extension_loaded('curl') ? '已启用' : '未启用',
     'Debian: apt install php-curl　Termux: pkg install php-curl', false],
    ['zip 扩展（打包导出）', class_exists('ZipArchive'), extension_loaded('zip') ? '已启用' : '未启用',
     'Debian: apt install php-zip　Termux: pkg install php-zip', false],
    ['intl 扩展（多语言）', extension_loaded('intl'), extension_loaded('intl') ? '已启用' : '未启用',
     'Debian: apt install php-intl　Termux: pkg install php-intl', false],
    ['sqlite3（SQLite 驱动）', extension_loaded('sqlite3'), extension_loaded('sqlite3') ? '已启用' : '未启用',
     '选文件驱动可忽略；Debian: apt install php-sqlite3', false],
    ['pdo_mysql（MySQL 驱动）', extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? '已启用' : '未启用',
     '选文件驱动可忽略；Debian: apt install php-mysql', false],
    ['gmp / bcmath（大数加速）', extension_loaded('gmp') || extension_loaded('bcmath'),
     extension_loaded('gmp') ? 'gmp' : (extension_loaded('bcmath') ? 'bcmath' : '均未安装'),
     '可选；没装也能跑，纯 PHP 验签较慢', false],
];

$allOk = true;
$missing = [];
foreach ($checks as $c) {
    if (!$c[1] && $c[4]) { $allOk = false; $missing[] = $c[0]; }
}




$errors = [];
$done   = false;

if ($installed) {
    // 已安装不再允许从安装页提交，避免 ?force 覆盖现有配置。
    $done = null;
}


$keyAudit = function_exists('cwInstallKeyAudit') ? cwInstallKeyAudit() : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $allOk && $done === false) {
    if (!csrfCheck()) {
        $errors[] = iwText('会话已过期，请刷新页面后重试。');
    }
    $siteName = trim((string)($_POST['site_name'] ?? ''));
    $siteUrl  = trim((string)($_POST['site_url'] ?? ''));
    $lang     = (string)($_POST['default_lang'] ?? 'zh-hans');
    $driverSel = (string)($_POST['driver'] ?? 'file');
    if (!in_array($driverSel, ['file', 'sqlite', 'mysql'], true)) { $driverSel = 'file'; }

    $dbHost = trim((string)($_POST['db_host'] ?? '127.0.0.1'));
    $dbPort = (int)($_POST['db_port'] ?? 3306);
    $dbName = trim((string)($_POST['db_name'] ?? ''));
    $dbUser = trim((string)($_POST['db_user'] ?? ''));
    $dbPass = (string)($_POST['db_pass'] ?? '');

    $admin    = trim((string)($_POST['admin_user'] ?? ''));
    $adminMail= trim((string)($_POST['admin_email'] ?? ''));
    $adminPw  = (string)($_POST['admin_pass'] ?? '');
    $adminPw2 = (string)($_POST['admin_pass2'] ?? '');
    $adminPw2nd  = (string)($_POST['admin_pw2'] ?? '');
    $atrestOn    = isset($_POST['atrest']) ? 1 : 0;

    if ($atrestOn && isset($_POST['gen_key'])) {
        $__a = cwInstallKeyAudit();
        if (!$__a['hasPk'] && !$__a['hasSk']) {
            if (!cwKemInit()) {
                $errors[] = iwText('密钥生成失败：后量子服务不可用，请先确认 python3 与 kyber_py 就绪。');
            }
        } else {
            $errors[] = iwText('密钥文件已存在，安装程序不会重新生成，请从备份恢复完整密钥对。');
        }
    }

    if ($siteName === '' || mb_strlen($siteName) > 40 || preg_match('/[\x00-\x1F\x7F]/', $siteName)) {
        $errors[] = iwText('站点名称必填，且不超过 40 字。');
    }
    $siteParts = parse_url($siteUrl);
    if (!preg_match('#^https?://#i', $siteUrl) || !filter_var($siteUrl, FILTER_VALIDATE_URL)
        || !is_array($siteParts) || empty($siteParts['host'])
        || isset($siteParts['user']) || isset($siteParts['pass'])) {
        $errors[] = iwText('站点地址需以 http:// 或 https:// 开头。');
    }
    if (!isset($langs[$lang])) { $errors[] = iwText('默认语言不合法。'); }
    if (!preg_match('/^[\p{Han}A-Za-z0-9_\-]{2,20}$/u', $admin)) {
        $errors[] = iwText('管理员用户名需 2-20 位，仅中文、字母、数字、下划线、短横线。');
    }
    if (!filter_var($adminMail, FILTER_VALIDATE_EMAIL)) {
        $errors[] = iwText('管理员邮箱格式不正确，必填用于账号找回。');
    }
    if (mb_strlen($adminMail) > 254) { $errors[] = iwText('邮箱长度不能超过 254 个字符。'); }
    if (mb_strlen($adminPw) < 14) { $errors[] = iwText('管理员密码至少 14 位。'); }
    if ($adminPw !== $adminPw2) { $errors[] = iwText('两次输入的密码不一致。'); }
    if ($adminPw2nd !== '' && mb_strlen($adminPw2nd) < 14) {
        $errors[] = iwText('二级密码至少 14 位，或留空不设置。');
    }

    if ($driverSel === 'mysql') {
        if (!preg_match('/^[A-Za-z0-9._:-]{1,253}$/', $dbHost) || $dbPort < 1 || $dbPort > 65535) {
            $errors[] = 'Invalid database host or port.';
        }
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $dbName)) {
            $errors[] = 'Invalid database name.';
        }
        if ($dbUser === '' || !preg_match('/^[A-Za-z0-9._@-]{1,80}$/', $dbUser)) {
            $errors[] = 'Invalid database user.';
        }
        if ($dbName === '' || $dbUser === '') { $errors[] = iwText('MySQL 模式需要填写数据库名与用户名。'); }
        elseif (!$errors) {
            try {
                $pdo = new PDO("mysql:host={$dbHost};port={$dbPort};charset=utf8mb4", $dbUser, $dbPass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
                $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . $dbName . "` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo = null;
                require_once CODEX_ROOT . '/Drivers/SqlDriver.php';
                new SqlDriver(['sql' => [
                    'host' => $dbHost, 'port' => $dbPort, 'dbname' => $dbName,
                    'user' => $dbUser, 'pass' => $dbPass, 'charset' => 'utf8mb4',
                ]]);
            } catch (Throwable $e) {
                $errors[] = iwText('数据库连接失败：') . $e->getMessage();
            }
        }
    } elseif ($driverSel === 'sqlite') {
        try {
            require_once CODEX_ROOT . '/Drivers/SqliteDriver.php';
            new SqliteDriver(['sqlite' => ['file' => CODEX_ROOT . '/Data/codexwiki.sqlite']]);
        } catch (Throwable $e) {
            $errors[] = iwText('SQLite 初始化失败：') . $e->getMessage();
        }
    }

    if (!$errors) {

        $driverBlock = "        'driver'       => " . var_export($driverSel, true) . ",\n";
        if ($driverSel === 'mysql') {
            $driverBlock .= "        'sql' => [\n"
                . "            'host'    => " . var_export($dbHost, true) . ",\n"
                . "            'port'    => " . var_export($dbPort, true) . ",\n"
                . "            'dbname'  => " . var_export($dbName, true) . ",\n"
                . "            'user'    => " . var_export($dbUser, true) . ",\n"
                . "            'pass'    => " . var_export($dbPass, true) . ",\n"
                . "            'charset' => 'utf8mb4',\n"
                . "        ],\n";
        } elseif ($driverSel === 'sqlite') {
            $driverBlock .= "        'sqlite' => [\n"
                . "            'file' => __DIR__ . '/Data/codexwiki.sqlite',\n"
                . "        ],\n";
        }
        $forceHttps = strtolower((string)parse_url((string)$siteUrl, PHP_URL_SCHEME)) === 'https';
        $php = "<?php\n/**\n * CodexWiki 全局配置（由安装程序生成 " . date('Y-m-d H:i:s') . "）\n */\n\nreturn array_merge(\n"
             . "    require __DIR__ . '/Code/default_settings.php',\n    [\n"
             . "        'site_name'    => " . var_export($siteName, true) . ",\n"
             . "        'site_url'     => " . var_export(rtrim($siteUrl, '/'), true) . ",\n"
             . "        'force_https'  => " . ($forceHttps ? 'true' : 'false') . ",\n"
             . "        'trusted_proxies' => ['127.0.0.1', '::1'],\n"
             . "        'default_lang' => " . var_export($lang, true) . ",\n"
             . $driverBlock
             . "        'security' => [\n"
             . "            'require_hardware' => false,\n"
             . "        ],\n"
             . "        'atrest' => [\n"
             . "            'enabled' => " . ($atrestOn ? 'true' : 'false') . ",\n"
             . "        ],\n"
             . "    ]\n);\n";
        $settingsWritten = false;
        $settingsCreated = false;
        $fh = @fopen($settingsFile, 'x');
        if (!$fh) {
            $errors[] = iwText('无法写入 CodexWikiSettings.php，请检查根目录权限。');
        } elseif (@fwrite($fh, $php) !== strlen($php)) {
            $settingsCreated = true;
            @fclose($fh);
            $errors[] = iwText('无法写入 CodexWikiSettings.php，请检查根目录权限。');
        } else {
            $settingsCreated = true;
            @fclose($fh);
            @chmod($settingsFile, 0600);
            $settingsWritten = true;
        }
        if ($settingsWritten) {
            // 配置已落盘，立刻切到新驱动，后续用户 JSON 才会进数据库。
            try { $GLOBALS['cfg'] = require $settingsFile; } catch (Throwable $e) {}

            $dirs = [
                'Data/Images', 'Data/Images/thumb', 'Data/Revisions/Wikiword', 'Data/Revisions/history',
                'Data/Logs/Serverlogs', 'Data/Logs/wordlogs', 'Data/Cache/olddata', 'Data/Cache/oldlogs',
                'Data/Index/Wikiword', 'Data/Users/UserSettings', 'Data/Users/BanUserLog',
                'Data/Protection', 'Data/Watchlist', 'Data/Reactions', 'Data/Posts',
                'Data/Blocklist', 'Data/Stats', 'Data/RateLimit', 'Data/Quantum', 'Data/Avatars',
                'Data/Branding', 'Data/Locks', 'Data/Keys', 'Data/Users/Devices',
            ];
            foreach ($dirs as $d) {
                if (!is_dir(CODEX_ROOT . '/' . $d)) { @mkdir(CODEX_ROOT . '/' . $d, 0755, true); }
            }

            $usersFile = CODEX_ROOT . '/Data/Users/users.json';
            $users = cwJsonStoreExists($usersFile) ? cwReadJson($usersFile) : [];
            foreach ($users as $__n => $__u) {
                if (is_array($__u) && isset($__u['uid'])) { $users[$__n]['uid'] = cwUidOpen((string)$__u['uid']); }
            }
            if (!isset($users[$admin])) {
                $nextUid = '1';
                for ($__i = 1; $__i <= 999999; $__i++) {
                    $__hit = false;
                    foreach ($users as $__u) {
                        if (is_array($__u) && strcasecmp((string)($__u['uid'] ?? ''), (string)$__i) === 0) { $__hit = true; break; }
                    }
                    if (!$__hit) { $nextUid = (string)$__i; break; }
                }
                $users[$admin] = ['uid' => $nextUid, 'hash' => cwHashPassword($adminPw), 'created' => time(),
                                  'group' => 'sysop', 'granted' => time(), 'email' => $adminMail];
                if ($adminPw2nd !== '') {
                    $users[$admin]['pw2'] = cwSecondStore($adminPw2nd);
                }
                foreach ($users as $__n => $__u) {
                    if (is_array($__u) && isset($__u['uid'])) { $users[$__n]['uid'] = cwUidSeal((string)$__u['uid']); }
                }
                if (!cwSaveJson($usersFile, $users)) {
                    $errors[] = iwText('无法写入 Data/Users/users.json，请检查目录权限。');
                }
            }

            
            
            $keyNote = '';
            if ($atrestOn) {
                try {
                    if (function_exists('cwMasterKey')) { cwMasterKey(); }
                } catch (Throwable $e) {
                    $errors[] = iwText('主密钥创建失败：') . $e->getMessage()
                        . ' — ' . iwText('请检查 Data/System/ 目录可写后重试。');
                }

                if (empty($errors)) {
                    if (cwKemReady()) {
                        $keyNote = iwText('加密密钥已就位');
                    } elseif (cwKemInit()) {
                        $keyNote = iwText('加密密钥已就位');
                    } else {
                        
                        
                        
                        $GLOBALS['cfg']['pqc_required'] = false;
                        
                        
                        @file_put_contents(CODEX_ROOT . '/Data/System/pqc_off', date('c') . "\n");
                        $keyNote = iwText('后量子不可用，已退回主密钥加密（数据仍是密文，可在装好 python3 后升级）');
                        codexLog('system', '安装', 'KEM 不可用，退回 AES 落盘');
                    }
                }
            }

            $home = CODEX_ROOT . '/Data/Revisions/Wikiword/首页.g';
            if ($driverSel !== 'file') {
                try {
                    $newCfg = ['driver' => $driverSel];
                    if ($driverSel === 'mysql') {
                        $newCfg['sql'] = ['host' => $dbHost, 'port' => $dbPort, 'dbname' => $dbName,
                                          'user' => $dbUser, 'pass' => $dbPass, 'charset' => 'utf8mb4'];
                        require_once CODEX_ROOT . '/Drivers/SqlDriver.php';
                        $seed = new SqlDriver($newCfg);
                    } else {
                        $newCfg['sqlite'] = ['file' => CODEX_ROOT . '/Data/codexwiki.sqlite'];
                        require_once CODEX_ROOT . '/Drivers/SqliteDriver.php';
                        $seed = new SqliteDriver($newCfg);
                    }
                    if ($seed->readPage('首页') === '') {
                        $seed->savePage('首页', "'''" . $siteName . "''' 已经安装完成。\r\n\r\n== 开始使用 ==\r\n* 点右侧「编辑此页」创建内容\r\n", 'installer');
                    }
                } catch (Throwable $e) {

                }
            } elseif (!is_file($home)) {
                
                $body = cwInstallHomeBody($siteName, $siteUrl, 'zh-hans') ?? ("'''" . $siteName . "'''\n\n已经安装完成。点右侧「编辑此页」创建内容。\n");                if (($homeLocalized = cwInstallHomeBody($siteName, $siteUrl, $lang)) !== null) {
                    $body = $homeLocalized;
                }
                
                
                if ($driverSel !== 'file' && isset($seed) && is_object($seed)) {
                    if (!$seed->savePage('首页', $body, 'installer', '安装说明')) {
                        $errors[] = iwText('首页写入失败：') . (string)($GLOBALS['cwSaveError'] ?? $GLOBALS['cwAtRestError'] ?? '数据库写入失败');
                    }
                } else {
                    $enc = function_exists('cwPageEncode') ? cwPageEncode($body) : '';
                    if ($enc === '') {
                        $errors[] = iwText('首页写入失败：') . (string)($GLOBALS['cwAtRestError'] ?? '加密不可用');
                    } else {
                        if (@file_put_contents($home, $enc) === false) {
                            $errors[] = iwText('首页写入失败：') . iwText('数据库写入失败');
                        }
                    }
                }
            }

            if (empty($errors)) {
                // 首页页脚固定引用这四个初始页面；缺一个都会在全新安装后产生 404。
            foreach (cwInstallDefaultPages($siteName, $siteUrl, (string)$lang) as $__pageTitle => $__pageBody) {
                if ($driverSel !== 'file') {
                    if (isset($seed) && is_object($seed) && $seed->readPage($__pageTitle) === '') {
                        if (!$seed->savePage($__pageTitle, $__pageBody, 'installer', '初始页面')) {
                            $errors[] = iwText('首页写入失败：') . $__pageTitle;
                            codexLog('system', '安装', '初始页面写入失败：' . $__pageTitle);
                        }
                    }
                } else {
                    $__pagePath = CODEX_ROOT . '/Data/Revisions/Wikiword/' . $__pageTitle . '.g';
                    if (!is_file($__pagePath)) {
                        $__pageEnc = cwPageEncode($__pageBody);
                        if ($__pageEnc !== '') {
                            if (@file_put_contents($__pagePath, $__pageEnc) === false) {
                                $errors[] = iwText('首页写入失败：') . $__pageTitle;
                                codexLog('system', '安装', '初始页面写入失败：' . $__pageTitle);
                            }
                        } else {
                            codexLog('system', '安装', '初始页面加密失败：' . $__pageTitle);
                        }
                    }
                }
            }


                // 安装收尾自动建倒排索引，避免新站搜索为空还要手动重建。
                try {
                    $__installCfg = require $settingsFile;
                    if (($__installCfg['driver'] ?? 'file') === 'file') {
                        require_once CODEX_ROOT . '/Drivers/DriverInterface.php';
                        require_once CODEX_ROOT . '/Drivers/FileDriver.php';
                        $__idxDriver = new FileDriver($__installCfg);
                    } elseif (isset($seed) && is_object($seed)) {
                        $__idxDriver = $seed;
                    } else {
                        $__idxDriver = null;
                    }
                    if ($__idxDriver && method_exists($__idxDriver, 'rebuildIndex')) {
                        $__idxDriver->rebuildIndex();
                    }
                } catch (Throwable $__e) {
                    codexLog('system', '安装', '自动建索引失败：' . $__e->getMessage());
                }
                if (empty($errors)) { $done = true; }
            }
        }
    }
    if (!empty($errors) && !empty($settingsCreated) && is_file($settingsFile)) {
        // A failed install must not leave a half-installed CodexWikiSettings.php behind.
        @unlink($settingsFile);
    }
}

$guessHost = $_SERVER['HTTP_HOST'] ?? 'localhost:8082';
$guessScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
$guessUrl = $guessScheme . '://' . $guessHost;
$installTitle = iwText('安装 CodexWiki');
$installLangText = iwText('安装语言');
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($installLang) ?>" dir="<?= htmlspecialchars($langDir) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($installTitle) ?></title>
<link rel="icon" href="resources/favicon.svg" type="image/svg+xml">
<style>
* { box-sizing: border-box; }
body {
    margin: 0;
    padding: 0;
    background: #f8f9fa;
    color: #202122;
    font: 16px/1.6 "Noto Sans CJK SC", "Noto Sans SC", "Droid Sans Fallback", sans-serif;
}
.iw-wrap { max-width: 760px; margin: 0 auto; padding: 28px 20px 48px; }
.iw-head { display:flex; align-items:flex-end; justify-content:space-between; gap:18px; margin-bottom:20px; flex-wrap:wrap; }
.iw-logo { display: flex; align-items: center; gap: 10px; }
.iw-logo-img { width: 36px; height: 36px; border-radius: 50%; object-fit: contain; flex: 0 0 auto; }
.iw-logo-text { font-size: 20px; font-weight: 600; letter-spacing: .2px; }
.iw-langbar { display:flex; align-items:center; gap:8px; font-size:13px; color:#54595d; flex-wrap:wrap; }
.iw-langbar select { max-width:100%; width:238px; height:32px; padding:3px 8px; border:1px solid #c8ccd1; border-radius:2px; background:#fff; font:inherit; }
.iw-card { background: #fff; border: 1px solid #ddd; border-radius: 3px; padding: 26px 30px; }
.iw-h1 { font-size: 25px; font-weight: 600; margin: 0 0 6px; border-bottom: 1px solid #eaecf0; padding-bottom: 12px; }
.iw-sub { color: #54595d; font-size: 14px; margin: 0 0 22px; }
.iw-steps { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; margin: 0 0 24px; }
.iw-step { display:flex; align-items:center; justify-content:center; min-height:34px; font-size: 12.5px; padding: 5px 6px; border: 1px solid #eaecf0; border-radius: 3px; color: #72767d; text-align:center; line-height:1.3; background:#f8f9fa; }
.iw-step.on { background: #bf3e2e; border-color: #bf3e2e; color: #fff; }
.iw-step.done { background: #eaf7f1; border-color: #c6e5d8; color: #14866d; }
.iw-table { width: 100%; border-collapse: collapse; font-size: 14px; margin-bottom: 24px; table-layout: fixed; }
.iw-table td { padding: 8px 10px; border-bottom: 1px solid #eaecf0; vertical-align: top; word-break: break-word; }
.iw-col-name { width: 27%; }
.iw-col-state { width: 25%; }
.iw-col-help { width: 48%; color:#54595d; font-size:12.5px; }
.iw-name { display:block; font-weight:500; }
.iw-name-row { display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
.iw-name-sub { display:block; color:#72767d; font-size:11.5px; font-weight:400; margin-top:1px; }
.iw-state { display:flex; flex-direction:column; gap:2px; }
.iw-state-detail { color:#72767d; font-size:11.5px; }
.iw-ok { color: #14866d; font-weight: 600; }
.iw-bad { color: #c0392b; font-weight: 600; }
.iw-warn { color: #b7791f; font-weight: 600; }
.iw-optional { display:inline-block; margin-top:0; padding:0 5px; border-radius:2px; background:#f1f3f5; color:#72767d; font-size:11px; line-height:1.7; }
.iw-foot { margin-top:14px; text-align:center; font-size:12.5px; color:#72767d; }
.iw-foot a { color:#54595d; text-decoration:none; }
.iw-foot a:hover { color:#36c; text-decoration:underline; }
.iw-label { display: block; font-size: 14px; margin: 16px 0 6px; font-weight: 500; }
.iw-input, .iw-select {
    width: 100%; height: 36px; padding: 6px 10px; font-size: 15px;
    border: 1px solid #c8ccd1; border-radius: 2px; background: #fff; font-family: inherit;
}
.iw-input:focus, .iw-select:focus { outline: none; border-color: #36c; box-shadow: 0 0 0 2px rgba(51,102,204,.15); }
.iw-hint { font-size: 12.5px; color: #72767d; margin: 6px 0 0; }
.iw-btn {
    display: inline-block; height: 38px; padding: 0 22px; line-height: 36px;
    border: 1px solid #c8ccd1; background: #f8f9fa; border-radius: 2px;
    font-size: 15px; cursor: pointer; text-decoration: none; color: #202122;
}
.iw-btn-main { background: #bf3e2e; border-color: #bf3e2e; color: #fff; }
.iw-btn-main:hover { background: #a83527; }
.iw-btn:disabled { opacity: .55; cursor: not-allowed; }
.iw-actions { margin-top: 24px; display: flex; gap: 10px; align-items: center; }
.iw-err { background: #fff2f0; border: 1px solid #ffc9c0; border-left: 4px solid #bf3e2e; padding: 10px 14px; margin-bottom: 18px; font-size: 14px; color: #8a1f14; border-radius: 2px; }
.iw-note { background: #eaf3ff; border-left: 4px solid #36c; padding: 10px 14px; font-size: 13.5px; color: #2b3f66; margin: 18px 0; }
.iw-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0 16px; }
@media (max-width: 620px) {
    .iw-wrap { padding: 20px 14px 36px; }
    .iw-card { padding: 18px 16px; }
    .iw-head { align-items: stretch; flex-direction: column; gap: 12px; }
    .iw-langbar { width: 100%; }
    .iw-langbar select { width: 100%; }
    .iw-steps { grid-template-columns: 1fr 1fr; }
    .iw-table, .iw-table tr, .iw-table td { display: block; width: 100% !important; }
    .iw-table tr { padding: 9px 0; border-bottom: 1px solid #eaecf0; }
    .iw-table td { border: 0; padding: 0; }
    .iw-table .iw-col-state { display: flex; flex-direction: row; align-items: baseline; gap: 8px; margin-top: 2px; }
    .iw-table .iw-state { flex-direction: row; align-items: baseline; gap: 8px; }
    .iw-col-help { margin-top: 3px; font-size: 12px; }
    .iw-grid { grid-template-columns: 1fr; }
}
.iw-ok-big { font-size: 40px; color: #14866d; margin: 4px 0 10px; }

.iw-drivers { display: flex; flex-direction: column; gap: 8px; margin-bottom: 6px; }
.iw-radio {
    display: flex; align-items: flex-start; gap: 8px;
    padding: 9px 12px; border: 1px solid #c8ccd1; border-radius: 2px;
    font-size: 14px; cursor: pointer; background: #fff;
}
.iw-radio:hover { border-color: #a2a9b1; }
.iw-radio input { margin-top: 3px; flex: 0 0 auto; }
.iw-radio span { line-height: 1.5; }
</style>
</head>
<body>
<div class="iw-wrap">
    <div class="iw-head">
        <div class="iw-logo">
            <img class="iw-logo-img" src="resources/logo.png" alt="CodexWiki" width="36" height="36">
            <div class="iw-logo-text">CodexWiki</div>
        </div>
        <div class="iw-langbar">
            <label for="iw_lang"><?= htmlspecialchars($installLangText) ?></label>
            <select id="iw_lang" onchange="location.href='?lang='+encodeURIComponent(this.value)">
                <?php foreach ($langs as $__code => $__info): ?>
                    <option value="<?= htmlspecialchars($__code) ?>" <?= $__code === $installLang ? 'selected' : '' ?>><?= htmlspecialchars(($__info['native'] ?? $__code)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="iw-card">
    <?php if ($done === true): ?>
        <h1 class="iw-h1"><?= h(iwText('安装完成')) ?></h1>
        <div class="iw-ok-big">OK</div>
        <p class="iw-sub"><?= h(iwText('CodexWikiSettings.php 已生成，数据目录已创建，管理员账号已写入。')) ?></p>
        <table class="iw-table">
            <tr><td style="width:34%"><?= h(iwText('配置文件')) ?></td><td>CodexWikiSettings.php</td></tr>
            <tr><td><?= h(iwText('存储方式')) ?></td><td><?= h(['file' => iwText('文件模式'), 'sqlite' => iwText('SQLite'), 'mysql' => iwText('MySQL / MariaDB')][$driverSel] ?? iwText('文件模式')) ?></td></tr>
            <tr><td><?= h(iwText('数据目录')) ?></td><td>Data/Revisions/Wikiword, Data/Users</td></tr>
            <tr><td><?= h(iwText('管理员')) ?></td><td><?= htmlspecialchars($admin ?? '') ?></td></tr>
            <?php if (!empty($keyNote)): ?>
            <tr><td><?= h(iwText('词条加密')) ?></td><td><?= htmlspecialchars($keyNote) ?></td></tr>
            <?php endif; ?>
        </table>
        <div class="iw-actions">
            <a class="iw-btn iw-btn-main" href="./"><?= h(iwText('进入站点')) ?></a>
            <a class="iw-btn" href="?r=login"><?= h(iwText('去登录')) ?></a>
        </div>

    <?php elseif ($done === null): ?>
        <h1 class="iw-h1"><?= h(iwText('已经安装过了')) ?></h1>
        <p class="iw-sub"><?= h(iwText('检测到 CodexWikiSettings.php 已存在，安装程序不会覆盖现有配置。')) ?></p>

        <?php if ($keyAudit !== null): ?>
        <div style="margin:18px 0;padding:12px 14px;border:1px solid #c8ccd1;border-radius:2px;background:#fff">
            <div style="font-weight:600;font-size:14px;margin-bottom:8px"><?= h(iwText('加密密钥体检')) ?></div>
            <?php if ($keyAudit['verify'] === true): ?>
                <p style="font-size:13.5px;margin:0;color:#14866d">
                    <?= h(iwText('正常。密钥匹配。')) ?> (<?= (int)$keyAudit['pqc'] ?>)
                </p>
            <?php elseif ($keyAudit['verify'] === false): ?>
                <p style="font-size:13.5px;margin:0;color:#bf3e2e">
                    <?= h(iwText('密钥与词条不匹配。')) ?> (<?= (int)$keyAudit['pqc'] ?>)
                    <br><?= h(iwText('请从备份恢复原来的 mlkem_sk.enc 和 mlkem_pk.bin。')) ?>
                </p>
            <?php elseif ($keyAudit['enc'] > 0): ?>
                <p style="font-size:13.5px;margin:0;color:#bf3e2e">
                    <?= h(iwText('检测到加密词条，但密钥缺失：公钥在，加密私钥不在。')) ?> (<?= (int)$keyAudit['enc'] ?>)
                </p>
                <p style="font-size:13px;margin:8px 0 0;color:#54595d">
                    <?= h(iwText('这些词条现在解不开。')) ?>
                </p>
            <?php else: ?>
                <p style="font-size:13.5px;margin:0;color:#54595d"><?= h(iwText('没有加密词条。')) ?></p>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="iw-note"><?= h(iwText('如果确实要重装，请先手动删除 CodexWikiSettings.php，再刷新本页面。数据目录与词条不会被删除。')) ?></div>
        <div class="iw-actions">
            <a class="iw-btn iw-btn-main" href="./"><?= h(iwText('进入站点')) ?></a>
        </div>

    <?php else: ?>
        <h1 class="iw-h1"><?= h(iwText('安装 CodexWiki')) ?></h1>
        <p class="iw-sub"><?= h(iwText('没有找到 CodexWikiSettings.php，自动进入安装程序。按下面的步骤填写即可完成部署。')) ?></p>

        <div class="iw-steps">
            <span class="iw-step <?= $allOk ? 'done' : 'on' ?>"><?= h(iwText('1 环境检查')) ?></span>
            <span class="iw-step <?= $allOk ? 'on' : '' ?>"><?= h(iwText('2 站点信息')) ?></span>
            <span class="iw-step"><?= h(iwText('3 管理员账号')) ?></span>
            <span class="iw-step"><?= h(iwText('4 完成')) ?></span>
        </div>

        <table class="iw-table">
            <?php foreach ($checks as $c):
                $__checkName = iwText($c[0]);
                $__checkMain = $__checkName;
                $__checkSub = '';
                if (preg_match('/^(.+?)\s*[（(](.+?)[）)]$/u', $__checkName, $__m)) {
                    $__checkMain = $__m[1];
                    $__checkSub = $__m[2];
                }
            ?>
            <tr>
                <td class="iw-col-name">
                    <span class="iw-name-row">
                        <span class="iw-name"><?= h($__checkMain) ?></span>
                        <?= $c[4] ? '' : '<span class="iw-optional">' . h(iwText('可选')) . '</span>' ?>
                    </span>
                    <?php if ($__checkSub !== ''): ?><span class="iw-name-sub"><?= h($__checkSub) ?></span><?php endif; ?>
                </td>
                <td class="iw-col-state">
                    <span class="iw-state">
                        <?php if ($c[1]): ?>
                            <span class="iw-ok"><?= h(iwText('通过')) ?></span>
                        <?php elseif ($c[4]): ?>
                            <span class="iw-bad"><?= h(iwText('不满足')) ?></span>
                        <?php else: ?>
                            <span class="iw-warn"><?= h(iwText('未安装')) ?></span>
                        <?php endif; ?>
                        <span class="iw-state-detail"><?= htmlspecialchars(iwStatusText((string)$c[2])) ?></span>
                    </span>
                </td>
                <td class="iw-col-help"><?= h(iwText($c[3])) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>

        <?php if (!$allOk): ?>
            <div class="iw-err">
                <div><strong><?= h(iwText('环境检查未通过，缺少以下必需项：')) ?></strong></div>
                <?php foreach ($missing as $m): ?><div>· <?= h(iwText($m)) ?></div><?php endforeach; ?>
                <div style="margin-top:6px"><?= h(iwText('按上表右侧列出的命令安装对应扩展，装完重启 PHP 后刷新本页。')) ?></div>
            </div>
        <?php endif; ?>
        <?php if ($errors): ?>
            <div class="iw-err">
                <?php foreach ($errors as $e): ?>
                    <div>· <?= htmlspecialchars($e) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="">
            <?= csrfField() ?>
            <input type="hidden" name="lang" value="<?= h($installLang) ?>">
            <div class="iw-grid">
                <div>
                    <label class="iw-label" for="site_name"><?= h(iwText('站点名称')) ?></label>
                    <input class="iw-input" id="site_name" name="site_name" maxlength="40"
                           value="<?= htmlspecialchars((string)($_POST['site_name'] ?? 'CodexWiki')) ?>" required>
                </div>
                <div>
                    <label class="iw-label" for="default_lang"><?= h(iwText('默认界面语言')) ?></label>
                    <select class="iw-select" id="default_lang" name="default_lang">
                        <?php foreach ($langs as $code => $info): ?>
                            <option value="<?= htmlspecialchars($code) ?>"
                                <?= (($_POST['default_lang'] ?? $installLang) === $code) ? 'selected' : '' ?>>
                                <?= htmlspecialchars(($info['native'] ?? $code) . ' — ' . ($info['name'] ?? '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <label class="iw-label" for="site_url"><?= h(iwText('站点地址')) ?></label>
            <input class="iw-input" id="site_url" name="site_url" maxlength="200"
                   value="<?= htmlspecialchars((string)($_POST['site_url'] ?? $guessUrl)) ?>" required>
            <p class="iw-hint"><?= h(iwText('用于 RSS、站点地图、导出链接的绝对地址，末尾不要带斜杠。')) ?></p>
            <label class="iw-label"><?= h(iwText('存储方式')) ?></label>
            <div class="iw-drivers">
                <label class="iw-radio">
                    <input type="radio" name="driver" value="file"
                        <?= (($_POST['driver'] ?? 'file') === 'file') ? 'checked' : '' ?> onchange="toggleDb()">
                    <span><?= h(iwText('文件模式：词条存成 gzip 的 .g 文件，无数据库依赖，打包即备份')) ?></span>
                </label>
                <label class="iw-radio">
                    <input type="radio" name="driver" value="sqlite"
                        <?= (($_POST['driver'] ?? '') === 'sqlite') ? 'checked' : '' ?> onchange="toggleDb()">
                    <span><?= h(iwText('SQLite：单文件数据库 Data/codexwiki.sqlite，零服务依赖，读写带事务')) ?></span>
                </label>
                <label class="iw-radio">
                    <input type="radio" name="driver" value="mysql"
                        <?= (($_POST['driver'] ?? '') === 'mysql') ? 'checked' : '' ?> onchange="toggleDb()">
                    <span><?= h(iwText('MySQL / MariaDB：独立数据库，适合多人并发与较大站点')) ?></span>
                </label>
            </div>

            <div id="db-fields" style="display:none">
                <div class="iw-grid">
                    <div>
                        <label class="iw-label" for="db_host"><?= h(iwText('数据库主机')) ?></label>
                        <input class="iw-input" id="db_host" name="db_host"
                               value="<?= htmlspecialchars((string)($_POST['db_host'] ?? '127.0.0.1')) ?>">
                    </div>
                    <div>
                        <label class="iw-label" for="db_port"><?= h(iwText('端口')) ?></label>
                        <input class="iw-input" id="db_port" name="db_port" type="number" min="1" max="65535"
                               value="<?= htmlspecialchars((string)($_POST['db_port'] ?? '3306')) ?>">
                    </div>
                </div>
                <label class="iw-label" for="db_name"><?= h(iwText('数据库名')) ?></label>
                <input class="iw-input" id="db_name" name="db_name" maxlength="64"
                       value="<?= htmlspecialchars((string)($_POST['db_name'] ?? 'codexwiki')) ?>">
                <p class="iw-hint"><?= h(iwText('库不存在时会自动创建（需要账号有 CREATE 权限）。')) ?></p>
                <div class="iw-grid">
                    <div>
                        <label class="iw-label" for="db_user"><?= h(iwText('数据库用户名')) ?></label>
                        <input class="iw-input" id="db_user" name="db_user" maxlength="80"
                               value="<?= htmlspecialchars((string)($_POST['db_user'] ?? 'root')) ?>">
                    </div>
                    <div>
                        <label class="iw-label" for="db_pass"><?= h(iwText('数据库密码')) ?></label>
                        <input class="iw-input" id="db_pass" name="db_pass" type="password" autocomplete="new-password">
                    </div>
                </div>
                <p class="iw-hint"><?= h(iwText('连接测试在建表前完成，失败会直接提示错误原因。')) ?></p>
            </div>

            <div class="iw-grid">
                <div>
                    <label class="iw-label" for="admin_user"><?= h(iwText('管理员用户名')) ?></label>
                    <input class="iw-input" id="admin_user" name="admin_user" maxlength="20" autocomplete="username"
                           value="<?= htmlspecialchars((string)($_POST['admin_user'] ?? '')) ?>" required>
                </div>
                <div>
                    <label class="iw-label" for="admin_email"><?= h(iwText('管理员邮箱')) ?></label>
                    <input class="iw-input" id="admin_email" type="email" name="admin_email" maxlength="254" autocomplete="email"
                           value="<?= htmlspecialchars((string)($_POST['admin_email'] ?? '')) ?>" required>
                </div>
            </div>
            <p class="iw-hint"><?= h(iwText('邮箱必填，用于账号找回与重要通知。')) ?></p>

            <div class="iw-grid">
                <div>
                    <label class="iw-label" for="admin_pass"><?= h(iwText('管理员密码')) ?></label>
                    <input class="iw-input" id="admin_pass" type="password" name="admin_pass" minlength="14" autocomplete="new-password" required>
                </div>
                <div>
                    <label class="iw-label" for="admin_pass2"><?= h(iwText('再输一次密码')) ?></label>
                    <input class="iw-input" id="admin_pass2" type="password" name="admin_pass2" minlength="14" autocomplete="new-password" required>
                </div>
            </div>
            <p class="iw-hint"><?= h(iwText('密码至少 14 位。')) ?></p>
            <label class="iw-label" for="admin_pw2"><?= h(iwText('二级密码（可选，账号找回凭据）')) ?></label>
            <input class="iw-input" id="admin_pw2" type="password" name="admin_pw2" minlength="14" autocomplete="new-password">
            <p class="iw-hint"><?= h(iwText('二级密码与主密码独立存放，登录时可直接用它替代主密码，忘记主密码也能救回账号。留空表示不设置。')) ?></p>
            <p class="iw-hint"><?= h(iwText('密码不会以明文形式保存。口令处理方式可在安装后用命令行工具切换，页面不展示具体算法。')) ?></p>

            <div style="margin:18px 0 6px;padding:12px 14px;border:1px solid #c8ccd1;border-radius:2px;background:#fff">
                <div style="font-weight:600;font-size:14px;margin-bottom:8px"><?= h(iwText('安全选项')) ?></div>
                <label style="display:flex;align-items:flex-start;gap:8px;font-size:13.5px">
                    <input type="checkbox" name="atrest" value="1" <?= isset($_POST['atrest']) || $_SERVER['REQUEST_METHOD'] !== 'POST' ? 'checked' : '' ?> style="margin-top:4px">
                    <span><?= h(iwText('词条正文静态加密：磁盘上的词条与历史以 AES-256-GCM 密文保存，账号、配置与日志保持明文便于运维。')) ?></span>
                </label>
            </div>

            <?php if ($keyAudit !== null): ?>
            <div style="margin:18px 0 6px;padding:12px 14px;border:1px solid #c8ccd1;border-radius:2px;background:#fff">
                <div style="font-weight:600;font-size:14px;margin-bottom:8px"><?= h(iwText('加密密钥体检')) ?></div>
                <?php if ($keyAudit['enc'] === 0 && !$keyAudit['hasPk'] && !$keyAudit['hasSk']): ?>
                    <p style="font-size:13.5px;margin:0;color:#54595d">
                        <?= h(iwText('当前没有任何加密词条，也没有密钥。保存后会自动生成一对 ML-KEM-768 密钥，公钥存盘、私钥用主密钥加密后存盘。')) ?>
                    </p>
                <?php elseif ($keyAudit['verify'] === true): ?>
                    <p style="font-size:13.5px;margin:0;color:#14866d">
                        <?= h(iwText('正常。密钥匹配。')) ?> (<?= (int)$keyAudit['pqc'] ?>)
                    </p>
                <?php elseif ($keyAudit['verify'] === false): ?>
                    <p style="font-size:13.5px;margin:0;color:#bf3e2e">
                        <?= h(iwText('密钥与现有词条不匹配。')) ?> (<?= (int)$keyAudit['pqc'] ?>)
                        <br><?= h(iwText('请从备份恢复原来的 mlkem_sk.enc 和 mlkem_pk.bin。')) ?>
                    </p>
                <?php elseif ($keyAudit['enc'] > 0 && (!$keyAudit['hasPk'] || !$keyAudit['hasSk'])): ?>
                    <p style="font-size:13.5px;margin:0 0 8px;color:#bf3e2e">
                        <?= h(iwText('检测到加密词条，但密钥缺失：公钥在，加密私钥不在。')) ?> (<?= (int)$keyAudit['enc'] ?>)
                        <br><?= h(iwText('这些词条现在解不开。')) ?>
                    </p>
                    <label style="display:flex;align-items:flex-start;gap:8px;font-size:13.5px">
                        <input type="checkbox" name="gen_key" value="1" style="margin-top:4px">
                        <span><?= h(iwText('生成一对新密钥（只对以后写入的词条生效，上面这些旧词条不会因此恢复）。')) ?> <?= h(iwText('能拿到备份的话，先把备份的密钥放回 Data/Keys/ 再安装。')) ?></span>
                    </label>
                <?php else: ?>
                    <p style="font-size:13.5px;margin:0;color:#54595d">
                        <?= h(iwText('当前没有加密词条，密钥状态：公钥在，加密私钥在。')) ?>
                    </p>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="iw-note">
                <?= h(iwText('安装会写入 CodexWikiSettings.php、创建数据目录、写入 Data/Users/users.json 的管理员，并在没有首页词条时生成一个。已有数据不会被覆盖。')) ?>
            </div>

            <div class="iw-actions">
                <button class="iw-btn iw-btn-main" type="submit"<?= $allOk ? '' : ' disabled' ?>><?= h(iwText('开始安装')) ?></button>
                <a class="iw-btn" href="./"><?= h(iwText('返回首页')) ?></a>
            </div>
        </form>
    <?php endif; ?>
    </div>
    <div class="iw-foot">
        <a href="LICENSE" target="_blank" rel="noopener"><?= h(iwText('GNU GPL v3')) ?></a>
    </div>
</div>
<script>
function toggleDb() {
    var sel = document.querySelector('input[name="driver"]:checked');
    var box = document.getElementById('db-fields');
    if (!box) return;
    box.style.display = (sel && sel.value === 'mysql') ? 'block' : 'none';
}
toggleDb();
</script>
</body>
</html>
