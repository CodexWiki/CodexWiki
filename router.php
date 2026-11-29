<?php
declare(strict_types=1);

@ini_set('expose_php', '0');
@header_remove('X-Powered-By');
$__cfgFile = __DIR__ . '/CodexWikiSettings.php';
$__cfg = is_file($__cfgFile) ? require $__cfgFile : [];
$__trusted = (array)($__cfg['trusted_proxies'] ?? ['127.0.0.1', '::1']);
$__httpsNow = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
        && in_array((string)($_SERVER['REMOTE_ADDR'] ?? ''), $__trusted, true));
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: geolocation=(), camera=(), microphone=(), payment=(), usb=(), browsing-topics=(), display-capture=(), clipboard-read=(), clipboard-write=(), accelerometer=(), gyroscope=(), magnetometer=()');
header('Cross-Origin-Opener-Policy: same-origin');
header('Cross-Origin-Resource-Policy: same-origin');
header('Origin-Agent-Cluster: ?1');
header('X-Permitted-Cross-Domain-Policies: none');
header('X-DNS-Prefetch-Control: off');
header('X-Download-Options: noopen');
header('X-XSS-Protection: 0');
header('X-Robots-Tag: noindex, nofollow, noarchive');
if ($__httpsNow) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}




$cwKemTmp = __DIR__ . '/Data/Cache/tmp';
if (!is_dir($cwKemTmp)) { @mkdir($cwKemTmp, 0700, true); }
if (!is_dir($cwKemTmp) || !is_writable($cwKemTmp)) {
    $cwKemTmp = rtrim((string)@sys_get_temp_dir(), '/');
    if ($cwKemTmp === '') { $cwKemTmp = rtrim((string)@getenv('TMPDIR'), '/'); }
    if ($cwKemTmp === '') { $cwKemTmp = __DIR__ . '/Data/Cache'; }
}
$cwKemSock = $cwKemTmp . '/cw_kem.sock';


$cwKemAlive = false;
if (file_exists($cwKemSock)) {
    $cwProbe = @stream_socket_client('unix://' . $cwKemSock, $cwPErr, $cwPStr, 0.2);
    if ($cwProbe !== false) {
        $cwKemAlive = true;
        @fclose($cwProbe);
    } else {
        @unlink($cwKemSock);
    }
}
if (!$cwKemAlive) {
    $stamp = __DIR__ . '/Data/Cache/kem_spawn.t';
    if (is_file($stamp) && time() - (int)@file_get_contents($stamp) < 10) {
        
    } else {
        @file_put_contents($stamp, (string)time(), LOCK_EX);
        $py  = __DIR__ . '/tools/pqc/kem_server.py';
        if (is_file($py)) {
            $log = $cwKemTmp . '/kem_server.log';
            
            
            $launcher = 'import os,sys; os.closerange(3,256); os.execv(sys.executable,[sys.executable,sys.argv[1]])';
            @exec('CW_KEM_SOCK=' . escapeshellarg($cwKemSock)
                . ' setsid nohup python3 -c ' . escapeshellarg($launcher) . ' ' . escapeshellarg($py)
                . ' > ' . escapeshellarg($log) . ' 2>&1 &');
        }
    }
}

header('X-Content-Type-Options: nosniff');

$path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = rawurldecode($path);
if (preg_match('/[\x00-\x1F\x7F]/', $path)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo '400 Bad Request';
    return true;
}
$path = preg_replace('#/+#', '/', $path) ?? $path;

$__method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($__method, ['GET', 'HEAD', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    header('Content-Type: text/plain; charset=utf-8');
    echo '405 Method Not Allowed';
    return true;
}

if (strpos($path, '..') !== false) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo '400 Bad Request';
    return true;
}


if (preg_match('#\.(bak|backup|old|orig|rej|swp|swo|sql|sqlite|sqlite3|db|log|env|ini|conf|yml|yaml|sh|bash|py|pl|zip|tar|gz|tgz|bz2|xz|7z|rar|pem|key|crt|csr|p12|pfx|dist)$#i', $path)
    || preg_match('#/(\.git|\.svn|\.hg|\.idea|\.vscode|node_modules)(/|$)#i', $path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 Not Found';
    return true;
}

$cwBase = basename($path);
if (preg_match('#^/(?:commond/)?update\.php$#i', $path)) {
    http_response_code(404);
    return true;
}
if (preg_match('#\.php$#i', $path)) {
    if (strcasecmp($cwBase, 'install.php') === 0 && is_file(__DIR__ . '/CodexWikiSettings.php')) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo '404 Not Found';
        return true;
    }
    if (!in_array($cwBase, ['index.php', 'install.php', 'api.php'], true)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo '404 Not Found';
        return true;
    }
}

if ($path === '/api.php') {
    require __DIR__ . '/api.php';
    return true;
}

if (preg_match('#^/(wiki|w|api|load|thumb|img_auth|redirect|opensearch_desc|profileinfo|tracks|xmlrpc)(/|\.php|$)#i', $path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 Not Found';
    return true;
}


if (preg_match('#^/Data(/|$)#i', $path) && !preg_match('#^/Data/Images/#i', $path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 Not Found';
    return true;
}

// HTTP 一律跳 HTTPS，静态资源也不漏；只信任已配置的反向代理。
if (!empty($__cfg['force_https'])) {
    $__clientHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
            && in_array((string)($_SERVER['REMOTE_ADDR'] ?? ''), $__trusted, true));
    if (!$__clientHttps) {
            $__target = trim((string)($__cfg['site_url'] ?? ''));
            if ($__target === '') { $__target = 'https://' . (string)($_SERVER['HTTP_HOST'] ?? 'localhost'); }
            $__parts = parse_url($__target);
            $__host = (string)($__parts['host'] ?? 'localhost');
            $__port = strtolower((string)($__parts['scheme'] ?? '')) === 'https' ? (int)($__parts['port'] ?? 0) : 0;
            if (!preg_match('/^[A-Za-z0-9._-]+$/', $__host)) { $__host = 'localhost'; $__port = 0; }
            $__uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
            if ($__uri === '' || $__uri[0] !== '/' || strpos($__uri, "\r") !== false || strpos($__uri, "\n") !== false) { $__uri = '/'; }
            $__url = 'https://' . $__host . ($__port > 0 ? ':' . $__port : '') . $__uri;
            $__code = in_array(($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['GET', 'HEAD'], true) ? 301 : 308;
            header('Location: ' . $__url, true, $__code);
            return true;
    }
}

$isAsset = (
    preg_match('#^/(resources|Skins)/.+\.(svg|png|jpg|jpeg|gif|webp|ico|bmp|woff2?|ttf|otf|eot|css|js|json|map|html|htm|txt)$#i', $path) === 1
    || preg_match('#^/Data/Images/.+\.(png|jpg|jpeg|gif|webp)$#i', $path) === 1
    || preg_match('#^/Data/Images/(thumb/)?[^/]+\\.(png|jpg|jpeg|gif|webp)$#iu', $path) === 1
);

$file = __DIR__ . $path;

if ($isAsset) {
    if (is_file($file)) {
        $hasVer = (bool)preg_match('/\?v=\d+/', $_SERVER['REQUEST_URI'] ?? '');
        $ttl = $hasVer ? 31536000 : 86400;
        $isText = (bool)preg_match('/\.(svg|css|js|json|html|htm|txt)$/i', $path);
        $useGzip = $isText && function_exists('gzencode')
            && preg_match('/\bgzip\b/i', (string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '')) === 1;
        $etag = '"' . md5($file . filemtime($file) . filesize($file) . ($useGzip ? '-gz' : '-plain')) . '"';
        header('ETag: ' . $etag);
        header('Vary: Accept-Encoding');
        header('Cache-Control: public, max-age=' . $ttl . ($hasVer ? ', immutable' : ''));
        header('Expires: ' . gmdate('D, d M Y H:i:s', time() + $ttl) . ' GMT');
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);
            return true;
        }
        
        
        if (preg_match('#^/Data/Images/#i', $path)) {
            $__ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
            $__map = ['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg',
                      'gif'=>'image/gif','webp'=>'image/webp'];
            $mime = $__map[$__ext] ?? 'application/octet-stream';
        } else {
            $__ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
            $__map = [
                'css'  => 'text/css; charset=utf-8',
                'js'   => 'application/javascript; charset=utf-8',
                'svg'  => 'image/svg+xml',
                'json' => 'application/json; charset=utf-8',
                'map'  => 'application/json; charset=utf-8',
                'html' => 'text/html; charset=utf-8',
                'htm'  => 'text/html; charset=utf-8',
                'txt'  => 'text/plain; charset=utf-8',
            ];
            $mime = $__map[$__ext] ?? (function_exists('mime_content_type') ? (mime_content_type($file) ?: 'application/octet-stream') : 'application/octet-stream');
        }
        header('Content-Type: ' . $mime);
        if ($useGzip) {
            $body = gzencode((string)file_get_contents($file), 6);
            header('Content-Encoding: gzip');
            header('Content-Length: ' . strlen($body));
            echo $body;
        } else {
            header('Content-Length: ' . filesize($file));
            readfile($file);
        }
        return true;
    }
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 Not Found';
    return true;
}

if (preg_match('#^/(File|Code|Driver|Hook|Lang|Ext|docs|tools|bin)(/|$)#i', $path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 Not Found';
    return true;
}


if ($path === '/install.php' && is_file($file)) {
    return false;
}



if (preg_match('#^/(composer\.(json|lock)|package(-lock)?\.json|\.git|\.env|.*\.(md|markdown|lock|log|dist|bak|sql|ini|yml|yaml|sh|tar|gz|zip))$#i', $path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 Not Found';
    return true;
}

if ($path === '/robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo "User-agent: *\nDisallow: /\n";
    return true;
}

if ($path === '/' || $path === '/index.php') {
    require __DIR__ . '/index.php';
    return true;
}

// 未命中的真实文件和未知路径一律 404，不能再回落首页伪装成 200。
http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo '404 Not Found';
return true;
