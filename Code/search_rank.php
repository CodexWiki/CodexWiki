<?php
declare(strict_types=1);


require_once __DIR__ . '/export_formats.php';

if (!function_exists('cwAtomicWrite')) {
    require_once __DIR__ . '/functions.php';
}



/**
 * 把正文切成与文件索引一致的检索词：中文双字、英文/数字整词。
 */
function cwSearchTokenize(string $content): array
{
    $plain = function_exists('cwWikiToPlainText') ? cwWikiToPlainText($content) : $content;
    preg_match_all('/[\p{Han}]+|[A-Za-z0-9_]+/u', $plain, $m);
    $out = [];
    foreach (($m[0] ?? []) as $chunk) {
        $chunk = is_string($chunk) ? trim($chunk) : '';
        if ($chunk === '') { continue; }
        if (preg_match('/^\p{Han}+$/u', $chunk) === 1) {
            $len = mb_strlen($chunk);
            if ($len === 1) { $out[$chunk] = true; continue; }
            for ($i = 0; $i + 1 < $len; $i++) {
                $out[mb_substr($chunk, $i, 2)] = true;
            }
        } else {
            $out[mb_strtolower($chunk)] = true;
        }
    }
    return array_map('strval', array_keys($out));
}

/**
 * 检索词落库前做 HMAC，避免数据库里直接出现明文关键词。
 */
function cwSearchTokenHash(string $token): string
{
    static $key = null;
    if ($key === null) {
        $key = function_exists('cwAtRestKey') ? cwAtRestKey() : 'codexwiki-search-token-fallback';
    }
    return hash_hmac('sha256', mb_strtolower(trim($token)), $key);
}

function cwSearchIndexTokens(array $terms): array
{
    $out = [];
    foreach ($terms as $term) {
        $term = trim((string)$term);
        if ($term === '') { continue; }
        if (preg_match('/^\p{Han}+$/u', $term) === 1) {
            $len = mb_strlen($term);
            if ($len === 1) { $out[] = $term; continue; }
            for ($i = 0; $i + 1 < $len; $i++) { $out[] = mb_substr($term, $i, 2); }
        } else {
            $out[] = mb_strtolower($term);
        }
    }
    return array_values(array_unique($out));
}

function cwSearchParseQuery(string $q): array
{
    $raw = trim(cwToHalfWidth($q));
    $out = [
        'terms' => [], 'phrases' => [], 'exclude' => [],
        'fields' => 'both', 'prefix' => '', 'namespace' => '',
        'category' => '', 'raw' => $raw,
    ];
    if ($raw === '') { return $out; }

    if (preg_match_all('/"([^"]{2,80})"/u', $raw, $m)) {
        foreach ($m[1] as $p) { $out['phrases'][] = trim($p); }
        $raw = preg_replace('/"[^"]{2,80}"/u', ' ', $raw) ?? $raw;
    }

    if (preg_match_all('/-([^\s"]{1,60})/u', $raw, $m)) {
        foreach ($m[1] as $p) { $out['exclude'][] = $p; }
        $raw = preg_replace('/-([^\s"]{1,60})/u', ' ', $raw) ?? $raw;
    }

    foreach (['intitle', 'insource', 'incategory', 'prefix', 'namespace'] as $op) {
        if (preg_match('/' . $op . ':\s*([^\s"]+)/iu', $raw, $m)) {
            $val = trim($m[1]);
            if ($op === 'intitle' || $op === 'insource') {
                $out['fields'] = ($op === 'intitle') ? 'title' : 'body';
                $out['terms'][] = $val;
            } elseif ($op === 'prefix') {
                $out['prefix'] = $val;
            } elseif ($op === 'namespace') {
                $out['namespace'] = $val;
            } else {
                $out['category'] = $val;
            }
            $raw = str_replace($m[0], ' ', $raw);
        }
    }

    foreach (preg_split('/[\s\p{Zs}]+/u', trim($raw)) ?: [] as $t) {
        $t = trim($t);
        if ($t !== '') { $out['terms'][] = $t; }
    }
    return $out;
}

function cwSearchScore(string $title, string $content, array $parsed): float
{
    $score = 0.0;
    $q = $parsed['raw'];
    $qLower = mb_strtolower($q, 'UTF-8');
    $tLower = mb_strtolower($title, 'UTF-8');

    if ($q !== '' && $tLower === $qLower) { $score += 60; }
    elseif ($q !== '' && mb_strpos($tLower, $qLower) === 0) { $score += 35; }
    elseif ($q !== '' && mb_strpos($tLower, $qLower) !== false) { $score += 25; }

    if ($parsed['prefix'] !== '' && mb_strpos($tLower, mb_strtolower($parsed['prefix'], 'UTF-8')) === 0) {
        $score += 20;
    }

    foreach ($parsed['terms'] as $term) {
        $t = mb_strtolower($term, 'UTF-8');
        if ($t === '') { continue; }
        if (mb_strpos($tLower, $t) !== false) { $score += 12; }
        $count = mb_substr_count(mb_strtolower($content, 'UTF-8'), $t);
        if ($count > 0) { $score += min(15, 3 * min($count, 5)); }
    }

    foreach ($parsed['phrases'] as $ph) {
        if (mb_strpos($content, $ph) !== false) { $score += 10; }
        if (mb_strpos($title, $ph) !== false) { $score += 8; }
    }

    if (cwTextWordCount($content) < 80) { $score -= 5; }

    return $score;
}

function cwSearchMatch(string $title, string $content, array $parsed): bool
{

    if ($parsed['namespace'] !== '') {
        $ns = $parsed['namespace'];
        if (mb_strpos($title, $ns . ':') !== 0) { return false; }
    }

    if ($parsed['prefix'] !== '' && mb_strpos($title, $parsed['prefix']) !== 0) { return false; }

    foreach ($parsed['exclude'] as $ex) {
        if (mb_stripos($title, $ex) !== false || mb_stripos($content, $ex) !== false) { return false; }
    }

    $hasCondition = false;

    foreach ($parsed['terms'] as $term) {
        $hasCondition = true;
        $inTitle = mb_stripos($title, $term) !== false;
        $inBody  = mb_stripos($content, $term) !== false;
        if ($parsed['fields'] === 'title') {
            if (!$inTitle) { return false; }
        } elseif ($parsed['fields'] === 'body') {
            if (!$inBody) { return false; }
        } else {
            if (!$inTitle && !$inBody) { return false; }
        }
    }

    foreach ($parsed['phrases'] as $ph) {
        $hasCondition = true;
        if (mb_stripos($content, $ph) === false && mb_stripos($title, $ph) === false) { return false; }
    }

    return $hasCondition ? true : ($parsed['prefix'] !== '' || $parsed['namespace'] !== '');
}

function cwSearchSnippet(string $plain, array $parsed, int $radius = 150): string
{
    if ($plain === '') { return ''; }

    $needle = '';
    foreach ($parsed['terms'] as $t) {
        if ($t !== '' && mb_stripos($plain, $t) !== false) { $needle = $t; break; }
    }
    if ($needle === '') {
        foreach ($parsed['phrases'] as $p) {
            if (mb_stripos($plain, $p) !== false) { $needle = $p; break; }
        }
    }

    if ($needle === '') {
        return cwTextTruncate($plain, $radius) . (cwTextLength($plain) > $radius ? '…' : '');
    }

    $pos = mb_stripos($plain, $needle);
    $start = max(0, $pos - 50);
    $len = $radius + 50;
    $frag = mb_substr($plain, $start, $len, 'UTF-8');

    if ($start > 0) {
        $cut = max(mb_strpos($frag, '。') !== false ? mb_strpos($frag, '。') + 1 : 0,
            mb_strpos($frag, '，') !== false ? mb_strpos($frag, '，') + 1 : 0);
        if ($cut > 0 && $cut < mb_strlen($frag, 'UTF-8')) {
            $frag = mb_substr($frag, $cut, null, 'UTF-8');
        }
    }

    $hasMore = ($start + $len) < cwTextLength($plain);
    return ($start > 0 ? '…' : '') . trim($frag) . ($hasMore ? '…' : '');
}

function cwSearchHighlightTitle(string $title, array $parsed): string
{
    $escaped = h($title);
    $all = array_merge($parsed['terms'], $parsed['phrases']);
    if (!$all) { return $escaped; }

    return cwHighlight($escaped, implode(' ', $all));
}


function cwPlainCacheRead(string $file): string
{
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') { return ''; }

    if (cwAtRestIsEncrypted($raw)) {
        $plain = cwAtRestDecode($raw, $file);
        if (is_string($plain) && $plain !== '') {
            if (strpos($raw, 'CWJSON2:') !== 0) { cwPlainCacheWrite($file, $plain); }
            return $plain;
        }
        return '';
    }

    
    cwPlainCacheWrite($file, $raw);
    return $raw;
}


function cwPlainCacheWrite(string $file, string $plain): bool
{
    if ($plain === '') { return false; }
    $enc = function_exists('cwAtRestJsonEncode') ? cwAtRestJsonEncode($plain, $file) : cwPageEncode($plain);
    if ($enc === '') { return false; }
    return cwAtomicWrite($file, $enc);
}

function cwPlainTextCached(string $title, string $raw, int $pageMtime): string
{
    static $dirReady = false;
    $dir = CODEX_ROOT . '/Data/Cache/plain';
    if (!$dirReady) {
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $dirReady = true;
    }

    $file = $dir . '/' . md5($title) . '.txt';

    if ($pageMtime > 0 && is_file($file) && (int)@filemtime($file) >= $pageMtime) {
        $cached = cwPlainCacheRead($file);
        if ($cached !== '') { return $cached; }
    }

    $plain = cwWikiToPlainText($raw);
    $plain = preg_replace('/\s+/u', ' ', $plain) ?? $plain;
    $plain = trim($plain);

    if ($plain !== '') { cwPlainCacheWrite($file, $plain); }
    return $plain;
}


function cwPlainTextFromTitle(string $title, int $pageMtime, ?callable $loader = null): string
{
    static $dirReady = false;
    $dir = CODEX_ROOT . '/Data/Cache/plain';
    if (!$dirReady) {
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $dirReady = true;
    }

    $file = $dir . '/' . md5($title) . '.txt';

    if ($pageMtime > 0 && is_file($file) && (int)@filemtime($file) >= $pageMtime) {
        $cached = cwPlainCacheRead($file);
        if ($cached !== '') { return $cached; }
    }

    if ($loader === null) { return ''; }

    $raw = (string)$loader();
    if ($raw === '') { return ''; }

    $plain = cwWikiToPlainText($raw);
    $plain = preg_replace('/\s+/u', ' ', $plain) ?? $plain;
    $plain = trim($plain);
    if ($plain !== '') { cwPlainCacheWrite($file, $plain); }
    return $plain;
}
