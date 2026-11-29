<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("不是命令行环境。\n"); }

$root = dirname(__DIR__);
if (!is_file($root . '/Code/atrest.php')) {
    fwrite(STDERR, "请在 CodexWiki 根目录内运行本脚本。\n");
    exit(1);
}
define('CODEX_ROOT', $root);
define('CODEX_INSTALL', true);

require_once CODEX_ROOT . '/Code/crypto.php';
require_once CODEX_ROOT . '/Code/atrest.php';
require_once CODEX_ROOT . '/Code/kem.php';

function kc_line(string $k, string $v, bool $ok = true): void
{
    printf("%-26s %-44s %s\n", $k, $v, $ok ? '[OK]' : '[!]');
}

echo "CodexWiki 密钥体检\n";
echo str_repeat('-', 78), "\n";


$mf = function_exists('cwMasterKeyFile') ? cwMasterKeyFile() : CODEX_ROOT . '/Data/System/SHA256';
$pkPath = CODEX_ROOT . '/Data/Keys/mlkem_pk.bin';
$skPath = CODEX_ROOT . '/Data/Keys/mlkem_sk.enc';

$mfSz = is_file($mf) ? (int)@filesize($mf) : 0;
$pkSz = is_file($pkPath) ? (int)@filesize($pkPath) : 0;
$skSz = is_file($skPath) ? (int)@filesize($skPath) : 0;

kc_line('主密钥 SHA256', is_file($mf) ? $mfSz . ' 字节' : '缺失', $mfSz === 32);
kc_line('后量子公钥', is_file($pkPath) ? $pkSz . ' 字节' : '缺失', $pkSz > 0);
kc_line('加密私钥', is_file($skPath) ? $skSz . ' 字节' : '缺失', $skSz > 0);

if ($mfSz === 32) {
    kc_line('主密钥指纹', substr(hash('sha256', (string)@file_get_contents($mf)), 0, 16));
}
if ($pkSz > 0 && function_exists('cwKemFingerprint')) {
    kc_line('公钥指纹', cwKemFingerprint() !== '' ? cwKemFingerprint() : '（文件不可识别）',
        cwKemFingerprint() !== '');
}


$py = trim((string)@shell_exec('command -v python3 2>/dev/null'));
kc_line('python3', $py !== '' ? $py : '未找到', $py !== '');
$kyber = is_dir(CODEX_ROOT . '/tools/pqc/kyber_py');
kc_line('kyber_py', $kyber ? '已随包提供' : '缺失', $kyber);

$ready = function_exists('cwKemReady') && cwKemReady();
kc_line('密钥齐全', $ready ? '是' : '否', $ready);
$pqcOff = is_file(CODEX_ROOT . '/Data/System/pqc_off');
if ($pqcOff) {
kc_line('后量子降级', '已降级：仅主密钥 AES 加密（删 Data/System/pqc_off 可恢复）', false);
}


echo str_repeat('-', 78), "\n";
$dirs = [CODEX_ROOT . '/Data/Revisions/Wikiword', CODEX_ROOT . '/Data/Revisions/history'];
$n = 0;
$bad = 0;
$firstReason = '';
foreach ($dirs as $dir) {
    foreach (array_slice(glob($dir . '/*.g') ?: [], 0, 4) as $f) {
        $n++;
        $raw = (string)@file_get_contents($f);
        if ($raw === '') {
            echo "空文件：", str_replace(CODEX_ROOT . '/', '', $f), "\n";
            $bad++;
            continue;
        }
        unset($GLOBALS['cwAtRestError']);
        $plain = cwPageDecode($raw);
        if ($plain === false) {
            $bad++;
            $r = (string)($GLOBALS['cwAtRestError'] ?? '未知原因');
            if ($firstReason === '') { $firstReason = $r; }
            echo "解不开：", str_replace(CODEX_ROOT . '/', '', $f), "\n  原因：", $r, "\n";
        }
    }
}
if ($n === 0) {
    echo "没有可试解的 .g 文件。\n";
    if (!$ready) {
        echo str_repeat('-', 78), "\n";
        echo "结论：数据目录是空的或没有密钥。若是全新部署，跑一次 bin/reset.php --install 会生成密钥；\n";
        echo "      若是已有数据，缺密钥时所有词条都读不出来，先把 Data/System 与 Data/Keys 恢复回去。\n";
        exit(1);
    }
} elseif ($bad === 0) {
    echo "抽样 {$n} 个文件全部解开了。\n";
}

echo str_repeat('-', 78), "\n";
if ($bad > 0) {
    if (strpos($firstReason, '缺少') !== false || !$ready) {
        echo "结论：密钥不全。把原机器的 Data/System 主密钥（32 字节）与 Data/Keys/（两个 mlkem 文件）\n";
        echo "      原样拷回来，或从 keys.zip 恢复。不要重装、不要重新生成密钥。\n";
    } elseif (strpos($firstReason, '主密钥') !== false || strpos($firstReason, '完整性') !== false) {
        echo "结论：密钥与密文不是同一套（完整性校验用主密钥派生，所以先报校验失败）。\n";
        echo "      恢复 Data/System 主密钥为原来那 32 字节，别重新生成。\n";
    } elseif (strpos($firstReason, '不是同一套') !== false) {
        echo "结论：这套密钥跟磁盘上的密文不匹配（拿错了备份包，或密钥被换过）。\n";
        echo "      找回当初加密这批词条的那一份 Data/System + Data/Keys，不要用新生成的。\n";
    } elseif (strpos($firstReason, '后量子') !== false) {
        echo "结论：后量子服务不可用。先让 python3 + tools/pqc 跑起来，密文本身没坏。\n";
    } else {
        echo "结论：有个别文件确实读不出来，按上面的原因逐个对照备份包恢复。\n";
    }
    exit(1);
}
echo "结论：密钥与数据匹配，可以正常读写。\n";
exit(0);
