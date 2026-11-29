<?php
declare(strict_types=1);

/**
 * 已登记设备信任。
 *
 * 注意：浏览器指纹不是密码，不能把一串哈希直接写进源码当“万能放行口令”。
 * 这里要求哈希先由管理员登记到 0600 的本地信任表，再签发短期可验证的
 * HttpOnly 信任 Cookie；之后仍会绑定 UA、指纹和服务端签名。
 */
function cwDeviceTrustFile(): string
{
    return CODEX_ROOT . '/Data/System/trusted-devices.json';
}

function cwDeviceTrustKeyFile(): string
{
    return CODEX_ROOT . '/Data/System/device-trust.key';
}

function cwDeviceTrustSecret(): string
{
    static $secret = null;
    if (is_string($secret)) { return $secret; }
    $f = cwDeviceTrustKeyFile();
    if (is_file($f)) {
        $raw = trim((string)@file_get_contents($f));
        if (preg_match('/^[0-9a-f]{64}$/', $raw)) { return $secret = $raw; }
    }
    $raw = bin2hex(random_bytes(32));
    $dir = dirname($f);
    if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
    if (@file_put_contents($f, $raw, LOCK_EX) === false) { return ''; }
    @chmod($f, 0600);
    return $secret = $raw;
}

function cwDeviceTrustRead(): array
{
    $d = function_exists('cwReadJson') ? cwReadJson(cwDeviceTrustFile()) : [];
    return is_array($d['devices'] ?? null) ? $d['devices'] : [];
}

function cwDeviceTrustWrite(array $devices): bool
{
    return function_exists('cwSaveJson')
        ? cwSaveJson(cwDeviceTrustFile(), ['devices' => $devices])
        : false;
}

function cwDeviceTrustHash(string $hash): string
{
    $hash = strtolower(trim($hash));
    return preg_match('/^[0-9a-f]{64,128}$/', $hash) ? $hash : '';
}

function cwDeviceTrustFind(string $hash): ?array
{
    $hash = cwDeviceTrustHash($hash);
    if ($hash === '') { return null; }
    $d = cwDeviceTrustRead();
    $row = $d[$hash] ?? null;
    if (!is_array($row)) { return null; }
    if ((int)($row['exp'] ?? 0) > 0 && (int)$row['exp'] < time()) { return null; }
    return $row;
}

function cwDeviceTrustScreen(string $screen): string
{
    if (!preg_match('/^(\d+)x(\d+)$/', trim($screen), $m)) { return ''; }
    $a = (int)$m[1];
    $b = (int)$m[2];
    return min($a, $b) . 'x' . max($a, $b);
}

/**
 * 指纹命中还不够：还要校验登记时保存的 UA 与设备特征。
 * 防止同一串摘要被复制到另一台设备、另一个浏览器直接冒用。
 */
function cwDeviceTrustVerify(string $hash, ?array $detail, string $ua): ?array
{
    $row = cwDeviceTrustFind($hash);
    if ($row === null) { return null; }

    $rowUa = trim((string)($row['ua'] ?? ''));
    $curUa = trim($ua);
    if ($rowUa !== '' && $curUa !== '' && strncasecmp($rowUa, $curUa, 72) !== 0) {
        return null;
    }

    $f = $row['features'] ?? null;
    if (!is_array($f) || $f === []) { return $row; }
    if (!is_array($detail) || $detail === []) { return null; }

    if (isset($f['screen']) && $f['screen'] !== '') {
        $want = cwDeviceTrustScreen((string)$f['screen']);
        $got  = cwDeviceTrustScreen((string)($detail['screen'] ?? ''));
        if ($want === '' || $got === '' || $want !== $got) { return null; }
    }
    if (isset($f['dpr']) && $f['dpr'] !== '') {
        if (abs((float)$f['dpr'] - (float)($detail['dpr'] ?? 0)) > 0.02) { return null; }
    }
    if (array_key_exists('mobile', $f) && (bool)$f['mobile'] !== !empty($detail['mobile'])) { return null; }
    if (array_key_exists('touch', $f) && (bool)$f['touch'] !== !empty($detail['touch'])) { return null; }
    if (isset($f['lang']) && $f['lang'] !== '' && (string)$f['lang'] !== (string)($detail['lang'] ?? '')) { return null; }
    if (isset($f['tz']) && $f['tz'] !== '' && (string)$f['tz'] !== (string)($detail['tz'] ?? '')) { return null; }

    return $row;
}

function cwDeviceTrustCookieName(): string
{
    return !empty($GLOBALS['cwHttps']) ? '__Host-CW_TRUST' : 'CW_TRUST';
}

function cwDeviceTrustIssue(string $hash): bool
{
    $hash = cwDeviceTrustHash($hash);
    $secret = cwDeviceTrustSecret();
    if ($hash === '' || $secret === '') { return false; }
    $exp = time() + 86400 * 365;
    $sig = hash_hmac('sha256', 'cw-trust|v1|' . $hash . '|' . $exp, $secret);
    @setcookie(cwDeviceTrustCookieName(), 'v1.' . $exp . '.' . $sig, [
        'expires'  => $exp,
        'path'     => '/',
        'secure'   => !empty($GLOBALS['cwHttps']),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    $_COOKIE[cwDeviceTrustCookieName()] = 'v1.' . $exp . '.' . $sig;
    return true;
}

function cwDeviceTrustCookieValid(): bool
{
    $raw = (string)($_COOKIE[cwDeviceTrustCookieName()] ?? $_COOKIE['CW_TRUST'] ?? '');
    if (!preg_match('/^v1\.(\d{9,12})\.([0-9a-f]{64})$/', $raw, $m)) { return false; }
    $exp = (int)$m[1];
    if ($exp < time() || $exp > time() + 86400 * 370) { return false; }
    $secret = cwDeviceTrustSecret();
    if ($secret === '') { return false; }
    // Cookie 里不带指纹，只带签名；仍要求当前浏览器重新上报的指纹在信任表中。
    $hash = (string)($_COOKIE['CW_DEVF'] ?? '');
    $hash = cwDeviceTrustHash($hash);
    if ($hash === '' || cwDeviceTrustFind($hash) === null) { return false; }
    $expect = hash_hmac('sha256', 'cw-trust|v1|' . $hash . '|' . $exp, $secret);
    return hash_equals($expect, $m[2]);
}

function cwDeviceTrustRememberFingerprint(string $hash): void
{
    $hash = cwDeviceTrustHash($hash);
    if ($hash === '') { return; }
    @setcookie('CW_DEVF', $hash, [
        'expires'  => time() + 86400 * 365,
        'path'     => '/',
        'secure'   => !empty($GLOBALS['cwHttps']),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    $_COOKIE['CW_DEVF'] = $hash;
}

function cwDeviceTrustTouch(string $hash, array $detail = []): void
{
    $hash = cwDeviceTrustHash($hash);
    if ($hash === '') { return; }
    $devices = cwDeviceTrustRead();
    if (!isset($devices[$hash])) { return; }
    $now = time();
    if ($now - (int)($devices[$hash]['last'] ?? 0) < 1800) { return; }
    $devices[$hash]['last'] = $now;
    $devices[$hash]['ua'] = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 180);
    if ($detail !== []) {
        $devices[$hash]['features'] = [
            'screen' => mb_substr((string)($detail['screen'] ?? ''), 0, 40),
            'dpr'    => mb_substr((string)($detail['dpr'] ?? ''), 0, 12),
            'touch'  => !empty($detail['touch']),
            'mobile' => !empty($detail['mobile']),
            'lang'   => mb_substr((string)($detail['lang'] ?? ''), 0, 40),
            'tz'     => mb_substr((string)($detail['tz'] ?? ''), 0, 60),
            'webgl'  => mb_substr((string)($detail['webgl'] ?? ''), 0, 90),
        ];
    }
    cwDeviceTrustWrite($devices);
}
