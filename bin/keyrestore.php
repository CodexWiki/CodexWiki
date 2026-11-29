<?php

declare(strict_types=1);

$root = dirname(__DIR__);
define('CODEX_ROOT', $root);

$args = array_slice($argv, 1);
$file = '';
$force = false;
foreach ($args as $a) {
    if ($a === '--force') { $force = true; continue; }
    if ($file === '') { $file = $a; }
}

if ($file === '') {
    fwrite(STDERR, "用法：php bin/keyrestore.php <keys.zip|keys.tar.gz> [--force]\n");
    exit(1);
}
if (!is_file($file)) {
    fwrite(STDERR, "文件不存在：{$file}\n");
    exit(1);
}

$tmp = sys_get_temp_dir() . '/cwkeyrestore_' . bin2hex(random_bytes(4));
@mkdir($tmp, 0700, true);

$ok = false;
if (class_exists('PharData')) {
    try {
        $arc = new PharData($file);
        $arc->extractTo($tmp, null, true);
        $ok = true;
    } catch (Throwable $e) {
        
    }
}
if (!$ok && class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    if ($zip->open($file) === true) { $zip->extractTo($tmp); $zip->close(); $ok = true; }
}
if (!$ok) {
    fwrite(STDERR, "无法识别这个包（只支持 zip / tar.gz）。\n");
    exit(1);
}

$found = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($tmp) + 1));
    $found[$rel] = $f->getPathname();
}

$master = '';
foreach ($found as $rel => $path) {
    if (strpos($rel, 'Data/System/') === 0 && filesize($path) === 32) { $master = $path; }
}
$pk = $found['Data/Keys/mlkem_pk.bin'] ?? '';
$sk = $found['Data/Keys/mlkem_sk.enc'] ?? '';

if ($master === '' || $pk === '' || $sk === '') {
    fwrite(STDERR, "包里缺东西：需要 Data/System 下 32 字节主密钥、Data/Keys/mlkem_pk.bin 与 mlkem_sk.enc。\n");
    exit(1);
}

$dstMaster = CODEX_ROOT . '/Data/System/' . hash('sha256', (string)file_get_contents($master));
$dstPk = CODEX_ROOT . '/Data/Keys/mlkem_pk.bin';
$dstSk = CODEX_ROOT . '/Data/Keys/mlkem_sk.enc';



$curMaster = '';
foreach (glob(CODEX_ROOT . '/Data/System/*') ?: [] as $c) {
    if (is_file($c) && filesize($c) === 32) { $curMaster = $c; break; }
}
$anyExist = is_file($dstPk) || is_file($dstSk) || $curMaster !== '';

if ($anyExist && !$force) {
    if ($curMaster !== '') {
        fwrite(STDERR, "当前已有主密钥，恢复包里的指纹是 "
            . substr(hash('sha256', (string)file_get_contents($master)), 0, 16)
            . "，现有的是 " . substr(hash('sha256', (string)file_get_contents($curMaster)), 0, 16) . "。\n");
    }
    fwrite(STDERR, "为避免把现有密文变成永久打不开，未覆盖任何文件。确认要用包里的密钥替换，加 --force。\n");
    exit(2);
}

@mkdir(dirname($dstMaster), 0700, true);
@mkdir(dirname($dstPk), 0700, true);

if (!@copy($master, $dstMaster)) { fwrite(STDERR, "主密钥写入失败。\n"); exit(1); }
@chmod($dstMaster, 0600);
if (!@copy($pk, $dstPk)) { fwrite(STDERR, "公钥写入失败。\n"); exit(1); }
if (!@copy($sk, $dstSk)) { fwrite(STDERR, "私钥写入失败。\n"); exit(1); }
@chmod($dstSk, 0600);

echo "密钥已恢复：\n";
echo "  主密钥 ", $dstMaster, "\n";
echo "  公钥   ", $dstPk, "\n";
echo "  私钥   ", $dstSk, "\n";
echo "下一步：php tools/keycheck.php\n";
