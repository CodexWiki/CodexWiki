<?php
require_once __DIR__ . '/jsonstore.php';
require_once __DIR__ . '/imagetools.php';

function allowSafeHtml(string $html): string
{
    static $tags = [
        'b', 'i', 'u', 's', 'center', 'small', 'big', 'sub', 'sup',
        'span', 'div', 'p', 'br', 'hr', 'blockquote', 'code', 'pre',
        'details', 'summary', 'dl', 'dt', 'dd',
    ];

    return preg_replace_callback(
        '/&lt;(\/?)([a-zA-Z][a-zA-Z0-9]*)((?:(?!&lt;)[\s\S])*?)&gt;/u',
        function ($m) use ($tags) {
            $closing = $m[1];
            $tag = strtolower($m[2]);
            if (!in_array($tag, $tags, true)) { return $m[0]; }

            if ($closing === '/') { return '</' . $tag . '>'; }

            $attrs = '';
            if (preg_match_all('/\bclass\s*=\s*(?:"|&quot;)(cw-[a-zA-Z0-9 _-]+)("|&quot;)/u', $m[3], $am)) {
                $attrs = ' class="' . $am[1][0] . '"';
            }
            return '<' . $tag . $attrs . '>';
        },
        $html
    );
}



function cwFinalSanitize(string $html): string
{
    if (trim($html) === '') { return ''; }
    if (!class_exists('DOMDocument')) { return cwLegacySanitize($html); }

    $doc = new DOMDocument('1.0', 'UTF-8');
    $prev = libxml_use_internal_errors(true);
    $ok = $doc->loadHTML(
        '<?xml encoding="UTF-8"><div id="cw-sanitize-root">' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$ok) { return cwLegacySanitize($html); }

    $root = $doc->getElementById('cw-sanitize-root');
    if (!$root) { $root = $doc->documentElement; }
    if (!$root) { return cwLegacySanitize($html); }

    $blocked = [
        'script', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea',
        'select', 'option', 'link', 'meta', 'base', 'style', 'template', 'svg', 'math',
        'applet', 'frame', 'frameset', 'noscript',
    ];

    $walk = function (DOMNode $node) use (&$walk, $blocked): void {
        $child = $node->firstChild;
        while ($child !== null) {
            $next = $child->nextSibling;
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (in_array($tag, $blocked, true)) {
                    $node->removeChild($child);
                    $child = $next;
                    continue;
                }
                if ($child->hasAttributes()) {
                    for ($i = $child->attributes->length - 1; $i >= 0; $i--) {
                        $attr = $child->attributes->item($i);
                        if (!$attr) { continue; }
                        $name = strtolower($attr->nodeName);
                        $val  = (string)$attr->nodeValue;
                        $drop = false;
                        if (str_starts_with($name, 'on')) { $drop = true; }
                        elseif (in_array($name, ['srcdoc', 'formaction', 'action', 'xlink:href', 'ping'], true)) { $drop = true; }
                        elseif (in_array($name, ['href', 'src', 'poster', 'background'], true)) {
                            $drop = !cwSafeUrl($val, $name === 'src' || $name === 'poster');
                        } elseif ($name === 'srcset') {
                            $drop = !cwSafeSrcset($val);
                        } elseif ($name === 'style') {
                            $drop = preg_match('/(?:expression|javascript:|vbscript:|url\s*\(|@import)/i', $val) === 1;
                        }
                        if ($drop) { $child->removeAttributeNode($attr); }
                    }
                    if ($tag === 'a' && strtolower((string)$child->getAttribute('target')) === '_blank') {
                        $rel = preg_split('/\s+/u', strtolower((string)$child->getAttribute('rel')));
                        $rel = is_array($rel) ? array_filter($rel) : [];
                        if (!in_array('noopener', $rel, true)) { $rel[] = 'noopener'; }
                        if (!in_array('noreferrer', $rel, true)) { $rel[] = 'noreferrer'; }
                        $child->setAttribute('rel', implode(' ', array_unique($rel)));
                    }
                }
                $walk($child);
            } elseif ($child instanceof DOMComment) {
                $node->removeChild($child);
            }
            $child = $next;
        }
    };
    $walk($root);

    $out = '';
    foreach ($root->childNodes as $child) { $out .= $doc->saveHTML($child); }
    return $out;
}


function cwSafeUrl(string $url, bool $isImage = false): bool
{
    $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    
    $url = rawurldecode($url);
    $url = preg_replace('/[\x00-\x20\x7f]+/u', '', $url) ?? '';
    if ($url === '' || $url[0] === '#' || $url[0] === '/' || $url[0] === '?') { return true; }
    if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url) !== 1) { return true; }
    if (preg_match('#^(https?:|mailto:|tel:)#i', $url)) { return true; }
    if ($isImage && preg_match('#^data:image/(png|jpe?g|gif|webp|avif);base64,#i', $url)) { return true; }
    return false;
}


function cwSafeSrcset(string $srcset): bool
{
    foreach (explode(',', $srcset) as $cand) {
        $cand = trim($cand);
        if ($cand === '') { continue; }
        
        $norm = preg_replace('/[\x00-\x20\x7f]+/u', '', html_entity_decode($cand, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';
        if (!cwSafeUrl($norm, true)) { return false; }
        $parts = preg_split('/\s+/u', $cand);
        $url = (string)($parts[0] ?? '');
        if ($url !== '' && !cwSafeUrl($url, true)) { return false; }
    }
    return true;
}


function cwLegacySanitize(string $html): string
{
    // 没有 DOMDocument 时不再用正则“修 HTML”：编码过的 javascript:、畸形标签都可能绕过。
    // 直接降级为纯文本，宁可丢格式，也不把未过滤的 HTML 输出到页面。
    return hText(strip_tags($html));
}

function hText(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}


function cwLock(string $name, int $timeoutMs = 8000)
{
    $dir = CODEX_ROOT . '/Data/Locks';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $safe = (string)preg_replace('/[^A-Za-z0-9_\-]+/u', '_', $name);
    if (trim($safe, '_') === '') { $safe = substr(md5($name), 0, 16); }
    $safe .= '_' . substr(md5($name), 0, 8);
    $file = $dir . '/' . $safe . '.lock';
    $h = @fopen($file, 'c');
    if (!$h) { return null; }
    $wait = 0;
    while (!flock($h, LOCK_EX | LOCK_NB)) {
        usleep(20000);
        $wait += 20;
        if ($wait >= $timeoutMs) { fclose($h); return null; }
    }
    return $h;
}


function cwUnlock($h): void
{
    if (is_resource($h)) {
        @flock($h, LOCK_UN);
        @fclose($h);
    }
}

function cwAtomicWrite(string $path, string $data): bool
{
    if (is_link($path)) { return false; }
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) { return false; }
    $tmp = $path . '.tmp' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $data) === false) { @unlink($tmp); return false; }
    
    @chmod($tmp, 0600);
    if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
    @chmod($path, 0600);
    return true;
}

function cwIsUsersStore(string $path): bool
{
    return str_replace('\\', '/', $path) === CODEX_ROOT . '/Data/Users/users.json';
}

function cwUsersOpenUids(array $rows): array
{
    foreach ($rows as $name => $row) {
        if (!is_array($row) || !array_key_exists('uid', $row)) { continue; }
        $plain = cwUidOpen((string)$row['uid']);
        $rows[$name]['uid'] = $plain;
    }
    return $rows;
}

function cwUsersSealUids(array $rows): array
{
    foreach ($rows as $name => $row) {
        if (!is_array($row) || !array_key_exists('uid', $row)) { continue; }
        $uid = (string)$row['uid'];
        if ($uid === '' || str_starts_with($uid, CW_UID_MAGIC)) { continue; }
        try {
            $rows[$name]['uid'] = cwUidSeal($uid);
        } catch (Throwable $e) {
            $GLOBALS['cwUidError'] = $e->getMessage();
        }
    }
    return $rows;
}

function cwJsonNeedsAes(string $path): bool
{
    $p = '/' . ltrim(str_replace('\\', '/', $path), '/');
    foreach ([
        '/Data/Users/',
        '/Data/Watchlist/',
        '/Data/Reactions/',
        '/Data/Moderation/',
        '/Data/Comments/',
        '/Data/TranslationQueue/',
        '/Data/System/trusted-devices.json',
        '/Data/System/health.json',
        '/Data/Blocklist/',
        '/Data/Metrics/',
    ] as $dir) {
        if (strpos($p, $dir) !== false) { return true; }
    }
    return false;
}

function cwSaveJson(string $path, array $data): bool
{
    if (cwIsUsersStore($path)) { $data = cwUsersSealUids($data); }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (!is_string($json)) { return false; }

    if (cwJsonNeedsAes($path)) {
        try {
            $enc = cwAtRestJsonEncode($json, $path);
        } catch (Throwable $e) {
            $GLOBALS['cwJsonError'] = $e->getMessage();
            return false;
        }
        if ($enc === '') { return false; }
        $json = $enc;
    }

    $ok = cwJsonStoreWrite($path, $json);
    
    if ($ok) { @chmod($path, 0600); }
    return $ok;
}

function cwJsonTransaction(string $path, callable $fn): bool
{
    $lock = $path . '.lock';
    $h = @fopen($lock, 'c');
    if (!$h) { return false; }
    @chmod($lock, 0600);
    if (!flock($h, LOCK_EX)) { fclose($h); return false; }
    try {
        $raw  = cwJsonStoreRead($path);
        if ($raw !== '' && cwAtRestIsEncrypted($raw)) {
            $dec = cwAtRestDecode($raw, $path);
            if ($dec !== false) { $raw = $dec; }
        }
        $data = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($data)) { $data = []; }
        if (cwIsUsersStore($path)) { $data = cwUsersOpenUids($data); }
        $new = $fn($data);
        if ($new === false) { return false; }
        return cwSaveJson($path, $new);
    } finally {
        flock($h, LOCK_UN);
        fclose($h);
    }
}

function cwReadJson(string $path): array
{
    $raw = cwJsonStoreRead($path);
    if ($raw === '') { return []; }
    if (cwAtRestIsEncrypted($raw)) {
        $dec = cwAtRestDecode($raw, $path);
        if ($dec === false) { return []; }
        $raw = $dec;
    }
    $d = json_decode($raw, true);
    if (!is_array($d)) { return []; }
    return cwIsUsersStore($path) ? cwUsersOpenUids($d) : $d;
}

function cwReadJsonRaw(string $path): array
{
    $raw = cwJsonStoreRead($path);
    if ($raw === '') { return []; }
    if (cwAtRestIsEncrypted($raw)) { $raw = cwAtRestDecode($raw, $path); }
    $d = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($d) ? $d : [];
}

function cwPageExists(string $title): bool
{
    $driver = $GLOBALS['driver'] ?? null;
    if (is_object($driver) && method_exists($driver, 'readPage')) {
        return $driver->readPage($title) !== '';
    }
    return is_file(codexPagePath($title));
}

function cwPageTitles(): array
{
    $driver = $GLOBALS['driver'] ?? null;
    if (is_object($driver) && method_exists($driver, 'listPages')) {
        $out = [];
        foreach (($driver->listPages() ?: []) as $p) {
            if (isset($p['title'])) { $out[] = (string)$p['title']; }
        }
        return $out;
    }
    $out = [];
    foreach (glob(CODEX_ROOT . '/Data/Revisions/Wikiword/*.g') ?: [] as $f) {
        $out[] = str_replace('%2F', '/', basename($f, '.g'));
    }
    return $out;
}

function cwPageCount(): int
{
    $driver = $GLOBALS['driver'] ?? null;
    if (is_object($driver) && method_exists($driver, 'countPages')) {
        return (int)$driver->countPages();
    }
    return count(glob(CODEX_ROOT . '/Data/Revisions/Wikiword/*.g') ?: []);
}

function cwRevisionCount(): int
{
    $driver = $GLOBALS['driver'] ?? null;
    if (is_object($driver) && method_exists($driver, 'countRevisions')) {
        return (int)$driver->countRevisions();
    }
    return count(glob(CODEX_ROOT . '/Data/Revisions/history/*.g') ?: []);
}

function codexPagePath(string $title): string
{
    
    
    
    return CODEX_ROOT . '/Data/Revisions/Wikiword/' . str_replace(
        ['%', '/', '\\', '*', '?', '[', ']'],
        ['%25', '%2F', '%5C', '%2A', '%3F', '%5B', '%5D'],
        $title
    ) . '.g';
}

function cwSections(string $text): array
{
    $lines = preg_split('/\r\n|\r|\n/', $text);
    $heads = [];
    foreach ($lines as $i => $line) {
        if (preg_match('/^==\s*([^=\s][^=]*?)\s*==$/u', trim($line), $m)) {
            $heads[] = ['title' => trim($m[1]), 'line' => $i];
        }
    }

    $out = [];
    $count = count($heads);
    for ($k = 0; $k < $count; $k++) {
        $start = $heads[$k]['line'];
        $end   = ($k + 1 < $count) ? $heads[$k + 1]['line'] : count($lines);
        $out[$k + 1] = [
            'title' => $heads[$k]['title'],
            'start' => $start,
            'end'   => $end,
        ];
    }
    return $out;
}

function cwSectionText(string $text, int $n): string
{
    $secs = cwSections($text);
    if (!isset($secs[$n])) { return ''; }
    $lines = preg_split('/\r\n|\r|\n/', $text);
    return implode("\n", array_slice($lines, $secs[$n]['start'], $secs[$n]['end'] - $secs[$n]['start']));
}

function cwSectionReplace(string $full, int $n, string $replacement): string
{
    $secs = cwSections($full);
    if (!isset($secs[$n])) { return $full; }

    $lines = preg_split('/\r\n|\r|\n/', $full);
    $sec   = $secs[$n];

    $newLines = preg_split('/\r\n|\r|\n/', $replacement);
    $hasHead = false;
    foreach ($newLines as $nl) {
        if (preg_match('/^==\s*([^=\s][^=]*?)\s*==$/u', trim($nl))) { $hasHead = true; break; }
    }
    if (!$hasHead) {
        array_unshift($newLines, '== ' . $sec['title'] . ' ==');
    }

    $before = array_slice($lines, 0, $sec['start']);
    $after  = array_slice($lines, $sec['end']);

    return implode("\n", array_merge($before, $newLines, $after));
}

function cwAnnotateSections(string $html, string $page): string
{
    
    return $html;
}

function isLoggedIn(): bool
{
    return !empty($_SESSION['user']);
}

function requireLogin(?string $next = null): void
{
    if (isLoggedIn()) { return; }
    if ($next === null || $next === '') {
        $next = rawurldecode((string)($_SERVER['REQUEST_URI'] ?? '/'));
    }
    header('Location: ' . linkTo('login', ['next' => $next]), true, 302);
    exit;
}

function cwSafeRefererNext(string $fallback = '?r=home'): string
{
    $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
    if ($ref === '') { return $fallback; }
    $parts = parse_url($ref);
    if (!is_array($parts)) { return $fallback; }
    $host = (string)($parts['host'] ?? '');
    $self = (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($host !== '' && strcasecmp($host, $self) !== 0) { return $fallback; }
    $path = (string)($parts['path'] ?? '/');
    if ($path === '' || $path[0] !== '/') { return $fallback; }
    $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
    $frag  = isset($parts['fragment']) && $parts['fragment'] !== '' ? '#' . $parts['fragment'] : '';
    return $path . $query . $frag;
}

function cwMaskPaths(string $s): string
{
    // 先保护 http(s) URL，避免把 https://www.gnu.org 里的 /www 当成服务器路径脱敏。
    $urls = [];
    $s = preg_replace_callback('#https?://[^\s<>"\']+#u', static function (array $m) use (&$urls): string {
        $k = "\x00CWURL" . count($urls) . "\x00";
        $urls[$k] = $m[0];
        return $k;
    }, $s) ?? $s;
    $root = defined('CODEX_ROOT') ? rtrim(CODEX_ROOT, '/') : '';
    if ($root !== '') {
        $s = str_replace([$root . '/', $root], ['站点目录/', '站点目录'], $s);
    }
    $s = preg_replace(
        '#(?<![A-Za-z0-9_.:-])/(?:home|root|var|www|usr|opt|srv|tmp)(?:/[^\s<>"\'，。；：、）)]*)?#u',
        '站点目录', $s
    ) ?? $s;
    return strtr($s, $urls);
}

function h(?string $s): string
{
    return htmlspecialchars(cwMaskPaths((string)$s), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function expandTemplates(string $text, int $depth = 0): string
{
    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $GLOBALS['hooks']->run('BeforeTemplate', [&$text, $depth]);
    }

    if ($depth >= 3 || $text === '' || strpos($text, '{{') === false) {
        return $text;
    }

    $text = preg_replace_callback('/\{\{(\w+)\}\}/u', function ($m) {
        $key = strtoupper($m[1]);
        global $page;
        switch ($key) {
            case 'PAGENAME':       return (string)($page ?? '');
            case 'FULLPAGENAME':   return (string)($page ?? '');
            case 'BASEPAGENAME':   return namespaceBaseName((string)($page ?? ''));
            case 'SUBPAGENAME':    return namespaceSubName((string)($page ?? ''));
            case 'SITENAME':       return 'CodexWiki';
            case 'SERVER':         return (string)(siteBase() ?? '');
            case 'CURRENTYEAR':    return date('Y');
            case 'CURRENTMONTH':   return date('m');
            case 'CURRENTDAY':     return date('d');
            case 'CURRENTTIME':    return date('H:i');
            case 'CURRENTTIMESTAMP': return date('YmdHis');
            case 'NUMBEROFPAGES':  return (string)codexPageCount();
            case 'NUMBEROFEDITS':  return (string)codexRevisionCount();
            case '!':              return '|';
            default:               return $m[0];
        }
    }, $text);

    return preg_replace_callback('/\{\{(模板[：:]|:)([^\|\}]+)((?:\|[^\}]*)?)\}\}/u', function ($m) use ($depth) {
        $kind = $m[1];
        $name = trim($m[2]);
        $args = [];
        if (!empty($m[3])) {
            foreach (explode('|', ltrim($m[3], '|')) as $i => $v) {
                $args[$i + 1] = trim($v);
            }
        }
        $target = ($kind === ':' || $kind === '：') ? $name : '模板:' . $name;
        $file = codexPagePath($target);
        if (!is_file($file)) {
            $what = ($kind === ':' || $kind === '：') ? '词条' : '模板';
            return '<code class="cw-expr-error">' . $what . '不存在：' . h($name) . '</code>';
        }
        $body = cwPageDecode((string)@file_get_contents($file));
        if ($body === false) {
            return '<code class="cw-expr-error">读取失败：' . h($name) . '</code>';
        }
        $body = preg_replace_callback('/\{\{\{(\w+)\}\}\}/u', function ($p) use ($args) {
            $k = $p[1];
            return $args[$k] ?? '';
        }, $body);
        return expandTemplates($body, $depth + 1);
    }, $text);
}

function namespaceDefs(): array
{
    return [
        ''      => ['label' => t('ns_main', '（主）'), 'desc' => '普通词条'],
        '帮助'  => ['label' => '帮助',   'desc' => '用法说明与教程'],
        '模板'  => ['label' => '模板',   'desc' => '可被 {{模板:名称}} 调用的片段'],
        '用户'  => ['label' => '用户',   'desc' => '个人页与草稿'],
        '文件'  => ['label' => '文件',   'desc' => '上传文件的说明页'],
        '分类'  => ['label' => '分类',   'desc' => '分类聚合页'],
    ];
}

function pageNamespace(string $title): string
{
    if (preg_match('/^(帮助|模板|用户|文件|分类)\s*[：:]/u', $title, $m)) {
        return $m[1];
    }
    return '';
}

function namespaceBaseName(string $title): string
{
    return preg_replace('/^(帮助|模板|用户|文件|分类)\s*[：:]\s*/u', '', $title);
}

function namespaceSubName(string $title): string
{
    $base = namespaceBaseName($title);
    $pos = strrpos($base, '/');
    return $pos === false ? $base : substr($base, $pos + 1);
}

function pageParent(string $title): string
{
    $ns = pageNamespace($title);
    $base = namespaceBaseName($title);
    $pos = strrpos($base, '/');
    if ($pos === false) return '';
    $parent = substr($base, 0, $pos);
    return ($ns !== '' ? $ns . ':' : '') . $parent;
}

function latestRevOf(string $page): int
{
    global $driver;
    if (isset($driver) && method_exists($driver, 'revisionMeta')) {
        $meta = $driver->revisionMeta($page);
        if (!empty($meta)) { return (int)$meta[0]['rev']; }
    }
    $f = codexPagePath($page);
    return is_file($f) ? (int)filemtime($f) : 0;
}

function codexPageCount(): int
{
    static $n = null;
    if ($n === null) {
        $n = count(glob(CODEX_ROOT . '/Data/Revisions/Wikiword/*.g') ?: []);
    }
    return $n;
}

function codexRevisionCount(): int
{
    static $n = null;
    if ($n === null) {
        $n = count(glob(CODEX_ROOT . '/Data/Revisions/history/*.g') ?: []);
    }
    return $n;
}

function pageOutlinks(string $content): array
{
    preg_match_all('/\[\[([^\[\]\|]+)(?:\|[^\]]*)?\]\]/u', $content, $m);
    $links = [];
    foreach ($m[1] as $l) {
        $l = trim($l);
        if ($l === '' || str_starts_with($l, 'File:')) { continue; }
        $links[$l] = true;
    }
    return array_keys($links);
}

function relatedPages(string $page, string $content, int $limit = 5): array
{
    $mine = pageOutlinks($content);
    preg_match_all('/\[\[Category:([^\]\|]+)/u', $content, $cm);
    $myCats = array_map('trim', $cm[1]);

    $scores = [];
    foreach (glob(CODEX_ROOT . '/Data/Revisions/Wikiword/*.g') ?: [] as $file) {
        $title = basename($file, '.g');
        if ($title === $page) { continue; }
        $other = cwPageDecode((string)@file_get_contents($file));
        if ($other === false) { continue; }
        $links = pageOutlinks($other);
        preg_match_all('/\[\[Category:([^\]\|]+)/u', $other, $cm2);
        $cats = array_map('trim', $cm2[1]);

        $score = 0;
        if ($mine && $links) {
            $shared = count(array_intersect($mine, $links));
            $score += $shared * 3;
        }
        if ($myCats && $cats) {
            $score += count(array_intersect($myCats, $cats)) * 2;
        }
        if ($score > 0) { $scores[$title] = $score; }
    }
    arsort($scores);
    return array_slice($scores, 0, $limit, true);
}

function renderWikiText(string $text): string
{
    if ($text === '') return '<p class="mw-empty">此页面目前还没有内容。</p>';

    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $GLOBALS['hooks']->run('BeforeRender', [&$text]);
    }

    $GLOBALS['cwFlags'] = ['toc' => true, 'editsection' => true, 'hiddencat' => false];
    foreach ([
        '__NOTOC__'        => ['toc', false],
        '__FORCETOC__'     => ['toc', true],
        '__TOC__'          => ['toc', true],
        '__NOEDITSECTION__'=> ['editsection', false],
        '__HIDDENCAT__'    => ['hiddencat', true],
    ] as $flagWord => $pair) {
        if (strpos($text, $flagWord) !== false) {
            $GLOBALS['cwFlags'][$pair[0]] = $pair[1];
            $text = str_replace($flagWord, '', $text);
        }
    }
    $text = str_replace('__NOCACHE__', '', $text);

    if (preg_match('/\{\{DISPLAYTITLE:([^}]+)\}\}/u', $text, $m)) {
        $GLOBALS['cwDisplayTitle'] = trim($m[1]);
        $text = str_replace($m[0], '', $text);
    }

    $nowiki = [];
    $text = preg_replace_callback('/<nowiki>(.*?)<\/nowiki>/su', function ($m) use (&$nowiki) {
        $key = 'NOWIKITOKEN' . count($nowiki) . 'END';
        $nowiki[$key] = '<code>' . h($m[1]) . '</code>';
        return $key;
    }, $text);

    $text = expandTemplates($text);

    if (class_exists('ParserFunctions')) {
        $text = ParserFunctions::process($text);
    }

    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $GLOBALS['hooks']->run('RenderWikiText', [&$text]);
    }

    $signUser = (string)($_SESSION['user'] ?? '');
    if ($signUser !== '' && strpos($text, '~~~') !== false) {
        $sig = function (string $who, string $when) {
            return '[[用户:' . $who . '|' . $who . ']]（' . $when . '）';
        };
        $text = preg_replace_callback('/~~~~~/u', fn() => date('Y-m-d H:i'), $text);
        $text = preg_replace_callback('/~~~~/u', fn() => $sig($signUser, date('Y-m-d H:i')), $text);
        $text = preg_replace_callback('/~~~/u', fn() => $sig($signUser, ''), $text);
    }

    $text = hText($text);

    
    $text = preg_replace_callback(
        '/\[((?:https?|ftp):\/\/[^\s\[\]]{4,})\s+([^\[\]]{1,200})\]/u',
        function ($m) {
            $url = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
            if (!preg_match('#^(https?|ftp)://[^\s]+$#i', $url)) { return $m[0]; }
            return '<a class="cw-extlink" href="' . h($url) . '" target="_blank" '
                 . 'rel="noopener noreferrer nofollow">' . $m[2] . '</a>';
        },
        $text
    );

    $text = preg_replace_callback(
        '/\[\[File:([^\|\]]+)(?:\|([^\|\]]*))?(?:\|([^\]]*))?\]\]/u',
        function ($m) {
            $file = trim($m[1]);
            $align = trim($m[2] ?? '');
            
            $wArg = trim($m[3] ?? '');
            $wpx  = 320;
            if ($wArg !== '' && preg_match('/(\d{2,4})/', $wArg, $wm)) {
                $wpx = (int)$wm[1];
                $wpx = max(40, min(2000, $wpx));
            }
            $cls = 'mw-file';
            if ($align === '左' || $align === 'left')  $cls .= ' mw-file-left';
            if ($align === '右' || $align === 'right') $cls .= ' mw-file-right';
            
            
            $src = 'Data/Images/' . str_replace('%2F', '/', rawurlencode($file));
            $disk = CODEX_ROOT . '/Data/Images/' . $file;
            if (!is_file($disk)) {
                return '<figure class="' . $cls . ' mw-file-missing">'
                     . '<div class="mw-file-placeholder">图片未上传<br><small>' . h($file) . '</small></div>'
                     . '<figcaption>' . h($file) . '</figcaption></figure>';
            }
            $thumbDisk = CODEX_ROOT . '/Data/Images/thumb/' . $file;
            $thumbUrl = 'Data/Images/thumb/' . str_replace('%2F', '/', rawurlencode($file));
            $showStatic = is_file($thumbDisk) ? $thumbUrl : null;

            // 词条里只显示静态首帧缩略图；完整动画放在点击后的查看器里播放
            if ($wpx !== 320 && function_exists('cwImageThumb')) {
                $show = cwImageThumb($disk, $wpx) ?? $showStatic ?? $src;
            } else {
                $show = $showStatic
                    ?? (function_exists('cwImageThumb') ? (cwImageThumb($disk, 320) ?? $src) : $src);
            }
            return '<figure class="' . $cls . '"><a href="' . h($src) . '" class="mw-file-view" data-cw-image="' . h($src) . '" data-cw-file="' . h($file) . '" data-cw-size="' . (int)filesize($disk) . '" rel="noopener">'
                 . '<img src="' . h($show) . '" alt="' . h($file) . '" width="' . $wpx . '"'
                 . ' style="width:' . $wpx . 'px;height:auto;max-width:100%" loading="lazy" decoding="async"></a>'
                 . '<figcaption>' . h($file) . '</figcaption></figure>';
        },
        $text
    );

    $text = preg_replace_callback(
        '/\[\[([^\|\]]+)(?:\|([^\]]*))?\]\]/u',
        function ($m) {
            $target = trim($m[1]);
            $label  = trim($m[2] ?? '');
            if ($label === '') { $label = $target; }
            $exists = is_file(codexPagePath($target));
            if ($exists) {
                $url = linkTo('view', ['page' => $target]);
                return '<a href="' . h($url) . '">' . h($label) . '</a>';
            }
            $url = linkTo('edit', ['page' => $target]);
            return '<a class="mw-link-red" href="' . h($url) . '" title="词条尚未创建，点击开始编辑">' . h($label) . '</a>';
        },
        $text
    );

    // hText() 会把单引号转成 &#039;，先还原，否则 '''粗体''' 永远匹配不到。
    $text = str_replace(['&#039;', '&#39;'], "'", $text);
    $text = preg_replace("/'''(.*?)'''/su", '<strong>$1</strong>', $text);
    $text = preg_replace("/''(.*?)''/su", '<em>$1</em>', $text);
    // 兼容词条里直接写的 Markdown 粗体；不匹配以 ** + 空格开头的列表标记。
    $text = preg_replace('/\*\*(?!\s)([^\n*]+?)\*\*/u', '<strong>$1</strong>', $text);

    $lines = preg_split('/\r\n|\r|\n/', $text);
    $html = [];
    $listStack = [];
    $inTable = false;
    $tableRow = [];
    $tableRowOpen = false;
    $tableHead = false;

    $closeLists = function () use (&$html, &$listStack) {
        while ($listStack) {
            $t = array_pop($listStack);
            $html[] = '</li></' . $t . '>';
        }
    };

    foreach ($lines as $line) {
        $trim = trim($line);

        if (str_starts_with($trim, '{|')) {
            $closeLists();
            $cls = 'mw-table';
            if (preg_match('/class="([^"]*)"/', $trim, $cm)) { $cls .= ' ' . $cm[1]; }
            $html[] = '<table class="' . h($cls) . '"><tbody>';
            $inTable = true;
            $tableRow = [];
            $tableRowOpen = false;
            $tableHead = false;
            continue;
        }
        if ($inTable && str_starts_with($trim, '|}')) {
            if ($tableRowOpen) { $html[] = '</tr>'; $tableRowOpen = false; }
            $html[] = '</tbody></table>';
            $inTable = false;
            continue;
        }
        if ($inTable) {
            if (str_starts_with($trim, '|-')) {
                if ($tableRowOpen) { $html[] = '</tr>'; }
                $html[] = '<tr>';
                $tableRowOpen = true;
                $tableRow = [];
                continue;
            }
            if (str_starts_with($trim, '!')) {
                $cells = preg_split('/\s*!!\s*/u', ltrim($trim, '!'));
                if ($tableRowOpen) { $html[] = '</tr>'; }
                $html[] = '<tr>';
                foreach ($cells as $c) { $html[] = '<th>' . trim($c) . '</th>'; }
                $html[] = '</tr>';
                $tableRowOpen = false;
                continue;
            }
            if (str_starts_with($trim, '|')) {
                if (!$tableRowOpen) { $html[] = '<tr>'; $tableRowOpen = true; }
                $cells = preg_split('/\s*\|\|\s*/u', ltrim($trim, '|'));
                foreach ($cells as $c) { $html[] = '<td>' . trim($c) . '</td>'; }
                continue;
            }
            if ($trim === '') { continue; }
            if (!$tableRowOpen) { $html[] = '<tr>'; $tableRowOpen = true; }
            $html[] = '<td>' . $trim . '</td>';
            continue;
        }

        if (preg_match('/^(={2,6})\s*(.+?)\s*\1$/u', $trim, $m)) {
            $closeLists();
            $level = strlen($m[1]);
            $id = 'sec-' . preg_replace('/\s+/u', '_', $m[2]);
            
            $html[] = '<div class="mw-heading"><h' . $level . ' id="' . h($id) . '">' . $m[2] . '</h' . $level . '></div>';
            continue;
        }

        if (preg_match('/^([*#]+)\s+(.+)$/u', $trim, $m)) {
            $markers = $m[1];
            $depth = strlen($markers);
            $type = $markers[$depth - 1] === '#' ? 'ol' : 'ul';

            $cur = count($listStack);
            if ($depth > $cur) {

                while ($cur < $depth) {
                    $html[] = '<' . $type . '>';
                    $listStack[] = $type;
                    $cur++;
                }
            } else {

                while (count($listStack) > $depth) {
                    $html[] = '</li></' . array_pop($listStack) . '>';
                }

                if ($listStack && $listStack[count($listStack) - 1] !== $type) {
                    $html[] = '</li></' . array_pop($listStack) . '>';
                    $html[] = '<' . $type . '>';
                    $listStack[] = $type;
                } else {
                    $html[] = '</li>';
                }
            }
            $html[] = '<li>' . $m[2];
            continue;
        }

        if ($listStack) {
            while ($listStack) {
                $html[] = '</li></' . array_pop($listStack) . '>';
            }
        }

        $closeLists();

        if ($trim === '') continue;
        $html[] = '<p>' . $line . '</p>';
    }

    $closeLists();
    if ($inTable) {
        if ($tableRowOpen) { $html[] = '</tr>'; }
        $html[] = '</tbody></table>';
    }

    $out = implode("\n", $html);
    if ($nowiki) {
        $out = strtr($out, $nowiki);
    }

    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $GLOBALS['hooks']->run('RenderHtml', [&$out]);
        $GLOBALS['hooks']->run('ParserAfterParse', [$title ?? '', &$out]);
    }

    if (class_exists('ParserFunctions')) {
        $out = preg_replace('/<p>(CWHKTOKEN\d+X)<\/p>/u', '$1', $out);
        $out = ParserFunctions::restore($out);
    }

    $out = allowSafeHtml($out);
    $out = cwFinalSanitize($out);

    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $GLOBALS['hooks']->run('AfterRender', [&$out]);
    }
    return $out;
}

function buildTOC(string $text): string
{
    $lines = preg_split('/\r\n|\r|\n/', $text);
    $items = [];
    foreach ($lines as $line) {
        if (preg_match('/^(={2,6})\s*(.+?)\s*\1$/u', trim($line), $m)) {
            $items[] = [
                'level' => strlen($m[1]),
                'title' => $m[2],
                'id'    => 'sec-' . preg_replace('/\s+/u', '_', $m[2]),
            ];
        }
    }
    if (count($items) < 2) return '';
    $__toc = t('toc', 'Contents');
    $out = '<nav class="mw-toc" aria-label="' . h($__toc) . '"><div class="mw-toc-title">' . h($__toc) . '</div><ul>';
    foreach ($items as $it) {
        $pad = ($it['level'] - 2) * 16;
        $out .= '<li style="padding-left:' . $pad . 'px"><a href="#' . h($it['id']) . '">' . h($it['title']) . '</a></li>';
    }
    $out .= '</ul></nav>';
    return $out;
}

function pageStats(string $text): string
{
    $chars = mb_strlen(preg_replace('/\s+/u', '', $text));
    $words = preg_match_all('/[\x{4e00}-\x{9fa5}]|[\w\']+/u', $text);
    return sprintf(t('page_stats', '%d characters · %d entries'), $chars, (int)$words);
}

function fmtTime(int $ts): string
{
    $fmt = $GLOBALS['prefs']['datefmt'] ?? 'cn';
    if ($fmt === 'ymd') {
        return date('Y-m-d H:i', $ts);
    }
    return date('Y年n月j日 (H:i)', $ts);
}

function specialPageMap(): array
{

    return [
        'version' => 'Version',      'assets' => 'Assets',        'extguide' => 'ExtensionGuide',
        'special' => 'SpecialPages', 'allpages' => 'AllPages',    'recent' => 'RecentChanges',
        'random' => 'Random',        'search' => 'Search',        'category' => 'Categories',
        'files' => 'FileList',       'logs' => 'Log',             'status' => 'Statistics',
        'health' => 'Health',        'export' => 'Export',        'sitemap' => 'Sitemap',
        'import' => 'Import',
        'apidoc' => 'ApiHelp',       'move' => 'MovePage',
        'history' => 'History',      'info' => 'PageInfo',        'diff' => 'Diff',
        'upload' => 'Upload',        'reindex' => 'Reindex',      'settings' => 'Preferences',
        'login' => 'UserLogin',      'register' => 'CreateAccount', 'user' => 'UserPage',
        'links' => 'WhatLinksHere',  'edit' => 'Edit',
        'protect' => 'Protect',      'contributions' => 'Contributions',
        'templates' => 'Templates',
        'groups' => 'UserGroups',
        'watchlist' => 'Watchlist',
        'namespaces' => 'Namespaces',  'config' => 'SiteConfig',
          
         'newpages' => 'NewPages', 
         
         
         
    ];
}

function specialPageLabels(): array
{
    return [
        'version' => t('version', '版本信息'),     'assets' => t('assets', '站点素材'),      'extguide' => t('extguide', '扩展指南'),
        'special' => t('special', '特殊页面'),     'allpages' => t('allpages', '所有页面'),    'recent' => t('recent', '近期变更'),
        'random' => t('random', '随机页面'),      'search' => t('search', '搜索'),          'category' => t('category_index', '分类索引'),
        'files' => t('files', '文件列表'),       'logs' => t('logs', '日志'),            'status' => t('status', '系统状态'),
        'health' => t('health', '系统健康'),      'export' => t('export', '导出词条'),      'sitemap' => t('sitemap', '站点地图'),
        'import' => t('import_entries', '导入词条'),
        'apidoc' => t('apidoc', 'API 接口'),      'move' => t('move', '移动页面'),
        'history' => t('history', '修订历史'),     'info' => t('pageinfo', '页面信息'),        'diff' => t('diff', '版本对比'),
        'upload' => t('upload', '上传文件'),      'reindex' => t('reindex', '重建索引'),     'settings' => t('settings', '参数设置'),   'account' => t('account_title', '账号安全'),
        'login' => t('login', '登录'),           'register' => t('register', '注册'),        'user' => t('username', '用户名'),
        'links' => t('what_links_here', '链入页面'),       'protect' => t('protect_page', '保护'),         'contributions' => t('contributions', '用户贡献'),
        'templates' => t('templates', '模板列表'),   'groups' => t('groups', '用户组'),        'watchlist' => t('watchlist', '监视列表'),     'namespaces' => t('namespaces', '命名空间'),  'config' => t('config', '站点配置'),
        'newpages' => t('newpages', '新页面'),
        'edit' => t('edit', '编辑'),
    ];
}

function specialRouteMap(): array
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (specialPageMap() as $route => $name) {
            $map[strtolower($name)] = $route;
        }
    }
    return $map;
}



function cwHook(string $name, array $args = []): void
{
    if (!isset($GLOBALS['hooks']) || !($GLOBALS['hooks'] instanceof HookManager)) { return; }
    try {
        $GLOBALS['hooks']->run($name, $args);
    } catch (Throwable $e) {
        if (function_exists('codexLog')) {
            codexLog('system', '钩子异常', $name . '：' . $e->getMessage());
        }
    }
}

function cwPageLatestAuthor(string $page): string
{
    if (!isset($GLOBALS['driver']) || !is_object($GLOBALS['driver'])) { return ''; }
    foreach ($GLOBALS['driver']->listPages() as $lp) {
        if ((string)($lp['title'] ?? '') === $page) {
            $author = trim((string)($lp['author'] ?? ''));
            if ($author !== '') { return $author; }
            break;
        }
    }
    foreach ($GLOBALS['driver']->revisionMeta($page) as $rev) {
        $author = trim((string)($rev['author'] ?? ''));
        if ($author !== '') { return $author; }
    }
    return function_exists('cwPageExists') && cwPageExists($page) ? t('anonymous', '匿名') : '';
}


function linkTo(string $route, array $params = []): string
{
    $map = specialPageMap();
    if (isset($map[$route])) {
        $q = array_merge(['title' => 'Special:' . $map[$route]], $params);

        return '?' . str_replace('%3A', ':', http_build_query($q));
    }
    $q = array_merge(['r' => $route], $params);
    return '?' . http_build_query($q);
}


function cwGdRelease(&$image): void
{
    $image = null;
}

function cwTmpDir(): string
{
    static $cache = null;
    if ($cache !== null) { return $cache; }
    $cands = [];
    if (defined('CODEX_ROOT')) { $cands[] = CODEX_ROOT . '/Data/Cache/tmp'; }
    $env = (string)getenv('TMPDIR');
    if ($env !== '') { $cands[] = rtrim($env, '/'); }
    $gt = rtrim((string)@sys_get_temp_dir(), '/');
    if ($gt !== '') { $cands[] = $gt; }
    $home = (string)getenv('HOME');
    if ($home !== '') { $cands[] = $home . '/.tmp'; }
    foreach ($cands as $c) {
        if ($c === '') { continue; }
        if (!is_dir($c)) { @mkdir($c, 0700, true); }
        if (is_dir($c) && @is_writable($c)) { return $cache = rtrim($c, '/'); }
    }
    return $cache = rtrim((string)@sys_get_temp_dir(), '/');
}

function cwTrimLogFile(string $file, int $max = 2097152, int $keep = 1048576): void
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
    @file_put_contents($file, '', LOCK_EX);
    @file_put_contents($file, $tail, FILE_APPEND | LOCK_EX);
}

function cwImageMetaRead(string $file): array
{
    if (!is_file($file)) { return []; }
    $raw = (string)@file_get_contents($file);
    if ($raw === '') { return []; }
    if (function_exists('cwAtRestIsEncrypted') && cwAtRestIsEncrypted($raw)) {
        $raw = function_exists('cwAtRestDecode') ? cwAtRestDecode($raw) : '';
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function cwImageMetaWrite(string $file, array $data): bool
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if (!is_string($json)) { return false; }
    if (function_exists('cwAtRestJsonEncode')) {
        $json = cwAtRestJsonEncode($json, $file);
    }
    return @file_put_contents($file, $json, LOCK_EX) !== false;
}

function codexLog(string $channel, string $action, string $detail = ''): void
{
    if (isset($GLOBALS['hooks']) && $GLOBALS['hooks'] instanceof HookManager) {
        $GLOBALS['hooks']->run('BeforeLog', [&$channel, &$action, &$detail]);
    }
    $dir = CODEX_ROOT . '/Data/Logs/' . $channel;
    if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
    $line = json_encode([
        't'      => time(),
        'user'   => (string)($_SESSION['user'] ?? ''),
        'ip'     => function_exists('cwClientIp') ? cwClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? ''),
        'action' => $action,
        'detail' => $detail,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (function_exists('cwAtRestEncode')) {
        $sealed = cwAtRestEncode($line);
        if ($sealed !== '') { $line = 'CWLOG1:' . $sealed; }
    }
    $file = $dir . '/' . date('Y-m') . '.log';
    cwTrimLogFile($file);
    @file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
    @chmod($file, 0600);
}

function t(string $key, string $default = ''): string
{
    $v = $GLOBALS['lang'][$key] ?? null;
    if ($v !== null && $v !== '') { return (string)$v; }
    return $default !== '' ? $default : $key;
}

function diffLines(string $a, string $b): array
{
    $x = preg_split('/\r\n|\r|\n/', $a);
    $y = preg_split('/\r\n|\r|\n/', $b);
    $n = count($x);
    $m = count($y);

    if ($n > 2000 || $m > 2000) {
        $out = [];
        $max = max($n, $m);
        for ($i = 0; $i < $max; $i++) {
            $la = $x[$i] ?? null;
            $lb = $y[$i] ?? null;
            if ($la === $lb) { $out[] = ['ctx', (string)$la]; }
            else {
                if ($la !== null) { $out[] = ['del', $la]; }
                if ($lb !== null) { $out[] = ['add', $lb]; }
            }
        }
        return $out;
    }

    $dp = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
    for ($i = $n - 1; $i >= 0; $i--) {
        for ($j = $m - 1; $j >= 0; $j--) {
            $dp[$i][$j] = ($x[$i] === $y[$j])
                ? $dp[$i + 1][$j + 1] + 1
                : max($dp[$i + 1][$j], $dp[$i][$j + 1]);
        }
    }
    $out = [];
    $i = 0; $j = 0;
    while ($i < $n && $j < $m) {
        if ($x[$i] === $y[$j]) {
            $out[] = ['ctx', $x[$i]]; $i++; $j++;
        } elseif ($dp[$i + 1][$j] >= $dp[$i][$j + 1]) {
            $out[] = ['del', $x[$i]]; $i++;
        } else {
            $out[] = ['add', $y[$j]]; $j++;
        }
    }
    while ($i < $n) { $out[] = ['del', $x[$i]]; $i++; }
    while ($j < $m) { $out[] = ['add', $y[$j]]; $j++; }
    return $out;
}

function siteBase(): string
{
    $cfgUrl = rtrim((string)($GLOBALS['cfg']['site_url'] ?? ''), '/');
    $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
              || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '');
    $host = preg_replace('/[^A-Za-z0-9\.\-:\[\]]/', '', $host) ?: 'localhost';
    if ($cfgUrl !== '') {
        $cfgHost = (string)parse_url($cfgUrl, PHP_URL_HOST);
        $cfgLoop = (bool)preg_match('/^(127\.0\.0\.1|localhost|::1)$/i', $cfgHost);
        // 配置里若是本地地址，不能把它当成公网 canonical；跟随当前请求域名。
        if (!$cfgLoop) { return $cfgUrl; }
    }
    return $scheme . '://' . $host;
}

function csrfToken(): string
{
    
    if (empty($_SESSION['csrf']) || !preg_match('/^[0-9a-f]{32,}$/', (string)$_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['csrf'];
}

function csrfField(): string
{
    return '<input type="hidden" name="_csrf" value="' . h(csrfToken()) . '">';
}

function csrfCheck(): bool
{
    $t = (string)($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $stored = (string)($_SESSION['csrf'] ?? '');
    
    return $t !== '' && preg_match('/^[0-9a-f]{32,}$/', $stored) === 1
        && hash_equals($stored, $t);
}



function cwIcon(string $name, string $cls = '', string $attr = ''): string
{
    static $cache = [];
    $name = preg_replace('/[^A-Za-z0-9_-]/', '', $name);
    if ($name === '') return '';
    if (!array_key_exists($name, $cache)) {
        $p = CODEX_ROOT . '/resources/icons/' . $name . '.svg';
        $cache[$name] = is_file($p) ? (string)@file_get_contents($p) : '';
    }
    $s = $cache[$name];
    if ($s === '') return '';
    $s = preg_replace('/<\?xml[^>]*>/', '', $s);
    $s = preg_replace('/<svg /', '<svg class="cw-ic ' . h($cls) . '" fill="currentColor" ' . $attr . ' ', $s, 1);
    return $s;
}

function cwArticleTabs(string $page, bool $isHome = false): string
{
    $route = $isHome ? 'home' : 'view';
    $active = $isHome ? t('home', '首页') : t('view_entry', '词条');
    $out = '<div class="mw-page-tabs">';
    $out .= '<a class="mw-page-tab is-active" href="' . h(linkTo($route, $isHome ? [] : ['page' => $page])) . '">' . h($active) . '</a>';
    $translation = function_exists('cwPageLatestTranslationInfo') ? cwPageLatestTranslationInfo($page) : ['lang' => '', 'authors' => []];
    $authors = (array)($translation['authors'] ?? []);
    $author = $authors !== [] ? (string)$authors[0] : (function_exists('cwPageLatestAuthor') ? cwPageLatestAuthor($page) : '');
    if ($author !== '') {
        if ($authors !== []) {
            $lang = (string)($translation['lang'] ?? '');
            $langLabel = $lang !== '' && function_exists('cwTranslationLangLabel') ? cwTranslationLangLabel($lang) : $lang;
            $label = t('translation_author', '翻译作者') . '：' . implode('、', $authors)
                . ($langLabel !== '' ? '（' . $langLabel . '）' : '');
        } else {
            $label = t('author', '作者');
        }
        $out .= '<a class="mw-page-tab" href="' . h(linkTo('contributions', ['user' => $author])) . '">' . h($label) . '</a>';
    }
    $canEdit = function_exists('canEditTitle') ? canEditTitle($page) : false;
    $lvl = function_exists('protectLevelOf') ? protectLevelOf($page) : '';
    if (!isLoggedIn()) {
        $out .= '<a class="mw-page-tab" href="' . h(linkTo('login', ['next' => linkTo('edit', ['page' => $page])])) . '">' . h(t('login_to_edit', '登录后编辑')) . '</a>';
    } elseif ($canEdit) {
        if (can('edit')) {
            $out .= '<a class="mw-page-tab" href="' . h(linkTo('editloading', ['page' => $page])) . '">' . h(t('edit', '编辑')) . '</a>';
        }
    } else {
        $out .= '<a class="mw-page-tab" href="' . h(linkTo('edit', ['page' => $page])) . '" title="' . h(function_exists('protectLevelLabel') ? protectLevelLabel($lvl) : $lvl) . '">' . h(t('view_view_source', '查看源代码')) . '</a>';
        $out .= '<span class="mw-page-tab mw-lock-hint">' . h(t('view_protected', '已保护')) . ' · ' . h($lvl === 'full' ? t('view_admin_only', '仅管理员可编辑') : t('view_login_only', '仅登录用户可编辑')) . '</span>';
    }
    $out .= '<a class="mw-page-tab" href="' . h(linkTo('history', ['page' => $page])) . '">' . h(t('history', '历史')) . '</a>';
    if (isLoggedIn()) {
        $out .= '<form method="post" action="' . h(linkTo('watch')) . '" style="display:inline;margin:0;">' . csrfField()
              . '<input type="hidden" name="page" value="' . h($page) . '">'
              . '<button type="submit" class="mw-page-tab' . (isWatched((string)$_SESSION['user'], $page) ? ' is-active' : '') . '" style="cursor:pointer;border:0;background:none;font-family:inherit;">'
              . h(isWatched((string)$_SESSION['user'], $page) ? t('view_watched', '已监视') : t('view_watch', '监视')) . '</button></form>';
    }
    $out .= '<span class="mw-page-tabs-spacer"></span>';
    if (can('upload')) {
        $out .= '<a class="mw-page-tab" href="' . h(linkTo('upload')) . '">' . h(t('upload', '上传文件')) . '</a>';
    }
    $out .= '<a class="mw-page-tab" href="' . h(linkTo('special')) . '">' . h(t('special', '特殊页面')) . '</a></div>';
    return $out;
}
