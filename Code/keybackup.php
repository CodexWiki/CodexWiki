<?php
declare(strict_types=1);

if (!isLoggedIn()) { requireLogin(); }

$isAdmin = userGroup() === 'sysop';
if (!$isAdmin) {
    http_response_code(403);
    $GLOBALS['pageTitle'] = t('perm_denied', '权限不足');
    require CODEX_ROOT . '/Skins/default/header.php';
    echo '<div class="mw-page-title">' . h(t('perm_denied', '权限不足')) . '</div>';
    echo '<div class="mw-notice mw-notice-warning"><div>这个页面只对管理员开放。</div></div>';
    require CODEX_ROOT . '/Skins/default/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . linkTo('health'));
    exit;
}
if (!csrfCheck()) {
    http_response_code(403);
    exit('无效的请求令牌');
}

$mf = function_exists('cwMasterKeyFile') ? cwMasterKeyFile() : CODEX_ROOT . '/Data/System/SHA256';
$files = [];
if (is_file($mf) && filesize($mf) === 32) {
    $files['Data/System/' . basename($mf)] = $mf;
} else {
    
    if (is_file(CODEX_ROOT . '/Data/System/SHA256')) {
        $files['Data/System/SHA256'] = CODEX_ROOT . '/Data/System/SHA256';
    }
}
foreach (['mlkem_pk.bin', 'mlkem_sk.enc'] as $n) {
    $p = CODEX_ROOT . '/Data/Keys/' . $n;
    if (is_file($p)) { $files['Data/Keys/' . $n] = $p; }
}

if (count($files) < 3) {
    http_response_code(409);
    exit('密钥不齐（需要主密钥 + 公钥 + 加密私钥），不生成残缺备份。');
}

$tmpDir = sys_get_temp_dir() . '/cwkeys-' . bin2hex(random_bytes(12));
if (!@mkdir($tmpDir, 0700, true) && !is_dir($tmpDir)) {
    http_response_code(500);
    exit('无法创建临时目录。');
}
$tmp = $tmpDir . '/keys';

$howto = implode("\n", [
    'CodexWiki 密钥备份',
    '生成时间：' . date('Y-m-d H:i:s'),
    '',
    '这个包里是解开 Data/Revisions 下所有 CWENC4 词条的唯一钥匙。',
    '',
    '恢复方法：',
    '1. 把主密钥文件放回新站的主密钥目录（32 字节，旧版本可能命名为 SHA256）',
    '2. 把 Data/Keys/mlkem_pk.bin 与 mlkem_sk.enc 放回 Data/Keys/',
    '3. 在新站执行：php tools/keycheck.php',
    '4. 看到「密钥与数据匹配，可以正常读写」即可',
    '',
    '注意：不要重新安装、不要让程序重新生成密钥，换一套密钥会让旧词条永久打不开。',
    '本文件与密钥同等级敏感，建议离线保存（U 盘 / 密码管理器附件）。',
]);



$useZip = class_exists('ZipArchive');
$ext = $useZip ? 'zip' : 'tar.gz';
$arcPath = $tmp . '.' . ($useZip ? 'zip' : 'tar');

if ($useZip) {
    $zip = new ZipArchive();
    if ($zip->open($arcPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        http_response_code(500); exit('无法创建压缩包。');
    }
    foreach ($files as $arc => $src) { $zip->addFile($src, $arc); }
    $zip->addFromString('如何恢复.txt', $howto);
    if (!$zip->close()) { @unlink($arcPath); http_response_code(500); exit('压缩包写入失败。'); }
} else {
    try {
        @unlink($arcPath);
        $tar = new PharData($arcPath);
        foreach ($files as $arc => $src) { $tar->addFile($src, $arc); }
        $tar->addFromString('如何恢复.txt', $howto);
        $tar->compress(Phar::GZ);
        unset($tar);
        $gz = $arcPath . '.gz';
        if (!is_file($gz)) { http_response_code(500); exit('压缩包写入失败。'); }
        @rename($gz, $tmp . '.tar.gz');
        $arcPath = $tmp . '.tar.gz';
    } catch (Throwable $e) {
        http_response_code(500);
        exit('打包失败，请检查 Data 目录权限后重试。');
    }
}

if (!is_file($arcPath)) { http_response_code(500); exit('压缩包生成失败。'); }


@chmod($arcPath, 0600);

$name = 'codexwiki-keys-' . date('Ymd-His') . '.' . $ext;
$size = (int)filesize($arcPath);

while (ob_get_level() > 0) { ob_end_clean(); }
header('Content-Type: ' . ($useZip ? 'application/zip' : 'application/gzip'));
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . $size);
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
readfile($arcPath);
@unlink($arcPath);
@rmdir($tmpDir);
exit;
