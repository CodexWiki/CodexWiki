<?php
declare(strict_types=1);

/**
 * 审核、封禁、举报、通知与申诉的存储层。
 * 所有记录都是普通 JSON，但经 cwSaveJson 落盘，会沿用站点既有的静态加密。
 */

require_once __DIR__ . '/notifications_lib.php';

function cwModDir(): string
{
    $d = CODEX_ROOT . '/Data/Moderation';
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    return $d;
}

function cwModStateFile(): string
{
    return cwModDir() . '/state.json';
}

function cwModEmptyState(): array
{
    return [
        'version' => 1,
        'accounts' => [],
        'ips' => [],
        'reports' => [],
        'updated' => 0,
    ];
}

function cwModNormalizeState(array $s): array
{
    $s['version'] = 1;
    foreach (['accounts', 'ips'] as $k) {
        if (!isset($s[$k]) || !is_array($s[$k])) { $s[$k] = []; }
    }
    if (!isset($s['reports']) || !is_array($s['reports'])) { $s['reports'] = []; }
    return $s;
}

function cwModShardDir(string $kind): string
{
    $name = $kind === 'appeal' ? 'Appeals' : 'Reports';
    $d = cwModDir() . '/' . $name;
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    return $d;
}

function cwModReadReportShards(): array
{
    $all = [];
    foreach (['appeal', 'report'] as $kind) {
        $dir = cwModShardDir($kind);
        foreach (glob($dir . '/*.g') ?: [] as $file) {
            $shard = cwReadJson($file);
            foreach ((array)($shard['items'] ?? []) as $r) {
                if (is_array($r) && isset($r['id'])) { $all[] = $r; }
            }
        }
    }
    return $all;
}

function cwModMergeReports(array $primary, array $secondary): array
{
    $byId = [];
    foreach (array_merge($primary, $secondary) as $r) {
        if (!is_array($r)) { continue; }
        $id = (string)($r['id'] ?? '');
        if ($id === '') { continue; }
        if (!isset($byId[$id])) { $byId[$id] = $r; }
    }
    return array_values($byId);
}

function cwModWriteReportShards(array $reports): bool
{
    foreach (['appeal', 'report'] as $kind) {
        $dir = cwModShardDir($kind);
        foreach (glob($dir . '/*.g') ?: [] as $old) { @unlink($old); }
        $rows = [];
        foreach ($reports as $r) {
            if (!is_array($r)) { continue; }
            $rk = (string)($r['kind'] ?? 'report');
            if ($rk === 'appeal' ? $kind === 'appeal' : $kind === 'report') { $rows[] = $r; }
        }
        $parts = array_chunk($rows, 10);
        foreach ($parts as $i => $items) {
            $path = $dir . '/' . $kind . '-' . str_pad((string)($i + 1), 4, '0', STR_PAD_LEFT) . '.g';
            if (!cwSaveJson($path, [
                'schema' => 'cw-mod-shard-v1',
                'kind' => $kind,
                'index' => $i + 1,
                'count' => count($items),
                'items' => $items,
            ])) { return false; }
        }
    }
    return true;
}

function cwModState(): array
{
    $s = cwReadJson(cwModStateFile());
    $s = cwModNormalizeState($s);
    $s['reports'] = cwModMergeReports((array)$s['reports'], cwModReadReportShards());
    return $s;
}

function cwModMutate(callable $fn): bool
{
    return cwJsonTransaction(cwModStateFile(), function (array $state) use ($fn) {
        $state = cwModNormalizeState($state);
        $state['reports'] = cwModMergeReports((array)$state['reports'], cwModReadReportShards());
        $new = $fn($state);
        if (is_array($new)) { $state = $new; }
        if (!cwModWriteReportShards((array)$state['reports'])) { return false; }
        $state['reports'] = [];
        $state['updated'] = time();
        return $state;
    });
}

function cwBanId(string $type, string $key): string
{
    return hash('sha512', 'CodexWiki|' . $type . '|' . strtolower(trim($key)));
}

function cwBanIdShort(string $id): string
{
    return substr($id, 0, 32);
}

function cwModRemaining(int $until): int
{
    if ($until === 0) { return 0; }
    return max(0, $until - time());
}

function cwModActive(array $record): bool
{
    $until = (int)($record['until'] ?? 0);
    return $until === 0 || $until > time();
}

function cwModAccountBan(string $user): ?array
{
    if ($user === '') { return null; }
    $s = cwModState();
    $r = $s['accounts'][$user] ?? null;
    if (!is_array($r) || !cwModActive($r)) { return null; }
    return ['scope' => 'account', 'record' => $r, 'remaining' => cwModRemaining((int)($r['until'] ?? 0))];
}

/* ---------------------------------------------------------------- IP 匹配 */

function cwIpRangeParts(string $spec): ?array
{
    $spec = trim($spec);
    if ($spec === '' || !str_contains($spec, '-')) { return null; }
    [$start, $end] = array_pad(explode('-', $spec, 2), 2, '');
    $start = trim($start);
    $end = trim($end);
    if (!filter_var($start, FILTER_VALIDATE_IP) || !filter_var($end, FILTER_VALIDATE_IP)) { return null; }
    $startBin = @inet_pton($start);
    $endBin = @inet_pton($end);
    if (!is_string($startBin) || !is_string($endBin) || strlen($startBin) !== strlen($endBin)) { return null; }
    if (strcmp($startBin, $endBin) > 0) { return null; }
    return [
        'start' => $startBin,
        'end' => $endBin,
        'startIp' => inet_ntop($startBin),
        'endIp' => inet_ntop($endBin),
    ];
}

function cwIpSpecParts(string $spec): ?array
{
    $spec = trim($spec);
    if ($spec === '') { return null; }

    if (filter_var($spec, FILTER_VALIDATE_IP)) {
        $bin = @inet_pton($spec);
        if (!is_string($bin)) { return null; }
        return ['ip' => inet_ntop($bin), 'prefix' => strlen($bin) * 8, 'bin' => $bin];
    }

    if (preg_match('/^([^\/\s]+)\/(\d{1,3})$/', $spec, $m) !== 1) { return null; }
    $ip = trim($m[1]);
    if (!filter_var($ip, FILTER_VALIDATE_IP)) { return null; }
    $bin = @inet_pton($ip);
    if (!is_string($bin)) { return null; }
    $prefix = (int)$m[2];
    $max = strlen($bin) * 8;
    if ($prefix < 0 || $prefix > $max) { return null; }
    return ['ip' => inet_ntop($bin), 'prefix' => $prefix, 'bin' => $bin];
}

function cwIpSpecNormalize(string $spec): string
{
    $range = cwIpRangeParts($spec);
    if ($range !== null) {
        return $range['startIp'] . '-' . $range['endIp'];
    }
    $p = cwIpSpecParts($spec);
    if ($p === null) { return ''; }
    return $p['prefix'] === (strlen($p['bin']) * 8) ? $p['ip'] : ($p['ip'] . '/' . $p['prefix']);
}

function cwIpMatches(string $ip, string $spec): bool
{
    $range = cwIpRangeParts($spec);
    if ($range !== null) {
        $packed = @inet_pton($ip);
        if (!is_string($packed) || strlen($packed) !== strlen($range['start'])) { return false; }
        return strcmp($packed, $range['start']) >= 0 && strcmp($packed, $range['end']) <= 0;
    }
    $a = cwIpSpecParts($ip);
    $b = cwIpSpecParts($spec);
    if ($a === null || $b === null || strlen($a['bin']) !== strlen($b['bin'])) { return false; }
    $prefix = $b['prefix'];
    $full = intdiv($prefix, 8);
    for ($i = 0; $i < $full; $i++) {
        if ($a['bin'][$i] !== $b['bin'][$i]) { return false; }
    }
    $rem = $prefix % 8;
    if ($rem > 0) {
        $mask = (0xFF << (8 - $rem)) & 0xFF;
        if ((ord($a['bin'][$full]) & $mask) !== (ord($b['bin'][$full]) & $mask)) { return false; }
    }
    return true;
}

function cwModIpBans(string $ip): array
{
    $s = cwModState();
    $out = [];
    foreach ($s['ips'] as $spec => $r) {
        if (!is_array($r) || !cwModActive($r)) { continue; }
        if (!cwIpMatches($ip, (string)$spec)) { continue; }
        $out[] = ['scope' => 'ip', 'spec' => (string)$spec, 'record' => $r, 'remaining' => cwModRemaining((int)($r['until'] ?? 0))];
    }
    return $out;
}

/* ------------------------------------------------------------- 封禁写入 */

function cwModBanAccount(string $user, string $reason, int $until, string $by, string $reportId = ''): string
{
    $id = cwBanId('account', $user);

    // 账号封禁强制绑定该账号最近一次出口 IP；IPv6 绑定 /64，避免轮换地址绕过。
    $autoIp = '';
    $lastIp = function_exists('cwModUserLastIp') ? (string)cwModUserLastIp($user) : '';
    $lastIp = cwIpSpecNormalize($lastIp);
    if ($lastIp !== '' && $lastIp !== '0.0.0.0') {
        $autoIp = (str_contains($lastIp, ':') && !str_contains($lastIp, '/')) ? cwIpSpecNormalize($lastIp . '/64') : $lastIp;
        // 不自动绑定内网/回环地址，且不绑定当前操作者自己的 IP，避免把管理端一起锁死。
        $public = filter_var($lastIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        $current = function_exists('cwClientIp') ? (string)cwClientIp() : '';
        if (!$public || ($current !== '' && $current !== '0.0.0.0' && cwIpMatches($current, $autoIp))) {
            $autoIp = '';
        }
    }

    cwModMutate(function (array $s) use ($user, $reason, $until, $by, $reportId, $id, $autoIp) {
        $s['accounts'][$user] = [
            'id' => $id,
            'user' => $user,
            'reason' => mb_substr($reason, 0, 500, 'UTF-8'),
            'until' => $until,
            'created' => time(),
            'created_by' => $by,
            'report_id' => $reportId,
            'auto_ip' => $autoIp,
        ];
        return $s;
    });
    if ($autoIp !== '') {
        cwModBanIp($autoIp, '账号封禁自动绑定 IP：' . $reason, $until, $by, $reportId);
    }
    return $id;
}

function cwModBanIp(string $spec, string $reason, int $until, string $by, string $reportId = ''): string
{
    $normalized = cwIpSpecNormalize($spec);
    if ($normalized === '') { return ''; }
    $id = cwBanId('ip', $normalized);
    cwModMutate(function (array $s) use ($normalized, $reason, $until, $by, $reportId, $id) {
        $s['ips'][$normalized] = [
            'id' => $id,
            'ip' => $normalized,
            'reason' => mb_substr($reason, 0, 500, 'UTF-8'),
            'until' => $until,
            'created' => time(),
            'created_by' => $by,
            'report_id' => $reportId,
        ];
        return $s;
    });
    return $id;
}

function cwModUnbanAccount(string $user): void
{
    $autoIp = '';
    cwModMutate(function (array $s) use ($user, &$autoIp) {
        $autoIp = (string)($s['accounts'][$user]['auto_ip'] ?? '');
        unset($s['accounts'][$user]);
        return $s;
    });
    if ($autoIp !== '') {
        $keep = false;
        $state = cwModState();
        foreach ((array)($state['accounts'] ?? []) as $other) {
            if (is_array($other) && (string)($other['auto_ip'] ?? '') === $autoIp && cwModActive($other)) {
                $keep = true;
                break;
            }
        }
        if (!$keep) { cwModUnbanIp($autoIp); }
    }
}

function cwModUnbanIp(string $spec): void
{
    $normalized = cwIpSpecNormalize($spec);
    if ($normalized === '') { return; }
    cwModMutate(function (array $s) use ($normalized) {
        unset($s['ips'][$normalized]);
        return $s;
    });
}

/* --------------------------------------------------------------- 通知 */

function cwModReportText(string $text, int $max): string
{
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    return mb_substr(trim($text), 0, $max, 'UTF-8');
}

function cwModReportTextUnsafe(string $text): bool
{
    return preg_match('/<\s*script|javascript\s*:|data\s*:\s*text\/html|<\?php/i', $text) === 1;
}

function cwModIpHash(string $ip): string
{
    if ($ip === '') { return ''; }
    return hash_hmac('sha256', $ip, cwAtRestSubkey('report-ip', 1));
}

/* 返回空串表示允许；否则返回错误码。 */
function cwModReportGuard(string $user, string $target, string $reason): string
{
    if (!function_exists('cwThrottleMutate')) { return ''; }
    $now = time();
    $ip = function_exists('cwClientIp') ? cwClientIp() : '';
    $keys = [
        'cool' => hash('sha256', 'report:cool:' . $user),
        'acct' => hash('sha256', 'report:acct:' . $user),
        'ip' => hash('sha256', 'report:ip:' . $ip),
        'pair' => hash('sha256', 'report:pair:' . $user . '|' . mb_strtolower($target, 'UTF-8')),
        'dup' => hash('sha256', 'report:dup:' . $user . '|' . mb_strtolower($target, 'UTF-8') . '|' . hash('sha256', mb_strtolower($reason, 'UTF-8'))),
    ];
    $err = '';
    cwThrottleMutate(function (array $d) use ($keys, $now, &$err): array {
        $row = static function (array $d, string $key, int $now, int $window): array {
            if (!isset($d[$key]) || !is_array($d[$key]) || (int)($d[$key]['until'] ?? 0) <= $now) {
                return ['first' => $now, 'until' => $now + $window, 'count' => 0, 'last' => 0];
            }
            return $d[$key];
        };
        $cool = $row($d, $keys['cool'], $now, 30);
        if ((int)($cool['last'] ?? 0) > 0 && $now - (int)$cool['last'] < 30) { $err = 'slow'; }
        $acct = $row($d, $keys['acct'], $now, 3600);
        if ((int)($acct['count'] ?? 0) >= 30) { $err = 'daily'; }
        $ipr = $row($d, $keys['ip'], $now, 3600);
        if ((int)($ipr['count'] ?? 0) >= 60) { $err = 'daily'; }
        $pair = $row($d, $keys['pair'], $now, 86400);
        if ((int)($pair['count'] ?? 0) >= 3) { $err = 'pair'; }
        $dup = $row($d, $keys['dup'], $now, 86400);
        if ((int)($dup['count'] ?? 0) >= 1) { $err = 'duplicate'; }
        if ($err !== '') { return $d; }

        $acct['count'] = (int)$acct['count'] + 1; $acct['last'] = $now; $d[$keys['acct']] = $acct;
        $ipr['count'] = (int)$ipr['count'] + 1; $ipr['last'] = $now; $d[$keys['ip']] = $ipr;
        $pair['count'] = (int)$pair['count'] + 1; $pair['last'] = $now; $d[$keys['pair']] = $pair;
        $dup['count'] = (int)$dup['count'] + 1; $dup['last'] = $now; $d[$keys['dup']] = $dup;
        $cool['last'] = $now; $cool['until'] = $now + 30; $d[$keys['cool']] = $cool;
        return $d;
    });
    return $err;
}

function cwModAuditFile(): string
{
    return cwModDir() . '/audit.json';
}

function cwModAudit(string $action, array $data = []): void
{
    cwJsonTransaction(cwModAuditFile(), function (array $d) use ($action, $data) {
        if (!isset($d['events']) || !is_array($d['events'])) { $d['events'] = []; }
        $d['events'][] = [
            'at' => time(),
            'action' => mb_substr($action, 0, 40, 'UTF-8'),
            'actor' => mb_substr((string)($data['actor'] ?? ''), 0, 80, 'UTF-8'),
            'report_id' => mb_substr((string)($data['report_id'] ?? ''), 0, 80, 'UTF-8'),
            'target' => mb_substr((string)($data['target'] ?? ''), 0, 80, 'UTF-8'),
            'decision' => mb_substr((string)($data['decision'] ?? ''), 0, 20, 'UTF-8'),
            'ip_hash' => mb_substr((string)($data['ip_hash'] ?? ''), 0, 64, 'UTF-8'),
        ];
        if (count($d['events']) > 2000) { $d['events'] = array_slice($d['events'], -2000); }
        return $d;
    });
}

/* ------------------------------------------------------------- 用户工具 */

function cwModUserExists(string $name): bool
{
    $users = codexUsers();
    return $name !== '' && isset($users[$name]);
}

function cwModUserLastIp(string $user): string
{
    if ($user === '' || !function_exists('cwDeviceFile')) { return ''; }
    $d = cwReadJson(cwDeviceFile($user));
    $best = '';
    $bestTime = -1;
    foreach ($d as $row) {
        if (!is_array($row)) { continue; }
        $ip = (string)($row['ip'] ?? '');
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) { continue; }
        $t = (int)($row['last'] ?? 0);
        if ($t > $bestTime) { $bestTime = $t; $best = $ip; }
    }
    return $best;
}

function cwModWriteRoute(string $route, string $method): bool
{
    // 只允许登录、退出、找回密码和申诉页继续提交；其余 POST/PUT/PATCH/DELETE
    // 一律视为写操作，避免通过 settings/account/keybackup/extensions 等入口绕过封禁。
    // 新申诉页是封禁状态下唯一允许的提交入口；由申诉页自己做凭证和脚本校验。
    if ($route === 'appeal') { return false; }
    if ($method === 'POST' || in_array($method, ['PUT', 'PATCH', 'DELETE'], true)) {
        if ($route === 'moderation') {
            // 被封禁的 IP 仍可提交申诉，但不能通过审核台提交举报或管理操作。
            return (string)($_POST['do'] ?? '') !== 'appeal';
        }
        // 验证码的校验请求必须放行，否则登录/注册页会显示“校验请求失败”。
        return !in_array($route, ['login', 'logout', 'recovery', 'captcha'], true);
    }

    // 即使使用 GET，这些入口本身也会改数据或进入编辑/删除流程。
    return in_array($route, ['edit', 'editloading', 'upload', 'delete', 'move', 'protect', 'import', 'reindex', 'maintain'], true);
}

/**
 * 返回当前请求命中的封禁；没有则 []。
 * IP 封禁只拦截注册与写入动作，阅读、登录、退出、申诉页面不受影响。
 */
function cwModRequestBans(string $route, string $method): array
{
    $out = [];
    $ip = function_exists('cwClientIp') ? cwClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $ipBans = cwModIpBans($ip);
    $isRegister = ($route === 'register');
    $isWrite = cwModWriteRoute($route, $method);

    if (($isRegister || $isWrite) && $ipBans !== []) {
        foreach ($ipBans as $b) { $out[] = $b; }
    }

    $user = (string)($_SESSION['user'] ?? '');
    if ($user !== '' && $isWrite) {
        $b = cwModAccountBan($user);
        if ($b !== null) { $out[] = $b; }
    }
    return $out;
}

function cwModDocs(): array
{
    $s = cwModState();
    $now = time();
    $accounts = [];
    foreach ($s['accounts'] as $u => $r) {
        if (!is_array($r)) { continue; }
        if (!cwModActive($r)) { continue; }
        $accounts[] = ['user' => (string)$u] + $r;
    }
    $ips = [];
    foreach ($s['ips'] as $spec => $r) {
        if (!is_array($r) || !cwModActive($r)) { continue; }
        $ips[] = ['spec' => (string)$spec] + $r;
    }
    return [$accounts, $ips];
}

function cwModFindBanById(string $id): ?array
{
    if ($id === '') { return null; }
    $state = cwModState();
    foreach ((array)($state['accounts'] ?? []) as $user => $r) {
        if (is_array($r) && hash_equals((string)($r['id'] ?? ''), $id)) {
            return ['scope' => 'account', 'key' => (string)$user, 'record' => $r];
        }
    }
    foreach ((array)($state['ips'] ?? []) as $spec => $r) {
        if (is_array($r) && hash_equals((string)($r['id'] ?? ''), $id)) {
            return ['scope' => 'ip', 'key' => (string)$spec, 'record' => $r];
        }
    }
    return null;
}

function cwModMaskSubject(string $scope, string $key): string
{
    if ($scope === 'account') {
        return mb_substr($key, 0, 2, 'UTF-8') . '***';
    }
    $p = function_exists('cwIpSpecParts') ? cwIpSpecParts($key) : null;
    if ($p === null) { return 'hidden'; }
    if (strlen($p['bin']) === 4) {
        $parts = explode('.', $p['ip']);
        return ($parts[0] ?? '*') . '.' . ($parts[1] ?? '*') . '.*.*';
    }
    $head = explode(':', $p['ip']);
    return implode(':', array_slice($head, 0, 3)) . ':…';
}

function cwModBanReceipt(array $ban): array
{
    $record = (array)($ban['record'] ?? []);
    $scope = (string)($ban['scope'] ?? '');
    $payload = [
        'schema' => 'cw-ban-v1',
        'site' => (string)($GLOBALS['cfg']['site_name'] ?? 'CodexWiki'),
        'scope' => $scope,
        'subject' => cwModMaskSubject($scope, (string)($ban['key'] ?? '')),
        'ban_id' => (string)($record['id'] ?? ''),
        'reason' => (string)($record['reason'] ?? ''),
        'created' => (int)($record['created'] ?? 0),
        'until' => (int)($record['until'] ?? 0),
        'issued' => time(),
        'nonce' => bin2hex(random_bytes(16)),
    ];
    $canonical = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $payload['algorithm'] = 'HMAC-SHA512';
    $payload['signature'] = 'hmac-sha512:' . hash_hmac('sha512', (string)$canonical, cwAtRestSubkey('ban-receipt', 1));
    return $payload;
}

function cwModVerifyBanReceipt(array $receipt): bool
{
    $signature = (string)($receipt['signature'] ?? '');
    unset($receipt['signature'], $receipt['algorithm']);
    $canonical = json_encode($receipt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $expected = 'hmac-sha512:' . hash_hmac('sha512', (string)$canonical, cwAtRestSubkey('ban-receipt', 1));
    return $signature !== '' && hash_equals($expected, $signature);
}

function cwModGateRender(array $bans, string $route = '', string $method = ''): void
{
    if ($bans === []) { return; }
    $isApi = ($route === 'api') ;
    if ($isApi) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $first = $bans[0];
        $currentIp = function_exists('cwClientIp') ? (string)cwClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        echo json_encode([
            'ok' => false,
            'error' => 'banned',
            'scope' => (string)($first['scope'] ?? ''),
            'ip' => $currentIp,
            'spec' => (string)($first['spec'] ?? ''),
            'ban_id' => (string)($first['record']['id'] ?? ''),
            'until' => (int)($first['record']['until'] ?? 0),
            'remaining' => (int)($first['remaining'] ?? 0),
            'reason' => (string)($first['record']['reason'] ?? ''),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $isIpBan = false;
    foreach ($bans as $b) { if (($b['scope'] ?? '') === 'ip') { $isIpBan = true; break; } }
    if ($isIpBan) {
        foreach ($bans as $b) { if (($b['scope'] ?? '') === 'ip') { $bans = [$b]; break; } }
    } else {
        $bans = [$bans[0]];
    }
    $pageTitle = $isIpBan
        ? cwModText('mod_ip_risk_title', '你的 IP 有风险', 'Your IP is at risk')
        : cwModText('mod_banned_title', '账号已被封禁', 'Account banned');
    $GLOBALS['pageTitle'] = $pageTitle;
    require CODEX_ROOT . '/Skins/default/header.php';
    echo '<div class="mw-page-title">' . h($pageTitle) . '</div>';
    echo '<div class="mw-page-sub"><span>' . h(cwModText('mod_request_blocked', '当前请求已被拦截', 'This request is blocked')) . '</span></div>';
    foreach ($bans as $b) {
        $scope = (string)($b['scope'] ?? '');
        $r = (array)($b['record'] ?? []);
        $reason = (string)($r['reason'] ?? '');
        $fullId = (string)($r['id'] ?? '');
        $left = cwModDurationText((int)($r['until'] ?? 0));
        if ($scope === 'ip') {
            $isRegister = $route === 'register';
            $title = cwModText('mod_ip_risk_title', '你的 IP 有风险', 'Your IP is at risk');
            $body = $isRegister
                ? cwModText('mod_ip_register_body', '你现在暂时不能注册账号，因为您的 IP 已经被封禁，你只能登录不可注册。', 'You cannot register right now because your IP is banned. You may sign in, but not register.')
                : cwModText('mod_readonly_body', '你无法创建帖子还有编辑，因为您的 IP 有风险或者账号已被封禁，所有功能都只能只读，不可以编辑或上传等操作。', 'You cannot create posts or edit because your IP is at risk or your account is banned. All features are read-only; editing and uploads are disabled.');
            $currentIp = function_exists('cwClientIp') ? (string)cwClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
            $spec = (string)($b['spec'] ?? '');
            echo '<p class="cw-mod-ip-line" style="margin:8px 0 4px;word-break:break-all;">'
                . h(cwModText('mod_ip_current', '您当前的IP地址是', 'Your current IP address is'))
                . ' <code>' . h($currentIp) . '</code>'
                . h(cwModText('mod_ip_ban_range', '。封禁的地址段是', '. The banned range is'))
                . ' <code>' . h($spec) . '</code>'
                . h(cwModText('mod_ip_ban_range_end', '。', '.'))
                . '</p>';
        } elseif ($scope === 'account') {
            $title = cwModText('mod_banned_title', '账号已被封禁', 'Account banned');
            $body = cwModText('mod_readonly_body', '你无法创建帖子还有编辑，因为您的 IP 有风险或者账号已被封禁，所有功能都只能只读，不可以编辑或上传等操作。', 'You cannot create posts or edit because your IP is at risk or your account is banned. All features are read-only; editing and uploads are disabled.');
        }
        echo '<div class="mw-notice mw-notice-warning"><div>';
        echo '<p style="margin:0 0 6px;">' . h($body) . '</p>';
        echo '<p style="margin:0 0 4px;">' . h(cwModText('mod_ban_pop_reason', '原因', 'Reason')) . ': ' . h($reason) . '</p>';
        echo '<p style="margin:0 0 4px;">' . h(cwModText('mod_ban_pop_left', '剩余', 'Remaining')) . ': ' . h($left) . '</p>';
        echo '</div></div>';
        if ($fullId !== '') {
            echo '<p><a class="mw-btn" href="' . h(linkTo('banreceipt', ['id' => $fullId])) . '">'
                . h(cwModText('mod_ban_receipt', '下载封禁凭证', 'Download ban receipt')) . '</a></p>';
            echo '<p class="mw-cell-note">' . h(cwModText('mod_ban_receipt_hint', '凭证为签名文件，申诉时由服务器校验，不在页面直接显示封禁标识。', 'The receipt is a signed file verified by the server during an appeal. The ban ID is not displayed on this page.')) . '</p>';
        }
    }
    echo '<p><a class="mw-btn mw-btn-primary" href="' . h(linkTo('appeal')) . '">'
        . h(cwModText('mod_appeal', '申诉', 'Appeal')) . '</a> '
        . '<a class="mw-btn" href="' . h(linkTo('home')) . '">'
        . h(cwModText('mod_back_home', '返回首页', 'Back home')) . '</a></p>';
    require CODEX_ROOT . '/Skins/default/footer.php';
    exit;
}

function cwModDurationText(int $until): string
{
    if ($until === 0) {
        return cwModText('mod_permanent', '永久', 'Permanent');
    }
    $left = cwModRemaining($until);
    if ($left <= 0) {
        return cwModText('mod_expired', '已到期', 'Expired');
    }
    $days = intdiv($left, 86400);
    $hours = intdiv($left % 86400, 3600);
    $mins = intdiv($left % 3600, 60);
    if ($days > 0) {
        return sprintf(cwModText('mod_duration_days_hours', '%s 天 %s 小时', '%s d %s h'), $days, $hours);
    }
    if ($hours > 0) {
        return sprintf(cwModText('mod_duration_hours_mins', '%s 小时 %s 分', '%s h %s min'), $hours, $mins);
    }
    return sprintf(cwModText('mod_duration_mins', '%s 分钟', '%s min'), max(1, $mins));
}

function cwModText(string $key, string $zh, string $en): string
{
    return t($key, cwUiUsesChinese() ? $zh : $en);
}
