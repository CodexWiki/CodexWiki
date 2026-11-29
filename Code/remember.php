<?php
declare(strict_types=1);

function cwRememberCookieName(): string
{
    return !empty($GLOBALS['cwHttps']) ? '__Host-CW_REMEMBER' : 'CW_REMEMBER';
}

function cwRememberFile(): string
{
    return CODEX_ROOT . '/Data/Users/remember.json';
}

function cwRememberClearCookie(): void
{
    @setcookie(cwRememberCookieName(), '', [
        'expires'  => time() - 42000,
        'path'     => '/',
        'secure'   => !empty($GLOBALS['cwHttps']),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

function cwRememberIssue(string $user): void
{
    $fp = cwDeviceFingerprint();
    if ($user === '' || $fp === '' || !function_exists('random_bytes')) { return; }

    $selector  = bin2hex(random_bytes(9));
    $validator = bin2hex(random_bytes(32));
    $expires   = time() + 30 * 86400;

    cwJsonTransaction(cwRememberFile(), function (array $d) use ($user, $selector, $validator, $fp, $expires) {
        $now = time();
        foreach ($d as $sel => $row) {
            if ((int)($row['exp'] ?? 0) < $now) { unset($d[$sel]); }
        }
        $d[$selector] = [
            'u'   => $user,
            'h'   => hash('sha256', $validator),
            'exp' => $expires,
            'fp'  => $fp,
            'ua'  => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 180),
            'ip'  => cwClientIp(),
        ];

        // 每个账号最多保留 10 台记住的设备，避免令牌表无限增长。
        $mine = [];
        foreach ($d as $sel => $row) {
            if ((string)($row['u'] ?? '') === $user) { $mine[$sel] = (int)($row['exp'] ?? 0); }
        }
        if (count($mine) > 10) {
            asort($mine);
            foreach (array_slice(array_keys($mine), 0, count($mine) - 10) as $old) { unset($d[$old]); }
        }
        return $d;
    });

    @setcookie(cwRememberCookieName(), $selector . '.' . $validator, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => !empty($GLOBALS['cwHttps']),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

function cwRememberRevoke(): void
{
    $raw = (string)($_COOKIE[cwRememberCookieName()] ?? '');
    if (preg_match('/^([0-9a-f]{18})\.([0-9a-f]{64})$/', $raw, $m)) {
        cwJsonTransaction(cwRememberFile(), function (array $d) use ($m) {
            unset($d[$m[1]]);
            return $d;
        });
    }
    cwRememberClearCookie();
}

function cwRememberAutoLogin(): void
{
    if (isLoggedIn()) { return; }

    $raw = (string)($_COOKIE[cwRememberCookieName()] ?? '');
    if (!preg_match('/^([0-9a-f]{18})\.([0-9a-f]{64})$/', $raw, $m)) {
        if ($raw !== '') { cwRememberClearCookie(); }
        return;
    }

    $d   = cwReadJson(cwRememberFile());
    $row = $d[$m[1]] ?? null;
    if (!is_array($row)) { cwRememberClearCookie(); return; }

    $fp = cwDeviceFingerprint();
    $ok = ((int)($row['exp'] ?? 0) >= time())
        && $fp !== ''
        && hash_equals((string)($row['fp'] ?? ''), $fp)
        && hash_equals((string)($row['h'] ?? ''), hash('sha256', $m[2]));
    $user = (string)($row['u'] ?? '');

    if (!$ok || $user === '') {
        cwRememberClearCookie();
        return;
    }

    $users = cwReadJson(CODEX_ROOT . '/Data/Users/users.json');
    if (isset($users[$user]) && !empty($users[$user]['totp'])) {
        // 开启 TOTP 后，记住设备不再直接放行，必须重新完成密码 + 动态码。
        cwRememberClearCookie();
        return;
    }
    if (!isset($users[$user])) {
        cwJsonTransaction(cwRememberFile(), function (array $d) use ($m) {
            unset($d[$m[1]]);
            return $d;
        });
        cwRememberClearCookie();
        return;
    }

    if (session_status() === PHP_SESSION_ACTIVE) { @session_regenerate_id(true); }
    $_SESSION['user'] = $user;
    $_SESSION['cw_fp'] = cwDeviceFingerprint();
    $_SESSION['cw_born'] = time();
    cwDeviceTouch($user);
    codexLog('security', '记住登录', $user);
}

function cwSessionDrop(bool $revokeRemember = false): void
{
    if ($revokeRemember) { cwRememberRevoke(); }
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) { @session_destroy(); }
    $name = session_name();
    if ($name === '') { return; }
    $p = session_get_cookie_params();
    @setcookie($name, '', [
        'expires'  => time() - 42000,
        'path'     => (string)($p['path'] ?? '/'),
        'domain'   => (string)($p['domain'] ?? ''),
        'secure'   => (bool)($p['secure'] ?? false),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

function cwSessionGuard(): void
{
    if (empty($_SESSION['user'])) { return; }

    $fp = cwDeviceFingerprint();
    $bound = (string)($_SESSION['cw_fp'] ?? '');
    if ($bound === '') {
        if ($fp !== '') { $_SESSION['cw_fp'] = $fp; }
    } elseif ($fp !== '' && !hash_equals($bound, $fp)) {
        codexLog('security', '会话设备不一致，已登出', (string)($_SESSION['user'] ?? ''));
        cwSessionDrop(true);
        return;
    }

    $ttl = max(1800, (int)($GLOBALS['cfg']['session_ttl'] ?? 604800));
    $born = (int)($_SESSION['cw_born'] ?? 0);
    if ($born <= 0) {
        $_SESSION['cw_born'] = time();
    } elseif (time() - $born > $ttl) {
        codexLog('security', '会话超过最长时限，已登出', (string)($_SESSION['user'] ?? ''));
        cwSessionDrop(false);
    }
}
