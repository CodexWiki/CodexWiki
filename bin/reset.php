<?php
declare(strict_types=1);



$root = dirname(__DIR__);
if (!is_file($root . '/Code/crypto.php')) {
    fwrite(STDERR, "找不到 CodexWiki 根目录，请在站点目录内运行。\n");
    exit(1);
}

define('CODEX_ROOT', $root);
define('CODEX_INSTALL', true);
require_once CODEX_ROOT . '/Code/crypto.php';
require_once CODEX_ROOT . '/Code/atrest.php';
require_once CODEX_ROOT . '/Code/jsonstore.php';

$argvList = $argv ?? [];
$confirm  = false;
$wipeKeys = false;
$install  = false;
$admin    = '';
$pass     = '';
$site     = 'CodexWiki';
$mail     = '';
$pw2      = '';
$lang     = 'zh-hans';

foreach ($argvList as $a) {
    if ($a === '--confirm')  { $confirm  = true; }
    if ($a === '--wipe-keys'){ $wipeKeys = true; }
    if ($a === '--install')  { $install  = true; }
    if (str_starts_with($a, '--admin=')) { $admin = substr($a, 8); }
    if (str_starts_with($a, '--pass='))  { $pass  = substr($a, 7); }
    if (str_starts_with($a, '--site='))  { $site  = substr($a, 7); }
    if (str_starts_with($a, '--mail='))  { $mail  = substr($a, 7); }
    if (str_starts_with($a, '--pw2='))   { $pw2   = substr($a, 6); }
    if (str_starts_with($a, '--lang='))  { $lang  = substr($a, 7); }
}

function say(string $s): void { echo $s, "\n"; }
function n(int $i): string { return number_format($i); }

if (isset($argvList[1]) && in_array($argvList[1], ['-h', '--help'], true)) {
    say('用法：');
    say('  php bin/reset.php                              预览，不动手');
    say('  php bin/reset.php --confirm                    重置（自动备份到站点外）');
    say('  php bin/reset.php --confirm --wipe-keys        连密钥一起清掉');
    say('  php bin/reset.php --confirm --install --admin=名 --pass=密码 [--site=站名] [--mail=邮箱] [--pw2=二级密码] [--lang=语言代码]');
    exit(0);
}



$countFiles = static function (string $dir): int {
    if (!is_dir($dir)) { return 0; }
    $c = 0;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $f) { if ($f->isFile()) { $c++; } }
    return $c;
};

$sizeOf = static function (string $dir): string {
    if (!is_dir($dir)) { return '—'; }
    $b = 0;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $f) { if ($f->isFile()) { $b += $f->getSize(); } }
    if ($b >= 1048576) { return round($b / 1048576, 1) . ' MB'; }
    if ($b >= 1024)    { return round($b / 1024, 1) . ' KB'; }
    return $b . ' B';
};

$targets = [
    'Data/Revisions' => '全部词条与历史修订',
    'Data/Images'    => '上传的图片与缩略图',
    'Data/Index'     => '倒排索引',
    'Data/Cache'     => '页面与解析缓存',
    'Data/Logs'      => '审计与操作日志',
    'Data/Backups'   => '站点内备份',
    'Data/Users'     => '账号、设备、个人设置',
    'Data/RateLimit' => '登录限流计数',
    'Data/Blocklist' => '黑名单',
    'Data/Quantum'   => '后量子运行时',
];

say('CodexWiki 重置工具');
say('站点目录：' . $root);
say('');

say('将被移走的内容：');
foreach ($targets as $d => $label) {
    $p = $root . '/' . $d;
    if (is_dir($p)) {
        say(sprintf('  %-16s %-6s %6s 个文件   %s', $d, $sizeOf($p), n($countFiles($p)), $label));
    }
}
if (is_file($root . '/CodexWikiSettings.php')) {
    say('  CodexWikiSettings.php            ——      配置文件（删除后回到未安装状态）');
}
say('');

$pk = $root . '/Data/Keys/mlkem_pk.bin';
$sk = $root . '/Data/Keys/mlkem_sk.enc';

$mk = '';
$mkDir = $root . '/Data/System';
foreach (glob($mkDir . '/*') ?: [] as $f) {
    $bn = basename($f);
    if ($bn === 'SHA256' && @filesize($f) === 32) { $mk = $f; break; }
    if (strlen($bn) === 64 && ctype_xdigit($bn) && @filesize($f) === 32) { $mk = $f; break; }
}
$mkLabel = $mk === '' ? 'Data/System/<摘要名>' : 'Data/System/' . basename($mk);
say('密钥处理：');
say('  ' . (is_file($pk) ? '保留' : '缺失') . '  Data/Keys/mlkem_pk.bin（公钥）');
say('  ' . (is_file($sk) ? '保留' : '缺失') . '  Data/Keys/mlkem_sk.enc（加密私钥）');
say('  ' . ($mk !== '' ? '保留' : '缺失') . '  ' . $mkLabel . '（主密钥）');
if ($wipeKeys) {
    say('  ⚠ --wipe-keys 已开启：以上三项会被一起清掉，所有旧密文永久解不开。');
} else {
    say('  默认保留。删掉它们不会让站点更安全，只会让已有密文变成永久乱码。');
}
say('');

if (!$confirm) {
    say('以上只是预览，什么都没有动。');
    say('确认执行就把 --confirm 加上。');
    exit(0);
}



require_once CODEX_ROOT . '/Code/pwclient.php';

$usersFile = CODEX_ROOT . '/Data/Users/users.json';
$rawUsers = cwJsonStoreRead($usersFile);
if (cwAtRestIsEncrypted($rawUsers)) { $rawUsers = cwAtRestDecode($rawUsers); }
$users = is_string($rawUsers) ? (json_decode($rawUsers, true) ?: []) : [];

$sysopName = '';
$sysopRow  = [];
foreach ($users as $name => $row) {
    if (($row['group'] ?? '') === 'sysop') { $sysopName = (string)$name; $sysopRow = $row; break; }
}

if ($sysopRow !== []) {
    echo "重置会清空全部内容。请输入管理员「{$sysopName}」的密码确认：";
    $pw = trim((string)fgets(STDIN));
    if ($pw === '') { fwrite(STDERR, "\n没有输入密码，已中止。\n"); exit(1); }
    if (!cwVerifyPassword($sysopName, $pw, $sysopRow)) {
        fwrite(STDERR, "\n密码不正确，已中止。什么都没动。\n");
        exit(1);
    }
    say('身份确认通过。');
} else {
    say('当前站点还没有管理员账号（未安装状态），跳过密码确认。');
}



$stdin = fopen('php://stdin', 'r');
stream_set_blocking($stdin, false);
say('');
say('10 秒后开始重置。想反悔就按回车，或直接 Ctrl+C。');
for ($i = 10; $i >= 1; $i--) {
    echo "\r  还剩 {$i} 秒…   ";
    $line = fgets($stdin);
    if ($line !== false && trim($line) !== '') {
        say('');
        say('已取消，什么都没动。');
        exit(0);
    }
    sleep(1);
}
say('');
say('倒计时结束，开始执行。');
say('');




$backupName = 'cw-backup-' . date('Ymd-His') . '.cw';
$homeDir = getenv('HOME') ?: dirname($root);
$backupPath = rtrim($homeDir, '/') . '/' . $backupName;

$tarOk = (bool)trim((string)@shell_exec('command -v tar 2>/dev/null'));




$hasPayload = false;
if (is_dir($root . '/Data')) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root . '/Data', FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $f) {
        if ($f->isFile() && $f->getFilename() !== '.gitkeep' && $f->getSize() > 0) {
            $hasPayload = true;
            break;
        }
    }
}
if (!$hasPayload) {
    say('数据目录是空的（全新部署），跳过备份');
}
if ($tarOk && $hasPayload) {
    $items = ['Data', 'CodexWikiSettings.php', 'Caddyfile', 'cw-cert.pem', 'cw-key.pem', 'caddy.log'];
    $exist = [];
    foreach ($items as $it) { if (file_exists($root . '/' . $it)) { $exist[] = $it; } }
    $cmd = sprintf(
        'cd %s && tar czf %s %s 2>&1',
        escapeshellarg($root), escapeshellarg($backupPath), implode(' ', array_map('escapeshellarg', $exist))
    );
    $out = [];
    $rc = 0;
    exec($cmd, $out, $rc);
    if ($rc !== 0 || !is_file($backupPath)) {
        fwrite(STDERR, "备份失败：" . implode(' ', $out) . "\n没有做任何删除。\n");
        exit(1);
    }
    $bytes = filesize($backupPath);
    say('备份完成：' . $backupPath);
    say('  大小 ' . ($bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : round($bytes / 1024, 1) . ' KB')
        . '，包含 ' . implode('、', $exist));
    say('  这个文件里含密钥，请加密后离线保存，别和外传的东西放一起。');
} else {
    
    $backupDir = dirname($root) . '/cw-reset-backup-' . date('Ymd-His');
    if (!@mkdir($backupDir, 0700, true)) { fwrite(STDERR, "无法创建备份目录。\n"); exit(1); }
    foreach (['Data', 'CodexWikiSettings.php'] as $it) {
        if (file_exists($root . '/' . $it)) { @rename($root . '/' . $it, $backupDir . '/' . $it); }
    }
    $backupPath = $backupDir;
    say('系统没有 tar，改为把数据整体移到：' . $backupDir);
}
say('');



foreach ($targets as $d => $_) {
    $p = $root . '/' . $d;
    if (is_dir($p)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            if ($f->isDir()) { @rmdir($f->getPathname()); } else { @unlink($f->getPathname()); }
        }
        @rmdir($p);
    }
}
if (is_file($root . '/CodexWikiSettings.php')) { @unlink($root . '/CodexWikiSettings.php'); }

if ($wipeKeys) {
    foreach ([$root . '/Data/Keys', $root . '/Data/System'] as $kept) {
        if (is_dir($kept)) {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($kept, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $f) {
                if ($f->isDir()) { @rmdir($f->getPathname()); } else { @unlink($f->getPathname()); }
            }
            @rmdir($kept);
        }
    }
    say('密钥已清空，站点内不再有任何密钥文件。');
    say('');
}


$driver = 'file';
if (is_file(CODEX_ROOT . '/CodexWikiSettings.php')) {
    $cfg = @include CODEX_ROOT . '/CodexWikiSettings.php';
    if (is_array($cfg) && isset($cfg['driver'])) { $driver = (string)$cfg['driver']; }
}
if (is_file($root . '/Data/codexwiki.sqlite')) {
    say('SQLite 数据库文件已随备份包一起存下。');
}
if ($driver === 'mysql') {
    say('当前驱动是 MySQL，数据库内容不在备份包里。');
    say('重置前请自行导出：mysqldump -u 用户 -p 库名 > dump.sql');
}
say('');



$dirs = [
    'Data/Images', 'Data/Images/thumb', 'Data/Revisions/Wikiword', 'Data/Revisions/history',
    'Data/Logs', 'Data/Logs/Serverlogs', 'Data/Logs/wordlogs',
    'Data/Cache', 'Data/Cache/pages', 'Data/Cache/plain', 'Data/Cache/tags',
    'Data/Cache/olddata', 'Data/Cache/oldlogs', 'Data/Index/Wikiword',
    'Data/Users', 'Data/Users/UserSettings', 'Data/Users/Devices', 'Data/Users/BanUserLog',
    'Data/Backups', 'Data/System', 'Data/Keys', 'Data/Quantum',
    'Data/RateLimit', 'Data/Blocklist', 'Data/Avatars', 'Data/Watchlist', 'Data/Discussions', 'Data/Protection',
];
foreach ($dirs as $d) {
    if (!is_dir($root . '/' . $d)) { @mkdir($root . '/' . $d, 0755, true); }
}
say('数据目录已重建为空（' . count($dirs) . ' 个）。');



if (!$install) {
    say('');
    say('重置完成。访问 install.php 走安装向导，或加 --install 让它直接装好。');
    exit(0);
}

if ($admin === '' || $pass === '') {
    fwrite(STDERR, "--install 需要 --admin=名字 与 --pass=密码。\n");
    exit(1);
}
if (mb_strlen($pass) < 8) {
    fwrite(STDERR, "密码至少 8 位。\n");
    exit(1);
}
if (!preg_match('/^[\p{Han}A-Za-z0-9_\-]{2,20}$/u', $admin)) {
    fwrite(STDERR, "管理员用户名需 2-20 位，仅中文、字母、数字、下划线、短横线。\n");
    exit(1);
}
if ($pw2 !== '' && mb_strlen($pw2) < 8) {
    fwrite(STDERR, "二级密码至少 8 位，或干脆别传 --pw2。\n");
    exit(1);
}
if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "邮箱格式不正确。\n");
    exit(1);
}
if ($mail === '') { $mail = 'admin@' . (parse_url('http://localhost', PHP_URL_HOST) ?: 'localhost'); }

$lang = preg_replace('/[^A-Za-z0-9_-]/', '', $lang) ?? 'zh-hans';
if ($lang === '' || !is_file(CODEX_ROOT . '/Languages/packs/' . $lang . '.php')) {
    $lang = 'zh-hans';
}

require_once CODEX_ROOT . '/Code/crypto.php';
require_once CODEX_ROOT . '/Code/pwclient.php';
require_once CODEX_ROOT . '/Code/security.php';
require_once CODEX_ROOT . '/Code/atrest.php';
require_once CODEX_ROOT . '/Code/jsonstore.php';
require_once CODEX_ROOT . '/Code/kem.php';


$keyNote = '';
if (cwKemReady()) {
    $keyNote = '沿用现有密钥，指纹 ' . cwKemFingerprint();
} elseif (cwKemInit()) {
    $keyNote = '已生成 ML-KEM-768 密钥对，指纹 ' . cwKemFingerprint();
} else {
    
    
    @mkdir(CODEX_ROOT . '/Data/System', 0775, true);
    @file_put_contents(CODEX_ROOT . '/Data/System/pqc_off', date('c') . "\n");
    $GLOBALS['cfg']['pqc_required'] = false;
    $keyNote = '后量子不可用（' . (string)($GLOBALS['cwKemError'] ?? '未找到 python3/kyber_py')
        . '），已退回主密钥加密';
}
say('密钥：' . $keyNote);


$php = "<?php\n/**\n * CodexWiki 全局配置（由 bin/reset.php 于 " . date('Y-m-d H:i:s') . " 生成）\n */\n\nreturn array_merge(\n"
     . "    require __DIR__ . '/Code/default_settings.php',\n    [\n"
     . "        'site_name'    => " . var_export($site, true) . ",\n"
     . "        'site_url'     => 'http://127.0.0.1:8080',\n"
     . "        'default_lang' => " . var_export($lang, true) . ",\n"
     . "        'driver'       => 'file',\n"
     . "        'security' => [\n"
     . "            'require_hardware' => false,\n"
     . "        ],\n"
     . "        'atrest' => [\n"
     . "            'enabled' => true,\n"
     . "        ],\n"
     . "    ]\n);\n";
if (@file_put_contents(CODEX_ROOT . '/CodexWikiSettings.php', $php, LOCK_EX) === false) {
    fwrite(STDERR, "无法写入 CodexWikiSettings.php。\n");
    exit(1);
}
say('配置：CodexWikiSettings.php 已生成（驱动 file，静态加密开启）');


$usersFile = CODEX_ROOT . '/Data/Users/users.json';
$users = [];
if (cwJsonStoreExists($usersFile)) {
    $rawUsers = cwJsonStoreRead($usersFile);
    if (cwAtRestIsEncrypted($rawUsers)) { $rawUsers = cwAtRestDecode($rawUsers); }
    $users = is_string($rawUsers) ? (json_decode($rawUsers, true) ?: []) : [];
    foreach ($users as $__n => $__u) {
        if (is_array($__u) && isset($__u['uid'])) { $users[$__n]['uid'] = cwUidOpen((string)$__u['uid']); }
    }
}
$adminUid = '1';
for ($__i = 1; $__i <= 999999; $__i++) {
    $__hit = false;
    foreach ($users as $__n => $__u) {
        if ($__n !== $admin && is_array($__u) && strcasecmp((string)($__u['uid'] ?? ''), (string)$__i) === 0) { $__hit = true; break; }
    }
    if (!$__hit) { $adminUid = (string)$__i; break; }
}
$users[$admin] = [
    'uid'     => $adminUid,
    'hash'    => cwHashPassword($pass) ,
    'created' => time(),
    'group'   => 'sysop',
    'granted' => time(),
    'email'   => $mail,
];


if ($pw2 !== '') {
    $users[$admin]['pw2'] = cwSecondStore($pw2);
}
foreach ($users as $__n => $__u) {
    if (is_array($__u) && isset($__u['uid'])) { $users[$__n]['uid'] = cwUidSeal((string)$__u['uid']); }
}
$jsonUsers = json_encode($users, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
if (is_string($jsonUsers)) { $jsonUsers = cwAtRestJsonEncode($jsonUsers); }
if (cwJsonStoreIsDb()) { cwJsonStoreWrite($usersFile, $jsonUsers); } else { @file_put_contents($usersFile, $jsonUsers); @chmod($usersFile, 0600); }
say('管理员：' . $admin . ' 已写入（sysop，密码哈希存储）');


require_once CODEX_ROOT . '/Code/install_default_pages.php';
$siteUrlForPages = 'http://127.0.0.1:8080';

$home = CODEX_ROOT . '/Data/Revisions/Wikiword/首页.g';
if (!is_file($home)) {
    $body = "'''" . $site . "'''\n\n"
          . "这是命令行重装后自动生成的首页，已加密保存（磁盘上不会有明文）。\n\n"
          . "== 下一步 ==\n"
          . "* 用刚才设的管理员账号登录\n"
          . "* 点「编辑此页」把这段换成你自己的内容\n"
          . "* 访问 install.php 可查看加密密钥体检结果\n";
    if (($__homeLocalized = cwInstallHomeBody($site, $siteUrlForPages, $lang)) !== null) {
        $body = $__homeLocalized;
    }
    $enc = function_exists('cwPageEncode') ? cwPageEncode($body) : '';
    if ($enc === '') {
        fwrite(STDERR, '首页写入失败：' . (string)($GLOBALS['cwAtRestError'] ?? '加密不可用') . "\n");
    } else {
        @file_put_contents($home, $enc);
        say('首页：已生成加密引导页');
    }
}

foreach (cwInstallDefaultPages($site, $siteUrlForPages, $lang) as $__pageTitle => $__pageBody) {
    $__pagePath = CODEX_ROOT . '/Data/Revisions/Wikiword/' . str_replace(
        ['%', '/', '\\', '*', '?', '[', ']'],
        ['%25', '%2F', '%5C', '%2A', '%3F', '%5B', '%5D'],
        $__pageTitle
    ) . '.g';
    if (is_file($__pagePath)) { continue; }
    $__pageEnc = cwPageEncode($__pageBody);
    if ($__pageEnc === '') {
        fwrite(STDERR, '初始页面加密失败：' . $__pageTitle . '（' . (string)($GLOBALS['cwAtRestError'] ?? '加密不可用') . "）\n");
        continue;
    }
    if (@file_put_contents($__pagePath, $__pageEnc) === false) {
        fwrite(STDERR, '初始页面写入失败：' . $__pageTitle . "\n");
        continue;
    }
    say('初始页面：' . $__pageTitle . ' 已生成');
}

try {
    if (!function_exists('cwHook')) {
        function cwHook(string $name, array $args = []): void {}
    }
    require_once CODEX_ROOT . '/Drivers/DriverInterface.php';
    require_once CODEX_ROOT . '/Drivers/FileDriver.php';
    $__resetCfg = require CODEX_ROOT . '/CodexWikiSettings.php';
    if (($__resetCfg['driver'] ?? 'file') === 'file') {
        $__resetDriver = new FileDriver($__resetCfg);
        if (method_exists($__resetDriver, 'rebuildIndex')) {
            $__resetDriver->rebuildIndex();
            say('索引：已重建');
        }
    }
} catch (Throwable $__e) {
    fwrite(STDERR, '索引重建失败（可稍后在维护页手动重建）：' . $__e->getMessage() . "\n");
}

say('');
say('重装完成。启动服务后访问站点即可，管理员账号 ' . $admin . '。');


$__undoPath = $backupDir ?? $backupPath;
say('如需撤销：把 ' . $__undoPath . ' 里的内容搬回站点目录。');
