<?php
declare(strict_types=1);

global $cfg;

$cwPdfRl = cwRateLimit('pdf|' . (function_exists('cwClientIp') ? cwClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '')), 8, 60);
if (empty($cwPdfRl['ok'])) {
    http_response_code(429);
    header('Retry-After: ' . (int)($cwPdfRl['retry'] ?? 30));
    exit('PDF 请求过于频繁，请稍后再试');
}

$serverPdf = isset($_GET['server']) && (string)$_GET['server'] === '1';
if (array_key_exists('post', $_GET)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not found');
}
$postId = '';
$postId = preg_replace('/[^a-f0-9]/', '', strtolower((string)($_GET['post'] ?? '')));
$pageTitleRaw = trim((string)($_GET['page'] ?? ''));
if ($pageTitleRaw === '') { $pageTitleRaw = '首页'; }

$title = $pageTitleRaw;
$body = '';
$commentsHtml = '';
$commentTotal = 0;

if ($postId !== '' && strlen($postId) === 12) {
    require_once CODEX_ROOT . '/Code/community.php';
    $post = cwCommunityReadFile(cwCommunityPostFile($postId));
    if (empty($post['id'])) {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>PDF</title><p>帖子不存在。</p>';
        exit;
    }
    $title = (string)($post['title'] ?? '社区帖子');
    $body = (string)($post['body'] ?? '');
    $rootPage = cwCommunityCommentsRootPage($postId, 0, 10);
    $commentTotal = (int)($rootPage['total'] ?? 0);
    $list = (array)($rootPage['comments'] ?? []);
    $byParent = [];
    foreach ($list as $c) { $byParent[(int)($c['parent'] ?? 0)][] = $c; }
    foreach ($byParent as &$group) {
        usort($group, static fn($a, $b) => (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
    }
    unset($group);

    $renderComments = function (int $parent, int $depth) use (&$renderComments, $byParent): string {
        if ($depth > 6 || empty($byParent[$parent])) { return ''; }
        $html = '<ul class="cw-pdf-comments' . ($depth > 0 ? ' is-nested' : '') . '">';
        foreach ($byParent[$parent] as $c) {
            $likes = is_array($c['likes'] ?? null) ? count($c['likes']) : 0;
            $html .= '<li class="cw-pdf-comment">'
                   . '<div class="cw-pdf-comment-head"><strong>' . h((string)($c['author'] ?? '匿名')) . '</strong>'
                   . ' <span>' . h(date('Y-m-d H:i', (int)($c['time'] ?? 0))) . '</span>'
                   . ($likes > 0 ? ' <span>· 赞 ' . $likes . '</span>' : '')
                   . '</div><div class="cw-pdf-comment-text">' . nl2br(h((string)($c['text'] ?? ''))) . '</div>'
                   . $renderComments((int)($c['id'] ?? 0), $depth + 1)
                   . '</li>';
        }
        return $html . '</ul>';
    };

    if ($list !== []) {
        $commentsHtml = '<section class="cw-pdf-comment-section"><h2>评论区</h2>'
                      . '<p class="cw-pdf-comment-note">显示前 10 条主评论及其楼中楼'
                      . ($commentTotal > 10 ? '，共 ' . $commentTotal . ' 条主评论' : '') . '。</p>'
                      . $renderComments(0, 0) . '</section>';
    }
} else {
    try {
        $body = (string)$GLOBALS['driver']->readPage($title);
    } catch (Throwable $e) {
        $body = '';
    }
    if ($body === '') {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>PDF</title><p>词条不存在。</p>';
        exit;
    }
}

$rendered = function_exists('renderWikiText') ? renderWikiText($body) : nl2br(h($body));
// 只保留排版需要的 HTML，脚本与事件属性不进打印/PDF 渲染器。
$rendered = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $rendered) ?? $rendered;
$rendered = preg_replace('/\son\w+\s*=\s*("|\').*?\1/is', '', $rendered) ?? $rendered;
$rendered = preg_replace('/\son\w+\s*=\s*[^\s>]+/is', '', $rendered) ?? $rendered;
$rendered = preg_replace('/\s(href|src)\s*=\s*("|\')\s*javascript:[^"\']*\2/is', '', $rendered) ?? $rendered;

if ($serverPdf) {
    // 离线 PDF：站内图片换成绝对 file:// 路径，Chromium 直接读磁盘。
    $rendered = preg_replace_callback('/\ssrc="(?!https?:|data:|file:|\?)([^"]+)"/i', static function (array $m): string {
        $rel = ltrim(str_replace('\\', '/', html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')), '/');
        return ' src="file://' . str_replace(' ', '%20', CODEX_ROOT . '/' . $rel) . '"';
    }, $rendered) ?? $rendered;
}

$siteName = (string)($cfg['site_name'] ?? 'CodexWiki');
$css = <<<'CSS'
@page { size: A4; margin: 18mm 16mm 20mm 16mm; }
* { box-sizing: border-box; }
body { margin: 0 auto; max-width: 900px; padding: 24px; color: #202122; background: #fff; font: 12pt/1.7 "Noto Serif CJK SC", "Source Han Serif SC", "Songti SC", serif; }
h1 { margin: 0 0 4mm; font-size: 22pt; line-height: 1.3; }
.meta { margin: 0 0 8mm; padding-bottom: 4mm; border-bottom: .4pt solid #a2a9b1; color: #54595d; font-size: 9pt; }
article h1, article h2 { font-size: 16pt; margin: 8mm 0 3mm; line-height: 1.35; }
article h3 { font-size: 14pt; margin: 6mm 0 2mm; }
article h4, article h5, article h6 { font-size: 12pt; margin: 5mm 0 2mm; }
article p { margin: 0 0 3mm; text-align: justify; }
article a { color: #3366cc; text-decoration: none; }
article img { max-width: 100%; height: auto; page-break-inside: avoid; }
article table { width: 100%; border-collapse: collapse; margin: 4mm 0; font-size: 10pt; }
article th, article td { border: .4pt solid #a2a9b1; padding: 2mm; vertical-align: top; }
article pre, article code { font: 9pt/1.5 "Noto Sans Mono CJK SC", monospace; background: #f8f9fa; }
article pre { padding: 3mm; white-space: pre-wrap; word-break: break-word; }
article blockquote { margin: 3mm 0; padding-left: 4mm; border-left: 1.2mm solid #c8ccd1; color: #54595d; }
article ul, article ol { margin: 0 0 3mm 6mm; padding: 0; }
.cw-pdf-comment-section { margin-top: 9mm; padding-top: 3mm; border-top: .4pt solid #a2a9b1; }
.cw-pdf-comment-section h2 { font-size: 15pt; margin: 0 0 2mm; }
.cw-pdf-comment-note { color: #54595d; font-size: 9pt; }
.cw-pdf-comments { list-style: none; margin: 0; padding: 0; }
.cw-pdf-comments.is-nested { margin: 2mm 0 0 6mm; padding-left: 3mm; border-left: .3pt solid #c8ccd1; }
.cw-pdf-comment { margin: 0 0 3mm; page-break-inside: avoid; }
.cw-pdf-comment-head { font-size: 9pt; color: #54595d; }
.cw-pdf-comment-text { white-space: pre-wrap; word-break: break-word; }
.cw-pdf-printbar { position: fixed; right: 18px; bottom: 18px; z-index: 10; display: flex; gap: 8px; }
.cw-pdf-printbar button { border: 0; border-radius: 8px; padding: 10px 16px; color: #fff; background: #3366cc; font: 14px/1.2 system-ui, sans-serif; }
@media print { .cw-pdf-printbar { display: none !important; } body { max-width: none; padding: 0; } }
footer { margin-top: 10mm; padding-top: 3mm; border-top: .4pt solid #c8ccd1; color: #72777d; font-size: 8pt; }
CSS;

$html = '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
      . '<meta name="viewport" content="width=device-width,initial-scale=1">'
      . '<title>' . h($title) . '</title>';
if ($serverPdf) {
    $html .= '<base href="file://' . h(CODEX_ROOT) . '/">';
}
$html .= '<style>' . $css . '</style></head><body>'
      . '<h1>' . h($title) . '</h1>'
      . '<div class="meta">' . h($siteName) . ' · 生成于 ' . h(date('Y-m-d H:i')) . '</div>'
      . '<article>' . $rendered . '</article>'
      . $commentsHtml
      . '<footer>' . h($siteName) . '</footer>';

if (!$serverPdf) {
    // 安卓/桌面浏览器原生打印：点制作 PDF 就弹出系统打印面板，选“另存为 PDF”即可下载。
    $html .= '<div class="cw-pdf-printbar"><button type="button" onclick="window.print()">保存为 PDF</button></div>'
           . '<script>window.addEventListener("load",function(){setTimeout(function(){window.print();},250);});</script>';
}
$html .= '</body></html>';

if (!$serverPdf) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: private, max-age=0, no-store');
    echo $html;
    exit;
}

$tmpBase = tempnam(sys_get_temp_dir(), 'cwpdf_');
if ($tmpBase === false) { http_response_code(500); exit('临时文件创建失败'); }
$htmlPath = $tmpBase . '.html';
$pdfPath  = $tmpBase . '.pdf';
@unlink($tmpBase);
file_put_contents($htmlPath, $html);

$chrome = '';
foreach (['/usr/local/bin/chromium', '/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/google-chrome'] as $c) {
    if (is_file($c) && is_executable($c)) { $chrome = $c; break; }
}

$ok = false;
if ($chrome !== '') {
    $cmd = 'timeout 30 ' . escapeshellarg($chrome)
         . ' --headless=new --no-sandbox --disable-gpu --disable-dev-shm-usage --allow-file-access-from-files'
         . ' --no-pdf-header-footer --print-to-pdf=' . escapeshellarg($pdfPath)
         . ' ' . escapeshellarg('file://' . $htmlPath) . ' 2>&1';
    @exec($cmd, $out, $code);
    $ok = is_file($pdfPath) && filesize($pdfPath) > 1000;
}

if (!$ok) {
    @unlink($htmlPath);
    @unlink($pdfPath);
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PDF 生成失败</title>'
       . '<style>body{font:16px/1.6 system-ui,sans-serif;margin:10vw auto;max-width:640px;color:#202122}button{padding:10px 18px;font-size:16px}</style>'
       . '<h1>PDF 生成失败</h1><p>可以点下面的按钮，用浏览器原生打印为 PDF。</p>'
       . '<button onclick="window.print()">保存为 PDF</button>'
       . '<article>' . $rendered . '</article>' . $commentsHtml . '</body>';
    exit;
}

$filename = preg_replace('/[\\\\\/:*?"<>|\r\n]+/u', '_', $title);
$filename = $filename === '' ? 'CodexWiki' : $filename;

while (ob_get_level() > 0) { ob_end_clean(); }
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . rawurlencode($filename) . '.pdf"; filename*=UTF-8\'\'' . rawurlencode($filename) . '.pdf');
header('Content-Length: ' . (string)filesize($pdfPath));
header('Cache-Control: private, max-age=0, no-store');
readfile($pdfPath);
@unlink($htmlPath);
@unlink($pdfPath);
exit;
