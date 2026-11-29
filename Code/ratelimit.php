<?php
declare(strict_types=1);


function cwRateLimit(string $key, int $limit, int $window = 60): array
{
    $window = max(1, $window);
    $limit  = max(1, $limit);
    $dir    = CODEX_ROOT . '/Data/RateLimit';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }

    $bucket = (int)floor(time() / $window);
    $file   = $dir . '/' . md5($key) . '-' . $bucket . '.json';
    $n      = 0;

    $fp = @fopen($file, 'c+');
    if ($fp) {
        if (@flock($fp, LOCK_EX)) {
            $raw = '';
            while (!feof($fp)) { $raw .= (string)fread($fp, 8192); }
            $rec = json_decode($raw, true);
            $n   = is_array($rec) ? max(0, (int)($rec['n'] ?? 0)) : 0;
            $n++;

            @ftruncate($fp, 0);
            @rewind($fp);
            @fwrite($fp, json_encode(['n' => $n], JSON_UNESCAPED_UNICODE));
            @fflush($fp);
            @flock($fp, LOCK_UN);
            @chmod($file, 0600);
        }
        @fclose($fp);
    }

    $ok    = $n <= $limit;
    $retry = $ok ? 0 : max(1, $window - (time() % $window));

    
    if (mt_rand(1, 100) === 1) {
        foreach ((array)glob($dir . '/*.cnt') as $f) {
            if (is_file($f) && filemtime($f) < time() - 3600) { @unlink($f); }
        }
        foreach ((array)glob($dir . '/*.json') as $f) {
            if (strpos(basename($f), 'device-') === 0) { continue; }
            if (is_file($f) && filemtime($f) < time() - 3600) { @unlink($f); }
        }
    }

    return ['ok' => $ok, 'remain' => max(0, $limit - $n), 'retry' => $retry];
}

function cwDeviceLimitIdentity(bool $allowFreshSeed = false): string
{
    $cookieName = (string)($GLOBALS['cwDeviceCookieName'] ?? '');
    $raw = $cookieName !== '' ? (string)($_COOKIE[$cookieName] ?? '') : (string)($_COOKIE['CW_DEVICE'] ?? '');
    if (preg_match('/^[0-9a-f]{64}$/', $raw)) {
        return 'fp:' . hash('sha512', 'codexwiki-device|' . $raw);
    }
    if ($allowFreshSeed) {
        $seed = (string)($GLOBALS['cwDeviceSeed'] ?? '');
        if (preg_match('/^[0-9a-f]{64}$/', $seed)) {
            return 'fp:' . hash('sha512', 'codexwiki-device|' . $seed);
        }
    }
    $ip = function_exists('cwClientIp') ? cwClientIp() : '';
    return 'ip:' . ($ip !== '' ? $ip : 'unknown');
}

function cwDeviceDailyState(string $scope, int $limit, bool $increment, ?string $identity = null): array
{
    $limit = max(1, $limit);
    $dir = CODEX_ROOT . '/Data/RateLimit';
    if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
    $day = date('Ymd');
    $file = $dir . '/device-' . $day . '.json';
    $identity = $identity ?? cwDeviceLimitIdentity();
    $key = md5($scope . '|' . $identity . '|' . $day);
    $n = 0;
    $lock = @fopen($dir . '/device.lock', 'c');
    if ($lock && @flock($lock, LOCK_EX)) {
        $raw = is_file($file) ? (string)@file_get_contents($file) : '';
        $data = $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($data)) { $data = []; }
        $n = max(0, (int)($data[$key] ?? 0));
        if ($increment) {
            $n++;
            $data[$key] = $n;
            @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
            @chmod($file, 0600);
        }
        @flock($lock, LOCK_UN);
    }
    if ($lock) { @fclose($lock); }

    $ok = $increment ? ($n <= $limit) : ($n < $limit);
    $retry = max(1, (int)(strtotime('tomorrow') - time()));
    return ['ok' => $ok, 'count' => $n, 'limit' => $limit, 'remain' => max(0, $limit - $n), 'retry' => $retry];
}

function cwDeviceDailyPeek(string $scope, int $limit, ?string $identity = null): array
{
    return cwDeviceDailyState($scope, $limit, false, $identity);
}

function cwDeviceDailyHit(string $scope, int $limit, ?string $identity = null): array
{
    return cwDeviceDailyState($scope, $limit, true, $identity);
}
