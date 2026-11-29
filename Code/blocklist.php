<?php
declare(strict_types=1);


function cwBlockDir(): string
{
    $d = CODEX_ROOT . '/Data/Blocklist';
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    return $d;
}

function cwBlockIp(string $ip, int $seconds, string $reason, string $fp = ''): void
{
    $file = cwBlockDir() . '/' . hash('sha256', $ip) . '.json';
    $json = json_encode([
        'ip'      => $ip,
        'reason'  => $reason,
        'fp'      => $fp,
        'until'   => time() + $seconds,
        'created' => date('c'),
        'ua'      => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 180),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (is_string($json) && function_exists('cwAtRestJsonEncode')) {
        try { $json = cwAtRestJsonEncode($json, $file); } catch (Throwable $e) {}
    }
    @file_put_contents($file, $json, LOCK_EX);
    @chmod($file, 0600);
}

function cwBlockRead(string $file): array
{
    if (!is_file($file)) { return []; }
    $raw = (string)@file_get_contents($file);
    if ($raw === '') { return []; }
    if (function_exists('cwAtRestIsEncrypted') && cwAtRestIsEncrypted($raw)) {
        $raw = function_exists('cwAtRestDecode') ? cwAtRestDecode($raw, $file) : '';
    }
    $d = json_decode((string)$raw, true);
    return is_array($d) ? $d : [];
}

function cwBlockLeft(string $ip): int
{
    $file = cwBlockDir() . '/' . hash('sha256', $ip) . '.json';
    if (!is_file($file)) { return 0; }
    $d = cwBlockRead($file);
    $left = (int)($d['until'] ?? 0) - time();
    if ($left <= 0) { @unlink($file); return 0; }
    return $left;
}

function cwUnblockIp(string $ip): void
{
    $file = cwBlockDir() . '/' . hash('sha256', $ip) . '.json';
    if (is_file($file)) { @unlink($file); }
}


function cwBlockGc(): void
{
    if (mt_rand(1, 100) !== 1) { return; }
    $now = time();
    foreach ((array)glob(cwBlockDir() . '/*.json') as $f) {
        $d = cwBlockRead((string)$f);
        if ($d === [] || (int)($d['until'] ?? 0) <= $now) { @unlink($f); }
    }
}
