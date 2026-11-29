<?php
declare(strict_types=1);

function cwCacheDir(): string
{
    return CODEX_ROOT . '/Data/Cache/pages';
}

function cwCacheEnsure(): bool
{
    $dir = cwCacheDir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return is_dir($dir) && is_writable($dir);
}

function cwCacheKey(string $title, string $contentRaw, string $extra = ''): string
{
    $parts = [
        'v3',
        cwCacheCodeVersion(),
        $title,
        md5($contentRaw),
        (string)($GLOBALS['langCode'] ?? 'zh-hans'),
        (string)($GLOBALS['prefs']['theme'] ?? 'light'),
        isLoggedIn() ? 'u' : 'a',
        
        
        isLoggedIn() ? (string)($_SESSION['user'] ?? '') : '',
        (string)($GLOBALS['prefs']['width'] ?? 'standard'),
        $extra,
        
        class_exists('ExtensionEngine') ? ExtensionEngine::signature() : '',
    ];
    return md5(implode('|', $parts));
}

function cwCacheCodeVersion(): string
{
    static $ver = null;
    if ($ver !== null) { return $ver; }

    $watch = [
        CODEX_ROOT . '/Code/functions.php',
        CODEX_ROOT . '/Code/view.php',
        CODEX_ROOT . '/Code/export_formats.php',
        CODEX_ROOT . '/Skins/default/header.php',
    ];
    foreach (glob(CODEX_ROOT . '/Code/Builtin/*/extension.json') ?: [] as $f) {
        $watch[] = $f;
    }
    foreach (glob(CODEX_ROOT . '/Code/Builtin/*/*.php') ?: [] as $f) {
        $watch[] = $f;
    }

    $stamp = 0;
    foreach ($watch as $f) {
        if (is_file($f)) { $stamp = max($stamp, (int)filemtime($f)); }
    }
    $ver = 'c' . $stamp;
    return $ver;
}

function cwCacheGet(string $key): ?string
{
    $f = cwCacheDir() . '/' . $key . '.html';
    if (!is_file($f)) { return null; }
    $raw = @file_get_contents($f);
    if ($raw === false || $raw === '') { return null; }

    $pos = strpos($raw, "\n");
    if ($pos === false) { return null; }
    $meta = substr($raw, 0, $pos);
    $body = substr($raw, $pos + 1);
    if (!ctype_digit($meta)) { return null; }
    if ((int)$meta < time()) {
        @unlink($f);
        return null;
    }

    
    if (cwAtRestIsEncrypted($body)) {
        $html = cwPageDecode($body);
        return is_string($html) ? $html : null;
    }
    return $body;
}

function cwCacheSet(string $key, string $html, int $ttl = 3600): void
{
    if (!cwCacheEnsure()) { return; }
    $f = cwCacheDir() . '/' . $key . '.html';
    $enc = cwPageEncode($html);
    if ($enc === '') { return; }
    $data = (string)(time() + $ttl) . "\n" . $enc;

    $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $data, LOCK_EX) !== false) {
        @chmod($tmp, 0600);
        @rename($tmp, $f);
        @chmod($f, 0600);
    } else {
        @unlink($tmp);
    }
}

function cwCacheFlush(): int
{
    $n = 0;
    foreach (glob(cwCacheDir() . '/*.html') ?: [] as $f) {
        if (@unlink($f)) { $n++; }
    }
    foreach (glob(cwCacheDir() . '/*.tmp') ?: [] as $f) {
        @unlink($f);
    }
    return $n;
}

function cwCachePrune(): int
{
    $n = 0;
    $now = time();
    foreach (glob(cwCacheDir() . '/*.html') ?: [] as $f) {
        $raw = @file_get_contents($f);
        if ($raw === false) { continue; }
        $pos = strpos($raw, "\n");
        if ($pos === false) { @unlink($f); $n++; continue; }
        $exp = substr($raw, 0, $pos);
        if (ctype_digit($exp) && (int)$exp < $now) {
            if (@unlink($f)) { $n++; }
        }
    }
    return $n;
}

function cwCacheStats(): array
{
    $files = glob(cwCacheDir() . '/*.html') ?: [];
    $bytes = 0;
    $oldest = null;
    $newest = null;
    foreach ($files as $f) {
        $bytes += (int)filesize($f);
        $raw = @file_get_contents($f);
        if ($raw === false) { continue; }
        $pos = strpos($raw, "\n");
        if ($pos === false) { continue; }
        $exp = substr($raw, 0, $pos);
        if (!ctype_digit($exp)) { continue; }
        $e = (int)$exp;
        $oldest = $oldest === null ? $e : min($oldest, $e);
        $newest = $newest === null ? $e : max($newest, $e);
    }
    return [
        'count'   => count($files),
        'bytes'   => $bytes,
        'oldest'  => $oldest,
        'newest'  => $newest,
        'enabled' => (bool)($GLOBALS['cfg']['enable_cache'] ?? false),
    ];
}

function cwCacheTagFile(string $title): string
{
    return CODEX_ROOT . '/Data/Cache/tags/' . md5($title) . '.txt';
}

function cwCacheTouch(string $title): void
{
    $dir = CODEX_ROOT . '/Data/Cache/tags';
    if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
    cwAtomicWrite(cwCacheTagFile($title), (string)time());
}

function cwCacheAge(string $title): int
{
    $f = cwCacheTagFile($title);
    if (!is_file($f)) { return 0; }
    return (int)@file_get_contents($f);
}
