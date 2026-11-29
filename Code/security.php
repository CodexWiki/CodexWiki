<?php
const CW_ARGON_OPTS = [
    'memory_cost' => 19456,
    'time_cost'   => 2,
    'threads'     => 1,
];

function cwHasArgon2id(): bool
{
    return defined('PASSWORD_ARGON2ID')
        && function_exists('password_algos')
        && in_array('argon2id', (array)@password_algos(), true);
}

function cwHashPassword(string $password): string
{
    
    
    if (function_exists('cwIsClientValue') && cwIsClientValue($password)) {
        return hash('sha256', $password);
    }
    return cwPbkdf2Hash($password);
}

function cwHashAlgo(string $hash): string
{
    if (preg_match('/^[0-9a-f]{64}$/', $hash)) { return '浏览器端 Argon2id（SHA-256 存证）'; }
    if (preg_match('/^\$pbkdf2-([a-z0-9]+)\$/i', $hash, $m)) { return 'PBKDF2-' . strtoupper($m[1]); }
    if (strpos($hash, '$argon2id$') === 0) { return 'Argon2id'; }
    if (strpos($hash, '$argon2i$') === 0)  { return 'Argon2i'; }
    if (strpos($hash, '$2y$') === 0)       { return 'bcrypt'; }
    if (strpos($hash, '$2a$') === 0)       { return 'bcrypt(旧)'; }
    return '未知';
}


function cwSameOriginHost(string $url, string $host): bool
{
    $u = parse_url($url);
    if (!is_array($u) || empty($u['host'])) { return false; }
    $h = parse_url('http://' . $host);
    if (!is_array($h) || empty($h['host'])) { return false; }

    if (strcasecmp((string)$u['host'], (string)$h['host']) !== 0) { return false; }

    $scheme = strtolower((string)($u['scheme'] ?? 'http'));
    // 同源校验必须同时比对协议，避免在 HTTPS 站点上接受 http:// 的同主机 Origin。
    $requestScheme = !empty($GLOBALS['cwHttps']) ? 'https' : 'http';
    if ($scheme !== $requestScheme) { return false; }

    $originPort = $u['port'] ?? ($scheme === 'https' ? 443 : 80);
    $hostPort = $h['port'] ?? null;
    if ($hostPort !== null) { return (int)$originPort === (int)$hostPort; }
    
    return in_array((int)$originPort, [80, 443], true);
}

function cwTrustedProxy(string $remote): bool
{
    if ($remote === '' || $remote === '0.0.0.0') { return false; }
    $list = $GLOBALS['cfg']['trusted_proxies'] ?? [];
    if (is_string($list)) { $list = array_filter(array_map('trim', explode(',', $list))); }
    if (!is_array($list)) { return false; }

    foreach ($list as $entry) {
        $entry = trim((string)$entry);
        if ($entry === '') { continue; }
        if (strpos($entry, '/') === false) {
            if (strcasecmp($entry, $remote) === 0) { return true; }
            continue;
        }
        if (cwIpInCidr($remote, $entry)) { return true; }
    }
    return false;
}

function cwIpInCidr(string $ip, string $cidr): bool
{
    [$net, $bits] = array_pad(explode('/', $cidr, 2), 2, null);
    if ($bits === null || !ctype_digit((string)$bits)) { return false; }
    $packed = @inet_pton($ip);
    $netP   = @inet_pton((string)$net);
    if ($packed === false || $netP === false || strlen($packed) !== strlen($netP)) { return false; }

    $bits = (int)$bits;
    $len  = strlen($packed) * 8;
    if ($bits < 0 || $bits > $len) { return false; }

    $bytes = intdiv($bits, 8);
    $rem   = $bits % 8;
    if ($bytes > 0 && substr($packed, 0, $bytes) !== substr($netP, 0, $bytes)) { return false; }
    if ($rem === 0) { return true; }

    $mask = chr(0xFF << (8 - $rem) & 0xFF);
    return (substr($packed, $bytes, 1) & $mask) === (substr($netP, $bytes, 1) & $mask);
}


function cwUploadEnvIssues(): array
{
    $issues = [];
    $img = CODEX_ROOT . '/Data/Images';
    if (!is_dir($img)) {
        $issues[] = '图片目录不存在';
    } elseif (!is_writable($img)) {
        $issues[] = '图片目录不可写';
    }
    if (function_exists('cwKemReady') && !cwKemReady()) {
        $issues[] = '加密密钥不可用';
    }
    if (function_exists('disk_free_space')) {
        $free = @disk_free_space($img);
        if ($free !== false && $free < 20 * 1024 * 1024) {
            $issues[] = '磁盘剩余空间不足 20MB';
        }
    }
    return $issues;
}


function cwUploadBlockFile(): string
{
    $dir = CODEX_ROOT . '/Data/RateLimit';
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    return $dir . '/upload-block.json';
}


function cwUploadBlockedUntil(): int
{
    $f = cwUploadBlockFile();
    if (!is_file($f)) { return 0; }
    $d = json_decode((string)@file_get_contents($f), true);
    if (!is_array($d)) { return 0; }
    $until = (int)($d['until'] ?? 0);
    if ($until <= time()) { @unlink($f); return 0; }
    return $until;
}


function cwUploadBlockReason(): string
{
    $f = cwUploadBlockFile();
    if (!is_file($f)) { return ''; }
    $d = json_decode((string)@file_get_contents($f), true);
    return is_array($d) ? (string)($d['reason'] ?? '') : '';
}


function cwUploadBlock(string $reason, int $sec = 300): void
{
    $data = [
        'until'  => time() + $sec,
        'reason' => $reason,
        'at'     => date('c'),
        'ip'     => function_exists('cwClientIp') ? cwClientIp() : '',
    ];
    @file_put_contents(cwUploadBlockFile(), json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
    @chmod(cwUploadBlockFile(), 0600);
    if (function_exists('codexLog')) {
        @codexLog('security', '上传暂停', $reason . ' · ' . $sec . ' 秒');
    }
}


function cwUploadBlockRemain(): int
{
    return max(0, cwUploadBlockedUntil() - time());
}


function cwUploadBlockIfEnvBad(): string
{
    $issues = cwUploadEnvIssues();
    if ($issues === []) { return ''; }
    $reason = implode('、', $issues);
    cwUploadBlock($reason, 300);
    return $reason;
}

function cwPseudoClientKey(): string
{
    static $key = null;
    if (is_string($key)) { return $key; }

    $cid = (string)($_COOKIE['CW_CID'] ?? '');
    if (!preg_match('/^[0-9a-f]{32}$/', $cid)) {
        $cid = bin2hex(random_bytes(16));
        if (!headers_sent()) {
            @setcookie('CW_CID', $cid, [
                'expires'  => time() + 86400 * 365,
                'path'     => '/',
                'secure'   => !empty($GLOBALS['cwHttps']),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $_COOKIE['CW_CID'] = $cid;
    }

    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $lang = (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    // 代理没有传真实 IP 时，用受 HttpOnly Cookie 绑定的匿名客户端键，
    // 既避免把 0.0.0.0 当成全站共享 IP 一封封所有人，也不在日志里落真实 IP。
    $key = 'cid:' . substr(hash('sha256', $cid . '|' . $ua . '|' . $lang), 0, 32);
    return $key;
}

function cwClientIp(): string
{
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (!filter_var($remote, FILTER_VALIDATE_IP)) { return cwPseudoClientKey(); }

    // 反向代理 / Cloudflare 隧道 / 本机回环代理下，REMOTE_ADDR 只是代理地址，
    // 必须优先读取代理传进来的真实出口 IP；直接暴露到公网时仍以 REMOTE_ADDR 为准。
    $loopback = in_array($remote, ['127.0.0.1', '::1'], true);
    if (!cwTrustedProxy($remote) && !$loopback) { return $remote; }

    $candidates = [];
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_X_REAL_IP'] as $key) {
        $value = trim((string)($_SERVER[$key] ?? ''));
        if ($value !== '') { $candidates[] = $value; }
    }

    $xff = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    if ($xff !== '') {
        $hops = array_reverse(array_map('trim', explode(',', $xff)));
        foreach ($hops as $hop) { $candidates[] = $hop; }
    }

    $forwarded = (string)($_SERVER['HTTP_FORWARDED'] ?? '');
    if ($forwarded !== '') {
        foreach (explode(',', $forwarded) as $part) {
            foreach (explode(';', $part) as $pair) {
                if (preg_match('/^for=(.+)$/i', trim($pair), $m)) {
                    $candidates[] = trim($m[1], " \t\"'[]");
                }
            }
        }
    }

    foreach ($candidates as $candidate) {
        if ($candidate === '' || !filter_var($candidate, FILTER_VALIDATE_IP)) { continue; }
        if (cwTrustedProxy($candidate)) { continue; }
        return $candidate;
    }

    // 代理没有传出口 IP 时不要回退到代理/服务器自身的地址（例如 127.0.0.1），
    // 更不能用 0.0.0.0；改用按浏览器 Cookie 绑定的匿名客户端键。
    return ($loopback || cwTrustedProxy($remote)) ? cwPseudoClientKey() : $remote;
}

function cwThrottleFile(): string
{
    return CODEX_ROOT . '/Data/System/loginfail.json';
}

function cwThrottleLoad(): array
{
    $f = cwThrottleFile();
    if (!is_file($f)) { return []; }
    $raw = (string)@file_get_contents($f);
    if ($raw === '') { return []; }
    if (function_exists('cwAtRestIsEncrypted') && cwAtRestIsEncrypted($raw)) {
        $raw = function_exists('cwAtRestDecode') ? cwAtRestDecode($raw, $f) : '';
    }
    $d = json_decode((string)$raw, true);
    return is_array($d) ? $d : [];
}

function cwThrottlePrune(array $data): array
{
    $now = time();
    foreach ($data as $k => $v) {
        if (!is_array($v)) { unset($data[$k]); continue; }
        if (($v['until'] ?? 0) < $now && ($v['first'] ?? 0) < $now - 1800) {
            unset($data[$k]);
        }
    }
    return $data;
}

function cwThrottleWrite(array $data): void
{
    $f   = cwThrottleFile();
    $dir = dirname($f);
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) { return; }
    if (function_exists('cwAtRestJsonEncode')) {
        try { $json = cwAtRestJsonEncode($json, $f); } catch (Throwable $e) { return; }
    }

    
    $tmp = $f . '.tmp.' . bin2hex(random_bytes(6));
    if (@file_put_contents($tmp, $json, LOCK_EX) === false) { return; }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $f)) {
        @unlink($tmp);
        @file_put_contents($f, $json, LOCK_EX);
        @chmod($f, 0600);
    }
}

function cwThrottleMutate(callable $fn): void
{
    $dir  = dirname(cwThrottleFile());
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $lock = cwThrottleFile() . '.lock';
    $fp   = @fopen($lock, 'c');
    if (!$fp || !@flock($fp, LOCK_EX)) {
        if ($fp) { @fclose($fp); }
        
        $data = $fn(cwThrottleLoad());
        cwThrottleWrite(is_array($data) ? cwThrottlePrune($data) : []);
        return;
    }
    try {
        $data = $fn(cwThrottleLoad());
        cwThrottleWrite(is_array($data) ? cwThrottlePrune($data) : []);
    } finally {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
}

function cwThrottleSave(array $data): void
{
    cwThrottleMutate(static function (array $old) use ($data): array {
        return $data;
    });
}

function cwLoginThrottleCheck(string $name = ''): bool
{
    $data = cwThrottleLoad();
    $now  = time();
    foreach (['login|' . cwClientIp(), 'loginacct|' . mb_strtolower(trim($name), 'UTF-8') . '|' . cwClientIp()] as $k) {
        if ($name === '' && strpos($k, 'loginacct|') === 0) { continue; }
        $key = md5($k);
        if (!empty($data[$key]) && is_array($data[$key]) && (int)($data[$key]['until'] ?? 0) > $now) { return true; }
    }
    return false;
}

function cwLoginThrottleHit(string $name = ''): void
{
    $keys = ['login|' . cwClientIp()];
    $name = mb_strtolower(trim($name), 'UTF-8');
    if ($name !== '') { $keys[] = 'loginacct|' . $name . '|' . cwClientIp(); }

    cwThrottleMutate(static function (array $data) use ($keys): array {
        $now = time();
        foreach ($keys as $i => $raw) {
            $key = md5($raw);
            $row = (isset($data[$key]) && is_array($data[$key]))
                ? $data[$key]
                : ['count' => 0, 'first' => $now, 'until' => 0];
            if (($row['first'] ?? 0) < $now - 1800) {
                $row = ['count' => 0, 'first' => $now, 'until' => 0];
            }
            $row['count'] = (int)($row['count'] ?? 0) + 1;
            $limit = $i === 0 ? 5 : 10;
            if ($row['count'] >= $limit) {
                $row['until'] = $now + 900;
                $row['count'] = 0;
                $row['first'] = $now;
            }
            $data[$key] = $row;
        }
        return $data;
    });
}

function cwLoginThrottleReset(string $name = ''): void
{
    $keys = [md5('login|' . cwClientIp())];
    $name = mb_strtolower(trim($name), 'UTF-8');
    if ($name !== '') { $keys[] = md5('loginacct|' . $name . '|' . cwClientIp()); }
    cwThrottleMutate(static function (array $data) use ($keys): array {
        foreach ($keys as $key) { unset($data[$key]); }
        return $data;
    });
}

function cwScriptNameBlocked(string $name): bool
{
    return strpos($name, "\0") !== false
        || preg_match('/\.(php\d?|phtml|phar|phps|svgz?|htaccess|htpasswd|user\.ini)(?:\.|$)/i', $name) === 1
        || preg_match('/[<>]/', $name) === 1;
}

function cwImagePayloadIssue(string $path): string
{
    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') { return '图片读取失败。'; }
    $needles = ['<?php', '<?=', '__halt_compiler', '<script', '</script', 'javascript:', 'vbscript:', 'onload=', 'onerror='];
    foreach ($needles as $needle) {
        if (stripos($raw, $needle) !== false) {
            return '图片里夹带了脚本特征（' . $needle . '），已拒绝。';
        }
    }
    if (str_starts_with($raw, "MZ") || str_starts_with($raw, '#!/')) {
        return '文件头不是图片，可能是可执行脚本，已拒绝。';
    }
    return '';
}

function cwValidateImageUpload(string $tmpPath, string $ext): string
{
    if (function_exists('cwImageRuntimeIssues') && cwImageRuntimeIssues() !== []) {
        return '服务器缺少完整的 GD 图片编解码能力（JPEG / PNG / GIF / WebP），上传已拒绝。';
    }
    $info = @getimagesize($tmpPath);
    if ($info === false) {
        return '这个文件不是能被识别的图片（可能被改了扩展名）。';
    }

    $real = strtolower((string)($info['mime'] ?? ''));
    $map = [
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'gif'  => ['image/gif'],
        'webp' => ['image/webp'],
    ];
    $ext = strtolower($ext);
    if (!isset($map[$ext])) {
        return '不支持的图片类型：' . $ext;
    }
    if (!in_array($real, $map[$ext], true)) {
        return '文件扩展名是 .' . $ext . '，但真实类型是 ' . $real . '，已拒绝。';
    }

    $w = (int)($info[0] ?? 0);
    $h = (int)($info[1] ?? 0);
    $px = $w * $h;
    if ($w <= 0 || $h <= 0) {
        return '读不出图片尺寸，文件可能已损坏。';
    }
    if ($w > 8000 || $h > 8000 || $px > 16000000) {
        return '图片尺寸 ' . $w . '×' . $h . ' 超出上限（单边 ≤ 8000、总像素 ≤ 1600 万），'
             . '请压缩后再上传，避免解码时撑爆内存。';
    }

    $payloadIssue = cwImagePayloadIssue($tmpPath);
    if ($payloadIssue !== '') { return $payloadIssue; }

    if ($ext === 'gif' && function_exists('cwGifParse')) {
        $anim = cwGifParse((string)@file_get_contents($tmpPath));
        $frames = count($anim['frames'] ?? []);
        if ($frames > 120 || ($frames * max(1, $w) * max(1, $h)) > 48000000) {
            return 'GIF 帧数或解码总量过大，已拒绝。';
        }
    }

    return '';
}


function cwTotpCheckOrRecovery(string $user, string $code, array $row): bool
{
    $code = trim($code);
    if ($code === '') { return false; }

    $secret = (string)($row['totp'] ?? '');
    if ($secret !== '' && preg_match('/^\d{6}$/', $code)) {
        $counter = cwTotpFindCounter($secret, $code);
        if ($counter === null) { return false; }
        // 同一个 30 秒时间窗的动态码只能成功一次，防止重放。
        if ($counter <= (int)($row['totp_last'] ?? 0)) {
            codexLog('security', 'TOTP重放被拒绝', $user);
            return false;
        }
        $usersFile = CODEX_ROOT . '/Data/Users/users.json';
        cwJsonTransaction($usersFile, function (array $u) use ($user, $counter) {
            if (isset($u[$user]) && is_array($u[$user])) { $u[$user]['totp_last'] = $counter; }
            return $u;
        });
        return true;
    }

    
    if (cwRecoveryVerify($user, $code)) {
        codexLog('security', '恢复码已使用', $user);
        return true;
    }
    return false;
}


function cwTotpRecoveryCodes(string $user, int $count = 10): array
{
    $plain = [];
    for ($i = 0; $i < $count; $i++) {
        $plain[] = strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
    }
    return $plain;
}


function cwEmailOwner(array $users, string $email): string
{
    $email = mb_strtolower(trim($email));
    if ($email === '') { return ''; }
    foreach ($users as $u => $row) {
        if (mb_strtolower((string)($row['email'] ?? '')) === $email) { return (string)$u; }
    }
    return '';
}


function cwDeviceFingerprint(): string
{
    $seed = (string)($GLOBALS['cwDeviceSeed'] ?? '');
    if ($seed === '') { return ''; }
    return hash('sha512', 'codexwiki-device|' . $seed);
}

function cwDeviceFile(string $user): string
{
    return CODEX_ROOT . '/Data/Users/Devices/' . md5($user) . '.json';
}


function cwDeviceLoginAlert(string $user): array
{
    $fp = cwDeviceFingerprint();
    if ($fp === '' || $user === '') { return ['alert' => false, 'new' => false, 'network' => false]; }
    $d = cwReadJson(cwDeviceFile($user));
    if (!isset($d[$fp]) || !is_array($d[$fp])) { return ['alert' => true, 'new' => true, 'network' => false]; }
    $oldIp = (string)($d[$fp]['ip'] ?? '');
    $nowIp = function_exists('cwClientIp') ? cwClientIp() : '';
    $network = ($oldIp !== '' && $nowIp !== '' && $oldIp !== $nowIp);
    return ['alert' => $network, 'new' => false, 'network' => $network];
}

function cwDeviceIsKnown(string $user): bool
{
    $fp = cwDeviceFingerprint();
    if ($fp === '' || $user === '') { return true; }
    $d = cwReadJson(cwDeviceFile($user));
    return isset($d[$fp]);
}

function cwDeviceTouch(string $user): void
{
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    
    
    if ($ua === '' || !preg_match('/Mozilla|Opera|CFNetwork/i', $ua)) { return; }

    $fp = cwDeviceFingerprint();
    if ($fp === '' || $user === '') { return; }

    $file = cwDeviceFile($user);
    $dir  = dirname($file);
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }

    cwJsonTransaction($file, function (array $d) use ($fp, $user) {
        $now = time();
        $row = $d[$fp] ?? ['first' => $now];
        $row['last'] = $now;
        $row['ua']   = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 180);
        $row['ip']   = cwClientIp();
        if (empty($row['name'])) {
            $row['name'] = cwDeviceLabel((string)($row['ua'] ?? ''));
        }
        $d[$fp] = $row;

        
        if (count($d) > 20) {
            uasort($d, fn($a, $b) => ($b['last'] ?? 0) <=> ($a['last'] ?? 0));
            $d = array_slice($d, 0, 20, true);
        }
        return $d;
    });
}


function cwDeviceLabel(string $ua): string
{
    $os = '未知设备';
    foreach (['Windows NT 10' => 'Windows 10/11', 'Windows NT' => 'Windows', 'Android' => 'Android',
             'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Mac OS X' => 'macOS', 'Linux' => 'Linux'] as $k => $v) {
        if (stripos($ua, $k) !== false) { $os = $v; break; }
    }
    $br = 'WebView';
    foreach (['Edg' => 'Edge', 'Chrome' => 'Chrome', 'Firefox' => 'Firefox', 'Safari' => 'Safari'] as $k => $v) {
        if (stripos($ua, $k) !== false) { $br = $v; break; }
    }
    
    if (preg_match('/VIA|Via\//i', $ua)) { $br = 'Via'; }
    elseif (preg_match('/TBS|QQBrowser|UCBrowser|HuaweiBrowser/i', $ua)) { $br = 'X5/壳浏览器'; }
    return $os . ' · ' . $br;
}


function cwRequireHardware(?string $user = null): bool
{
    global $cfg;
    $policy = strtolower((string)($cfg['security']['hardware_policy'] ?? 'optional'));
    if (!in_array($policy, ['optional', 'bound_only', 'strict'], true)) {
        $policy = 'optional';
    }

    
    if ($user !== null && $user !== '' && function_exists('prefsLoad')) {
        $p = prefsLoad($user);
        $pol = (string)($p['hw_policy'] ?? 'inherit');
        if ($pol === 'on') { return true; }
        
        if ($pol === 'off' && $policy === 'optional') { return false; }
    }

    if ($policy === 'optional') { return false; }

    $site = (bool)($cfg['security']['require_hardware'] ?? false);
    if (!$site) { return false; }

    if ($policy === 'strict') { return true; }

    
    if ($user !== null && $user !== '' && function_exists('codexUsers')) {
        $u = codexUsers()[$user] ?? [];
        return !empty($u['webauthn']);
    }
    return false;
}

function cwRecoveryNormalize(string $code): string
{
    return (string)preg_replace('/\D/', '', $code);
}

function cwRecoveryHash(string $user, string $norm): string
{
    return hash('sha256', 'cw-recovery|' . $user . '|' . $norm);
}

function cwRecoveryHas(string $user): bool
{
    return cwRecoveryGet($user) !== [];
}

function cwRecoveryGet(string $user): array
{
    $u = cwReadJson(CODEX_ROOT . '/Data/Users/users.json');
    $row = is_array($u[$user] ?? null) ? $u[$user] : [];
    $codes = (array)($row['recovery_codes'] ?? []);
    $out = [];
    foreach ($codes as $c) {
        $c = (string)$c;
        if (preg_match('/^\d{6}$/', $c) && !in_array($c, $out, true)) { $out[] = $c; }
    }
    return array_slice($out, 0, 4);
}

function cwRecoveryGenerate(string $user): array
{
    $codes = [];
    while (count($codes) < 4) {
        $c = sprintf('%06d', random_int(0, 999999));
        if (!in_array($c, $codes, true)) { $codes[] = $c; }
    }
    $hashes = array_map(static fn(string $c): string => cwRecoveryHash($user, $c), $codes);

    $ok = cwJsonTransaction(CODEX_ROOT . '/Data/Users/users.json', function (array $u) use ($user, $codes, $hashes) {
        if (!isset($u[$user])) { return $u; }
        $u[$user]['totp_recovery'] = $hashes;
        $u[$user]['recovery_codes'] = $codes;
        $u[$user]['recovery_at'] = time();
        unset($u[$user]['recovery_code']);
        return $u;
    });

    return $ok ? $codes : [];
}

function cwRecoveryVerify(string $user, string $code): bool
{
    $norm = cwRecoveryNormalize($code);
    if ($user === '' || strlen($norm) !== 6) { return false; }

    $u = cwReadJson(CODEX_ROOT . '/Data/Users/users.json');
    if (!is_array($u[$user] ?? null)) { return false; }
    $list = (array)($u[$user]['totp_recovery'] ?? []);
    if (!$list) { return false; }

    $hash = cwRecoveryHash($user, $norm);
    $hit = -1;
    foreach ($list as $i => $h) {
        if (is_string($h) && hash_equals($h, $hash)) { $hit = $i; break; }
    }
    if ($hit < 0) { return false; }

    cwJsonTransaction(CODEX_ROOT . '/Data/Users/users.json', function (array $u) use ($user, $hit) {
        $hashes = array_values((array)($u[$user]['totp_recovery'] ?? []));
        $codes  = array_values((array)($u[$user]['recovery_codes'] ?? []));
        unset($hashes[$hit], $codes[$hit]);
        $hashes = array_values($hashes);
        $codes  = array_values($codes);

        $new = '';
        for ($i = 0; $i < 20; $i++) {
            $try = sprintf('%06d', random_int(0, 999999));
            if (!in_array($try, $codes, true)) { $new = $try; break; }
        }
        if ($new !== '') {
            $codes[] = $new;
            $hashes[] = cwRecoveryHash($user, $new);
        }
        $u[$user]['totp_recovery'] = array_slice($hashes, 0, 4);
        $u[$user]['recovery_codes'] = array_slice($codes, 0, 4);
        unset($u[$user]['recovery_code']);
        return $u;
    });
    return true;
}
