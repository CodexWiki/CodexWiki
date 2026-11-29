<?php
declare(strict_types=1);

/**
 * CodexWiki 统一 API 入口。
 *
 * 所有程序化读写都从 /api.php 进入，不直接包含 Code/ 下的脚本。
 * 请求参数：?action=...；写操作使用 POST，并要求会话 CSRF 令牌。
 */

define('CODEX_API', true);

$cwApiActionEarly = trim((string)($_GET['action'] ?? $_POST['action'] ?? $_GET['api_action'] ?? ''));
// 兼容老 MediaWiki 的 action 参数检查：API 的动作名在这里先取走，不让它进入页面路由。
unset($_GET['action']);
// bootstrap 会把“只有 page 没有 r”当成旧版 MediaWiki 地址；API 明确标成 api 路由。
$_GET['r'] = 'api';

require __DIR__ . '/start.php';
require_once __DIR__ . '/Code/ratelimit.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

$cwApiMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$cwApiAction = trim((string)($_GET['action'] ?? $_POST['action'] ?? ''));
$cwApiStarted = microtime(true);

function cwApiT(string $key, string $fallback): string
{
    return function_exists('t') ? (string)t($key, $fallback) : $fallback;
}

function cwApiJson(int $status, array $payload): void
{
    http_response_code($status);
    $payload['api'] = 'codexwiki';
    $payload['time'] = time();
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function cwApiOk(array $data = []): void
{
    cwApiJson(200, array_merge(['ok' => true], $data));
}

function cwApiError(string $code, int $status, string $messageKey, string $fallback, array $extra = []): void
{
    cwApiJson($status, array_merge([
        'ok' => false,
        'error' => [
            'code' => $code,
            'message' => cwApiT($messageKey, $fallback),
        ],
    ], $extra));
}

function cwApiTitle(string $raw): string
{
    $title = trim($raw);
    if ($title === '') { return ''; }
    $issues = cwValidateTitle($title);
    if ($issues !== []) {
        cwApiError('bad_title', 400, 'api_bad_request', '请求参数有误。', ['issues' => $issues]);
    }
    return $title;
}

function cwApiReadJsonBody(): void
{
    $type = strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($type !== 'application/json') { return; }
    $raw = (string)file_get_contents('php://input');
    if ($raw === '') { return; }
    if (strlen($raw) > 2097152) {
        cwApiError('payload_too_large', 413, 'api_bad_request', '请求参数有误。');
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        cwApiError('bad_json', 400, 'api_bad_request', '请求参数有误。');
    }
    foreach ($data as $k => $v) {
        if (is_array($v)) {
            cwApiError('array_parameter', 400, 'api_bad_request', '请求参数有误。');
        }
        $_POST[(string)$k] = $v;
    }
}

function cwApiMethod(array $allowed): void
{
    global $cwApiMethod;
    if (!in_array($cwApiMethod, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        cwApiError('method_not_allowed', 405, 'api_method', '这个接口不支持该请求方法。');
    }
}

function cwApiCsrf(): void
{
    if (!empty($_SERVER['HTTP_X_CW_CSRF']) && empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $_SERVER['HTTP_X_CSRF_TOKEN'] = (string)$_SERVER['HTTP_X_CW_CSRF'];
    }
    if (!csrfCheck()) {
        cwApiError('csrf_failed', 403, 'api_csrf', '会话令牌无效，请刷新后重试。');
    }
}

function cwApiAuth(bool $write = false): string
{
    if (!isLoggedIn()) {
        cwApiError('auth_required', 401, 'api_auth_required', '需要登录后继续。');
    }
    $user = (string)($_SESSION['user'] ?? '');
    if ($write && !can('edit', $user)) {
        cwApiError('permission_denied', 403, 'api_permission', '当前账号没有这个权限。');
    }
    return $user;
}

if ($cwApiMethod === 'HEAD') { $cwApiMethod = 'GET'; }
if (!in_array($cwApiMethod, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    cwApiError('method_not_allowed', 405, 'api_method', '这个接口不支持该请求方法。');
}

$cwApiLen = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($cwApiLen > 2359296) {
    cwApiError('payload_too_large', 413, 'api_bad_request', '请求参数有误。');
}

cwApiReadJsonBody();
$cwApiAction = trim((string)($_POST['action'] ?? $_GET['api_action'] ?? $cwApiActionEarly));

if ($cwApiAction === '') {
    cwApiError('missing_action', 400, 'api_unknown_action', '未知的 API 操作。');
}

/*
 * 限流：先按设备/会话做全局桶，再按具体 action 做细桶。
 * 公开读取宽松，写操作和密码类型探测更严格。
 */
$cwApiDevice = function_exists('cwClientIp') ? cwClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
if ($cwApiDevice === '' || strpos($cwApiDevice, 'cid:') === 0) {
    $cwApiDevice = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}
$cwApiGlobal = cwRateLimit('api|ip:' . $cwApiDevice . '|global', 180, 60);
header('X-RateLimit-Limit: 180');
header('X-RateLimit-Remaining: ' . (int)$cwApiGlobal['remain']);
if (!$cwApiGlobal['ok']) {
    header('Retry-After: ' . max(1, (int)$cwApiGlobal['retry']));
    cwApiError('rate_limited', 429, 'api_rate_limited', '请求过于频繁，请稍后重试。', ['retry' => (int)$cwApiGlobal['retry']]);
}

$cwApiWriteActions = ['page.save', 'page.delete'];
$cwApiLimit = in_array($cwApiAction, $cwApiWriteActions, true) ? 30 : 120;
if (in_array($cwApiAction, ['hxs_password_type', 'password.type'], true)) { $cwApiLimit = 30; }
if ($cwApiAction === 'pq_exchange') { $cwApiLimit = 20; }
$cwApiRl = cwRateLimit('api|' . $cwApiDevice . '|' . $cwApiAction, $cwApiLimit, 60);
header('X-RateLimit-Action-Limit: ' . $cwApiLimit);
header('X-RateLimit-Action-Remaining: ' . (int)$cwApiRl['remain']);
if (!$cwApiRl['ok']) {
    header('Retry-After: ' . max(1, (int)$cwApiRl['retry']));
    cwApiError('rate_limited', 429, 'api_rate_limited', '请求过于频繁，请稍后重试。', ['retry' => (int)$cwApiRl['retry']]);
}

$cwApiUser = (string)($_SESSION['user'] ?? '');
$cwApiCsrfToken = isLoggedIn() ? csrfToken() : '';

try {
    switch ($cwApiAction) {
        case 'ping':
            cwApiMethod(['GET']);
            cwApiOk(['message' => 'pong']);

        case 'siteinfo':
            cwApiMethod(['GET']);
            $driverName = $GLOBALS['driver'] instanceof SqliteDriver ? 'sqlite'
                : ($GLOBALS['driver'] instanceof SqlDriver ? 'mysql' : 'file');
            cwApiOk([
                'site' => [
                    'name' => (string)($GLOBALS['cfg']['site_name'] ?? 'CodexWiki'),
                    'version' => defined('CW_VERSION') ? CW_VERSION : '',
                    'driver' => $driverName,
                    'language' => (string)($GLOBALS['langCode'] ?? ''),
                    'pages' => method_exists($GLOBALS['driver'], 'countPages') ? (int)$GLOBALS['driver']->countPages() : 0,
                ],
                'session' => [
                    'logged_in' => isLoggedIn(),
                    'user' => $cwApiUser,
                    'group' => isLoggedIn() ? userGroup($cwApiUser) : 'guest',
                    'csrf' => $cwApiCsrfToken,
                ],
            ]);

        case 'page.get':
            cwApiMethod(['GET']);
            $title = cwApiTitle((string)($_GET['page'] ?? ''));
            if ($title === '') { cwApiError('page_missing', 404, 'api_page_missing', '词条不存在。'); }
            $content = (string)$GLOBALS['driver']->readPage($title);
            if ($content === '') { cwApiError('page_missing', 404, 'api_page_missing', '词条不存在。'); }
            $meta = $GLOBALS['driver']->revisionMeta($title);
            $latest = isset($meta[0]) ? (int)($meta[0]['rev'] ?? 0) : 0;
            cwApiOk(['page' => [
                'title' => $title,
                'content' => $content,
                'revision' => $latest,
                'updated' => isset($meta[0]['time']) ? (int)$meta[0]['time'] : null,
                'size' => strlen($content),
            ]]);

        case 'page.list':
            cwApiMethod(['GET']);
            $offset = max(0, (int)($_GET['offset'] ?? 0));
            $limit = max(1, min(200, (int)($_GET['limit'] ?? 50)));
            $prefix = trim((string)($_GET['prefix'] ?? ''));
            $rows = $GLOBALS['driver']->listPagesChunk($offset, $limit, $prefix);
            $out = [];
            foreach ($rows as $r) {
                $out[] = [
                    'title' => (string)($r['title'] ?? ''),
                    'size' => (int)($r['size'] ?? 0),
                    'updated' => (int)($r['time'] ?? 0),
                ];
            }
            cwApiOk(['pages' => $out, 'offset' => $offset, 'limit' => $limit]);

        case 'search':
            cwApiMethod(['GET']);
            $q = trim((string)($_GET['q'] ?? ''));
            if (mb_strlen($q, 'UTF-8') > 200) { cwApiError('bad_query', 400, 'api_bad_request', '请求参数有误。'); }
            if ($q === '') { cwApiOk(['query' => '', 'results' => []]); }
            $limit = max(1, min(100, (int)($_GET['limit'] ?? 30)));
            $rows = $GLOBALS['driver']->search($q);
            $out = [];
            foreach (array_slice($rows, 0, $limit) as $r) {
                if (is_array($r)) {
                    $out[] = [
                        'title' => (string)($r['title'] ?? $r['page'] ?? ''),
                        'snippet' => (string)($r['snippet'] ?? $r['summary'] ?? ''),
                    ];
                } else {
                    $out[] = ['title' => (string)$r, 'snippet' => ''];
                }
            }
            cwApiOk(['query' => $q, 'results' => $out]);

        case 'history':
            cwApiMethod(['GET']);
            $title = cwApiTitle((string)($_GET['page'] ?? ''));
            if ($title === '') { cwApiError('page_missing', 404, 'api_page_missing', '词条不存在。'); }
            $limit = max(1, min(100, (int)($_GET['limit'] ?? 30)));
            $rows = array_slice($GLOBALS['driver']->revisionMeta($title), 0, $limit);
            $out = [];
            foreach ($rows as $r) {
                $out[] = [
                    'revision' => (int)($r['rev'] ?? 0),
                    'time' => (int)($r['time'] ?? 0),
                    'size' => (int)($r['size'] ?? 0),
                    'summary' => (string)($r['summary'] ?? ''),
                    'author' => (string)($r['author'] ?? ''),
                ];
            }
            cwApiOk(['page' => $title, 'history' => $out]);

        case 'hxs_password_type':
        case 'password.type':
            cwApiMethod(['GET']);
            $uname = trim((string)($_GET['username'] ?? ''));
            if ($uname === '' || mb_strlen($uname, 'UTF-8') > 64) {
                cwApiOk(['hxs_password_type' => ['type' => 'legacy']]);
            }
            $users = codexUsers();
            $hash = isset($users[$uname]['hash']) ? (string)$users[$uname]['hash'] : '';
            $type = preg_match('/^[0-9a-f]{64}$/', $hash) ? 'hxsargon2id' : 'legacy';
            cwApiOk(['hxs_password_type' => ['type' => $type]]);

        case 'pq_exchange':
            cwApiMethod(['POST']);
            $x = strtolower(trim((string)($_POST['x25519'] ?? '')));
            $ct = strtolower(trim((string)($_POST['mlkem_ciphertext'] ?? '')));
            if ($x !== '' && !preg_match('/^[0-9a-f]{64}$/', $x)) {
                cwApiError('bad_x25519', 400, 'api_bad_request', '请求参数有误。');
            }
            if ($ct !== '' && !preg_match('/^[0-9a-f]{100,5000}$/', $ct)) {
                cwApiError('bad_mlkem', 400, 'api_bad_request', '请求参数有误。');
            }
            cwApiOk(['pq_exchange' => [
                'ok' => false,
                'status' => 'not_configured',
                'message' => cwApiT('api_pq_unavailable', '后量子握手暂未启用。'),
            ]]);

        case 'page.save':
            cwApiMethod(['POST']);
            $user = cwApiAuth(true);
            cwApiCsrf();
            $title = cwApiTitle((string)($_POST['page'] ?? ''));
            if ($title === '') { cwApiError('bad_title', 400, 'api_bad_request', '请求参数有误。'); }
            $content = (string)($_POST['content'] ?? '');
            $summary = trim((string)($_POST['summary'] ?? ''));
            $baseRev = max(0, (int)($_POST['base_rev'] ?? 0));
            $force = !empty($_POST['force']);
            $blankOk = !empty($_POST['blank_ok']);
            $exists = (string)$GLOBALS['driver']->readPage($title) !== '';
            $meta = $GLOBALS['driver']->revisionMeta($title);
            $latest = isset($meta[0]) ? (int)($meta[0]['rev'] ?? 0) : 0;
            if ($exists && !$force) {
                if ($latest > 0 && ($baseRev === 0 || $latest > $baseRev)) {
                    cwApiError('edit_conflict', 409, 'api_conflict', '词条已被其他人修改，请先拉取最新版本。',
                        ['latest_revision' => $latest]);
                }
                if ($latest === 0 && $baseRev > 0) {
                    cwApiError('edit_conflict', 409, 'api_conflict', '修订号已失效，请重新拉取词条。',
                        ['latest_revision' => 0]);
                }
            }
            $issues = array_merge(cwValidateContent($content), cwValidateSummary($summary));
            if ($issues !== []) {
                cwApiError('invalid_content', 422, 'api_content', '内容未通过校验。', ['issues' => $issues]);
            }
            if (trim($content) === '' && (!$exists || !$blankOk)) {
                cwApiError('blank_blocked', 422, 'api_content', '内容未通过校验。');
            }
            $lock = cwLock('page:' . $title, 8000);
            if ($lock === null) {
                cwApiError('lock_busy', 503, 'api_rate_limited', '请求过于频繁，请稍后重试。', ['retry' => 3]);
            }
            $saved = $GLOBALS['driver']->savePage($title, $content, $user, $summary);
            cwUnlock($lock);
            if (!$saved) { cwApiError('save_failed', 500, 'api_internal', '服务器内部错误。'); }
            $newMeta = $GLOBALS['driver']->revisionMeta($title);
            cwApiOk(['page' => [
                'title' => $title,
                'revision' => isset($newMeta[0]) ? (int)($newMeta[0]['rev'] ?? 0) : 0,
                'size' => strlen($content),
            ]]);

        case 'page.delete':
            cwApiMethod(['POST']);
            $user = cwApiAuth(false);
            if (!can('delete', $user)) {
                cwApiError('permission_denied', 403, 'api_permission', '当前账号没有这个权限。');
            }
            cwApiCsrf();
            $title = cwApiTitle((string)($_POST['page'] ?? ''));
            if ($title === '') { cwApiError('bad_title', 400, 'api_bad_request', '请求参数有误。'); }
            if (trim((string)($_POST['confirm'] ?? '')) !== 'DELETE') {
                cwApiError('confirm_required', 422, 'api_bad_request', '请求参数有误。');
            }
            if ((string)$GLOBALS['driver']->readPage($title) === '') {
                cwApiError('page_missing', 404, 'api_page_missing', '词条不存在。');
            }
            $lock = cwLock('page:' . $title, 8000);
            if ($lock === null) {
                cwApiError('lock_busy', 503, 'api_rate_limited', '请求过于频繁，请稍后重试。', ['retry' => 3]);
            }
            $deleted = $GLOBALS['driver']->deletePage($title);
            cwUnlock($lock);
            if (!$deleted) { cwApiError('delete_failed', 500, 'api_internal', '服务器内部错误。'); }
            cwApiOk(['deleted' => $title]);

        case 'selfcheck':
            cwApiMethod(['POST']);
            $cwApiAuth(false);
            cwApiCsrf();
            require CODEX_ROOT . '/Code/selfcheck.php';
            exit;

        case 'health':
            cwApiMethod(['GET']);
            cwApiOk(['health' => [
                'ok' => true,
                'driver' => $GLOBALS['driver'] instanceof SqliteDriver ? 'sqlite'
                    : ($GLOBALS['driver'] instanceof SqlDriver ? 'mysql' : 'file'),
                'pages' => method_exists($GLOBALS['driver'], 'countPages') ? (int)$GLOBALS['driver']->countPages() : 0,
                'elapsed_ms' => (int)round((microtime(true) - $cwApiStarted) * 1000),
            ]]);

        default:
            cwApiError('unknown_action', 404, 'api_unknown_action', '未知的 API 操作。');
    }
} catch (Throwable $e) {
    @file_put_contents(CODEX_ROOT . '/Data/System/error.log',
        date('c') . ' API ' . get_class($e) . ' ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n",
        FILE_APPEND);
    cwApiError('internal_error', 500, 'api_internal', '服务器内部错误。');
}
