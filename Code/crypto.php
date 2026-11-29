<?php
declare(strict_types=1);


function cwMasterKeyFile(): string
{
    if (isset($GLOBALS['__cwMkPath'])) { return $GLOBALS['__cwMkPath']; }

    $dir = CODEX_ROOT . '/Data/System';

    
    $legacy = $dir . '/SHA256';
    if (is_file($legacy) && @filesize($legacy) === 32) {
        $raw = (string)@file_get_contents($legacy);
        if (strlen($raw) === 32) {
            $target = $dir . '/' . hash('sha256', $raw);
            if (!is_file($target)) { @rename($legacy, $target); }
            if (is_file($target)) {
                return $GLOBALS['__cwMkPath'] = $target;
            }
        }
        
        return $GLOBALS['__cwMkPath'] = $legacy;
    }

    
    foreach (glob($dir . '/*') ?: [] as $f) {
        $n = basename($f);
        if (strlen($n) === 64 && ctype_xdigit($n) && is_file($f) && @filesize($f) === 32) {
            return $GLOBALS['__cwMkPath'] = $f;
        }
    }

    
    return $GLOBALS['__cwMkPath'] = $dir . '/.pending';
}

function cwMasterKey(): string
{
    static $cached = null;
    if ($cached !== null) { return $cached; }

    $f = cwMasterKeyFile();
    if (is_file($f)) {
        $raw = @file_get_contents($f);
        if (is_string($raw) && strlen($raw) === 32) { return $cached = $raw; }

        $sz = strlen((string)$raw);
        throw new RuntimeException(sprintf(
            '主密钥文件不可用（%d 字节，应为 32）：Data/System 下的密钥文件。'
            . '如果你重装过，把 keys.zip 里的主密钥文件解回 Data/System/ 即可（文件名随意，32 字节即可）。',
            $sz
        ));
    }

    $dir = dirname($f);
    if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
    @chmod($dir, 0700);
    $key = random_bytes(32);

    
    $target = $dir . '/' . hash('sha256', $key);
    if (@file_put_contents($target, $key) === false) {
        throw new RuntimeException('无法写入 Data/System 下的主密钥文件，请检查目录权限。');
    }
    @chmod($target, 0600);
    $GLOBALS['__cwMkPath'] = $target;
    return $cached = $key;
}

function cwMasterKeyBase64(): string
{
    return base64_encode(cwMasterKey());
}

function cwEncrypt(string $plaintext, ?string $aad = null): string
{
    if (!extension_loaded('openssl')) {
        throw new RuntimeException('当前 PHP 未加载 openssl，无法加密。');
    }
    $nonce = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt(
        $plaintext, 'aes-256-gcm', cwMasterKey(),
        OPENSSL_RAW_DATA, $nonce, $tag, $aad ?? '', 16
    );
    if ($ct === false) {
        throw new RuntimeException('AES-256-GCM 加密失败：' . (string)openssl_error_string());
    }
    return base64_encode($nonce . $tag . $ct);
}

function cwDecrypt(string $base64Data, ?string $aad = null): string
{
    $raw = base64_decode($base64Data, true);
    if ($raw === false || strlen($raw) < 28) { return ''; }

    $nonce = substr($raw, 0, 12);
    $tag   = substr($raw, 12, 16);
    $ct    = substr($raw, 28);

    $pt = openssl_decrypt(
        $ct, 'aes-256-gcm', cwMasterKey(),
        OPENSSL_RAW_DATA, $nonce, $tag, $aad ?? ''
    );
    return $pt === false ? '' : $pt;
}

const CW_UID_MAGIC = 'CWUID1:';
const CW_UID_AAD   = 'codexwiki/uid/v1';

function cwUidAesKey(): string
{
    static $key = null;
    if ($key !== null) { return $key; }
    return $key = hash_hkdf('sha256', cwMasterKey(), 32, 'codexwiki/uid/aes/v1');
}

function cwUidSeal(string $uid): string
{
    if ($uid === '' || str_starts_with($uid, CW_UID_MAGIC)) { return $uid; }
    if (!extension_loaded('openssl')) {
        throw new RuntimeException('当前 PHP 未加载 openssl，无法加密 UID。');
    }
    $nonce = random_bytes(12);
    $tag   = '';
    $ct = openssl_encrypt($uid, 'aes-256-gcm', cwUidAesKey(), OPENSSL_RAW_DATA, $nonce, $tag, CW_UID_AAD, 16);
    if ($ct === false) {
        throw new RuntimeException('UID AES-256-GCM 加密失败：' . (string)openssl_error_string());
    }
    return CW_UID_MAGIC . base64_encode($nonce . $tag . $ct);
}

function cwUidOpen(string $stored): string
{
    if ($stored === '' || !str_starts_with($stored, CW_UID_MAGIC)) { return $stored; }
    $raw = base64_decode(substr($stored, strlen(CW_UID_MAGIC)), true);
    if ($raw === false || strlen($raw) < 29) { return ''; }
    $nonce = substr($raw, 0, 12);
    $tag   = substr($raw, 12, 16);
    $ct    = substr($raw, 28);
    $pt = openssl_decrypt($ct, 'aes-256-gcm', cwUidAesKey(), OPENSSL_RAW_DATA, $nonce, $tag, CW_UID_AAD);
    return $pt === false ? '' : $pt;
}

function cwLooksEncrypted(string $s): bool
{
    $raw = base64_decode($s, true);
    return $raw !== false && strlen($raw) >= 28;
}

function cwHashEquals(string $a, string $b): bool
{
    return function_exists('hash_equals') ? hash_equals($a, $b) : ($a === $b);
}

function cwRandomToken(int $bytes = 32): string
{
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
}

function cwTotpSecret(int $bytes = 20): string
{
    $map = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $raw = random_bytes($bytes);
    $out = '';
    $bits = 0;
    $val = 0;
    for ($i = 0; $i < $bytes; $i++) {
        $val = ($val << 8) | ord($raw[$i]);
        $bits += 8;
        while ($bits >= 5) {
            $bits -= 5;
            $out .= $map[($val >> $bits) & 31];
        }
    }
    if ($bits > 0) { $out .= $map[($val << (5 - $bits)) & 31]; }
    return $out;
}

function cwBase32Decode(string $b32): string
{
    $map = array_flip(str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'));
    $b32 = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32));
    $out = '';
    $bits = 0;
    $val = 0;
    for ($i = 0, $n = strlen($b32); $i < $n; $i++) {
        if (!isset($map[$b32[$i]])) { continue; }
        $val = ($val << 5) | $map[$b32[$i]];
        $bits += 5;
        if ($bits >= 8) {
            $bits -= 8;
            $out .= chr(($val >> $bits) & 0xFF);
        }
    }
    return $out;
}

function cwTotpAt(string $secret, ?int $counter = null, int $digits = 6): string
{
    $key = cwBase32Decode($secret);
    if ($key === '') { return ''; }
    $c = $counter ?? (int)floor(time() / 30);
    $bin = pack('N*', 0) . pack('N*', $c);
    $hash = hash_hmac('sha1', $bin, $key, true);
    $offset = ord($hash[19]) & 0x0F;
    $code = (
        ((ord($hash[$offset]) & 0x7F) << 24) |
        ((ord($hash[$offset + 1]) & 0xFF) << 16) |
        ((ord($hash[$offset + 2]) & 0xFF) << 8) |
        (ord($hash[$offset + 3]) & 0xFF)
    ) % (10 ** $digits);
    return str_pad((string)$code, $digits, '0', STR_PAD_LEFT);
}

function cwTotpFindCounter(string $secret, string $code, int $window = 1, int $digits = 6): ?int
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== $digits) { return null; }
    $now = (int)floor(time() / 30);
    for ($i = -$window; $i <= $window; $i++) {
        $c = $now + $i;
        if ($c > 0 && cwHashEquals(cwTotpAt($secret, $c, $digits), $code)) { return $c; }
    }
    return null;
}

function cwTotpVerify(string $secret, string $code, int $window = 1, int $digits = 6): bool
{
    return cwTotpFindCounter($secret, $code, $window, $digits) !== null;
}

function cwTotpUri(string $secret, string $label, string $issuer = 'CodexWiki'): string
{
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $label)
         . '?secret=' . $secret
         . '&issuer=' . rawurlencode($issuer)
         . '&period=30&digits=6&algorithm=SHA1';
}
