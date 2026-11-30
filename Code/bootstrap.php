<?php
declare(strict_types=1);


if (function_exists('ob_gzhandler')
    && !ini_get('zlib.output_compression')
    && strpos((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip') !== false
    && !defined('CODEX_NO_GZIP')) {
    @ob_start('ob_gzhandler');
}


@ob_start(function (string $buf): string {
    if ($buf === '' || (strpos($buf, '/*') === false && strpos($buf, '<!--') === false)) {
        return $buf;
    }
    $buf = preg_replace_callback(
        '#<(style|script)([^>]*)>(.*?)</\1>#is',
        static function (array $m): string {
            $body = preg_replace('#/\*.*?\*/#s', '', $m[3]);
            return '<' . $m[1] . $m[2] . '>' . $body . '</' . $m[1] . '>';
        },
        $buf
    );
    $buf = preg_replace('/<!--(?![\[]if).*?-->/s', '', (string)$buf);
    return (string)$buf;
});


global $cfg;

if (!is_file(CODEX_ROOT . '/CodexWikiSettings.php') && !is_file(CODEX_ROOT . '/Settings.php') && !defined('CODEX_INSTALL')) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "没有 CodexWikiSettings.php，站点未安装。先跑 install.php 或 bin/reset.php --install。\n");
        exit(1);
    }
    if (defined('CODEX_API') && CODEX_API) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'not_installed', 'hint' => '请先访问 install.php 完成安装'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Location: install.php');
    exit;
}

require_once CODEX_ROOT . '/Code/layout.php';
cwMigrateLayout();

require_once CODEX_ROOT . '/Code/errors.php';
require_once CODEX_ROOT . '/Code/config.php';
require_once CODEX_ROOT . '/Code/hooks.php';
require_once CODEX_ROOT . '/Code/fonts.php';
require_once CODEX_ROOT . '/Code/syntax_check.php';
require_once CODEX_ROOT . '/Code/textutil.php';
require_once CODEX_ROOT . '/Code/validate.php';
require_once CODEX_ROOT . '/Code/cache.php';

$GLOBALS['cwConfigErrors'] = [];
$__cfgMerged = cwLoadConfig($GLOBALS['cwConfigErrors']);
if (is_array($__cfgMerged)) {
    foreach ($__cfgMerged as $__k => $__v) { $cfg[$__k] = $__v; }
}

$cwTz = (string)($cfg['timezone'] ?? '');
if ($cwTz !== '' && in_array($cwTz, timezone_identifiers_list(), true)) {
    @date_default_timezone_set($cwTz);
}

if (empty($cfg['debug'])) {
    @ini_set('display_errors', '0');
    @ini_set('display_startup_errors', '0');
    error_reporting(E_ALL);
    @ini_set('log_errors', '1');
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

foreach (array_merge(array_keys($_GET), array_keys($_POST)) as $cwPk) {
    $cwIsArr = (isset($_GET[$cwPk]) && is_array($_GET[$cwPk]))
            || (isset($_POST[$cwPk]) && is_array($_POST[$cwPk]));
    if ($cwIsArr) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        exit('参数格式错误：不接受数组形式的参数。');
    }
}
foreach (['page', 'r', 'q'] as $cwSk) {
    $cwV = (string)($_GET[$cwSk] ?? '');
    if ($cwV !== '' && mb_strlen($cwV, 'UTF-8') > 200) {
        http_response_code(414);
        header('Content-Type: text/plain; charset=utf-8');
        exit('参数过长：' . $cwSk . ' 超过 200 个字符。');
    }
}


$cwPageRaw = (string)($_GET['page'] ?? '');
if ($cwPageRaw !== ''
    && (strpos($cwPageRaw, '..') !== false
        || strpos($cwPageRaw, "\0") !== false
        || preg_match('#[\x00-\x1f]#', $cwPageRaw))) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('参数非法：标题包含不允许的字符。');
}



$cwRemoteAddr = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$cwFromTrustedProxy = false;
foreach ((array)($cfg['trusted_proxies'] ?? []) as $__proxy) {
    if ($__proxy !== '' && $cwRemoteAddr === (string)$__proxy) { $cwFromTrustedProxy = true; break; }
}
$cwHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ($cwFromTrustedProxy && (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'));

$cwClientHttps = $cwHttps;

// 反向代理/隧道后面，用已配置的 site_url 判定 HTTPS 与 Secure Cookie；
// 只认同主机，避免 Host 头伪造把 cookie 策略带偏。
$cwSiteUrl = trim((string)($cfg['site_url'] ?? ''));
if (!$cwHttps && $cwSiteUrl !== '') {
    $cwSiteParts = parse_url($cwSiteUrl);
    $cwHostParts = parse_url('http://' . (string)($_SERVER['HTTP_HOST'] ?? ''));
    if (is_array($cwSiteParts) && is_array($cwHostParts)
        && strcasecmp((string)($cwSiteParts['host'] ?? ''), (string)($cwHostParts['host'] ?? '')) === 0
        && strtolower((string)($cwSiteParts['scheme'] ?? '')) === 'https') {
        $cwHttps = true;
    }
}
if (!empty($cfg['force_https'])) { $cwHttps = true; }

// HTTP 强制跳 HTTPS：CLI 不跳，已由可信反代声明 https 的请求不跳。
if (!empty($cfg['force_https']) && !$cwClientHttps && PHP_SAPI !== 'cli') {
    $cwTarget = $cwSiteUrl;
    if ($cwTarget === '') {
        $cwTarget = 'https://' . (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    $parts = parse_url($cwTarget);
    $host = (string)($parts['host'] ?? 'localhost');
    $port = strtolower((string)($parts['scheme'] ?? '')) === 'https' ? (int)($parts['port'] ?? 0) : 0;
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $host)) { $host = 'localhost'; $port = 0; }
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
    if ($uri === '' || $uri[0] !== '/' || strpos($uri, "\r") !== false || strpos($uri, "\n") !== false) { $uri = '/'; }
    $url = 'https://' . $host . ($port > 0 ? ':' . $port : '') . $uri;
    $code = in_array(($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['GET', 'HEAD'], true) ? 301 : 308;
    header('Location: ' . $url, true, $code);
    exit;
}

$cwCsp = "default-src 'self'; "
    . "img-src 'self' data: https: blob:; "
    . "style-src 'self' 'unsafe-inline' https://fastly.jsdelivr.net; "
    . "script-src 'self' 'unsafe-inline' 'wasm-unsafe-eval'; "
    . "font-src 'self' data: https://fastly.jsdelivr.net; "
    . "connect-src 'self'; "
    . "object-src 'none'; base-uri 'self'; frame-ancestors 'none'; frame-src 'none'; form-action 'self'; worker-src 'self' blob:";
if ($cwHttps) { $cwCsp .= '; upgrade-insecure-requests'; }
header('Content-Security-Policy: ' . $cwCsp);
header('X-Content-Type-Options: nosniff');

if ($cwHttps) { header('Strict-Transport-Security: max-age=31536000; includeSubDomains'); }
header('X-Frame-Options: DENY');
header('Cross-Origin-Opener-Policy: same-origin');
header('Cross-Origin-Resource-Policy: same-origin');
header('Origin-Agent-Cluster: ?1');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: geolocation=(), camera=(), microphone=(), payment=(), usb=(), browsing-topics=(), display-capture=(), clipboard-read=(), clipboard-write=(), accelerometer=(), gyroscope=(), magnetometer=()');
header('X-Permitted-Cross-Domain-Policies: none');
header('X-DNS-Prefetch-Control: off');
header('X-Download-Options: noopen');
header('X-XSS-Protection: 0');

@ini_set('expose_php', '0');
@header_remove('X-Powered-By');

if (session_status() !== PHP_SESSION_ACTIVE) {
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    @ini_set('session.cookie_httponly', '1');
    @ini_set('session.cookie_samesite', 'Strict');
    @ini_set('session.cookie_lifetime', '0');
    @ini_set('session.use_trans_sid', '0');
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.sid_length', '64');
    @ini_set('session.sid_bits_per_character', '6');
    @ini_set('session.cookie_secure', $cwHttps ? '1' : '0');
    
    $cwSessionTtl = (int)($cfg['session_ttl'] ?? 604800);
    if ($cwSessionTtl < 1800) { $cwSessionTtl = 1800; }
    @ini_set('session.gc_maxlifetime', (string)$cwSessionTtl);
    $cwCookieParams = [
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $cwHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ];
    if (PHP_VERSION_ID >= 70300) {
        @session_set_cookie_params($cwCookieParams);
    } else {
        @session_set_cookie_params(0, '/; samesite=Strict', '', $cwHttps, true);
    }
    @session_name($cwHttps ? '__Host-CW_SESSION' : 'CW_SESSION');
    @session_start();
}


$cwDevName = $cwHttps ? '__Host-CW_DEVICE' : 'CW_DEVICE';
$cwDevSeed = (string)($_COOKIE[$cwDevName] ?? $_COOKIE['CW_DEVICE'] ?? '');
if (!preg_match('/^[0-9a-f]{64}$/', $cwDevSeed)) {
    $cwDevSeed = bin2hex(random_bytes(32));
    @setcookie($cwDevName, $cwDevSeed, [
        'expires'  => time() + 86400 * 180,
        'path'     => '/',
        'secure'   => $cwHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    $_COOKIE[$cwDevName] = $cwDevSeed;
}
$GLOBALS['cwDeviceSeed'] = $cwDevSeed;
$GLOBALS['cwDeviceCookieName'] = $cwDevName;



$cwPrevTick = (string)($_SESSION['cw_tick'] ?? '');
$cwTick = hash('sha256', random_bytes(32) . $cwPrevTick . microtime(true));
$_SESSION['cw_tick_prev'] = $cwPrevTick;
$_SESSION['cw_tick'] = $cwTick;
$cwTickName = $cwHttps ? '__Host-CW_TICK' : 'CW_TICK';
@setcookie($cwTickName, substr($cwTick, 0, 32), [
    'expires'  => 0,
    'path'     => '/',
    'secure'   => $cwHttps,
    'httponly' => true,
    'samesite' => 'Strict',
]);
$GLOBALS['cwTick'] = $cwTick;
$GLOBALS['cwTickCookieName'] = $cwTickName;

require_once CODEX_ROOT . '/Code/bignum.php';
require_once CODEX_ROOT . '/Code/ecc.php';
require_once CODEX_ROOT . '/Code/webauthn.php';
require_once CODEX_ROOT . '/Code/security.php';
require_once CODEX_ROOT . '/Code/pwclient.php';
require_once CODEX_ROOT . '/Code/crypto.php';


if (!defined('GLOB_BRACE')) { define('GLOB_BRACE', 0); }
if (!defined('GLOB_ONLYDIR')) { define('GLOB_ONLYDIR', 0); }

if (!defined('CW_VERSION')) { define('CW_VERSION', '1.0.0-beta.53'); }

require CODEX_ROOT . '/Drivers/DriverInterface.php';

$driverType = $cfg['driver'] ?? 'file';
if ($driverType === 'file') {
    require CODEX_ROOT . '/Drivers/FileDriver.php';
    $GLOBALS['driver'] = new FileDriver($cfg);
} elseif ($driverType === 'sqlite') {
    require CODEX_ROOT . '/Drivers/SqliteDriver.php';
    $GLOBALS['driver'] = new SqliteDriver($cfg);
} else {
    require CODEX_ROOT . '/Drivers/SqlDriver.php';
    $GLOBALS['driver'] = new SqlDriver($cfg);
}



require CODEX_ROOT . '/Hooks/HookManager.php';
$GLOBALS['hooks'] = new HookManager();

foreach ((glob(CODEX_ROOT . '/Hooks/*.php') ?: []) as $hookFile) {
    $base = basename($hookFile, '.php');
    if ($base === 'HookManager') continue;
    require_once $hookFile;
}



if (class_exists('HookRegistry')) {
    HookRegistry::load($GLOBALS['driver']);
}

ExtensionRegistry::boot($GLOBALS['hooks']);
$GLOBALS['hooks']->run('BeforeInitialize', [(string)($_GET['r'] ?? 'home')]);
$GLOBALS['hooks']->run('AfterInitialize', []);
if (class_exists('ParserFunctions')) {
    ParserFunctions::boot();
    
    $GLOBALS['hooks']->add('RenderHtml', ['ParserFunctions', 'onRenderHtml'], 30);

    
    require_once CODEX_ROOT . '/Engine/ExtensionEngine.php';
    ExtensionEngine::boot();

    
    $GLOBALS['hooks']->add('RenderHtml', function (string &$html): void {
        
        if (!empty($GLOBALS['cwSkipExtRender'])) { return; }
        ExtensionEngine::renderInto($html);
    }, 15);
}

$langs    = require CODEX_ROOT . '/Languages/registry.php';
$fallback = require CODEX_ROOT . '/Languages/packs/en.php';
$aliases  = ['Chinese' => 'zh-hans', 'English' => 'en'];

// 所有语言/方言都保留，包括阿拉伯语、波斯语、希伯来语、维吾尔语等 RTL 语言。

$langReq = (string)($_GET['lang'] ?? '');
if (isset($aliases[$langReq])) { $langReq = $aliases[$langReq]; }
if ($langReq !== '' && isset($langs[$langReq])) {
    $_SESSION['lang'] = $langReq;
}
$__autoLang = '';
if ($langReq === '' && empty($_SESSION['lang'])) {
    $__accept = strtolower((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
    foreach (explode(',', $__accept) as $__part) {
        $__tag = trim(explode(';', $__part)[0]);
        $__tag = str_replace('_', '-', $__tag);
        if ($__tag !== '' && isset($langs[$__tag])) { $__autoLang = $__tag; break; }
        $__base = explode('-', $__tag)[0];
        if ($__base !== '' && isset($langs[$__base])) { $__autoLang = $__base; break; }
        if ($__base === 'zh') { $__autoLang = 'zh-hans'; break; }
    }
}
$curLang = (string)($_SESSION['lang'] ?? ($__autoLang !== '' ? $__autoLang : ($cfg['default_lang'] ?? 'zh-hans')));
if (isset($aliases[$curLang])) { $curLang = $aliases[$curLang]; }
if (!isset($langs[$curLang])) { $curLang = 'zh-hans'; }

if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
    $GLOBALS['hooks']->run('BeforeLanguageLoad', [&$curLang]);
    if (!isset($langs[$curLang])) { $curLang = 'zh-hans'; }
}

$packFile = CODEX_ROOT . "/Languages/packs/{$curLang}.php";
$pack = is_file($packFile) ? require $packFile : [];

// 语言包安全层：空值、<unk>、占位符签名不一致的词条一律退回英文基准，
// 避免把 %s / %d 显示成字面量，或把半截中文塞进非中文界面。
$cwLangSig = static function (string $s): string {
    preg_match_all('/%(?:\d+\$)?[sd]/', $s, $m);
    return implode(',', $m[0]);
};
$cwSafePack = [];
if (is_array($pack)) {
    foreach ($pack as $k => $v) {
        if (!is_string($v)) { continue; }
        $v = str_replace('<unk>', '', $v);
        $v = preg_replace('/٪\s*([sd])/', '%$1', $v);
        if (trim($v) === '') { continue; }
        $baseVal = (string)($fallback[$k] ?? ($GLOBALS['lang'][$k] ?? ''));
        if ($cwLangSig($baseVal) !== $cwLangSig($v)) { continue; }
        $cwSafePack[$k] = $v;
    }
}
$GLOBALS['lang']     = array_merge($fallback, $cwSafePack);
$GLOBALS['langCode'] = $curLang;
$GLOBALS['langs']    = $langs;
$GLOBALS['langDir']  = $langs[$curLang]['dir'] ?? 'ltr';

if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
    $GLOBALS['hooks']->run('AfterLanguageLoad', [$curLang, &$GLOBALS['lang']]);
}

require_once CODEX_ROOT . '/Code/prefs.php';
require_once CODEX_ROOT . '/Code/atrest.php';
require_once CODEX_ROOT . '/Code/captcha_lib.php';
require_once CODEX_ROOT . '/Code/functions.php';
$__legacyQuery = isset($_GET['oldid']) || isset($_GET['useskin']) || isset($_GET['uselang'])
    || isset($_GET['curid']) || isset($_GET['veaction'])
    || (isset($_GET['title']) && !str_starts_with((string)$_GET['title'], 'Special:') && !isset($_GET['r']))
    || (isset($_GET['r']) && str_starts_with((string)$_GET['r'], 'Special:'))
    || (isset($_GET['page']) && !isset($_GET['r']) && !isset($_GET['title']));
if ($__legacyQuery) {
    http_response_code(410);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    echo '这个旧接口已经停用，请使用站内新页面。';
    exit;
}
require_once CODEX_ROOT . '/Code/remember.php';
cwRememberAutoLogin();
cwSessionGuard();
require_once CODEX_ROOT . '/Code/ui_extra.php';
require_once CODEX_ROOT . '/Code/groups.php';
require_once CODEX_ROOT . '/Code/protect_rules.php';
require_once CODEX_ROOT . '/Code/watch.php';
require_once CODEX_ROOT . '/Code/branding.php';
require_once CODEX_ROOT . '/Code/health.php';

$__special = '';
$__titleIn = (string)($_GET['title'] ?? '');


if ($__titleIn !== ''
    && !str_starts_with($__titleIn, 'Special:')
    && !isset($_GET['r'])
    && !isset($_GET['page'])) {
    $_GET['r']    = 'view';
    $_GET['page'] = $__titleIn;
}
if ($__titleIn === '' && str_starts_with((string)($_GET['r'] ?? ''), 'Special:')) {
    $__titleIn = (string)$_GET['r'];
}

if (!isset($_GET['r']) && isset($_GET['page']) && $_GET['page'] !== '') {
    $_GET['r'] = 'view';
}
if ($__titleIn !== '' && preg_match('/^Special:([A-Za-z]+)$/i', $__titleIn, $__m)) {
    $__name = $__m[1];
    $__routeMap = specialRouteMap();
    $__key = strtolower($__name);
    if (isset($__routeMap[$__key])) {
        $__route = $__routeMap[$__key];
        $_GET['r'] = $__route;
        $__cn = specialPageLabels()[$__route] ?? '';

        $__special = $__cn !== '' ? $__cn : specialPageMap()[$__route];
    } else {
        $_GET['r'] = 'special';
        $__special = ucfirst($__name);
    }
}
$GLOBALS['specialDisplay'] = $__special;
if ($__special !== '') {

    ob_start(function (string $buf): string {
        $name = $GLOBALS['specialDisplay'];
        $buf = preg_replace('/<div class="mw-page-title">.*?<\/div>/s',
            '<div class="mw-page-title">' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</div>', $buf, 1);
        return $buf;
    });
}

$GLOBALS['prefs'] = prefsLoad((string)($_SESSION['user'] ?? ''));

if ((defined('CODEX_API') && CODEX_API) || (defined('CODEX_INSTALL') && CODEX_INSTALL)) {
    return;
}


if (!headers_sent() && (($_GET['r'] ?? '') !== 'webauthn')) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}


$cwUa = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');

$cwBind = hash('sha256', $cwUa . '|' . $cwDevSeed . '|' . (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
if (isset($_SESSION['cw_bind']) && !hash_equals((string)$_SESSION['cw_bind'], $cwBind)) {
    
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) { @session_regenerate_id(true); }
}
if (empty($_SESSION['cw_bind'])) { $_SESSION['cw_bind'] = $cwBind; }
if (empty($_SESSION['cw_rot']) || time() - (int)$_SESSION['cw_rot'] > 900) {
    if (session_status() === PHP_SESSION_ACTIVE) { @session_regenerate_id(true); }
    $_SESSION['cw_rot'] = time();
}

$cwChMobile = (string)($_SERVER['HTTP_SEC_CH_UA_MOBILE'] ?? '');
$cwChPlatform = (string)($_SERVER['HTTP_SEC_CH_UA_PLATFORM'] ?? '');


$cwIsPhone = (bool)preg_match('/Mobile|iPhone|iPod|Windows Phone|Opera Mini|MicroMessenger/i', $cwUa);
if ($cwChMobile === '?1') { $cwIsPhone = true; }
if ($cwChPlatform !== '' && preg_match('/Windows|macOS|Linux|Chrome OS/i', $cwChPlatform) && $cwChMobile !== '?1') {
    $cwIsPhone = false;
}

$cwDevReal = (string)($_COOKIE['CW_DEVREAL'] ?? '');
if ($cwDevReal !== '' && preg_match('/^(\d+)-(\d+(?:\.\d+)?)-(\d)$/', $cwDevReal, $cwM)) {
    $cwShort  = (int)$cwM[1];
    $cwDpr    = (float)$cwM[2];
    
    if ($cwDpr > 1 && $cwShort / $cwDpr > 200 && $cwShort / $cwDpr <= 900) {
        $cwShort = (int)round($cwShort / $cwDpr);
    }
    $cwIsPhone = ($cwM[3] === '1' && $cwShort <= 900);
}
$cwViewAuto = $cwIsPhone ? 'mobile' : 'desktop';

$cwViewCookie = $cwHttps ? '__Host-CW_VIEW' : 'CW_VIEW';
$cwViewManual = false;
$cwView = strtolower(trim((string)($_GET['view'] ?? '')));
if (in_array($cwView, ['mobile', 'desktop'], true)) {
    @setcookie($cwViewCookie, $cwView, [
        'expires'  => time() + 86400 * 30,
        'path'     => '/',
        'secure'   => $cwHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    $_COOKIE[$cwViewCookie] = $cwView;
    $cwViewManual = true;
} else {
    $cwView = strtoupper(trim((string)($_COOKIE[$cwViewCookie] ?? $_COOKIE['CW_VIEW'] ?? '')));
    $cwView = strtolower($cwView);
    if (!in_array($cwView, ['mobile', 'desktop'], true)) { $cwView = $cwViewAuto; }
    else { $cwViewManual = true; }
}

$__wantMobile   = (isset($_GET['view']) && strtolower(trim((string)$_GET['view'])) === 'mobile');
$__cookieMobile = (!isset($_GET['view']) && strtolower(trim((string)($_COOKIE[$cwViewCookie] ?? $_COOKIE['CW_VIEW'] ?? ''))) === 'mobile');
if (preg_match('/Windows NT|Win64|WOW64|Windows 10|Windows 11/i', $cwUa)
    && !$__wantMobile && !$__cookieMobile) {
    $cwView = 'desktop';
}
$GLOBALS['cwView'] = $cwView;
$GLOBALS['cwViewManual'] = $cwViewManual;


$cwSelfcheckLog = CODEX_ROOT . '/Data/Logs/selfcheck.log';
$cwSuspectTtl    = 300;
$cwSuspectCookie = $cwHttps ? '__Host-CW_SUSPECT' : 'CW_SUSPECT';
$cwSuspectMark   = (int)($_COOKIE[$cwSuspectCookie] ?? $_COOKIE['CW_SUSPECT'] ?? 0);
$cwSuspectLeft   = $cwSuspectMark > 0 ? max(0, $cwSuspectTtl - (time() - $cwSuspectMark)) : 0;
$GLOBALS['cwSuspectLeft'] = $cwSuspectLeft;
$GLOBALS['cwSuspect'] = $cwSuspectLeft > 0
    && is_file($cwSelfcheckLog)
    && filesize($cwSelfcheckLog) > 0;

require_once __DIR__ . '/devicetrust.php';
require_once __DIR__ . '/browserenv.php';
$GLOBALS['cwBrowserEnv'] = cwBrowserEnvServer();
// 可信设备只豁免环境误判，不豁免自动化/无头等高风险请求。
$GLOBALS['cwTrustedDevice'] = ($GLOBALS['cwBrowserEnv']['level'] ?? 'low') !== 'high'
    && cwDeviceTrustCookieValid();
if ($GLOBALS['cwTrustedDevice']) {
    $GLOBALS['cwSuspect'] = false;
    $GLOBALS['cwBrowserEnvAdminBypass'] = true;
}
if (($GLOBALS['cwBrowserEnv']['level'] ?? '') === 'high') {
    // 同一 IP+UA 30 分钟内只记一次，避免自动化请求把安全日志刷满。
    $cwEnvSeen = CODEX_ROOT . '/Data/Cache/envseen';
    if (!is_dir($cwEnvSeen)) { @mkdir($cwEnvSeen, 0700, true); }
    $cwEnvKey = hash_hmac('sha256', cwClientIp() . '|' . (string)($_SERVER['HTTP_USER_AGENT'] ?? ''), function_exists('cwDeviceTrustSecret') ? cwDeviceTrustSecret() : 'cw-envseen');
    $cwEnvStamp = $cwEnvSeen . '/' . substr($cwEnvKey, 0, 24) . '.t';
    if (!is_file($cwEnvStamp) || filemtime($cwEnvStamp) < time() - 1800) {
        @file_put_contents($cwEnvStamp, (string)time(), LOCK_EX);
        codexLog('security', '浏览器环境高风险', implode('；', (array)($GLOBALS['cwBrowserEnv']['notes'] ?? [])));
    }
}

$route = trim((string)($_GET['r'] ?? ''));
if ($route === '') { $route = 'home'; }

$route = strtolower($route);
$page  = trim((string)($_GET['page'] ?? ''));
if ($page === '') { $page = '首页'; }


$cwWriteGateRoutes = ['edit', 'upload', 'register', 'move', 'import', 'protect', 'delete', 'account', 'settings', 'avatar', 'webauthn', 'keybackup'];
$cwIsSuspect = (bool)($GLOBALS['cwSuspect'] ?? false);
$cwWriteBlocked = $cwIsSuspect || cwBrowserEnvBlocksWrite();
if ($cwWriteBlocked && in_array($route, $cwWriteGateRoutes, true)) {
    $cwBlockReason = $cwIsSuspect ? '本设备被自检标记为异常，写操作暂时关闭。' : '当前浏览器带有自动化/无头环境特征，写操作已限制。';
    $cwBlockTip = $cwIsSuspect ? '只读浏览不受影响，' . (int)$cwSuspectLeft . ' 秒后自动解除。' : '请用正常浏览器重新打开本站；只读浏览不受影响。';
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<body style="font:15px/1.7 -apple-system,sans-serif;padding:32px;background:#101418;color:#e8eaed">'
       . '<h1 style="font-size:22px">操作已限制</h1>'
       . '<p>' . htmlspecialchars($cwBlockReason, ENT_QUOTES, 'UTF-8') . '</p>'
       . '<p style="color:#9aa0a6;font-size:13px">' . htmlspecialchars($cwBlockTip, ENT_QUOTES, 'UTF-8') . '</p>'
       . ($cwIsSuspect
            ? '<p style="margin-top:22px"><a href="?clear=1&r=' . htmlspecialchars((string)$route, ENT_QUOTES) . '" '
              . 'style="display:inline-block;padding:9px 20px;border-radius:4px;background:#2d6cdf;color:#fff;'
              . 'text-decoration:none;font-size:14px">立即解除</a></p>'
              . '<script>(function(){var n=' . (int)$cwSuspectLeft . ',el=document.getElementById("cw-left");'
              . 'var t=setInterval(function(){n--;if(n<=0){clearInterval(t);location.reload();return;}'
              . 'if(el)el.textContent=n;},1000);})();</script>'
            : '')
       . '</body>';
    exit;
}


require_once __DIR__ . '/ratelimit.php';
$cwIp = cwClientIp();  

$cwRateRules = [
    
    'login'      => [30,  300],
    'recovery'   => [10,  300],
    'register'   => [10,  600],
    'webauthn'   => [40,  60],
    
    'selfcheck'  => [15,  60],
    'syntaxajax' => [60,  60],
    'diff'       => [40,  60],
    'export'     => [20,  60],
    'import'     => [6,   600],
    'assets'     => [80,  60],
    'health'     => [20,  60],
    'version'    => [20,  60],
    'manifest'   => [30,  60],
    'sitemap'    => [20,  60],
    'search'     => [30,  60],
    
    'edit'       => [30,  60],
    'delete'     => [10,  60],
    'profile'    => [30,  60],
    'avatar'     => [60,  60],
    'upload'     => [15,  300],
    'move'       => [20,  60],
    'protect'    => [20,  60],
    'download'   => [80,  60],
    'reindex'    => [3,   600],
    'watch'      => [40,  60],
];
[$cwLim, $cwWin] = $cwRateRules[$route] ?? [150, 60];

if ($route === 'reindex' && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
    $cwLim = 10;
}


$cwApiRoutes = ['selfcheck','syntaxajax','webauthn','diff','export','import','assets','health','version','sitemap'];
$cwIsApi = in_array($route, $cwApiRoutes, true);

$cwMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));



if (!in_array($cwMethod, ['GET', 'POST', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, POST, HEAD');
    header('Content-Type: text/plain; charset=utf-8');
    exit('Method Not Allowed');
}



if ($cwMethod === 'POST') {
    
    $cwCt = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    $cwCtOk = $cwCt === ''
        || strpos($cwCt, 'application/x-www-form-urlencoded') !== false
        || strpos($cwCt, 'multipart/form-data') !== false;
    if (!$cwCtOk && in_array($route, ['webauthn', 'selfcheck'], true)
        && strpos($cwCt, 'application/json') !== false) {
        $cwCtOk = true;
    }
    if (!$cwCtOk) {
        http_response_code(415);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Unsupported Media Type');
    }

    
    $cwReadOnly = ['home','view','search','allpages','random','recent','history','diff',
                   'info','contributions','category','links','newpages','files','sitemap','manifest',
                   'export','license','version','logs','download','pdf','top'];
    if (in_array($route, $cwReadOnly, true)) {
        http_response_code(405);
        header('Allow: GET, HEAD');
        header('Content-Type: text/plain; charset=utf-8');
        exit('Method Not Allowed');
    }

    
    $cwHost = (string)($_SERVER['HTTP_HOST'] ?? '');
    // 手机内置浏览器常把正常的同页表单 POST 标成 cross-site 或 Origin: null。
    // 只要请求带的是当前会话有效的 CSRF 令牌，就不能让这层 WebView 标记误杀正常操作。
    $cwCsrfPost = (string)($_POST['_csrf'] ?? '');
    $cwCsrfHeader = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $cwCsrfToken = $cwCsrfPost !== '' ? $cwCsrfPost : $cwCsrfHeader;
    $cwCsrfPresent = $cwCsrfToken !== ''
        && isset($_SESSION['csrf'])
        && preg_match('/^[0-9a-f]{32,}$/', (string)$_SESSION['csrf']) === 1
        && hash_equals((string)$_SESSION['csrf'], $cwCsrfToken);
    // captcha 的验证请求有自己的会话题面校验，但表单不带 _csrf；其余表单必须带令牌。
    $cwOriginExempt = $cwCsrfPresent || in_array($route, ['login', 'recovery', 'captcha'], true);
    $cwSite = strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
    if (!$cwOriginExempt && $cwSite === 'cross-site') {
        http_response_code(403);
        exit('跨站请求被拒绝');
    }
    $cwOrigin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if (!$cwOriginExempt && $cwOrigin !== '' && !cwSameOriginHost($cwOrigin, $cwHost)) {
        http_response_code(403);
        exit('跨站请求被拒绝');
    }
    if (!$cwOriginExempt && $cwOrigin === '') {
        $cwRef = (string)($_SERVER['HTTP_REFERER'] ?? '');
        if ($cwRef !== '' && !cwSameOriginHost($cwRef, $cwHost)) {
            http_response_code(403);
            exit('跨站请求被拒绝');
        }
    }

    
    
    
    $cwLen = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    $cwCtype = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if ($cwLen > 2 * 1024 * 1024 && strpos($cwCtype, 'multipart/form-data') === false) {
        http_response_code(413);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'payload_too_large', 'limit' => 2097152]);
        exit;
    }

    
    $cwLoginPostRoutes = ['comments','edit','posttranslate','delete','move','upload','protect','import','settings','account','reindex','health','extensions','keybackup'];
    if (!isLoggedIn() && in_array($route, $cwLoginPostRoutes, true)) {
        requireLogin(cwSafeRefererNext());
    }

    if (!in_array($route, ['selfcheck', 'webauthn', 'captcha'], true) && !csrfCheck()) {
        
        require_once __DIR__ . '/blocklist.php';
        $cwIpFail = cwClientIp();
        $cwFf = CODEX_ROOT . '/Data/Cache/csrf_fail.json';
        $cwMap = is_file($cwFf) ? (json_decode((string)@file_get_contents($cwFf), true) ?: []) : [];
        $cwNow = time();
        foreach ($cwMap as $k => $v) {
            if (!is_array($v) || ($cwNow - (int)($v['t'] ?? 0)) > 600) { unset($cwMap[$k]); }
        }
        $cwCnt = (int)($cwMap[$cwIpFail]['n'] ?? 0) + 1;
        $cwMap[$cwIpFail] = ['n' => $cwCnt, 't' => $cwNow];
        @file_put_contents($cwFf, json_encode($cwMap, JSON_UNESCAPED_UNICODE), LOCK_EX);
        if ($cwCnt >= 15) {
            cwBlockIp($cwIpFail, 900, 'csrf-bruteforce', $route);
        }
        http_response_code(403);
        exit(t('csrf_expired', '会话已过期（CSRF 校验失败），请刷新页面后重试。'));
    }
}


$cwLegacyAction = strtolower((string)($_GET['action'] ?? ''));
$cwRouteLc = strtolower((string)($_GET['r'] ?? ''));
$cwLegacyExempt = ($cwRouteLc === 'captcha' && $cwLegacyAction === 'check')
    || ($cwRouteLc === 'moderation' && $cwLegacyAction === 'appeal');
if (($cwLegacyAction !== '' && !$cwLegacyExempt)
    || isset($_GET['oldid']) || isset($_GET['veaction'])
    || isset($_GET['useskin']) || isset($_GET['uselang'])) {
    http_response_code(410);
    header('Content-Type: text/plain; charset=utf-8');
    exit('这个旧接口已经停用。请使用站内页面：查看走 ?r=view&page=标题，编辑走 ?r=edit&page=标题。');
}


$cwBadParam = false;
foreach (array_merge(array_keys($_GET), array_keys($_POST)) as $cwK) {
    if (strpos((string)$cwK, "\0") !== false || strpos((string)$cwK, "\n") !== false
        || strpos((string)$cwK, "\r") !== false) {
        $cwBadParam = true;
        break;
    }
}
foreach ($_GET as $cwV) {
    if (is_string($cwV) && strpos($cwV, "\0") !== false) { $cwBadParam = true; break; }
}
foreach ($_POST as $cwV) {
    if (is_string($cwV) && strpos($cwV, "\0") !== false) { $cwBadParam = true; break; }
}
if ($cwBadParam) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Bad Request');
}


$cwGlobal = cwRateLimit($cwIp . '|global|all', 360, 60);
header('X-RateLimit-Limit: 360');
header('X-RateLimit-Remaining: ' . (int)$cwGlobal['remain']);
if (!$cwGlobal['ok']) {
    http_response_code(429);
    header('Retry-After: ' . max(1, (int)$cwGlobal['retry']));
    header('Content-Type: text/plain; charset=utf-8');
    exit('请求过于频繁（全站总量），请稍后重试。');
}


if (in_array($cwMethod, ['POST', 'PUT', 'DELETE', 'PATCH'], true)) { $cwLim = max(3, (int)($cwLim / 2)); }


if ($cwMethod === 'GET' && in_array($route, ['import', 'export'], true)) { [$cwLim, $cwWin] = [60, 60]; }
$cwRl = cwRateLimit($cwIp . '|' . $route . '|' . $cwMethod, $cwLim, $cwWin);
header('X-RateLimit-Limit: ' . $cwLim);
header('X-RateLimit-Remaining: ' . $cwRl['remain']);
if ($cwRl['ok'] && $cwIsApi && !in_array($cwMethod, ['GET', 'HEAD'], true)) {
    
    $cwBurst = cwRateLimit($cwIp . '|' . $route . '|burst', 6, 10);
    if (!$cwBurst['ok']) { $cwRl = ['ok' => false, 'retry' => 10, 'remain' => 0]; }
}

if (!$cwRl['ok']) {
    cwHook('OnRateLimited', [&$cwIp, &$route, &$cwMethod]);
    http_response_code(429);
    header('Retry-After: ' . $cwRl['retry']);
    if ($cwIsApi) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'rate_limited', 'retry' => (int)$cwRl['retry']]);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<meta name="color-scheme" content="dark"><style>html{background:#101418}</style>'
           . '<body style="font:15px/1.7 -apple-system,sans-serif;padding:32px;background:#101418;color:#e8eaed">'
           . '<h1 style="font-size:22px">请求过于频繁</h1>'
           . '<p>请 ' . (int)$cwRl['retry'] . ' 秒后重试。</p></body>';
    }
    exit;
}




require_once __DIR__ . '/blocklist.php';
require_once __DIR__ . '/moderation_lib.php';
$cwBlockIp = cwClientIp();
$cwBlockLeft = cwBlockLeft($cwBlockIp);
$cwClearOk = ($cwMethod === 'POST')
    && !empty($_POST['clear'])
    && csrfCheck()
    && function_exists('userGroup')
    && userGroup() === 'sysop';
if ($cwBlockLeft > 0 && !$cwClearOk) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="color-scheme" content="dark"><style>html{background:#101418}</style>'
       . '<body style="font:15px/1.7 -apple-system,sans-serif;padding:32px;background:#101418;color:#e8eaed">'
       . '<h1 style="font-size:22px">设备已封禁</h1>'
       . '<p>该设备上报了非法内容，后台已记录 IP 与设备指纹。</p>'
       . '<p style="color:#9aa0a6;font-size:13px">剩余 <span id="cw-bl">' . $cwBlockLeft
       . '</span> 秒自动解除。</p>'
       . '<form method="post" action="?clear=1&r=login" style="margin-top:18px">'
       . csrfField()
       . '<button type="submit" style="font:inherit;padding:8px 16px;border-radius:8px;border:1px solid #555;background:#222;color:#eee">管理员解除封禁</button></form>'
       . '<script>(function(){var n=' . $cwBlockLeft . ',el=document.getElementById("cw-bl");'
       . 'var t=setInterval(function(){n--;if(n<=0){clearInterval(t);location.reload();return;}'
       . 'if(el)el.textContent=n;},1000);})();</script></body>';
    exit;
}


if ($cwClearOk) {
    @setcookie($cwSuspectCookie, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $cwHttps, 'httponly' => true, 'samesite' => 'Strict']);
    @setcookie('CW_SUSPECT', '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
    unset($_COOKIE[$cwSuspectCookie], $_COOKIE['CW_SUSPECT']);
    cwUnblockIp($cwBlockIp);
    header('Location: ?r=home', true, 302);
    exit;
}

cwHook('OnBeforeRoute', [&$route, &$cwMethod]);

$cwModBans = cwModRequestBans($route, $cwMethod);
if ($cwModBans !== []) {
    cwModGateRender($cwModBans, $route, $cwMethod);
}

$cwUiRoutes = ['settings','contributions','upload','search','info','history','logs','special','groups','links','files','recent','allpages','watchlist','protect','move','import','export','statistics','health','keybackup','extensions','account','register','license','profile','diff','notfound','login','recovery','user','category','sitemap','templates','newpages','assets','version','fontset','moderation','translationreview'];
if (!cwUiUsesChinese() && in_array($route, $cwUiRoutes, true)) {
    ob_start('cwUiTranslateHtml');
}

switch ($route) {
    case 'selfcheck':
        require CODEX_ROOT . '/Code/selfcheck.php';
        break;
    case 'like':
        require CODEX_ROOT . '/Code/like.php';
        break;
    case 'top':
        require CODEX_ROOT . '/Code/top.php';
        break;
    case 'pdf':
        require CODEX_ROOT . '/Code/pdf.php';
        break;
    case 'webauthn':
        require CODEX_ROOT . '/Code/webauthn_api.php';
        break;
    case 'community':
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Not found');
    case 'home':
        require CODEX_ROOT . '/Code/home.php';
        break;
    case 'view':
        require CODEX_ROOT . '/Code/view.php';
        break;
    case 'download':
        require CODEX_ROOT . '/Code/download.php';
        break;
    case 'delete':
        require CODEX_ROOT . '/Code/delete.php';
        break;
    case 'profile':
        require CODEX_ROOT . '/Code/avatar_lib.php';
        require CODEX_ROOT . '/Code/profile.php';
        break;
    case 'avatar':
        require CODEX_ROOT . '/Code/avatar.php';
        break;
    case 'editloading':
        require CODEX_ROOT . '/Code/edit_loading.php';
        break;
    case 'edit':
        require CODEX_ROOT . '/Code/edit.php';
        break;
    case 'posttranslate':
        require CODEX_ROOT . '/Code/posttranslate.php';
        break;
    case 'upload':
        require CODEX_ROOT . '/Code/upload.php';
        break;
    case 'history':
        require CODEX_ROOT . '/Code/history.php';
        break;
    case 'search':
        require CODEX_ROOT . '/Code/search.php';
        break;
    case 'protect':
        require CODEX_ROOT . '/Code/protect.php';
        break;
    case 'templates':
        require CODEX_ROOT . '/Code/templates.php';
        break;
    case 'contributions':
        require CODEX_ROOT . '/Code/contributions.php';
        break;
    case 'groups':
        require CODEX_ROOT . '/Code/groups_page.php';
        break;
    case 'banreceipt':
        require CODEX_ROOT . '/Code/banreceipt.php';
        break;
    case 'appeal':
        require CODEX_ROOT . '/Code/appeal.php';
        break;
    case 'moderation':
        require CODEX_ROOT . '/Code/moderation.php';
        break;
    case 'translationreview':
        require CODEX_ROOT . '/Code/translation_review.php';
        break;
    case 'watch':
        require CODEX_ROOT . '/Code/watch_action.php';
        break;
    case 'watchlist':
        require CODEX_ROOT . '/Code/watchlist.php';
        break;
    case 'syntaxajax':
            require CODEX_ROOT . '/Code/syntax_ajax.php';
            cwSyntaxAjax();
            exit;
        case 'config':
        require CODEX_ROOT . '/Code/config_page.php';
        break;
    case 'namespaces':
        require CODEX_ROOT . '/Code/namespaces.php';
        break;
    case 'newpages':
        $kind = 'newpages';
        require CODEX_ROOT . '/Code/maintenance.php';
        break;

    case 'comments':
        require_once CODEX_ROOT . '/Code/comments_home.php';
        cwHomeCommentsHandlePost();
        exit;
    case 'links':
        require CODEX_ROOT . '/Code/links.php';
        break;
    case 'special':
        require CODEX_ROOT . '/Code/special.php';
        break;
    case 'license':
        require CODEX_ROOT . '/Code/license.php';
        break;
    case 'allpages':
        require CODEX_ROOT . '/Code/allpages.php';
        break;
    case 'recent':
        require CODEX_ROOT . '/Code/recent.php';
        break;
    case 'random':
        require CODEX_ROOT . '/Code/random.php';
        break;
    case 'files':
        require CODEX_ROOT . '/Code/files.php';
        break;
    case 'extguide':
        require CODEX_ROOT . '/Code/extguide.php';
        break;
    case 'assets':
        require CODEX_ROOT . '/Code/assets.php';
        break;
    case 'version':
        require CODEX_ROOT . '/Code/version.php';
        break;
    case 'manifest':
        require CODEX_ROOT . '/Code/manifest.php';
        break;
    case 'reindex':
        require CODEX_ROOT . '/Code/reindex.php';
        break;
    case 'account':
        require CODEX_ROOT . '/Code/account.php';
        break;
    case 'settings':
        require CODEX_ROOT . '/Code/settings.php';
        break;
    case 'fontset':
        require CODEX_ROOT . '/Code/fontset.php';
        break;
    case 'login':
        require CODEX_ROOT . '/Code/login.php';
        break;
    case 'recovery':
        require CODEX_ROOT . '/Code/recovery_login.php';
        break;
    case 'register':
        require CODEX_ROOT . '/Code/register.php';
        break;
    case 'logout':
        require CODEX_ROOT . '/Code/logout.php';
        break;
    case 'user':
        
        require CODEX_ROOT . '/Code/avatar_lib.php';
        require CODEX_ROOT . '/Code/profile.php';
        break;
    case 'logs':
        require CODEX_ROOT . '/Code/logs.php';
        break;
    case 'category':
        require CODEX_ROOT . '/Code/category.php';
        break;
    case 'move':
        require CODEX_ROOT . '/Code/move.php';
        break;
    case 'sitemap':
        require CODEX_ROOT . '/Code/sitemap.php';
        break;
    case 'info':
        require CODEX_ROOT . '/Code/info.php';
        break;
    case 'export':
        require CODEX_ROOT . '/Code/export.php';
        break;
    case 'import':
        require CODEX_ROOT . '/Code/import.php';
        break;
    case 'diff':
        require CODEX_ROOT . '/Code/diff.php';
        break;
    
    case 'prefs':
        header('Location: ' . linkTo('settings'));
        exit;

    case 'statistics':
        require CODEX_ROOT . '/Code/statistics.php';
        break;
    case 'health':
        require CODEX_ROOT . '/Code/health_page.php';
        break;
    case 'keybackup':
        require CODEX_ROOT . '/Code/keybackup.php';
        break;
    case 'extensions':
        require CODEX_ROOT . '/Code/extensions_page.php';
        break;
    case 'captcha':
        require CODEX_ROOT . '/Code/captcha.php';
        break;
    case 'notifications':
        require CODEX_ROOT . '/Code/notifications.php';
        break;
    case 'notices':
        require CODEX_ROOT . '/Code/notices.php';
        break;
    default:
        require CODEX_ROOT . '/Code/notfound.php';
}
