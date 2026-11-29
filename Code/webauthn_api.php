<?php
declare(strict_types=1);



global $cfg;

header('Content-Type: application/json; charset=utf-8');

$usersFile = CODEX_ROOT . '/Data/Users/users.json';
$action    = (string)($_GET['a'] ?? '');
$user      = (string)($_SESSION['user'] ?? '');

function cwWaFail(string $msg, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function cwWaBody(): array
{
    $raw = (string)file_get_contents('php://input');
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}

function cwWaHost(): string
{
    $site = trim((string)($GLOBALS['cfg']['site_url'] ?? ''));
    if ($site !== '') {
        $p = parse_url($site);
        $h = strtolower((string)($p['host'] ?? ''));
        if ($h !== '') { return $h; }
    }
    $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
    $host = preg_replace('/:\d+$/', '', $host) ?? $host;
    if (!preg_match('/^[a-z0-9.\-]+$/', $host)) { return 'localhost'; }
    return $host;
}

function cwWaRpId(): string
{
    return cwWaHost();
}

function cwWaOrigin(): string
{
    $host = cwWaHost();
    $site = trim((string)($GLOBALS['cfg']['site_url'] ?? ''));
    if ($site !== '') {
        $p = parse_url($site);
        if (is_array($p) && strcasecmp((string)($p['host'] ?? ''), $host) === 0) {
            return strtolower((string)($p['scheme'] ?? 'https')) . '://' . $host;
        }
    }
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return 'https://' . $host;
    }
    if (preg_match('/^(localhost|127\.0\.0\.1)$/i', $host)) {
        return 'http://' . $host;
    }
    return 'https://' . $host;
}


function cwWaOriginMatches(string $got): bool
{
    $want = cwWaOrigin();
    $a = parse_url($got);
    $b = parse_url($want);
    if (!is_array($a) || !is_array($b)) { return false; }
    if (strcasecmp((string)($a['host'] ?? ''), (string)($b['host'] ?? '')) !== 0) {
        return false;
    }
    $scheme = strtolower((string)($a['scheme'] ?? ''));
    $host   = strtolower((string)($a['host'] ?? ''));
    $port   = isset($a['port']) ? (int)$a['port'] : null;
    if ($scheme === 'https') { return $port === null || $port === 443; }
    if ($scheme === 'http'
        && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])$/', $host) === 1) {
        return $port === null || $port === 80;
    }
    return false;
}

function cwWaNewChallenge(): string
{
    $c = cwB64uEncode(random_bytes(32));
    $_SESSION['cw_wa_challenge'] = $c;
    $_SESSION['cw_wa_time'] = time();
    return $c;
}

function cwWaTakeChallenge(): string
{
    $c = (string)($_SESSION['cw_wa_challenge'] ?? '');
    $t = (int)($_SESSION['cw_wa_time'] ?? 0);
    unset($_SESSION['cw_wa_challenge'], $_SESSION['cw_wa_time']);
    
    if ($c === '' || $t <= 0 || time() - $t > 300) { return ''; }
    return $c;
}

if (in_array($action, ['reg_begin', 'reg_finish', 'login_begin', 'login_finish'], true)) {
    cwWaFail('硬件密钥登录已停用，请使用密码或记住登录', 410);
}

switch ($action) {

    case 'reg_begin':
        if ($user === '') { cwWaFail('请先登录', 403); }
        $users = cwReadJson($usersFile);
        if (!isset($users[$user])) { cwWaFail('账号不存在', 404); }

        $challenge = cwWaNewChallenge();
        $existing  = [];
        foreach ((array)($users[$user]['webauthn'] ?? []) as $cid => $row) {
            $existing[] = ['type' => 'public-key', 'id' => $cid];
        }

        echo json_encode([
            'ok' => true,
            'publicKey' => [
                'challenge' => $challenge,
                'rp' => ['name' => 'CodexWiki', 'id' => cwWaRpId()],
                'user' => [
                    'id' => cwB64uEncode(hash('sha256', $user, true)),
                    'name' => $user,
                    'displayName' => $user,
                ],
                
                
                'pubKeyCredParams' => [
                    ['type' => 'public-key', 'alg' => -7],
                ],
                'timeout' => 90000,
                'attestation' => 'none',
                'authenticatorSelection' => [
                    'authenticatorAttachment' => 'platform',
                    'userVerification' => 'preferred',
                ],
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;

    case 'reg_finish':
        if ($user === '') { cwWaFail('请先登录', 403); }
        $b = cwWaBody();
        $csrf = (string)($_GET['_csrf'] ?? ($b['_csrf'] ?? ($_POST['_csrf'] ?? '')));
        $stored = (string)($_SESSION['csrf'] ?? '');
        if ($csrf === '' || preg_match('/^[0-9a-f]{32,}$/', $stored) !== 1
            || !hash_equals($stored, $csrf)) {
            cwWaFail('CSRF 校验失败', 403);
        }
        $challenge = cwWaTakeChallenge();
        if ($challenge === '') { cwWaFail('注册会话已过期，请重试'); }

        $cdJson = json_decode(cwB64uDecode((string)($b['clientDataJSON'] ?? '')), true) ?: [];
        $cdOk = hash_equals((string)($cdJson['challenge'] ?? ''), $challenge)
             && cwWaOriginMatches((string)($cdJson['origin'] ?? ''));
        if (!$cdOk) {
            codexLog('security', '硬件密钥注册失败',
                '浏览器 origin=' . (string)($cdJson['origin'] ?? '-')
                . ' 站点认为=' . cwWaOrigin()
                . ' challenge=' . (hash_equals((string)($cdJson['challenge'] ?? ''), $challenge) ? 'ok' : 'mismatch')
                . ' type=' . (string)($cdJson['type'] ?? '-'));
            cwWaFail('浏览器报告的站点地址和服务器算出来的不一致：浏览器 '
                . (string)($cdJson['origin'] ?? '-') . '，服务器 ' . cwWaOrigin());
        }

        $r = cwWebAuthnParseRegistration(
            (string)($b['attestationObject'] ?? ''),
            (string)($b['clientDataJSON'] ?? '')
        );
        if (!$r['ok']) {
            codexLog('security', '硬件密钥注册失败', '解析: ' . (string)$r['err']);
            cwWaFail((string)$r['err']);
        }

        $cid = (string)$r['id'];
        $saved = cwJsonTransaction($usersFile, function (array $u) use ($user, $cid, $r) {
            if (!isset($u[$user])) { return false; }
            $u[$user]['webauthn'][$cid] = [
                'pem'        => $r['pem'],
                'x'          => $r['x'],
                'y'          => $r['y'],
                'signCount'  => $r['signCount'],
                'created'    => time(),
                'label'      => cwDeviceLabel((string)($_SERVER['HTTP_USER_AGENT'] ?? '')),
            ];
            return $u;
        });

        if (!$saved) { cwWaFail('保存凭证失败'); }

        codexLog('security', '硬件密钥绑定', $user . ' · ' . substr($cid, 0, 16));
        echo json_encode(['ok' => true, 'id' => $cid], JSON_UNESCAPED_UNICODE);
        exit;

    case 'login_begin':
        $name  = trim((string)($_GET['username'] ?? ''));
        $users = cwReadJson($usersFile);
        
        
        $allow = [];
        if ($name !== '' && isset($users[$name])) {
            foreach ((array)($users[$name]['webauthn'] ?? []) as $cid => $row) {
                $allow[] = ['type' => 'public-key', 'id' => $cid];
            }
        }
        if (!$allow) {
            
            
            echo json_encode([
                'ok' => true,
                'publicKey' => [
                    'challenge' => cwWaNewChallenge(),
                    'rpId' => cwWaRpId(),
                    'allowCredentials' => [],
                    'timeout' => 60000,
                    'userVerification' => 'preferred',
                ],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $challenge = cwWaNewChallenge();
        $_SESSION['cw_wa_user'] = $name;

        echo json_encode([
            'ok' => true,
            'publicKey' => [
                'challenge' => $challenge,
                'rpId' => cwWaRpId(),
                'allowCredentials' => $allow,
                'timeout' => 60000,
                'userVerification' => 'preferred',
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;

    case 'login_finish':
        $b = cwWaBody();
        $name = (string)($_SESSION['cw_wa_user'] ?? '');
        $challenge = cwWaTakeChallenge();
        unset($_SESSION['cw_wa_user']);

        if ($name === '' || $challenge === '') { cwWaFail('登录会话已过期，请重试'); }

        $cdL = json_decode(cwB64uDecode((string)($b['clientDataJSON'] ?? '')), true) ?: [];
        $cdLOk = hash_equals((string)($cdL['challenge'] ?? ''), $challenge)
              && cwWaOriginMatches((string)($cdL['origin'] ?? ''));
        if (!$cdLOk) {
            cwWaFail('challenge 或 origin 校验失败');
        }

        $users = cwReadJson($usersFile);
        $cid   = (string)($b['id'] ?? '');
        $row   = $users[$name]['webauthn'][$cid] ?? null;
        if (!is_array($row)) { cwWaFail('该设备未绑定到此账号', 403); }

        $ok = cwWebAuthnVerifyAssertion(
            $row,
            (string)($b['clientDataJSON'] ?? ''),
            (string)($b['authenticatorData'] ?? ''),
            (string)($b['signature'] ?? '')
        );
        if (!$ok) {
            cwLoginThrottleHit();
            cwWaFail('签名校验失败', 403);
        }

        if (session_status() === PHP_SESSION_ACTIVE) { @session_regenerate_id(true); }
        unset($_SESSION['cw_hw_pending'], $_SESSION['cw_hw_time'], $_SESSION['cw_totp_pending']);
        $_SESSION['user'] = $name;
        cwLoginThrottleReset();
        cwDeviceTouch($name);
        codexLog('wordlogs', '登录（硬件密钥）', $name);

        echo json_encode(['ok' => true, 'user' => $name], JSON_UNESCAPED_UNICODE);
        exit;

    default:
        cwWaFail('未知操作', 400);
}
