<?php
declare(strict_types=1);

/**
 * 浏览器环境检测（服务端可见部分）。
 *
 * 这里只使用请求头中浏览器本来就会发送的信息，不读取 IP 地理位置，
 * 也不做跨站画像。判断结果用于：
 *   1. 在“当前设备”页展示可解释的检测项；
 *   2. 对明确的自动化/无头浏览器特征，限制写操作；
 *   3. 记录一次安全日志，方便管理员排查。
 */
function cwBrowserEnvServer(): array
{
    $ua = trim((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    $acceptLang = trim((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
    $chUa = trim((string)($_SERVER['HTTP_SEC_CH_UA'] ?? ''));
    $chPlatform = trim((string)($_SERVER['HTTP_SEC_CH_UA_PLATFORM'] ?? ''));
    $chMobile = trim((string)($_SERVER['HTTP_SEC_CH_UA_MOBILE'] ?? ''));
    $fetchSite = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
    $fetchMode = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '')));
    $fetchDest = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '')));
    $purpose = strtolower(trim((string)($_SERVER['HTTP_SEC_PURPOSE'] ?? '')));
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    $notes = [];
    $risk = 0;

    if ($ua === '') {
        $notes[] = '请求没有 User-Agent';
        $risk += 25;
    } elseif (strlen($ua) > 512) {
        $notes[] = 'User-Agent 异常过长';
        $risk += 15;
    }

    // 明确的自动化框架/命令行客户端特征：只影响站内界面写操作，不影响公开 API。
    if ($ua !== '' && preg_match('/HeadlessChrome|PhantomJS|Selenium|WebDriver|Puppeteer|Playwright|Cypress|Nightmare|HtmlUnit|Electron|python-requests|python-urllib|curl\/|wget\/|Go-http-client|libwww-perl|HttpClient|Scrapy|aiohttp|okhttp|node-fetch|axios\//i', $ua)) {
        $notes[] = 'User-Agent 带有自动化/命令行客户端特征';
        $risk += 60;
    }

    if ($purpose !== '' && (strpos($purpose, 'prefetch') !== false || strpos($purpose, 'preview') !== false)) {
        $notes[] = '请求声明为预取/预览';
        $risk += 10;
    }

    // 正常浏览器导航请求会带 Sec-Fetch-*；老 WebView 可能不带，只作为低权重信号。
    if ($method === 'POST' && $fetchSite === '' && $fetchMode === '') {
        $notes[] = '缺少 Sec-Fetch 请求头';
        $risk += 8;
    }
    if ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'same-site', 'none'], true)) {
        $notes[] = 'Sec-Fetch-Site=' . $fetchSite;
        $risk += 20;
    }

    if ($acceptLang === '') {
        $notes[] = '没有 Accept-Language';
        $risk += 6;
    }

    // CH-UA 只由 Chromium 系浏览器发送；如果声明了平台但 UA 里完全没有对应线索，
    // 可能是伪造请求头。这里保持低权重，避免误伤隐私浏览器。
    if ($chPlatform !== '' && $ua !== '' && strpos($ua, 'Mozilla/') === false) {
        $notes[] = 'Client Hints 与 UA 形态不一致';
        $risk += 12;
    }
    if ($chMobile === '?1' && $ua !== '' && !preg_match('/Mobile|Android|iPhone|iPad|iPod/i', $ua)) {
        $notes[] = 'Client Hints 声明移动端，但 UA 不是移动端';
        $risk += 10;
    }

    $level = 'low';
    if ($risk >= 55) { $level = 'high'; }
    elseif ($risk >= 20) { $level = 'medium'; }

    return [
        'level' => $level,
        'risk' => min(100, $risk),
        'notes' => $notes,
        'ua' => $ua,
        'accept_language' => $acceptLang,
        'ch_ua' => $chUa,
        'ch_platform' => $chPlatform,
        'ch_mobile' => $chMobile,
        'fetch_site' => $fetchSite,
        'fetch_mode' => $fetchMode,
        'fetch_dest' => $fetchDest,
        'method' => $method,
    ];
}

function cwBrowserEnvLevelLabel(string $level): string
{
    if ($level === 'high') { return '高风险（自动化特征明确）'; }
    if ($level === 'medium') { return '需留意（存在不一致信号）'; }
    return '正常';
}

/**
 * 写操作是否应因浏览器环境被限制。只对 high 生效，读操作始终放行。
 */
function cwBrowserEnvBlocksWrite(): bool
{
    $env = $GLOBALS['cwBrowserEnv'] ?? null;
    if (!is_array($env)) { $env = cwBrowserEnvServer(); }
    if (($env['level'] ?? '') !== 'high') { return false; }
    if (!empty($GLOBALS['cwBrowserEnvAdminBypass'])) { return false; }
    return true;
}
