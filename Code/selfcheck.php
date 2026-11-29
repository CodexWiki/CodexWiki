<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method'], JSON_UNESCAPED_UNICODE);
    return;
}

$raw  = file_get_contents('php://input');
if (is_string($raw) && strlen($raw) > 8192) {
    http_response_code(413);
    echo json_encode(['ok' => false, 'error' => 'payload_too_large'], JSON_UNESCAPED_UNICODE);
    return;
}
$data = json_decode($raw ?: '[]', true);
if (!is_array($data)) { $data = []; }

require_once __DIR__ . '/blocklist.php';
cwBlockGc();

$ip = cwClientIp();
$ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 180);

function cwSelfcheckAppend(array $entry): void
{
    $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (function_exists('cwAtRestEncode')) {
        $sealed = cwAtRestEncode($line);
        if ($sealed !== '') { $line = 'CWLOG1:' . $sealed; }
    }
    @file_put_contents(CODEX_ROOT . '/Data/Logs/selfcheck.log', $line . "\n", FILE_APPEND | LOCK_EX);
}






// 同时接受 JSON 的 fingerprint / fingerprint_sha512 和请求头 X-CW-Fingerprint。
// SHA-512 是 128 位十六进制；旧版 16-64 位摘要仍兼容，但不会命中 SHA-512 信任项。
$fpInput = $data['fingerprint'] ?? $data['fingerprint_sha512'] ?? ($_SERVER['HTTP_X_CW_FINGERPRINT'] ?? '');
$fpRaw = is_scalar($fpInput) ? strtolower(trim((string)$fpInput)) : '';
$fpBad = $fpRaw !== '' && !preg_match('/^[0-9a-f]{16,128}$/', $fpRaw);

if ($fpBad) {
    cwBlockIp($ip, 1800, 'fake-fingerprint', $fpRaw);
    cwSelfcheckAppend([
        'time'   => date('c'),
        'ip'     => $ip,
        'ua'     => $ua,
        'flags'  => ['blocked'],
        'reason' => 'fake-fingerprint',
        'raw'    => substr((string)$raw, 0, 400),
        'fp'     => substr($fpRaw, 0, 128),
    ]);
    http_response_code(403);
    echo json_encode(['ok' => false, 'blocked' => 1800], JSON_UNESCAPED_UNICODE);
    return;
}

$allowed = [
    'win-touch-mismatch', 'mobile-no-touch', 'dpr-anomaly', 'env-error',
    'css-var-missing', 'cookie-blocked', 'asset-missing',
    'webdriver', 'automation-ua', 'headless-window', 'screen-zero',
    'language-anomaly', 'timezone-missing', 'plugins-empty',
    'chrome-object-missing', 'software-renderer', 'webgl-missing',
    'storage-blocked',
];
$flags = [];
foreach ((array)($data['flags'] ?? []) as $f) {
    $f = substr((string)$f, 0, 60);
    foreach ($allowed as $a) {
        if ($f === $a || strpos($f, $a . ':') === 0) { $flags[] = $f; break; }
    }
}
$flags = array_slice($flags, 0, 12);


$fp   = $fpRaw;
$algo = strtolower(substr((string)($data['algo'] ?? ''), 0, 12));
if ($algo === '' && strlen($fp) === 128) { $algo = 'sha512'; }
if ($fp !== '' && !preg_match('/^[0-9a-f]{16,128}$/', $fp)) { $fp = ''; }



$detailIn = $data['detail'] ?? null;
$detail = null;
if (is_array($detailIn)) {
    $detailJson = json_encode($detailIn, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if (is_string($detailJson) && strlen($detailJson) <= 4096) {
        $detail = $detailIn;
    } elseif (is_string($detailJson)) {
        $detail = ['truncated' => substr($detailJson, 0, 4096)];
    }
}

$entry = [
    'time'   => date('c'),
    'ip'     => substr($ip, 0, 45),
    'via'    => !empty($_SERVER['HTTP_CF_CONNECTING_IP']) ? 'cloudflare'
              : (!empty($_SERVER['HTTP_X_FORWARDED_FOR']) ? 'proxy' : 'direct'),
    'ua'     => $ua,
    'flags'  => $flags,
    'detail' => $detail,
    'url'    => substr((string)($data['url'] ?? ''), 0, 200),
    'fp'     => $fp,
    'algo'   => $algo,
];
if ($fp !== '') { $entry['fp16'] = substr($fp, 0, 16); }

$dir = CODEX_ROOT . '/Data/Logs';
if (!is_dir($dir)) { @mkdir($dir, 0775, true); }


function cwLogTrim(string $file, int $max = 2097152, int $keep = 1048576): void
{
    if (!is_file($file)) { return; }
    $size = @filesize($file);
    if ($size === false || $size <= $max) { return; }
    $h = @fopen($file, 'rb');
    if (!$h) { return; }
    @fseek($h, max(0, $size - $keep));
    $tail = (string)@fread($h, $keep);
    @fclose($h);
    $p = strpos($tail, "\n");
    if ($p !== false) { $tail = substr($tail, $p + 1); }
    $mark = json_encode(['time' => date('c'), 'event' => 'log-rotate'], JSON_UNESCAPED_UNICODE);
    if (function_exists('cwAtRestEncode')) {
        $sealed = cwAtRestEncode((string)$mark);
        if ($sealed !== '') { $mark = 'CWLOG1:' . $sealed; }
    }
    @file_put_contents($file, '', LOCK_EX);
    @file_put_contents($file, $mark . "\n" . $tail, FILE_APPEND | LOCK_EX);
}



$soft = [
    'win-touch-mismatch', 'mobile-no-touch', 'dpr-anomaly', 'env-error',
    'language-anomaly', 'timezone-missing', 'plugins-empty',
    'chrome-object-missing', 'software-renderer', 'webgl-missing',
    'storage-blocked',
];
$hard = array_values(array_diff($flags, $soft));

// 只有“摘要命中 + 设备特征匹配 + 没有硬风险 + 请求头不呈高风险”才直接放行。
// 自动化/无头特征、Cookie 被拦、样式/资源破坏等都算恶意，不接收。
$trustRow = null;
if ($fp !== '' && function_exists('cwDeviceTrustVerify')) {
    $trustRow = cwDeviceTrustVerify($fp, is_array($detail) ? $detail : null, $ua);
}
$trusted = $trustRow !== null
    && $hard === []
    && ($GLOBALS['cwBrowserEnv']['level'] ?? 'low') !== 'high';
if ($trusted && function_exists('isLoggedIn') && isLoggedIn()) {
    // 不向未登录的匿名请求签发信任 Cookie，避免把本接口变成“哈希是否可信”的探测口。
    cwDeviceTrustRememberFingerprint($fp);
    cwDeviceTrustIssue($fp);
    cwDeviceTrustTouch($fp, is_array($detail) ? $detail : []);
}


if ($fp !== '') {
    $seenDir = CODEX_ROOT . '/Data/Cache/fseen';
    if (!is_dir($seenDir)) { @mkdir($seenDir, 0775, true); }
    $stampKey = function_exists('cwDeviceTrustSecret') ? cwDeviceTrustSecret() : 'cw-fseen';
    $stamp = $seenDir . '/' . substr(hash_hmac('sha256', $fp, $stampKey), 0, 24) . '.t';
    $need = true;
    if (is_file($stamp) && filemtime($stamp) > time() - 1800) { $need = false; }
    if ($need) {
        @file_put_contents($stamp, (string)time());
        cwLogTrim($dir . '/selfcheck.log');
        cwSelfcheckAppend($entry);
    }
}

if ($hard !== [] && !$trusted) {
    cwLogTrim($dir . '/selfcheck.log');
    cwSelfcheckAppend($entry);
    $cwMark = time();
    $cwSuspectCookie = !empty($GLOBALS['cwHttps']) ? '__Host-CW_SUSPECT' : 'CW_SUSPECT';
    @setcookie($cwSuspectCookie, (string)$cwMark, [
        'expires'  => $cwMark + 300,
        'path'     => '/',
        'httponly' => true,
        'secure'   => !empty($GLOBALS['cwHttps']),
        'samesite' => 'Strict',
    ]);
    $_COOKIE[$cwSuspectCookie] = (string)$cwMark;
} else {
    $cwSuspectCookie = !empty($GLOBALS['cwHttps']) ? '__Host-CW_SUSPECT' : 'CW_SUSPECT';
    @setcookie($cwSuspectCookie, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => !empty($GLOBALS['cwHttps']), 'httponly' => true, 'samesite' => 'Strict']);
    @setcookie('CW_SUSPECT', '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
    unset($_COOKIE[$cwSuspectCookie], $_COOKIE['CW_SUSPECT']);
}

// 响应固定，不返回 trusted / hard / flags 等状态，避免被当作哈希反查接口。
echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
